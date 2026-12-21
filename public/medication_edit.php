<?php
require __DIR__ . '/../src/bootstrap.php';

$user = require_login();
$uid = (int) $user['id'];
$today = local_today();
$todayYmd = $today->format('Y-m-d');

$id = (int) ($_GET['id'] ?? 0);
$med = $id ? find_medication($id, $uid) : null;
if ($id && !$med) {
    not_found();
}

$fields = ['name', 'dmd_code', 'strength', 'form', 'dose_unit', 'colour', 'reason', 'instructions', 'prescriber', 'notes',
    'as_needed', 'prn_dose_amount', 'prn_max_daily', 'stock_count', 'low_stock_days', 'expiry_date', 'mental_health', 'start_date', 'end_date', 'supply_type', 'supply_price', 'course', 'course_days', 'is_supplement', 'is_private', 'controlled', 'rx_days', 'brand', 'time_critical'];
$form = $med ?? ['form' => 'tablet', 'dose_unit' => 'tablet', 'colour' => MED_COLOURS[0], 'as_needed' => 0, 'course' => 'ongoing',
    // "Add supplement": bought without a prescription, and listed under Supplements.
    'is_supplement' => get('supplement') === '1' ? 1 : 0, 'supply_type' => get('supplement') === '1' ? 'otc' : 'nhs',
    'low_stock_days' => 7, 'start_date' => $todayYmd];
$rows = $med
    ? schedules_for_editing(editing_schedules((int) $med['id'], $todayYmd))
    : [editor_row(['dose_time' => '08:00', 'dose_amount' => 1, 'days_mask' => EVERY_DAY, 'valid_from' => null, 'valid_to' => null], [], 'same', [])];
// One-tap hormone set-ups (Menopause, Gender-affirming care): the form filled in, to adjust to the prescription before saving.
if (!$med && ($preset = hormone_preset(get('preset')))) {
    $form = array_merge($form, ['name' => $preset['name'], 'strength' => $preset['strength'] ?? '', 'form' => $preset['form'], 'dose_unit' => $preset['unit'],
        'reason' => $preset['reason'], 'instructions' => $preset['instructions'] ?? '', 'is_private' => $preset['private'] ?? 0]);
    $rows = [editor_row(['dose_time' => $preset['time'], 'dose_amount' => $preset['amount'] ?? 1, 'days_mask' => $preset['days'] ?? EVERY_DAY,
        'every_days' => $preset['every'] ?? null, 'anchor_date' => isset($preset['every']) ? $todayYmd : null, 'cycle_phase' => $preset['phase'] ?? null,
        'cycle_length' => $preset['cycle'][0] ?? null, 'cycle_from' => $preset['cycle'][1] ?? null, 'cycle_to' => $preset['cycle'][2] ?? null,
        'valid_from' => null, 'valid_to' => null], [], 'same', [])];
}
$errors = [];
$interactions = [];

// Live check while filling in the form (assets/app.js): the warnings this medicine would add, as JSON.
if (!is_post() && get('check') === '1') {
    $candidate = ['name' => mb_substr(get('name'), 0, 150), 'brand' => mb_substr(get('brand'), 0, 100), 'reason' => mb_substr(get('reason'), 0, 150),
        'instructions' => mb_substr(get('instructions'), 0, 255), 'end_date' => get('end_date'), 'is_private' => 0];
    header('Content-Type: application/json');
    header('Cache-Control: no-store');
    echo json_encode(['warnings' => mb_strlen($candidate['name']) >= 3 ? interactions_added($user, $candidate, $med) : []]);
    exit;
}

