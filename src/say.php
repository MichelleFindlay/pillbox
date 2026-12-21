<?php
/*
 * "Say it" (say.php): a short phrase, typed or dictated with the phone keyboard's microphone, worked out
 * into one entry: "weight 84.2", "bp 132 over 84 pulse 70", "seizure 2 minutes asleep", "took lamotrigine",
 * "paracetamol 2 at 9", "skip metformin". say_interpret() only works out what was meant; the page shows
 * it, and saving posts to the usual form (Readings, a Care diary, the dose buttons) with their own checks.
 */

// Words for readings => metric key. Longer phrases first.
const SAY_METRICS = [
    'blood pressure' => 'blood_pressure', 'bp' => 'blood_pressure', 'pressure' => 'blood_pressure',
    'blood sugar' => 'blood_glucose', 'glucose' => 'blood_glucose', 'sugar' => 'blood_glucose', 'bg' => 'blood_glucose', 'bm' => 'blood_glucose',
    'ketones' => 'blood_ketones', 'ketone' => 'blood_ketones',
    'heart rate' => 'heart_rate', 'pulse' => 'heart_rate', 'hr' => 'heart_rate',
    'weight' => 'weight', 'weigh' => 'weight', 'weighed' => 'weight',
    'temperature' => 'temperature', 'temp' => 'temperature',
    'oxygen' => 'oxygen_saturation', 'sats' => 'oxygen_saturation', 'spo2' => 'oxygen_saturation', 'o2' => 'oxygen_saturation',
    'peak flow' => 'peak_flow', 'breathing rate' => 'respiratory_rate', 'inr' => 'inr',
    'pain' => 'pain', 'mood' => 'mood', 'slept' => 'sleep', 'sleep' => 'sleep', 'steps' => 'steps', 'water' => 'fluid_intake', 'fluid' => 'fluid_intake', 'drank' => 'fluid_intake',
];
const SAY_NUMBER_WORDS = ['zero' => 0, 'one' => 1, 'two' => 2, 'three' => 3, 'four' => 4, 'five' => 5, 'six' => 6, 'seven' => 7, 'eight' => 8, 'nine' => 9, 'ten' => 10,
    'eleven' => 11, 'twelve' => 12, 'fifteen' => 15, 'twenty' => 20, 'thirty' => 30, 'forty' => 40, 'fifty' => 50, 'sixty' => 60, 'ninety' => 90, 'a couple of' => 2, 'half an' => 0.5, 'half a' => 0.5];
// Words too common to tell diary options apart.
const SAY_STOP_WORDS = ['with', 'while', 'given', 'other', 'more', 'than', 'from', 'about', 'medicine', 'medicines', 'after', 'before', 'over', 'under', 'into', 'your', 'have', 'that', 'this',
    'just', 'only', 'when', 'what', 'some', 'very', 'feel', 'feeling', 'today', 'last', 'night', 'morning', 'evening', 'enough', 'missed', 'went', 'took', 'taken', 'take', 'skip', 'skipped'];

/** Lower case, number words as digits, "130 over 80" as "130/80". */
function say_normalise(string $text): string
{
    $t = ' ' . mb_strtolower(trim(preg_replace('/\s+/', ' ', $text))) . ' ';
    foreach (SAY_NUMBER_WORDS as $word => $n) {
        $t = preg_replace('/\b' . preg_quote($word, '/') . '\b/u', (string) $n, $t);
    }
    $t = preg_replace('/(\d) point (\d)/u', '$1.$2', $t); // "six point four"
    $t = preg_replace('/(\d)\s*(?:over|on|\/)\s*(\d)/u', '$1/$2', $t);
    $t = preg_replace('/(\d),(\d)/u', '$1.$2', $t); // 84,2
    return trim($t);
}

