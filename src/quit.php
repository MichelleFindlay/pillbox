<?php
declare(strict_types=1);

/*
 * Stopping smoking and cutting down on alcohol (a Care category, care.php?area=quit; see conditions.php).
 * - Smoking: quit date, days smoke-free, cigarettes not smoked, money saved, what is helping (NRT,
 *   vaping, medicines, the local stop smoking service), slips, and the NHS health milestones.
 * - Alcohol: a drinks diary in units (NHS unit values), the week against 14 units, drink-free days,
 *   and a warning not to stop suddenly if dependent.
 * - Lung health checks for people aged 55 to 74 who have ever smoked (an opt-in in the health profile).
 */

// NHS unit values.
const QUIT_DRINKS = [
    'pint_low'    => 'Pint of lower-strength beer or cider (3.6%)',
    'pint'        => 'Pint of higher-strength beer or cider (5.2%)',
    'can'         => 'Can of beer or cider (440ml, 5.5%)',
    'bottle_beer' => 'Bottle of beer (330ml, 5%)',
    'wine_small'  => 'Small glass of wine (125ml, 12%)',
    'wine'        => 'Standard glass of wine (175ml, 12%)',
    'wine_large'  => 'Large glass of wine (250ml, 12%)',
    'wine_bottle' => 'Bottle of wine (750ml, 12%)',
    'single'      => 'Single spirit (25ml, 40%)',
    'double'      => 'Double spirit (50ml, 40%)',
    'alcopop'     => 'Alcopop (275ml, 5.5%)',
];
const QUIT_DRINK_UNITS = ['pint_low' => 2.0, 'pint' => 3.0, 'can' => 2.4, 'bottle_beer' => 1.7, 'wine_small' => 1.5, 'wine' => 2.1, 'wine_large' => 3.0,
    'wine_bottle' => 9.0, 'single' => 1.0, 'double' => 2.0, 'alcopop' => 1.5];
const QUIT_TRIGGERS = ['stress' => 'Stress', 'drinking' => 'Drinking alcohol', 'others' => 'Others smoking', 'meals' => 'After a meal', 'bored' => 'Boredom', 'coffee' => 'With coffee', 'craving' => 'Strong craving'];
// NHS: what happens after you stop. [hours, what].
const QUIT_MILESTONES = [[0.34, 'Pulse rate back to normal'], [8, 'Oxygen levels recover, and carbon monoxide in the blood halves'],
    [48, 'Carbon monoxide gone; lungs start clearing mucus; taste and smell improve'], [72, 'Breathing easier, and more energy'],
    [24 * 14, 'Circulation improving (2 to 12 weeks)'], [24 * 91, 'Coughs, wheezing and breathing problems improving (3 to 9 months)'],
    [24 * 365, 'Risk of a heart attack about half that of a smoker'], [24 * 3652, 'Risk of dying from lung cancer about half that of a smoker']];

const QUIT_PROFILE = [
    'quit_date'   => ['My quit date (smoking)', 'date'],
    'per_day'     => ['Cigarettes I smoked a day', 'number', [0, 100, 1, 'a day']],
    'pack_price'  => ['Price of a pack of 20', 'number', [0, 50, 0.01, '£']],
    'helping'     => ['What is helping me', 'checks', ['patch' => 'Nicotine patches', 'short' => 'Gum, lozenges, spray or inhalator', 'vape' => 'Vaping',
        'medicine' => 'Varenicline or cytisine', 'service' => 'Stop smoking service', 'app' => 'An app or online support']],
    'alcohol_goal' => ['My alcohol limit', 'number', [0, 100, 1, 'units a week']],
];
const QUIT_EVENTS = [
    'drink' => ['label' => 'Log a drink', 'saved' => 'Drink logged.', 'fields' => [
        'drink' => ['Drink', 'select', QUIT_DRINKS],
        'count' => ['How many', 'number', [1, 30, 1, 'drinks']],
        'units' => ['or the units, if you know them', 'number', [0, 100, 0.1, 'units']],
    ]],
    'slip' => ['label' => 'Log a slip', 'saved' => 'Saved. A slip doesn\'t undo your progress: think about what led to it, and carry on from your quit date.', 'amount' => 'count', 'fields' => [
        'count'    => ['Cigarettes', 'number', [1, 60, 1, 'cigarettes']],
        'triggers' => ['What led to it', 'checks', QUIT_TRIGGERS],
    ]],
];

