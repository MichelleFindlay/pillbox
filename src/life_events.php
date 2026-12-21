<?php
declare(strict_types=1);

/*
 * Times of life in Care (see conditions.php for how areas work):
 * - Surgery and recovery: a pre-op checklist (fasting as the hospital says, "sip til send", medicines
 *   that may need stopping), wound checks, a recovery diary, the fit note end and follow-up (CPOC).
 * - Travel health: for each trip in travel mode, vaccines, malaria tablets with start and finish dates,
 *   a letter for controlled drugs (Home Office licence over 3 months' supply), insurance and the GHIC.
 * - Caring for a child: each child's details, the NHS immunisation schedule from their date of birth
 *   (England, 2026), growth, a fever diary with paracetamol and ibuprofen dose counts, and school plans.
 */

/* ------------------------------------------------------------------ Surgery and recovery */

// Medicines the pre-op team usually needs a plan for: [pattern, advice].
const SURG_MED_RULES = [
    ['/\b(apixaban|eliquis|rivaroxaban|xarelto|edoxaban|lixiana|dabigatran|pradaxa|warfarin|acenocoumarol)\b/i', 'Blood thinners are usually stopped a set number of days before (often 1 to 3, or 5 for warfarin), and a few people need a bridging injection. Only stop when your surgical team or anticoagulation clinic says.'],
    ['/\b(clopidogrel|ticagrelor|prasugrel)\b/i', 'Antiplatelets may be stopped 5 to 7 days before some operations. If you have a heart stent, never stop them without asking your cardiologist.'],
    ['/\b(\w+gliflozin|forxiga|jardiance|invokana)\b/i', 'SGLT2 inhibitors (the "flozins") are usually stopped the day before and the day of surgery, to avoid ketoacidosis.'],
    ['/\b(tirzepatide|mounjaro|semaglutide|wegovy|ozempic|rybelsus|liraglutide|saxenda|victoza|dulaglutide|trulicity|exenatide)\b/i', 'GLP-1 medicines slow your stomach emptying. Tell the anaesthetist when you last took it: you may be asked to have only fluids for 24 hours beforehand.'],
    ['/\b(insulin|novorapid|humalog|fiasp|lantus|levemir|toujeo|tresiba|abasaglar|gliclazide|glimepiride)\b/i', 'Insulin and sulfonylurea doses usually change on the day before and the day of surgery: ask for a written plan at your pre-op assessment.'],
    ['/\b(metformin)\b/i', 'Metformin may be missed on the day of surgery, especially if you will miss more than one meal.'],
    ['/\b(\w+pril|\w+sartan|entresto)\b/i', 'ACE inhibitors and ARBs are often left out on the morning of surgery.'],
    ['/\b(ethinylestradiol|microgynon|rigevidon|yasmin|cilest|marvelon|femodene|zoely|qlaira|evra|nuvaring|estradiol|oestrogel|sandrena|elleste|femoston|evorel|raloxifene|tamoxifen)\b/i', 'The combined pill, HRT and tamoxifen raise the risk of blood clots. For major surgery, or surgery on the legs, the combined pill is often stopped 4 weeks before: ask your team.'],
    ['/\b(methotrexate|adalimumab|humira|etanercept|infliximab|tocilizumab|baricitinib|tofacitinib|upadacitinib)\b/i', 'Biologics and some immune-suppressing medicines may be paused around surgery to reduce infection: ask your specialist team.'],
    ['/\b(st\.? john\'?s wort|ginkgo|garlic tablets|fish oil|turmeric|ginseng)\b/i', 'Herbal remedies and supplements can affect bleeding or anaesthetic: tell the pre-op team, and you may be asked to stop them 1 to 2 weeks before.'],
];
const SURG_PROFILE = [
    'operation'  => ['Operation', 'text', 150],
    'date'       => ['Date of operation', 'date'],
    'hospital'   => ['Hospital', 'text', 100],
    'ward_phone' => ['Ward or surgical team phone', 'tel'],
    'preop_on'   => ['Pre-op assessment', 'date'],
    'fasting'    => ['Fasting instructions from the hospital', 'textarea'],
    'med_plan'   => ['Medicines to stop or change, and when', 'textarea'],
    'ready'      => ['Ready', 'checks', ['preop' => 'Pre-op assessment done', 'meds' => 'Medicines plan agreed', 'lift' => 'Lift home arranged', 'someone' => 'Someone to stay for 24 hours',
        'bag' => 'Bag packed (medicines in their boxes)', 'smoking' => 'Stopped smoking', 'work' => 'Work or school told', 'home' => 'Home ready for recovery']],
    'fit_note_to' => ['Fit note ends', 'date'],
    'stitches_on' => ['Stitches or clips out', 'date'],
    'follow_up'  => ['Follow-up appointment', 'date'],
];
const SURG_EVENTS = [
    'wound' => ['label' => 'Check your wound', 'saved' => 'Saved.', 'day_only' => true, 'fields' => [
        'signs' => ['Signs', 'checks', ['red' => 'Redness spreading', 'hot' => 'Hot or more swollen', 'pus' => 'Pus or smelly discharge', 'open' => 'Opening up', 'bleeding' => 'Bleeding through the dressing', 'pain' => 'More painful']],
        'temp'  => ['Temperature', 'number', [33, 43, 0.1, '°C']],
        'fine'  => ['Looks fine', 'bool'],
    ]],
    'day' => ['label' => 'Log a recovery day', 'saved' => 'Saved.', 'amount' => 'pain', 'day_only' => true, 'fields' => [
        'pain'    => ['Pain (0 to 10)', 'number', [0, 10, 1, '/10 pain']],
        'walking' => ['Walking', 'number', [0, 600, 5, 'minutes walking']],
        'eating'  => ['Eating and drinking', 'select', ['normal' => 'Normally', 'less' => 'Less than usual', 'little' => 'Very little']],
        'bowels'  => ['Opened bowels', 'bool'],
        'calf'    => ['Calf pain or swelling, or breathless', 'bool'],
    ]],
];

