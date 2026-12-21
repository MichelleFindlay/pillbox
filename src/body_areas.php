<?php
declare(strict_types=1);

/*
 * More long-term conditions in Care (see conditions.php for how areas work):
 * - Liver disease and hepatitis: liver tests, fibroscan dates and scores, 6-monthly ultrasound with
 *   cirrhosis, alcohol from the drinks diary in Stopping smoking and alcohol, paracetamol and
 *   anti-inflammatory advice, and the signs of bleeding varices and encephalopathy (NICE NG50, BSG).
 * - Bladder and continence: a 3-day bladder diary, pelvic floor exercises (NICE NG123), catheter
 *   care and supplies, and water infection signs (NICE NG112, NG113).
 * - Lymphoedema: limb measurements, compression garment replacement, skin care, and cellulitis
 *   with the emergency antibiotics (British Lymphology Society).
 */

const PARACETAMOL_PATTERN = '/\b(paracetamol|calpol|panadol|co-?codamol|zapain|solpadol|tylex|co-?dydramol|tramacet)\b/i';
const LACTULOSE_PATTERN = '/\b(lactulose|rifaximin|targaxan)\b/i';
const BLADDER_MED_PATTERN = '/\b(oxybutynin|kentera|tolterodine|detrusitol|solifenacin|vesicare|trospium|regurin|fesoterodine|toviaz|darifenacin|mirabegron|betmiga|vibegron|obgemsa)\b/i';

/* ------------------------------------------------------------------ Liver */

const LIVER_PROFILE = [
    'conditions' => ['Conditions', 'checks', ['masld' => 'Fatty liver (MASLD or NAFLD)', 'arld' => 'Alcohol-related liver disease', 'hep_b' => 'Hepatitis B', 'hep_c' => 'Hepatitis C', 'autoimmune' => 'Autoimmune hepatitis',
        'pbc' => 'PBC or PSC', 'haemochromatosis' => 'Haemochromatosis', 'cirrhosis' => 'Cirrhosis']],
    'team_phone' => ['Liver team or nurse phone', 'tel'],
    'fibroscan_on' => ['Last fibroscan', 'date'],
    'fibroscan_kpa' => ['Fibroscan result', 'number', [1, 80, 0.1, 'kPa']],
    'next_fibroscan' => ['Next fibroscan', 'date'],
    'varices'    => ['I have been told I have varices', 'bool'],
    'ascites'    => ['I have had fluid in my tummy (ascites)', 'bool'],
    'under_50kg' => ['I weigh under 50 kg', 'bool'],
];
const LIVER_EVENTS = [
    'day' => ['label' => 'Log a day', 'saved' => 'Saved.', 'amount' => 'stools', 'day_only' => true, 'fields' => [
        'stools'    => ['Soft poos (on lactulose)', 'number', [0, 15, 1, 'poos']],
        'confusion' => ['Confusion or sleepiness', 'select', ['none' => 'None', 'slight' => 'A little muddled or sleepy', 'marked' => 'Confused, very sleepy, or shaky hands']],
        'swelling'  => ['Tummy or legs more swollen', 'bool'],
        'yellow'    => ['Skin or eyes more yellow', 'bool'],
        'black'     => ['Black, tarry poo, or vomiting blood', 'bool'],
        'fever'     => ['Fever or shivers', 'bool'],
    ]],
];

function liver_after_event(array $user, string $kind, array $details, ?float $amount): ?string
{
    if (!empty($details['black'])) {
        return 'Call 999 now: black, tarry poo or vomiting blood can be bleeding from varices, which is an emergency.';
    }
    if (($details['confusion'] ?? '') === 'marked' || !empty($details['fever'])) {
        return 'Call your liver team today, or 111 out of hours (999 if very drowsy): new confusion can be hepatic encephalopathy, and a fever with a swollen tummy can be an infection of the fluid. Both need treating quickly.';
    }
    return null;
}

/** Units logged in the drinks diary (Stopping smoking and alcohol) in the last 7 days, or null if not used. */
function units_last_week(int $userId): ?float
{
    if (!share_area_allowed('quit')) {
        return null;
    }
    $drinks = care_events($userId, 'quit', 'drink', gmdate('Y-m-d H:i:s', time() - 7 * 86400));
    return $drinks ? round(array_sum(array_column($drinks, 'amount')), 1) : null;
}

