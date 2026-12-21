<?php
declare(strict_types=1);

/*
 * Long-lasting symptoms in Care (see conditions.php for how areas work):
 * - ME/CFS and long COVID: an energy envelope, a daily diary with post-exertional malaise (PEM),
 *   heart rate against a pacing limit, and a GP review (NICE NG206, NG188). No graded exercise.
 * - Chronic pain and fibromyalgia: a pain diary by site with triggers, a pain plan and a flare plan,
 *   and reviews of opioids and gabapentinoids (NICE NG193, MHRA).
 * - Gout: a flare diary, urate against target (below 360, or 300 with tophi or frequent flares),
 *   allopurinol steps, flare treatment and anti-inflammatory warnings (NICE NG219).
 */

const OPIOID_ANY_PATTERN = '/\b(codeine|co-?codamol|zapain|solpadol|tylex|kapake|dihydrocodeine|co-?dydramol|tramadol|zydol|tramacet|morphine|zomorph|oramorph|mst|oxycodone|oxycontin|oxynorm|longtec|shortec|tapentadol|palexia|buprenorphine|butrans|transtec|hapoctasin|fentanyl|matrifen|durogesic|meptazinol|pethidine|methadone|hydromorphone|solpadeine|migraleve|syndol|nurofen plus)\b/i';
const GABAPENTINOID_PATTERN = '/\b(gabapentin|neurontin|pregabalin|lyrica|alzain|axalid)\b/i';
const BENZO_PATTERN = '/\b(diazepam|lorazepam|temazepam|nitrazepam|clonazepam|chlordiazepoxide|oxazepam|alprazolam|zopiclone|zolpidem)\b/i';
const ALLOPURINOL_PATTERN = '/\b(allopurinol|zyloric|uricto|febuxostat|adenuric)\b/i';
const COLCHICINE_PATTERN = '/\b(colchicine)\b/i';
const COLCHICINE_INTERACT_PATTERN = '/\b(clarithromycin|erythromycin|ciclosporin|ketoconazole|itraconazole|verapamil|diltiazem|ritonavir|cobicistat)\b/i';

/* ------------------------------------------------------------------ ME/CFS and long COVID */

const MECFS_PROFILE = [
    'condition'  => ['Condition', 'select', ['mecfs' => 'ME/CFS', 'long_covid' => 'Long COVID', 'both' => 'Both', 'other' => 'Post-viral fatigue']],
    'severity'   => ['How it affects me most days', 'select', ['mild' => 'Mild: working or studying, with rest', 'moderate' => 'Moderate: mostly at home', 'severe' => 'Severe: mostly in bed or a chair']],
    'resting_hr' => ['Resting heart rate', 'number', [30, 150, 1, 'bpm']],
    'hr_limit'   => ['Heart rate I try to stay under', 'number', [50, 200, 1, 'bpm']],
    'envelope'   => ['Activities that fit my energy on a usual day', 'textarea'],
    'specialist' => ['ME/CFS or long COVID service', 'text', 100],
    'adjustments' => ['Adjustments that help (work, school, appointments)', 'textarea'],
];
const MECFS_EVENTS = [
    'day' => ['label' => 'Log today', 'saved' => 'Saved.', 'amount' => 'symptoms', 'day_only' => true, 'fields' => [
        'activity' => ['How much I did', 'select', ['rest' => 'Mostly rest', 'low' => 'Less than usual', 'usual' => 'About my usual', 'more' => 'More than usual']],
        'symptoms' => ['Symptoms (0 to 10)', 'number', [0, 10, 1, '/10 symptoms']],
        'sleep'    => ['Sleep', 'select', ['good' => 'Refreshing', 'poor' => 'Poor or unrefreshing', 'very_poor' => 'Very poor']],
        'pem'      => ['Post-exertional malaise (crash) today', 'bool'],
        'brain_fog' => ['Brain fog', 'bool'],
        'dizzy'    => ['Dizzy or racing heart on standing', 'bool'],
    ]],
];

function mecfs_after_event(array $user, string $kind, array $details, ?float $amount): ?string
{
    if (!empty($details['pem'])) {
        $before = care_events((int) $user['id'], 'fatigue', 'day', gmdate('Y-m-d H:i:s', time() - 4 * 86400), 5);
        $more = array_filter($before, fn ($e) => ($e['details']['activity'] ?? '') === 'more');
        return 'Saved. Rest and cut back for now: PEM often follows 12 to 48 hours after doing more' . ($more ? ', and you logged a busier day just before' : '') . '. Build back up slowly once it settles.';
    }
    return null;
}

