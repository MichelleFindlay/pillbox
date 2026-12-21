<?php
declare(strict_types=1);

/*
 * Brain and nerve conditions in Care (see conditions.php for how areas work):
 * - Multiple sclerosis: a relapse diary (new or worse symptoms for over 24 hours), monitoring for
 *   each disease-modifying treatment, MRI dates, fatigue and bladder.
 * - Stroke recovery: secondary prevention (blood pressure below 130/80, statin, antiplatelet or
 *   anticoagulant; National Clinical Guideline for Stroke 2023), rehab goals, FAST and DVLA rules.
 * - Dementia, for the person and the people caring for them: routines, an "about me" sheet,
 *   power of attorney and ReSPECT, a behaviour and sleep diary, and delirium warning signs.
 */

const MS_DMT_PATTERN = '/\b(ocrelizumab|ocrevus|ofatumumab|kesimpta|natalizumab|tysabri|tyruko|alemtuzumab|lemtrada|cladribine|mavenclad|fingolimod|gilenya|siponimod|mayzent|ozanimod|zeposia|ponesimod|ponvory|dimethyl fumarate|tecfidera|diroximel|vumerity|teriflunomide|aubagio|interferon beta|avonex|rebif|plegridy|betaferon|extavia|glatiramer|copaxone|brabio|ublituximab|briumvi)\b/i';
// What each treatment needs checking (MS Trust and the product information, summarised).
const MS_DMT_MONITORING = [
    '/natalizumab|tysabri|tyruko/i'              => 'JCV antibody test about every 6 months (the PML risk), and a yearly MRI. Tell your team about new problems with thinking, vision, speech or weakness that build up over days.',
    '/alemtuzumab|lemtrada/i'                    => 'Monthly blood and urine tests for 4 years after the last course (thyroid, platelets and kidneys). Report bruising, bleeding or blood in your pee straight away.',
    '/cladribine|mavenclad/i'                    => 'Blood counts (lymphocytes) before and during each year of treatment. No live vaccines.',
    '/fingolimod|gilenya|siponimod|mayzent|ozanimod|zeposia|ponesimod|ponvory/i' => 'An eye check (macular oedema) at about 3 to 4 months, blood counts and liver tests, and a yearly skin check. Don\'t stop suddenly without your team.',
    '/dimethyl fumarate|tecfidera|diroximel|vumerity/i' => 'Blood counts (lymphocytes) every 3 months, and kidney and liver tests. Flushing and tummy upset usually settle; take it with food.',
    '/teriflunomide|aubagio/i'                   => 'Liver tests (often every month at first) and blood pressure. Use contraception: it stays in the body for a long time.',
    '/ocrelizumab|ocrevus|ofatumumab|kesimpta|ublituximab|briumvi/i' => 'Infusions every 6 months (or monthly injections for ofatumumab). Antibody levels and infections are checked; have non-live vaccines before starting where you can.',
    '/interferon|avonex|rebif|plegridy|betaferon|extavia/i' => 'Blood counts and liver tests every few months, and thyroid tests. Rotate injection sites.',
    '/glatiramer|copaxone|brabio/i'               => 'No routine blood tests. Rotate injection sites to avoid skin changes.',
];
const DEMENTIA_MED_PATTERN = '/\b(donepezil|aricept|rivastigmine|exelon|galantamine|reminyl|memantine|ebixa)\b/i';
const ANTIPSYCHOTIC_PATTERN = '/\b(risperidone|risperdal|quetiapine|seroquel|olanzapine|zyprexa|haloperidol|haldol|aripiprazole|abilify|amisulpride)\b/i';
const ANTICHOLINERGIC_PATTERN = '/\b(oxybutynin|tolterodine|solifenacin|trospium|amitriptyline|nortriptyline|imipramine|chlorphenamine|piriton|promethazine|hyoscine|procyclidine|paroxetine)\b/i';
const STATIN_PATTERN = '/\b(\w+statin|lipitor|crestor)\b/i';
const ANTIPLATELET_PATTERN = '/\b(clopidogrel|plavix|aspirin|ticagrelor|brilique|prasugrel|dipyridamole|persantin)\b/i';

/* ------------------------------------------------------------------ Multiple sclerosis */