function liver_sections(array $user, DateTimeImmutable $today): void
{
    $uid = (int) $user['id'];
    $canEdit = share_can('care', 'edit');
    $profile = care_profile($uid, 'liver');
    $conditions = (array) ($profile['conditions'] ?? []);
    $cirrhosis = in_array('cirrhosis', $conditions, true);
    $meds = user_medications($uid);
    $paracetamol = meds_matching($meds, PARACETAMOL_PATTERN);
    $nsaids = array_filter(meds_matching($meds, NSAID_PATTERN), fn ($m) => !preg_match('/aspirin/i', $m['name']));
    $lactulose = meds_matching($meds, LACTULOSE_PATTERN);
    $latest = latest_labs($uid, ['alt', 'alp', 'ggt', 'bilirubin', 'albumin', 'platelets', 'inr']);
    $days = care_events($uid, 'liver', 'day', null, 60);
    $units = units_last_week($uid);
    condition_help_box('Call 999', 'for vomiting blood, black tarry poo, or confusion with drowsiness that is getting worse. Call your liver team the same day' . (!empty($profile['team_phone']) ? ' (' . h($profile['team_phone']) . ')' : '')
        . ' for a fever, a tummy that is quickly getting bigger or painful, new yellowing of the skin or eyes, or being more muddled or sleepy than usual.');
    $warnings = [];
    if ($nsaids && ($cirrhosis || !empty($profile['ascites']))) {
        $warnings[] = ['bad', med_names($nsaids) . ': anti-inflammatory painkillers should be avoided with cirrhosis (kidney damage, bleeding and fluid build-up). Ask your liver team about pain relief.'];
    }
    if ($paracetamol && ($cirrhosis || !empty($profile['under_50kg']) || in_array('arld', $conditions, true))) {
        $warnings[] = ['info', 'Paracetamol (' . med_names($paracetamol) . ') is usually the safest painkiller with liver disease, but your team may advise a lower daily limit (often no more than 2 to 3 g, that is 4 to 6 tablets of 500 mg) with cirrhosis, alcohol-related disease or a low weight. Check what yours is, and count combination products too.'];
    }
    if ($units !== null && $units > 0 && ($cirrhosis || in_array('arld', $conditions, true))) {
        $warnings[] = ['warn', "You logged $units units in the last 7 days. With alcohol-related liver disease or cirrhosis the advice is to stop drinking completely. If you drink heavily every day, don't stop suddenly: talk to your GP about doing it safely."];
    }
    if (!empty($profile['next_fibroscan']) && days_since($profile['next_fibroscan'], $today) > 30) {
        $warnings[] = ['info', 'Your next fibroscan was due ' . (new DateTimeImmutable($profile['next_fibroscan']))->format('j M Y') . '. If you haven\'t had a date, ask your liver team.'];
    }
    if ($lactulose && $days) {
        $recent = array_filter($days, fn ($e) => $e['happened_at'] >= gmdate('Y-m-d H:i:s', time() - 3 * 86400) && $e['amount'] !== null);
        if ($recent && max(array_column($recent, 'amount')) < 2) {
            $warnings[] = ['warn', 'On lactulose for encephalopathy, the aim is usually 2 or 3 soft poos a day. Fewer than that: follow your team\'s plan, or ask them about your dose.'];
        }
    }
    condition_warnings($warnings);
    ?>
<section class="card" id="liver-tests">
    <h2>Liver tests</h2>
    <?php lab_tiles($latest, ['alt' => 'ALT', 'bilirubin' => 'Bilirubin', 'albumin' => 'Albumin', 'platelets' => 'Platelets', 'inr' => 'INR']); ?>
    <?php if (!empty($profile['fibroscan_kpa'])): $kpa = (float) $profile['fibroscan_kpa']; ?>
    <p class="small"><strong>Fibroscan:</strong> <?= num($kpa) ?> kPa<?= !empty($profile['fibroscan_on']) ? ' on ' . h((new DateTimeImmutable($profile['fibroscan_on']))->format('j M Y')) : '' ?>. As a rough guide for fatty liver, under 8 kPa makes advanced scarring unlikely, and over 12 to 15 kPa suggests cirrhosis is likely; your team will explain yours, as it depends on the cause.</p>
    <?php endif; ?>
    <?php if ($cirrhosis): ?><p class="small"><strong>With cirrhosis:</strong> an ultrasound scan every 6 months (to find liver cancer early), and an endoscopy to look for varices as your team advises. Have hepatitis A and B, flu and pneumococcal vaccines.</p><?php endif; ?>
    <?php if (array_intersect(['hep_b', 'hep_c'], $conditions)): ?><p class="small"><strong>Hepatitis:</strong> hepatitis C can now be cured in 8 to 12 weeks with tablets; hepatitis B is usually controlled with daily tablets and regular checks. Close contacts can be tested, and vaccinated against hepatitis B.</p><?php endif; ?>
    <p class="small"><a href="<?= h(url('care.php?area=bloods#lab-alt')) ?>">Add results under Blood tests</a> to see them here.</p>
</section>

<section class="card" id="liver-alcohol">
    <h2>Alcohol, food and medicines</h2>
    <p class="small"><?= $units !== null ? "Drinks diary: <strong>$units units</strong> in the last 7 days. " : '' ?>Any amount of alcohol harms a damaged liver. <a href="<?= h(url('care.php?area=quit')) ?>">Stopping smoking and alcohol</a> has a drinks diary and support.</p>
    <p class="small">With cirrhosis, eat little and often with a bedtime snack high in carbohydrate and protein, and don't add salt. With fatty liver, losing 7 to 10% of your weight, if you can, and being active can reverse it. Check every new medicine, herbal remedy and supplement with a pharmacist.</p>
</section>

<?php if ($cirrhosis || $lactulose || $days): ?>
<section class="card" id="liver-day">
    <h2>Daily checks</h2>
    <?php condition_diary('liver', 'day', $days, $canEdit, 7); ?>
</section>
<?php endif; ?>
    <?php
    condition_profile_card('liver', 'Your liver care', $profile, $canEdit);
}

