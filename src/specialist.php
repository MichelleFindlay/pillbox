<?php
declare(strict_types=1);

/*
 * Specialist-led conditions in Care (see conditions.php for how areas work):
 * - Parkinson's: time-critical medicines (Parkinson's UK "Get It On Time"), an on/off and dyskinesia
 *   diary, medicines to avoid in hospital, and impulse control with dopamine agonists.
 * - Transplant: immunosuppressant levels (trough), same brand (MHRA), rejection and infection signs,
 *   no live vaccines, skin checks and the 24-hour number.
 * - Inflammatory arthritis: methotrexate once a week with folic acid on another day, DMARD blood
 *   monitoring (BSR), a flare diary with joint counts, and biologic timing.
 * - HIV: adherence from your doses, viral load and CD4 (BHIVA), U=U, interactions. Private by default.
 * - Sickle cell: a pain crisis diary, hydration, fever and acute chest warnings, hydroxycarbamide
 *   monitoring and a crisis card (NICE CG143, Sickle Cell Society standards).
 */

const PD_MED_PATTERN = '/\b(levodopa|co-?careldopa|sinemet|caramet|lecado|madopar|co-?beneldopa|stalevo|sastravi|ropinirole|requip|ropiqual|pramipexole|mirapexin|rotigotine|neupro|rasagiline|azilect|selegiline|eldepryl|zelapar|safinamide|xadago|entacapone|comtess|opicapone|ongentys|tolcapone|amantadine|apomorphine|apo-?go|dacepton|duodopa|produodopa|foslevodopa|lecigon)\b/i';
const PD_AGONIST_PATTERN = '/\b(ropinirole|requip|ropiqual|pramipexole|mirapexin|rotigotine|neupro|apomorphine|apo-?go)\b/i';
// Dopamine blockers that make Parkinson's worse (Parkinson's UK; domperidone is the usual choice for sickness instead).
const PD_AVOID_PATTERN = '/\b(metoclopramide|maxolon|prochlorperazine|stemetil|buccastem|haloperidol|haldol|chlorpromazine|levomepromazine|nozinan|risperidone|olanzapine|amisulpride|sulpiride|trifluoperazine|promazine|droperidol)\b/i';
const TX_MED_PATTERN = '/\b(tacrolimus|prograf|advagraf|adoport|envarsus|modigraf|dailiport|ciclosporin|cyclosporin\w*|neoral|capimune|deximune|mycophenol\w*|cellcept|myfortic|azathioprine|imuran|sirolimus|rapamune|everolimus|certican|belatacept|nulojix)\b/i';
// Medicines that change tacrolimus or ciclosporin levels a lot.
const TX_INTERACT_PATTERN = '/\b(clarithromycin|erythromycin|fluconazole|itraconazole|voriconazole|posaconazole|ketoconazole|diltiazem|verapamil|rifampicin|carbamazepine|phenytoin|phenobarbital|st\.? john\'?s wort)\b/i';
const METHOTREXATE_PATTERN = '/\b(methotrexate|metoject|zlatal|nordimet|jylamvo|maxtrex)\b/i';
const FOLIC_PATTERN = '/\b(folic acid|folate)\b/i';
const DMARD_PATTERN = '/\b(methotrexate|metoject|zlatal|nordimet|jylamvo|sulfasalazine|salazopyrin|hydroxychloroquine|plaquenil|quinoric|leflunomide|arava|azathioprine|mycophenolate|ciclosporin)\b/i';
const BIOLOGIC_PATTERN = '/\b(adalimumab|humira|amgevita|imraldi|hyrimoz|idacio|yuflyma|hulio|etanercept|enbrel|benepali|erelzi|certolizumab|cimzia|golimumab|simponi|infliximab|remsima|flixabi|inflectra|tocilizumab|roactemra|sarilumab|kevzara|abatacept|orencia|rituximab|truxima|baricitinib|olumiant|tofacitinib|xeljanz|upadacitinib|rinvoq|filgotinib|jyseleca|secukinumab|cosentyx|ixekizumab|taltz|ustekinumab|stelara|guselkumab|tremfya|bimekizumab|bimzelx|risankizumab|skyrizi|anakinra|kineret|belimumab|benlysta|anifrolumab)\b/i';
const ART_PATTERN = '/\b(biktarvy|bictegravir|dolutegravir|tivicay|triumeq|dovato|juluca|genvoya|stribild|odefsey|eviplera|atripla|symtuza|darunavir|prezista|rezolsta|raltegravir|isentress|rilpivirine|edurant|rekambys|doravirine|pifeltro|delstrigo|efavirenz|sustiva|lamivudine|epivir|abacavir|kivexa|ziagen|zidovudine|combivir|tenofovir|viread|emtricitabine|descovy|truvada|vocabria|cabotegravir|atazanavir|reyataz|evotaz|ritonavir|norvir|cobicistat|tybost|lenacapavir|sunlenca|maraviroc|celsentri|nevirapine|etravirine|intelence|fostemsavir|rukobia)\b/i';
const ART_BOOSTED_PATTERN = '/\b(ritonavir|norvir|cobicistat|tybost|genvoya|stribild|symtuza|rezolsta|evotaz|darunavir|atazanavir)\b/i';
const ART_INTEGRASE_PATTERN = '/\b(biktarvy|bictegravir|dolutegravir|tivicay|triumeq|dovato|juluca|raltegravir|isentress|genvoya|stribild)\b/i';
const ANTACID_IRON_PATTERN = '/\b(gaviscon|rennie|antacid|calcium carbonate|adcal|calcichew|accrete|ferrous|iron|feroglobin|magnesium|aluminium hydroxide|zinc)\b/i';
const PPI_PATTERN = '/\b(omeprazole|lansoprazole|esomeprazole|pantoprazole|rabeprazole|losec|nexium|zoton)\b/i';
const INHALED_STEROID_PATTERN = '/\b(fluticasone|flixotide|flixonase|avamys|seretide|relvar|trelegy|budesonide|pulmicort|symbicort|rhinocort|mometasone|nasonex|beclometasone|clenil|fostair|qvar)\b/i';
const HYDROXYCARBAMIDE_PATTERN = '/\b(hydroxycarbamide|hydroxyurea|siklos|xromi|hydrea)\b/i';
const PENICILLIN_V_PATTERN = '/\b(phenoxymethylpenicillin|penicillin v|erythromycin)\b/i';

