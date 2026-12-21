<?php
declare(strict_types=1);

/*
 * Weight-loss injections: GLP-1 medicines such as Mounjaro (tirzepatide) and Wegovy (semaglutide)
 * (a Care category, care.php?area=glp1; see conditions.php).
 * - Injection log with the dose and site, a suggested next site, and where you are in the dose steps
 *   (at least 4 weeks on each).
 * - Side effects and when to get help (pancreatitis, gallbladder, dehydration); missed doses
 *   (Mounjaro: within 4 days; Wegovy: within 5 days, from the leaflets).
 * - MHRA (June 2025): tirzepatide can make the pill less effective in people who are overweight, so a
 *   non-oral method or condoms for 4 weeks after starting and after each dose increase. Not in
 *   pregnancy or breastfeeding; stop at least 1 month (Mounjaro) or 2 months (Wegovy) before trying.
 * - Hypos with insulin or a sulfonylurea; weight from Readings.
 */

const GLP_SITES = ['tummy_l' => 'Tummy, left', 'tummy_r' => 'Tummy, right', 'thigh_l' => 'Thigh, left', 'thigh_r' => 'Thigh, right', 'arm_l' => 'Upper arm, left', 'arm_r' => 'Upper arm, right'];
const GLP_STEPS = ['mounjaro' => [2.5, 5, 7.5, 10, 12.5, 15], 'wegovy' => [0.25, 0.5, 1, 1.7, 2.4]];
const GLP_SIDE_EFFECTS = ['nausea' => 'Feeling sick', 'vomiting' => 'Being sick', 'diarrhoea' => 'Diarrhoea', 'constipation' => 'Constipation', 'reflux' => 'Indigestion or reflux',
    'tired' => 'Tiredness', 'dizzy' => 'Dizziness', 'hair' => 'Hair thinning', 'tummy_pain' => 'Tummy pain'];

const GLP_PROFILE = [
    'medicine'     => ['Medicine', 'select', ['mounjaro' => 'Mounjaro (tirzepatide)', 'wegovy' => 'Wegovy (semaglutide)', 'other' => 'Another GLP-1 medicine']],
    'started_on'   => ['Started on', 'date'],
    'start_weight' => ['Weight when I started', 'number', [20, 400, 0.1, 'kg']],
    'goal_weight'  => ['Goal weight', 'number', [20, 400, 0.1, 'kg']],
    'source'       => ['Prescribed by', 'select', ['nhs' => 'NHS (GP or weight management service)', 'private' => 'Private or online pharmacy']],
    'pharmacy'     => ['Pharmacy or service', 'text', 100],
];
const GLP_EVENTS = [
    'injection' => ['label' => 'Log an injection', 'saved' => 'Injection logged.', 'amount' => 'dose', 'fields' => [
        'dose' => ['Dose', 'number', [0, 20, 0.05, 'mg']],
        'site' => ['Where', 'select', GLP_SITES],
    ]],
    'side_effect' => ['label' => 'Log side effects', 'saved' => 'Saved.', 'fields' => [
        'severity' => ['How bad', 'select', [1 => 'Mild', 2 => 'Moderate', 3 => 'Severe']],
        'effects'  => ['Side effects', 'checks', GLP_SIDE_EFFECTS],
    ]],
];

// "Add as a medicine": a weekly schedule in Meds, so the injection ticks off on Today with the site rotated
// (medication_edit.php?preset=..., through hormone_preset()). The strength is left for the prescription.
const GLP1_PRESETS = [
    'glp_mounjaro' => ['label' => 'Mounjaro (weekly)', 'name' => 'Mounjaro (tirzepatide)', 'form' => 'injection', 'unit' => 'injection', 'time' => '09:00', 'amount' => 1,
        'instructions' => 'Once a week on the same day. Rotate injection sites. Missed: take within 4 days, otherwise skip it'],
    'glp_wegovy'   => ['label' => 'Wegovy (weekly)', 'name' => 'Wegovy (semaglutide)', 'form' => 'injection', 'unit' => 'injection', 'time' => '09:00', 'amount' => 1,
        'instructions' => 'Once a week on the same day. Rotate injection sites. Missed: take within 5 days, otherwise skip it'],
];

/**
 * Injections, newest first: the diary's, and doses of a GLP-1 medicine ticked off in Meds (marked 'source' => the medicine,
 * with the dose from its strength when it was taken, and the site if it is one of GLP_SITES).
 */
