<?php
declare(strict_types=1);

/*
 * Heart failure, AF and blood thinners (a Care category, care.php?area=heart; see conditions.php).
 * - Daily weights (saved as Readings): a gain of about 2 kg over 3 days, or 1 kg overnight, can be fluid
 *   building up (NHS heart failure services), so contact the heart failure nurse.
 * - Symptoms of heart failure getting worse; cardiac rehabilitation.
 * - Blood thinners: missed doses by medicine (twice-daily apixaban and dabigatran within 6 hours,
 *   once-daily rivaroxaban and edoxaban within 12, warfarin the same day; NHS formularies), bleeding
 *   red flags and a bleeding log, and anti-inflammatory painkillers with blood thinners or heart failure.
 * - Blood pressure and pulse from Readings, with medicine changes, via Blood pressure.
 */

const HF_CONDITIONS = ['hf' => 'Heart failure', 'af' => 'Atrial fibrillation (AF)', 'clot' => 'A blood clot (DVT or PE)', 'valve' => 'Heart valve problem or replacement',
    'chd' => 'Heart attack, angina or stents'];
const HF_SYMPTOMS = ['breathless' => 'More breathless than usual', 'flat' => 'Breathless lying flat (more pillows)', 'night' => 'Waking up breathless',
    'swelling' => 'Swollen ankles, legs or tummy', 'tired' => 'Very tired', 'palpitations' => 'Palpitations', 'dizzy' => 'Dizzy or light-headed', 'cough' => 'Cough at night'];

const HF_PROFILE = [
    'conditions'   => ['My heart conditions', 'checks', HF_CONDITIONS],
    'dry_weight'   => ['My target ("dry") weight', 'number', [20, 400, 0.1, 'kg']],
    'fluid_limit'  => ['My fluid limit, if I have one', 'text', 60],
    'nurse_phone'  => ['Heart failure nurse or team phone', 'tel'],
    'clinic_phone' => ['Anticoagulation clinic phone', 'tel'],
    'rehab'        => ['Cardiac rehabilitation', 'select', ['not_offered' => 'Not offered yet', 'waiting' => 'Referred, waiting', 'doing' => 'Doing it now', 'done' => 'Finished', 'declined' => 'Decided not to']],
];
const HF_EVENTS = [
    'symptoms' => ['label' => 'Log symptoms', 'saved' => 'Saved.', 'fields' => [
        'symptoms' => ['Symptoms', 'checks', HF_SYMPTOMS],
    ]],
    'bleed' => ['label' => 'Log bleeding or bruising', 'saved' => 'Saved.', 'fields' => [
        'where'    => ['Where', 'select', ['nose' => 'Nosebleed', 'gums' => 'Gums', 'bruise' => 'Bruising', 'urine' => 'Blood in pee', 'stool' => 'Blood in poo or black poo',
            'vomit' => 'Being sick with blood', 'period' => 'Heavy period', 'cut' => 'A cut that kept bleeding', 'other' => 'Somewhere else']],
        'minutes'  => ['How long', 'number', [0, 600, 1, 'minutes']],
        'advice'   => ['Got medical advice', 'bool'],
    ]],
];

/** Fluid warnings from daily weights (newest first): [level, text] or null. */
function hf_weight_warning(array $weights): ?array
{
    if (count($weights) < 2) {
        return null;
    }
    $latest = $weights[0];
    $at = strtotime($latest['recorded_at']);
    $window = array_filter(array_slice($weights, 1), fn ($w) => strtotime($w['recorded_at']) >= $at - 3 * 86400 - 3600);
    if (!$window) {
        return null;
    }
    $gain3 = (float) $latest['value1'] - min(array_map(fn ($w) => (float) $w['value1'], $window));
    $day = array_filter($window, fn ($w) => strtotime($w['recorded_at']) >= $at - 36 * 3600);
    $gain1 = $day ? (float) $latest['value1'] - (float) end($day)['value1'] : 0;
    if ($gain3 >= 2) {
        return ['bad', 'Your weight has gone up by ' . num(round($gain3, 1)) . ' kg in 3 days. That can be fluid building up: contact your heart failure nurse or GP today. They may change your water tablets.'];
    }
    if ($gain1 >= 1) {
        return ['warn', 'Your weight has gone up by ' . num(round($gain1, 1)) . ' kg since the day before. Weigh yourself again tomorrow, and look out for swelling or breathlessness. Contact your heart failure nurse if it keeps going up.'];
    }
    return null;
}

