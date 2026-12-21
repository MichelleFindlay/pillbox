<?php
declare(strict_types=1);

/*
 * Epilepsy and seizures (a Care category, care.php?area=epilepsy; see conditions.php).
 * - Seizure diary: type, length, asleep or awake, rescue medicine, triggers; monthly counts and
 *   seizure-free days.
 * - Driving (DVLA, "Assessing fitness to drive", Nov 2025): car and motorbike (group 1) licences
 *   need 12 months free of all seizures, including auras; 6 months after a first unprovoked seizure;
 *   no driving while a medicine is withdrawn and for 6 months after the last dose. Lorries and
 *   buses (group 2): 10 years seizure-free without medicine; 5 years after a single seizure.
 * - Valproate (MHRA 2023-2025): the pregnancy prevention programme, and for men, contraception during
 *   treatment and for 3 months after, and no sperm donation. Enzyme-inducing medicines and the
 *   pill; the combined pill lowering lamotrigine levels.
 * - Missed doses of epilepsy medicine, rescue medicine and its care plan, and a seizure card
 *   (emergency_card.php?kind=seizure) with first aid.
 */

const SEIZURE_TYPES = ['tonic_clonic' => 'Tonic-clonic (convulsive)', 'focal_aware' => 'Focal, aware', 'focal_impaired' => 'Focal, impaired awareness',
    'absence' => 'Absence', 'myoclonic' => 'Myoclonic jerks', 'atonic' => 'Atonic (drop)', 'tonic' => 'Tonic (stiffening)', 'aura' => 'Aura or warning only',
    'cluster' => 'Cluster', 'unknown' => 'Not sure'];
const SEIZURE_TRIGGERS = ['missed_dose' => 'Missed or late medicine', 'sleep' => 'Not enough sleep', 'alcohol' => 'Alcohol', 'illness' => 'Illness or fever',
    'stress' => 'Stress', 'period' => 'Period', 'lights' => 'Flashing or flickering lights', 'meals' => 'Missed meal', 'new_med' => 'New or changed medicine'];

const EP_PROFILE = [
    'seizure_kind'  => ['My seizures', 'text', 150],
    'looks_like'    => ['What happens in my seizures', 'textarea'],
    'after'         => ['What helps me afterwards', 'textarea'],
    'rescue_med'    => ['Rescue medicine', 'text', 100],
    'rescue_when'   => ['When to give it (from my care plan)', 'text', 200],
    'rescue_where'  => ['Where it is kept', 'text', 150],
    'contact_name'  => ['Emergency contact', 'text', 100],
    'contact_phone' => ['Their phone number', 'tel'],
    'team_phone'    => ['Epilepsy nurse or team phone', 'tel'],
    'licence'       => ['Driving licence', 'select', ['none' => "I don't drive", '1' => 'Car or motorbike (group 1)', '2' => 'Lorry or bus (group 2)']],
    'first_seizure' => ['My only seizure so far (not diagnosed with epilepsy)', 'bool'],
    'sleep_only'    => ['My seizures only ever happen while I am asleep', 'bool'],
    'withdrawal_last' => ['Last dose of an epilepsy medicine being stopped', 'date'],
];
const EP_EVENTS = [
    'seizure' => ['label' => 'Log a seizure', 'saved' => 'Seizure logged.', 'amount' => 'minutes', 'fields' => [
        'type'     => ['Type', 'select', SEIZURE_TYPES],
        'minutes'  => ['How long', 'number', [0, 300, 0.5, 'minutes']],
        'asleep'   => ['While asleep', 'bool'],
        'rescue'   => ['Rescue medicine given', 'bool'],
        'hospital' => ['Ambulance or hospital', 'bool'],
        'injured'  => ['Injured', 'bool'],
        'triggers' => ['Possible triggers', 'checks', SEIZURE_TRIGGERS],
    ]],
];