function surg_after_event(array $user, string $kind, array $details, ?float $amount): ?string
{
    if (!empty($details['calf'])) {
        return 'A painful, swollen calf, or breathlessness or chest pain, after an operation can be a blood clot. Call 111 or your ward now; call 999 if you are breathless or have chest pain.';
    }
    $signs = array_intersect((array) ($details['signs'] ?? []), ['red', 'hot', 'pus', 'open']);
    if ($signs || (float) ($details['temp'] ?? 0) >= 38) {
        $phone = care_profile((int) $user['id'], 'surgery')['ward_phone'] ?? null;
        return 'These can be signs of a wound infection. Contact your ward' . ($phone ? " ($phone)" : '') . ', GP or 111 today. Go to A&E if the wound has opened up a lot, or you feel very unwell.';
    }
    return null;
}

function surg_sections(array $user, DateTimeImmutable $today): void
{
    $uid = (int) $user['id'];
    $canEdit = share_can('care', 'edit');
    $profile = care_profile($uid, 'surgery');
    $meds = user_medications($uid);
    $until = !empty($profile['date']) ? -days_since($profile['date'], $today) : null; // days to go (negative: since)
    $wounds = care_events($uid, 'surgery', 'wound', null, 30);
    $days = care_events($uid, 'surgery', 'day', null, 60);
    $ready = (array) ($profile['ready'] ?? []);
    $phone = $profile['ward_phone'] ?? null;
    condition_help_box('After your operation', 'Contact your ward' . ($phone ? ' (' . h($phone) . ')' : '') . ', GP or 111 for a wound that is red, hot, swollen, smelly or leaking, a temperature of 38°C or above, pain that is getting worse, or not being able to pee. '
        . 'Call 999 for chest pain, sudden breathlessness, or heavy bleeding. A painful swollen calf can be a blood clot: get help the same day.');
    $rules = [];
    foreach (SURG_MED_RULES as [$pattern, $advice]) {
        if ($found = meds_matching($meds, $pattern)) {
            $rules[] = [med_names($found), $advice];
        }
    }
    if ($until !== null && $until >= 0 && $until <= 7 && !in_array('meds', $ready, true) && $rules) {
        condition_warnings([['warn', 'Your operation is ' . ($until === 0 ? 'today' : "in $until day" . ($until === 1 ? '' : 's')) . ' and your medicines plan isn\'t ticked off. Call the pre-op team if you aren\'t sure what to stop or take.']]);
    }
    if (!empty($profile['fit_note_to']) && ($left = -days_since($profile['fit_note_to'], $today)) >= 0 && $left <= 5) {
        condition_warnings([['info', 'Your fit note ends ' . ($left === 0 ? 'today' : "in $left day" . ($left === 1 ? '' : 's')) . '. If you aren\'t ready to go back, ask your GP or the hospital for another before it runs out, or talk to work about a phased return.']]);
    }
    ?>
<section class="card" id="surgery-plan">
    <h2><?= !empty($profile['operation']) ? h($profile['operation']) : 'Your operation' ?></h2>
    <?php if ($until !== null): ?>
    <div class="tiles"><div class="tile"><span class="tile-label"><?= $until >= 0 ? 'Operation' : 'Since your operation' ?></span><span class="tile-value"><?= $until > 0 ? "$until day" . ($until === 1 ? '' : 's') : ($until === 0 ? 'Today' : -$until . ' day' . ($until === -1 ? '' : 's')) ?></span><span class="tile-meta"><?= h((new DateTimeImmutable($profile['date']))->format('D j M Y')) ?></span></div>
        <div class="tile"><span class="tile-label">Ready</span><span class="tile-value"><?= count($ready) ?></span><span class="tile-meta">of <?= count(SURG_PROFILE['ready'][2]) ?> ticked</span></div></div>
    <?php endif; ?>
    <?php if ($until === null || $until >= 0): ?>
    <p class="small"><strong>Fasting:</strong> follow your hospital's instructions exactly<?= !empty($profile['fasting']) ? ': ' . nl2br(h($profile['fasting'])) : '' ?>. Usually that is no food for 6 hours before, and many hospitals now ask you to keep sipping water until you are called to theatre ("sip til send"). Take the medicines you have been told to take, with a sip of water.</p>
    <?php if ($rules): ?>
    <p class="small"><strong>Medicines to ask about at your pre-op assessment:</strong></p>
    <ul class="small"><?php foreach ($rules as [$names, $advice]): ?><li><strong><?= h($names) ?>:</strong> <?= h($advice) ?></li><?php endforeach; ?></ul>
    <?php endif; ?>
    <?php if (!empty($profile['med_plan'])): ?><p class="small"><strong>Your plan:</strong> <?= nl2br(h($profile['med_plan'])) ?></p><?php endif; ?>
    <p class="small">Take a list of your medicines (the <a href="<?= h(url('report.php')) ?>">medicines report</a>), your allergies, and your medicines in their boxes. Remove nail varnish, gel nails and jewellery if asked. Stopping smoking, even a few weeks before, helps healing.</p>
    <?php endif; ?>
</section>

<?php if ($until === null || $until <= 0): ?>
<section class="card" id="surgery-wound">
    <h2>Wound checks</h2>
    <?php condition_diary('surgery', 'wound', $wounds, $canEdit, 6); ?>
    <p class="small">Keep the dressing clean and dry for as long as the ward advises (often 2 days before showering). Don't put creams on it unless told to.<?= !empty($profile['stitches_on']) ? ' Stitches or clips out: ' . h((new DateTimeImmutable($profile['stitches_on']))->format('D j M')) . '.' : '' ?></p>
</section>

<section class="card" id="surgery-day">
    <h2>Recovery diary</h2>
    <?php condition_diary('surgery', 'day', $days, $canEdit, 7); ?>
    <p class="small">Take pain relief regularly at first, so you can move about: walking a little more each day helps prevent clots and chest infections. Drink plenty, and use laxatives if strong painkillers make you constipated. Check when you can drive: you must be able to do an emergency stop, and some insurers have rules.<?= !empty($profile['follow_up']) ? ' Follow-up: ' . h((new DateTimeImmutable($profile['follow_up']))->format('D j M Y')) . '.' : '' ?></p>
</section>
<?php endif; ?>
    <?php
    condition_profile_card('surgery', 'Your operation', $profile, $canEdit);
}

