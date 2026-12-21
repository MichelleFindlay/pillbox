<?php
declare(strict_types=1);

/*
 * The lighter long-term condition areas in Care (see conditions.php for how they work):
 * - Kidneys (CKD): eGFR and urine ACR from Blood tests with the CKD stage, potassium, medicine
 *   sick-day rules (Think Kidneys), anti-inflammatories, dialysis sessions and fistula checks.
 * - Cancer treatment: cycle and day, the 24-hour acute oncology line, temperatures (UKONS: call at
 *   37.5°C or above, or below 36°C), symptoms, and PICC and port care.
 * - Bowel conditions: a daily bowel diary (IBD, coeliac disease, a stoma), flare signs, stoma output and supplies.
 * - Bones: bisphosphonate timing, the treatment review at about 5 years (MHRA), denosumab on time, jaw and thigh symptoms.
 * - Sexual health: STI and HIV testing, PrEP with 3-monthly tests (BHIVA/BASHH 2025), PEP within 72 hours, vaccines.
 * - Later life: falls (NICE NG249), medicines that make falls more likely, medication reviews,
 *   memory, ReSPECT, lasting power of attorney and advance decisions.
 */

/* ------------------------------------------------------------------ Kidneys */

const CKD_PROFILE = [
    'dialysis'    => ['Dialysis', 'select', ['none' => 'None', 'unit' => 'Haemodialysis in a unit', 'home_hd' => 'Haemodialysis at home', 'pd' => 'Peritoneal dialysis (PD)']],
    'access'      => ['Dialysis access', 'select', ['fistula' => 'Fistula', 'graft' => 'Graft', 'line' => 'Line (catheter)', 'pd' => 'PD catheter']],
    'transplant'  => ['I have a kidney transplant', 'bool'],
    'unit_phone'  => ['Kidney or dialysis unit phone', 'tel'],
    'fluid_limit' => ['My fluid limit, if I have one', 'text', 60],
    'potassium'   => ['I have been told to limit potassium', 'bool'],
    'sick_day'    => ['My GP or kidney team has given me sick-day rules', 'bool'],
];
const CKD_EVENTS = [
    'session' => ['label' => 'Log a dialysis session', 'saved' => 'Session logged.', 'fields' => [
        'before' => ['Weight before', 'number', [20, 300, 0.1, 'kg']],
        'after'  => ['Weight after', 'number', [20, 300, 0.1, 'kg']],
        'hours'  => ['How long', 'number', [0, 12, 0.25, 'hours']],
        'cramps' => ['Cramps or feeling faint', 'bool'],
    ]],
];

/** The CKD categories for an eGFR and an ACR (KDIGO, as used by NICE). */
function ckd_stage(?float $egfr, ?float $acr): string
{
    $g = $egfr === null ? null : match (true) { $egfr >= 90 => 'G1', $egfr >= 60 => 'G2', $egfr >= 45 => 'G3a', $egfr >= 30 => 'G3b', $egfr >= 15 => 'G4', default => 'G5' };
    $a = $acr === null ? null : match (true) { $acr < 3 => 'A1', $acr <= 30 => 'A2', default => 'A3' };
    return trim(($g ?? '') . ($a ?? ''));
}

function ckd_event_amount(string $kind, array $details, ?float $amount): ?float
{
    return isset($details['before'], $details['after']) ? round((float) $details['before'] - (float) $details['after'], 1) : $amount;
}

