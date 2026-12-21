<?php
declare(strict_types=1);

/*
 * Reproductive health in Care (see conditions.php for how areas work):
 * - Endometriosis and PCOS: symptoms by cycle day (from period tracking), treatments, and notes for
 *   fertility (NICE NG73, RCOG and the 2023 international PCOS guideline).
 * - Fertility treatment (IVF, ICSI, IUI, frozen transfers): a cycle calendar, injections with site
 *   rotation, scans, egg collection and transfer, the two-week wait, and OHSS warnings (HFEA).
 *   Private by default when sharing.
 * - Prostate and men's health: PSA over time, the IPSS symptom score, and warnings for BPH medicines
 *   (dizziness with alpha-blockers, PSA halved by 5-alpha reductase inhibitors).
 */

/* ------------------------------------------------------------------ Endometriosis and PCOS */

const ENDO_SYMPTOMS = ['pelvic' => 'Pelvic pain', 'period' => 'Period pain', 'heavy' => 'Heavy bleeding', 'sex' => 'Pain during or after sex', 'bowel' => 'Pain pooing', 'bladder' => 'Pain peeing',
    'bloating' => 'Bloating', 'tired' => 'Very tired', 'mood' => 'Low mood or anxiety', 'skin' => 'Acne or extra hair'];
const ENDO_PROFILE = [
    'conditions' => ['Conditions', 'checks', ['endo' => 'Endometriosis', 'adeno' => 'Adenomyosis', 'pcos' => 'PCOS', 'unsure' => 'Not diagnosed yet']],
    'diagnosed'  => ['How it was diagnosed', 'select', ['laparoscopy' => 'Laparoscopy (keyhole surgery)', 'scan' => 'Scan', 'bloods' => 'Blood tests and symptoms', 'waiting' => 'Waiting for tests']],
    'treatment'  => ['Treatments', 'checks', ['painkillers' => 'Painkillers', 'pill' => 'Combined pill', 'progestogen' => 'Progestogen pill or injection', 'ius' => 'Hormonal coil', 'gnrh' => 'GnRH treatment (e.g. Ryeqo, Zoladex)',
        'surgery' => 'Surgery', 'metformin' => 'Metformin', 'inositol' => 'Inositol', 'other' => 'Other']],
    'specialist' => ['Gynaecologist or endometriosis centre', 'text', 100],
    'trying'     => ['Trying for a baby, or planning to', 'bool'],
    'fertility_notes' => ['Fertility notes', 'textarea'],
];
const ENDO_EVENTS = [
    'day' => ['label' => 'Log symptoms', 'saved' => 'Saved.', 'amount' => 'pain', 'day_only' => true, 'fields' => [
        'pain'     => ['Pain (0 to 10)', 'number', [0, 10, 1, '/10 pain']],
        'bleeding' => ['Bleeding', 'select', ['none' => 'None', 'spotting' => 'Spotting', 'light' => 'Light', 'heavy' => 'Heavy', 'flooding' => 'Flooding']],
        'symptoms' => ['Symptoms', 'checks', ENDO_SYMPTOMS],
        'missed'   => ['Missed work, school or plans', 'bool'],
    ]],
];

/** The cycle day of a date (1 = the first day of the period before it), from period tracking, or null. */
function cycle_day_on(array $periods, string $ymd): ?int
{
    foreach ($periods as $p) { // newest first
        if ($p['start_date'] <= $ymd) {
            $day = (new DateTimeImmutable($p['start_date']))->diff(new DateTimeImmutable($ymd))->days + 1;
            return $day <= 60 ? $day : null;
        }
    }
    return null;
}