/* ------------------------------------------------------------------ Travel health */

// Malaria tablets: [label, start before (days), after return (days), how often].
const MALARIA_TABLETS = [
    'atovaquone' => ['Atovaquone-proguanil (Malarone)', 2, 7, 'every day'],
    'doxycycline' => ['Doxycycline', 2, 28, 'every day'],
    'mefloquine' => ['Mefloquine (Lariam)', 21, 28, 'once a week'],
    'chloroquine' => ['Chloroquine and proguanil', 7, 28, 'chloroquine weekly, proguanil daily'],
];
const TRAV_TRIP_FIELDS = [
    'country'   => ['Countries', 'text', 150],
    'vaccines'  => ['Vaccines needed', 'checks', ['hep_a' => 'Hepatitis A', 'typhoid' => 'Typhoid', 'hep_b' => 'Hepatitis B', 'yellow_fever' => 'Yellow fever', 'rabies' => 'Rabies', 'jap_enc' => 'Japanese encephalitis',
        'tbe' => 'Tick-borne encephalitis', 'cholera' => 'Cholera', 'menacwy' => 'MenACWY', 'polio' => 'Polio booster', 'dengue' => 'Dengue', 'chikungunya' => 'Chikungunya']],
    'vaccines_done' => ['Vaccines done', 'bool'],
    'malaria'   => ['Malaria tablets', 'select', ['none' => 'Not needed', 'atovaquone' => 'Atovaquone-proguanil (Malarone)', 'doxycycline' => 'Doxycycline', 'mefloquine' => 'Mefloquine', 'chloroquine' => 'Chloroquine and proguanil']],
    'letter'    => ['Letter from my prescriber for my medicines', 'bool'],
    'licence'   => ['Home Office personal licence (controlled drugs, 3 months or more)', 'bool'],
    'insurance' => ['Travel insurance, with my conditions declared', 'bool'],
    'supplies'  => ['Extra medicines and supplies packed (in hand luggage)', 'bool'],
];
const TRAV_PROFILE = [
    'ghic_expiry' => ['GHIC or EHIC expires', 'date'],
    'insurer'     => ['Travel insurer', 'text', 100],
    'policy'      => ['Policy number', 'text', 60],
    'insurer_phone' => ['Insurer emergency number', 'tel'],
    'yellow_card' => ['Yellow fever certificate (date given)', 'date'],
    'clinic'      => ['Travel clinic or pharmacy', 'text', 100],
];

function trav_handle_post(array $user, DateTimeImmutable $today): void
{
    if (post('action') !== 'trav_trip') {
        return;
    }
    $uid = (int) $user['id'];
    $planId = (int) post('plan_id');
    if (in_array($planId, array_map('intval', array_column(user_travel_plans($uid), 'id')), true)) {
        $profile = care_profile($uid, 'travel_health');
        $profile['trips'] = (array) ($profile['trips'] ?? []);
        $profile['trips'][(string) $planId] = condition_values_from_post(TRAV_TRIP_FIELDS);
        care_profile_save($uid, 'travel_health', $profile);
        flash('success', 'Trip saved.');
    }
    redirect('care.php?area=travel_health#trip-' . $planId);
}

