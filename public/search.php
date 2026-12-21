<?php
/*
 * Search everything: medicines (and their changes and dose notes), Care diaries, checks and results,
 * appointments and their questions, blood test results, readings' notes, allergies, handover notes and
 * emergency contacts. Someone a Pillbox is shared with only finds what they've been given. Mind isn't
 * searched: it stays behind its own lock.
 */
require __DIR__ . '/../src/bootstrap.php';

$user = require_login();
$uid = (int) $user['id'];
$term = trim(mb_substr(get('q'), 0, 100));
$results = []; // section => [[title, detail, url, utc or date]]
$per = 30;

if (mb_strlen($term) >= 2) {
    $needle = mb_strtolower($term);
    $like = '%' . addcslashes($term, '%_\\') . '%';
    $hit = fn (?string ...$texts) => str_contains(mb_strtolower(implode(' ', array_map('strval', $texts))), $needle);
    $add = function (string $section, string $title, string $detail, string $url, ?string $when) use (&$results, $per): void {
        if (count($results[$section] ?? []) < $per) {
            $results[$section][] = [$title, $detail, $url, $when];
        }
    };

    if (share_can('doses')) {
        $meds = user_medications($uid, false); // honours private medicines and sharing
        $byId = array_column($meds, null, 'id');
        foreach ($meds as $m) {
            if ($hit($m['name'], $m['brand'] ?? '', $m['reason'], $m['instructions'], $m['notes'], $m['prescriber'], $m['strength'])) {
                $add('Medicines', trim($m['name'] . ' ' . $m['strength']), ($m['is_active'] ? '' : 'Stopped. ') . ($m['reason'] ?? ''), 'medications.php#med-' . $m['id'], null);
            }
        }
        if ($byId) {
            $ids = implode(',', array_map('intval', array_keys($byId)));
            foreach (q("SELECT * FROM medication_changes WHERE user_id = ? AND medication_id IN ($ids) AND (summary LIKE ? OR reason LIKE ?) ORDER BY effective_date DESC LIMIT 60", [$uid, $like, $like]) as $c) {
                $add('Medicine changes', $byId[$c['medication_id']]['name'] . ': ' . $c['summary'], (string) $c['reason'], 'medication_history.php?id=' . $c['medication_id'], $c['effective_date']);
            }
            foreach (q("SELECT * FROM dose_logs WHERE user_id = ? AND medication_id IN ($ids) AND notes LIKE ? ORDER BY taken_at DESC LIMIT 60", [$uid, $like]) as $d) {
                $add('Dose notes', $byId[$d['medication_id']]['name'], (string) $d['notes'], 'history.php?from=' . local_time($d['taken_at'], 'Y-m-d') . '&to=' . local_time($d['taken_at'], 'Y-m-d') . '&med=' . $d['medication_id'], $d['taken_at']);
            }
        }
    }

    if (share_can('care')) {
        foreach (q('SELECT * FROM care_events WHERE user_id = ? ORDER BY happened_at DESC LIMIT 3000', [$uid]) as $e) {
            if (!isset(CONDITION_EVENTS[$e['area']][$e['kind']]) || !share_area_allowed($e['area'])) {
                continue;
            }
            $e['details'] = json_decode((string) $e['details'], true) ?: [];
            $text = condition_event_text($e['area'], $e);
            $label = preg_replace('/^(Log|Note) (a |an )?/', '', CONDITION_EVENTS[$e['area']][$e['kind']]['label']);
            if ($hit($label, $text, $e['notes'], CARE_AREAS[$e['area']]['title'])) {
                $add('Care diaries', CARE_AREAS[$e['area']]['short'] . ': ' . ucfirst($label), trim($text . ($e['notes'] ? ' · ' . $e['notes'] : ''), ' ·'),
                    'care.php?area=' . $e['area'] . '#' . $e['area'] . '-' . $e['kind'], $e['happened_at']);
            }
        }
        foreach (q('SELECT * FROM care_profiles WHERE user_id = ?', [$uid]) as $row) { // settings: a rescue medicine, a 24-hour line, attorneys...
            $fields = CONDITION_PROFILES[$row['area']] ?? null;
            $data = json_decode((string) $row['data'], true);
            if ($fields === null || !is_array($data) || !share_area_allowed($row['area'])) {
                continue;
            }
            foreach (array_intersect_key($data, $fields) as $key => $value) {
                $text = condition_value_text($fields[$key], $value);
                if ($hit($fields[$key][0], $text)) {
                    $add('Care settings', (CARE_AREAS[$row['area']]['short'] ?? $row['area']) . ': ' . $fields[$key][0], $text, 'care.php?area=' . $row['area'] . '#' . $row['area'] . '-profile', null);
                }
            }
        }
        foreach (q('SELECT * FROM health_checks WHERE user_id = ? AND hidden = 0 AND (label LIKE ? OR notes LIKE ?) ORDER BY label', [$uid, $like, $like]) as $c) {
            if (share_area_allowed($c['area']) && $c['area'] !== 'mind') {
                $add('Checks', $c['label'], (string) $c['notes'], 'care.php?area=' . $c['area'] . '#check-' . $c['id'], $c['last_done']);
            }
        }
        foreach (q('SELECT r.*, c.label, c.area FROM check_results r JOIN health_checks c ON c.id = r.check_id WHERE c.user_id = ? AND (r.result LIKE ? OR r.notes LIKE ?) ORDER BY r.taken_on DESC LIMIT 60', [$uid, $like, $like]) as $r) {
            if (share_area_allowed($r['area']) && $r['area'] !== 'mind') {
                $add('Check results', $r['label'] . ': ' . $r['result'], (string) $r['notes'], 'care.php?area=' . $r['area'] . '#check-' . $r['check_id'], $r['taken_on']);
            }
        }
        if (share_area_allowed('bloods')) {
            foreach (q('SELECT * FROM lab_results WHERE user_id = ? ORDER BY taken_at DESC LIMIT 2000', [$uid]) as $l) {
                $name = LAB_TESTS[$l['test']][0] ?? $l['test'];
                if ($hit($name, $l['notes'])) {
                    $add('Blood test results', $name . ': ' . num($l['value']) . ' ' . $l['unit'], (string) $l['notes'], 'care.php?area=bloods#lab-' . $l['test'], $l['taken_at']);
                }
            }
        }
        if (share_area_allowed('allergies')) {
            foreach (q('SELECT * FROM allergies WHERE user_id = ? AND (allergen LIKE ? OR notes LIKE ? OR reactions LIKE ?)', [$uid, $like, $like, $like]) as $a) {
                $add('Allergies', $a['allergen'], (string) $a['notes'], 'care.php?area=allergies#al-list', null);
            }
        }
        foreach (emergency_contacts($uid) as $c) {
            if ($hit($c['name'], $c['relationship'], $c['phone'], $c['notes'])) {
                $add('Emergency contacts', contact_line($c), (string) $c['notes'], 'contacts.php#contact-' . $c['id'], null);
            }
        }
    }

    if (share_can('appointments')) {
        foreach (q('SELECT * FROM appointments WHERE user_id = ? AND (title LIKE ? OR with_whom LIKE ? OR location LIKE ? OR notes LIKE ? OR outcome_notes LIKE ?) ORDER BY starts_at DESC LIMIT 60',
            [$uid, $like, $like, $like, $like, $like]) as $a) {
            $add('Appointments', appointment_title($a), trim(($a['with_whom'] ?? '') . ' ' . ($a['location'] ?? '')), 'appointment.php?id=' . $a['id'], $a['starts_at']);
        }
        foreach (q('SELECT q.*, a.starts_at, a.id AS appt FROM appointment_questions q JOIN appointments a ON a.id = q.appointment_id WHERE a.user_id = ? AND (q.question LIKE ? OR q.answer LIKE ?) ORDER BY a.starts_at DESC LIMIT 60',
            [$uid, $like, $like]) as $qn) {
            $add('Appointment questions', $qn['question'], (string) $qn['answer'], 'appointment.php?id=' . $qn['appt'], $qn['starts_at']);
        }
    }

    foreach (readings_q('SELECT * FROM health_readings WHERE user_id = ? AND (notes LIKE ? OR context LIKE ?) ORDER BY recorded_at DESC LIMIT 60', [$uid, $like, $like]) as $r) {
        $add('Readings', ucfirst(str_replace('_', ' ', $r['metric'])) . ': ' . num($r['value1']) . ($r['value2'] !== null ? '/' . num($r['value2']) : ''), trim(($r['context'] ?? '') . ' ' . ($r['notes'] ?? '')),
            'readings.php?metric=' . urlencode($r['metric']), $r['recorded_at']);
    }

    foreach (q('SELECT * FROM handover_notes WHERE user_id = ? AND body LIKE ? ORDER BY created_at DESC LIMIT 60', [$uid, $like]) as $n) {
        $add('Handover notes', $n['author_name'], $n['body'], 'index.php#handover', $n['created_at']);
    }
}