/** The newest result of each test: [test => row]. */
function latest_labs(int $userId, array $tests, int $limit = 60): array
{
    $latest = [];
    foreach (recent_labs($userId, $tests, $limit) as $l) {
        $latest[$l['test']] ??= $l;
    }
    return $latest;
}

/** Results of one test over time, as "4.2 (Jan 26) → 5.1 (Mar 26)", oldest first. */
function lab_trend_text(int $userId, string $test, int $n = 6): string
{
    $rows = array_slice(array_values(array_filter(recent_labs($userId, [$test], 40), fn ($l) => $l['test'] === $test)), 0, $n);
    return count($rows) > 1 ? implode(' → ', array_map(fn ($l) => num((float) $l['value']) . ' (' . local_time($l['taken_at'], 'M y') . ')', array_reverse($rows))) : '';
}

/** Tiles for the latest results of some tests. */
function lab_tiles(array $latest, array $labels): void
{
    if (!array_intersect_key($latest, $labels)) {
        return;
    }
    echo '<div class="tiles">';
    foreach ($labels as $t => $label) {
        if (isset($latest[$t])) {
            echo '<div class="tile"><span class="tile-label">' . h($label) . '</span><span class="tile-value">' . h(num((float) $latest[$t]['value'])) . '</span><span class="tile-meta">'
                . h(trim($latest[$t]['unit'] . ', ' . local_time($latest[$t]['taken_at'], 'j M Y'), ', ')) . '</span></div>';
        }
    }
    echo '</div>';
}

/** Adherence over the last few weeks for some medicines: [taken, expected], or null without regular doses. */
function adherence_for(array $user, array $meds, DateTimeImmutable $today, int $days = 28): ?array
{
    if (!$meds) {
        return null;
    }
    $taken = $expected = 0;
    $ids = array_column($meds, 'id');
    foreach (adherence(dose_slots($user, $today->modify('-' . ($days - 1) . ' days'), $today)) as $id => $row) {
        if (in_array($id, $ids)) {
            $taken += $row['taken'];
            $expected += $row['expected'];
        }
    }
    return $expected ? [$taken, $expected] : null;
}

/** Does a schedule list put a medicine on more than one day a week? (For once-weekly methotrexate.) */
function schedules_more_than_weekly(array $rows): bool
{
    $days = 0;
    foreach ($rows as $s) {
        if ($s['every_days'] !== null && (int) $s['every_days'] < 7) {
            return true;
        }
        if ($s['every_days'] === null && $s['cycle_phase'] === null) {
            $days |= (int) $s['days_mask'];
        }
    }
    return substr_count(decbin($days), '1') > 1;
}

/* ------------------------------------------------------------------ Parkinson's */

const PD_PROFILE = [
    'diagnosed'   => ['Year diagnosed', 'number', [1950, 2100, 1, '']],
    'nurse_phone' => ["Parkinson's nurse phone", 'tel'],
    'consultant'  => ['Consultant or clinic', 'text', 100],
    'device'      => ['Device or pump', 'select', ['none' => 'None', 'dbs' => 'Deep brain stimulation', 'apomorphine' => 'Apomorphine pump or pen', 'duodopa' => 'Duodopa or Produodopa']],
    'swallow'     => ['I sometimes have trouble swallowing tablets', 'bool'],
    'card'        => ["I carry a Parkinson's medicines card", 'bool'],
    'dvla'        => ["I've told the DVLA (if I drive)", 'bool'],
];
const PD_STATES = ['on' => 'On: moving well', 'on_dysk' => 'On, with troublesome dyskinesia', 'wearing' => 'Wearing off', 'off' => 'Off: stiff, slow or frozen'];
const PD_EVENTS = [
    'state' => ['label' => 'Log on or off', 'saved' => 'Saved. A few days of this diary helps your team adjust your dose times.', 'fields' => [
        'state'    => ['How you are', 'select', PD_STATES],
        'symptoms' => ['Also', 'checks', ['tremor' => 'Tremor', 'freezing' => 'Freezing', 'fall' => 'Fell', 'sleepy' => 'Sudden sleepiness', 'hallucinations' => 'Seeing things',
            'dizzy' => 'Dizzy standing up', 'swallow' => 'Trouble swallowing', 'pain' => 'Pain or cramps', 'mood' => 'Low or anxious']],
    ]],
];

/** Is this medicine (or schedule row) time-critical: ticked on the medicine, or a Parkinson's medicine with the area on? */
function med_time_critical(array $user, array $med): bool
{
    if (!empty($med['time_critical'])) {
        return true;
    }
    return preg_match(PD_MED_PATTERN, $med['name'] . ' ' . ($med['brand'] ?? '')) === 1 && in_array('parkinsons', user_care_areas($user), true);
}