/** Malaria tablet dates for a trip: [start, finish] (Y-m-d), or null. */
function trav_malaria_dates(string $drug, string $from, string $to): ?array
{
    if (!isset(MALARIA_TABLETS[$drug])) {
        return null;
    }
    [, $before, $after] = MALARIA_TABLETS[$drug];
    return [(new DateTimeImmutable($from))->modify("-$before days")->format('Y-m-d'), (new DateTimeImmutable($to))->modify("+$after days")->format('Y-m-d')];
}

function trav_sections(array $user, DateTimeImmutable $today): void
{
    $uid = (int) $user['id'];
    $canEdit = share_can('care', 'edit');
    $profile = care_profile($uid, 'travel_health');
    $trips = array_values(array_filter(user_travel_plans($uid), fn ($p) => $p['end_date'] >= $today->format('Y-m-d')));
    $meds = user_medications($uid);
    $controlled = array_filter($meds, fn ($m) => !empty($m['controlled']));
    $injectables = array_filter($meds, fn ($m) => in_array($m['form'], ['injection', 'pen'], true));
    $ghic = $profile['ghic_expiry'] ?? null;
    condition_help_box('Abroad and unwell', 'In an emergency, call the local emergency number (112 works across Europe and in many other countries), then your insurer\'s emergency line' . (!empty($profile['insurer_phone']) ? ' (' . h($profile['insurer_phone']) . ')' : '') . '. '
        . 'A fever during or up to a year after visiting a malaria area needs a malaria test the same day: tell the doctor where you have been.');
    $warnings = [];
    if ($ghic && $ghic < $today->format('Y-m-d')) {
        $warnings[] = ['warn', 'Your GHIC or EHIC expired on ' . (new DateTimeImmutable($ghic))->format('j M Y') . '. Renew it free at nhs.uk (beware websites that charge).'];
    }
    if ($controlled && $trips) {
        $warnings[] = ['info', med_names($controlled) . (count($controlled) === 1 ? ' is a controlled drug' : ' are controlled drugs') . '. Carry a letter from your prescriber, keep medicines in their labelled boxes, and check the rules of each country (some, such as the UAE and Japan, are strict about ADHD medicines and strong painkillers). For 3 months\' supply or more, you need a Home Office personal licence, which takes at least 10 working days.'];
    }
    condition_warnings($warnings);
    ?>
<section class="card" id="travel_health-trips">
    <h2>Your trips</h2>
    <?php if (!$trips): ?>
    <p class="small">Add a trip in <a href="<?= h(url('travel.php')) ?>">Travel mode</a> (which also keeps dose times right across time zones), and its health checklist will appear here.</p>
    <?php endif; ?>
    <?php foreach ($trips as $t): $trip = (array) ($profile['trips'][(string) $t['id']] ?? []); $weeks = intdiv(days_since($today->format('Y-m-d'), new DateTimeImmutable($t['start_date'], $today->getTimezone())), 7);
        $malaria = isset($trip['malaria']) ? trav_malaria_dates($trip['malaria'], $t['start_date'], $t['end_date']) : null; ?>
    <div class="stack" id="trip-<?= (int) $t['id'] ?>">
        <h3><?= h($t['label'] ?: tz_place($t['destination_tz'])) ?> <span class="muted small"><?= h((new DateTimeImmutable($t['start_date']))->format('j M')) ?> to <?= h((new DateTimeImmutable($t['end_date']))->format('j M Y')) ?></span></h3>
        <ul class="plain small">
            <?php if (!empty($trip['vaccines'])): ?><li><?= !empty($trip['vaccines_done']) ? '✓' : '○' ?> Vaccines: <?= h(condition_value_text(TRAV_TRIP_FIELDS['vaccines'], $trip['vaccines'])) ?><?= empty($trip['vaccines_done']) && $weeks < 8 && $weeks >= 0 ? ' <span class="badge badge-due">book now</span>' : '' ?></li>
            <?php elseif ($weeks >= 0): ?><li>○ Check which vaccines and malaria tablets you need on fitfortravel.nhs.uk or travelhealthpro.org.uk, ideally 6 to 8 weeks before you go.</li><?php endif; ?>
            <?php if ($malaria): ?><li>Malaria tablets: <?= h(MALARIA_TABLETS[$trip['malaria']][0]) ?>, <?= h(MALARIA_TABLETS[$trip['malaria']][3]) ?>, from <strong><?= h((new DateTimeImmutable($malaria[0]))->format('D j M')) ?></strong> until <strong><?= h((new DateTimeImmutable($malaria[1]))->format('D j M')) ?></strong>. Add it under Meds with those dates so Today reminds you.</li><?php endif; ?>
            <li><?= !empty($trip['insurance']) ? '✓' : '○' ?> Travel insurance with your conditions declared<?= $ghic && $ghic >= $t['end_date'] ? '; GHIC valid' : '' ?></li>
            <li><?= !empty($trip['supplies']) ? '✓' : '○' ?> Enough medicines for the trip plus a few extra days, split between bags, in hand luggage<?= $injectables ? ' (injections and pens: a letter for airport security, and a cool bag)' : '' ?></li>
            <?php if ($controlled): ?><li><?= !empty($trip['letter']) ? '✓' : '○' ?> Letter from your prescriber for controlled drugs<?= !empty($trip['licence']) ? '; ✓ personal licence' : '' ?></li><?php endif; ?>
            <li><?= $t['mode'] === 'local' ? 'Dose times switch to local time' : ($t['mode'] === 'home' ? 'Dose times stay on home time' : 'Dose times shift gradually') ?>: <a href="<?= h(url('travel.php')) ?>">change in Travel mode</a>.</li>
        </ul>
        <?php if ($canEdit): ?>
        <details class="q-edit"><summary>Fill in this trip</summary>
            <form method="post" class="stack"><?= csrf_field() ?><input type="hidden" name="action" value="trav_trip"><input type="hidden" name="plan_id" value="<?= (int) $t['id'] ?>">
                <div class="grid-2"><?php condition_fields(array_filter(TRAV_TRIP_FIELDS, fn ($f) => !in_array($f[1], ['bool', 'checks'], true)), $trip); ?></div>
                <?php condition_fields(array_filter(TRAV_TRIP_FIELDS, fn ($f) => $f[1] === 'checks'), $trip); ?>
                <div class="checks"><?php condition_fields(array_filter(TRAV_TRIP_FIELDS, fn ($f) => $f[1] === 'bool'), $trip); ?></div>
                <span class="inline-actions"><button class="btn btn-primary" type="submit">Save</button></span>
            </form>
        </details>
        <?php endif; ?>
    </div>
    <?php endforeach; ?>
</section>

<section class="card guidance">
    <h2>Before you go</h2>
    <p class="small"><strong>GHIC:</strong> the UK Global Health Insurance Card gives state healthcare in the EU (and an EHIC still works until it expires). It's free from nhs.uk. It isn't travel insurance: you still need that, and to declare your conditions.</p>
    <p class="small"><strong>Mosquitoes and food:</strong> use a 50% DEET repellent in malaria and dengue areas, sleep under a net, drink bottled or boiled water where advised, and avoid ice, salads and unpeeled fruit in high-risk places.</p>
    <p class="small"><strong>Long flights:</strong> walk about, drink water and do leg exercises. Ask your GP about flight socks or more if you have had a clot, recent surgery or are pregnant.</p>
</section>
    <?php
    condition_profile_card('travel_health', 'Insurance and documents', $profile, $canEdit);
}