function endo_sections(array $user, DateTimeImmutable $today): void
{
    $uid = (int) $user['id'];
    $canEdit = share_can('care', 'edit');
    $profile = care_profile($uid, 'endo_pcos');
    $conditions = (array) ($profile['conditions'] ?? []);
    $days = care_events($uid, 'endo_pcos', 'day', null, 200);
    $periods = share_area_allowed('womens') ? cycle_periods($uid, 24) : [];
    $phases = ['Days 1 to 5' => [1, 5], 'Days 6 to 13' => [6, 13], 'Days 14 to 21' => [14, 21], 'Day 22 on' => [22, 60]];
    $byPhase = array_fill_keys(array_keys($phases), []);
    foreach ($days as $e) {
        $cd = cycle_day_on($periods, local_time($e['happened_at'], 'Y-m-d'));
        foreach ($phases as $label => [$a, $b]) {
            if ($cd !== null && $cd >= $a && $cd <= $b && $e['amount'] !== null) {
                $byPhase[$label][] = (float) $e['amount'];
            }
        }
    }
    $stats = $periods ? cycle_stats($periods, $today->getTimezone()) : null;
    $lastPeriod = $periods[0]['start_date'] ?? null;
    condition_help_box('Get help straight away', 'Go to A&amp;E or call 999 for sudden severe pain in your tummy or pelvis, especially with a fever, fainting or being sick, or very heavy bleeding (soaking a pad or tampon every hour for a few hours). '
        . 'If you could be pregnant and have one-sided pain or bleeding, get help the same day.');
    $warnings = [];
    if (in_array('pcos', $conditions, true) && $lastPeriod && days_since($lastPeriod, $today) > 90) {
        $warnings[] = ['warn', 'No period logged for ' . days_since($lastPeriod, $today) . ' days. With PCOS, going more than 3 to 4 months without a period can thicken the womb lining: ask your GP about a progestogen to bring on a bleed, or the pill or a hormonal coil.'];
    }
    condition_warnings($warnings);
    ?>
<section class="card" id="endo_pcos-day">
    <h2>Symptoms by cycle day</h2>
    <?php if (array_filter($byPhase)): ?>
    <table class="compact"><thead><tr><th>Cycle</th><th class="num">Days logged</th><th class="num">Average pain</th></tr></thead><tbody>
        <?php foreach ($byPhase as $label => $scores): ?><tr><td><?= h($label) ?></td><td class="num"><?= count($scores) ?></td><td class="num"><?= $scores ? num(round(array_sum($scores) / count($scores), 1)) : '&ndash;' ?></td></tr><?php endforeach; ?>
    </tbody></table>
    <?php elseif (!$periods): ?>
    <p class="small">Log your periods in <a href="<?= h(url('care.php?area=womens#cycle')) ?>">Periods and cycle</a> and Pillbox will show which part of your cycle is worst.</p>
    <?php endif; ?>
    <?php if ($stats && $stats['cycle']): ?><p class="small">Your cycle averages <?= (int) round($stats['cycle']) ?> days (<?= (int) $stats['shortest'] ?> to <?= (int) $stats['longest'] ?>).</p><?php endif; ?>
    <?php condition_diary('endo_pcos', 'day', $days, $canEdit, 8); ?>
</section>

<section class="card guidance">
    <h2>Treatment and getting heard</h2>
    <?php if (in_array('endo', $conditions, true) || in_array('adeno', $conditions, true) || in_array('unsure', $conditions, true) || !$conditions): ?>
    <p class="small"><strong>Endometriosis:</strong> pain that stops you doing everyday things is not normal. Painkillers (an anti-inflammatory such as ibuprofen or naproxen, taken from the start of the pain), hormonal treatments and surgery can all help. If treatment from your GP isn't working, ask for a referral to a gynaecologist, or an endometriosis centre for severe or deep endometriosis. Endometriosis UK's helpline is 0808 808 2227.</p>
    <?php endif; ?>
    <?php if (in_array('pcos', $conditions, true) || in_array('unsure', $conditions, true) || !$conditions): ?>
    <p class="small"><strong>PCOS:</strong> have your blood pressure checked yearly and a diabetes test (HbA1c or a glucose tolerance test) every 1 to 3 years, more often with other risks. Regular periods (or a planned bleed every 3 to 4 months) protect the womb lining. Weight changes, acne, extra hair and mood are worth raising: there is treatment for each.</p>
    <?php endif; ?>
    <?php if (!empty($profile['trying'])): ?>
    <p class="small"><strong>Trying for a baby:</strong> take folic acid (400 micrograms; 5 mg is often advised with PCOS and a higher BMI), and ask your GP about a referral early: after 6 months if you are 36 or over, or straight away if you know you have endometriosis or periods are rare. With PCOS, letrozole is usually the first tablet to help ovulation.</p>
    <?php endif; ?>
</section>
    <?php
    condition_profile_card('endo_pcos', 'Your treatment', $profile, $canEdit);
}

/* ------------------------------------------------------------------ Fertility treatment */