const MS_PROFILE = [
    'type'       => ['Type', 'select', ['cis' => 'Clinically isolated syndrome', 'rrms' => 'Relapsing remitting', 'spms' => 'Secondary progressive', 'ppms' => 'Primary progressive']],
    'nurse_phone' => ['MS nurse phone', 'tel'],
    'dmt'        => ['Disease-modifying treatment', 'text', 80],
    'dmt_start'  => ['Started it', 'date'],
    'last_mri'   => ['Last MRI scan', 'date'],
    'next_mri'   => ['Next MRI scan', 'date'],
    'jcv'        => ['JCV status (natalizumab)', 'select', ['neg' => 'Negative', 'pos' => 'Positive', 'unknown' => 'Not tested']],
    'dvla'       => ["I've told the DVLA (if I drive)", 'bool'],
];
const MS_SYMPTOMS = ['vision' => 'Eyesight', 'numb' => 'Numbness or tingling', 'weak' => 'Weakness', 'balance' => 'Balance or dizziness', 'walking' => 'Walking', 'bladder' => 'Bladder or bowel',
    'fatigue' => 'Fatigue', 'pain' => 'Pain or spasms', 'thinking' => 'Thinking or memory', 'speech' => 'Speech or swallowing'];
const MS_EVENTS = [
    'relapse' => ['label' => 'Log a possible relapse', 'saved' => 'Saved. Tell your MS nurse if it lasts more than 24 hours and you have no infection or fever.', 'day_only' => true, 'fields' => [
        'symptoms' => ['New or worse', 'checks', MS_SYMPTOMS],
        'impact'   => ['Effect on everyday life', 'select', ['mild' => 'Mild', 'moderate' => 'Moderate', 'severe' => 'Severe']],
        'over24'   => ['Lasted more than 24 hours', 'bool'],
        'infection' => ['I have an infection, fever or have been very hot', 'bool'],
        'steroids' => ['Treated with steroids', 'bool'],
        'told'     => ['Told my MS team', 'bool'],
    ]],
    'day' => ['label' => 'Log fatigue and bladder', 'saved' => 'Saved.', 'amount' => 'fatigue', 'day_only' => true, 'fields' => [
        'fatigue' => ['Fatigue (0 to 10)', 'number', [0, 10, 1, '/10 fatigue']],
        'urgency' => ['Bladder urgency or leaks', 'select', ['none' => 'None', 'some' => 'Some', 'lots' => 'A lot']],
        'night'   => ['Up at night to pee', 'number', [0, 15, 1, 'times at night']],
        'mood'    => ['Mood (0 to 10)', 'number', [0, 10, 1, '/10 mood']],
    ]],
];

function ms_after_event(array $user, string $kind, array $details, ?float $amount): ?string
{
    if ($kind === 'relapse' && !empty($details['over24']) && empty($details['infection']) && empty($details['told'])) {
        $phone = care_profile((int) $user['id'], 'ms')['nurse_phone'] ?? null;
        return 'This sounds like it could be a relapse. Call your MS nurse' . ($phone ? " ($phone)" : '') . ' in the next day or two: treatment works best early. Get urgent help for sudden loss of vision, weakness on one side or trouble swallowing.';
    }
    return null;
}