function ckd_sections(array $user, DateTimeImmutable $today): void
{
    $uid = (int) $user['id'];
    $canEdit = share_can('care', 'edit');
    $profile = care_profile($uid, 'kidney');
    $meds = user_medications($uid);
    $labs = recent_labs($uid, ['egfr', 'acr', 'potassium', 'creatinine'], 40);
    $latest = [];
    foreach ($labs as $l) {
        $latest[$l['test']] ??= $l;
    }
    $egfrs = array_slice(array_values(array_filter($labs, fn ($l) => $l['test'] === 'egfr')), 0, 6);
    $stage = ckd_stage(isset($latest['egfr']) ? (float) $latest['egfr']['value'] : null, isset($latest['acr']) ? (float) $latest['acr']['value'] : null);
    $sickDay = meds_matching($meds, SADMANS_PATTERN);
    $nsaids = array_filter(meds_matching($meds, NSAID_PATTERN), fn ($m) => !preg_match('/aspirin/i', $m['name']));
    $dialysis = ($profile['dialysis'] ?? 'none') !== 'none';
    condition_help_box('Get help straight away', 'Call 999 for chest pain or severe breathlessness. Contact your kidney unit or 111 if you are peeing much less than usual, are very swollen or breathless, '
        . ($dialysis ? 'have a fever or cloudy PD fluid, or if your fistula stops buzzing or bleeds and won\'t stop.' : 'or are being sick and can\'t keep fluids down.'));
    $warnings = [];
    if ($nsaids) {
        $warnings[] = ['bad', med_names($nsaids) . ': anti-inflammatory painkillers can harm the kidneys. Ask your GP or pharmacist whether you should take them; paracetamol is usually safer.'];
    }
    if (isset($latest['potassium']) && (float) $latest['potassium']['value'] > 5.5) {
        $warnings[] = ['warn', 'Your last potassium was ' . num($latest['potassium']['value']) . ' mmol/L, which is high. If nobody has been in touch about it, ask your GP.'];
    }
    condition_warnings($warnings);
    ?>
<section class="card">
    <h2>Kidney tests</h2>
    <?php if ($latest): ?>
    <div class="tiles">
        <?php foreach (['egfr' => 'eGFR', 'acr' => 'Urine ACR', 'potassium' => 'Potassium'] as $t => $label): if (!isset($latest[$t])) { continue; } ?>
        <div class="tile"><span class="tile-label"><?= h($label) ?></span><span class="tile-value"><?= h(num((float) $latest[$t]['value'])) ?></span><span class="tile-meta"><?= h($latest[$t]['unit']) ?>, <?= h(local_time($latest[$t]['taken_at'], 'j M Y')) ?></span></div>
        <?php endforeach; ?>
        <?php if ($stage !== ''): ?><div class="tile"><span class="tile-label">Category</span><span class="tile-value"><?= h($stage) ?></span><span class="tile-meta">from the latest results</span></div><?php endif; ?>
    </div>
    <?php if (count($egfrs) > 1): ?><p class="small">eGFR over time: <?= h(implode(' → ', array_map(fn ($l) => num((float) $l['value']) . ' (' . local_time($l['taken_at'], 'M y') . ')', array_reverse($egfrs)))) ?>.</p><?php endif; ?>
    <?php endif; ?>
    <p class="small">eGFR is how well your kidneys filter (G1 to G5: lower is less well); urine ACR is how much protein leaks into your pee (A1 to A3: higher is more). CKD is diagnosed when results stay low or raised for 3 months or more, not from one test.
        <a href="<?= h(url('care.php?area=bloods#lab-egfr')) ?>">Add results under Blood tests</a>.</p>
</section>

<section class="card">
    <h2>Medicines and sick days</h2>
    <?php if ($sickDay): ?>
    <p class="small">If you are dehydrated from being sick, diarrhoea, or a fever with sweats and shaking, some medicines can harm your kidneys. <?= !empty($profile['sick_day']) ? 'Follow the sick-day rules your team gave you for' : 'Ask your GP or pharmacist whether you should pause' ?>
        <strong><?= h(med_names($sickDay)) ?></strong>, restarting 24 to 48 hours after you are eating and drinking normally.</p>
    <?php else: ?><p class="small">None of your medicines are on the usual sick-day list (blood pressure tablets such as ACE inhibitors and ARBs, water tablets, metformin, anti-inflammatories and SGLT2 inhibitors).</p><?php endif; ?>
    <p class="small">Tell any doctor, dentist or pharmacist that you have kidney disease: some medicines need a lower dose, and some scans use dye that can affect the kidneys.</p>
</section>

<?php if ($dialysis): ?>
<section class="card" id="kidney-session">
    <h2>Dialysis sessions</h2>
    <?php condition_diary('kidney', 'session', care_events($uid, 'kidney', 'session', null, 60), $canEdit, 8); ?>
</section>
<?php endif; ?>
    <?php
    condition_profile_card('kidney', 'Your kidney care', $profile, $canEdit);
}

/* ------------------------------------------------------------------ Cancer treatment */

const ONC_SYMPTOMS = ['shivery' => 'Shivery or flu-like', 'sick' => 'Being sick', 'diarrhoea' => 'Diarrhoea', 'mouth' => 'Sore mouth', 'breathless' => 'Breathless',
    'rash' => 'Rash', 'numb' => 'Tingling or numbness', 'bleeding' => 'Bleeding or bruising', 'pain' => 'Pain', 'tired' => 'Very tired', 'eating' => 'Not eating or drinking much', 'mood' => 'Low or anxious'];