function pd_sections(array $user, DateTimeImmutable $today): void
{
    $uid = (int) $user['id'];
    $canEdit = share_can('care', 'edit');
    $profile = care_profile($uid, 'parkinsons');
    $meds = user_medications($uid);
    $pd = meds_matching($meds, PD_MED_PATTERN);
    $avoid = meds_matching($meds, PD_AVOID_PATTERN);
    $agonists = meds_matching($meds, PD_AGONIST_PATTERN);
    $states = care_events($uid, 'parkinsons', 'state', null, 200);
    $schedules = $pd ? schedules_by_medication(array_column($pd, 'id'), $today->format('Y-m-d')) : [];
    $late = $pd ? array_filter(dose_slots($user, $today->modify('-6 days'), $today), fn ($s) => in_array($s['schedule']['medication_id'], array_column($pd, 'id'))
        && $s['log'] && $s['log']['status'] === 'taken' && strtotime($s['log']['taken_at'] . ' UTC') - strtotime($s['utc'] . ' UTC') > 30 * 60) : [];
    condition_help_box('Medicines on time, every time', "Parkinson's medicines must be taken on time: even 30 minutes late can mean stiffness, freezing, falls or trouble swallowing. "
        . "In hospital, tell staff straight away, show your medicines card, and ask to take your own. Never stop levodopa suddenly, even if you can't eat (\"nil by mouth\"): ask for a patch or another route. "
        . 'Call 999 for a fall with a head injury, sudden confusion, or a very high temperature with severe stiffness.');
    $warnings = [];
    if ($avoid) {
        $warnings[] = ['bad', med_names($avoid) . " can make Parkinson's much worse (it blocks dopamine). Ask your Parkinson's nurse or pharmacist before taking it: domperidone is usually used for sickness instead."];
    }
    if ($agonists) {
        $warnings[] = ['info', med_names($agonists) . ' can cause impulse control problems (gambling, shopping, eating or sex drive) and sudden sleepiness. Tell your team if you or your family notice changes; don\'t stop it suddenly.'];
    }
    if (count($late) >= 2) {
        $warnings[] = ['warn', count($late) . ' doses this week were taken more than 30 minutes late. Pillbox sends a second reminder at 30 minutes for time-critical medicines, even in quiet hours.'];
    }
    condition_warnings($warnings);
    $week = array_filter($states, fn ($e) => $e['happened_at'] >= gmdate('Y-m-d H:i:s', time() - 7 * 86400));
    $count = fn (string $state) => count(array_filter($week, fn ($e) => ($e['details']['state'] ?? '') === $state));
    ?>
<section class="card" id="parkinsons-meds">
    <h2>Your Parkinson's medicines</h2>
    <?php if ($pd): ?>
    <ul class="plain"><?php foreach ($pd as $m): $times = array_unique(array_map(fn ($s) => substr($s['dose_time'], 0, 5), $schedules[$m['id']] ?? [])); sort($times); ?>
        <li><strong><?= h(trim($m['name'] . ' ' . ($m['strength'] ?? ''))) ?></strong> <?= $m['as_needed'] ? '<span class="muted small">as needed</span>' : h($times ? implode(', ', $times) : 'no times set') ?> <span class="badge">time-critical</span></li>
    <?php endforeach; ?></ul>
    <p class="small">These are treated as time-critical: Today moves them to "Running late" after 30 minutes, and a second reminder is sent at 30 minutes, even in quiet hours.
        Print this list from the <a href="<?= h(url('condition_summary.php?area=parkinsons')) ?>">clinician summary</a> to take into hospital, with Parkinson's UK's "Get It On Time" medicines card.</p>
    <?php else: ?>
    <p class="small">No Parkinson's medicines found in your medicines yet. Add them under Meds with their exact times; they will be marked time-critical.</p>
    <?php endif; ?>
    <p class="small">Levodopa works better taken 30 to 60 minutes before meals high in protein (meat, fish, eggs, dairy), or with a snack low in protein if it makes you sick. Ask your nurse before changing how you take it.</p>
</section>

<section class="card" id="parkinsons-state">
    <h2>On and off diary</h2>
    <?php if ($week): ?>
    <div class="tiles">
        <div class="tile"><span class="tile-label">On</span><span class="tile-value"><?= $count('on') ?></span><span class="tile-meta">last 7 days</span></div>
        <div class="tile"><span class="tile-label">Dyskinesia</span><span class="tile-value"><?= $count('on_dysk') ?></span><span class="tile-meta">last 7 days</span></div>
        <div class="tile"><span class="tile-label">Wearing off or off</span><span class="tile-value"><?= $count('wearing') + $count('off') ?></span><span class="tile-meta">last 7 days</span></div>
    </div>
    <?php endif; ?>
    <p class="small">Log how you are every hour or two for a few days before an appointment, especially around dose times: it shows when doses wear off, and whether dyskinesia comes at the peak.</p>
    <?php condition_diary('parkinsons', 'state', $states, $canEdit, 10); ?>
</section>

<section class="card guidance">
    <h2>Living with Parkinson's</h2>
    <p class="small"><strong>Driving:</strong> you must tell the DVLA (DVA in Northern Ireland) and your insurer. Many people carry on driving after a medical check.</p>
    <p class="small"><strong>Exercise:</strong> regular exercise that gets you a little out of breath helps movement, balance and mood. Ask for physiotherapy, speech and language therapy (voice and swallowing) and occupational therapy.</p>
    <p class="small"><strong>Constipation, low mood, sleep, dizziness on standing and memory</strong> are part of Parkinson's too: tell your team, as they can all be treated. Parkinson's UK's helpline is 0808 800 0303.</p>
</section>
    <?php
    condition_profile_card('parkinsons', "Your Parkinson's care", $profile, $canEdit);
}