/* ------------------------------------------------------------------ Caring for a child */

// The NHS routine schedule in England (2026). [key => [label, age in days, born from, born before]].
const CHILD_VACCINES = [
    '6in1_1'  => ['6-in-1 (1st dose)', 56], 'rota_1' => ['Rotavirus (1st dose)', 56], 'menb_1' => ['MenB (1st dose)', 56],
    '6in1_2'  => ['6-in-1 (2nd dose)', 84], 'rota_2' => ['Rotavirus (2nd dose)', 84], 'menb_2' => ['MenB (2nd dose)', 84],
    '6in1_3'  => ['6-in-1 (3rd dose)', 112], 'pcv_1' => ['Pneumococcal (1st dose)', 112],
    'mmr_1'   => ['MMR (1st dose)', 365, null, '2025-01-01'], 'mmrv_1' => ['MMRV (1st dose)', 365, '2025-01-01'],
    'pcv_2'   => ['Pneumococcal (2nd dose)', 365], 'menb_3' => ['MenB (3rd dose)', 365],
    '6in1_4'  => ['6-in-1 (4th dose)', 548, '2024-07-01'], 'mmrv_2' => ['MMRV (2nd dose)', 548, '2024-07-01'],
    'preschool' => ['4-in-1 pre-school booster', 1217], 'mmr_2' => ['MMR or MMRV (2nd dose)', 1217, null, '2024-07-01'],
    'hpv'     => ['HPV', 4383], 'td_ipv' => ['3-in-1 teenage booster (Td/IPV)', 5113], 'menacwy' => ['MenACWY', 5113],
];
const CHILD_FIELDS = [
    'name'       => ['First name', 'text', 60],
    'dob'        => ['Date of birth', 'date'],
    'conditions' => ['Conditions', 'text', 150],
    'allergies'  => ['Allergies', 'text', 150],
    'medicines'  => ['Regular medicines', 'text', 150],
    'school'     => ['School or nursery', 'text', 100],
    'school_plan' => ['Health plan at school (asthma, allergy, epilepsy, diabetes)', 'textarea'],
];
const CHILD_PROFILE = [
    'gp'        => ['GP surgery', 'text', 100],
    'health_visitor' => ['Health visitor or school nurse phone', 'tel'],
];
const CHILD_EVENTS = [
    'fever' => ['label' => 'Log a temperature or medicine', 'saved' => 'Saved.', 'fields' => [
        'who'      => ['Child', 'text', 60],
        'temp'     => ['Temperature', 'number', [33, 43, 0.1, '°C']],
        'medicine' => ['Medicine given', 'select', ['paracetamol' => 'Paracetamol (e.g. Calpol)', 'ibuprofen' => 'Ibuprofen (e.g. Nurofen for Children)', 'none' => 'None']],
        'dose'     => ['Dose (ml and strength)', 'text', 60],
        'signs'    => ['Also', 'checks', ['not_drinking' => 'Not drinking', 'dry' => 'Fewer wet nappies', 'rash' => 'A rash', 'drowsy' => 'Very sleepy or hard to wake', 'breathing' => 'Fast or noisy breathing', 'floppy' => 'Floppy', 'fit' => 'A fit']],
    ]],
    'growth' => ['label' => 'Log weight and height', 'saved' => 'Saved. Add it to the red book too.', 'day_only' => true, 'fields' => [
        'who'    => ['Child', 'text', 60],
        'weight' => ['Weight', 'number', [0.5, 150, 0.01, 'kg']],
        'height' => ['Height', 'number', [30, 220, 0.1, 'cm']],
    ]],
];