/** When the DVLA rules might let this person drive again, from the diary. @return array{0: ?DateTimeImmutable, 1: string} */
function ep_driving(array $profile, array $seizures, DateTimeImmutable $today): array
{
    $licence = $profile['licence'] ?? 'none';
    if ($licence === 'none') {
        return [null, ''];
    }
    $tz = $today->getTimezone();
    $last = $seizures ? new DateTimeImmutable(local_time($seizures[0]['happened_at'], 'Y-m-d'), $tz) : null;
    $withdrawal = !empty($profile['withdrawal_last']) ? (new DateTimeImmutable($profile['withdrawal_last'], $tz))->modify('+6 months') : null;
    if ($licence === '2') {
        $rule = !empty($profile['first_seizure']) && count($seizures) <= 1
            ? ['+5 years', 'After a single unprovoked seizure, the DVLA rules for lorries and buses are usually 5 years without a seizure, and without epilepsy medicine.']
            : ['+10 years', 'For lorries and buses, the DVLA usually needs 10 years without a seizure and without epilepsy medicine.'];
    } elseif (!empty($profile['first_seizure']) && count($seizures) <= 1) {
        $rule = ['+6 months', 'After a first unprovoked seizure, the DVLA rule for cars is usually 6 months without driving (12 months if tests found a cause that makes another one more likely).'];
    } else {
        $rule = ['+12 months', 'For cars and motorbikes, the DVLA rule is 12 months free of all seizures, including auras and small ones, with or without medicine.'];
    }
    $from = $last?->modify($rule[0]);
    if ($withdrawal && (!$from || $withdrawal > $from)) {
        $from = $withdrawal;
        $rule[1] .= ' You should also not drive while a medicine is being stopped, or for 6 months after the last dose.';
    }
    if (!empty($profile['sleep_only']) && $licence === '1') {
        $rule[1] .= ' If your seizures have only ever happened while asleep, with that pattern established for at least 12 months, the DVLA may still let you drive.';
    }
    return [$from, $rule[1]];
}

/** Medicine warnings for epilepsy: [level, text]. */
function ep_warnings(array $user, array $meds): array
{
    $out = [];
    if ($valproate = meds_matching($meds, VALPROATE_PATTERN)) {
        if (could_be_pregnant($user)) {
            $out[] = ['bad', 'You take ' . med_names($valproate) . '. Valproate can seriously harm a baby in the womb: about 1 in 10 babies have a birth defect and up to 4 in 10 have problems with learning and development. '
                . 'If you could get pregnant, you need highly effective contraception and a yearly specialist review under the pregnancy prevention programme. Do not stop taking it without advice: if you think you might be pregnant, see your doctor urgently.'];
        }
        if (could_father($user)) {
            $out[] = ['warn', 'You take ' . med_names($valproate) . '. The MHRA advises men taking valproate to use effective contraception (condoms, plus contraception for a partner who could get pregnant) '
                . 'during treatment and for 3 months after stopping, and not to donate sperm in that time. Tell your specialist if you are planning a family in the next year. Do not stop taking it without advice.'];
        }
    }
    $pill = meds_matching($meds, PILL_PATTERN);
    if (($inducers = meds_matching($meds, ENZYME_AED_PATTERN)) && $pill) {
        $out[] = ['bad', med_names($inducers) . ' can make ' . med_names($pill) . ' less effective, and also the patch, ring and implant. Ask your GP or a sexual health clinic about the injection, '
            . 'a copper coil or a hormonal coil (IUS) instead, and use condoms until then.'];
    }
    if (meds_matching($meds, LAMOTRIGINE_PATTERN) && meds_matching($meds, COMBINED_HC_PATTERN)) {
        $out[] = ['warn', 'The combined pill can lower lamotrigine levels, so seizures may become more likely, and levels can rise in a pill-free week. Check with your epilepsy team: they may adjust your dose or suggest taking the pill without a break.'];
    }
    return $out;
}

function ep_after_event(array $user, string $kind, array $details, ?float $amount): ?string
{
    $profile = care_profile((int) $user['id'], 'epilepsy');
    if (($profile['licence'] ?? 'none') !== 'none') {
        return 'Seizure logged. If you drive, you must stop driving and tell the DVLA (unless your doctor has said this seizure doesn\'t count, e.g. after a medicine change they advised).';
    }
    return null;
}