/* ------------------------------------------------------------------ Transplant */

const TX_PROFILE = [
    'organ'       => ['Transplant', 'select', ['kidney' => 'Kidney', 'liver' => 'Liver', 'heart' => 'Heart', 'lung' => 'Lung', 'pancreas' => 'Pancreas or kidney-pancreas', 'stem_cell' => 'Stem cell or bone marrow', 'other' => 'Other']],
    'date'        => ['Transplant date', 'date'],
    'unit_phone'  => ['Transplant unit 24-hour number', 'tel'],
    'unit'        => ['Transplant centre', 'text', 100],
    'brand'       => ['Tacrolimus or ciclosporin brand', 'text', 60],
    'target'      => ['My target level, if I know it', 'text', 60],
    'level_time'  => ['My level is checked', 'select', ['12h' => '12 hours after the evening dose (twice daily)', '24h' => '24 hours after the dose (once daily)', 'other' => 'As my team told me']],
    'skin_check'  => ['I have a yearly skin check', 'bool'],
];
const TX_SIGNS = ['fever' => 'Temperature 38°C or above', 'shivers' => 'Shivery or flu-like', 'less_urine' => 'Peeing less', 'swelling' => 'Swelling or weight gain', 'tender' => 'Pain over the transplant',
    'breathless' => 'Breathless or a cough', 'diarrhoea' => 'Diarrhoea or being sick', 'jaundice' => 'Yellow skin or eyes', 'tremor' => 'Shaky or a headache', 'rash' => 'A rash'];
const TX_EVENTS = [
    'symptom' => ['label' => 'Log symptoms', 'saved' => 'Saved.', 'fields' => [
        'signs' => ['Symptoms', 'checks', TX_SIGNS],
        'temp'  => ['Temperature', 'number', [33, 43, 0.1, '°C']],
    ]],
];

function tx_after_event(array $user, string $kind, array $details, ?float $amount): ?string
{
    $urgent = array_intersect((array) ($details['signs'] ?? []), ['fever', 'shivers', 'less_urine', 'tender', 'breathless', 'jaundice']);
    if ($urgent || (float) ($details['temp'] ?? 0) >= 38) {
        $phone = care_profile((int) $user['id'], 'transplant')['unit_phone'] ?? null;
        return 'Call your transplant unit now' . ($phone ? " ($phone)" : '') . ': these can be signs of rejection or infection, which need checking the same day. If it is your diarrhoea or sickness, ask about your doses too.';
    }
    return null;
}

function tx_sections(array $user, DateTimeImmutable $today): void
{
    $uid = (int) $user['id'];
    $canEdit = share_can('care', 'edit');
    $profile = care_profile($uid, 'transplant');
    $phone = $profile['unit_phone'] ?? null;
    $meds = user_medications($uid);
    $tx = meds_matching($meds, TX_MED_PATTERN);
    $calcineurin = array_filter($tx, fn ($m) => preg_match('/tacrolimus|prograf|advagraf|adoport|envarsus|modigraf|dailiport|ciclosporin|cyclosporin|neoral|capimune|deximune/i', $m['name'] . ' ' . ($m['brand'] ?? '')));
    $interact = meds_matching($meds, TX_INTERACT_PATTERN);
    $nsaids = array_filter(meds_matching($meds, NSAID_PATTERN), fn ($m) => !preg_match('/aspirin/i', $m['name']));
    $latest = latest_labs($uid, ['tacrolimus', 'ciclosporin', 'creatinine', 'egfr', 'alt', 'wbc']);
    $symptoms = care_events($uid, 'transplant', 'symptom');
    condition_help_box('Call your transplant unit' . ($phone ? ': ' . $phone : ''), 'the same day for a temperature of 38°C or above, shivers or flu-like symptoms, pain or tenderness over the transplant, peeing much less, sudden weight gain or swelling, breathlessness, or diarrhoea or sickness that stops you keeping your tablets down. '
        . 'Never stop or change your anti-rejection medicines on your own. Call 999 for chest pain or severe breathlessness.' . ($phone ? '' : ' <strong>Add the number below so it is always here.</strong>'));
    $warnings = [];
    if ($interact && $calcineurin) {
        $warnings[] = ['bad', med_names($interact) . ' can change ' . med_names($calcineurin) . ' levels a lot. Check with your transplant team before starting or stopping it: you may need an extra level check.'];
    }
    if ($nsaids) {
        $warnings[] = ['warn', med_names($nsaids) . ': anti-inflammatory painkillers can harm the kidneys alongside anti-rejection medicines. Ask your transplant team; paracetamol is usually safer.'];
    }
    condition_warnings($warnings);
    ?>
<section class="card" id="transplant-levels">
    <h2>Anti-rejection medicines and levels</h2>
    <?php lab_tiles($latest, ['tacrolimus' => 'Tacrolimus', 'ciclosporin' => 'Ciclosporin', 'creatinine' => 'Creatinine', 'egfr' => 'eGFR']); ?>
    <?php if ($trend = lab_trend_text($uid, isset($latest['ciclosporin']) && !isset($latest['tacrolimus']) ? 'ciclosporin' : 'tacrolimus')): ?><p class="small">Levels over time: <?= h($trend) ?>.</p><?php endif; ?>
    <?php if ($tx): ?><p class="small">You take <strong><?= h(med_names($tx)) ?></strong>. Take them at the same times every day: Today can remind you.</p><?php endif; ?>
    <p class="small"><strong>Level checks:</strong> the blood test is a "trough" level, taken just before a dose. On the morning of the test, bring your dose with you and take it straight after the blood is taken<?= ($profile['level_time'] ?? '') === '24h' ? ' (about 24 hours after your last once-daily dose)' : ' (about 12 hours after your evening dose)' ?>.
        <a href="<?= h(url('care.php?area=bloods#lab-tacrolimus')) ?>">Add results under Blood tests</a>, choosing "just before a dose".</p>
    <p class="small"><strong>Same brand every time:</strong> tacrolimus and ciclosporin brands are not interchangeable. Check the name on every supply<?= !empty($profile['brand']) ? ' is ' . h($profile['brand']) : '' ?>, and ask before accepting a different one. Avoid grapefruit, pomelo and St John's wort.</p>
</section>

<section class="card" id="transplant-symptom">
    <h2>Symptoms</h2>
    <?php condition_diary('transplant', 'symptom', $symptoms, $canEdit, 6); ?>
</section>

<section class="card guidance">
    <h2>Staying well</h2>
    <p class="small"><strong>Vaccines:</strong> have the yearly flu jab, COVID-19 and pneumococcal vaccines, and the non-live shingles vaccine (Shingrix). Don't have live vaccines (such as yellow fever, MMR, BCG, oral typhoid or nasal flu) while on anti-rejection medicines: tell anyone giving you a vaccine that you have a transplant.</p>
    <p class="small"><strong>Skin:</strong> anti-rejection medicines raise the risk of skin cancer. Use high-factor sunscreen, cover up, and show your GP any new or changing patch, lump or mole. A yearly skin check is advised.</p>
    <p class="small"><strong>Infections:</strong> wash your hands, keep up food hygiene (no unpasteurised cheese, raw eggs or undercooked meat), and tell your team about chickenpox or shingles contact, as you may need treatment.</p>
</section>
    <?php
    condition_profile_card('transplant', 'Your transplant', $profile, $canEdit);
}