/* ------------------------------------------------------------------ Bladder and continence */

const BLADDER_PROFILE = [
    'problems'  => ['Problems', 'checks', ['stress' => 'Leaks when coughing, sneezing or exercising', 'urge' => 'Sudden urges or leaks (overactive bladder)', 'night' => 'Getting up at night', 'emptying' => 'Trouble emptying',
        'pain' => 'Bladder pain', 'utis' => 'Repeated water infections']],
    'catheter'  => ['Catheter', 'select', ['none' => 'None', 'urethral' => 'Indwelling (urethral)', 'suprapubic' => 'Suprapubic', 'isc' => 'Self-catheterisation (intermittent)']],
    'catheter_change' => ['Catheter changed every', 'number', [1, 26, 1, 'weeks']],
    'service_phone' => ['Continence service or district nurse phone', 'tel'],
    'supplier'  => ['Products supplier', 'text', 100],
    'products'  => ['Products and sizes I use', 'text', 150],
];
const BLADDER_EVENTS = [
    'wee' => ['label' => 'Log a wee', 'saved' => 'Saved.', 'amount' => 'ml', 'fields' => [
        'ml'      => ['Amount', 'number', [0, 2000, 10, 'ml']],
        'urgency' => ['Urgency', 'select', ['0' => 'None', '1' => 'Some', '2' => 'Had to rush', '3' => "Couldn't hold on"]],
        'leak'    => ['Leaked', 'select', ['none' => 'No', 'drops' => 'A few drops', 'some' => 'Some', 'lot' => 'A lot']],
    ]],
    'drink' => ['label' => 'Log a drink', 'saved' => 'Saved.', 'amount' => 'ml', 'fields' => [
        'ml'   => ['Amount', 'number', [0, 2000, 10, 'ml']],
        'type' => ['Drink', 'select', ['water' => 'Water', 'tea_coffee' => 'Tea or coffee', 'decaf' => 'Decaf', 'fizzy' => 'Fizzy drink', 'alcohol' => 'Alcohol', 'juice' => 'Juice or squash', 'other' => 'Other']],
    ]],
];

/** A bladder diary summary over the last few days: per-day averages. */
function bladder_summary(int $uid, int $days = 3): ?array
{
    $from = gmdate('Y-m-d H:i:s', time() - $days * 86400);
    $wees = care_events($uid, 'bladder', 'wee', $from);
    $drinks = care_events($uid, 'bladder', 'drink', $from);
    if (!$wees) {
        return null;
    }
    $daysLogged = count(array_unique(array_map(fn ($e) => local_time($e['happened_at'], 'Y-m-d'), $wees)));
    $night = count(array_filter($wees, fn ($e) => (int) local_time($e['happened_at'], 'G') < 6));
    $volumes = array_filter(array_column($wees, 'amount'), fn ($v) => $v !== null);
    $caffeine = array_filter($drinks, fn ($e) => in_array($e['details']['type'] ?? '', ['tea_coffee', 'fizzy'], true));
    return ['days' => $daysLogged, 'wees' => round(count($wees) / $daysLogged, 1), 'night' => round($night / $daysLogged, 1),
        'leaks' => count(array_filter($wees, fn ($e) => ($e['details']['leak'] ?? 'none') !== 'none')), 'largest' => $volumes ? (int) max($volumes) : null,
        'fluid' => $drinks ? (int) round(array_sum(array_column($drinks, 'amount')) / $daysLogged) : null, 'caffeine' => count($caffeine)];
}