function ms_sections(array $user, DateTimeImmutable $today): void
{
    $uid = (int) $user['id'];
    $canEdit = share_can('care', 'edit');
    $profile = care_profile($uid, 'ms');
    $meds = user_medications($uid);
    $dmt = meds_matching($meds, MS_DMT_PATTERN);
    $relapses = care_events($uid, 'ms', 'relapse', null, 100);
    $days = care_events($uid, 'ms', 'day', null, 60);
    $year = array_filter($relapses, fn ($e) => !empty($e['details']['over24']) && $e['happened_at'] >= gmdate('Y-m-d H:i:s', time() - 365 * 86400));
    $text = $dmt ? med_names($dmt) : ($profile['dmt'] ?? '');
    $phone = $profile['nurse_phone'] ?? null;
    condition_help_box('A possible relapse', 'New symptoms, or old ones getting worse, that last more than 24 hours, at least 30 days after the last relapse, without an infection or being overheated. '
        . 'Infections (often a water infection) and heat can bring back old symptoms for a while (a pseudo-relapse): treating the infection helps. Call your MS nurse' . ($phone ? ' (' . h($phone) . ')' : '') . ' about a relapse; call 999 for sudden weakness on one side, or trouble breathing or swallowing.');
    $warnings = [];
    if (!empty($profile['next_mri']) && days_since($profile['next_mri'], $today) > 0) {
        $warnings[] = ['warn', 'Your next MRI was due on ' . (new DateTimeImmutable($profile['next_mri']))->format('j M Y') . '. If you haven\'t had a date, ask your MS team.'];
    }
    if (($profile['jcv'] ?? '') === 'pos' && meds_matching($meds, '/natalizumab|tysabri|tyruko/i')) {
        $warnings[] = ['info', 'JCV positive on natalizumab: your team will talk about the PML risk with you, especially after 2 years. Make sure you have regular MRIs.'];
    }
    condition_warnings($warnings);
    $week = array_filter($days, fn ($e) => $e['happened_at'] >= gmdate('Y-m-d H:i:s', time() - 7 * 86400));
    ?>
<section class="card" id="ms-relapse">
    <h2>Relapses</h2>
    <div class="tiles"><div class="tile"><span class="tile-label">Relapses</span><span class="tile-value"><?= count($year) ?></span><span class="tile-meta">last 12 months</span></div>
        <?php if (!empty($profile['last_mri'])): ?><div class="tile"><span class="tile-label">Last MRI</span><span class="tile-value"><?= h((new DateTimeImmutable($profile['last_mri']))->format('M Y')) ?></span><span class="tile-meta">&nbsp;</span></div><?php endif; ?></div>
    <?php condition_diary('ms', 'relapse', $relapses, $canEdit, 6); ?>
</section>

<section class="card" id="ms-day">
    <h2>Fatigue, bladder and mood</h2>
    <?php if ($week): ?><p class="small">Average fatigue this week: <strong><?= num(round(array_sum(array_column($week, 'amount')) / count($week), 1)) ?>/10</strong> over <?= count($week) ?> day<?= count($week) === 1 ? '' : 's' ?>.</p><?php endif; ?>
    <?php condition_diary('ms', 'day', $days, $canEdit, 7); ?>
    <p class="small">Fatigue management courses, pacing, cooling down in hot weather and treating poor sleep all help. Bladder urgency, getting up at night and leaks can be treated too: ask your MS nurse or a continence service.</p>
</section>

<section class="card guidance">
    <h2>Treatment<?= $text !== '' ? ': ' . h($text) : '' ?></h2>
    <?php $shown = false; foreach (MS_DMT_MONITORING as $pattern => $advice): if ($text !== '' && preg_match($pattern, $text)): $shown = true; ?>
    <p class="small"><?= h($advice) ?></p>
    <?php endif; endforeach; ?>
    <?php if (!$shown): ?><p class="small">Disease-modifying treatments reduce relapses and slow disability. Each needs its own checks: add yours under Meds, or the name below, to see them here.</p><?php endif; ?>
    <p class="small">Most treatments mean no live vaccines; have the yearly flu jab. Take vitamin D as advised, stop smoking (it speeds up MS), and plan pregnancy with your team, as some treatments must be stopped well before.
        You must tell the DVLA you have MS if you drive.</p>
</section>
    <?php
    condition_profile_card('ms', 'Your MS care', $profile, $canEdit);
}

/* ------------------------------------------------------------------ Stroke recovery */

const STROKE_PROFILE = [
    'date'      => ['Date of stroke or TIA', 'date'],
    'type'      => ['Type', 'select', ['ischaemic' => 'Stroke (a clot)', 'haemorrhagic' => 'Stroke (a bleed)', 'tia' => 'TIA (mini-stroke)']],
    'af'        => ['I have atrial fibrillation (AF)', 'bool'],
    'affected'  => ['What it affected', 'checks', ['left' => 'Left side', 'right' => 'Right side', 'speech' => 'Speech or language', 'swallow' => 'Swallowing', 'vision' => 'Eyesight', 'memory' => 'Memory or thinking', 'mood' => 'Mood', 'fatigue' => 'Tiredness']],
    'team_phone' => ['Stroke team or ESD phone', 'tel'],
    'goals'     => ['My rehab goals', 'textarea'],
    'hgv'       => ['I hold a bus or lorry licence', 'bool'],
];
const STROKE_EVENTS = [
    'progress' => ['label' => 'Log rehab progress', 'saved' => 'Saved. Small steps add up.', 'day_only' => true, 'fields' => [
        'goal'     => ['Goal', 'text', 120],
        'progress' => ['How it went', 'select', ['started' => 'Started working on it', 'better' => 'Getting better', 'achieved' => 'Achieved', 'harder' => 'Harder than before']],
        'minutes'  => ['Exercise or practice', 'number', [0, 600, 5, 'minutes']],
    ]],
];