const IVF_MED_PATTERN = '/\b(gonal-?f|menopur|ovaleap|bemfola|rekovelle|fostimon|meriofert|pergoveris|elonva|cetrotide|cetrorelix|ganirelix|orgalutran|fyremadel|ovitrelle|pregnyl|buserelin|suprecur|decapeptyl|gonapeptyl|triptorelin|cyclogest|lubion|crinone|utrogestan|prolutex|progynova|clomifene|clomid|letrozole)\b/i';
const IVF_SITES = ['tummy_l' => 'Tummy, left', 'tummy_r' => 'Tummy, right', 'thigh_l' => 'Thigh, left', 'thigh_r' => 'Thigh, right', 'bottom_l' => 'Bottom, left', 'bottom_r' => 'Bottom, right'];
const IVF_PROFILE = [
    'treatment'  => ['Treatment', 'select', ['ivf' => 'IVF', 'icsi' => 'ICSI', 'iui' => 'IUI', 'fet' => 'Frozen embryo transfer', 'freeze' => 'Egg freezing', 'donor' => 'With donor eggs or sperm']],
    'clinic'     => ['Clinic', 'text', 100],
    'clinic_phone' => ['Clinic nurse line (and out of hours)', 'tel'],
    'cycle_start' => ['This cycle started', 'date'],
    'collection' => ['Egg collection', 'date'],
    'transfer'   => ['Transfer or insemination', 'date'],
    'test_date'  => ['Pregnancy test day', 'date'],
    'cycle_no'   => ['Cycle number', 'number', [1, 30, 1, '']],
    'funding'    => ['Funding', 'select', ['nhs' => 'NHS', 'private' => 'Self-funded', 'mixed' => 'Some of each']],
    'notes'      => ['Protocol and notes', 'textarea'],
];
const IVF_EVENTS = [
    'injection' => ['label' => 'Log an injection', 'saved' => 'Saved.', 'fields' => [
        'medicine' => ['Medicine', 'text', 60],
        'dose'     => ['Dose', 'text', 30],
        'site'     => ['Site', 'select', IVF_SITES],
    ]],
    'scan' => ['label' => 'Log a scan', 'saved' => 'Saved.', 'day_only' => true, 'fields' => [
        'follicles' => ['Follicles', 'number', [0, 60, 1, 'follicles']],
        'lead'      => ['Biggest follicle', 'number', [0, 40, 0.5, 'mm']],
        'lining'    => ['Lining', 'number', [0, 30, 0.1, 'mm lining']],
        'next'      => ['Next step', 'text', 120],
    ]],
    'symptom' => ['label' => 'Log how you feel', 'saved' => 'Saved.', 'fields' => [
        'signs' => ['Symptoms', 'checks', ['bloated' => 'Bloated', 'pain' => 'Tummy pain', 'sick' => 'Sick or being sick', 'breathless' => 'Breathless', 'less_pee' => 'Peeing less', 'bleeding' => 'Bleeding', 'mood' => 'Low or anxious']],
    ]],
];

/** The next injection site: round the list from the last one used. */
function ivf_repeat_details(int $userId, string $kind, array $details): array
{
    if ($kind === 'injection' && isset($details['site'], IVF_SITES[$details['site']])) {
        $keys = array_keys(IVF_SITES);
        $details['site'] = $keys[(array_search($details['site'], $keys, true) + 1) % count($keys)];
    }
    return $details;
}

function ivf_after_event(array $user, string $kind, array $details, ?float $amount): ?string
{
    $signs = (array) ($details['signs'] ?? []);
    if ($kind === 'symptom' && (in_array('breathless', $signs, true) || in_array('less_pee', $signs, true) || (in_array('bloated', $signs, true) && in_array('pain', $signs, true)))) {
        $phone = care_profile((int) $user['id'], 'fertility')['clinic_phone'] ?? null;
        return 'Call your clinic today' . ($phone ? " ($phone)" : '') . ': these can be signs of ovarian hyperstimulation (OHSS). If you are very breathless, have severe pain, or can hardly pee, go to A&E and say you are having fertility treatment.';
    }
    return null;
}