function mecfs_sections(array $user, DateTimeImmutable $today): void
{
    $uid = (int) $user['id'];
    $canEdit = share_can('care', 'edit');
    $profile = care_profile($uid, 'fatigue');
    $days = care_events($uid, 'fatigue', 'day', null, 90);
    $month = array_filter($days, fn ($e) => $e['happened_at'] >= gmdate('Y-m-d H:i:s', time() - 28 * 86400));
    $crashes = count(array_filter($month, fn ($e) => !empty($e['details']['pem'])));
    $limit = isset($profile['hr_limit']) ? (int) $profile['hr_limit'] : (isset($profile['resting_hr']) ? (int) $profile['resting_hr'] + 15 : null);
    $hr = recent_readings($uid, 'heart_rate', 7);
    $over = $limit ? count(array_filter($hr, fn ($r) => (float) $r['value1'] > $limit)) : 0;
    condition_help_box('When to get help', 'See your GP if you have new symptoms, or things are getting worse. Call 999 for chest pain, severe breathlessness, or fainting with a racing heart. '
        . 'Rest is treatment: in a crash, cut right back and rest until it settles, rather than pushing through.');
    $warnings = [];
    if ($crashes >= 3) {
        $warnings[] = ['warn', "$crashes crashes in the last 4 weeks: your energy envelope may be set too high. Try reducing activity by a fifth or so for a week or two, and talk to your ME/CFS service or GP."];
    }
    condition_warnings($warnings);
    ?>
<section class="card" id="fatigue-day">
    <h2>Energy diary</h2>
    <?php if ($month): ?>
    <div class="tiles">
        <div class="tile"><span class="tile-label">Crashes</span><span class="tile-value"><?= $crashes ?></span><span class="tile-meta">last 4 weeks</span></div>
        <div class="tile"><span class="tile-label">Average symptoms</span><span class="tile-value"><?= num(round(array_sum(array_column($month, 'amount')) / count($month), 1)) ?></span><span class="tile-meta">out of 10</span></div>
        <?php if ($limit && $hr): ?><div class="tile"><span class="tile-label">Over <?= $limit ?> bpm</span><span class="tile-value"><?= $over ?></span><span class="tile-meta">of <?= count($hr) ?> readings this week</span></div><?php endif; ?>
    </div>
    <?php endif; ?>
    <?php condition_diary('fatigue', 'day', $days, $canEdit, 10); ?>
</section>

<section class="card guidance">
    <h2>Your energy envelope</h2>
    <?php if (!empty($profile['envelope'])): ?><p class="small"><?= nl2br(h($profile['envelope'])) ?></p><?php endif; ?>
    <p class="small"><strong>Pacing:</strong> find what you can do on most days without a crash, and stay within it, including thinking, talking and screen time, not just moving. Plan rest before you need it, split tasks up, and keep a little in reserve. Only increase slowly, and only when you are stable.</p>
    <p class="small"><strong>Heart rate:</strong> some people use a limit (often about 15 beats above resting) as an early sign to stop and rest<?= $limit ? ': yours is ' . $limit . ' bpm' : '' ?>. A watch can send readings to Pillbox. It is a guide, not a target.</p>
    <p class="small">NICE advises against graded exercise therapy, or any programme with fixed increases, for ME/CFS. Ask your GP for a review at least once a year, and about help with sleep, pain, dizziness (orthostatic intolerance) and work or school adjustments.</p>
</section>
    <?php
    condition_profile_card('fatigue', 'Your energy plan', $profile, $canEdit);
}

/* ------------------------------------------------------------------ Chronic pain and fibromyalgia */

const PAIN_SITES = ['head' => 'Head', 'neck' => 'Neck', 'shoulders' => 'Shoulders', 'upper_back' => 'Upper back', 'lower_back' => 'Lower back', 'arms' => 'Arms or hands',
    'chest' => 'Chest', 'tummy' => 'Tummy or pelvis', 'hips' => 'Hips', 'legs' => 'Legs or feet', 'all_over' => 'All over'];