/** The children in this person's care: [id => fields]. */
function child_list(int $uid): array
{
    return array_filter((array) (care_profile($uid, 'child')['children'] ?? []), 'is_array');
}

function child_age_text(string $dob, DateTimeImmutable $today): string
{
    $d = (new DateTimeImmutable($dob))->diff($today);
    return $d->y >= 2 ? $d->y . ' years' : ($d->y * 12 + $d->m >= 3 ? ($d->y * 12 + $d->m) . ' months' : intdiv($d->days, 7) . ' weeks');
}

/** The vaccines that apply to a child born on $dob: [key => [label, due Y-m-d]]. */
function child_vaccine_plan(string $dob): array
{
    $out = [];
    foreach (CHILD_VACCINES as $key => $v) {
        if ((isset($v[2]) && $dob < $v[2]) || (isset($v[3]) && $dob >= $v[3])) {
            continue;
        }
        $out[$key] = [$v[0], (new DateTimeImmutable($dob))->modify('+' . $v[1] . ' days')->format('Y-m-d')];
    }
    return $out;
}

/** Medicine doses given to a child in the last 24 hours (newest first): [paracetamol => [UTC...], ibuprofen => [...]]. */
function child_doses(int $uid, string $who, ?string $beforeUtc = null): array
{
    $out = ['paracetamol' => [], 'ibuprofen' => []];
    $from = gmdate('Y-m-d H:i:s', strtotime(($beforeUtc ?? utc_now()) . ' UTC') - 86400);
    foreach (care_events($uid, 'child', 'fever', $from, 100) as $e) {
        $med = $e['details']['medicine'] ?? null;
        if (isset($out[$med]) && mb_strtolower(trim((string) ($e['details']['who'] ?? ''))) === mb_strtolower(trim($who)) && ($beforeUtc === null || $e['happened_at'] <= $beforeUtc)) {
            $out[$med][] = $e['happened_at'];
        }
    }
    return $out;
}

function child_after_event(array $user, string $kind, array $details, ?float $amount): ?string
{
    if ($kind !== 'fever') {
        return null;
    }
    $signs = (array) ($details['signs'] ?? []);
    if (array_intersect($signs, ['drowsy', 'breathing', 'floppy', 'fit'])) {
        return 'Call 999 or go to A&E now: a child who is very sleepy or floppy, struggling to breathe, or having a fit needs urgent help. For a rash, press a glass on it: if it doesn\'t fade, call 999.';
    }
    $uid = (int) $user['id'];
    $who = (string) ($details['who'] ?? '');
    $doses = child_doses($uid, $who);
    $out = [];
    if (($details['medicine'] ?? '') === 'paracetamol') {
        if (count($doses['paracetamol']) > 4) {
            $out[] = 'That is more than 4 doses of paracetamol in 24 hours, the most allowed. Call 111 or speak to a pharmacist now.';
        } elseif (isset($doses['paracetamol'][1]) && strtotime($doses['paracetamol'][0] . ' UTC') - strtotime($doses['paracetamol'][1] . ' UTC') < 4 * 3600) {
            $out[] = 'This dose was less than 4 hours after the last paracetamol. Leave at least 4 hours between doses; call 111 if you are worried.';
        }
    }
    if (($details['medicine'] ?? '') === 'ibuprofen') {
        if (count($doses['ibuprofen']) > 3) {
            $out[] = 'That is more than 3 doses of ibuprofen in 24 hours, the most allowed. Call 111 or speak to a pharmacist now.';
        } elseif (isset($doses['ibuprofen'][1]) && strtotime($doses['ibuprofen'][0] . ' UTC') - strtotime($doses['ibuprofen'][1] . ' UTC') < 6 * 3600) {
            $out[] = 'This dose was less than 6 hours after the last ibuprofen. Leave 6 to 8 hours between doses.';
        }
    }
    $child = null;
    foreach (child_list($uid) as $c) {
        if (mb_strtolower(trim((string) ($c['name'] ?? ''))) === mb_strtolower(trim($who))) {
            $child = $c;
        }
    }
    $temp = (float) ($details['temp'] ?? 0);
    if ($child && !empty($child['dob'])) {
        $months = (new DateTimeImmutable($child['dob']))->diff(new DateTimeImmutable())->y * 12 + (new DateTimeImmutable($child['dob']))->diff(new DateTimeImmutable())->m;
        if (($months < 3 && $temp >= 38) || ($months < 6 && $temp >= 39)) {
            $out[] = 'A temperature of ' . num($temp) . '°C in a baby under ' . ($months < 3 ? '3' : '6') . ' months needs checking: call your GP now or 111.';
        }
    }
    return $out ? implode(' ', $out) : null;
}