function ivf_sections(array $user, DateTimeImmutable $today): void
{
    $uid = (int) $user['id'];
    $canEdit = share_can('care', 'edit');
    $profile = care_profile($uid, 'fertility');
    $meds = meds_matching(user_medications($uid), IVF_MED_PATTERN);
    $injections = care_events($uid, 'fertility', 'injection', null, 60);
    $scans = care_events($uid, 'fertility', 'scan', null, 30);
    $symptoms = care_events($uid, 'fertility', 'symptom', null, 30);
    $phone = $profile['clinic_phone'] ?? null;
    $dates = [];
    foreach (['cycle_start' => 'Cycle started', 'collection' => 'Egg collection', 'transfer' => ($profile['treatment'] ?? '') === 'iui' ? 'Insemination' : 'Transfer', 'test_date' => 'Pregnancy test'] as $k => $label) {
        if (!empty($profile[$k])) {
            $dates[$profile[$k] . $k] = [$profile[$k], $label];
        }
    }
    foreach ($scans as $s) {
        $dates[local_time($s['happened_at'], 'Y-m-d') . 'scan' . $s['id']] = [local_time($s['happened_at'], 'Y-m-d'), 'Scan'];
    }
    ksort($dates);
    $twoWeek = !empty($profile['transfer']) && days_since($profile['transfer'], $today) >= 0 && (empty($profile['test_date']) || days_since($profile['test_date'], $today) <= 0);
    condition_help_box('Call your clinic' . ($phone ? ': ' . $phone : ''), 'if you have tummy swelling or pain, feel sick, are breathless or peeing less, especially in the days after egg collection or a positive test: these can be signs of OHSS. Go to A&amp;E for severe pain, fainting, heavy bleeding, or one-sided pain after a positive test. '
        . 'Missed an injection, or took it at the wrong time? Call the clinic before the next one.');
    ?>
<section class="card" id="fertility-calendar">
    <h2>This cycle</h2>
    <?php if ($twoWeek): $toGo = -days_since($profile['test_date'] ?? $profile['transfer'], $today); ?>
    <div class="tiles"><div class="tile"><span class="tile-label">Two-week wait</span><span class="tile-value">Day <?= days_since($profile['transfer'], $today) ?></span><span class="tile-meta"><?= !empty($profile['test_date']) ? ($toGo > 0 ? "$toGo day" . ($toGo === 1 ? '' : 's') . ' to test day' : 'test day') : 'after transfer' ?></span></div></div>
    <p class="small">Keep taking any progesterone or other support until the clinic tells you to stop. Testing early can give a wrong result (from the trigger injection, or too early to show). It's normal to find this wait hard: your clinic offers counselling, and Fertility Network UK has support.</p>
    <?php endif; ?>
    <?php if ($dates): ?>
    <ul class="plain small"><?php foreach ($dates as [$ymd, $label]): $d = days_since($ymd, $today); ?>
        <li><strong><?= h((new DateTimeImmutable($ymd))->format('D j M')) ?></strong> <?= h($label) ?><?= $d === 0 ? ' <span class="badge badge-due">today</span>' : ($d < 0 ? ' <span class="muted">in ' . -$d . ' day' . ($d === -1 ? '' : 's') . '</span>' : '') ?></li>
    <?php endforeach; ?></ul>
    <?php else: ?><p class="small">Add your dates below as the clinic gives them, and log scans as you go.</p><?php endif; ?>
    <?php if ($meds): ?><p class="small">Your fertility medicines: <?= h(med_names($meds)) ?>. Set exact times in Meds: trigger injections in particular must be at the time the clinic gives.</p><?php endif; ?>
</section>

<section class="card" id="fertility-injection">
    <h2>Injections</h2>
    <p class="small">Use a different spot each time. "Same again" moves on to the next site. Keep medicines in the fridge if the leaflet says so, and use a sharps bin.</p>
    <?php condition_diary('fertility', 'injection', $injections, $canEdit, 8); ?>
</section>

<section class="card" id="fertility-scan">
    <h2>Scans</h2>
    <?php condition_diary('fertility', 'scan', $scans, $canEdit, 6); ?>
</section>

<section class="card" id="fertility-symptom">
    <h2>How you feel</h2>
    <?php condition_diary('fertility', 'symptom', $symptoms, $canEdit, 6); ?>
    <p class="small">The HFEA (hfea.gov.uk) has independent information on treatments, success rates and clinics. Take folic acid, keep alcohol to none, and don't smoke while trying.</p>
</section>
    <?php
    condition_profile_card('fertility', 'Your treatment', $profile, $canEdit, 'Private by default: when you share your Pillbox, this category stays hidden unless you choose to share it.');
}

