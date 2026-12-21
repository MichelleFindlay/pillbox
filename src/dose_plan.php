<?php
/*
 * The dose change planner (dose_plan.php): a titration or taper, such as "lamotrigine up 25 mg every
 * 2 weeks to 200 mg" or "prednisolone down 5 mg every week to 0", turned into dated schedule rows.
 *
 * A plan: from a date, take a starting amount a day, then go up or down by a step every so many days
 * until the target (0 stops the medicine). Amounts are in the strength's unit (mg) when the strength
 * is a plain "25mg", otherwise in the medicine's dose unit (tablets, ml...). Each day's amount is
 * split across the dose times, in whole or half tablets, with any extra on the later doses.
 */

const DOSE_PLAN_MAX_STEPS = 60;

/** What one dose unit holds in the plan's unit: [per unit, plan unit]. 25mg tablets => [25.0, 'mg']; otherwise [1.0, 'tablet']. */
function dose_plan_unit(array $med): array
{
    $s = parse_strength($med['strength'] ?? null);
    if ($s && $s[0] > 0 && in_array($s[1], ['mg', 'mcg', 'microgram', 'micrograms', 'g', 'units', 'iu'], true)) {
        return [$s[0], $s[1] === 'microgram' || $s[1] === 'micrograms' ? 'mcg' : $s[1]];
    }
    return [1.0, $med['dose_unit']];
}

/** The smallest part of a dose unit that can be taken: half a tablet, otherwise whole ones (0.5 ml for liquids). */
function dose_plan_quantum(array $med): float
{
    return in_array($med['dose_unit'], ['tablet', 'ml'], true) ? 0.5 : 1.0;
}

/**
 * Read a description such as "up 25 mg every 2 weeks to 200 mg", "from 50mg, increase by 25mg every fortnight until 200mg"
 * or "taper 5 mg a week to zero". @return array<string, string> the fields it found: start, step, every, every_unit, target
 */
function dose_plan_parse(string $text): array
{
    $t = mb_strtolower(str_replace(',', ' ', $text));
    $num = '(\d+(?:\.\d+)?)\s*(?:mg|mcg|micrograms?|g|units?|iu|ml|tablets?|capsules?)?';
    $out = [];
    if (preg_match("/\b(?:from|start(?:ing)?(?: at| on| with)?)\s+$num/", $t, $m)) {
        $out['start'] = $m[1];
    }
    if (preg_match("/\b(up|increas\w*|rais\w*|titrat\w*|go up|down|reduc\w*|decreas\w*|lower\w*|taper\w*|cut\w*|wean\w*|go down)\s+(?:the dose\s+)?(?:by\s+)?$num/", $t, $m)) {
        $out['step'] = $m[2];
        $out['direction'] = preg_match('/^(up|increas|rais|titrat|go up)/', $m[1]) ? 'up' : 'down';
    }
    if (preg_match('/\bevery\s+(\d+)?\s*(day|week|fortnight|month)s?\b|\b(daily|weekly|fortnightly|a week|a day|a fortnight)\b/', $t, $m)) {
        $word = $m[2] ?? '';
        $word = $word !== '' ? $word : match ($m[3] ?? '') { 'daily', 'a day' => 'day', 'fortnightly', 'a fortnight' => 'fortnight', default => 'week' };
        $n = isset($m[1]) && $m[1] !== '' ? (int) $m[1] : 1;
        [$out['every'], $out['every_unit']] = match ($word) {
            'day' => [(string) $n, 'days'],
            'fortnight' => [(string) ($n * 2), 'weeks'],
            'month' => [(string) ($n * 4), 'weeks'],
            default => [(string) $n, 'weeks'],
        };
    }
    if (preg_match("/\b(?:to|until|up to|down to|reaching|target(?: of)?)\s+$num/", $t, $m)) {
        $out['target'] = $m[1];
    } elseif (preg_match('/\b(?:to|until)\s+(?:zero|nothing|none|stop\w*|off)\b|\bstop(?:ping)?\b/', $t)) {
        $out['target'] = '0';
    }
    return $out;
}

/**
 * The plan's steps. @return array{0: list<array{from: DateTimeImmutable, to: ?DateTimeImmutable, amount: float}>, 1: ?string} [steps, error]
 * The last step is open-ended, unless the target is 0: then the step before it is the last, and the medicine stops.
 */
function dose_plan_steps(float $start, float $step, float $target, int $everyDays, DateTimeImmutable $from): array
{
    if ($start <= 0) {
        return [[], 'Enter the amount a day to start with.'];
    }
    if ($target < 0) {
        return [[], 'Enter the amount to reach, or 0 to stop.'];
    }
    if ($start != $target && $step <= 0) {
        return [[], 'Enter how much to change it by each time.'];
    }
    if ($everyDays < 1 || $everyDays > 365) {
        return [[], 'Enter how often to change it, from every day to every 52 weeks.'];
    }
    $up = $target > $start;
    $amounts = [$start];
    $a = $start;
    while (abs($a - $target) > 1e-9) {
        $a = $up ? min($target, $a + $step) : max($target, $a - $step);
        $amounts[] = round($a, 4);
        if (count($amounts) > DOSE_PLAN_MAX_STEPS) {
            return [[], 'That makes more than ' . DOSE_PLAN_MAX_STEPS . ' steps: check the amounts, or make the steps bigger.'];
        }
    }
    $steps = [];
    foreach ($amounts as $i => $amount) {
        $steps[] = ['from' => $from->modify('+' . ($i * $everyDays) . ' days'), 'to' => null, 'amount' => $amount];
        if ($i > 0) {
            $steps[$i - 1]['to'] = $steps[$i]['from']->modify('-1 day');
        }
    }
    return [$steps, null];
}