/** "at 9", "at 9:30pm", "yesterday", "this morning"... as a local date and time; null for now. @return array{0: string, 1: string}|null [Y-m-d, H:i] */
function say_when(string $t, DateTimeImmutable $now): ?array
{
    $day = str_contains($t, 'yesterday') || str_contains($t, 'last night') ? $now->modify('-1 day') : $now;
    if (preg_match('/\bat (\d{1,2})(?:[:.](\d{2}))?\s*(am|pm|a\.m\.|p\.m\.)?/u', $t, $m)) {
        $h = (int) $m[1];
        $min = isset($m[2]) && $m[2] !== '' ? (int) $m[2] : 0;
        $ap = $m[3] ?? '';
        if (str_starts_with($ap, 'p') && $h < 12) {
            $h += 12;
        } elseif (str_starts_with($ap, 'a') && $h === 12) {
            $h = 0;
        }
        if ($h > 23 || $min > 59) {
            return null;
        }
        // Without am or pm, "at 2" is whichever of 02:00 and 14:00 was most recent.
        $candidates = [$day->setTime($h, $min)];
        if ($ap === '' && $h >= 1 && $h < 12) {
            $candidates[] = $day->setTime($h + 12, $min);
        }
        $past = array_filter($candidates, fn ($c) => $c <= $now);
        $at = $past ? max($past) : max($candidates)->modify('-1 day'); // later today: yesterday's
        return [$at->format('Y-m-d'), $at->format('H:i')];
    }
    if ($day !== $now) {
        return [$day->format('Y-m-d'), str_contains($t, 'night') ? '22:00' : '12:00'];
    }
    return null;
}

/** The numbers in a phrase, leaving out a time ("at 9:30"). @return float[] */
function say_numbers(string $t): array
{
    $t = preg_replace('/\bat \d{1,2}(?:[:.]\d{2})?\s*(am|pm)?/u', ' ', $t);
    preg_match_all('/(?<![\w.])(\d+(?:\.\d+)?)(?![\w.])/u', str_replace('/', ' ', $t), $m);
    return array_map('floatval', $m[1]);
}

/** Significant words of a label: "Rescue medicine given" => ["rescue"]. */
function say_label_words(string $label): array
{
    preg_match_all('/[a-z]{4,}/', mb_strtolower($label), $m);
    return array_values(array_diff(array_unique($m[0]), SAY_STOP_WORDS));
}

/** Does the phrase say this word (or its plural)? */
function say_has(string $t, string $word): bool
{
    return (bool) preg_match('/\b' . preg_quote($word, '/') . '(e?s)?\b/u', $t);
}

/**
 * What a phrase means. @return array{type: string, title: string, lines: string[], url: string, fields: array<string, mixed>, edit: string}|null
 * type: reading | event | dose | prn; url and fields: the form post that saves it.
 */