/* ------------------------------------------------------------------ Prostate and men's health */

const ALPHA_BLOCKER_PATTERN = '/\b(tamsulosin|flomaxtra|contiflo|alfuzosin|xatral|doxazosin|cardura|terazosin|prazosin|silodosin|urorec)\b/i';
const FIVE_ARI_PATTERN = '/\b(finasteride|proscar|propecia|dutasteride|avodart|combodart)\b/i';
const PROSTATE_CANCER_MED_PATTERN = '/\b(bicalutamide|casodex|enzalutamide|xtandi|apalutamide|erleada|darolutamide|nubeqa|abiraterone|zytiga|goserelin|zoladex|leuprorelin|prostap|triptorelin|decapeptyl|degarelix|firmagon|relugolix|orgovyx)\b/i';
const IPSS_QUESTIONS = [
    'q1' => 'Not emptying fully', 'q2' => 'Needing to go again within 2 hours', 'q3' => 'Stopping and starting', 'q4' => 'Hard to hold on (urgency)',
    'q5' => 'Weak stream', 'q6' => 'Pushing or straining to start', 'q7' => 'Times up at night',
];
const PROST_PROFILE = [
    'conditions' => ['Conditions', 'checks', ['bph' => 'Enlarged prostate (BPH)', 'surveillance' => 'Prostate cancer: active surveillance', 'treated' => 'Prostate cancer: treated', 'hormone' => 'Prostate cancer: on hormone therapy', 'prostatitis' => 'Prostatitis']],
    'urology'    => ['Urology team or nurse', 'text', 100],
    'phone'      => ['Phone', 'tel'],
    'psa_every'  => ['PSA test every', 'number', [1, 24, 1, 'months']],
    'family'     => ['A father or brother had prostate cancer, or I carry BRCA2', 'bool'],
    'cataract'   => ['I have had or am waiting for cataract surgery', 'bool'],
];
const PROST_EVENTS = [
    'ipss' => ['label' => 'Score your symptoms (IPSS)', 'saved' => 'Saved.', 'day_only' => true, 'fields' => [
        'q1'  => ['Not emptying fully', 'number', [0, 5, 1, 'emptying']],
        'q2'  => ['Needing to go again within 2 hours', 'number', [0, 5, 1, 'frequency']],
        'q3'  => ['Stopping and starting', 'number', [0, 5, 1, 'stop-start']],
        'q4'  => ['Hard to hold on (urgency)', 'number', [0, 5, 1, 'urgency']],
        'q5'  => ['Weak stream', 'number', [0, 5, 1, 'weak stream']],
        'q6'  => ['Pushing or straining to start', 'number', [0, 5, 1, 'straining']],
        'q7'  => ['Times up at night', 'number', [0, 5, 1, 'at night']],
        'qol' => ['If you had to live with this for the rest of your life (0 delighted, 6 terrible)', 'number', [0, 6, 1, 'quality of life']],
    ]],
];

/** IPSS total (0 to 35) from the seven questions. */
function prost_event_amount(string $kind, array $details, ?float $amount): ?float
{
    return $kind === 'ipss' ? (float) array_sum(array_map(fn ($k) => (float) ($details[$k] ?? 0), array_keys(IPSS_QUESTIONS))) : $amount;
}

function ipss_band(float $score): string
{
    return $score <= 7 ? 'mild' : ($score <= 19 ? 'moderate' : 'severe');
}