/* ------------------------------------------------------------------ Inflammatory arthritis */

const RA_PROFILE = [
    'condition'   => ['Condition', 'select', ['ra' => 'Rheumatoid arthritis', 'psa' => 'Psoriatic arthritis', 'axspa' => 'Axial spondyloarthritis', 'lupus' => 'Lupus', 'other' => 'Other inflammatory condition']],
    'advice_line' => ['Rheumatology advice line', 'tel'],
    'mtx_day'     => ['Methotrexate day', 'select', ['1' => 'Monday', '2' => 'Tuesday', '3' => 'Wednesday', '4' => 'Thursday', '5' => 'Friday', '6' => 'Saturday', '7' => 'Sunday']],
    'biologic_every' => ['Biologic or injection every', 'number', [1, 26, 1, 'weeks']],
    'bloods_every' => ['Monitoring bloods every', 'number', [1, 26, 1, 'weeks']],
    'shared_care' => ['My GP does my monitoring bloods (shared care)', 'bool'],
];
const RA_EVENTS = [
    'flare' => ['label' => 'Log how your joints are', 'saved' => 'Saved. If a flare lasts more than a few days, call your advice line.', 'amount' => 'tender', 'day_only' => true, 'fields' => [
        'tender'   => ['Tender joints', 'number', [0, 28, 1, 'tender']],
        'swollen'  => ['Swollen joints', 'number', [0, 28, 1, 'swollen']],
        'stiff'    => ['Morning stiffness', 'number', [0, 600, 5, 'min stiff']],
        'pain'     => ['Pain (0 to 10)', 'number', [0, 10, 1, '/10 pain']],
        'fatigue'  => ['Tiredness (0 to 10)', 'number', [0, 10, 1, '/10 tired']],
        'flare'    => ['This is a flare', 'bool'],
    ]],
];