function bladder_sections(array $user, DateTimeImmutable $today): void
{
    $uid = (int) $user['id'];
    $canEdit = share_can('care', 'edit');
    $profile = care_profile($uid, 'bladder');
    $catheter = $profile['catheter'] ?? 'none';
    $meds = user_medications($uid);
    $anticholinergic = meds_matching($meds, ANTICHOLINERGIC_PATTERN);
    $summary = bladder_summary($uid);
    $wees = care_events($uid, 'bladder', 'wee', null, 60);
    $drinks = care_events($uid, 'bladder', 'drink', null, 60);
    $age = user_age($user);
    condition_help_box('Water infections and catheters', 'See a GP or pharmacist the same day for burning or pain when peeing with needing to go more often, or cloudy or bloody pee. Call 111 or your GP urgently for a fever with back or side pain, shivers, or new confusion (especially in older people). '
        . ($catheter !== 'none' ? 'With a catheter: call your district nurse or 111 if it stops draining (check for kinks first), there is a lot of leaking around it, or blood or clots. Don\'t use dipstick tests with a catheter.' : 'Go to A&amp;E if you can\'t pee at all.'));
    $warnings = [];
    if ($anticholinergic && $age !== null && $age >= 65) {
        $warnings[] = ['info', med_names($anticholinergic) . ' can affect memory and thinking in older people. If you take it for your bladder, ask whether mirabegron or another option would suit you better.'];
    }
    condition_warnings($warnings);
    ?>
<section class="card" id="bladder-wee">
    <h2>Bladder diary</h2>
    <?php if ($summary): ?>
    <div class="tiles">
        <div class="tile"><span class="tile-label">Wees a day</span><span class="tile-value"><?= num($summary['wees']) ?></span><span class="tile-meta">over <?= $summary['days'] ?> day<?= $summary['days'] === 1 ? '' : 's' ?></span></div>
        <div class="tile"><span class="tile-label">At night</span><span class="tile-value"><?= num($summary['night']) ?></span><span class="tile-meta">midnight to 6am</span></div>
        <div class="tile"><span class="tile-label">Leaks</span><span class="tile-value"><?= $summary['leaks'] ?></span><span class="tile-meta">in all</span></div>
        <?php if ($summary['fluid']): ?><div class="tile"><span class="tile-label">Drinks</span><span class="tile-value"><?= $summary['fluid'] ?></span><span class="tile-meta">ml a day</span></div><?php endif; ?>
    </div>
    <?php endif; ?>
    <p class="small">Fill it in for 3 days (including a work day and a day off) before a continence or urology appointment: each wee with a measuring jug, each drink, and any leaks. Most people go 4 to 8 times in the day and up to once at night.</p>
    <?php condition_diary('bladder', 'wee', $wees, $canEdit, 6); ?>
    <?php condition_diary('bladder', 'drink', $drinks, $canEdit, 6); ?>
</section>

<section class="card guidance">
    <h2>What helps</h2>
    <p class="small"><strong>Pelvic floor exercises:</strong> squeeze as if stopping wind and a wee, hold for up to 10 seconds, then relax; do 8 of these, plus 8 quick squeezes, 3 times a day, for at least 3 months. A physiotherapist can check you are doing them right. The NHS Squeezy app can remind you, or add a routine here.</p>
    <p class="small"><strong>Drinks:</strong> about 6 to 8 glasses (1.5 to 2 litres) a day: drinking less makes pee more concentrated and can irritate the bladder. Cut down on caffeine, fizzy drinks and alcohol. <strong>Bladder training</strong> (holding on a little longer each time) helps urgency.</p>
    <?php if ($catheter !== 'none'): ?>
    <p class="small"><strong>Catheter care:</strong> wash your hands before and after, clean around it daily with soap and water, keep the bag below your bladder, and empty it when it is two-thirds full. Change the leg bag weekly and use a new night bag each night (or as your nurse says). Avoid constipation, as it can block drainage.<?= !empty($profile['catheter_change']) ? ' Your catheter is changed every ' . (int) $profile['catheter_change'] . ' weeks.' : '' ?></p>
    <?php endif; ?>
    <p class="small">Pads and products: your continence service can assess you and may supply them free. Order supplies before they run low (add them under Checks to track stock).</p>
</section>
    <?php
    condition_profile_card('bladder', 'Your bladder care', $profile, $canEdit);
}