function glp_injections(int $userId, array $meds): array
{
    $events = care_events($userId, 'glp1', 'injection');
    $glp = [];
    foreach (meds_matching($meds, GLP1_PATTERN) as $m) {
        $glp[(int) $m['id']] = $m;
    }
    if (!$glp) {
        return $events;
    }
    $logs = q("SELECT * FROM dose_logs WHERE user_id = ? AND status = 'taken' AND medication_id IN (" . implode(',', array_keys($glp)) . ') ORDER BY taken_at DESC LIMIT 300', [$userId])->fetchAll();
    foreach ($logs as $d) {
        $med = $glp[(int) $d['medication_id']];
        $dose = preg_match('/(\d+(?:\.\d+)?)\s*mg/i', (string) ($d['strength'] ?? $med['strength'] ?? ''), $mm) ? (float) $mm[1] : null;
        $events[] = ['id' => 0, 'user_id' => $userId, 'area' => 'glp1', 'kind' => 'injection', 'happened_at' => $d['taken_at'], 'amount' => $dose, 'notes' => null,
            'details' => array_filter(['dose' => $dose, 'site' => isset(GLP_SITES[(string) $d['site']]) ? $d['site'] : null], fn ($v) => $v !== null), 'source' => $med['name']];
    }
    usort($events, fn ($a, $b) => strcmp($b['happened_at'], $a['happened_at']));
    return $events;
}

/** "Same again" for an injection: the same dose, at the next site. */
function glp_repeat_details(int $userId, string $kind, array $details): array
{
    if ($kind === 'injection') {
        $details['site'] = glp_next_site(glp_injections($userId, user_medications($userId)));
    }
    return $details;
}

/** mounjaro | wegovy | other | null: from the settings, or from Meds. */
function glp_medicine(array $profile, array $meds): ?string
{
    return match (true) {
        !empty($profile['medicine']) => $profile['medicine'],
        (bool) meds_matching($meds, TIRZEPATIDE_PATTERN) => 'mounjaro',
        (bool) meds_matching($meds, SEMAGLUTIDE_PATTERN) => 'wegovy',
        (bool) meds_matching($meds, GLP1_PATTERN) => 'other',
        default => null,
    };
}

/** The current dose and when it began (the first injection at it, after a different dose). @return array{0: ?float, 1: ?string} */
function glp_current_dose(array $injections): array
{
    $dose = null;
    $since = null;
    foreach ($injections as $e) { // newest first
        if ($e['amount'] === null) {
            continue;
        }
        if ($dose === null) {
            $dose = (float) $e['amount'];
        } elseif ((float) $e['amount'] !== $dose) {
            break;
        }
        $since = $e['happened_at'];
    }
    return [$dose, $since];
}

/** The site used longest ago (or never). */
function glp_next_site(array $injections): string
{
    $last = [];
    foreach ($injections as $e) {
        $s = $e['details']['site'] ?? null;
        if ($s !== null && !isset($last[$s])) {
            $last[$s] = $e['happened_at'];
        }
    }
    foreach (array_keys(GLP_SITES) as $s) {
        if (!isset($last[$s])) {
            return $s;
        }
    }
    asort($last);
    return (string) array_key_first($last);
}

function glp_warnings(array $user, array $meds, ?string $medicine, array $injections, DateTimeImmutable $today): array
{
    $out = [];
    $glp = meds_matching($meds, GLP1_PATTERN);
    $name = $glp ? med_names($glp) : match ($medicine) { 'mounjaro' => 'Mounjaro', 'wegovy' => 'Wegovy', default => 'a GLP-1 medicine' };
    if ($medicine === null) {
        return $out;
    }
    $pill = meds_matching($meds, PILL_PATTERN);
    if ($medicine === 'mounjaro' && could_be_pregnant($user)) {
        [, $since] = glp_current_dose($injections);
        $until = $since ? (new DateTimeImmutable(local_time($since, 'Y-m-d'), $today->getTimezone()))->modify('+4 weeks') : null;
        $text = 'Mounjaro can make the contraceptive pill less effective. For 4 weeks after starting and for 4 weeks after each dose increase, use a non-oral method (such as a coil or implant) or condoms as well.';
        if ($pill && $until && $until > $today) {
            $out[] = ['bad', 'You take ' . med_names($pill) . '. ' . $text . ' From your injection log, that is until ' . $until->format('j F') . '.'];
        } elseif ($pill) {
            $out[] = ['warn', 'You take ' . med_names($pill) . '. ' . $text];
        } else {
            $out[] = ['info', $text . ' Being sick or having diarrhoea can also stop the pill working.'];
        }
    }
    if (could_be_pregnant($user)) {
        $out[] = ['info', "Don't use $name if you are pregnant, trying to get pregnant or breastfeeding. Stop at least " . ($medicine === 'wegovy' ? '2 months' : ($medicine === 'mounjaro' ? '1 month' : '1 to 2 months (check the leaflet)'))
            . ' before trying for a baby. If you get pregnant, stop it and tell your prescriber.'];
    }
    if ($risk = array_merge(meds_matching($meds, INSULIN_PATTERN), meds_matching($meds, SULFONYLUREA_PATTERN))) {
        $out[] = ['warn', 'With ' . med_names($risk) . ", $name makes hypos (low blood sugar) more likely. Check your blood sugar more often, and ask whether the dose of " . med_names($risk) . ' should be lowered.'];
    }
    return $out;
}