/** What to do about a missed dose of each blood thinner the person takes. */
function hf_missed_dose_advice(array $meds): array
{
    $out = [];
    foreach (meds_matching($meds, ANTICOAGULANT_PATTERN) as $m) {
        $n = $m['name'];
        $out[trim($n . ' ' . $m['strength'])] = match (true) {
            (bool) preg_match('/apixaban|eliquis|dabigatran|pradaxa/i', $n) => 'Twice a day: if you remember within 6 hours of when it was due, take it. If it is later than that, skip it and take the next dose at the usual time.',
            (bool) preg_match('/rivaroxaban|xarelto|edoxaban|lixiana/i', $n) => 'Once a day: if you remember within 12 hours, take it. If it is later than that, skip it and take the next one as usual. Never take two doses on the same day. (If you take rivaroxaban twice a day, check the leaflet.)',
            default => 'Warfarin: if you remember later the same day, take it. If you don\'t remember until the next day, skip it, and tell your anticoagulation clinic at your next INR test.',
        };
    }
    return $out;
}

function hf_handle_post(array $user, DateTimeImmutable $today): void
{
    if (post('action') === 'hf_weight') {
        $kg = is_numeric(post('kg')) ? (float) post('kg') : 0;
        if ($kg < 20 || $kg > 400) {
            flash('error', 'Enter your weight in kg.');
        } elseif (!add_reading((int) $user['id'], 'weight', $kg, 'Morning weigh-in')) {
            flash('error', "Readings haven't been shared with you to change.");
        } else {
            $warning = hf_weight_warning(recent_readings((int) $user['id'], 'weight', 14));
            flash($warning ? ($warning[0] === 'bad' ? 'error' : 'warning') : 'success', $warning[1] ?? 'Weight saved.');
        }
        redirect(condition_return('care.php?area=heart#heart-weight'));
    }
}