/** The epilepsy sections at the top of care.php?area=epilepsy. */
function ep_sections(array $user, DateTimeImmutable $today): void
{
    $uid = (int) $user['id'];
    $canEdit = share_can('care', 'edit');
    $profile = care_profile($uid, 'epilepsy');
    $seizures = care_events($uid, 'epilepsy', 'seizure');
    $meds = user_medications($uid);
    $yearAgo = gmdate('Y-m-d H:i:s', $today->modify('-1 year')->getTimestamp());
    $monthAgo = gmdate('Y-m-d H:i:s', $today->modify('-30 days')->getTimestamp());
    $inYear = array_filter($seizures, fn ($e) => $e['happened_at'] >= $yearAgo);
    $inMonth = array_filter($seizures, fn ($e) => $e['happened_at'] >= $monthAgo);
    $free = $seizures ? days_since(local_time($seizures[0]['happened_at'], 'Y-m-d'), $today) : null;
    $months = condition_months($seizures, $today);
    $aeds = meds_matching($meds, AED_PATTERN);
    $skipped = $aeds ? (int) q("SELECT COUNT(*) FROM dose_logs WHERE user_id = ? AND status = 'skipped' AND taken_at >= ? AND medication_id IN ("
        . implode(',', array_map(fn ($m) => (int) $m['id'], $aeds)) . ')', [$uid, $monthAgo])->fetchColumn() : 0;
    [$driveFrom, $driveRule] = ep_driving($profile, $seizures, $today);
    $long = array_filter($inYear, fn ($e) => (float) $e['amount'] >= 5);
    condition_help_box('Call 999 if', 'a convulsive seizure lasts more than 5 minutes (or 2 minutes longer than usual for you), or rescue medicine has not worked; seizures follow one another without the person waking up in between; '
        . 'it is a first seizure; they are badly injured, have trouble breathing, or had the seizure in water. '
        . '<a href="' . h(url('emergency_card.php?kind=seizure')) . '">Seizure card and first aid</a>');
    condition_warnings(ep_warnings($user, $meds));
    ?>
<section class="card" id="epilepsy-seizure">
    <div class="card-head"><h2>Seizure diary</h2><a class="btn btn-small" href="<?= h(url('emergency_card.php?kind=seizure')) ?>">Seizure card</a></div>
    <div class="tiles">
        <div class="tile"><span class="tile-label">Seizures</span><span class="tile-value"><?= count($inMonth) ?></span><span class="tile-meta">last 30 days</span></div>
        <div class="tile"><span class="tile-label">Seizures</span><span class="tile-value"><?= count($inYear) ?></span><span class="tile-meta">last 12 months</span></div>
        <div class="tile"><span class="tile-label">Seizure-free</span><span class="tile-value"><?= $free === null ? '&ndash;' : $free ?></span><span class="tile-meta"><?= $free === null ? 'none logged' : ($free === 1 ? 'day' : 'days') ?></span></div>
    </div>
    <?php condition_diary('epilepsy', 'seizure', $seizures, $canEdit); ?>
    <?php if ($seizures): ?>
    <div class="table-wrap"><table><thead><tr><th></th><?php foreach (array_keys($months) as $m): ?><th class="num"><?= h(substr($m, 0, 3)) ?></th><?php endforeach; ?></tr></thead>
        <tbody><tr><td>Seizures</td><?php foreach ($months as [$n]): ?><td class="num"><?= $n ?></td><?php endforeach; ?></tr></tbody></table></div>
    <?php endif; ?>
    <?php if ($long): ?><p class="small"><?= count($long) ?> seizure<?= count($long) === 1 ? '' : 's' ?> in the last year lasted 5 minutes or more. If you don't have rescue medicine and a care plan, ask your epilepsy team about them.</p><?php endif; ?>
</section>

<section class="card guidance" id="epilepsy-medicines">
    <h2>Epilepsy medicines</h2>
    <?php if ($aeds): ?>
    <p class="small">From your medicines: <?= h(med_names($aeds)) ?>.<?= $skipped ? " $skipped dose" . ($skipped === 1 ? ' was' : 's were') . ' marked as skipped in the last 30 days.' : '' ?></p>
    <?php endif; ?>
    <p class="small"><strong>If you miss a dose:</strong> take it as soon as you remember, unless it is nearly time for the next one. Never take two doses together to make up.
        Leaflets differ slightly between medicines, so check yours or ask a pharmacist. Missed doses are a common trigger for seizures: an alarm on Today, or a pill organiser, can help.</p>
    <p class="small">Don't stop an epilepsy medicine suddenly, even if you feel well or get side effects: speak to your doctor first. Always get the same brand or manufacturer if you have been told to (e.g. for carbamazepine, phenytoin or lamotrigine).</p>
</section>

<?php if (($profile['licence'] ?? 'none') !== 'none'): ?>
<section class="card">
    <h2>Driving</h2>
    <p class="small"><?= h($driveRule) ?></p>
    <?php if ($driveFrom && $driveFrom > $today): ?>
    <p><strong>From your diary, the earliest you might be able to drive again is <?= h($driveFrom->format('j F Y')) ?>.</strong></p>
    <?php elseif ($driveFrom && $seizures): ?>
    <p class="small">Your diary has no seizures that would stop you driving under this rule (the last was <?= h(local_time($seizures[0]['happened_at'], 'j F Y')) ?>).</p>
    <?php endif; ?>
    <p class="muted small">Only as good as the diary, and a guide, not a decision: the DVLA decides, with your doctors. You must tell the DVLA about a seizure, and you can reapply to drive before the date. Seizures caused by a medicine change your doctor advised may count differently.</p>
</section>
<?php endif; ?>
    <?php
    condition_profile_card('epilepsy', 'Your seizures and rescue medicine', $profile, $canEdit,
        'Filled in, this goes on your seizure card, so people around you know what to do.');
}