if (is_post()) {
    require_post();
    foreach ($fields as $f) {
        $form[$f] = post($f);
    }
    $form['as_needed'] = isset($_POST['as_needed']) ? 1 : 0;
    $form['mental_health'] = isset($_POST['mental_health']) ? 1 : 0;
    $form['is_supplement'] = isset($_POST['is_supplement']) ? 1 : 0;
    $form['is_private'] = isset($_POST['is_private']) ? 1 : 0;
    $form['controlled'] = isset($_POST['controlled']) ? 1 : 0;
    $form['time_critical'] = isset($_POST['time_critical']) ? 1 : 0;
    $form['rx_days'] = ctype_digit((string) $form['rx_days']) && (int) $form['rx_days'] >= 1 && (int) $form['rx_days'] <= 366 ? (int) $form['rx_days'] : null;

    // ---- Validate medication fields ----
    if ($form['name'] === '' || mb_strlen($form['name']) > 150) {
        $errors[] = 'Enter the medication name (up to 150 characters).';
    }
    if (!in_array($form['form'], MED_FORMS, true)) {
        $errors[] = 'Choose a valid form.';
    }
    if (!in_array($form['dose_unit'], DOSE_UNITS, true)) {
        $errors[] = 'Choose a valid dose unit.';
    }
    if (!preg_match('/^\d{6,18}$/', $form['dmd_code'])) {
        $form['dmd_code'] = '';
    }
    if (!in_array($form['colour'], MED_COLOURS, true)) {
        $form['colour'] = 'grey';
    }
    foreach (['strength' => 60, 'reason' => 150, 'instructions' => 255, 'prescriber' => 150, 'notes' => 5000] as $f => $max) {
        if (mb_strlen($form[$f]) > $max) {
            $errors[] = ucfirst($f) . " is too long (max $max characters).";
        }
    }
    // Minimum time between doses: entered in hours (e.g. 4 or 0.5), stored in minutes.
    $gap = trim((string) post('min_interval_hours'));
    $form['min_interval_minutes'] = $gap === '' ? null : (int) round((float) $gap * 60);
    if ($gap !== '' && (!is_numeric($gap) || $form['min_interval_minutes'] < 1 || $form['min_interval_minutes'] > 72 * 60)) {
        $errors[] = 'Enter the minimum time between doses in hours, from 0.25 to 72, or leave it empty.';
    }
    foreach (['prn_dose_amount' => 'Dose amount', 'prn_max_daily' => 'Daily maximum', 'stock_count' => 'Stock'] as $f => $label) {
        if ($form[$f] !== '' && (!is_numeric($form[$f]) || (float) $form[$f] < 0 || (float) $form[$f] > 99999)) {
            $errors[] = "$label must be a positive number.";
        }
    }
    if (!isset(SUPPLY_TYPES[$form['supply_type']])) {
        $form['supply_type'] = 'nhs';
    }
    if ($form['supply_type'] === 'nhs') {
        $form['supply_price'] = '';
    } elseif ($form['supply_price'] !== '' && (!is_numeric($form['supply_price']) || (float) $form['supply_price'] < 0 || (float) $form['supply_price'] > 99999)) {
        $errors[] = 'Enter the price as an amount in pounds, or leave it empty.';
    }
    if (!ctype_digit((string) $form['low_stock_days']) || (int) $form['low_stock_days'] > 365) {
        $form['low_stock_days'] = 7;
    }
    if ($form['expiry_date'] !== '' && !parse_date($form['expiry_date'])) {
        $errors[] = 'Enter the expiry date as a date, or leave it empty.';
    }
    // Short course: the end date follows from the number of days. One-off: a single day.
    if (!isset(MED_COURSES[$form['course']])) {
        $form['course'] = 'ongoing';
    }
    if ($form['course'] === 'short') {
        if (!ctype_digit($form['course_days']) || (int) $form['course_days'] < 1 || (int) $form['course_days'] > 365) {
            $errors[] = 'Enter how many days the course lasts (1 to 365).';
        } elseif (parse_date($form['start_date'])) {
            $form['end_date'] = parse_date($form['start_date'])->modify('+' . ((int) $form['course_days'] - 1) . ' days')->format('Y-m-d');
        }
    } elseif ($form['course'] === 'once') {
        $form['end_date'] = $form['start_date'];
    }
    if (!parse_date($form['start_date'])) {
        $errors[] = 'Enter a valid start date.';
    }
    if ($form['end_date'] !== '' && (!parse_date($form['end_date']) || $form['end_date'] < $form['start_date'])) {
        $errors[] = 'The end date must be a valid date on or after the start date.';
    }

    // ---- Validate dose schedule rows ----
    // As-needed medicines don't use dose times, so ignore whatever is in the (hidden) rows.
    $submitted = is_array($_POST['schedules'] ?? null) && !$form['as_needed'] ? $_POST['schedules'] : [];
    if (!$form['as_needed']) {
        $rows = [];
    }
    foreach ($submitted as $r) {
        if (!is_array($r)) {
            continue;
        }
        $time = trim((string) ($r['time'] ?? ''));
        $mode = ($r['mode'] ?? '') === 'daily' ? 'daily' : 'same';
        $amount = trim((string) ($r['amount'] ?? ''));
        $dayAmounts = [];
        foreach (WEEKDAYS as $bit => $_) {
            $dayAmounts[$bit] = trim((string) ($r['day_amount'][$bit] ?? ''));
        }
        $hasDayAmounts = implode('', $dayAmounts) !== '';
        if ($time === '' && $amount === '' && !$hasDayAmounts) {
            continue;
        }
        $mask = 0;
        foreach ((array) ($r['days'] ?? []) as $bit) {
            $mask |= ((int) $bit) & EVERY_DAY;
        }
        if ($form['course'] === 'once') {
            $mask = EVERY_DAY; // a single date: whichever weekday it is
        }
        // Every N days or weeks (e.g. an injection every 3 weeks), from the first dose.
        $everyDays = null;
        $anchor = null;
        $phase = ($r['repeat'] ?? '') === 'luteal' && $mode === 'same' && $form['course'] !== 'once' ? 'luteal' : null;
        if ($phase) {
            $mask = EVERY_DAY;
        }
        // Part of a repeating cycle: days X to Y of every N days (from day 1), or of each calendar month.
        $cycle = ['cycle_length' => null, 'cycle_from' => null, 'cycle_to' => null];
        if (($r['repeat'] ?? '') === 'cycle' && $mode === 'same' && $form['course'] !== 'once') {
            $monthly = ($r['cycle_kind'] ?? '') === 'month';
            $phase = $monthly ? 'month' : 'cycle';
            $cycle = ['cycle_length' => $monthly ? null : (int) ($r['cycle_length'] ?? 0), 'cycle_from' => (int) ($r['cycle_from'] ?? 0), 'cycle_to' => (int) ($r['cycle_to'] ?? 0)];
            $anchor = $monthly ? null : (parse_date((string) ($r['cycle_start'] ?? ''))?->format('Y-m-d') ?: (string) $form['start_date']);
            $mask = EVERY_DAY;
        }
        if (($r['repeat'] ?? '') === 'every' && $mode === 'same' && $form['course'] !== 'once') {
            $n = (int) ($r['every_n'] ?? 0);
            $everyDays = ($r['every_unit'] ?? '') === 'days' ? $n : $n * 7;
            $anchor = parse_date((string) ($r['anchor'] ?? ''))?->format('Y-m-d') ?: (string) $form['start_date'];
            $mask = EVERY_DAY;
        }
        $row = [
            'ids' => array_values(array_filter(array_map('intval', explode(',', (string) ($r['ids'] ?? ''))))),
            'dose_time' => $time,
            'mode' => $mode,
            'dose_amount' => $amount,
            'days_mask' => $mask,
            'day_amounts' => $dayAmounts,
            'valid_from' => trim((string) ($r['valid_from'] ?? '')) ?: null,
            'valid_to' => trim((string) ($r['valid_to'] ?? '')) ?: null,
            'every_days' => $everyDays,
            'anchor_date' => $anchor,
            'cycle_phase' => $phase,
        ] + $cycle;
        if (in_array($phase, ['cycle', 'month'], true)) {
            $max = $phase === 'month' ? 31 : $cycle['cycle_length'];
            if ($phase === 'cycle' && ($max < 2 || $max > 366)) {
                $errors[] = 'Dose ' . (count($rows) + 1) . ': enter how long each cycle is, from 2 to 366 days.';
            } elseif ($cycle['cycle_from'] < 1 || $cycle['cycle_to'] < $cycle['cycle_from'] || $cycle['cycle_to'] > $max) {
                $errors[] = 'Dose ' . (count($rows) + 1) . ": enter which days of the cycle to take it, from day 1 to day $max.";
            }
        }
        $n = count($rows) + 1;
        if ($everyDays !== null && ($everyDays < 1 || $everyDays > 730)) {
            $errors[] = "Dose $n: enter how often, from every 1 day to every 104 weeks.";
        }
        if (!preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $time)) {
            $errors[] = "Dose $n: enter a time.";
        }
        if ($mode === 'same') {
            if (!is_numeric($amount) || (float) $amount <= 0 || (float) $amount > 10000) {
                $errors[] = "Dose $n: enter an amount greater than zero.";
            }
            if ($mask === 0) {
                $errors[] = "Dose $n: choose at least one day.";
            }
        } else {
            foreach ($dayAmounts as $bit => $a) {
                if ($a !== '' && (!is_numeric($a) || (float) $a < 0 || (float) $a > 10000)) {
                    $errors[] = "Dose $n: the amount for " . WEEKDAYS[$bit] . ' must be a number.';
                }
            }
            if (!array_filter($dayAmounts, fn ($a) => is_numeric($a) && (float) $a > 0)) {
                $errors[] = "Dose $n: enter an amount for at least one day.";
            }
        }
        foreach (['valid_from', 'valid_to'] as $k) {
            if ($row[$k] !== null && !parse_date($row[$k])) {
                $errors[] = "Dose $n: invalid date.";
            }
        }
        if ($row['valid_from'] && $row['valid_to'] && $row['valid_to'] < $row['valid_from']) {
            $errors[] = "Dose $n: the 'until' date is before the 'from' date.";
        }
        $rows[] = $row;
    }
    if (!$form['as_needed'] && !$rows) {
        $errors[] = 'Add at least one dose time, or tick "Take as needed".';
    }

    // Combinations Pillbox knows about, shown before saving: saved only once they've been seen ("Save anyway").
    if (!$errors) {
        $interactions = interactions_added($user, $form, $med);
        if ($interactions && post('interactions_ok') !== interactions_signature($interactions)) {
            $errors[] = 'Check the warnings below before saving.';
        } else {
            $interactions = [];
        }
    }

    if (!$errors) {
        $nullable = fn (string $v) => $v === '' ? null : $v;
        $values = [
            $form['name'], $nullable($form['dmd_code']), $nullable($form['strength']), $form['form'], $form['dose_unit'], $form['colour'],
            $nullable($form['reason']), $nullable($form['instructions']), $nullable($form['prescriber']), $nullable($form['notes']),
            $form['as_needed'], $nullable($form['prn_dose_amount']), $nullable($form['prn_max_daily']), $form['min_interval_minutes'],
            $nullable($form['stock_count']), (int) $form['low_stock_days'], $nullable($form['expiry_date']), (int) $form['mental_health'], $form['start_date'], $nullable($form['end_date']),
            $form['supply_type'], $form['supply_price'] === '' ? null : round((float) $form['supply_price'], 2), $form['course'], (int) $form['is_supplement'], (int) $form['is_private'], (int) $form['controlled'], $form['rx_days'], trim(mb_substr((string) $form['brand'], 0, 100)) ?: null, (int) $form['time_critical'],
        ];

        $oldSchedules = $med ? editing_schedules((int) $med['id'], $todayYmd) : [];
        $medId = transaction(function () use ($med, $values, $rows, $uid, $form, $today, $todayYmd) {
            if ($med) {
                q('UPDATE medications SET name = ?, dmd_code = ?, strength = ?, form = ?, dose_unit = ?, colour = ?, reason = ?, instructions = ?,
                     prescriber = ?, notes = ?, as_needed = ?, prn_dose_amount = ?, prn_max_daily = ?, min_interval_minutes = ?, stock_count = ?,
                     low_stock_days = ?, expiry_date = ?, mental_health = ?, start_date = ?, end_date = ?, supply_type = ?, supply_price = ?, course = ?, is_supplement = ?, is_private = ?, controlled = ?, rx_days = ?, brand = ?, time_critical = ? WHERE id = ? AND user_id = ?',
                    [...$values, $med['id'], $uid]);
                $medId = (int) $med['id'];
            } else {
                q('INSERT INTO medications (name, dmd_code, strength, form, dose_unit, colour, reason, instructions, prescriber, notes,
                     as_needed, prn_dose_amount, prn_max_daily, min_interval_minutes, stock_count, low_stock_days, expiry_date, mental_health, start_date, end_date, supply_type, supply_price, course, is_supplement, is_private, controlled, rx_days, brand, time_critical, user_id)
                   VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)', [...$values, $uid]);
                $medId = (int) db()->lastInsertId();
            }

            // As-needed medicines ignore schedules; leave any existing ones untouched so
            // switching back restores them.
            if ($form['as_needed']) {
                return $medId;
            }

            $current = array_column(editing_schedules($medId, $todayYmd), null, 'id');
            $existing = array_map('intval', array_keys($current));
            $kept = [];
            $startDate = (string) $form['start_date'];

            // Changes only apply to doses from now on: a schedule that already has history is
            // ended and a new version started, rather than edited in place. They start today,
            // or tomorrow if any of today's doses have already been logged, or on the
            // "takes effect from" date if that's later.
            $chosen = parse_date(post('change_date'));
            $from = $chosen && $chosen > $today ? $chosen : $today;
            $dayStartUtc = $today->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
            $splitDay = function (?int $sid) use ($from, $today, $dayStartUtc): DateTimeImmutable {
                if ($from == $today && $sid && q('SELECT 1 FROM dose_logs WHERE schedule_id = ? AND scheduled_for >= ? LIMIT 1', [$sid, $dayStartUtc])->fetch()) {
                    return $today->modify('+1 day');
                }
                return $from;
            };
            // Has this schedule been in use before the split day? (If not, it can just be edited.)
            $hasHistory = fn (array $s, DateTimeImmutable $split) => max((string) ($s['valid_from'] ?? ''), $startDate) < $split->format('Y-m-d');
            $todayLogged = (bool) array_filter($existing, fn ($sid) => $splitDay($sid) > $today);
            $newFrom = $todayLogged ? $today->modify('+1 day') : $from;

            foreach ($rows as $r) {
                // Reuse this row's existing schedule ids where possible so dose history
                // stays attached; prefer the one that already has the same amount.
                $pool = array_values(array_intersect($r['ids'], $existing));
                foreach (editor_row_doses($r) as [$amount, $mask]) {
                    $params = [$r['dose_time'] . ':00', $amount, $mask, $r['every_days'], $r['anchor_date'], $r['cycle_phase'], $r['cycle_length'], $r['cycle_from'], $r['cycle_to'], $r['valid_from'], $r['valid_to']];
                    $match = null;
                    foreach ($pool as $i => $sid) {
                        if ((float) $current[$sid]['dose_amount'] === $amount) {
                            $match = $i;
                            break;
                        }
                    }
                    $match ??= $pool ? array_key_first($pool) : null;
                    if ($match === null) {
                        // A new dose time: from the split day if the medicine was already being taken.
                        $validFrom = $startDate < $newFrom->format('Y-m-d') ? max((string) $r['valid_from'], $newFrom->format('Y-m-d')) : $r['valid_from'];
                        q('INSERT INTO medication_schedules (dose_time, dose_amount, days_mask, every_days, anchor_date, cycle_phase, cycle_length, cycle_from, cycle_to, valid_from, valid_to, medication_id) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                            [$r['dose_time'] . ':00', $amount, $mask, $r['every_days'], $r['anchor_date'], $r['cycle_phase'], $r['cycle_length'], $r['cycle_from'], $r['cycle_to'], $validFrom, $r['valid_to'], $medId]);
                        continue;
                    }
                    $sid = $pool[$match];
                    unset($pool[$match]);
                    $old = $current[$sid];
                    $kept[] = $sid;
                    $sameDose = substr($old['dose_time'], 0, 5) === $r['dose_time'] && (float) $old['dose_amount'] === $amount && (int) $old['days_mask'] === $mask
                        && (int) $old['every_days'] === (int) $r['every_days'] && (string) $old['anchor_date'] === (string) $r['anchor_date'] && (string) $old['cycle_phase'] === (string) $r['cycle_phase'] && cycle_key($old) === cycle_key($r);
                    $split = $splitDay($sid);
                    if ($sameDose || !$hasHistory($old, $split)) {
                        q('UPDATE medication_schedules SET dose_time = ?, dose_amount = ?, days_mask = ?, every_days = ?, anchor_date = ?, cycle_phase = ?, cycle_length = ?, cycle_from = ?, cycle_to = ?, valid_from = ?, valid_to = ? WHERE id = ?', [...$params, $sid]);
                        continue;
                    }
                    q('UPDATE medication_schedules SET valid_to = ? WHERE id = ?', [$split->modify('-1 day')->format('Y-m-d'), $sid]);
                    q('INSERT INTO medication_schedules (dose_time, dose_amount, days_mask, every_days, anchor_date, cycle_phase, cycle_length, cycle_from, cycle_to, valid_from, valid_to, medication_id) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                        [$r['dose_time'] . ':00', $amount, $mask, $r['every_days'], $r['anchor_date'], $r['cycle_phase'], $r['cycle_length'], $r['cycle_from'], $r['cycle_to'], max((string) $r['valid_from'], $split->format('Y-m-d')), $r['valid_to'], $medId]);
                }
            }
            // Removed dose times: end them (keeping their history), or delete them if they were never in use.
            foreach (array_diff($existing, $kept) as $sid) {
                $split = $splitDay($sid);
                if ($hasHistory($current[$sid], $split)) {
                    q('UPDATE medication_schedules SET valid_to = ? WHERE id = ?', [$split->modify('-1 day')->format('Y-m-d'), $sid]);
                } else {
                    q('DELETE FROM medication_schedules WHERE id = ?', [$sid]);
                }
            }
            return $medId;
        });

        // Dose change history.
        $saved = find_medication($medId, $uid);
        $newSchedules = editing_schedules($medId, $todayYmd);
        $changeReason = mb_substr(post('change_reason'), 0, 255);
        $changeDate = parse_date(post('change_date')) ? post('change_date') : $todayYmd;
        // If today's doses were already logged, the new schedule starts tomorrow: describe and date the change from then.
        $tomorrowYmd = $today->modify('+1 day')->format('Y-m-d');
        $all = current_schedules($medId, $todayYmd);
        $startsOn = (array_filter($all, fn ($s) => $s['valid_to'] === $todayYmd) && array_filter($all, fn ($s) => $s['valid_from'] === $tomorrowYmd))
            || array_filter($oldSchedules, fn ($s) => $s['valid_from'] === $tomorrowYmd) ? $tomorrowYmd : $todayYmd;
        $changeDate = max($changeDate, $startsOn);
        $changes = [];
        if (!$med) {
            record_med_change($uid, $medId, $saved['start_date'], 'started',
                'Started ' . trim(($saved['strength'] ?? '') . ' ' . medication_regimen($saved, $newSchedules, false)), $changeReason);
        } else {
            $changes = describe_med_changes($med, $oldSchedules, $saved, $newSchedules, $changeDate);
            foreach ($changes as [$kind, $summary]) {
                record_med_change($uid, $medId, $changeDate, $kind, $summary, $changeReason);
            }
        }

        $thyroidNote = (!$med || $changes) && preg_match('/oestr|estrad|estrogen|HRT|combined/i', $form['name'] . ' ' . $form['reason']) && thyroid_meds(user_medications($uid))
            ? ' Oestrogen can change how much thyroid medicine you need: ask your GP whether to check your TSH in 6 to 8 weeks.' : '';
        flash('success', $form['name'] . ($med ? ' updated.' : ' added.') . ($changes ? ' Change recorded: ' . lcfirst($changes[0][1]) . '.' : '') . $thyroidNote);
        // A Care page that goes with this medicine (lamotrigine: Epilepsy), if it isn't switched on.
        if (!$med && ($suggest = array_keys(array_filter(care_area_suggestions($user), fn ($names) => str_contains($names, $form['name']))))) {
            flash('info', 'Pillbox has a Care page for ' . mb_strtolower(CARE_AREAS[$suggest[0]]['title']) . ', with a diary, checks and guidance. You can switch it on from Care (Suggested from your medicines).');
        }
        foreach (allergy_conflicts(user_allergies($uid, true), [['id' => 0, 'name' => $form['name'], 'brand' => $form['brand']]])[0] ?? [] as $a) {
            flash('error', allergy_conflict_text(['name' => $form['name']], $a));
        }
        redirect('medications.php');
    }
}