/** The heart sections at the top of care.php?area=heart. */
function hf_sections(array $user, DateTimeImmutable $today): void
{
    $uid = (int) $user['id'];
    $canEdit = share_can('care', 'edit');
    $profile = care_profile($uid, 'heart');
    $meds = user_medications($uid);
    $thinners = meds_matching($meds, ANTICOAGULANT_PATTERN);
    $nsaids = array_filter(meds_matching($meds, NSAID_PATTERN), fn ($m) => !preg_match('/aspirin/i', $m['name']) || !$thinners);
    $hf = in_array('hf', (array) ($profile['conditions'] ?? []), true);
    $weights = recent_readings($uid, 'weight', 30);
    $weightWarning = hf_weight_warning($weights);
    $symptoms = care_events($uid, 'heart', 'symptoms');
    $bleeds = care_events($uid, 'heart', 'bleed');
    $weighedToday = $weights && local_time($weights[0]['recorded_at'], 'Y-m-d') === $today->format('Y-m-d');
    condition_help_box('Call 999', 'for chest pain, sudden severe breathlessness, fainting, or signs of a stroke (face drooping, arm weakness, slurred speech). '
        . ($thinners ? 'On a blood thinner, go to A&amp;E after any bang to the head, even if you feel fine, and for being sick with blood, black or bloody poo, a nosebleed that lasts more than 10 minutes, or bleeding that won\'t stop.' : ''));
    $warnings = $weightWarning ? [$weightWarning] : [];
    if ($nsaids && ($thinners || $hf)) {
        $warnings[] = ['bad', med_names($nsaids) . ($thinners ? ' with ' . med_names($thinners) . ' makes bleeding, especially stomach bleeding, more likely.' : ' can make heart failure worse by holding on to fluid.')
            . ' Ask your GP or pharmacist about it, and use paracetamol for pain unless you have been told otherwise.'];
    }
    condition_warnings($warnings);
    ?>
<section class="card" id="heart-weight">
    <h2>Daily weight</h2>
    <?php if ($weights): ?>
    <div class="tiles">
        <div class="tile"><span class="tile-label">Latest</span><span class="tile-value"><?= h(num($weights[0]['value1'])) ?></span><span class="tile-meta">kg, <?= h(local_time($weights[0]['recorded_at'], 'D j M')) ?></span></div>
        <?php if (!empty($profile['dry_weight'])): $over = (float) $weights[0]['value1'] - (float) $profile['dry_weight']; ?>
        <div class="tile"><span class="tile-label">From target</span><span class="tile-value<?= $over >= 2 ? ' warn' : '' ?>"><?= h(($over >= 0 ? '+' : '−') . num(abs(round($over, 1)))) ?></span><span class="tile-meta">kg</span></div>
        <?php endif; ?>
    </div>
    <p class="small"><?= h(implode(' · ', array_map(fn ($w) => local_time($w['recorded_at'], 'D j') . ': ' . num($w['value1']), array_slice($weights, 0, 7)))) ?></p>
    <?php endif; ?>
    <?php if ($canEdit && readings_writable() && !$weighedToday): ?>
    <form method="post" class="inline-form"><?= csrf_field() ?><input type="hidden" name="action" value="hf_weight">
        <label>This morning <input type="number" name="kg" min="20" max="400" step="0.1" inputmode="decimal" required> kg</label>
        <button class="btn btn-small btn-primary" type="submit">Save</button></form>
    <?php endif; ?>
    <p class="small">Weigh yourself every morning after going to the toilet, before eating or getting dressed, on the same scales. Contact your heart failure nurse or GP if you put on about 2 kg (4 lb) over 3 days,
        or if you are more breathless or your ankles are more swollen. <a href="<?= h(url('readings.php?metric=weight')) ?>">All weights</a> ·
        <a href="<?= h(url('care.php?area=bp')) ?>">Blood pressure</a> (with medicine changes marked).</p>
</section>

<section class="card" id="heart-symptoms">
    <h2>Symptoms</h2>
    <?php condition_diary('heart', 'symptoms', $symptoms, $canEdit, 6); ?>
</section>

<?php if ($thinners): ?>
<section class="card" id="heart-bleed">
    <h2>Blood thinners</h2>
    <?php foreach (hf_missed_dose_advice($meds) as $name => $advice): ?>
    <p class="small"><strong><?= h($name) ?>.</strong> <?= h($advice) ?> Never take a double dose. If you take too much, ask a pharmacist, your GP or 111 straight away.</p>
    <?php endforeach; ?>
    <p class="small">Carry your anticoagulant alert card, and tell your dentist, pharmacist and anyone treating you. Check with a pharmacist before buying any medicine or supplement.
        Small bruises and short nosebleeds are common; log any bleeding so you can mention it at your review.</p>
    <?php condition_diary('heart', 'bleed', $bleeds, $canEdit, 6); ?>
</section>
<?php endif; ?>

<section class="card guidance" id="heart-rehab">
    <h2>Cardiac rehabilitation</h2>
    <p class="small">Exercise, education and support, usually over 6 to 12 weeks, in a group or at home. It is recommended after a heart attack, stents or heart surgery, and for heart failure: ask your GP or heart team for a referral if you haven't been offered it.
        <?= ($r = $profile['rehab'] ?? null) ? 'Yours: ' . h(mb_strtolower(HF_PROFILE['rehab'][2][$r])) . '.' : '' ?></p>
</section>
    <?php
    condition_profile_card('heart', 'Your heart care', $profile, $canEdit);
}