/** Units for a drink entry: as typed, or from the drink and how many. */
function quit_event_amount(string $kind, array $details, ?float $amount): ?float
{
    if ($kind !== 'drink') {
        return $amount;
    }
    if (isset($details['units'])) {
        return (float) $details['units'];
    }
    return isset($details['drink']) ? round(QUIT_DRINK_UNITS[$details['drink']] * (float) ($details['count'] ?? 1), 1) : null;
}

/** Units on each local day between two dates: [Y-m-d => units]. */
function quit_units_by_day(array $drinks, DateTimeImmutable $from, DateTimeImmutable $to): array
{
    $days = [];
    for ($d = $from; $d <= $to; $d = $d->modify('+1 day')) {
        $days[$d->format('Y-m-d')] = 0.0;
    }
    foreach ($drinks as $e) {
        $day = local_time($e['happened_at'], 'Y-m-d');
        if (isset($days[$day])) {
            $days[$day] += (float) $e['amount'];
        }
    }
    return $days;
}

/** The quitting sections at the top of care.php?area=quit. */
function quit_sections(array $user, DateTimeImmutable $today): void
{
    $uid = (int) $user['id'];
    $canEdit = share_can('care', 'edit');
    $profile = care_profile($uid, 'quit');
    $slips = care_events($uid, 'quit', 'slip');
    $drinks = care_events($uid, 'quit', 'drink', gmdate('Y-m-d H:i:s', $today->modify('-60 days')->getTimestamp()));
    $quit = !empty($profile['quit_date']) ? new DateTimeImmutable($profile['quit_date'], $today->getTimezone()) : null;
    $days = $quit ? days_since($profile['quit_date'], $today) : null;
    $slipsSince = $quit ? array_filter($slips, fn ($e) => local_time($e['happened_at'], 'Y-m-d') >= $profile['quit_date']) : [];
    $lastSlip = $slipsSince ? days_since(local_time(reset($slipsSince)['happened_at'], 'Y-m-d'), $today) : null;
    $notSmoked = $days !== null && $days > 0 && !empty($profile['per_day']) ? max(0, (int) round($days * (float) $profile['per_day'] - array_sum(array_column($slipsSince, 'amount')))) : null;
    $saved = $notSmoked !== null && !empty($profile['pack_price']) ? $notSmoked / 20 * (float) $profile['pack_price'] : null;
    $hours = $quit && $days >= 0 ? (time() - $quit->getTimestamp()) / 3600 : null;
    $week = quit_units_by_day($drinks, $today->modify('-6 days'), $today);
    $weekUnits = array_sum($week);
    $dryDays = count(array_filter($week, fn ($u) => $u == 0));
    $limit = (float) ($profile['alcohol_goal'] ?? 14);
    $heavyDay = array_filter($week, fn ($u) => $u > 6);
    $age = user_age($user);
    $nation = user_nation($user);
    $service = ['sco' => 'Quit Your Way Scotland (0800 84 84 84) is free', 'wal' => 'Help Me Quit (0800 085 2219) is free', 'ni' => 'Your local stop smoking service is free (find one at stopsmokingni.info, or ask a pharmacy)'][$nation]
        ?? 'Your local stop smoking service is free';
    condition_help_box('Get help', h($service) . ', and you are about 3 times as likely to quit with their support and stop smoking medicines or nicotine replacement. '
        . 'If you drink a lot every day and get shaking, sweating, anxiety or sickness when you stop, <strong>don\'t stop suddenly</strong>: alcohol withdrawal can be dangerous. Talk to your GP first.');
    ?>
<section class="card" id="quit-slip">
    <h2>Smoking</h2>
    <?php if ($quit && $days >= 0): ?>
    <div class="tiles">
        <div class="tile"><span class="tile-label">Smoke-free</span><span class="tile-value"><?= $days ?></span><span class="tile-meta"><?= $days === 1 ? 'day' : 'days' ?> since <?= h($quit->format('j M Y')) ?></span></div>
        <?php if ($notSmoked !== null): ?><div class="tile"><span class="tile-label">Not smoked</span><span class="tile-value"><?= number_format($notSmoked) ?></span><span class="tile-meta">cigarettes</span></div><?php endif; ?>
        <?php if ($saved !== null): ?><div class="tile"><span class="tile-label">Saved</span><span class="tile-value">£<?= number_format($saved, 0) ?></span><span class="tile-meta">so far</span></div><?php endif; ?>
    </div>
    <?php if ($lastSlip !== null): ?><p class="small"><?= count($slipsSince) ?> slip<?= count($slipsSince) === 1 ? '' : 's' ?> since your quit date, the last <?= $lastSlip === 0 ? 'today' : ($lastSlip === 1 ? 'yesterday' : "$lastSlip days ago") ?>. Keep going: most people who quit have slipped along the way.</p><?php endif; ?>
    <ul class="plain small"><?php foreach (QUIT_MILESTONES as [$h, $what]): ?>
        <li><?= $hours >= $h ? '&#x2705;' : '&#x2B1C;' ?> <?= h($what) ?></li>
    <?php endforeach; ?></ul>
    <?php elseif ($quit): ?>
    <p>Your quit date is <strong><?= h($quit->format('l j F')) ?></strong>, in <?= -$days ?> day<?= $days === -1 ? '' : 's' ?>. Get your nicotine replacement or vape ready, and tell people around you.</p>
    <?php else: ?>
    <p class="small">Set a quit date below to count your smoke-free days and the money you save.</p>
    <?php endif; ?>
    <p class="small">Combining a patch with a faster product (gum, lozenge, spray or inhalator), or using a vape, works better than willpower alone. Vaping isn't risk-free, but it is far less harmful than smoking.
        Varenicline and cytisine are stop smoking tablets you can get on prescription.</p>
    <?php condition_diary('quit', 'slip', $slips, $canEdit, 5); ?>
    <?php if ($age !== null && $age >= 55 && $age <= 74 && !in_array('lung', explode(',', (string) ($user['screening_programmes'] ?? '')), true)): ?>
    <p class="small">If you have ever smoked and are 55 to 74, you can be invited for an NHS lung health check. <a href="<?= h(url('account.php#health-profile')) ?>">Tick lung screening in your health profile</a> to keep track of it.</p>
    <?php endif; ?>
</section>

<section class="card" id="quit-drink">
    <h2>Alcohol</h2>
    <div class="tiles">
        <div class="tile"><span class="tile-label">Units</span><span class="tile-value<?= $weekUnits > $limit ? ' warn' : '' ?>"><?= h(num(round($weekUnits, 1))) ?></span><span class="tile-meta">last 7 days (limit <?= h(num($limit)) ?>)</span></div>
        <div class="tile"><span class="tile-label">Drink-free days</span><span class="tile-value"><?= $dryDays ?></span><span class="tile-meta">of the last 7</span></div>
    </div>
    <?php if ($weekUnits > 14): ?><p class="flash flash-warning">That is more than 14 units in a week. The NHS advises no more than 14 units a week, spread over 3 or more days, with several drink-free days.</p><?php endif; ?>
    <?php if ($heavyDay): ?><p class="small">More than 6 units in one day (<?= h(implode(', ', array_map(fn ($d) => (new DateTimeImmutable($d))->format('D j'), array_keys($heavyDay)))) ?>): drinking a lot in one go raises the risk of accidents and injuries.</p><?php endif; ?>
    <?php condition_diary('quit', 'drink', $drinks, $canEdit, 10); ?>
    <p class="small">14 units is about 6 pints of average-strength beer or 6 medium glasses of wine a week. <?= h(['eng' => 'Drinkline (0300 123 1110) is free and confidential.', 'wal' => 'DAN 24/7 (0808 808 2234) is free, confidential and open all day, every day.'][user_nation($user)]
        ?? 'Your GP can put you in touch with local alcohol support, and Alcoholics Anonymous (0800 917 7650) is free and open all day, every day.') ?></p>
</section>
    <?php
    condition_profile_card('quit', 'Your plan', $profile, $canEdit);
}