/**
 * One day's amount, in dose units, split across n dose times in multiples of $quantum: later doses get any extra.
 * @return float[]|null per time (0 = none then), or null if it doesn't split into whole (or half) units
 */
function dose_plan_split(float $units, int $n, float $quantum): ?array
{
    $k = $units / $quantum;
    if ($n < 1 || abs($k - round($k)) > 1e-6) {
        return null;
    }
    $k = (int) round($k);
    $base = intdiv($k, $n);
    $extra = $k % $n;
    $out = [];
    for ($i = 0; $i < $n; $i++) {
        $out[] = ($base + ($i >= $n - $extra ? 1 : 0)) * $quantum;
    }
    return $out;
}

/** "200 mg", "1.5 tablets". */
function dose_plan_amount_text(float $amount, string $unit): string
{
    return in_array($unit, ['mg', 'mcg', 'g', 'units', 'iu'], true) ? num($amount) . ' ' . $unit : dose_label($amount, $unit);
}

/** The medicine's daily dose times (plain daily schedules only) and today's amount a day in dose units; null if its schedule can't be planned. */
function dose_plan_current(array $med, string $todayYmd): ?array
{
    $rows = editing_schedules((int) $med['id'], $todayYmd);
    $active = array_values(array_filter($rows, fn ($s) => ($s['valid_from'] === null || $s['valid_from'] <= $todayYmd)));
    foreach ($rows as $s) {
        if (!empty($s['every_days']) || !empty($s['cycle_phase'])) {
            return null; // every few days or weeks, or cycle days: change those in the medicine's own form
        }
    }
    $times = array_values(array_unique(array_map(fn ($s) => substr($s['dose_time'], 0, 5), $active ?: $rows)));
    sort($times);
    return ['times' => $times ?: ['08:00'], 'per_day' => daily_usage($med, $active, $todayYmd)];
}

/**
 * Write the plan: the current schedule ends the day before it starts, and each step becomes dose times
 * valid between its dates. A taper to 0 sets the medicine's end date. Records each change in its history.
 * @param list<array{from: DateTimeImmutable, to: ?DateTimeImmutable, amount: float}> $steps
 */
function dose_plan_apply(int $userId, array $med, array $steps, array $times, float $perUnit, string $planUnit, float $quantum, string $summary): void
{
    $medId = (int) $med['id'];
    $start = $steps[0]['from']->format('Y-m-d');
    $dayBefore = $steps[0]['from']->modify('-1 day')->format('Y-m-d');
    $current = dose_plan_current($med, local_today()->format('Y-m-d'));
    transaction(function () use ($medId, $userId, $med, $steps, $times, $perUnit, $planUnit, $quantum, $summary, $start, $dayBefore, $current) {
        foreach (q('SELECT * FROM medication_schedules WHERE medication_id = ? AND (valid_to IS NULL OR valid_to >= ?)', [$medId, $start])->fetchAll() as $s) {
            if ($s['valid_from'] !== null && $s['valid_from'] >= $start) {
                q('DELETE FROM medication_schedules WHERE id = ?', [$s['id']]); // a later plan or change: replaced by this one
            } else {
                q('UPDATE medication_schedules SET valid_to = ? WHERE id = ?', [$dayBefore, $s['id']]);
            }
        }
        $last = null;
        foreach ($steps as $i => $st) {
            if ($st['amount'] <= 0) {
                break; // stopping
            }
            $last = $st;
            $split = dose_plan_split($st['amount'] / $perUnit, count($times), $quantum);
            foreach ($times as $j => $time) {
                if ($split[$j] > 0) {
                    q('INSERT INTO medication_schedules (medication_id, dose_time, dose_amount, days_mask, valid_from, valid_to) VALUES (?, ?, ?, 127, ?, ?)',
                        [$medId, $time . ':00', $split[$j], $st['from']->format('Y-m-d'), $st['to']?->format('Y-m-d')]);
                }
            }
        }
        $stopsOn = end($steps)['amount'] <= 0 ? end($steps)['from'] : null;
        if ($stopsOn) {
            q('UPDATE medications SET end_date = ? WHERE id = ?', [($last ? $last['to'] : $stopsOn->modify('-1 day'))->format('Y-m-d'), $medId]);
        }
        $before = $current ? $current['per_day'] * $perUnit : null;
        record_med_change($userId, $medId, $start, $before !== null && $steps[0]['amount'] < $before ? 'decreased' : 'increased',
            'Dose plan: ' . $summary . '. ' . dose_plan_amount_text($steps[0]['amount'], $planUnit) . ' a day from ' . $steps[0]['from']->format('j M Y'));
        foreach (array_slice($steps, 1) as $i => $st) {
            if ($st['amount'] <= 0) {
                record_med_change($userId, $medId, $st['from']->format('Y-m-d'), 'stopped', 'Stopped at the end of the dose plan');
                break;
            }
            $prev = $steps[$i]['amount'];
            record_med_change($userId, $medId, $st['from']->format('Y-m-d'), $st['amount'] > $prev ? 'increased' : 'decreased',
                ($st['amount'] > $prev ? 'Increased' : 'Decreased') . ' to ' . dose_plan_amount_text($st['amount'], $planUnit) . ' a day (dose plan)');
        }
    });
}