$pastRows = $med ? past_schedules((int) $med['id'], $todayYmd) : [];

function render_schedule_row(string $index, array $row): void
{
    $name = fn (string $field) => 'schedules[' . h($index) . '][' . $field . ']';
    $mode = $row['mode'] ?? 'same';
    $mask = (int) ($row['days_mask'] ?? EVERY_DAY);
    ?>
    <fieldset class="schedule-row">
        <legend class="sr">Dose time</legend>
        <input type="hidden" name="<?= $name('ids') ?>" value="<?= h(implode(',', $row['ids'] ?? [])) ?>">
        <div class="row-fields">
            <div>
                <label>Time <input type="time" name="<?= $name('time') ?>" value="<?= h(substr((string) ($row['dose_time'] ?? ''), 0, 5)) ?>"></label>
                <div class="time-presets" role="group" aria-label="Quick times">
                    <?php foreach (DOSE_BLOCKS as $block): ?>
                    <button type="button" class="btn btn-small" data-set-time="<?= h($block['time']) ?>"
                        aria-pressed="<?= substr((string) ($row['dose_time'] ?? ''), 0, 5) === $block['time'] ? 'true' : 'false' ?>"><?= h($block['label']) ?> <span class="muted small"><?= h($block['time']) ?></span></button>
                    <?php endforeach; ?>
                </div>
            </div>
            <button type="button" class="btn btn-small btn-danger remove-row" aria-label="Remove this dose time">Remove</button>
        </div>

        <div class="mode-switch" role="radiogroup" aria-label="How much to take">
            <label><input type="radio" name="<?= $name('mode') ?>" value="same"<?= checked($mode === 'same') ?>><span>Same amount</span></label>
            <label><input type="radio" name="<?= $name('mode') ?>" value="daily"<?= checked($mode === 'daily') ?>><span>Different amount each day</span></label>
        </div>

        <div class="mode-same">
            <label class="amount-field">Amount <input type="number" min="0.01" step="any" inputmode="decimal" name="<?= $name('amount') ?>" value="<?= h(num($row['dose_amount'] ?? '')) ?>"></label>
            <?php $every = (int) ($row['every_days'] ?? 0); $luteal = ($row['cycle_phase'] ?? null) === 'luteal'; $inCycle = in_array($row['cycle_phase'] ?? null, ['cycle', 'month'], true); $monthly = ($row['cycle_phase'] ?? null) === 'month'; $id = fn (string $f) => 'row-' . h($index) . '-' . $f; ?>
            <div class="repeat-choice" role="radiogroup" aria-label="Repeats">
                <label class="check"><input type="radio" name="<?= $name('repeat') ?>" value="days" id="<?= $id('days') ?>"<?= checked(!$every && !$luteal && !$inCycle) ?>> On these days</label>
                <label class="check"><input type="radio" name="<?= $name('repeat') ?>" value="luteal" id="<?= $id('luteal') ?>"<?= checked($luteal) ?>> Only in the 2 weeks before a period <span class="muted small">(from your cycle in Care)</span></label>
                <label class="check"><input type="radio" name="<?= $name('repeat') ?>" value="every" id="<?= $id('every') ?>"<?= checked((bool) $every) ?>> Every few days or weeks <span class="muted small">(e.g. injections)</span></label>
                <label class="check"><input type="radio" name="<?= $name('repeat') ?>" value="cycle" id="<?= $id('cycle') ?>"<?= checked($inCycle) ?>> Some days of a repeating cycle <span class="muted small">(e.g. sequential HRT)</span></label>
            </div>
            <div class="cycle-fields" data-show-when="<?= $id('cycle') ?>"<?= $inCycle ? '' : ' hidden' ?>>
                <div class="row-fields">
                    <label>From day <input type="number" name="<?= $name('cycle_from') ?>" min="1" max="366" class="count-input" value="<?= h((string) ($row['cycle_from'] ?? '')) ?>"></label>
                    <label>to day <input type="number" name="<?= $name('cycle_to') ?>" min="1" max="366" class="count-input" value="<?= h((string) ($row['cycle_to'] ?? '')) ?>"></label>
                </div>
                <div class="repeat-choice" role="radiogroup" aria-label="Of what">
                    <label class="check"><input type="radio" name="<?= $name('cycle_kind') ?>" value="cycle" id="<?= $id('kind-cycle') ?>"<?= checked(!$monthly) ?>> of every
                        <input type="number" name="<?= $name('cycle_length') ?>" min="2" max="366" class="count-input" aria-label="Days in each cycle" value="<?= h((string) ($row['cycle_length'] ?? 28)) ?>"> days</label>
                    <label class="check"><input type="radio" name="<?= $name('cycle_kind') ?>" value="month" id="<?= $id('kind-month') ?>"<?= checked($monthly) ?>> of each calendar month <span class="muted small">(the dates, e.g. the 1st to the 14th)</span></label>
                </div>
                <div class="row-fields" data-show-when="<?= $id('kind-cycle') ?>"<?= $monthly ? ' hidden' : '' ?>>
                    <label>Day 1 of a cycle <input type="date" name="<?= $name('cycle_start') ?>" value="<?= h((string) (!$monthly ? ($row['anchor_date'] ?? '') : '')) ?>"></label>
                </div>
                <p class="muted small">For example, progestogen on days 15 to 28 of every 28 days, or for 14 days every 13 weeks (days 78 to 91 of every 91). Pillbox only reminds you on those days.</p>
            </div>
            <div class="row-fields every-fields" data-show-when="<?= $id('every') ?>"<?= $every ? '' : ' hidden' ?>>
                <label>Every <input type="number" name="<?= $name('every_n') ?>" min="1" max="104" class="count-input" value="<?= $every ? ($every % 7 === 0 ? $every / 7 : $every) : '' ?>"></label>
                <label><span class="sr">Unit</span><select name="<?= $name('every_unit') ?>"><option value="weeks"<?= selected(!$every || $every % 7 === 0) ?>>weeks</option><option value="days"<?= selected($every && $every % 7 !== 0) ?>>days</option></select></label>
                <label>First (or next) dose <input type="date" name="<?= $name('anchor') ?>" value="<?= h((string) ($row['anchor_date'] ?? '')) ?>"></label>
            </div>
            <div class="days" role="group" aria-label="Days" data-show-when="<?= $id('days') ?>"<?= $every || $luteal || $inCycle ? ' hidden' : '' ?>>
                <?php foreach (WEEKDAYS as $bit => $label): ?>
                <label class="day"><input type="checkbox" name="<?= $name('days') ?>[]" value="<?= $bit ?>"<?= checked(($mask & $bit) !== 0) ?>><span><?= $label ?></span></label>
                <?php endforeach; ?>
            </div>
        </div>

        <div class="mode-daily">
            <div class="day-amounts">
                <?php foreach (WEEKDAYS as $bit => $label): ?>
                <label><span><?= $label ?></span>
                    <input type="number" min="0" step="any" inputmode="decimal" name="<?= $name('day_amount') ?>[<?= $bit ?>]" value="<?= h($row['day_amounts'][$bit] ?? '') ?>" aria-label="Amount on <?= $label ?>">
                </label>
                <?php endforeach; ?>
            </div>
            <p class="muted small">Leave a day empty if there's no dose at this time on that day.</p>
        </div>

        <details class="row-dates"<?= !empty($row['valid_from']) || !empty($row['valid_to']) ? ' open' : '' ?>>
            <summary>Only between certain dates (e.g. a reducing dose)</summary>
            <div class="row-fields">
                <label>From <input type="date" name="<?= $name('valid_from') ?>" value="<?= h($row['valid_from'] ?? '') ?>"></label>
                <label>Until <input type="date" name="<?= $name('valid_to') ?>" value="<?= h($row['valid_to'] ?? '') ?>"></label>
            </div>
        </details>
    </fieldset>
    <?php
}