function child_handle_post(array $user, DateTimeImmutable $today): void
{
    $uid = (int) $user['id'];
    $profile = care_profile($uid, 'child');
    $children = child_list($uid);
    $id = preg_replace('/[^a-z0-9]/', '', post('child_id'));
    switch (post('action')) {
        case 'child_save':
            $values = condition_values_from_post(CHILD_FIELDS);
            if (($values['name'] ?? '') === '') {
                flash('error', 'Give the child\'s first name.');
                break;
            }
            $id = $id !== '' && isset($children[$id]) ? $id : bin2hex(random_bytes(4));
            $children[$id] = $values + ['given' => (array) ($children[$id]['given'] ?? [])];
            flash('success', 'Saved.');
            break;
        case 'child_remove':
            unset($children[$id]);
            flash('success', 'Removed. Their diary entries are kept.');
            break;
        case 'child_vaccine':
            if (isset($children[$id], CHILD_VACCINES[post('vaccine')])) {
                $given = (array) ($children[$id]['given'] ?? []);
                $given = post('given') === '1' ? array_values(array_unique([...$given, post('vaccine')])) : array_values(array_diff($given, [post('vaccine')]));
                $children[$id]['given'] = $given;
            }
            break;
        default:
            return;
    }
    $profile['children'] = $children;
    care_profile_save($uid, 'child', $profile);
    redirect('care.php?area=child#child-' . $id);
}