const ONC_PROFILE = [
    'line_phone'   => ['24-hour acute oncology line', 'tel'],
    'diagnosis'    => ['Diagnosis', 'text', 150],
    'treatment'    => ['Treatment', 'checks', ['chemo' => 'Chemotherapy', 'immuno' => 'Immunotherapy', 'targeted' => 'Targeted therapy', 'radio' => 'Radiotherapy',
        'hormone' => 'Hormone therapy', 'surgery' => 'Surgery', 'transplant' => 'Stem cell transplant']],
    'regimen'      => ['Regimen name', 'text', 100],
    'cycle1'       => ['First day of cycle 1', 'date'],
    'cycle_length' => ['Each cycle lasts', 'number', [1, 90, 1, 'days']],
    'cycles'       => ['Number of cycles planned', 'number', [1, 60, 1, 'cycles']],
    'line'         => ['Line', 'select', ['picc' => 'PICC line', 'port' => 'Implanted port', 'hickman' => 'Hickman or central line']],
    'key_worker'   => ['Key worker or nurse specialist', 'text', 100],
    'alert_card'   => ['I carry my chemotherapy alert card', 'bool'],
];
const ONC_EVENTS = [
    'symptom' => ['label' => 'Log how you feel', 'saved' => 'Saved. If you are worried, call your 24-hour line: they would rather hear from you.', 'fields' => [
        'severity' => ['Overall', 'select', [1 => 'Mild', 2 => 'Moderate: affecting what I can do', 3 => 'Severe']],
        'symptoms' => ['Symptoms', 'checks', ONC_SYMPTOMS],
    ]],
];

/** Where today falls in the treatment: [cycle, day] or null. */
function onc_cycle(array $profile, DateTimeImmutable $today): ?array
{
    if (empty($profile['cycle1']) || empty($profile['cycle_length'])) {
        return null;
    }
    $day = days_since($profile['cycle1'], $today);
    if ($day < 0) {
        return null;
    }
    $len = (int) $profile['cycle_length'];
    $cycle = intdiv($day, $len) + 1;
    return !empty($profile['cycles']) && $cycle > (int) $profile['cycles'] ? ['done' => true] : ['cycle' => $cycle, 'day' => $day % $len + 1];
}

function onc_handle_post(array $user, DateTimeImmutable $today): void
{
    if (post('action') === 'onc_temp') {
        $t = is_numeric(post('temp')) ? (float) post('temp') : 0;
        if ($t < 33 || $t > 43) {
            flash('error', 'Enter your temperature in °C.');
        } elseif (!add_reading((int) $user['id'], 'temperature', $t)) {
            flash('error', "Readings haven't been shared with you to change.");
        } elseif ($t >= 37.5 || $t < 36) {
            $line = care_profile((int) $user['id'], 'cancer')['line_phone'] ?? null;
            flash('error', 'Call your 24-hour line now' . ($line ? " ($line)" : '') . ': a temperature of ' . num($t) . '°C during treatment can be a sign of infection that needs treating straight away. Don\'t wait to see if it goes down.');
        } else {
            flash('success', 'Temperature saved.');
        }
        redirect(condition_return('care.php?area=cancer#cancer-temp'));
    }
}