$noun = !empty($form['is_supplement']) ? 'supplement' : 'medication';
render_header($med ? 'Edit ' . $med['name'] : "Add $noun", 'meds');
?>
<div class="page-head">
    <h1><?= $med ? 'Edit ' . h($med['name']) : 'Add ' . $noun ?> <?= help_link('medicines', 'adding-a-medicine', 'adding a medicine') ?></h1>
    <span class="inline-actions">
        <?php if ($med && !$med['as_needed']): ?><a class="btn" href="<?= h(url('dose_plan.php?id=' . (int) $med['id'])) ?>">Plan a dose change</a><?php endif; ?>
        <a class="btn" href="<?= h(url('medications.php')) ?>">Cancel</a>
    </span>
</div>

<?= form_errors($errors) ?>

<form method="post" class="med-form" data-interaction-url="<?= h(url('medication_edit.php?check=1' . ($med ? '&id=' . (int) $med['id'] : ''))) ?>">
    <?= csrf_field() ?>
    <section class="card">
        <h2><?= ucfirst($noun) ?></h2>
        <?php if (!$med && !empty($form['is_supplement'])): ?>
        <div class="supplement-presets" role="group" aria-label="Common supplements">
            <p class="muted small">Tap one to fill in the details, or type your own below.</p>
            <?php foreach (SUPPLEMENT_PRESETS as [$sName, $sStrength, $sForm, $sUnit]): ?>
            <button type="button" class="btn btn-small" data-fill-med data-name="<?= h($sName) ?>" data-strength="<?= h($sStrength) ?>" data-form="<?= h($sForm) ?>" data-unit="<?= h($sUnit) ?>"><?= h($sName) ?></button>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>
        <?php if (dmd_enabled()): ?>
        <div class="dmd-search" data-endpoint="<?= h(url('dmd_search.php')) ?>">
            <label for="dmd-q"><span>Find it in the NHS medicines dictionary <span class="muted small">(dm+d)</span></span></label>
            <input id="dmd-q" type="search" autocomplete="off" placeholder="Start typing, e.g. metformin 500"
                role="combobox" aria-autocomplete="list" aria-controls="dmd-results" aria-expanded="false">
            <ul id="dmd-results" class="dmd-results" role="listbox" aria-label="Matching medicines" hidden></ul>
            <p id="dmd-status" class="muted small" aria-live="polite">Pick a match to fill in the name, strength and form, or type them yourself below.</p>
        </div>
        <?php endif; ?>
        <input type="hidden" name="dmd_code" id="dmd_code" value="<?= h($form['dmd_code'] ?? '') ?>">
        <?php if (!empty($form['dmd_code'])): ?>
        <p class="small muted" id="dmd-linked">Linked to NHS dm+d code <?= h($form['dmd_code']) ?>.</p>
        <?php endif; ?>
        <div class="grid-2">
            <label>Name <input name="name" id="med-name" required maxlength="150" value="<?= h($form['name'] ?? '') ?>" placeholder="e.g. Metformin"></label>
            <label>Strength <input name="strength" id="med-strength" maxlength="60" value="<?= h($form['strength'] ?? '') ?>" placeholder="e.g. 500 mg"></label>
            <label>Form
                <select name="form" id="med-form">
                    <?php foreach (MED_FORMS as $f): ?><option value="<?= $f ?>"<?= selected($form['form'] === $f) ?>><?= ucfirst($f) ?></option><?php endforeach; ?>
                </select>
            </label>
            <label>Dose measured in
                <select name="dose_unit" id="med-unit">
                    <?php foreach (DOSE_UNITS as $u): ?><option value="<?= $u ?>"<?= selected($form['dose_unit'] === $u) ?>><?= $u ?></option><?php endforeach; ?>
                </select>
            </label>
            <label>What it's for <input name="reason" maxlength="150" value="<?= h($form['reason'] ?? '') ?>" placeholder="e.g. Type 2 diabetes"></label>
            <label>Prescribed by <input name="prescriber" maxlength="150" value="<?= h($form['prescriber'] ?? '') ?>" placeholder="e.g. Dr Patel"></label>
            <label><span>Brand or manufacturer <span class="muted small">(optional)</span></span><input name="brand" maxlength="100" value="<?= h((string) ($form['brand'] ?? '')) ?>" placeholder="e.g. Accord, Teva, Mercury"></label>
        </div>
        <label>Instructions <input name="instructions" maxlength="255" value="<?= h($form['instructions'] ?? '') ?>" placeholder="e.g. Take with food"></label>
        <label class="check"><input type="checkbox" name="controlled" value="1" id="controlled"<?= checked(!empty($form['controlled'])) ?>>
            <span>Controlled drug <span class="muted small">(e.g. ADHD stimulants: prescriptions usually cover 30 days and must be collected within 28 days of being written)</span></span></label>
        <label class="narrow" data-show-when="controlled"><span>Days of supply per prescription</span>
            <input type="number" name="rx_days" min="1" max="366" class="count-input" value="<?= h((string) ($form['rx_days'] ?? '30')) ?>"></label>
        <label class="check"><input type="checkbox" name="time_critical" value="1"<?= checked(!empty($form['time_critical'])) ?>>
            <span>Time-critical <span class="muted small">(must be within 30 minutes, such as Parkinson's medicines: shown as running late after 30 minutes, with a second reminder even in quiet hours)</span></span></label>
        <label class="check"><input type="checkbox" name="is_private" value="1"<?= checked(!empty($form['is_private'])) ?>>
            <span>Private <span class="muted small">(reminders and emails just say "Reminder", and it's hidden from anyone you share Pillbox with)</span></span></label>
        <label class="check"><input type="checkbox" name="is_supplement" value="1"<?= checked(!empty($form['is_supplement'])) ?>>
            <span>Supplement <span class="muted small">(a vitamin, mineral or other supplement: listed separately on the Meds page)</span></span></label>
        <?php if (!empty($form['is_supplement'])): ?>
        <p class="muted small">Some supplements don't mix well with medicines (for example iron, calcium or St John's wort). A pharmacist can check yours.</p>
        <?php endif; ?>
        <fieldset>
            <legend>How you get it</legend>
            <div class="repeat-choice">
                <?php foreach (SUPPLY_TYPES as $key => $label): ?>
                <label class="check"><input type="radio" name="supply_type" value="<?= h($key) ?>" id="supply-<?= h($key) ?>"<?= checked(($form['supply_type'] ?? 'nhs') === $key) ?>> <?= h($label) ?></label>
                <?php endforeach; ?>
            </div>
            <div data-show-when="supply-private supply-otc">
                <label class="narrow"><span>Price for a supply (&pound;) <span class="muted small">(optional)</span></span>
                    <input type="number" name="supply_price" min="0" max="99999" step="0.01" inputmode="decimal" value="<?= h((string) ($form['supply_price'] ?? '')) ?>" placeholder="e.g. 24.99"></label>
                <p class="muted small">Not an NHS charge, so a prepayment certificate or exemption doesn't cover it. Pillbox offers to log the price when you record a new supply, and keeps it apart from NHS charges in Care.</p>
            </div>
        </fieldset>
        <?php if (mind_enabled($user)): ?>
        <label class="check"><input type="checkbox" name="mental_health" value="1"<?= checked(!empty($form['mental_health'])) ?>>
            <span>Mental health medicine <span class="muted small">(shown in Mind, with side-effect and "how I'm feeling" notes for reviews)</span></span></label>
        <?php elseif (!empty($form['mental_health'])): ?><input type="hidden" name="mental_health" value="1"><?php endif; ?>
        <fieldset class="colours">
            <legend>Colour</legend>
            <?php foreach (MED_COLOURS as $c): ?>
            <label class="colour-choice"><input type="radio" name="colour" value="<?= $c ?>"<?= checked($form['colour'] === $c) ?>><span class="dot dot-<?= $c ?>"></span><span class="sr"><?= $c ?></span></label>
            <?php endforeach; ?>
        </fieldset>
    </section>

    <section class="card">
        <h2>When to take it</h2>
        <label class="check"><input type="checkbox" name="as_needed" id="as_needed" value="1"<?= checked((bool) $form['as_needed']) ?>> Take as needed (no fixed times, e.g. painkillers or a reliever inhaler)</label>

        <div class="prn-fields" data-show-when="as_needed">
            <div class="grid-2">
                <label>Usual dose <input type="number" min="0" step="any" name="prn_dose_amount" value="<?= h(num($form['prn_dose_amount'] ?? '')) ?>"></label>
                <label>Maximum per day <input type="number" min="0" step="any" name="prn_max_daily" value="<?= h(num($form['prn_max_daily'] ?? '')) ?>"></label>
            </div>
        </div>
        <label class="narrow">Minimum time between doses <span class="muted small">(hours, optional)</span>
            <input type="number" name="min_interval_hours" min="0.25" max="72" step="0.25" inputmode="decimal" placeholder="e.g. 4"
                value="<?= !empty($form['min_interval_minutes']) ? h(num(round((int) $form['min_interval_minutes'] / 60, 2))) : '' ?>"></label>
        <p class="muted small">Pillbox won't log a dose sooner than this after the last one (unless you say you did take it), and Today shows when the next is allowed. Use what's on the label or your prescription, e.g. 4 hours for paracetamol.</p>

        <div class="schedule-fields" data-hide-when="as_needed">
            <p class="muted small">Add a row for each time of day, e.g. 2 in the morning and 1 at night.
                If the amount depends on the day of the week (e.g. 5 mg Mon/Wed/Fri, 3 mg other days), choose
                <strong>Different amount each day</strong>. Use the dates option for a reducing course.</p>
            <div id="schedule-rows" data-next-index="<?= count($rows) ?>">
                <?php foreach (array_values($rows) as $i => $row) { render_schedule_row((string) $i, $row); } ?>
            </div>
            <button type="button" class="btn" id="add-row">+ Add another dose time</button>
            <template id="schedule-template"><?php render_schedule_row('__i__', ['mode' => 'same', 'days_mask' => EVERY_DAY]); ?></template>

            <?php if ($pastRows): ?>
            <details class="past">
                <summary>Previous dose schedules (<?= count($pastRows) ?>)</summary>
                <ul><?php foreach ($pastRows as $p): ?><li class="muted small"><?= h(schedule_summary($p, $form['dose_unit'])) ?></li><?php endforeach; ?></ul>
            </details>
            <?php endif; ?>
        </div>

        <?php $course = $form['course'] ?? 'ongoing';
        $courseDays = $form['course_days'] ?? (($course === 'short' && !empty($form['end_date']) && !empty($form['start_date']))
            ? (string) ((new DateTimeImmutable($form['start_date']))->diff(new DateTimeImmutable($form['end_date']))->days + 1) : ''); ?>
        <fieldset>
            <legend>How long</legend>
            <div class="repeat-choice">
                <?php foreach (['ongoing' => 'Ongoing', 'short' => 'Short course (e.g. antibiotics)', 'once' => 'One-off dose'] as $key => $label): ?>
                <label class="check"><input type="radio" name="course" value="<?= $key ?>" id="course-<?= $key ?>"<?= checked($course === $key) ?>> <?= h($label) ?></label>
                <?php endforeach; ?>
            </div>
        </fieldset>
        <div class="grid-2">
            <label><span data-hide-when="course-once">Start date</span><span data-show-when="course-once">Date</span>
                <input type="date" name="start_date" required value="<?= h($form['start_date'] ?? $todayYmd) ?>"></label>
            <label data-show-when="course-short">For how many days <input type="number" name="course_days" min="1" max="365" inputmode="numeric" value="<?= h((string) $courseDays) ?>" placeholder="e.g. 7"></label>
            <label data-show-when="course-ongoing"><span>End date <span class="muted small">(optional)</span></span> <input type="date" name="end_date" value="<?= h($course === 'ongoing' ? ($form['end_date'] ?? '') : '') ?>"></label>
        </div>
        <p class="muted small" data-hide-when="course-ongoing">Tracked like any other medicine. When it's finished it moves to stopped medicines by itself, with its history kept.</p>
    </section>

    <section class="card">
        <h2>Stock &amp; notes</h2>
        <div class="grid-2">
            <label><span>Stock on hand <span class="muted small">(optional; goes down as you log doses)</span></span>
                <input type="number" min="0" step="any" name="stock_count" value="<?= h(num($form['stock_count'] ?? '')) ?>"></label>
            <label>Warn me when this many days are left
                <input type="number" min="0" max="365" name="low_stock_days" value="<?= (int) ($form['low_stock_days'] ?? 7) ?>"></label>
            <label><span>Expiry date <span class="muted small">(optional; on the box or bottle)</span></span>
                <input type="date" name="expiry_date" value="<?= h($form['expiry_date'] ?? '') ?>"></label>
        </div>
        <label>Notes <textarea name="notes" rows="3" maxlength="5000"><?= h($form['notes'] ?? '') ?></textarea></label>
    </section>

    <section class="card">
        <h2><?= $med ? 'Changing the dose?' : 'Notes for your history' ?></h2>
        <p class="muted small"><?= $med
            ? 'If you change the strength, amount or timing, Pillbox records it in this medicine\'s history (e.g. "Increased from 10mg to 20mg a day"). Add when and why if you like.'
            : 'Optional: who prescribed it and why, for this medicine\'s history.' ?></p>
        <div class="grid-2">
            <?php if ($med): ?>
            <label>Change takes effect from <input type="date" name="change_date" value="<?= h(post('change_date') ?: $todayYmd) ?>"></label>
            <?php endif; ?>
            <label><span>Reason or who changed it <span class="muted small">(optional)</span></span>
                <input name="change_reason" maxlength="255" value="<?= h(post('change_reason')) ?>" placeholder="e.g. Dr Patel, after blood pressure review"></label>
        </div>
    </section>

    <div class="card interaction-check" data-interactions<?= $interactions ? '' : ' hidden' ?> aria-live="polite">
        <h2>&#9888; Before you save</h2>
        <ul class="plain" data-interaction-list><?php foreach ($interactions as [$level, $text]): ?>
            <li class="<?= $level === 'bad' ? 'flash flash-error' : ($level === 'warn' ? 'flash flash-warning' : 'flash flash-info') ?>"><?= h($text) ?></li>
        <?php endforeach; ?></ul>
        <p class="small">These are combinations Pillbox knows about from your other medicines and Care details. Check with your pharmacist or prescriber. If they already know, save it anyway.</p>
    </div>
    <?php if ($interactions): ?><input type="hidden" name="interactions_ok" value="<?= h(interactions_signature($interactions)) ?>"><?php endif; ?>
    <div class="form-actions">
        <button class="btn btn-primary" type="submit"><?= $interactions ? 'Save anyway' : ($med ? 'Save changes' : 'Add medication') ?></button>
        <a class="btn" href="<?= h(url('medications.php')) ?>">Cancel</a>
    </div>
</form>

<?php if ($med): ?>
<form method="post" action="<?= h(url('medications.php')) ?>" class="danger-zone" data-confirm="Permanently delete <?= h($med['name']) ?> and ALL of its dose history? This cannot be undone. (Use Stop instead to keep the history.)">
    <?= csrf_field() ?>
    <input type="hidden" name="id" value="<?= (int) $med['id'] ?>">
    <button class="btn btn-danger" name="action" value="delete">Delete medication permanently</button>
</form>
<?php endif; ?>
<?php render_footer();