function stroke_sections(array $user, DateTimeImmutable $today): void
{
    $uid = (int) $user['id'];
    $canEdit = share_can('care', 'edit');
    $profile = care_profile($uid, 'stroke');
    $meds = user_medications($uid);
    $statin = meds_matching($meds, STATIN_PATTERN);
    $antiplatelet = meds_matching($meds, ANTIPLATELET_PATTERN);
    $anticoag = meds_matching($meds, ANTICOAGULANT_PATTERN);
    $bp = recent_readings($uid, 'blood_pressure', 30);
    $latest = latest_labs($uid, ['ldl', 'cholesterol', 'hba1c']);
    $progress = care_events($uid, 'stroke', 'progress', null, 100);
    $since = !empty($profile['date']) ? days_since($profile['date'], $today) : null;
    $type = $profile['type'] ?? null;
    condition_help_box('Think FAST: call 999', '<strong>F</strong>ace dropped on one side, <strong>A</strong>rms: can\'t lift both and keep them there, <strong>S</strong>peech slurred or muddled, <strong>T</strong>ime to call 999. '
        . 'Also call 999 for sudden loss of vision, sudden severe headache, or sudden loss of balance. Even if symptoms go away (a TIA), get help the same day: the risk of a stroke is highest in the first few days.');
    $warnings = [];
    if ($type !== 'haemorrhagic') {
        if (!empty($profile['af']) && !$anticoag) {
            $warnings[] = ['warn', 'With AF, a blood thinner (anticoagulant) is usually advised after a stroke or TIA. If you don\'t take one, ask your GP or stroke team why.'];
        } elseif (empty($profile['af']) && !$antiplatelet && !$anticoag && $type !== null) {
            $warnings[] = ['warn', 'An antiplatelet medicine (usually clopidogrel) is usually advised for life after a stroke or TIA caused by a clot. If it isn\'t in your medicines, ask your GP.'];
        }
        if (!$statin && $type !== null) {
            $warnings[] = ['info', 'A statin is usually advised after a stroke or TIA caused by a clot. If you aren\'t taking one, ask your GP.'];
        }
    }
    if ($bp) {
        $avg = array_sum(array_column($bp, 'value1')) / count($bp);
        if ($avg >= 130) {
            $warnings[] = ['warn', 'Your average top blood pressure over the last month is ' . (int) round($avg) . '. After a stroke the aim is usually below 130/80: show your GP your readings.'];
        }
    }
    if (isset($latest['ldl']) && (float) $latest['ldl']['value'] > 1.8) {
        $warnings[] = ['info', 'Your last LDL cholesterol was ' . num((float) $latest['ldl']['value']) . ' mmol/L. After a stroke the usual aim is 1.8 or below: ask about your statin dose.'];
    }
    condition_warnings($warnings);
    ?>
<section class="card" id="stroke-prevention">
    <h2>Preventing another stroke</h2>
    <ul class="plain small">
        <li><strong>Blood pressure:</strong> aim below 130/80. <?= $bp ? 'Last reading ' . (int) $bp[0]['value1'] . '/' . (int) $bp[0]['value2'] . ' on ' . h(local_time($bp[0]['recorded_at'], 'j M')) . '.' : 'No readings in the last month: <a href="' . h(url('readings.php?metric=blood_pressure')) . '">add one</a>.' ?></li>
        <li><strong>Cholesterol:</strong> <?= $statin ? h(med_names($statin)) : 'no statin found in your medicines' ?><?= isset($latest['ldl']) ? '; LDL ' . h(num((float) $latest['ldl']['value'])) . ' mmol/L' : '' ?>.</li>
        <li><strong>Blood thinner:</strong> <?= $anticoag ? h(med_names($anticoag)) : ($antiplatelet ? h(med_names($antiplatelet)) : 'none found in your medicines') ?>.</li>
        <li><strong>Also:</strong> stop smoking, keep alcohol within 14 units a week, move more, and keep diabetes well controlled.</li>
    </ul>
</section>

<section class="card" id="stroke-progress">
    <h2>Rehab goals</h2>
    <?php if (!empty($profile['goals'])): ?><p class="small"><?= nl2br(h($profile['goals'])) ?></p><?php endif; ?>
    <p class="small">Set goals with your physio, speech and language therapist or occupational therapist. Most recovery happens in the first few months, but it can carry on for years with practice.</p>
    <?php condition_diary('stroke', 'progress', $progress, $canEdit, 8); ?>
</section>

<section class="card guidance">
    <h2>Driving and everyday life</h2>
    <?php if (!empty($profile['hgv'])): ?>
    <p class="small"><strong>Bus or lorry licence:</strong> you must stop driving these and tell the DVLA. You usually can't drive them for at least a year.</p>
    <?php endif; ?>
    <p class="small"><strong>Car or motorbike:</strong> don't drive for at least a month after a stroke or TIA<?= $since !== null && $since < 30 ? ' (that is until ' . h((new DateTimeImmutable($profile['date']))->modify('+1 month')->format('j M Y')) . ')' : '' ?>. After that you can start again if your doctor says you have recovered well enough; tell the DVLA if problems with your eyesight, movement, thinking or fits are still there after a month, or after more than one TIA.</p>
    <p class="small">Tiredness, low mood, anxiety and changes in thinking are common after a stroke and can be helped: tell your GP. The Stroke Association's helpline is 0303 3033 100.</p>
</section>
    <?php
    condition_profile_card('stroke', 'Your stroke recovery', $profile, $canEdit);
}