function onc_sections(array $user, DateTimeImmutable $today): void
{
    $uid = (int) $user['id'];
    $canEdit = share_can('care', 'edit');
    $profile = care_profile($uid, 'cancer');
    $line = $profile['line_phone'] ?? null;
    $cycle = onc_cycle($profile, $today);
    $temps = recent_readings($uid, 'temperature', 14);
    $symptoms = care_events($uid, 'cancer', 'symptom');
    $high = $temps && ((float) $temps[0]['value1'] >= 37.5 || (float) $temps[0]['value1'] < 36) && strtotime($temps[0]['recorded_at']) > time() - 12 * 3600;
    condition_help_box('Call your 24-hour line' . ($line ? ': ' . $line : ''), 'straight away, day or night, if your temperature is 37.5°C or above or below 36°C, or if you feel shivery, flu-like or suddenly unwell, even with a normal temperature. '
        . 'During treatment an infection can become serious (neutropenic sepsis) very quickly. Don\'t take paracetamol before checking your temperature: it can hide a fever. Call 999 if you are struggling to breathe or have chest pain.'
        . ($line ? '' : ' <strong>Add the number below so it is always here.</strong>'));
    if ($high) {
        condition_warnings([['bad', 'Your last temperature was ' . num($temps[0]['value1']) . '°C. If you haven\'t already, call your 24-hour line now.']]);
    }
    ?>
<section class="card" id="cancer-temp">
    <h2>Treatment</h2>
    <?php if ($cycle && isset($cycle['cycle'])): ?>
    <div class="tiles">
        <div class="tile"><span class="tile-label">Cycle</span><span class="tile-value"><?= $cycle['cycle'] ?></span><span class="tile-meta"><?= !empty($profile['cycles']) ? 'of ' . (int) $profile['cycles'] : '' ?></span></div>
        <div class="tile"><span class="tile-label">Day</span><span class="tile-value"><?= $cycle['day'] ?></span><span class="tile-meta">of <?= (int) $profile['cycle_length'] ?></span></div>
    </div>
    <p class="small">With many chemotherapy treatments, your risk of infection is highest about 7 to 14 days after each treatment starts, when your white blood cells are lowest. Ask your team when it is for yours.</p>
    <?php elseif ($cycle): ?><p class="small">Your planned cycles are finished. Keep your follow-up appointments, and tell your team about anything new or that doesn't go away.</p><?php endif; ?>
    <?php if ($temps): ?><p class="small">Temperatures: <?= h(implode(' · ', array_map(fn ($t) => local_time($t['recorded_at'], 'D H:i') . ' ' . num($t['value1']) . '°C', array_slice($temps, 0, 6)))) ?></p><?php endif; ?>
    <?php if ($canEdit && readings_writable()): ?>
    <form method="post" class="inline-form"><?= csrf_field() ?><input type="hidden" name="action" value="onc_temp">
        <label>Temperature now <input type="number" name="temp" min="33" max="43" step="0.1" inputmode="decimal" required> °C</label>
        <button class="btn btn-small btn-primary" type="submit">Save</button></form>
    <?php endif; ?>
    <?php if (!empty($profile['line'])): ?>
    <p class="small"><strong><?= h(ONC_PROFILE['line'][2][$profile['line']]) ?>:</strong> keep the dressing clean and dry and don't let anyone use it who isn't trained. Call your line if the arm or neck swells,
        the skin around it is red, hot or painful, it leaks, or the line is damaged. Flushes and dressing changes are under Checks below.</p>
    <?php endif; ?>
</section>

<section class="card" id="cancer-symptom">
    <h2>How you are feeling</h2>
    <p class="small">A note of side effects helps at your next appointment. Wash your hands often, avoid people who are unwell, and ask about the flu and COVID-19 jabs (you shouldn't have live vaccines during treatment).</p>
    <?php condition_diary('cancer', 'symptom', $symptoms, $canEdit, 8); ?>
</section>
    <?php
    condition_profile_card('cancer', 'Your treatment', $profile, $canEdit, 'The 24-hour line number goes at the top of this page.');
}

/* ------------------------------------------------------------------ Bowel conditions */

const BOWEL_FLAGS = ['blood' => 'Blood', 'urgency' => 'Urgency', 'night' => 'At night', 'mucus' => 'Mucus', 'fever' => 'Fever', 'high_output' => 'High or watery stoma output',
    'bloating' => 'Bloating or wind', 'gluten' => 'Ate gluten by mistake', 'tired' => 'Very tired'];
const BOWEL_PROFILE = [
    'conditions'  => ['My conditions', 'checks', ['crohns' => "Crohn's disease", 'uc' => 'Ulcerative colitis', 'coeliac' => 'Coeliac disease', 'ibs' => 'Irritable bowel syndrome (IBS)',
        'diverticular' => 'Diverticular disease']],
    'stoma'       => ['Stoma', 'select', ['none' => 'None', 'colostomy' => 'Colostomy', 'ileostomy' => 'Ileostomy', 'urostomy' => 'Urostomy']],
    'helpline'    => ['IBD or stoma nurse helpline', 'tel'],
    'supplier'    => ['Stoma supplies from', 'text', 100],
    'usual'       => ['My usual (stools a day, or stoma output)', 'text', 100],
];
const BOWEL_EVENTS = [
    'day' => ['label' => 'Log a day', 'saved' => 'Saved.', 'day_only' => true, 'amount' => 'stools', 'fields' => [
        'stools' => ['Stools or stoma empties', 'number', [0, 40, 1, 'times']],
        'pain'   => ['Tummy pain', 'select', [0 => 'None', 1 => 'Mild', 2 => 'Moderate', 3 => 'Severe']],
        'flags'  => ['Also', 'checks', BOWEL_FLAGS],
    ]],
];

function bowel_sections(array $user, DateTimeImmutable $today): void
{
    $uid = (int) $user['id'];
    $canEdit = share_can('care', 'edit');
    $profile = care_profile($uid, 'bowel');
    $days = care_events($uid, 'bowel', 'day', gmdate('Y-m-d H:i:s', $today->modify('-90 days')->getTimestamp()));
    $conditions = (array) ($profile['conditions'] ?? []);
    $ibd = array_intersect($conditions, ['crohns', 'uc']);
    $stoma = $profile['stoma'] ?? 'none';
    $since = fn (int $n) => gmdate('Y-m-d H:i:s', $today->modify("-$n days")->getTimestamp());
    $week = array_filter($days, fn ($e) => $e['happened_at'] >= $since(7));
    $before = array_filter($days, fn ($e) => $e['happened_at'] < $since(7) && $e['happened_at'] >= $since(35));
    $avg = fn (array $rows) => $rows ? array_sum(array_column($rows, 'amount')) / count($rows) : null;
    $blood = count(array_filter($week, fn ($e) => in_array('blood', (array) ($e['details']['flags'] ?? []), true)));
    $fever = (bool) array_filter($week, fn ($e) => in_array('fever', (array) ($e['details']['flags'] ?? []), true));
    $high = count(array_filter($week, fn ($e) => in_array('high_output', (array) ($e['details']['flags'] ?? []), true)));
    [$now, $was] = [$avg($week), $avg($before)];
    condition_help_box('Get help straight away', 'Go to A&amp;E or call 999 for heavy bleeding from your bottom, severe tummy pain with a fever or a swollen, hard tummy, or being sick so often you can\'t keep fluids down. '
        . ($stoma !== 'none' ? 'Call your stoma nurse or 111 if your stoma turns dark red, purple or black, or stops working and you have pain or are being sick.' : ''));
    $warnings = [];
    if ($ibd && ($blood >= 2 || ($now !== null && $was !== null && $now >= $was * 1.5 && $now - $was >= 2))) {
        $warnings[] = [$fever ? 'bad' : 'warn', 'This week looks like it could be a flare (' . ($blood ? "blood on $blood day" . ($blood === 1 ? '' : 's') : 'more often than usual') . '). Call your IBD helpline' . (!empty($profile['helpline']) ? ' (' . $profile['helpline'] . ')' : '') . ' rather than waiting for your next appointment.'
            . ($fever ? ' With a fever as well, call them today, or 111.' : '')];
    }
    if ($stoma === 'ileostomy' && $high >= 2) {
        $warnings[] = ['warn', 'High or watery output on several days: an ileostomy can quickly lead to dehydration. Drink an oral rehydration solution, and contact your stoma nurse or 111 if you feel dizzy, very thirsty, or are peeing less.'];
    }
    condition_warnings($warnings);
    ?>
<section class="card" id="bowel-day">
    <h2>Bowel diary</h2>
    <div class="tiles">
        <div class="tile"><span class="tile-label"><?= $stoma !== 'none' ? 'Empties a day' : 'Stools a day' ?></span><span class="tile-value"><?= $now === null ? '&ndash;' : h(num(round($now, 1))) ?></span><span class="tile-meta">last 7 days<?= $was !== null ? ' (was ' . h(num(round($was, 1))) . ')' : '' ?></span></div>
        <div class="tile"><span class="tile-label">Days with blood</span><span class="tile-value<?= $blood ? ' warn' : '' ?>"><?= $blood ?></span><span class="tile-meta">last 7 days</span></div>
    </div>
    <?php condition_diary('bowel', 'day', $days, $canEdit, 10); ?>
    <p class="small">A few days logged before an appointment shows your team how things really are.<?= !empty($profile['usual']) ? ' Your usual: ' . h($profile['usual']) . '.' : '' ?></p>
</section>
<?php if (in_array('coeliac', $conditions, true)): ?>
<section class="card guidance" id="bowel-coeliac">
    <h2>Coeliac disease</h2>
    <p class="small">A strict gluten-free diet for life, with a yearly review (weight, symptoms, diet and blood tests). <?= user_nation($user) === 'sco' ? 'In Scotland, the Gluten-Free Food Service lets you get gluten-free staples from a pharmacy: ask your GP to sign you up.'
            : 'Some gluten-free staples, such as bread and flour mixes, may be available on prescription: ask your GP or pharmacist what is offered where you live.' ?>
        Ask your GP about a pneumococcal vaccine and a yearly flu jab, and about a bone density scan if you have other risks.</p>
</section>
<?php endif; ?>
    <?php
    condition_profile_card('bowel', 'Your bowel care', $profile, $canEdit);
}

/* ------------------------------------------------------------------ Bones */

const BONE_PROFILE = [
    'fractures'  => ['Broken bones (since 50, or from a minor fall)', 'textarea'],
    'dexa_on'    => ['Last bone density (DEXA) scan', 'date'],
    't_score'    => ['Lowest T-score', 'number', [-7, 5, 0.1, '']],
    'risk'       => ['Fracture risk (FRAX or QFracture), if known', 'text', 100],
    'started'    => ['Started osteoporosis treatment', 'date'],
    'dentist'    => ['My dentist knows about my bone treatment', 'bool'],
];

function bone_sections(array $user, DateTimeImmutable $today): void
{
    $uid = (int) $user['id'];
    $canEdit = share_can('care', 'edit');
    $profile = care_profile($uid, 'bone');
    $meds = user_medications($uid, false);
    $active = array_filter($meds, fn ($m) => $m['is_active']);
    $bis = meds_matching($active, BISPHOSPHONATE_PATTERN);
    $deno = meds_matching($active, DENOSUMAB_PATTERN);
    $oral = array_filter($bis, fn ($m) => !preg_match('/zoledron|aclasta/i', $m['name']));
    $first = $profile['started'] ?? (($all = meds_matching($meds, BISPHOSPHONATE_PATTERN)) ? min(array_column($all, 'start_date')) : null);
    $years = $first ? days_since($first, $today) / 365.25 : null;
    $falls = share_area_allowed('later_life') ? count(care_events($uid, 'later_life', 'fall', gmdate('Y-m-d H:i:s', time() - 365 * 86400))) : 0;
    $warnings = [];
    if ($bis && $years !== null && $years >= 4.5) {
        $warnings[] = ['warn', 'You have been on ' . med_names($bis) . ' for about ' . num(round($years, 1)) . ' years. A review at about 5 years (3 years for zoledronic acid) is advised: you may carry on, have a break, or stop. Ask your GP if it hasn\'t been mentioned.'];
    }
    if ($deno) {
        $warnings[] = ['warn', med_names($deno) . ' must be given every 6 months, on time. Don\'t let it go more than 4 weeks late, and don\'t stop it without a plan from your doctor: stopping suddenly can cause broken bones in the spine.'];
    }
    condition_warnings($warnings);
    ?>
<section class="card">
    <h2>Bone treatment</h2>
    <?php if ($oral): ?>
    <p class="small"><strong>Taking <?= h(med_names($oral)) ?>:</strong> first thing in the morning on an empty stomach, with a full glass of plain tap water (not tea, coffee, juice or mineral water).
        Stay sitting or standing upright for at least 30 minutes, and wait 30 minutes before eating, drinking anything else or taking other medicines. Leave calcium tablets until later in the day.
        If you miss a weekly tablet, take it the morning after you remember, then go back to your usual day; never take two on the same day.</p>
    <?php endif; ?>
    <?php if ($bis || $deno): ?>
    <p class="small">See your doctor about pain in your thigh, hip or groin, or jaw pain, swelling, loose teeth or a mouth sore that won't heal. Have regular dental check-ups and tell your dentist about your treatment<?= empty($profile['dentist']) ? ' (it doesn\'t say you have yet)' : '' ?>.</p>
    <?php else: ?>
    <p class="small">No bone medicines found in your medicines. If you have broken a bone from a minor fall since you were 50, or take long-term steroids, ask your GP about a fracture risk assessment.</p>
    <?php endif; ?>
    <p class="small">For strong bones: weight-bearing and strength exercise, enough calcium (from food where you can), a vitamin D supplement in autumn and winter (all year if you're indoors a lot), not smoking, and keeping alcohol within 14 units a week.</p>
    <?php if ($falls): ?><p class="small">You logged <?= $falls ?> fall<?= $falls === 1 ? '' : 's' ?> in the last year in <a href="<?= h(url('care.php?area=later_life')) ?>">Later life</a>: preventing falls matters as much as the medicine.</p><?php endif; ?>
</section>
    <?php
    condition_profile_card('bone', 'Your bone health', $profile, $canEdit);
}

/* ------------------------------------------------------------------ Sexual health */

const SH_PROFILE = [
    'prep'         => ['PrEP', 'select', ['none' => 'Not taking PrEP', 'daily' => 'Daily', 'event' => 'Event-based (2-1-1)', 'injection' => 'Injections']],
    'clinic'       => ['Sexual health clinic', 'text', 100],
    'clinic_phone' => ['Clinic phone', 'tel'],
    'vaccines'     => ['Vaccines I have had', 'checks', ['hep_a' => 'Hepatitis A', 'hep_b' => 'Hepatitis B', 'hpv' => 'HPV', 'mpox' => 'Mpox', 'menb' => 'Gonorrhoea (4CMenB)']],
];

function sh_sections(array $user, DateTimeImmutable $today): void
{
    $uid = (int) $user['id'];
    $canEdit = share_can('care', 'edit');
    $profile = care_profile($uid, 'sexual_health');
    $prep = $profile['prep'] ?? 'none';
    $review = q("SELECT last_done FROM health_checks WHERE user_id = ? AND area = 'sexual_health' AND kind = 'prep_review' AND last_done IS NOT NULL ORDER BY last_done DESC LIMIT 1", [$uid])->fetchColumn();
    $sinceReview = $review ? days_since((string) $review, $today) : null;
    condition_help_box('After possible exposure to HIV', 'PEP (post-exposure prophylaxis) can stop HIV infection, but must be started within 72 hours, and the sooner the better. Go to a sexual health clinic, or A&amp;E out of hours. '
        . 'For emergency contraception, a pharmacy or sexual health clinic can help: the sooner the better.');
    if ($prep !== 'none' && ($sinceReview === null || $sinceReview > 98)) {
        condition_warnings([['warn', $sinceReview === null ? 'Taking PrEP: tick off your PrEP review under Checks below, so you know when the next HIV test is due.'
            : "Your last PrEP review was $sinceReview days ago. PrEP needs an HIV test every 3 months (and kidney tests as your clinic advises): book one soon."]]);
    }
    ?>
<section class="card guidance" id="sexual_health-testing">
    <h2>Testing and PrEP</h2>
    <p class="small">Test for STIs and HIV at least once a year if you have new partners, and every 3 months if you have several or change partners often. Many areas send free test kits by post: search "sexual health clinic" on nhs.uk to find yours.
        Many STIs have no symptoms, so test even if you feel fine.</p>
    <?php if ($prep !== 'none'): ?>
    <p class="small"><strong>PrEP:</strong> an HIV test every 3 months, STI tests, and a kidney test as your clinic advises. <?= $prep === 'event' ? 'Event-based dosing (2 tablets 2 to 24 hours before sex, then 1 tablet 24 and 48 hours after the first dose) isn\'t suitable for everyone or every kind of sex: check with your clinic.' : '' ?>
        <?= $prep === 'daily' ? 'Daily PrEP: take it at about the same time every day; Today can remind you.' : '' ?></p>
    <?php else: ?>
    <p class="small">PrEP is free from NHS sexual health clinics for anyone who could be at higher risk of HIV. Ask your clinic whether it's right for you.</p>
    <?php endif; ?>
    <p class="small">Also ask your clinic about vaccines: hepatitis A and B, HPV (for gay, bisexual and other men who have sex with men up to 45), mpox, and the 4CMenB vaccine, which gives some protection against gonorrhoea.</p>
</section>
    <?php
    condition_profile_card('sexual_health', 'Your sexual health', $profile, $canEdit, 'Only you, and anyone you share Care with, can see this. You can keep this category private when you share your Pillbox.');
}

/* ------------------------------------------------------------------ Later life */

const LL_PROFILE = [
    'respect'    => ['ReSPECT form', 'select', ['none' => "I don't have one", 'have' => 'I have one']],
    'respect_where' => ['Where it is kept', 'text', 150],
    'lpa_health' => ['Lasting power of attorney: health and welfare', 'select', ['none' => 'Not made', 'made' => 'Made, not yet registered', 'registered' => 'Registered']],
    'lpa_money'  => ['Lasting power of attorney: property and finance', 'select', ['none' => 'Not made', 'made' => 'Made, not yet registered', 'registered' => 'Registered']],
    'attorneys'  => ['My attorneys', 'text', 200],
    'adrt'       => ['I have an advance decision to refuse treatment', 'bool'],
    'wishes'     => ['What matters to me (advance statement)', 'textarea'],
    'alarm'      => ['I have a personal alarm or pendant', 'bool'],
    'bottle'     => ['Message in a Bottle in my fridge', 'bool'],
];
const LL_EVENTS = [
    'fall' => ['label' => 'Log a fall', 'saved' => 'Fall logged. If you hurt yourself, or this is not the first fall this year, tell your GP.', 'fields' => [
        'where'   => ['Where', 'select', ['home' => 'At home', 'stairs' => 'On the stairs', 'bathroom' => 'In the bathroom', 'garden' => 'In the garden', 'outside' => 'Out and about']],
        'cause'   => ['What happened', 'checks', ['trip' => 'Tripped', 'slip' => 'Slipped', 'dizzy' => 'Felt dizzy', 'blackout' => 'Blacked out', 'legs' => 'Legs gave way', 'unknown' => "Don't know"]],
        'injured' => ['Hurt myself', 'bool'],
        'help'    => ['Needed help to get up', 'bool'],
        'long'    => ['On the floor for an hour or more', 'bool'],
    ]],
    'memory' => ['label' => 'Note a memory worry', 'saved' => 'Saved.', 'fields' => [
        'what' => ['What happened', 'checks', ['recent' => 'Forgot something recent', 'repeat' => 'Repeated myself', 'lost' => 'Got lost or confused', 'words' => 'Struggled for words',
            'meds' => 'Missed or doubled medicines', 'money' => 'Trouble with money or bills', 'noticed' => 'Someone else noticed']],
    ]],
];

function ll_sections(array $user, DateTimeImmutable $today): void
{
    $uid = (int) $user['id'];
    $canEdit = share_can('care', 'edit');
    $profile = care_profile($uid, 'later_life');
    $falls = care_events($uid, 'later_life', 'fall');
    $memory = care_events($uid, 'later_life', 'memory');
    $yearAgo = gmdate('Y-m-d H:i:s', time() - 365 * 86400);
    $fallsYear = array_filter($falls, fn ($e) => $e['happened_at'] >= $yearAgo);
    $hurt = array_filter($fallsYear, fn ($e) => !empty($e['details']['injured']) || !empty($e['details']['long']) || in_array('blackout', (array) ($e['details']['cause'] ?? []), true));
    $meds = user_medications($uid);
    $regular = array_filter($meds, fn ($m) => !$m['as_needed']);
    $fallRisk = meds_matching($meds, FALLS_RISK_PATTERN);
    $memoryRecent = count(array_filter($memory, fn ($e) => $e['happened_at'] >= gmdate('Y-m-d H:i:s', time() - 90 * 86400)));
    condition_help_box('After a fall', 'Call 999 if someone is badly hurt, can\'t get up, has hit their head and takes a blood thinner, or is confused or drowsy. If you can\'t get up: call for help (a pendant alarm, your phone, or shout), '
        . 'keep warm with anything to hand, and keep moving your arms and legs gently. To get up: rest first, roll onto your hands and knees, crawl to a sturdy chair, and push up slowly from a kneeling position.');
    $warnings = [];
    if (count($fallsYear) >= 2 || $hurt) {
        $warnings[] = ['warn', count($fallsYear) . ' fall' . (count($fallsYear) === 1 ? '' : 's') . ' in the last year' . ($hurt ? ', with an injury, a long lie or a blackout' : '') . '. Ask your GP for a falls assessment: it looks at balance, eyesight, medicines, blood pressure and your home, and can really reduce falls.'];
    }
    if ($fallRisk && $fallsYear) {
        $warnings[] = ['info', med_names($fallRisk) . ' can make falls more likely (dizziness, drowsiness, low blood pressure). Ask whether they could be reduced or changed. Don\'t stop them on your own.'];
    }
    condition_warnings($warnings);
    ?>
<section class="card" id="later_life-fall">
    <h2>Falls</h2>
    <div class="tiles"><div class="tile"><span class="tile-label">Falls</span><span class="tile-value"><?= count($fallsYear) ?></span><span class="tile-meta">last 12 months</span></div></div>
    <?php condition_diary('later_life', 'fall', $falls, $canEdit, 6); ?>
    <p class="small">Strength and balance exercises (see <a href="<?= h(url('care.php?area=activity')) ?>">Physical activity</a>), good lighting, no loose rugs or trailing wires, grab rails, and well-fitting shoes all help. Your council or a charity can often do a free home safety check.</p>
</section>

<section class="card">
    <h2>Medicines</h2>
    <p class="small">You take <?= count($regular) ?> regular medicine<?= count($regular) === 1 ? '' : 's' ?>. <?= count($regular) >= 10 ? 'With 10 or more, ask for a structured medication review with your GP or practice pharmacist: some may no longer be needed.' : 'A yearly medication review with your GP or pharmacist checks they are all still needed and working together.' ?>
        Take your medicines, or a list from Pillbox, to the review.</p>
</section>

<section class="card" id="later_life-memory">
    <h2>Memory</h2>
    <p class="small">Everyone forgets things sometimes. If memory problems are getting worse, affecting daily life, or other people have noticed, see your GP, and take someone with you if you can. Some causes, such as an underactive thyroid, low B12, depression or medicine side effects, can be treated.
        <?= $memoryRecent ? "You noted $memoryRecent worr" . ($memoryRecent === 1 ? 'y' : 'ies') . ' in the last 3 months: these notes are useful to show your GP.' : '' ?></p>
    <?php condition_diary('later_life', 'memory', $memory, $canEdit, 5); ?>
</section>

<section class="card guidance" id="later_life-planning">
    <h2>Planning ahead</h2>
    <p class="small"><strong>ReSPECT form:</strong> made with your doctor, it records what matters to you and recommendations for your care in an emergency, including about CPR. It isn't legally binding; keep the original where ambulance crews can find it, and take it with you to hospital.</p>
    <?php if (user_nation($user) === 'sco'): ?>
    <p class="small"><strong>Power of attorney:</strong> lets people you trust make decisions if you can't: continuing (money and property) and welfare (health and care). Make it while you can, with a solicitor or online; it must be registered with the Office of the Public Guardian (Scotland) before it can be used.</p>
    <?php elseif (user_nation($user) === 'ni'): ?>
    <p class="small"><strong>Enduring power of attorney:</strong> lets someone you trust deal with your money and property if you can't. Make it while you can, usually with a solicitor; it must be registered with the Office of Care and Protection when it is needed. Ask a solicitor or Citizens Advice what is available for health and care decisions.</p>
    <?php else: ?>
    <p class="small"><strong>Lasting power of attorney:</strong> lets people you trust make decisions if you can't. There are two kinds: health and welfare, and property and financial affairs. Make them while you can (you can apply online at gov.uk); they must be registered with the Office of the Public Guardian before they can be used.</p>
    <?php endif; ?>
    <?php $attorneys = emergency_contacts($uid, 'attorney'); ?>
    <p class="small"><strong>Your attorneys<?= $attorneys ? '' : ' and emergency contacts' ?>:</strong> <?= $attorneys ? h(implode('; ', array_map('contact_line', $attorneys))) . '.' : 'none added yet.' ?>
        <a href="<?= h(url('contacts.php')) ?>">Emergency contacts</a> keeps them in one place, for this page and your emergency cards.</p>
    <p class="small"><strong>Advance decision:</strong> lets you refuse specific treatments in future. To refuse life-sustaining treatment it must be written, signed and witnessed, and say that it applies even if your life is at risk.</p>
</section>
    <?php
    condition_profile_card('later_life', 'Your plans', $profile, $canEdit, 'Share this with the people who would need to know.');
}