$total = array_sum(array_map('count', $results));
render_header('Search', 'search');
?>
<div class="page-head">
    <div>
        <h1>Search</h1>
        <p class="muted">Medicines, Care diaries and checks, appointments, results, notes and contacts<?= isset($user['_acting']) ? ': only the parts shared with you' : '' ?>. Mind isn't searched.</p>
    </div>
</div>
<form method="get" class="card inline-form" role="search">
    <label class="sr" for="search-q">Search for</label>
    <input type="search" id="search-q" name="q" value="<?= h($term) ?>" minlength="2" maxlength="100" required autofocus placeholder="e.g. lamotrigine, dentist, nosebleed">
    <button class="btn btn-primary" type="submit">Search</button>
</form>
<?php if ($term !== '' && mb_strlen($term) < 2): ?>
<p class="muted">Type at least 2 letters.</p>
<?php elseif ($term !== '' && !$total): ?>
<p class="muted">Nothing found for "<?= h($term) ?>".</p>
<?php endif; ?>
<?php foreach ($results as $section => $rows): ?>
<section class="card">
    <h2><?= h($section) ?> <span class="muted small">(<?= count($rows) ?><?= count($rows) >= $per ? '+' : '' ?>)</span></h2>
    <ul class="plain">
    <?php foreach ($rows as [$title, $detail, $link, $when]): ?>
        <li class="logline"><span><a href="<?= h(url($link)) ?>"><strong><?= h($title) ?></strong></a><?= $detail !== '' ? '<br><span class="small">' . h(mb_strimwidth($detail, 0, 200, '…')) . '</span>' : '' ?></span>
            <?php if ($when): ?><span class="muted small"><?= h(strlen($when) === 10 ? date('j M Y', strtotime($when)) : local_time($when, 'j M Y')) ?></span><?php endif; ?></li>
    <?php endforeach; ?>
    </ul>
</section>
<?php endforeach; ?>
<?php render_footer();