function prost_sections(array $user, DateTimeImmutable $today): void
{
    $uid = (int) $user['id'];
    $canEdit = share_can('care', 'edit');
    $profile = care_profile($uid, 'prostate');
    $meds = user_medications($uid);
    $alpha = meds_matching($meds, ALPHA_BLOCKER_PATTERN);
    $ari = meds_matching($meds, FIVE_ARI_PATTERN);
    $hormone = meds_matching($meds, PROSTATE_CANCER_MED_PATTERN);
    $scores = care_events($uid, 'prostate', 'ipss', null, 30);
    $psa = array_values(array_filter(recent_labs($uid, ['psa'], 20), fn ($l) => $l['test'] === 'psa'));
    condition_help_box('Get help straight away', 'Go to A&amp;E if you can\'t pee at all, especially with a painful, swollen tummy (urinary retention). See your GP soon about blood in your pee, pain peeing with a fever, or new bone pain if you have had prostate cancer.');
    $warnings = [];
    if ($alpha) {
        $warnings[] = ['info', med_names($alpha) . ' can make you dizzy when you stand up, especially with the first doses or with blood pressure tablets: stand up slowly, and take it at bedtime if your GP agrees. Before cataract surgery, tell the eye surgeon you take it (floppy iris).'];
    }
    if ($ari) {
        $warnings[] = ['info', med_names($ari) . ' roughly halves your PSA after 6 months. Tell anyone checking your PSA that you take it, so they double the result to compare.'];
    }
    if (count($psa) >= 2 && (float) $psa[0]['value'] > (float) $psa[1]['value'] * 1.5 && (float) $psa[0]['value'] > 1) {
        $warnings[] = ['warn', 'Your PSA went from ' . num((float) $psa[1]['value']) . ' to ' . num((float) $psa[0]['value']) . '. A rise can have many causes (an infection, a recent ride on a bike, ejaculation in the last 2 days); if nobody has talked to you about it, ask your GP or urology team.'];
    }
    condition_warnings($warnings);
    $lastScore = $scores ? (float) $scores[0]['amount'] : null;
    ?>
<section class="card" id="prostate-psa">
    <h2>PSA</h2>
    <?php if ($psa): ?>
    <div class="tiles"><div class="tile"><span class="tile-label">Last PSA</span><span class="tile-value"><?= h(num((float) $psa[0]['value'])) ?></span><span class="tile-meta">µg/L, <?= h(local_time($psa[0]['taken_at'], 'j M Y')) ?></span></div>
        <?php if ($lastScore !== null): ?><div class="tile"><span class="tile-label">IPSS</span><span class="tile-value"><?= (int) $lastScore ?></span><span class="tile-meta"><?= ipss_band($lastScore) ?> symptoms</span></div><?php endif; ?></div>
    <?php if ($trend = lab_trend_text($uid, 'psa', 8)): ?><p class="small">Over time: <?= h($trend) ?>.</p><?php endif; ?>
    <?php endif; ?>
    <p class="small">PSA is checked at regular intervals on active surveillance or after treatment<?= !empty($profile['psa_every']) ? ' (yours: every ' . (int) $profile['psa_every'] . ' months)' : '' ?>. Avoid vigorous exercise, cycling and ejaculation for 2 days before a test, and don't test during a water infection. <a href="<?= h(url('care.php?area=bloods#lab-psa')) ?>">Add results under Blood tests</a>.</p>
    <?php if (empty($profile['conditions'])): ?>
    <p class="small">There is no national screening programme for prostate cancer. From 50 you can ask your GP for a PSA test after talking through the pros and cons<?= !empty($profile['family']) ? '; with a family history or BRCA2, from 45, and you may be offered regular testing' : ', or from 45 if you are Black or have a family history' ?>.</p>
    <?php endif; ?>
    <?php if ($hormone): ?><p class="small"><strong>Hormone therapy (<?= h(med_names($hormone)) ?>):</strong> can cause hot flushes, tiredness, weight gain and thinner bones. Exercise helps; ask about a bone density scan, and have your blood pressure, sugar and cholesterol checked.</p><?php endif; ?>
</section>

<section class="card" id="prostate-ipss">
    <h2>Urinary symptoms</h2>
    <p class="small">The International Prostate Symptom Score. For each, over the last month, how often: 0 never, 1 less than 1 time in 5, 2 less than half the time, 3 about half the time, 4 more than half the time, 5 almost always (for times up at night, the number of times, 5 for 5 or more).
        Total 0 to 7 is mild, 8 to 19 moderate, 20 to 35 severe.</p>
    <?php condition_diary('prostate', 'ipss', $scores, $canEdit, 6); ?>
    <p class="small">Cutting down on caffeine, alcohol and fizzy drinks, drinking less in the 2 hours before bed, and bladder training can all help. A <a href="<?= h(url('care.php?area=bladder')) ?>">bladder diary</a> is useful before a urology appointment.</p>
</section>
    <?php
    condition_profile_card('prostate', 'Your prostate care', $profile, $canEdit);
}