/* ------------------------------------------------------------------ Lymphoedema */

const LYMPH_PROFILE = [
    'limb'      => ['Affected area', 'select', ['arm_l' => 'Left arm', 'arm_r' => 'Right arm', 'leg_l' => 'Left leg', 'leg_r' => 'Right leg', 'legs' => 'Both legs', 'head_neck' => 'Head and neck', 'trunk' => 'Chest, breast or trunk', 'genital' => 'Genital area']],
    'cause'     => ['Cause', 'select', ['cancer' => 'After cancer treatment', 'primary' => 'Primary (from birth or later)', 'other' => 'Other (e.g. after an injury or infection)']],
    'clinic_phone' => ['Lymphoedema clinic phone', 'tel'],
    'garment'   => ['Compression garment (type, size, class)', 'text', 150],
    'garment_on' => ['Current garments started', 'date'],
    'wear'      => ['When I wear it', 'text', 100],
    'rescue_pack' => ['I have emergency antibiotics for cellulitis', 'bool'],
    'prophylaxis' => ['I take antibiotics to prevent cellulitis', 'bool'],
];
const LYMPH_EVENTS = [
    'measure' => ['label' => 'Log measurements', 'saved' => 'Saved.', 'day_only' => true, 'fields' => [
        'a1' => ['Affected: point 1', 'number', [5, 150, 0.1, 'cm']],
        'a2' => ['Affected: point 2', 'number', [5, 150, 0.1, 'cm']],
        'a3' => ['Affected: point 3', 'number', [5, 150, 0.1, 'cm']],
        'a4' => ['Affected: point 4', 'number', [5, 150, 0.1, 'cm']],
        'u1' => ['Other side: point 1', 'number', [5, 150, 0.1, 'cm']],
        'u2' => ['Other side: point 2', 'number', [5, 150, 0.1, 'cm']],
        'u3' => ['Other side: point 3', 'number', [5, 150, 0.1, 'cm']],
        'u4' => ['Other side: point 4', 'number', [5, 150, 0.1, 'cm']],
    ]],
    'cellulitis' => ['label' => 'Log cellulitis', 'saved' => 'Saved.', 'day_only' => true, 'fields' => [
        'signs'   => ['Signs', 'checks', ['red' => 'Red or darker', 'hot' => 'Hot', 'pain' => 'Painful', 'swelling' => 'More swollen', 'fever' => 'Fever or flu-like', 'spreading' => 'Spreading']],
        'started' => ['Started emergency antibiotics', 'bool'],
        'hospital' => ['Needed hospital', 'bool'],
    ]],
];

/** How much bigger the affected side is (% of the sum of circumferences), or null. */
function lymph_difference(array $details): ?float
{
    $a = $u = 0.0;
    foreach ([1, 2, 3, 4] as $i) {
        if (isset($details["a$i"], $details["u$i"])) {
            $a += (float) $details["a$i"];
            $u += (float) $details["u$i"];
        }
    }
    return $u > 0 ? round(100 * ($a - $u) / $u, 1) : null;
}

function lymph_event_amount(string $kind, array $details, ?float $amount): ?float
{
    return $kind === 'measure' ? lymph_difference($details) : $amount;
}

function lymph_after_event(array $user, string $kind, array $details, ?float $amount): ?string
{
    if ($kind !== 'cellulitis') {
        return null;
    }
    $rescue = !empty(care_profile((int) $user['id'], 'lymphoedema')['rescue_pack']);
    return in_array('fever', (array) ($details['signs'] ?? []), true) ? 'With a fever, see a doctor today or call 111; go to A&E if you feel very unwell, confused or faint.'
        : ($rescue && empty($details['started']) ? 'Start your emergency antibiotics now, and tell your GP. Rest with the limb raised, and stop wearing your garment until it is comfortable again.'
        : 'See your GP today or call 111: cellulitis needs antibiotics quickly, usually for 2 weeks with lymphoedema. Stop wearing your garment until it is comfortable.');
}