function child_sections(array $user, DateTimeImmutable $today): void
{
    $uid = (int) $user['id'];
    $canEdit = share_can('care', 'edit');
    $profile = care_profile($uid, 'child');
    $children = child_list($uid);
    $fevers = care_events($uid, 'child', 'fever', null, 100);
    $growth = care_events($uid, 'child', 'growth', null, 100);
    $todayYmd = $today->format('Y-m-d');
    condition_help_box('Call 999 or go to A&amp;E', 'if a child is struggling to breathe, is floppy or very sleepy and hard to wake, has a fit, has a rash that doesn\'t fade when you press a glass on it, or has blue, grey or blotchy skin or lips. '
        . 'Call your GP or 111 for a baby under 3 months with a temperature of 38°C or above, or 3 to 6 months with 39°C or above, a fever for 5 days or more, or signs of dehydration (fewer wet nappies, no tears, a sunken soft spot).');
    ?>
<section class="card" id="child-children">
    <h2>Children</h2>
    <?php if (!$children): ?><p class="small">Add each child you look after: their date of birth works out their immunisations, and their name links their temperature and growth entries.</p><?php endif; ?>
    <?php foreach ($children as $cid => $c): $plan = !empty($c['dob']) ? child_vaccine_plan($c['dob']) : []; $given = (array) ($c['given'] ?? []);
        $due = array_filter($plan, fn ($v, $k) => !in_array($k, $given, true) && $v[1] <= (new DateTimeImmutable($todayYmd))->modify('+60 days')->format('Y-m-d'), ARRAY_FILTER_USE_BOTH);
        $name = (string) $c['name'];
        $last = array_values(array_filter($growth, fn ($e) => mb_strtolower(trim((string) ($e['details']['who'] ?? ''))) === mb_strtolower(trim($name))))[0] ?? null;
        $doses = child_doses($uid, $name); ?>
    <div class="stack" id="child-<?= h((string) $cid) ?>">
        <h3><?= h($name) ?><?= !empty($c['dob']) ? ' <span class="muted small">' . h(child_age_text($c['dob'], $today)) . '</span>' : '' ?></h3>
        <ul class="plain small">
            <?php if (!empty($c['conditions']) || !empty($c['allergies'])): ?><li><?= !empty($c['conditions']) ? h($c['conditions']) : '' ?><?= !empty($c['allergies']) ? (!empty($c['conditions']) ? ' · ' : '') . 'Allergies: ' . h($c['allergies']) : '' ?></li><?php endif; ?>
            <?php if ($last): ?><li>Last measured <?= h(local_time($last['happened_at'], 'j M Y')) ?>: <?= h(condition_event_text('child', $last)) ?></li><?php endif; ?>
            <?php if ($doses['paracetamol'] || $doses['ibuprofen']): ?><li>Last 24 hours: <?= count($doses['paracetamol']) ?> of 4 paracetamol doses<?= $doses['paracetamol'] ? ' (last at ' . h(local_time($doses['paracetamol'][0], 'H:i')) . ')' : '' ?>, <?= count($doses['ibuprofen']) ?> of 3 ibuprofen doses<?= $doses['ibuprofen'] ? ' (last at ' . h(local_time($doses['ibuprofen'][0], 'H:i')) . ')' : '' ?>.</li><?php endif; ?>
            <?php if (!empty($c['school_plan'])): ?><li>School plan<?= !empty($c['school']) ? ' (' . h($c['school']) . ')' : '' ?>: <?= nl2br(h($c['school_plan'])) ?></li><?php endif; ?>
        </ul>
        <?php if ($plan): ?>
        <details class="q-edit"<?= $due ? ' open' : '' ?>><summary class="small">Immunisations<?= $due ? ': ' . count($due) . ' due or coming up' : '' ?></summary>
            <ul class="plain small"><?php foreach ($plan as $key => [$label, $when]): $isGiven = in_array($key, $given, true); ?>
                <li class="logline"><span><?= $isGiven ? '✓' : ($when < $todayYmd ? '<span class="badge badge-due">due</span>' : '○') ?> <?= h($label) ?> <span class="muted">from <?= h((new DateTimeImmutable($when))->format('j M Y')) ?></span></span>
                    <?php if ($canEdit): ?><form method="post" class="inline-form"><?= csrf_field() ?><input type="hidden" name="action" value="child_vaccine"><input type="hidden" name="child_id" value="<?= h((string) $cid) ?>"><input type="hidden" name="vaccine" value="<?= h($key) ?>"><input type="hidden" name="given" value="<?= $isGiven ? '0' : '1' ?>">
                        <button class="btn-link small" type="submit"><?= $isGiven ? 'Not given' : 'Given' ?></button></form><?php endif; ?></li>
            <?php endforeach; ?></ul>
            <p class="muted small">The NHS schedule in England for a child born on <?= h((new DateTimeImmutable($c['dob']))->format('j M Y')) ?>, plus a nasal flu vaccine every autumn from age 2 to Year 11. Children born earlier, or in Scotland, Wales or Northern Ireland, may have had a slightly different schedule: the red book and your GP have their record. Children with some health conditions are offered extra vaccines.</p>
        </details>
        <?php endif; ?>
        <?php if ($canEdit): ?>
        <details class="q-edit"><summary class="small">Change</summary>
            <form method="post" class="stack"><?= csrf_field() ?><input type="hidden" name="action" value="child_save"><input type="hidden" name="child_id" value="<?= h((string) $cid) ?>">
                <div class="grid-2"><?php condition_fields(array_filter(CHILD_FIELDS, fn ($f) => $f[1] !== 'textarea'), $c); ?></div>
                <?php condition_fields(array_filter(CHILD_FIELDS, fn ($f) => $f[1] === 'textarea'), $c); ?>
                <span class="inline-actions"><button class="btn btn-primary" type="submit">Save</button></span>
            </form>
            <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="child_remove"><input type="hidden" name="child_id" value="<?= h((string) $cid) ?>"><button class="btn-link danger small" type="submit">Remove <?= h($name) ?></button></form>
        </details>
        <?php endif; ?>
    </div>
    <?php endforeach; ?>
    <?php if ($canEdit): ?>
    <details class="q-edit"<?= $children ? '' : ' open' ?>><summary>Add a child</summary>
        <form method="post" class="stack"><?= csrf_field() ?><input type="hidden" name="action" value="child_save">
            <div class="grid-2"><?php condition_fields(array_filter(CHILD_FIELDS, fn ($f) => $f[1] !== 'textarea')); ?></div>
            <?php condition_fields(array_filter(CHILD_FIELDS, fn ($f) => $f[1] === 'textarea')); ?>
            <span class="inline-actions"><button class="btn btn-primary" type="submit">Add</button></span>
        </form>
    </details>
    <?php endif; ?>
</section>

<section class="card" id="child-fever">
    <h2>Temperatures and medicines</h2>
    <p class="small"><strong>Paracetamol</strong> (from 2 months): at least 4 hours apart, no more than 4 doses in 24 hours. <strong>Ibuprofen</strong> (from 3 months and over 5 kg; not with chickenpox, and ask first with asthma): 6 to 8 hours apart, no more than 3 doses in 24 hours.
        Give the dose on the packet for your child's age, using the syringe or spoon that came with it. Don't give both at the same time; only try the other if the first hasn't helped and your child is still distressed before the next dose is due. A fever on its own is the body fighting infection: treat the child, not the number.</p>
    <?php condition_diary('child', 'fever', $fevers, $canEdit, 8); ?>
</section>

<section class="card" id="child-growth">
    <h2>Growth</h2>
    <p class="small">Your health visitor plots weight and height on the charts in the red book (personal child health record), which show how your child is growing compared with others of the same age.</p>
    <?php condition_diary('child', 'growth', $growth, $canEdit, 6); ?>
</section>
    <?php
    condition_profile_card('child', 'Family health contacts', $profile, $canEdit);
}
