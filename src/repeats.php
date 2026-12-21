<?php
/*
 * The repeat prescription calendar (repeats.php): when each repeat runs out, when to ask for it, and how
 * to line them up so they can all be ordered on one day ("synchronising" them, which GP practices and
 * pharmacies can do by issuing a one-off quantity of some medicines).
 *
 * The plan: the order day is the earliest "ask for it by" date. A repeat ordered then is ready about
 * REPEAT_READY_DAYS later. Each medicine then gets enough to last until the same day, one cycle (28,
 * 56 or 84 days) after that, so from then on they all run out together and can be ordered together.
 */

const REPEAT_READY_DAYS = 7;   // from asking to collecting: 2 working days at the GP, then the pharmacy
const REPEAT_CYCLES = [28 => '4 weeks', 56 => '8 weeks', 84 => '12 weeks'];
const REPEAT_CONTROLLED_MAX_DAYS = 30; // controlled drugs are usually limited to 30 days' supply

/** Medicines that come on a repeat: ongoing, prescribed (not bought), active. */
function repeat_medicines(int $userId): array
{
    return array_values(array_filter(user_medications($userId), fn ($m) => $m['is_active'] && $m['course'] === 'ongoing' && $m['supply_type'] !== 'otc'));
}

/**
 * Each repeat's dates, and the plan to line them up.
 * @return array{items: array, untracked: array, ordered: array, order_day: ?DateTimeImmutable, ready_day: ?DateTimeImmutable, cycle: int, next_days: DateTimeImmutable[]}
 */
function repeat_plan(int $userId, DateTimeImmutable $today, ?int $cycle = null): array
{
    $meds = repeat_medicines($userId);
    $schedules = schedules_by_medication(array_column($meds, 'id'), $today->format('Y-m-d'));
    $items = $untracked = $ordered = [];
    foreach ($meds as $m) {
        $usage = daily_usage($m, $schedules[$m['id']] ?? [], $today->format('Y-m-d'));
        if ($m['stock_count'] === null || $usage <= 0) {
            $untracked[] = $m;
            continue;
        }
        $days = (float) $m['stock_count'] / $usage;
        $rx = prescription_dates($m, $schedules[$m['id']] ?? [], $today);
        $item = ['med' => $m, 'usage' => $usage, 'days' => $days, 'runs_out' => $rx['runs_out'], 'request' => max($today, $rx['request']), 'late' => $rx['request'] < $today];
        if ($m['ordered_on'] || $m['rx_written']) {
            $ordered[] = $item; // already asked for: waiting to collect
            continue;
        }
        $items[] = $item;
    }
    usort($items, fn ($a, $b) => [$a['request'], $a['med']['name']] <=> [$b['request'], $b['med']['name']]);
    // The cycle: as asked, or the length most of them are prescribed for, or 4 weeks.
    if ($cycle === null || !isset(REPEAT_CYCLES[$cycle])) {
        $counts = array_count_values(array_filter(array_map(fn ($i) => (int) $i['med']['rx_days'], $items), fn ($d) => isset(REPEAT_CYCLES[$d])));
        arsort($counts);
        $cycle = $counts ? (int) array_key_first($counts) : 28;
    }
    $plan = ['items' => $items, 'untracked' => $untracked, 'ordered' => $ordered, 'order_day' => null, 'ready_day' => null, 'cycle' => $cycle, 'next_days' => []];
    if (!$items) {
        return $plan;
    }
    $orderDay = $items[0]['request'];
    $ready = $orderDay->modify('+' . REPEAT_READY_DAYS . ' days');
    $sinceToday = (int) $today->diff($ready)->days;
    foreach ($plan['items'] as &$i) {
        $left = $i['days'] - $sinceToday;      // days of supply left on the day the repeats are ready
        $i['left_at_ready'] = $left;
        $i['short'] = $left < 0;                // runs out before they're ready
        // Plenty left: it joins on a later order day, when it has less than a cycle's supply left.
        $skip = $left >= $cycle ? (int) floor($left / $cycle) : 0;
        $i['join_on'] = $skip ? $orderDay->modify('+' . ($skip * $cycle) . ' days') : null;
        $i['need_days'] = max(1, (int) ceil($cycle - max(0.0, $left - $skip * $cycle)));
        $i['need_qty'] = (float) ceil($i['need_days'] * $i['usage']);
        $i['usual_qty'] = $i['med']['rx_days'] ? (float) ceil((int) $i['med']['rx_days'] * $i['usage']) : null;
        $i['too_long'] = $i['med']['controlled'] && $i['need_days'] > REPEAT_CONTROLLED_MAX_DAYS;
    }
    unset($i);
    $plan['order_day'] = $orderDay;
    $plan['ready_day'] = $ready;
    for ($n = 1; $n <= 3; $n++) {
        $plan['next_days'][] = $orderDay->modify('+' . ($n * $cycle) . ' days');
    }
    return $plan;
}

/** "28 tablets": a quantity in the medicine's own units. */
function repeat_qty(array $med, float $qty): string
{
    return dose_label($qty, $med['dose_unit']);
}