function say_interpret(array $user, string $text, DateTimeImmutable $now): ?array
{
    $uid = (int) $user['id'];
    $t = say_normalise($text);
    if ($t === '') {
        return null;
    }
    $when = say_when($t, $now);
    $whenText = $when ? (new DateTimeImmutable($when[0] . ' ' . $when[1], $now->getTimezone()))->format($when[0] === $now->format('Y-m-d') ? '\T\o\d\a\y \a\t H:i' : 'D j M \a\t H:i') : 'Now';
    $nums = say_numbers($t);

    // Doses: "took lamotrigine", "skip metformin", "paracetamol 2".
    if (share_can('doses', 'log')) {
        $skip = (bool) preg_match('/\b(skip|skipped|skipping|missed|didn\'?t take|not taking)\b/u', $t);
        $took = (bool) preg_match('/\b(took|taken|take|had|done)\b/u', $t);
        foreach (user_medications($uid) as $m) {
            $names = array_filter([...say_label_words($m['name']), ...say_label_words((string) $m['brand'])], fn ($w) => mb_strlen($w) >= 5);
            if (!array_filter($names, fn ($w) => say_has($t, $w))) {
                continue;
            }
            if ($m['as_needed']) {
                $amount = $nums ? $nums[0] : (float) ($m['prn_dose_amount'] ?? 1);
                $fields = ['action' => 'prn', 'medication_id' => (int) $m['id'], 'amount' => $amount, 'return' => 'index.php'];
                if ($when) {
                    $fields['offline_at'] = local_to_utc($when[0] . ' ' . $when[1]);
                }
                return ['type' => 'prn', 'title' => $m['name'] . ' (as needed)', 'lines' => [dose_label($amount, $m['dose_unit']) . ' taken', $whenText],
                    'url' => 'dose_action.php', 'fields' => $fields, 'edit' => 'index.php#prn'];
            }
            if (!$skip && !$took && $nums) {
                continue; // "lamotrigine 200": not clear what to do
            }
            // The dose: the one not yet logged nearest to the time said (or now), today or yesterday.
            $target = $when ? new DateTimeImmutable($when[0] . ' ' . $when[1], $now->getTimezone()) : $now;
            $best = null;
            foreach (dose_slots($user, $target->modify('-1 day')->setTime(0, 0), $target->setTime(0, 0), true, (int) $m['id']) as $slot) {
                if ($slot['log'] || $slot['local'] > $now->modify('+3 hours')) {
                    continue;
                }
                $gap = abs($slot['local']->getTimestamp() - $target->getTimestamp());
                if ($best === null || $gap < $best[0]) {
                    $best = [$gap, $slot];
                }
            }
            if ($best === null) {
                return ['type' => 'none', 'title' => $m['name'], 'lines' => ['No dose of ' . $m['name'] . ' waiting to be logged today. Check Today or History.'], 'url' => '', 'fields' => [], 'edit' => 'index.php'];
            }
            $slot = $best[1];
            $fields = ['action' => $skip ? 'skip' : 'take', 'schedule_id' => (int) $slot['schedule']['id'], 'slot' => $slot['utc'], 'return' => 'index.php'];
            if ($when && !$skip) {
                $fields['taken_time'] = $when[1];
            }
            return ['type' => 'dose', 'title' => $m['name'] . ' ' . $slot['local']->format('H:i') . ($slot['local']->format('Y-m-d') !== $now->format('Y-m-d') ? ' yesterday' : '') . ' dose',
                'lines' => [$skip ? 'Skipped' : 'Taken: ' . dose_label($slot['schedule']['dose_amount'], $m['dose_unit']) . ($when ? ' at ' . $when[1] : ' now')],
                'url' => 'dose_action.php', 'fields' => $fields, 'edit' => 'index.php'];
        }
    }

    // Care diaries: "seizure 2 minutes asleep", "drink 3 units", "fall".
    if (share_can('care', 'edit')) {
        $areas = user_care_areas($user);
        foreach (CONDITION_EVENTS as $area => $kinds) {
            // Caring for a child: its entries need to say which child, and "weight" there is the child's, not yours.
            if ($area === 'child' || !in_array($area, $areas, true) || !share_area_allowed($area)) {
                continue;
            }
            foreach ($kinds as $kind => $spec) {
                $words = array_unique([...say_label_words(str_replace('_', ' ', $kind)), ...say_label_words(preg_replace('/^(Log|Note|Add) (a |an |your )?/i', '', $spec['label']))]);
                if (!array_filter($words, fn ($w) => say_has($t, $w))) {
                    continue;
                }
                return say_event($area, $kind, $spec, $t, $nums, $when, $whenText);
            }
        }
    }

    // Readings: "weight 84.2", "bp 130/80 pulse 70", "glucose 6.4".
    if (readings_writable()) {
        $defs = user_metric_definitions($uid);
        foreach (SAY_METRICS as $word => $key) {
            if (!say_has($t, $word) || !isset($defs[$key])) {
                continue;
            }
            $def = $defs[$key];
            $values = [];
            if ($key === 'blood_pressure' && preg_match('/(\d{2,3})\/(\d{2,3})/', $t, $m)) {
                $values = [(float) $m[1], (float) $m[2]];
                if (preg_match('/\b(?:pulse|heart rate|hr)\s*(\d{2,3})\b/u', $t, $p)) {
                    $values[] = (float) $p[1];
                }
            } elseif ($key === 'heart_rate' && str_contains($t, '/') && isset($defs['blood_pressure'])) {
                continue; // "130/80 pulse 70": blood pressure, below
            } else {
                $values = array_slice($nums, 0, count($def['fields']));
            }
            if (!$values) {
                return ['type' => 'none', 'title' => $def['label'], 'lines' => ['Say the number too, for example "' . $word . ' ' . num($def['fields'][0]['min'] + ($def['fields'][0]['max'] - $def['fields'][0]['min']) / 4) . '".'], 'url' => '', 'fields' => [], 'edit' => 'readings.php?metric=' . $key];
            }
            $fields = ['recorded_at' => $when ? $when[0] . 'T' . $when[1] : $now->format('Y-m-d\TH:i')];
            $lines = [];
            foreach ($def['fields'] as $i => $f) {
                if (isset($values[$i])) {
                    $fields['value' . ($i + 1)] = num($values[$i]);
                    $lines[] = $f['label'] . ': ' . num($values[$i]) . ($f['unit'] !== '' ? ' ' . $f['unit'] : '');
                }
            }
            foreach ($def['contexts'] ?? [] as $c) {
                if (is_string($c) && mb_strlen($c) > 3 && str_contains($t, mb_strtolower($c))) {
                    $fields['context'] = $c;
                    $lines[] = $c;
                    break;
                }
            }
            $lines[] = $whenText;
            return ['type' => 'reading', 'title' => $def['label'], 'lines' => $lines, 'url' => 'readings.php?metric=' . urlencode($key), 'fields' => $fields, 'edit' => 'readings.php?metric=' . urlencode($key)];
        }
    }
    return null;
}