const PAIN_PROFILE = [
    'condition'  => ['Condition', 'select', ['fibromyalgia' => 'Fibromyalgia', 'back' => 'Back or neck pain', 'nerve' => 'Nerve pain', 'arthritis' => 'Arthritis', 'crps' => 'CRPS', 'pelvic' => 'Pelvic pain', 'other' => 'Other']],
    'sites'      => ['Where I usually hurt', 'checks', PAIN_SITES],
    'pain_clinic' => ['Pain clinic or team', 'text', 100],
    'plan'       => ['My pain plan: what helps day to day', 'textarea'],
    'flare_plan' => ['My flare plan: what to do when it gets worse', 'textarea'],
    'goals'      => ['What I want to be able to do', 'textarea'],
];
const PAIN_EVENTS = [
    'pain' => ['label' => 'Log pain', 'saved' => 'Saved.', 'amount' => 'score', 'fields' => [
        'score'    => ['Pain (0 to 10)', 'number', [0, 10, 1, '/10']],
        'sites'    => ['Where', 'checks', PAIN_SITES],
        'triggers' => ['Triggers', 'checks', ['overdid' => 'Did too much', 'still' => 'Sitting or still too long', 'sleep' => 'Poor sleep', 'stress' => 'Stress', 'weather' => 'Cold or damp', 'period' => 'Period', 'illness' => 'Ill']],
        'helped'   => ['What helped', 'text', 150],
        'flare'    => ['This is a flare', 'bool'],
    ]],
];

function pain_sections(array $user, DateTimeImmutable $today): void
{
    $uid = (int) $user['id'];
    $canEdit = share_can('care', 'edit');
    $profile = care_profile($uid, 'pain');
    $meds = user_medications($uid, false);
    $active = array_filter($meds, fn ($m) => $m['is_active']);
    $opioids = meds_matching($active, OPIOID_ANY_PATTERN);
    $gaba = meds_matching($active, GABAPENTINOID_PATTERN);
    $benzo = meds_matching($active, BENZO_PATTERN);
    $events = care_events($uid, 'pain', 'pain', null, 300);
    $month = array_filter($events, fn ($e) => $e['happened_at'] >= gmdate('Y-m-d H:i:s', time() - 28 * 86400));
    $prev = array_filter($events, fn ($e) => $e['happened_at'] < gmdate('Y-m-d H:i:s', time() - 28 * 86400) && $e['happened_at'] >= gmdate('Y-m-d H:i:s', time() - 56 * 86400));
    $avg = fn (array $rows) => $rows ? round(array_sum(array_column($rows, 'amount')) / count($rows), 1) : null;
    $sites = [];
    $triggers = [];
    foreach ($month as $e) {
        foreach ((array) ($e['details']['sites'] ?? []) as $s) {
            $sites[$s] = ($sites[$s] ?? 0) + 1;
        }
        foreach ((array) ($e['details']['triggers'] ?? []) as $t) {
            $triggers[$t] = ($triggers[$t] ?? 0) + 1;
        }
    }
    arsort($sites);
    arsort($triggers);
    $longOpioid = array_filter($opioids, fn ($m) => days_since($m['start_date'], $today) >= 90);
    condition_help_box('Get help straight away', 'Call 999 or go to A&amp;E for back pain with numbness around your bottom or genitals, new problems controlling your bladder or bowels, or weakness in both legs (cauda equina). '
        . 'See a doctor urgently for pain with a fever, unexplained weight loss, after a fall or injury, or a new pain that is very different from your usual.');
    $warnings = [];
    if ($opioids && ($gaba || $benzo)) {
        $warnings[] = ['bad', med_names($opioids) . ' with ' . med_names(array_merge($gaba, $benzo)) . ' can slow your breathing, especially at higher doses or with alcohol. Make sure your prescriber knows you take both, and ask about a review.'];
    }
    if ($longOpioid) {
        $warnings[] = ['info', med_names($longOpioid) . ': opioids are rarely helpful for long-term pain, and the risks grow over time. If it hasn\'t been reviewed in the last 3 months, ask your GP. Never stop suddenly: reduce slowly with your GP.'];
    }
    if ($gaba) {
        $warnings[] = ['info', med_names($gaba) . ' should be reviewed regularly: is it helping enough to be worth the side effects? It can cause dependence, so it is reduced slowly rather than stopped.'];
    }
    condition_warnings($warnings);
    $siteNames = array_map(fn ($k) => PAIN_SITES[$k] ?? $k, array_keys(array_slice($sites, 0, 3, true)));
    $triggerNames = array_map(fn ($k) => PAIN_EVENTS['pain']['fields']['triggers'][2][$k] ?? $k, array_keys(array_slice($triggers, 0, 3, true)));
    ?>
<section class="card" id="pain-pain">
    <h2>Pain diary</h2>
    <?php if ($month): ?>
    <div class="tiles">
        <div class="tile"><span class="tile-label">Average pain</span><span class="tile-value"><?= num($avg($month)) ?></span><span class="tile-meta">last 4 weeks<?= $prev ? ' (was ' . num($avg($prev)) . ')' : '' ?></span></div>
        <div class="tile"><span class="tile-label">Flares</span><span class="tile-value"><?= count(array_filter($month, fn ($e) => !empty($e['details']['flare']))) ?></span><span class="tile-meta">last 4 weeks</span></div>
    </div>
    <?php if ($siteNames || $triggerNames): ?><p class="small"><?= $siteNames ? 'Most often: ' . h(implode(', ', $siteNames)) . '. ' : '' ?><?= $triggerNames ? 'Common triggers: ' . h(mb_strtolower(implode(', ', $triggerNames))) . '.' : '' ?></p><?php endif; ?>
    <?php endif; ?>
    <?php condition_diary('pain', 'pain', $events, $canEdit, 8); ?>
</section>

<section class="card guidance">
    <h2>Your pain plan</h2>
    <?php if (!empty($profile['plan'])): ?><p class="small"><strong>Day to day:</strong> <?= nl2br(h($profile['plan'])) ?></p><?php endif; ?>
    <?php if (!empty($profile['flare_plan'])): ?><p class="small"><strong>In a flare:</strong> <?= nl2br(h($profile['flare_plan'])) ?></p><?php endif; ?>
    <p class="small">For long-term pain, what helps most is usually not medicine: keeping active in a way you can build on (pacing), physiotherapy, good sleep, and psychological support (such as CBT or ACT) to live well alongside pain. Ask about a pain management programme.</p>
    <p class="small">For fibromyalgia and other long-term pain without a clear cause, NICE advises against starting opioids, gabapentin or pregabalin. Some antidepressants (such as amitriptyline or duloxetine) can help some people, at low doses. Talk to your GP before changing anything.</p>
    <?php if ($opioids || $gaba): ?><p class="small">Pain medicines can make it unsafe to drive: it is illegal to drive if they impair you. Don't drink alcohol with them.</p><?php endif; ?>
</section>
    <?php
    condition_profile_card('pain', 'Your pain', $profile, $canEdit);
}