/* ------------------------------------------------------------------ Dementia */

const DEM_PROFILE = [
    'call_me'     => ['Likes to be called', 'text', 60],
    'diagnosis'   => ['Diagnosis', 'text', 100],
    'memory_service' => ['Memory service or dementia nurse phone', 'tel'],
    'about'       => ['About me: family, work, places that matter', 'textarea'],
    'routine'     => ['My daily routine (waking, meals, bedtime)', 'textarea'],
    'likes'       => ['Things I enjoy, and what calms me', 'textarea'],
    'upsets'      => ['What worries or upsets me', 'textarea'],
    'communication' => ['How to talk with me (hearing, glasses, language)', 'textarea'],
    'eating'      => ['Food, drink and help I need', 'textarea'],
    'herbert'     => ['Herbert Protocol form filled in (if I go missing)', 'bool'],
    'carer_assessment' => ['My carer has had a carer\'s assessment', 'bool'],
    'attendance_allowance' => ['Attendance Allowance or PIP claimed', 'bool'],
];
const DEM_EVENTS = [
    'behaviour' => ['label' => 'Log a difficult time', 'saved' => 'Saved. Patterns over a few weeks help the GP or memory service.', 'fields' => [
        'what'     => ['What happened', 'checks', ['confused' => 'More confused', 'agitated' => 'Agitated or restless', 'angry' => 'Angry or aggressive', 'wandering' => 'Walking about or trying to leave',
            'seeing' => 'Seeing or hearing things', 'sundowning' => 'Worse in the late afternoon', 'refused' => 'Refused medicines', 'eating' => 'Not eating or drinking', 'fall' => 'Fell']],
        'trigger'  => ['Possible trigger', 'checks', ['pain' => 'Pain', 'toilet' => 'Needing the toilet', 'hungry' => 'Hungry or thirsty', 'noise' => 'Noise or busy place', 'change' => 'Change of routine or place', 'tired' => 'Tired', 'unwell' => 'Unwell']],
        'helped'   => ['What helped', 'text', 150],
        'sudden'   => ['Came on suddenly (hours or days)', 'bool'],
    ]],
    'sleep' => ['label' => 'Log a night', 'saved' => 'Saved.', 'amount' => 'hours', 'day_only' => true, 'fields' => [
        'hours' => ['Hours of sleep', 'number', [0, 16, 0.5, 'hours']],
        'woke'  => ['Times up in the night', 'number', [0, 20, 1, 'times up']],
        'day_naps' => ['Slept a lot in the day', 'bool'],
    ]],
];

function dem_after_event(array $user, string $kind, array $details, ?float $amount): ?string
{
    if ($kind === 'behaviour' && !empty($details['sudden'])) {
        return 'Confusion that comes on suddenly can be delirium, often from an infection (such as a water infection), dehydration, constipation, pain or a new medicine. Call the GP today or 111; call 999 if they are very drowsy or hard to wake.';
    }
    return null;
}