function glp_handle_post(array $user, DateTimeImmutable $today): void
{
    if (post('action') === 'glp_weight') {
        $kg = is_numeric(post('kg')) ? (float) post('kg') : 0;
        if ($kg < 20 || $kg > 400) {
            flash('error', 'Enter your weight in kg.');
        } elseif (add_reading((int) $user['id'], 'weight', $kg)) {
            flash('success', 'Weight saved to Readings.');
        } else {
            flash('error', "Readings haven't been shared with you to change.");
        }
        redirect(condition_return('care.php?area=glp1#glp1-weight'));
    }
}

/** The GLP-1 sections at the top of care.php?area=glp1. */
function glp_sections(array $user, DateTimeImmutable $today): void
{
    $uid = (int) $user['id'];
    $canEdit = share_can('care', 'edit');
    $profile = care_profile($uid, 'glp1');
    $meds = user_medications($uid);
    $medicine = glp_medicine($profile, $meds);
    $injections = glp_injections($uid, $meds);
    $effects = care_events($uid, 'glp1', 'side_effect');
    [$dose, $since] = glp_current_dose($injections);
    $steps = $medicine !== null ? (GLP_STEPS[$medicine] ?? null) : null;
    $weeksOn = $since ? intdiv(days_since(local_time($since, 'Y-m-d'), $today), 7) : null;
    $next = $steps && $dose !== null ? current(array_filter($steps, fn ($s) => $s > $dose + 0.001)) : false;
    $lastInjection = $injections[0] ?? null;
    $daysSince = $lastInjection ? days_since(local_time($lastInjection['happened_at'], 'Y-m-d'), $today) : null;
    $weights = recent_readings($uid, 'weight', 400);
    $start = $profile['start_weight'] ?? ($weights ? (float) end($weights)['value1'] : null);
    $now = $weights ? (float) $weights[0]['value1'] : null;
    $severe = array_filter($effects, fn ($e) => (int) ($e['details']['severity'] ?? 0) === 3 && $e['happened_at'] >= gmdate('Y-m-d H:i:s', time() - 14 * 86400));
    condition_help_box('Get help straight away', 'Go to A&amp;E or call 999 for severe tummy pain that won\'t go away, especially if it spreads to your back (it can be pancreatitis). '
        . 'Call 111 or your GP for pain under your right ribs, yellow skin or eyes, or being sick so often you can\'t keep fluids down. '
        . 'Tell the team before any operation or sedation that you take this medicine.');
    condition_warnings(glp_warnings($user, $meds, $medicine, $injections, $today));
    if ($severe) {
        condition_warnings([['warn', 'You logged severe side effects in the last 2 weeks. Speak to your prescriber before your next dose: they may keep you on a lower dose for longer.']]);
    }
    ?>
<section class="card" id="glp1-injection">
    <h2>Injections</h2>
    <div class="tiles">
        <div class="tile"><span class="tile-label">Current dose</span><span class="tile-value"><?= $dose === null ? '&ndash;' : h(num($dose)) ?></span><span class="tile-meta"><?= $dose === null ? 'none logged' : 'mg' . ($weeksOn !== null ? ", $weeksOn week" . ($weeksOn === 1 ? '' : 's') : '') ?></span></div>
        <div class="tile"><span class="tile-label">Last injection</span><span class="tile-value"><?= $daysSince === null ? '&ndash;' : $daysSince ?></span><span class="tile-meta"><?= $daysSince === null ? '' : ($daysSince === 1 ? 'day ago' : 'days ago') ?></span></div>
        <div class="tile"><span class="tile-label">Next site</span><span class="tile-value small"><?= h(GLP_SITES[glp_next_site($injections)]) ?></span><span class="tile-meta">used longest ago</span></div>
    </div>
    <?php if ($daysSince !== null && $daysSince >= 7): ?>
    <p class="flash flash-warning">Your last logged injection was <?= $daysSince ?> days ago.
        <?= $medicine === 'wegovy' ? 'For Wegovy, if it is within 5 days of the missed dose, take it now; otherwise skip it and take the next one on your usual day.'
            : ($medicine === 'mounjaro' ? 'For Mounjaro, if it is within 4 days of the missed dose, take it now; otherwise skip it and take the next one on your usual day.' : 'Check the leaflet for what to do about a missed dose.') ?>
        If you have missed 2 or more weeks, ask your prescriber before restarting: you may need a lower dose.</p>
    <?php endif; ?>
    <?php if ($steps): ?>
    <p class="small">Dose steps: <?= h(implode(' → ', array_map(fn ($s) => num($s) . ' mg', $steps))) ?>, at least 4 weeks on each.
        <?php if ($next !== false && $weeksOn !== null && $weeksOn >= 4): ?>You've been on <?= h(num($dose)) ?> mg for <?= $weeksOn ?> weeks: if you're coping well, your prescriber may move you up to <?= h(num($next)) ?> mg. Staying on a dose that works is fine too.<?php endif; ?></p>
    <?php endif; ?>
    <?php condition_diary('glp1', 'injection', $injections, $canEdit, 8); ?>
    <?php if (!meds_matching($meds, GLP1_PATTERN) && share_can('doses', 'edit')): ?>
    <p class="small">Or add it to Meds as a weekly medicine: it then ticks off on Today, with the injection site rotated for you, and shows here.
        <?php foreach (GLP1_PRESETS as $key => $p): ?><a class="btn btn-small" href="<?= h(url('medication_edit.php?preset=' . $key)) ?>">Add <?= h($p['label']) ?></a> <?php endforeach; ?></p>
    <?php elseif (meds_matching($meds, GLP1_PATTERN)): ?>
    <p class="muted small">Doses ticked off in Meds are included, with the dose from the medicine's strength at the time. Change the strength in Meds when your dose goes up.</p>
    <?php endif; ?>
    <p class="small">Inject on the same day each week, into the tummy, thigh or upper arm, using a different spot each time. Keep pens in the fridge until you start them (check the leaflet for how long they keep out of it).
        Only get it from a registered pharmacy: the MHRA has found fake pens sold online and through social media.</p>
</section>

<section class="card" id="glp1-side_effect">
    <h2>Side effects</h2>
    <p class="small">Feeling sick, diarrhoea and constipation are common, especially after a dose increase, and usually settle. Eat smaller meals, stop when you feel full, avoid fatty food and drink plenty of water.</p>
    <?php condition_diary('glp1', 'side_effect', $effects, $canEdit, 6); ?>
</section>

<section class="card" id="glp1-weight">
    <h2>Weight</h2>
    <?php if ($now !== null): ?>
    <div class="tiles">
        <div class="tile"><span class="tile-label">Now</span><span class="tile-value"><?= h(num($now)) ?></span><span class="tile-meta">kg, <?= h(local_time($weights[0]['recorded_at'], 'j M')) ?></span></div>
        <?php if ($start): $lost = $start - $now; ?>
        <div class="tile"><span class="tile-label">Change</span><span class="tile-value"><?= h(($lost > 0 ? '−' : '+') . num(abs(round($lost, 1)))) ?></span><span class="tile-meta">kg (<?= h(num(round(100 * abs($lost) / $start, 1))) ?>%)</span></div>
        <?php endif; ?>
        <?php if (!empty($profile['goal_weight'])): ?>
        <div class="tile"><span class="tile-label">To goal</span><span class="tile-value"><?= h(num(max(0, round($now - (float) $profile['goal_weight'], 1)))) ?></span><span class="tile-meta">kg</span></div>
        <?php endif; ?>
    </div>
    <?php else: ?><p class="small">No weights in Readings yet.</p><?php endif; ?>
    <?php if ($canEdit && readings_writable()): ?>
    <form method="post" class="inline-form"><?= csrf_field() ?><input type="hidden" name="action" value="glp_weight">
        <label>Weight today <input type="number" name="kg" min="20" max="400" step="0.1" inputmode="decimal" required> kg</label>
        <button class="btn btn-small btn-primary" type="submit">Save</button></form>
    <?php endif; ?>
    <p class="small">Weigh yourself at the same time of day, on the same scales. <a href="<?= h(url('readings.php?metric=weight')) ?>">All weights</a>.
        Keep up protein and strength exercise while losing weight, to hold on to muscle.</p>
</section>
    <?php
    condition_profile_card('glp1', 'Your treatment', $profile, $canEdit);
}