/* ------------------------------------------------------------------ Gout */

const GOUT_JOINTS = ['big_toe' => 'Big toe', 'foot' => 'Foot or ankle', 'knee' => 'Knee', 'hand' => 'Hand or wrist', 'elbow' => 'Elbow', 'other' => 'Other'];
const GOUT_PROFILE = [
    'target'   => ['My urate target', 'select', ['360' => 'Below 360 µmol/L', '300' => 'Below 300 µmol/L (tophi or frequent flares)']],
    'tophi'    => ['I have tophi (lumps of urate under the skin)', 'bool'],
    'joints'   => ['Joints usually affected', 'checks', GOUT_JOINTS],
    'flare_plan' => ['What I take for a flare', 'text', 150],
];
const GOUT_EVENTS = [
    'flare' => ['label' => 'Log a flare', 'saved' => 'Saved. Keep taking allopurinol or febuxostat during a flare if you are already on it.', 'amount' => 'pain', 'day_only' => true, 'fields' => [
        'joints'  => ['Joint', 'checks', GOUT_JOINTS],
        'pain'    => ['Worst pain (0 to 10)', 'number', [0, 10, 1, '/10']],
        'treated' => ['Treated with', 'select', ['nsaid' => 'Anti-inflammatory (e.g. naproxen)', 'colchicine' => 'Colchicine', 'steroid' => 'Steroid tablets or injection', 'nothing' => 'Nothing']],
        'days'    => ['Lasted', 'number', [0, 60, 1, 'days']],
        'fever'   => ['Felt hot and shivery', 'bool'],
    ]],
];

function gout_after_event(array $user, string $kind, array $details, ?float $amount): ?string
{
    return !empty($details['fever']) ? 'A hot, swollen joint with a fever can be an infection in the joint, which needs treating urgently: see a GP today or call 111.' : null;
}