function dem_sections(array $user, DateTimeImmutable $today): void
{
    $uid = (int) $user['id'];
    $canEdit = share_can('care', 'edit');
    $profile = care_profile($uid, 'dementia');
    $meds = user_medications($uid);
    $antipsychotic = meds_matching($meds, ANTIPSYCHOTIC_PATTERN);
    $anticholinergic = meds_matching($meds, ANTICHOLINERGIC_PATTERN);
    $behaviour = care_events($uid, 'dementia', 'behaviour', null, 200);
    $sleep = care_events($uid, 'dementia', 'sleep', null, 60);
    $month = array_filter($behaviour, fn ($e) => $e['happened_at'] >= gmdate('Y-m-d H:i:s', time() - 30 * 86400));
    $hours = [];
    foreach ($month as $e) {
        $hours[(int) local_time($e['happened_at'], 'G')] = ($hours[(int) local_time($e['happened_at'], 'G')] ?? 0) + 1;
    }
    $late = array_sum(array_intersect_key($hours, array_flip(range(15, 21))));
    condition_help_box('Sudden changes', 'If confusion gets much worse over hours or days, it may be delirium (often an infection, dehydration, constipation or a new medicine): call the GP today or 111. Call 999 if they are very drowsy, can\'t be woken, have fallen and hit their head, or have signs of a stroke. '
        . 'If they go missing, call 999 straight away and give the police the Herbert Protocol form if you have one.');
    $warnings = [];
    if ($antipsychotic) {
        $warnings[] = ['warn', med_names($antipsychotic) . ': antipsychotics in dementia raise the risk of stroke and falls. They should be the lowest dose for the shortest time, and reviewed at least every 6 weeks to 3 months. Ask the GP when it was last reviewed.'];
    }
    if ($anticholinergic) {
        $warnings[] = ['info', med_names($anticholinergic) . ' can make confusion worse in dementia. Ask the GP or pharmacist whether there is an alternative.'];
    }
    condition_warnings($warnings);
    ?>
<section class="card" id="dementia-behaviour">
    <h2>Difficult times</h2>
    <?php if ($month): ?>
    <div class="tiles"><div class="tile"><span class="tile-label">Last 30 days</span><span class="tile-value"><?= count($month) ?></span><span class="tile-meta">logged</span></div>
        <div class="tile"><span class="tile-label">3pm to 10pm</span><span class="tile-value"><?= $late ?></span><span class="tile-meta">late afternoon and evening</span></div></div>
    <?php if ($late * 2 > count($month) && count($month) >= 4): ?><p class="small">Most are late in the day ("sundowning"). Good daylight in the morning, keeping busy in the afternoon, a calm evening routine and closing curtains before dark can help.</p><?php endif; ?>
    <?php endif; ?>
    <p class="small">Distress is often a sign of a need: pain, hunger, thirst, needing the toilet, being too hot or cold, or being bored or overwhelmed. Noting what helped is as useful as what happened.</p>
    <?php condition_diary('dementia', 'behaviour', $behaviour, $canEdit, 8); ?>
</section>

<section class="card" id="dementia-sleep">
    <h2>Sleep</h2>
    <?php condition_diary('dementia', 'sleep', $sleep, $canEdit, 7); ?>
    <p class="small">Daylight and activity in the day, fewer long naps, less caffeine and fluids late in the evening, and a night light to find the toilet can all help.</p>
</section>

<section class="card guidance">
    <h2>Routines, planning and support</h2>
    <p class="small"><strong>Routines:</strong> the same order of the day, with medicines at the same times (Today can remind you, or you, as carer), and a weekly pill organiser or blister pack from the pharmacy.</p>
    <p class="small"><strong>Planning ahead:</strong> lasting power of attorney, ReSPECT and wishes are in <a href="<?= h(url('care.php?area=later_life#later_life-planning')) ?>">Later life</a>. Make them while the person can still take part.</p>
    <p class="small"><strong>For carers:</strong> ask the council for a carer's assessment, look into Attendance Allowance (over State Pension age) or PIP, and respite. Dementia UK's Admiral Nurse helpline is 0800 888 6678; Alzheimer's Society's support line is 0333 150 3456.</p>
    <p class="small">The "about me" details below go on the <a href="<?= h(url('condition_summary.php?area=dementia')) ?>">printable summary</a>, to share with hospitals, carers and day centres.</p>
</section>
    <?php
    condition_profile_card('dementia', 'About me', $profile, $canEdit, 'Like Alzheimer\'s Society\'s "This is me": what helps people who don\'t know you to care for you well.');
}