function lymph_sections(array $user, DateTimeImmutable $today): void
{
    $uid = (int) $user['id'];
    $canEdit = share_can('care', 'edit');
    $profile = care_profile($uid, 'lymphoedema');
    $measures = care_events($uid, 'lymphoedema', 'measure', null, 40);
    $cellulitis = care_events($uid, 'lymphoedema', 'cellulitis', null, 40);
    $year = array_filter($cellulitis, fn ($e) => $e['happened_at'] >= gmdate('Y-m-d H:i:s', time() - 365 * 86400));
    $garmentAge = !empty($profile['garment_on']) ? days_since($profile['garment_on'], $today) : null;
    $arm = str_starts_with((string) ($profile['limb'] ?? ''), 'arm');
    condition_help_box('Cellulitis', 'If the swollen area becomes red, hot, painful or more swollen, or you feel feverish or flu-like, it may be cellulitis. '
        . (!empty($profile['rescue_pack']) ? 'Start your emergency antibiotics straight away, and tell your GP. ' : 'See your GP the same day or call 111. ')
        . 'Go to A&amp;E if you feel very unwell, confused or faint. Stop wearing compression until it is comfortable.');
    $warnings = [];
    if ($garmentAge !== null && $garmentAge > 182) {
        $warnings[] = ['warn', 'Your garments are ' . intdiv($garmentAge, 30) . ' months old. Compression garments lose their pressure and usually need replacing every 3 to 6 months: ask your clinic or GP for a new prescription, and to be measured again if your size has changed.'];
    }
    if (count($year) >= 2 && empty($profile['prophylaxis'])) {
        $warnings[] = ['info', count($year) . ' episodes of cellulitis this year. After 2 or more, antibiotics to prevent it are often advised: ask your GP or lymphoedema clinic.'];
    }
    if (count($measures) >= 2 && $measures[0]['amount'] !== null && $measures[1]['amount'] !== null && (float) $measures[0]['amount'] - (float) $measures[1]['amount'] >= 5) {
        $warnings[] = ['warn', 'The affected side has grown by ' . num((float) $measures[0]['amount'] - (float) $measures[1]['amount']) . ' percentage points since your last measurements. Let your lymphoedema clinic know.'];
    }
    condition_warnings($warnings);
    ?>
<section class="card" id="lymphoedema-measure">
    <h2>Measurements</h2>
    <?php if ($measures && $measures[0]['amount'] !== null): ?>
    <div class="tiles"><div class="tile"><span class="tile-label">Difference</span><span class="tile-value"><?= num((float) $measures[0]['amount']) ?>%</span><span class="tile-meta">bigger than the other side, <?= h(local_time($measures[0]['happened_at'], 'j M')) ?></span></div></div>
    <?php endif; ?>
    <p class="small">Measure round the limb at the same 4 points each time (for example 10, 20, 30 and 40 cm up from the <?= $arm ? 'wrist' : 'ankle' ?>), at the same time of day, on both sides. Pillbox works out how much bigger the affected side is.</p>
    <?php condition_diary('lymphoedema', 'measure', $measures, $canEdit, 6); ?>
</section>

<section class="card guidance" id="lymphoedema-care">
    <h2>Daily care</h2>
    <p class="small"><strong>Compression:</strong> wear your garment every day as advised<?= !empty($profile['wear']) ? ' (' . h($profile['wear']) . ')' : '' ?>; put it on first thing, before swelling builds up. Have two, so one can be washed, and replace them every 3 to 6 months<?= !empty($profile['garment']) ? '. Yours: ' . h($profile['garment']) : '' ?>.</p>
    <p class="small"><strong>Skin:</strong> moisturise every day with a plain emollient, check for cuts, cracks and athlete's foot, use insect repellent and high-factor sunscreen, and treat any break in the skin with antiseptic. <?= $arm ? 'Wear gloves for gardening and washing up; where you can, have blood taken, injections and blood pressure checked on the other arm.' : 'Wear well-fitting shoes, and don\'t walk barefoot outside.' ?></p>
    <p class="small"><strong>Movement:</strong> gentle exercise, keeping a healthy weight, and simple lymphatic drainage massage all help. Take care in heat, and on long journeys move about and wear your garment.</p>
</section>

<section class="card" id="lymphoedema-cellulitis">
    <h2>Cellulitis</h2>
    <?php condition_diary('lymphoedema', 'cellulitis', $cellulitis, $canEdit, 5); ?>
    <p class="small">The British Lymphology Society advises that people with lymphoedema who have had cellulitis keep a 2-week course of antibiotics at home, especially when travelling. Ask your GP.</p>
</section>
    <?php
    condition_profile_card('lymphoedema', 'Your lymphoedema', $profile, $canEdit);
}