function gout_sections(array $user, DateTimeImmutable $today): void
{
    $uid = (int) $user['id'];
    $canEdit = share_can('care', 'edit');
    $profile = care_profile($uid, 'gout');
    $meds = user_medications($uid);
    $ult = meds_matching($meds, ALLOPURINOL_PATTERN);
    $colchicine = meds_matching($meds, COLCHICINE_PATTERN);
    $nsaids = array_filter(meds_matching($meds, NSAID_PATTERN), fn ($m) => !preg_match('/aspirin/i', $m['name']));
    $anticoag = meds_matching($meds, ANTICOAGULANT_PATTERN);
    $flares = care_events($uid, 'gout', 'flare', null, 100);
    $year = array_filter($flares, fn ($e) => $e['happened_at'] >= gmdate('Y-m-d H:i:s', time() - 365 * 86400));
    $target = (int) ($profile['target'] ?? (!empty($profile['tophi']) || count($year) >= 2 ? 300 : 360));
    $urates = array_values(array_filter(recent_labs($uid, ['urate'], 20), fn ($l) => $l['test'] === 'urate'));
    $last = $urates[0] ?? null;
    $lastDays = $last ? days_since(local_time($last['taken_at'], 'Y-m-d'), $today) : null;
    condition_help_box('Treating a flare', 'Start treatment as soon as a flare begins: rest and raise the joint, keep it cool with an ice pack wrapped in a towel (20 minutes at a time), and take what you have been prescribed for flares. '
        . 'See a doctor the same day if you have a fever, feel very unwell, or it is a joint that has never had gout before (it could be an infection).');
    $warnings = [];
    if ($nsaids && $anticoag) {
        $warnings[] = ['bad', 'Anti-inflammatories (' . med_names($nsaids) . ') with ' . med_names($anticoag) . ' raise the risk of serious bleeding. Ask about colchicine or a steroid for flares instead.'];
    } elseif ($nsaids && (in_array('kidney', user_care_areas($user), true) || in_array('hf', (array) (care_profile($uid, 'heart')['conditions'] ?? []), true))) {
        $warnings[] = ['warn', 'Anti-inflammatories (' . med_names($nsaids) . ') can harm the kidneys and worsen heart failure. Ask your GP about colchicine or a steroid for flares instead.'];
    }
    if ($colchicine && ($c = meds_matching($meds, COLCHICINE_INTERACT_PATTERN))) {
        $warnings[] = ['bad', 'Colchicine with ' . med_names($c) . ' can build up to dangerous levels. Check with your pharmacist before taking them together.'];
    }
    if ($ult && $last && (float) $last['value'] >= $target && $lastDays !== null && $lastDays >= 28) {
        $warnings[] = ['info', 'Your last urate was ' . num((float) $last['value']) . " µmol/L, above your target of $target, $lastDays days ago. The dose is usually increased every 4 weeks or so with a urate test until you reach target: ask your GP about the next step."];
    }
    condition_warnings($warnings);
    ?>
<section class="card" id="gout-urate">
    <h2>Urate</h2>
    <?php if ($last): ?>
    <div class="tiles">
        <div class="tile"><span class="tile-label">Last urate</span><span class="tile-value"><?= h(num((float) $last['value'])) ?></span><span class="tile-meta">µmol/L, <?= h(local_time($last['taken_at'], 'j M Y')) ?></span></div>
        <div class="tile"><span class="tile-label">Target</span><span class="tile-value">&lt; <?= $target ?></span><span class="tile-meta"><?= (float) $last['value'] < $target ? 'reached' : 'not yet' ?></span></div>
        <div class="tile"><span class="tile-label">Flares</span><span class="tile-value"><?= count($year) ?></span><span class="tile-meta">last 12 months</span></div>
    </div>
    <?php if ($trend = lab_trend_text($uid, 'urate')): ?><p class="small">Over time: <?= h($trend) ?>.</p><?php endif; ?>
    <?php endif; ?>
    <p class="small">Treating to a target (NICE): allopurinol usually starts at 100 mg a day (less with kidney disease) and goes up by 100 mg about every 4 weeks, with a urate blood test each time, until urate is below <?= $target ?> µmol/L. Then a yearly test.
        Flares can be more common for the first few months, so you may be given colchicine to take alongside. <a href="<?= h(url('care.php?area=bloods#lab-urate')) ?>">Add urate results under Blood tests</a>.</p>
    <?php if ($ult): ?><p class="small">You take <strong><?= h(med_names($ult)) ?></strong>. Keep taking it every day, including during a flare.</p><?php endif; ?>
</section>

<section class="card" id="gout-flare">
    <h2>Flares</h2>
    <?php condition_diary('gout', 'flare', $flares, $canEdit, 6); ?>
    <p class="small">Drinking plenty of water, cutting down on beer, spirits and sugary drinks, losing weight if you need to, and eating less red meat, offal and shellfish can help, but medicine to lower urate makes the biggest difference.</p>
</section>
    <?php
    condition_profile_card('gout', 'Your gout', $profile, $canEdit);
}