/** A Care diary entry from a phrase: numbers into number fields (by unit where said), options by their words. */
function say_event(string $area, string $kind, array $spec, string $t, array $nums, ?array $when, string $whenText): array
{
    $fields = ['action' => CONDITION_MODULES[$area] . '_event', 'kind' => $kind, 'return' => 'say.php'];
    [$fields['date'], $fields['time']] = $when ?? [local_today()->format('Y-m-d'), (new DateTimeImmutable('now', user_tz()))->format('H:i')];
    $lines = [];
    $numberFields = array_filter($spec['fields'], fn ($f) => $f[1] === 'number');
    $unused = $nums;
    foreach ($numberFields as $key => $f) {
        $unit = (string) ($f[2][3] ?? '');
        $value = null;
        // By the unit said: "2 minutes", "90 seconds", "3 units", "84 kg".
        $unitWords = $unit !== '' ? preg_quote(rtrim($unit, 's'), '/') . 's?' . ($unit === 'minutes' ? '|mins?' : '') : '';
        if ($unitWords !== '' && preg_match('/(\d+(?:\.\d+)?)\s*(' . $unitWords . ')\b/u', $t, $m)) {
            $value = (float) $m[1];
        } elseif ($unit === 'minutes' && preg_match('/(\d+(?:\.\d+)?)\s*(seconds?|secs?)\b/u', $t, $m)) {
            $value = round((float) $m[1] / 60, 2);
        } elseif (count($numberFields) === 1 && $unused) {
            $value = $unused[0];
        }
        if ($value !== null && $value >= $f[2][0] && $value <= $f[2][1]) {
            $fields[$key] = num($value);
            $lines[] = $f[0] . ': ' . num($value) . ($unit !== '' ? ' ' . $unit : '');
            $unused = array_values(array_filter($unused, fn ($n) => abs($n - $value) > 1e-9));
        }
    }
    foreach ($spec['fields'] as $key => $f) {
        [$label, $type] = $f;
        if ($type === 'bool' && array_filter(say_label_words($label), fn ($w) => say_has($t, $w))) {
            $fields[$key] = '1';
            $lines[] = $label;
        } elseif ($type === 'select' || $type === 'checks') {
            $scores = [];
            foreach ($f[2] as $optKey => $optLabel) {
                $score = count(array_filter(say_label_words($optLabel . ' ' . str_replace('_', ' ', (string) $optKey)), fn ($w) => say_has($t, $w)));
                if ($score > 0) {
                    $scores[$optKey] = $score;
                }
            }
            if (!$scores) {
                continue;
            }
            if ($type === 'select') {
                arsort($scores);
                $best = (string) array_key_first($scores);
                $fields[$key] = $best;
                $lines[] = $label . ': ' . $f[2][$best];
            } else {
                $fields[$key] = array_map('strval', array_keys($scores));
                $lines[] = $label . ': ' . implode(', ', array_map(fn ($k) => $f[2][$k], array_keys($scores)));
            }
        }
    }
    $lines[] = $whenText;
    return ['type' => 'event', 'title' => CARE_AREAS[$area]['title'] . ': ' . preg_replace('/^(Log|Note|Add) (a |an |your )?/i', '', $spec['label']), 'lines' => $lines,
        'url' => 'care.php?area=' . $area, 'fields' => $fields, 'edit' => 'care.php?area=' . $area . '#' . $area . '-' . $kind];
}

/** The "say it" box: a GET form to say.php (nothing is saved until the next step). */
function say_box(string $text = ''): void
{
    ?>
<form method="get" action="<?= h(url('say.php')) ?>" class="say-box inline-actions" role="search">
    <label class="grow"><span class="visually-hidden">Say it</span>
        <input type="text" name="q" maxlength="200" value="<?= h($text) ?>" placeholder='Say it: "weight 84.2", "seizure 2 minutes asleep"' autocomplete="off" autocapitalize="none" enterkeyhint="go"></label>
    <button class="btn" type="submit">Go</button>
</form>
    <?php
}