function ra_sections(array $user, DateTimeImmutable $today): void
{
    $uid = (int) $user['id'];
    $canEdit = share_can('care', 'edit');
    $profile = care_profile($uid, 'arthritis');
    $meds = user_medications($uid);
    $mtx = meds_matching($meds, METHOTREXATE_PATTERN);
    $folic = meds_matching($meds, FOLIC_PATTERN);
    $dmards = meds_matching($meds, DMARD_PATTERN);
    $bio = meds_matching($meds, BIOLOGIC_PATTERN);
    $schedules = $mtx || $folic ? schedules_by_medication(array_column(array_merge($mtx, $folic), 'id'), $today->format('Y-m-d')) : [];
    $latest = latest_labs($uid, ['wbc', 'neutrophils', 'alt', 'egfr', 'crp', 'esr', 'platelets']);
    $diary = care_events($uid, 'arthritis', 'flare', null, 120);
    $line = $profile['advice_line'] ?? null;
    condition_help_box('Call your advice line' . ($line ? ': ' . $line : ''), 'if you have a flare that lasts more than a few days. On methotrexate or other DMARDs, contact your GP or advice line the same day for a fever, sore throat, mouth ulcers, unexplained bruising or bleeding, a new cough or breathlessness, or yellow skin. '
        . 'Pause biologic injections while you have an infection with a fever, and ask your team when to restart.');
    $warnings = [];
    foreach ($mtx as $m) {
        if (schedules_more_than_weekly($schedules[$m['id']] ?? [])) {
            $warnings[] = ['bad', $m['name'] . ' is set up on more than one day a week. Methotrexate for arthritis is taken ONCE a week, on the same day: taking it daily by mistake is dangerous. Check your schedule in Meds.'];
        }
    }
    $mtxDays = 0;
    foreach ($mtx as $m) {
        foreach ($schedules[$m['id']] ?? [] as $s) {
            $mtxDays |= (int) $s['days_mask'];
        }
    }
    foreach ($folic as $m) {
        foreach ($schedules[$m['id']] ?? [] as $s) {
            if ($mtxDays && $mtxDays !== 127 && ((int) $s['days_mask'] & $mtxDays)) {
                $warnings[] = ['info', 'Folic acid is set up on the same day as methotrexate. It is usually taken on a different day: follow what your team told you.'];
                break 2;
            }
        }
    }
    if ($mtx && preg_grep('/trimethoprim|septrin|co-trimoxazole/i', array_column($meds, 'name'))) {
        $warnings[] = ['bad', 'Trimethoprim and co-trimoxazole must not be taken with methotrexate. Contact your GP or pharmacist today.'];
    }
    if ($mtx && could_be_pregnant($user)) {
        $warnings[] = ['info', 'Methotrexate harms an unborn baby. Use contraception, and talk to your team before trying for a baby: it needs stopping beforehand.'];
    }
    condition_warnings($warnings);
    $recent = array_slice($diary, 0, 8);
    ?>
<section class="card" id="arthritis-flare">
    <h2>Joints diary</h2>
    <?php if ($recent): $last = $recent[0]['details']; ?>
    <div class="tiles">
        <div class="tile"><span class="tile-label">Tender</span><span class="tile-value"><?= (int) ($last['tender'] ?? 0) ?></span><span class="tile-meta">of 28 joints</span></div>
        <div class="tile"><span class="tile-label">Swollen</span><span class="tile-value"><?= (int) ($last['swollen'] ?? 0) ?></span><span class="tile-meta">of 28 joints</span></div>
        <?php if (isset($last['stiff'])): ?><div class="tile"><span class="tile-label">Stiffness</span><span class="tile-value"><?= (int) $last['stiff'] ?></span><span class="tile-meta">minutes</span></div><?php endif; ?>
    </div>
    <?php endif; ?>
    <p class="small">The 28-joint count looks at shoulders, elbows, wrists, knuckles, finger middle joints and knees. Your team combines it with a blood test (ESR or CRP) for your DAS28 score.</p>
    <?php condition_diary('arthritis', 'flare', $diary, $canEdit, 8); ?>
</section>

<section class="card" id="arthritis-meds">
    <h2>Medicines and monitoring</h2>
    <?php lab_tiles($latest, ['wbc' => 'White cells', 'neutrophils' => 'Neutrophils', 'alt' => 'ALT', 'egfr' => 'eGFR', 'crp' => 'CRP', 'esr' => 'ESR']); ?>
    <?php if ($mtx): ?>
    <p class="small"><strong>Methotrexate (<?= h(med_names($mtx)) ?>):</strong> once a week, on the same day<?= isset($profile['mtx_day']) ? ' (' . h(RA_PROFILE['mtx_day'][2][$profile['mtx_day']]) . ')' : '' ?>. Folic acid is usually taken on a different day. Keep alcohol well within 14 units a week. Avoid trimethoprim, and check any new medicine with a pharmacist.</p>
    <?php endif; ?>
    <?php if ($dmards): ?>
    <p class="small"><strong>Monitoring bloods</strong> (blood count, liver and kidney tests) for <?= h(med_names($dmards)) ?>: usually every 2 weeks when starting, monthly for 3 months, then every 3 months once stable (British Society for Rheumatology). Hydroxychloroquine needs a yearly eye scan after 5 years instead. <a href="<?= h(url('care.php?area=bloods')) ?>">Add results under Blood tests</a>.</p>
    <?php endif; ?>
    <?php if ($bio): ?>
    <p class="small"><strong>Biologics and JAK inhibitors (<?= h(med_names($bio)) ?>):</strong> <?= !empty($profile['biologic_every']) ? 'every ' . (int) $profile['biologic_every'] . ' week' . ((int) $profile['biologic_every'] === 1 ? '' : 's') . '. ' : '' ?>keep injections in the fridge, let them warm up for 30 minutes first, and rotate sites. Tell your team before an operation, and before any vaccine: no live vaccines.</p>
    <?php endif; ?>
    <?php if (!$mtx && !$dmards && !$bio): ?><p class="small">No arthritis medicines found in your medicines yet.</p><?php endif; ?>
    <p class="small">Have the yearly flu jab, COVID-19 and pneumococcal vaccines, and ask about the shingles vaccine (Shingrix, which isn't live).</p>
</section>
    <?php
    condition_profile_card('arthritis', 'Your arthritis care', $profile, $canEdit);
}

/* ------------------------------------------------------------------ HIV */

const HIV_PROFILE = [
    'clinic'       => ['HIV clinic', 'text', 100],
    'clinic_phone' => ['Clinic phone', 'tel'],
    'regimen'      => ['My treatment', 'text', 100],
    'injections'   => ['I have long-acting injections (every 2 months)', 'bool'],
    'undetectable_since' => ['Undetectable since', 'date'],
    'gp_knows'     => ['My GP knows my HIV status', 'bool'],
];
const HIV_EVENTS = [
    'missed' => ['label' => 'Note a missed or late dose', 'saved' => 'Saved. If you miss doses often, talk to your clinic: there are ways to make it easier.', 'fields' => [
        'why' => ['Why', 'select', ['forgot' => 'Forgot', 'away' => 'Away from home', 'ran_out' => 'Ran out', 'unwell' => 'Being sick', 'side_effects' => 'Side effects', 'other' => 'Something else']],
    ]],
];

function hiv_sections(array $user, DateTimeImmutable $today): void
{
    $uid = (int) $user['id'];
    $canEdit = share_can('care', 'edit');
    $profile = care_profile($uid, 'hiv');
    $meds = user_medications($uid);
    $art = meds_matching($meds, ART_PATTERN);
    $latest = latest_labs($uid, ['viral_load', 'cd4', 'egfr', 'alt']);
    $taken = adherence_for($user, array_filter($art, fn ($m) => !$m['as_needed']), $today);
    $missed = care_events($uid, 'hiv', 'missed');
    $vl = isset($latest['viral_load']) ? (float) $latest['viral_load']['value'] : null;
    condition_help_box('If you miss doses or feel unwell', 'If you miss a dose, take it as soon as you remember unless the next one is nearly due (your clinic will tell you how long for your treatment), then carry on as normal. Never double up. '
        . 'If you are being sick within an hour of a dose, or run out, call your clinic. Long-acting injections must be within 7 days of the due date: call the clinic if you can\'t make it.');
    $warnings = [];
    if ($art && ($boosted = meds_matching($art, ART_BOOSTED_PATTERN)) && ($steroids = meds_matching($meds, INHALED_STEROID_PATTERN))) {
        $warnings[] = ['bad', med_names($boosted) . ' (boosted) with ' . med_names($steroids) . ' can cause steroid side effects (Cushing\'s). Ask your HIV clinic or pharmacist: a different inhaler or spray may be needed.'];
    }
    if ($art && meds_matching($art, '/\b(rilpivirine|edurant|odefsey|eviplera|juluca)\b/i') && ($ppi = meds_matching($meds, PPI_PATTERN))) {
        $warnings[] = ['bad', 'Rilpivirine must not be taken with ' . med_names($ppi) . ': it stops it being absorbed. Talk to your HIV clinic.'];
    }
    if ($art && meds_matching($art, ART_INTEGRASE_PATTERN) && ($minerals = meds_matching($meds, ANTACID_IRON_PATTERN))) {
        $warnings[] = ['warn', med_names($minerals) . ' can stop your HIV medicine being absorbed. Take it at a different time: usually 2 hours after or 6 hours before (check with your pharmacist).'];
    }
    if ($vl !== null && $vl >= 200) {
        $warnings[] = ['warn', 'Your last viral load was ' . num($vl) . ' copies/mL. If the clinic hasn\'t talked to you about it, call them.'];
    }
    condition_warnings($warnings);
    ?>
<section class="card" id="hiv-treatment">
    <h2>Treatment</h2>
    <?php lab_tiles($latest, ['viral_load' => 'Viral load', 'cd4' => 'CD4']); ?>
    <?php if ($taken): ?>
    <p class="small">Doses taken in the last 4 weeks: <strong><?= $taken[0] ?> of <?= $taken[1] ?></strong> (<?= (int) round(100 * $taken[0] / $taken[1]) ?>%).</p>
    <?php elseif (!$art): ?><p class="small">Add your HIV medicines under Meds (you can mark them private, so reminders just say "Reminder").</p><?php endif; ?>
    <p class="small"><strong>Undetectable = untransmittable (U=U):</strong> with a viral load under 200 copies/mL for 6 months on treatment, HIV can't be passed on through sex. Clinics aim for under 50.
        Viral load is usually checked every 6 to 12 months once stable, and CD4 when your clinic needs it. <a href="<?= h(url('care.php?area=bloods#lab-viral_load')) ?>">Add results under Blood tests</a>.</p>
    <p class="small"><strong>Other medicines:</strong> HIV medicines interact with many others, including some from a pharmacy (antacids, iron, St John's wort, some inhalers and statins). Check every new medicine with your HIV clinic or <a href="https://www.hiv-druginteractions.org" rel="noopener" target="_blank">hiv-druginteractions.org</a>.</p>
</section>

<section class="card" id="hiv-missed">
    <h2>Missed doses</h2>
    <?php condition_diary('hiv', 'missed', $missed, $canEdit, 6); ?>
</section>
    <?php
    condition_profile_card('hiv', 'Your HIV care', $profile, $canEdit, 'Private by default: when you share your Pillbox, this category stays hidden unless you choose to share it.');
}

/* ------------------------------------------------------------------ Sickle cell */

const SCD_PROFILE = [
    'type'        => ['Type', 'select', ['ss' => 'HbSS', 'sc' => 'HbSC', 'sbeta' => 'HbS beta thalassaemia', 'other' => 'Other']],
    'centre_phone' => ['Haematology or sickle cell team phone', 'tel'],
    'hospital'    => ['My usual hospital', 'text', 100],
    'care_plan'   => ['I have a written care plan for a crisis', 'bool'],
    'pain_plan'   => ['What helps in a crisis (pain relief that works for me)', 'textarea'],
    'baseline_hb' => ['My usual haemoglobin', 'number', [30, 200, 1, 'g/L']],
    'transfusions' => ['I have regular transfusions or exchanges', 'bool'],
];
const SCD_EVENTS = [
    'crisis' => ['label' => 'Log pain', 'saved' => 'Saved.', 'amount' => 'pain', 'fields' => [
        'pain'     => ['Pain (0 to 10)', 'number', [0, 10, 1, '/10']],
        'where'    => ['Where', 'checks', ['back' => 'Back', 'chest' => 'Chest', 'arms' => 'Arms', 'legs' => 'Legs', 'joints' => 'Joints', 'tummy' => 'Tummy', 'head' => 'Head']],
        'treated'  => ['Treated', 'select', ['home' => 'At home', 'gp' => 'GP or day unit', 'ae' => 'A&E', 'admitted' => 'Admitted to hospital']],
        'triggers' => ['Possible triggers', 'checks', ['cold' => 'Cold or wet', 'dehydrated' => 'Not drinking enough', 'infection' => 'Infection', 'stress' => 'Stress', 'exertion' => 'Exercise', 'alcohol' => 'Alcohol', 'period' => 'Period', 'flight' => 'Flying or altitude']],
        'fever'    => ['Temperature 38°C or above', 'bool'],
        'breathless' => ['Chest pain or breathless', 'bool'],
    ]],
];

function scd_after_event(array $user, string $kind, array $details, ?float $amount): ?string
{
    if (!empty($details['fever']) || !empty($details['breathless'])) {
        return !empty($details['breathless']) ? 'Chest pain or breathlessness with sickle cell can be acute chest syndrome: call 999 or go to A&E now.'
            : 'A temperature of 38°C or above with sickle cell needs seeing the same day: contact your sickle cell team or go to A&E.';
    }
    return $amount !== null && $amount >= 7 ? 'Saved. If your usual pain relief isn\'t controlling it, go to hospital: you should be given pain relief within 30 minutes of arriving.' : null;
}

function scd_sections(array $user, DateTimeImmutable $today): void
{
    $uid = (int) $user['id'];
    $canEdit = share_can('care', 'edit');
    $profile = care_profile($uid, 'sickle_cell');
    $meds = user_medications($uid);
    $hc = meds_matching($meds, HYDROXYCARBAMIDE_PATTERN);
    $pen = meds_matching($meds, PENICILLIN_V_PATTERN);
    $crises = care_events($uid, 'sickle_cell', 'crisis', null, 200);
    $year = array_filter($crises, fn ($e) => $e['happened_at'] >= gmdate('Y-m-d H:i:s', time() - 365 * 86400));
    $hospital = array_filter($year, fn ($e) => in_array($e['details']['treated'] ?? '', ['ae', 'admitted'], true));
    $latest = latest_labs($uid, ['haemoglobin', 'neutrophils', 'platelets', 'ferritin']);
    $phone = $profile['centre_phone'] ?? null;
    condition_help_box('Go to hospital straight away', 'Call 999 or go to A&E for: chest pain or breathlessness (acute chest syndrome), a temperature of 38°C or above, signs of a stroke (face, arm or speech), an erection lasting more than 2 hours, sudden severe tiredness with paleness (a spleen problem), or pain your usual medicines don\'t control. '
        . 'Tell staff you have sickle cell and show your care plan: you should be given pain relief within 30 minutes of arriving.' . ($phone ? ' Your team: ' . h($phone) . '.' : ''));
    $warnings = [];
    $lastNeut = isset($latest['neutrophils']) ? (float) $latest['neutrophils']['value'] : null;
    if ($hc && $lastNeut !== null && $lastNeut < 2) {
        $warnings[] = ['warn', 'Your last neutrophil count was ' . num($lastNeut) . ' on hydroxycarbamide. If your team hasn\'t been in touch, call them before your next dose.'];
    }
    if (!$pen && user_age($user) !== null && user_age($user) < 18) {
        $warnings[] = ['info', 'Children with sickle cell usually take penicillin every day to prevent infection. If it isn\'t in your medicines, check with your team.'];
    }
    condition_warnings($warnings);
    ?>
<section class="card" id="sickle_cell-crisis">
    <h2>Pain diary</h2>
    <div class="tiles">
        <div class="tile"><span class="tile-label">Painful episodes</span><span class="tile-value"><?= count($year) ?></span><span class="tile-meta">last 12 months</span></div>
        <div class="tile"><span class="tile-label">Needing hospital</span><span class="tile-value"><?= count($hospital) ?></span><span class="tile-meta">last 12 months</span></div>
    </div>
    <?php condition_diary('sickle_cell', 'crisis', $crises, $canEdit, 8); ?>
</section>

<section class="card guidance">
    <h2>Preventing a crisis</h2>
    <p class="small"><strong>Drink plenty</strong> (about 2 to 3 litres a day for adults, more in hot weather or when exercising), keep warm (avoid sudden cold, cold swimming and getting wet in the cold), rest when you need to, and avoid alcohol binges and smoking.</p>
    <p class="small"><strong>Infections:</strong> take your daily penicillin if prescribed, keep up vaccines (yearly flu, pneumococcal, meningitis), and treat any temperature of 38°C or above as urgent. Travelling: take malaria tablets for malaria areas, and ask about flying.</p>
    <?php if ($hc): ?><p class="small"><strong>Hydroxycarbamide (<?= h(med_names($hc)) ?>):</strong> needs regular blood counts (often every 2 to 3 months once stable). Use contraception: it can harm an unborn baby, and men should talk to the team before trying for a baby.</p><?php endif; ?>
    <?php lab_tiles($latest, ['haemoglobin' => 'Haemoglobin', 'neutrophils' => 'Neutrophils', 'platelets' => 'Platelets', 'ferritin' => 'Ferritin']); ?>
    <p class="small">The Sickle Cell Society's helpline is 020 8963 7794. Ask your team for a yearly review, an eye check (retinopathy) and, for children, a yearly transcranial doppler scan.</p>
</section>
    <?php
    condition_profile_card('sickle_cell', 'Your sickle cell care plan', $profile, $canEdit, 'Fill this in so your crisis plan is in the clinician summary and on your emergency card.');
}
