<?php
declare(strict_types=1);

/*
 * Smoke test: install a fresh Pillbox and use it the way a person would, end to end.
 *
 *   php tests/smoke.php [--keep]
 *
 * It copies this Pillbox to a temporary folder with its own config.php and storage/, creates an
 * empty database, and runs PHP's built-in web server on it. Your own config/config.php, storage/
 * and database are never read or changed. Then it:
 *   1. runs first-time setup through the setup page (setup code, first administrator),
 *   2. fills the account with the demo data and switches every Care category on,
 *   3. opens every page and follows every link it finds, signed in,
 *   4. submits a few forms (health profile, a Care check, signing out and in again),
 *   5. checks that every signed-in page sends someone who isn't signed in to the sign-in page,
 *   6. runs the scheduled tasks.
 * It fails on any server error (HTTP 5xx), broken internal link (404), PHP error, warning, notice
 * or deprecation (on the page or in PHP's log), or an error page. The database is dropped and the
 * folder deleted afterwards; --keep leaves them for a look (the folder is printed).
 *
 * Needs PHP 8.1+ with pdo_mysql and curl, and a MySQL or MariaDB account that can create and drop
 * databases (it only touches the one it creates, named pillbox_smoke_<random>):
 *   PILLBOX_TEST_DB_HOST      default 127.0.0.1
 *   PILLBOX_TEST_DB_PORT      default 3306
 *   PILLBOX_TEST_DB_USER      default root
 *   PILLBOX_TEST_DB_PASSWORD  default empty
 *
 * Internally, "php tests/smoke.php --seed <username>" is run inside the temporary copy to add the data.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

if (($argv[1] ?? '') === '--seed') {
    smoke_seed((string) ($argv[2] ?? ''));
    exit(0);
}
if (($argv[1] ?? '') === '--unit') {
    exit(smoke_unit((string) ($argv[2] ?? '')));
}

const SMOKE_USER = 'smoke';
const SMOKE_PASSWORD = 'smoke-test-password-1';
const SMOKE_SETUP_CODE = 'SMOKE-TEST-CODE';
const SMOKE_MAX_REQUESTS = 2500;
const SMOKE_MAX_PER_PAGE = 6;   // distinct addresses (query strings) followed per page, so date navigation can't go on for ever
// Never opened by the crawler: they sign out, start sign-in with another site, or only take POSTs.
const SMOKE_SKIP = ['logout.php', 'oidc_start.php', 'oidc_callback.php', 'auth_entra.php', 'auth_callback.php', 'dose_action.php', 'push.php', 'webauthn.php'];
// PHP's own messages, as shown on a page ("<b>Warning</b>:  ... on line <b>12</b>") or logged ("PHP Warning:  ... on line 12").
const SMOKE_PHP_ERROR = '/(?:Fatal error|Parse error|Warning|Notice|Deprecated|Recoverable fatal error)(?:<\/b>)?:\s+.*? on line (?:<b>)?\d+|Fatal error(?:<\/b>)?:\s+Uncaught\b|^Stack trace:/m';

$keep = in_array('--keep', $argv, true);
$root = dirname(__DIR__);
$failures = [];
$requests = 0;

foreach (['pdo_mysql', 'curl'] as $ext) {
    if (!extension_loaded($ext)) {
        fwrite(STDERR, "The smoke test needs PHP's $ext extension.\n");
        exit(2);
    }
}

// --- A database of its own -------------------------------------------------------------------------
$db = [
    'host' => getenv('PILLBOX_TEST_DB_HOST') ?: '127.0.0.1',
    'port' => (int) (getenv('PILLBOX_TEST_DB_PORT') ?: 3306),
    'user' => getenv('PILLBOX_TEST_DB_USER') ?: 'root',
    'password' => (string) getenv('PILLBOX_TEST_DB_PASSWORD'),
    'name' => 'pillbox_smoke_' . bin2hex(random_bytes(4)),
];
try {
    $server = new PDO("mysql:host={$db['host']};port={$db['port']};charset=utf8mb4", $db['user'], $db['password'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    $server->exec("CREATE DATABASE `{$db['name']}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
} catch (PDOException $e) {
    fwrite(STDERR, "Couldn't create a test database on {$db['host']}:{$db['port']} as {$db['user']}: {$e->getMessage()}\n"
        . "Set PILLBOX_TEST_DB_HOST, _PORT, _USER and _PASSWORD to an account that can create databases.\n");
    exit(2);
}

// --- A copy of Pillbox of its own ------------------------------------------------------------------
$tmp = sys_get_temp_dir() . '/pillbox-smoke-' . bin2hex(random_bytes(4));
copy_tree($root, $tmp);
$port = free_port();
$base = "http://127.0.0.1:$port";
file_put_contents("$tmp/config/config.php", "<?php\n// Written by tests/smoke.php.\nreturn array_replace_recursive(require __DIR__ . '/config.example.php', "
    . var_export([
        'app' => ['public_url' => $base, 'debug' => true, 'update_check' => false, 'pretty_urls' => false, 'weather' => false,
            'geoip_lookup' => false, 'setup_code' => SMOKE_SETUP_CODE],
        'db' => ['host' => $db['host'], 'port' => $db['port'], 'name' => $db['name'], 'user' => $db['user'], 'password' => $db['password']],
    ], true) . ");\n");
$errorLog = "$tmp/php-errors.log";
touch($errorLog);

$serverProc = proc_open([PHP_BINARY, '-d', 'log_errors=1', '-d', "error_log=$errorLog", '-d', 'error_reporting=-1', '-d', 'display_errors=1',
    '-S', "127.0.0.1:$port", '-t', "$tmp/public"], [0 => ['file', '/dev/null', 'r'], 1 => ['file', "$tmp/server.log", 'a'], 2 => ['file', "$tmp/server.log", 'a']], $pipes);
register_shutdown_function(function () use (&$serverProc, $server, $db, $tmp, $keep) {
    if (is_resource($serverProc)) {
        proc_terminate($serverProc);
        proc_close($serverProc);
    }
    if ($keep) {
        echo "\nKept: $tmp (database {$db['name']})\n";
        return;
    }
    try {
        $server->exec("DROP DATABASE IF EXISTS `{$db['name']}`");
    } catch (PDOException) {
    }
    remove_tree($tmp);
});
for ($i = 0; $i < 100 && !@fsockopen('127.0.0.1', $port, $errno, $errstr, 0.1); $i++) {
    usleep(100000);
}

echo "Pillbox smoke test: " . trim((string) file_get_contents("$root/VERSION")) . ", PHP " . PHP_VERSION . ", $base\n";

// --- 1. First-time setup -------------------------------------------------------------------------
$jar = "$tmp/cookies.txt";
step('First-time setup');
expect_redirect(http('GET', '/login.php', null, $jar), 'setup.php', 'a new Pillbox sends sign-in to setup');
$page = http('GET', '/setup.php', null, $jar);
expect_page($page, 'the setup page');
$created = http('POST', '/setup.php', ['csrf' => csrf($page), 'action' => 'create', 'setup_code' => SMOKE_SETUP_CODE, 'display_name' => 'Smoke Test',
    'username' => SMOKE_USER, 'password' => SMOKE_PASSWORD, 'password_confirm' => SMOKE_PASSWORD], $jar);
expect_redirect($created, 'medications.php', 'setup creates the administrator and signs in');
expect_redirect(http('GET', '/setup.php', null, $jar), 'login.php', 'setup is closed once there is an administrator');
expect_redirect(http('GET', '/index.php', null, $jar), 'welcome.php', 'a new account starts with the welcome steps');
expect_page(http('GET', '/welcome.php', null, $jar), 'the welcome steps');

// --- 2. Data -------------------------------------------------------------------------------------
step('Demo data');
$out = [];
exec(escapeshellarg(PHP_BINARY) . ' -d error_reporting=-1 -d display_errors=1 ' . escapeshellarg("$tmp/tests/smoke.php") . ' --seed ' . SMOKE_USER . ' 2>&1', $out, $code);
$seed = json_decode((string) end($out), true);
check($code === 0 && is_array($seed), 'the demo data loads', implode("\n", $out));
if (!is_array($seed)) {
    finish();
}
check(!preg_match(SMOKE_PHP_ERROR, implode("\n", $out)), 'without PHP errors', implode("\n", $out));

// --- 3. Every page, and every link on them -------------------------------------------------------
step('Every page and link, signed in');
$protected = [];
$start = [];
foreach (glob("$tmp/public/*.php") as $file) {
    $name = basename($file);
    $source = (string) file_get_contents($file);
    if (preg_match('/\brequire_(login|admin)\(/', $source)) {
        $protected[] = $name;
    }
    if (!in_array($name, SMOKE_SKIP, true)) {
        $start[] = "/$name";
    }
}
foreach ($seed['areas'] as $area) {
    $start[] = "/care.php?area=$area";
    $start[] = "/care_summary.php?area=$area";
}
foreach ($seed['docs'] as $doc) {
    $start[] = "/docs.php?p=$doc";
}
foreach ($seed['medications'] as $id) {
    array_push($start, "/medication_edit.php?id=$id", "/medication_history.php?id=$id", "/med_effects.php?id=$id");
}
foreach ($seed['appointments'] as $id) {
    array_push($start, "/appointment.php?id=$id", "/appointment_edit.php?id=$id");
}
crawl($start, $jar);

// --- 4. Forms ------------------------------------------------------------------------------------
step('Forms');
$page = http('GET', '/account.php', null, $jar);
expect_redirect(http('POST', '/account.php', ['csrf' => csrf($page), 'action' => 'health_profile', 'date_of_birth' => '1960-06-15', 'sex' => 'male',
    'screening' => ['lung'], 'care_areas' => $seed['areas'], 'mind_enabled' => '1', 'handover_enabled' => '1'], $jar), 'account.php', 'the health profile saves');
$screening = http('GET', '/care.php?area=screening', null, $jar);
expect_page($screening, 'the Screening page');
check(str_contains($screening['body'], 'Lung cancer screening'), 'an opt-in screening programme appears once ticked');
check(str_contains($screening['body'], 'AAA screening'), 'screening follows the sex on the GP record');
$vaccines = http('GET', '/care.php?area=vaccinations', null, $jar);
expect_redirect(http('POST', '/care.php?area=vaccinations', ['csrf' => csrf($vaccines), 'action' => 'check_preset', 'kind' => 'shingles'], $jar),
    'care.php?area=vaccinations', 'a Care check can be added');
check(str_contains(http('GET', '/care.php?area=vaccinations', null, $jar)['body'], 'Shingles vaccine'), 'and it is listed');

// The long-term condition areas: every settings form and diary, then the page again with the data in it.
$ago = fn (int $days) => date('Y-m-d', time() - $days * 86400);
$conditionForms = [
    'epilepsy' => [['action' => 'ep_profile', 'licence' => '1', 'rescue_med' => 'Buccolam 10 mg', 'first_seizure' => '1', 'looks_like' => "Stares, then jerks.\nAbout 2 minutes."],
        ['action' => 'ep_event', 'kind' => 'seizure', 'type' => 'focal_aware', 'minutes' => '1.5', 'asleep' => '1', 'triggers' => ['sleep', 'stress']]],
    'glp1' => [['action' => 'glp_profile', 'medicine' => 'mounjaro', 'start_weight' => '98', 'goal_weight' => '80', 'started_on' => $ago(60)],
        ['action' => 'glp_event', 'kind' => 'injection', 'dose' => '5', 'site' => 'thigh_l'], ['action' => 'glp_event', 'kind' => 'side_effect', 'severity' => '3', 'effects' => ['nausea']],
        ['action' => 'glp_weight', 'kg' => '95.5']],
    'adrenal' => [['action' => 'ai_profile', 'condition' => 'primary', 'card' => '1', 'sick_dose' => '20 mg, then 10 mg and 10 mg'],
        ['action' => 'ai_event', 'kind' => 'sick_day', 'reason' => 'fever', 'temp' => '38.2'], ['action' => 'ai_event', 'kind' => 'injection', 'who' => 'me', 'ambulance' => '1']],
    'heart' => [['action' => 'hf_profile', 'conditions' => ['hf', 'af'], 'dry_weight' => '62', 'rehab' => 'waiting'], ['action' => 'hf_weight', 'kg' => '66.5'],
        ['action' => 'hf_event', 'kind' => 'symptoms', 'symptoms' => ['swelling', 'flat']], ['action' => 'hf_event', 'kind' => 'bleed', 'where' => 'nose', 'minutes' => '12']],
    'quit' => [['action' => 'quit_profile', 'quit_date' => $ago(10), 'per_day' => '15', 'pack_price' => '16.50', 'helping' => ['patch', 'vape'], 'alcohol_goal' => '14'],
        ['action' => 'quit_event', 'kind' => 'drink', 'drink' => 'wine_large', 'count' => '3'], ['action' => 'quit_event', 'kind' => 'slip', 'count' => '2', 'triggers' => ['stress']]],
    'kidney' => [['action' => 'ckd_profile', 'dialysis' => 'unit', 'access' => 'fistula', 'sick_day' => '1'],
        ['action' => 'ckd_event', 'kind' => 'session', 'before' => '72.4', 'after' => '70.1', 'hours' => '4']],
    'cancer' => [['action' => 'onc_profile', 'line_phone' => '0800 000 0000', 'cycle1' => $ago(30), 'cycle_length' => '21', 'cycles' => '6', 'line' => 'picc', 'treatment' => ['chemo']],
        ['action' => 'onc_temp', 'temp' => '37.8'], ['action' => 'onc_event', 'kind' => 'symptom', 'severity' => '2', 'symptoms' => ['shivery', 'tired']]],
    'bowel' => [['action' => 'bowel_profile', 'conditions' => ['uc', 'coeliac'], 'stoma' => 'ileostomy', 'helpline' => '0118 000 0000'],
        ['action' => 'bowel_event', 'kind' => 'day', 'stools' => '8', 'pain' => '2', 'flags' => ['blood', 'high_output', 'fever']],
        ['action' => 'bowel_event', 'kind' => 'day', 'date' => $ago(1), 'stools' => '7', 'pain' => '1', 'flags' => ['blood', 'high_output']]],
    'bone' => [['action' => 'bone_profile', 'started' => $ago(2000), 't_score' => '-2.7', 'dentist' => '1', 'fractures' => 'Wrist, 2019']],
    'sexual_health' => [['action' => 'sh_profile', 'prep' => 'event', 'vaccines' => ['hep_b', 'mpox']]],
    'later_life' => [['action' => 'll_profile', 'respect' => 'have', 'lpa_health' => 'registered', 'alarm' => '1'],
        ['action' => 'll_event', 'kind' => 'fall', 'where' => 'stairs', 'injured' => '1', 'cause' => ['trip']], ['action' => 'll_event', 'kind' => 'memory', 'what' => ['recent', 'noticed']]],
    'parkinsons' => [['action' => 'pd_profile', 'nurse_phone' => '0300 000 0001', 'device' => 'none', 'card' => '1'],
        ['action' => 'pd_event', 'kind' => 'state', 'state' => 'off', 'symptoms' => ['freezing', 'tremor']]],
    'transplant' => [['action' => 'tx_profile', 'organ' => 'kidney', 'unit_phone' => '0300 000 0002', 'level_time' => '12h', 'brand' => 'Adoport'],
        ['action' => 'tx_event', 'kind' => 'symptom', 'signs' => ['fever', 'tender'], 'temp' => '38.4']],
    'arthritis' => [['action' => 'ra_profile', 'condition' => 'ra', 'mtx_day' => '1', 'advice_line' => '0300 000 0003'],
        ['action' => 'ra_event', 'kind' => 'flare', 'tender' => '6', 'swollen' => '3', 'stiff' => '45', 'pain' => '5', 'flare' => '1']],
    'hiv' => [['action' => 'hiv_profile', 'clinic' => 'Smoke clinic', 'injections' => '1'], ['action' => 'hiv_event', 'kind' => 'missed', 'why' => 'forgot']],
    'sickle_cell' => [['action' => 'scd_profile', 'type' => 'ss', 'care_plan' => '1', 'pain_plan' => 'Morphine within 30 minutes'],
        ['action' => 'scd_event', 'kind' => 'crisis', 'pain' => '8', 'where' => ['back', 'legs'], 'treated' => 'home', 'triggers' => ['cold'], 'fever' => '1']],
    'ms' => [['action' => 'ms_profile', 'type' => 'rrms', 'dmt' => 'Ocrevus', 'next_mri' => $ago(10)],
        ['action' => 'ms_event', 'kind' => 'relapse', 'symptoms' => ['vision'], 'impact' => 'moderate', 'over24' => '1'],
        ['action' => 'ms_event', 'kind' => 'day', 'fatigue' => '7', 'urgency' => 'some', 'night' => '2']],
    'stroke' => [['action' => 'stroke_profile', 'date' => $ago(20), 'type' => 'ischaemic', 'af' => '1', 'goals' => 'Walk to the shop'],
        ['action' => 'stroke_event', 'kind' => 'progress', 'goal' => 'Walk to the shop', 'progress' => 'better', 'minutes' => '20']],
    'dementia' => [['action' => 'dem_profile', 'call_me' => 'Jean', 'about' => 'Was a teacher', 'herbert' => '1'],
        ['action' => 'dem_event', 'kind' => 'behaviour', 'what' => ['confused', 'sundowning'], 'trigger' => ['toilet'], 'sudden' => '1'],
        ['action' => 'dem_event', 'kind' => 'sleep', 'hours' => '5', 'woke' => '3']],
    'fatigue' => [['action' => 'mecfs_profile', 'condition' => 'mecfs', 'resting_hr' => '70'], ['action' => 'mecfs_event', 'kind' => 'day', 'activity' => 'more', 'symptoms' => '6', 'pem' => '1']],
    'pain' => [['action' => 'pain_profile', 'condition' => 'fibromyalgia', 'sites' => ['lower_back'], 'plan' => 'Heat pad and pacing'],
        ['action' => 'pain_event', 'kind' => 'pain', 'score' => '7', 'sites' => ['lower_back', 'hips'], 'triggers' => ['sleep'], 'flare' => '1']],
    'gout' => [['action' => 'gout_profile', 'target' => '300', 'tophi' => '1'], ['action' => 'gout_event', 'kind' => 'flare', 'joints' => ['big_toe'], 'pain' => '9', 'treated' => 'colchicine', 'days' => '4']],
    'endo_pcos' => [['action' => 'endo_profile', 'conditions' => ['endo', 'pcos'], 'trying' => '1'],
        ['action' => 'endo_event', 'kind' => 'day', 'pain' => '6', 'bleeding' => 'heavy', 'symptoms' => ['pelvic', 'period']]],
    'fertility' => [['action' => 'ivf_profile', 'treatment' => 'ivf', 'clinic_phone' => '0300 000 0004', 'cycle_start' => $ago(12), 'transfer' => $ago(3), 'test_date' => date('Y-m-d', time() + 6 * 86400)],
        ['action' => 'ivf_event', 'kind' => 'injection', 'medicine' => 'Menopur', 'dose' => '150 IU', 'site' => 'tummy_l'],
        ['action' => 'ivf_event', 'kind' => 'scan', 'follicles' => '12', 'lead' => '18.5', 'lining' => '9.2'],
        ['action' => 'ivf_event', 'kind' => 'symptom', 'signs' => ['bloated', 'pain']]],
    'prostate' => [['action' => 'prost_profile', 'conditions' => ['bph'], 'psa_every' => '6'],
        ['action' => 'prost_event', 'kind' => 'ipss', 'q1' => '2', 'q2' => '3', 'q3' => '1', 'q4' => '2', 'q5' => '3', 'q6' => '1', 'q7' => '2', 'qol' => '3']],
    'liver' => [['action' => 'liver_profile', 'conditions' => ['cirrhosis'], 'fibroscan_kpa' => '14.2', 'fibroscan_on' => $ago(100), 'varices' => '1'],
        ['action' => 'liver_event', 'kind' => 'day', 'stools' => '1', 'confusion' => 'slight', 'swelling' => '1']],
    'bladder' => [['action' => 'bladder_profile', 'problems' => ['urge', 'night'], 'catheter' => 'none'],
        ['action' => 'bladder_event', 'kind' => 'wee', 'ml' => '250', 'urgency' => '2', 'leak' => 'drops'], ['action' => 'bladder_event', 'kind' => 'drink', 'ml' => '300', 'type' => 'tea_coffee']],
    'lymphoedema' => [['action' => 'lymph_profile', 'limb' => 'arm_l', 'cause' => 'cancer', 'garment_on' => $ago(220), 'rescue_pack' => '1'],
        ['action' => 'lymph_event', 'kind' => 'measure', 'a1' => '18', 'a2' => '24', 'a3' => '28', 'a4' => '31', 'u1' => '16', 'u2' => '22', 'u3' => '26', 'u4' => '29'],
        ['action' => 'lymph_event', 'kind' => 'cellulitis', 'signs' => ['red', 'hot']]],
    'surgery' => [['action' => 'surg_profile', 'operation' => 'Knee replacement', 'date' => $ago(5), 'ward_phone' => '0300 000 0005', 'ready' => ['preop', 'meds'], 'fit_note_to' => date('Y-m-d', time() + 3 * 86400)],
        ['action' => 'surg_event', 'kind' => 'wound', 'signs' => ['red'], 'temp' => '37.2'], ['action' => 'surg_event', 'kind' => 'day', 'pain' => '4', 'walking' => '15', 'eating' => 'less', 'bowels' => '1']],
    'travel_health' => [['action' => 'trav_profile', 'ghic_expiry' => $ago(10), 'insurer' => 'Smoke Insurance']],
    'child' => [['action' => 'child_save', 'name' => 'Ava', 'dob' => $ago(400), 'allergies' => 'Peanuts', 'school_plan' => 'Allergy plan with the nursery'],
        ['action' => 'child_event', 'kind' => 'fever', 'who' => 'Ava', 'temp' => '38.6', 'medicine' => 'paracetamol', 'dose' => '5 ml'],
        ['action' => 'child_event', 'kind' => 'fever', 'who' => 'Ava', 'temp' => '38.9', 'medicine' => 'paracetamol', 'dose' => '5 ml'],
        ['action' => 'child_event', 'kind' => 'growth', 'who' => 'Ava', 'weight' => '10.2', 'height' => '76']],
];
foreach ($conditionForms as $area => $forms) {
    $page = http('GET', "/care.php?area=$area", null, $jar);
    foreach ($forms as $form) {
        $label = $form['action'] . (isset($form['kind']) ? " ({$form['kind']})" : '');
        expect_redirect(http('POST', "/care.php?area=$area", ['csrf' => csrf($page)] + $form, $jar), "care.php?area=$area", "$area: $label saves");
    }
    $page = http('GET', "/care.php?area=$area", null, $jar);
    expect_page($page, "the $area page, with data");
    if (preg_match('/name="action" value="(\w+_event_delete)"><input type="hidden" name="kind" value="(\w+)"><input type="hidden" name="event_id" value="(\d+)"/', $page['body'], $m)) {
        expect_redirect(http('POST', "/care.php?area=$area", ['csrf' => csrf($page), 'action' => $m[1], 'kind' => $m[2], 'event_id' => $m[3]], $jar), "care.php?area=$area", "$area: a diary entry can be deleted");
    }
}
check(str_contains(http('GET', '/care.php?area=epilepsy', null, $jar)['body'], 'Buccolam 10 mg'), 'condition settings are saved and shown');
foreach (['/emergency_card.php?kind=seizure', '/emergency_card.php?kind=steroid', '/care_summary.php?area=epilepsy', '/account_export.php'] as $path) {
    expect_page(http('GET', $path, null, $jar), "$path, with data");
}

// Diary entries: change one, "Same again", the clinician summary and the CSV download, for every area.
foreach (array_keys($conditionForms) as $area) {
    $page = http('GET', "/care.php?area=$area", null, $jar);
    if (preg_match('/name="action" value="(\w+_event_update)"><input type="hidden" name="event_id" value="(\d+)">/', $page['body'], $m)) {
        expect_redirect(http('POST', "/care.php?area=$area", ['csrf' => csrf($page), 'action' => $m[1], 'event_id' => $m[2], 'date' => $ago(2), 'time' => '08:15', 'notes' => 'Changed'], $jar),
            "care.php?area=$area", "$area: a diary entry can be changed");
    }
    if (preg_match('/name="action" value="(\w+_event_repeat)"><input type="hidden" name="event_id" value="(\d+)">/', $page['body'], $m)) {
        expect_redirect(http('POST', "/care.php?area=$area", ['csrf' => csrf($page), 'action' => $m[1], 'event_id' => $m[2]], $jar), "care.php?area=$area", "$area: same again");
    }
    foreach ([3, 24] as $months) {
        expect_page(http('GET', "/condition_summary.php?area=$area&months=$months", null, $jar), "$area: clinician summary ($months months)");
    }
    if (!in_array($area, ['bone', 'sexual_health', 'travel_health'], true)) {
        $csv = http('GET', "/condition_export.php?area=$area", null, $jar);
        check($csv['status'] === 200 && str_starts_with($csv['type'], 'text/csv') && page_problem($csv) === null && str_contains($csv['body'], 'Date,Time,Entry'), "$area: diary CSV", snippet($csv['body']));
    }
}
check(str_contains(http('GET', '/care.php?area=epilepsy', null, $jar)['body'], 'Changed'), 'a changed diary entry shows its new note');

// The newer areas: warnings worked out from what was logged, and their own forms.
$page = http('GET', '/care.php?area=child', null, $jar);
check(str_contains($page['body'], 'Ava') && str_contains($page['body'], 'of 4 paracetamol doses'), 'a child is listed with paracetamol doses counted', snippet($page['body']));
check(str_contains($page['body'], 'MMRV (1st dose)') || str_contains($page['body'], 'MMR (1st dose)'), 'their immunisations are worked out from the date of birth');
if (preg_match('/name="action" value="child_vaccine"><input type="hidden" name="child_id" value="(\w+)"><input type="hidden" name="vaccine" value="(\w+)"><input type="hidden" name="given" value="1"/', $page['body'], $m)) {
    expect_redirect(http('POST', '/care.php?area=child', ['csrf' => csrf($page), 'action' => 'child_vaccine', 'child_id' => $m[1], 'vaccine' => $m[2], 'given' => '1'], $jar), 'care.php?area=child', 'an immunisation can be ticked as given');
    check(str_contains(http('GET', '/care.php?area=child', null, $jar)['body'], 'value="' . $m[2] . '"><input type="hidden" name="given" value="0"'), 'and it shows as given');
} else {
    check(false, 'the immunisation list has Given buttons', snippet($page['body']));
}
check(str_contains(http('GET', '/care.php?area=travel_health', null, $jar)['body'], 'expired'), 'travel health warns about an expired GHIC');
check(str_contains(http('GET', '/care.php?area=ms', null, $jar)['body'], 'Your next MRI was due'), 'MS warns about an overdue MRI');
check(str_contains(http('GET', '/care.php?area=fertility', null, $jar)['body'], 'Two-week wait'), 'fertility shows the two-week wait');
expect_redirect(http('POST', '/care.php?area=travel_health', ['csrf' => csrf($page), 'action' => 'trav_trip', 'plan_id' => '0', 'country' => 'Nowhere'], $jar), 'care.php?area=travel_health', 'a trip that isn\'t yours is ignored');
// Time-critical: a Parkinson's medicine, marked on its own form, and listed as time-critical.
$page = http('GET', '/medication_edit.php', null, $jar);
expect_redirect(http('POST', '/medication_edit.php', ['csrf' => csrf($page), 'name' => 'Co-careldopa', 'strength' => '25mg/100mg', 'form' => 'tablet', 'dose_unit' => 'tablet', 'colour' => 'blue',
    'as_needed' => '1', 'prn_dose_amount' => '1', 'start_date' => date('Y-m-d'), 'low_stock_days' => '7', 'supply_type' => 'nhs', 'course' => 'ongoing', 'time_critical' => '1'], $jar), 'medications.php', 'a time-critical medicine saves');
$page = http('GET', '/care.php?area=parkinsons', null, $jar);
check(str_contains($page['body'], 'Co-careldopa') && str_contains($page['body'], 'time-critical'), "Parkinson's lists it as time-critical", snippet($page['body']));
// HIV and fertility stay private on a new share unless unticked.
$page = http('GET', '/sharing.php', null, $jar);
check((bool) preg_match('/name="care_hidden\[\]" value="hiv" checked/', $page['body']), 'HIV is private by default on a new share');

// Importing a seizure diary from another app (its own column names and older seizure type names).
$csvFile = "$tmp/seizures.csv";
file_put_contents($csvFile, "Date,Time,Seizure Type,Duration,Triggers,Comments\n" . $ago(40) . ",07:30,Complex partial,1:30,Not enough sleep,After a late night\n"
    . date('d/m/Y', time() - 50 * 86400) . ",22:10,Grand mal,95 seconds,,\nnot a date,,,,,\n");
$page = http('GET', '/care.php?area=epilepsy', null, $jar);
expect_redirect(http('POST', '/condition_export.php?area=epilepsy', ['csrf' => csrf($page), 'file' => new CURLFile($csvFile, 'text/csv', 'seizures.csv')], $jar),
    'care.php?area=epilepsy', 'a seizure diary CSV imports');
$page = http('GET', '/care.php?area=epilepsy', null, $jar);
check(str_contains($page['body'], 'After a late night') && str_contains($page['body'], 'focal, impaired awareness'), 'imported seizures are in the diary, with their types matched');
$seen = substr_count($page['body'], 'After a late night'); // the entry, and its "Change details" form
expect_redirect(http('POST', '/condition_export.php?area=epilepsy', ['csrf' => csrf($page), 'file' => new CURLFile($csvFile, 'text/csv', 'seizures.csv')], $jar),
    'care.php?area=epilepsy', 'importing the same file again');
check(substr_count(http('GET', '/care.php?area=epilepsy', null, $jar)['body'], 'After a late night') === $seen, 'skips entries already in the diary');

// Today: the quick log (an entry logged from Today goes back to Today), sick-day mode, snoozing a check, and switching a category on.
$page = http('GET', '/index.php', null, $jar);
expect_page($page, 'Today, with the quick log and alerts');
check(str_contains($page['body'], 'id="quick-log"'), 'Today has the quick log');
check(str_contains($page['body'], 'id="risks"'), 'Today shows the alerts (a temperature of 37.8°C during chemotherapy)');
expect_redirect(http('POST', '/care.php?area=quit', ['csrf' => csrf($page), 'action' => 'quit_event', 'kind' => 'drink', 'drink' => 'pint', 'count' => '1', 'return' => 'index.php#quick-log'], $jar),
    'index.php', 'logging from Today goes back to Today');
expect_redirect(http('POST', '/care.php?area=heart', ['csrf' => csrf($page), 'action' => 'hf_weight', 'kg' => '66.9', 'return' => 'index.php#quick-log'], $jar), 'index.php', 'a morning weight from Today');
expect_redirect(http('POST', '/care.php', ['csrf' => csrf($page), 'action' => 'sick_on', 'return' => 'index.php#sick-day'], $jar), 'index.php', 'sick-day mode on');
$page = http('GET', '/index.php', null, $jar);
expect_page($page, 'Today, in sick-day mode');
check(str_contains($page['body'], 'id="sick-day"'), 'Today shows the sick-day rules');
expect_redirect(http('POST', '/care.php', ['csrf' => csrf($page), 'action' => 'sick_off', 'return' => 'index.php'], $jar), 'index.php', 'sick-day mode off');
if (preg_match('/name="action" value="check_snooze"><input type="hidden" name="check_id" value="(\d+)">/', $page['body'], $m)) {
    expect_redirect(http('POST', '/care.php', ['csrf' => csrf($page), 'action' => 'check_snooze', 'check_id' => $m[1], 'days' => '3', 'return' => 'index.php#coming-up'], $jar), 'index.php', 'a check can be snoozed');
    check(!str_contains(http('GET', '/index.php', null, $jar)['body'], 'name="check_id" value="' . $m[1] . '"><input type="hidden" name="return" value="index.php#coming-up">'), 'and is off Today until then');
}
expect_redirect(http('POST', '/care.php', ['csrf' => csrf($page), 'action' => 'area_on', 'area' => 'epilepsy'], $jar), 'care.php?area=epilepsy', 'a category can be switched on from Care');
expect_page(http('GET', '/care.php', null, $jar), 'the Care overview, with suggestions');
expect_page(http('GET', '/care.php?area=prescriptions', null, $jar), 'Prescriptions');
expect_page(http('GET', '/medication_edit.php?preset=glp_mounjaro', null, $jar), 'adding Mounjaro as a weekly medicine');

// Undo instead of "are you sure?": delete a diary entry, then put it back.
$page = http('GET', '/care.php?area=later_life', null, $jar);
if (preg_match('/name="action" value="(ll_event_delete)"><input type="hidden" name="kind" value="(\w+)"><input type="hidden" name="event_id" value="(\d+)"/', $page['body'], $m)) {
    $before = substr_count($page['body'], '_event_delete"');
    expect_redirect(http('POST', '/care.php?area=later_life', ['csrf' => csrf($page), 'action' => $m[1], 'kind' => $m[2], 'event_id' => $m[3]], $jar), 'care.php?area=later_life', 'a diary entry is deleted without asking');
    $page = http('GET', '/care.php?area=later_life', null, $jar);
    check(preg_match('/undo-row.*?name="id" value="(\d+)"/s', $page['body'], $u) === 1, 'the next page offers Undo');
    if (isset($u[1])) {
        expect_redirect(http('POST', '/undo.php', ['csrf' => csrf($page), 'id' => $u[1], 'return' => 'care.php?area=later_life'], $jar), 'care.php?area=later_life', 'Undo');
        check(substr_count(http('GET', '/care.php?area=later_life', null, $jar)['body'], '_event_delete"') === $before, 'the entry is back');
    }
}

// Handover notes, emergency contacts, search and the year planner.
$page = http('GET', '/index.php', null, $jar);
expect_redirect(http('POST', '/handover.php', ['csrf' => csrf($page), 'action' => 'add', 'body' => 'Gave the 2pm tablets; dressing changed.'], $jar), 'index.php', 'a handover note');
$page = http('GET', '/index.php', null, $jar);
check(str_contains($page['body'], 'Gave the 2pm tablets'), 'the handover note is on Today');
if (preg_match('/name="action" value="delete"><input type="hidden" name="id" value="(\d+)">/', $page['body'], $m)) {
    expect_redirect(http('POST', '/handover.php', ['csrf' => csrf($page), 'action' => 'delete', 'id' => $m[1]], $jar), 'index.php', 'a handover note can be deleted');
}
// Switched off in the health profile: no card on Today, and no new notes; then back on.
$handoverProfile = fn (string $on) => ['csrf' => csrf(http('GET', '/account.php', null, $jar)), 'action' => 'health_profile', 'date_of_birth' => '1960-06-15', 'sex' => 'male',
    'screening' => ['lung'], 'care_areas' => $seed['areas'], 'mind_enabled' => '1', 'handover_enabled' => $on];
expect_redirect(http('POST', '/account.php', $handoverProfile('0'), $jar), 'account.php', 'handover notes can be switched off');
$page = http('GET', '/index.php', null, $jar);
check(!str_contains($page['body'], 'id="handover"'), 'with handover notes off, Today has no Handover card');
http('POST', '/handover.php', ['csrf' => csrf($page), 'action' => 'add', 'body' => 'Should not be saved'], $jar);
check(str_contains(html_entity_decode(http('GET', '/index.php', null, $jar)['body']), 'Handover notes are switched off'), 'and no note can be added');
expect_redirect(http('POST', '/account.php', $handoverProfile('1'), $jar), 'account.php', 'handover notes can be switched back on');
$page = http('GET', '/contacts.php', null, $jar);
expect_page($page, 'Emergency contacts');
expect_redirect(http('POST', '/contacts.php', ['csrf' => csrf($page), 'action' => 'save', 'name' => 'Rosa Whitcombe', 'relationship' => 'daughter', 'phone' => '07700 900123', 'roles' => ['ice', 'attorney']], $jar),
    'contacts.php', 'an emergency contact');
expect_redirect(http('POST', '/contacts.php', ['csrf' => csrf($page), 'action' => 'save', 'name' => 'Sam Okafor', 'phone' => '07700 900456', 'roles' => ['carer']], $jar), 'contacts.php', 'a second contact');
$page = http('GET', '/contacts.php', null, $jar);
if (preg_match_all('/name="action" value="up"><input type="hidden" name="id" value="(\d+)">/', $page['body'], $m) && $m[1]) {
    expect_redirect(http('POST', '/contacts.php', ['csrf' => csrf($page), 'action' => 'up', 'id' => end($m[1])], $jar), 'contacts.php', 'contacts can be reordered');
}
foreach (['/emergency_card.php?kind=seizure', '/emergency_card.php?kind=steroid', '/allergy_card.php'] as $path) {
    $r = http('GET', $path, null, $jar);
    expect_page($r, "$path, with emergency contacts");
    check(str_contains($r['body'], 'Rosa Whitcombe'), "$path shows the emergency contact");
}
check(str_contains(http('GET', '/care.php?area=later_life', null, $jar)['body'], 'Rosa Whitcombe'), 'Later life lists the attorney');
foreach (['Buccolam', 'Rosa', 'a', 'zzzz-nothing', '%_'] as $q) {
    expect_page(http('GET', '/search.php?q=' . urlencode($q), null, $jar), "search for \"$q\"");
}
check(str_contains(http('GET', '/search.php?q=Buccolam', null, $jar)['body'], 'Buccolam'), 'search finds a Care setting or medicine');
expect_page(http('GET', '/planner.php', null, $jar), 'the year planner');
expect_page(http('GET', '/sharing.php', null, $jar), 'Sharing, with the quick lengths');

// Combinations checked before saving a medicine (the demo takes lamotrigine, levothyroxine and insulin).
$check = http('GET', '/medication_edit.php?check=1&name=' . urlencode('Microgynon 30'), null, $jar);
check($check['status'] === 200 && str_contains((string) json_encode(json_decode($check['body'], true)), 'lamotrigine'), 'the live check flags lamotrigine with the combined pill', snippet($check['body']));
$check = http('GET', '/medication_edit.php?check=1&name=Ozempic', null, $jar);
check(str_contains($check['body'], 'hypos'), 'the live check flags a GLP-1 with insulin', snippet($check['body']));
$check = http('GET', '/medication_edit.php?check=1&name=Paracetamol', null, $jar);
check(json_decode($check['body'], true) === ['warnings' => []], 'the live check is quiet for paracetamol', snippet($check['body']));
$page = http('GET', '/medication_edit.php', null, $jar);
$adcal = ['csrf' => csrf($page), 'name' => 'Adcal-D3', 'form' => 'tablet', 'dose_unit' => 'tablet', 'colour' => 'grey', 'as_needed' => '1', 'prn_dose_amount' => '1',
    'start_date' => date('Y-m-d'), 'low_stock_days' => '7', 'supply_type' => 'nhs', 'course' => 'ongoing'];
$held = http('POST', '/medication_edit.php', $adcal, $jar);
check($held['status'] === 200 && str_contains($held['body'], 'Before you save') && preg_match('/name="interactions_ok" value="(\w+)"/', $held['body'], $okSig), 'a combination is shown before saving, not saved yet', snippet($held['body']));
if (!empty($okSig)) {
    expect_redirect(http('POST', '/medication_edit.php', ['csrf' => csrf($held), 'interactions_ok' => $okSig[1]] + $adcal, $jar), 'medications.php', 'Save anyway saves it');
}

// The dose change planner, on the demo's lamotrigine (100mg tablets).
$meds = http('GET', '/medications.php', null, $jar)['body'];
$lamoId = null;
if (preg_match_all('/id="med-(\d+)"/', $meds, $mm, PREG_OFFSET_CAPTURE)) {
    foreach ($mm[1] as [$mid, $pos]) {
        if (str_contains(substr($meds, $pos, 600), 'Lamotrigine')) {
            $lamoId = (int) $mid;
            break;
        }
    }
}
check($lamoId !== null, 'found lamotrigine on Meds');
if ($lamoId) {
    $page = http('GET', "/dose_plan.php?id=$lamoId", null, $jar);
    expect_page($page, 'the dose change planner');
    $plan = http('POST', "/dose_plan.php?id=$lamoId", ['csrf' => csrf($page), 'action' => 'read', 'text' => 'up 25 mg every 2 weeks to 300 mg', 'times' => ['08:00', '20:00']], $jar);
    check(str_contains($plan['body'], 'half tablets'), 'a step that does not split into half tablets is refused', snippet($plan['body']));
    $plan = http('POST', "/dose_plan.php?id=$lamoId", ['csrf' => csrf($page), 'action' => 'read', 'text' => 'from 150mg, increase by 50 mg every fortnight until 300mg', 'times' => ['08:00', '20:00']], $jar);
    check(str_contains($plan['body'], 'Save this plan') && substr_count($plan['body'], '<tr><td>') === 4, 'the planner lists the steps (150, 200, 250, 300 mg)', snippet($plan['body']));
    expect_redirect(http('POST', "/dose_plan.php?id=$lamoId", ['csrf' => csrf($plan), 'action' => 'save', 'start' => '150', 'step' => '50', 'every' => '2', 'every_unit' => 'weeks',
        'target' => '300', 'from' => date('Y-m-d', time() + 86400), 'times' => ['08:00', '20:00']], $jar), 'medications.php', 'saving a dose plan');
    check(str_contains(http('GET', "/medication_history.php?id=$lamoId", null, $jar)['body'], 'Dose plan'), 'the dose plan is in the medicine history');
    $taper = http('POST', "/dose_plan.php?id=$lamoId", ['csrf' => csrf($plan), 'action' => 'preview', 'start' => '100', 'step' => '50', 'every' => '7', 'every_unit' => 'days',
        'target' => '0', 'from' => date('Y-m-d', time() + 86400), 'times' => ['20:00']], $jar);
    check(str_contains($taper['body'], 'Stop'), 'a taper to 0 ends with Stop', snippet($taper['body']));
}

// What's new: once it's been shown, Today stops showing it (the crawl may already have shown it); every version is on the change log.
$log = http('GET', '/whats_new.php', null, $jar);
expect_page($log, 'the change log');
check(str_contains($log['body'], '<h1>Change log</h1>') && str_contains($log['body'], '<h2>Version '), 'the change log lists the versions');
$today = http('GET', '/index.php', null, $jar);
check(!str_contains($today['body'], 'data-auto-open'), "what's new stops opening by itself once it's been seen");
check(!str_contains($today['body'], 'id="whats-new"'), 'no change log popup once it has been shown');
check(str_contains($today['body'], 'Scheduled doses'), 'Today still lists the scheduled doses');

// Restarting a stopped medicine brings back its dose times.
$medsPage = http('GET', '/medications.php', null, $jar);
$levoId = null;
if (preg_match_all('/id="med-(\d+)"/', $medsPage['body'], $mm, PREG_OFFSET_CAPTURE)) {
    foreach ($mm[1] as [$mid, $pos]) {
        if (str_contains(substr($medsPage['body'], $pos, 600), 'Levothyroxine')) {
            $levoId = (int) $mid;
            break;
        }
    }
}
if ($levoId) {
    expect_redirect(http('POST', '/medications.php', ['csrf' => csrf($medsPage), 'id' => $levoId, 'action' => 'archive'], $jar), 'medications.php', 'stopping a medicine');
    expect_redirect(http('POST', '/medications.php', ['csrf' => csrf($medsPage), 'id' => $levoId, 'action' => 'restore'], $jar), 'medications.php', 'restarting it');
    $after = http('GET', '/medications.php', null, $jar)['body'];
    check(str_contains($after, 'restarted:') && preg_match('/id="med-' . $levoId . '"/', $after), 'the restarted medicine is back, with its dose times', snippet($after));
} else {
    check(false, 'found levothyroxine on Meds');
}

// "Say it".
$say = fn (string $q) => http('GET', '/say.php?q=' . urlencode($q), null, $jar);
foreach (['weight 84.2' => ['Weight', '84.2'], 'bp 132 over 84 pulse 70' => ['Systolic: 132', 'Pulse: 70'], 'seizure 2 minutes asleep' => ['How long: 2 minutes', 'While asleep'],
          'took lamotrigine' => ['Lamotrigine'], 'glucose six point four' => ['Blood glucose', '6.4'], 'temp 37.9 at 7am' => ['37.9', 'at 07:00']] as $q => $wants) {
    $r = $say($q);
    expect_page($r, "say it: \"$q\"");
    foreach ($wants as $want) {
        check(str_contains(html_entity_decode($r['body']), $want), "say it: \"$q\" shows $want", snippet($r['body']));
    }
}
check(str_contains(html_entity_decode($say('purple monkey dishwasher')['body']), "couldn't work out"), 'say it: nonsense is not guessed');
$r = $say('seizure 2 minutes asleep');
if (preg_match('/<form method="post" action="[^"]*care[^"]*"[^>]*>(.*?)<\/form>/s', $r['body'], $form) && preg_match_all('/name="([^"]+)" value="([^"]*)"/', $form[1], $hidden, PREG_SET_ORDER)) {
    $fields = [];
    foreach ($hidden as [, $n, $v]) {
        $fields[html_entity_decode($n)] = html_entity_decode($v);
    }
    expect_redirect(http('POST', '/care.php?area=epilepsy', $fields, $jar), 'say.php', 'say it: saving the seizure');
} else {
    check(false, 'say it: the seizure has a Save form', snippet($r['body']));
}
check(str_contains(http('GET', '/index.php', null, $jar)['body'], 'name="q"'), 'Today has the say it box');

// Taken / Skip from a notification: a bad token is refused, as JSON.
$r = http('POST', '/push_action.php', ['action' => 'take', 'token' => 'nope.nope'], $jar);
check($r['status'] === 403 && (json_decode($r['body'], true)['open'] ?? null) === true, 'a notification action with a bad token is refused', snippet($r['body']));

// The repeat prescription calendar.
$repeats = http('GET', '/repeats.php', null, $jar);
expect_page($repeats, 'repeat prescriptions');
foreach ([28, 56, 84, 5] as $cycle) {
    expect_page(http('GET', "/repeats.php?cycle=$cycle", null, $jar), "repeat prescriptions every $cycle days");
}
if (preg_match_all('/name="med\[\]" value="(\d+)"/', $repeats['body'], $m)) {
    expect_redirect(http('POST', '/repeats.php', ['csrf' => csrf($repeats), 'action' => 'order_all', 'med' => [$m[1][0]]], $jar), 'repeats.php', 'marking repeats as ordered');
    check(str_contains(http('GET', '/repeats.php', null, $jar)['body'], 'Ordered, waiting to collect'), 'an ordered repeat moves to waiting');
}

// Quiet hours and the weekly review.
$page = http('GET', '/account.php', null, $jar);
expect_redirect(http('POST', '/account.php', ['csrf' => csrf($page), 'action' => 'push_prefs', 'push_doses' => '1', 'push_care' => '1', 'push_appointments' => '1',
    'weekly_push' => '1', 'quiet' => '1', 'quiet_from' => '22:30', 'quiet_to' => '06:45'], $jar), 'account.php', 'quiet hours save');
$page = http('GET', '/account.php', null, $jar);
check(str_contains($page['body'], 'value="22:30"') && str_contains($page['body'], 'value="06:45"'), 'quiet hours are shown as saved');
expect_redirect(http('POST', '/account.php', ['csrf' => csrf($page), 'action' => 'push_prefs', 'push_doses' => '1', 'quiet' => '1', 'quiet_from' => '07:00', 'quiet_to' => '07:00'], $jar),
    'account.php', 'quiet hours with the same two times');
check(str_contains(http('GET', '/account.php', null, $jar)['body'], 'need two different times'), 'the same two times turn quiet hours off, and say so');
expect_redirect(http('POST', '/account.php', ['csrf' => csrf($page), 'action' => 'email_prefs', 'weekly_email' => '1'], $jar), 'account.php', 'weekly review email setting saves');
$weekly = http('GET', '/weekly.php', null, $jar);
expect_page($weekly, 'the weekly review');
check(str_contains($weekly['body'], 'Your week') && str_contains($weekly['body'], 'Doses'), 'the weekly review shows doses', snippet($weekly['body']));
expect_page(http('GET', '/weekly.php?to=' . date('Y-m-d', time() - 14 * 86400), null, $jar), 'an earlier week');
expect_page(http('GET', '/weekly.php?to=nonsense', null, $jar), 'the weekly review with a bad date');
$out = [];
exec(escapeshellarg(PHP_BINARY) . ' -d error_reporting=-1 -d display_errors=1 ' . escapeshellarg("$tmp/tests/smoke.php") . ' --unit ' . SMOKE_USER . ' 2>&1', $out, $code);
check($code === 0 && !preg_match(SMOKE_PHP_ERROR, implode("\n", $out)), 'quiet hours and weekly review checks', implode("\n", $out));

$page = http('GET', '/index.php', null, $jar);
expect_page($page, 'Today');
expect_redirect(http('POST', '/logout.php', ['csrf' => csrf($page)], $jar), 'login.php', 'signing out');
expect_redirect(http('GET', '/index.php', null, $jar), 'login.php', 'signed out, Today asks you to sign in');
$page = http('GET', '/login.php', null, $jar);
expect_page($page, 'the sign-in page');
$wrong = http('POST', '/login.php', ['csrf' => csrf($page), 'username' => SMOKE_USER, 'password' => 'not-the-password'], $jar);
check($wrong['status'] === 200 && page_problem($wrong) === null && str_contains($wrong['body'], 'flash-error'), 'a wrong password is turned away', "HTTP {$wrong['status']}");
$page = http('GET', '/login.php', null, $jar);
expect_redirect(http('POST', '/login.php', ['csrf' => csrf($page), 'username' => SMOKE_USER, 'password' => SMOKE_PASSWORD], $jar), 'index.php', 'signing in');
expect_page(http('GET', '/index.php', null, $jar), 'Today, signed in again');

// --- 5. Nothing private without signing in -------------------------------------------------------
step('Signed out');
$stranger = "$tmp/stranger.txt";
foreach ($protected as $name) {
    if (in_array($name, SMOKE_SKIP, true)) {
        continue;
    }
    $r = http('GET', "/$name", null, $stranger);
    check($r['status'] >= 300 && $r['status'] < 400 && str_contains((string) $r['location'], 'login.php'), "$name asks a stranger to sign in", "HTTP {$r['status']} " . ($r['location'] ?? ''));
}
foreach (['/calendar.php?token=nope', '/health_sync.php?token=nope', '/cron.php?token=nope'] as $path) {
    $r = http('GET', $path, null, $stranger);
    check($r['status'] >= 400 && $r['status'] < 500, "$path turns away a wrong token", "HTTP {$r['status']}");
}

// --- 6. Scheduled tasks --------------------------------------------------------------------------
step('Scheduled tasks');
$out = [];
exec(escapeshellarg(PHP_BINARY) . ' -d error_reporting=-1 -d display_errors=1 ' . escapeshellarg("$tmp/bin/cron.php") . ' 2>&1', $out, $code);
check($code === 0 && !preg_match(SMOKE_PHP_ERROR, implode("\n", $out)), 'bin/cron.php runs cleanly', implode("\n", $out));

finish();

// =================================================================================================

function finish(): never
{
    global $failures, $requests, $errorLog, $tmp;
    step("PHP's error log");
    $log = (string) @file_get_contents($errorLog) . "\n" . (string) @file_get_contents("$tmp/server.log");
    $problems = array_values(array_unique(array_filter(preg_split('/\R/', $log), fn ($l) => preg_match(SMOKE_PHP_ERROR, $l))));
    check(!$problems, 'no PHP errors, warnings or notices', implode("\n", array_slice($problems, 0, 20)));
    global $crawled;
    $summary = "$requests requests, " . ($crawled['html'] ?? 0) . ' HTML pages from ' . ($crawled['pages'] ?? 0) . ' scripts, ' . count($failures) . ' failure' . (count($failures) === 1 ? '' : 's');
    echo "\n$summary.\n";
    if (getenv('GITHUB_ACTIONS')) {
        echo '::' . ($failures ? 'error' : 'notice') . ' title=Smoke test (PHP ' . PHP_VERSION . ')::' . $summary . "\n";
    }
    foreach ($failures as [$what, $detail]) {
        echo "\nFAIL: $what\n" . ($detail !== '' ? '  ' . str_replace("\n", "\n  ", trim($detail)) . "\n" : '');
        if (getenv('GITHUB_ACTIONS')) {
            echo '::error title=' . strtr(mb_substr($what, 0, 100), [',' => ' ', ':' => ' ', "\n" => ' ']) . '::' . strtr(mb_substr($detail !== '' ? $detail : $what, 0, 500), ["\n" => '%0A', '%' => '%25']) . "\n";
        }
    }
    exit($failures ? 1 : 0);
}

function step(string $title): void
{
    echo "\n$title\n";
}

function check(bool $ok, string $what, string $detail = ''): bool
{
    global $failures;
    echo ($ok ? '  ok    ' : '  FAIL  ') . $what . "\n";
    if (!$ok) {
        $failures[] = [$what, mb_substr($detail, 0, 2000)];
    }
    return $ok;
}

/** @return array{status: int, type: string, location: ?string, body: string, url: string} */
function http(string $method, string $path, ?array $post, string $jar): array
{
    global $base, $requests;
    $requests++;
    $ch = curl_init($base . $path);
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_HEADER => true, CURLOPT_FOLLOWLOCATION => false, CURLOPT_TIMEOUT => 60,
        CURLOPT_COOKIEJAR => $jar, CURLOPT_COOKIEFILE => $jar, CURLOPT_CUSTOMREQUEST => $method]);
    if ($post !== null) { // with a file (CURLFile): sent as multipart, flat fields only
        $upload = (bool) array_filter($post, fn ($v) => $v instanceof CURLFile);
        curl_setopt($ch, CURLOPT_POSTFIELDS, $upload ? $post : http_build_query($post));
    }
    $raw = curl_exec($ch);
    if ($raw === false) {
        $error = curl_error($ch);
        return ['status' => 0, 'type' => '', 'location' => null, 'body' => "Request failed: $error", 'url' => $path];
    }
    $headerSize = (int) curl_getinfo($ch, CURLINFO_HEADER_SIZE);
    $headers = substr($raw, 0, $headerSize);
    preg_match('/^location:\s*(\S+)/mi', $headers, $loc);
    return ['status' => (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE), 'type' => strtolower((string) curl_getinfo($ch, CURLINFO_CONTENT_TYPE)),
        'location' => $loc[1] ?? null, 'body' => substr($raw, $headerSize), 'url' => $path];
}

function csrf(array $page): string
{
    return preg_match('/name="csrf" value="([^"]+)"/', $page['body'], $m) ? html_entity_decode($m[1]) : '';
}

/** What's wrong with a response, or null. */
function page_problem(array $r): ?string
{
    if ($r['status'] === 0 || $r['status'] >= 500) {
        return "HTTP {$r['status']}: " . snippet($r['body']);
    }
    if (preg_match(SMOKE_PHP_ERROR, $r['body'], $m)) {
        return 'PHP message on the page: ' . snippet(substr($r['body'], max(0, (int) strpos($r['body'], $m[0]) - 100)));
    }
    if (str_contains($r['body'], '<h1>Something went wrong</h1>')) {
        return 'Error page: ' . snippet($r['body']);
    }
    if ($r['status'] === 200 && str_starts_with($r['type'], 'text/html') && str_contains($r['body'], '<html') && !str_contains($r['body'], '</html>')) {
        return 'The page stops part-way: ' . snippet(substr($r['body'], -400));
    }
    return null;
}

function expect_page(array $r, string $what): void
{
    $problem = page_problem($r) ?? ($r['status'] !== 200 ? "HTTP {$r['status']}" . ($r['location'] ? " to {$r['location']}" : '') : null);
    check($problem === null, $what, (string) $problem);
}

function expect_redirect(array $r, string $to, string $what): void
{
    $problem = page_problem($r);
    $ok = $problem === null && $r['status'] >= 300 && $r['status'] < 400 && str_contains((string) $r['location'], $to);
    check($ok, $what, $problem ?? "HTTP {$r['status']}" . ($r['location'] ? " to {$r['location']}" : '') . " (expected a redirect to $to)");
}

function snippet(string $html): string
{
    $text = trim((string) preg_replace('/\s+/', ' ', strip_tags(preg_replace('#<(script|style)\b.*?</\1>#is', '', $html))));
    return mb_substr($text, 0, 400);
}

/** Open each address, then every same-site link on each page, once. */
function crawl(array $start, string $jar): void
{
    global $requests;
    $queue = array_map(fn ($p) => [$p, null], $start);
    $seen = [];
    $perPage = [];
    $opened = 0;
    $html = 0;
    while ($queue && $requests < SMOKE_MAX_REQUESTS) {
        [$path, $from] = array_shift($queue);
        if (isset($seen[$path])) {
            continue;
        }
        $seen[$path] = true;
        $script = (string) parse_url($path, PHP_URL_PATH);
        if (in_array(basename($script), SMOKE_SKIP, true)) {
            continue;
        }
        if (($perPage[$script] = ($perPage[$script] ?? 0) + 1) > SMOKE_MAX_PER_PAGE && str_contains($path, '?') && $from !== null) {
            continue;
        }
        $r = http('GET', $path, null, $jar);
        $opened++;
        $problem = page_problem($r);
        if ($problem === null && $r['status'] === 404 && $from !== null) {
            $problem = 'Broken link (HTTP 404)';
        }
        if ($problem !== null) {
            check(false, $path . ($from ? " (linked from $from)" : ''), $problem);
            continue;
        }
        if ($r['status'] >= 300 && $r['status'] < 400 && $r['location']) {
            if (($next = local_path($r['location'], $path)) !== null) {
                $queue[] = [$next, $path];
            }
            continue;
        }
        if (!str_starts_with($r['type'], 'text/html')) {
            continue;
        }
        $html++;
        preg_match_all('/\b(?:href|action)="([^"]*)"/i', $r['body'], $m);
        foreach ($m[1] as $href) {
            if (($next = local_path(html_entity_decode($href, ENT_QUOTES | ENT_HTML5), $path)) !== null && !isset($seen[$next])) {
                $queue[] = [$next, $path];
            }
        }
    }
    global $crawled;
    $crawled = ['opened' => $opened, 'pages' => count(array_filter(array_keys($perPage), fn ($p) => str_ends_with($p, '.php'))), 'html' => $html];
    check($requests < SMOKE_MAX_REQUESTS, "$opened pages and files opened, $html of them HTML pages", 'Stopped at the request limit (' . SMOKE_MAX_REQUESTS . ')');
    // A crawl that silently finds nothing would pass too easily. Some starting addresses are downloads or redirects, not
    // pages, but most are pages, and their links lead to many more.
    check($html >= count($start) / 2, 'the crawl reached the pages it started from', "Only $html HTML pages for " . count($start) . ' starting addresses');
}

/** A link as a path on this site ("/care.php?area=eyes"), or null for anything elsewhere or not to open. */
function local_path(string $href, string $current): ?string
{
    global $base;
    $href = trim(explode('#', $href, 2)[0]);
    if ($href === '' || preg_match('#^(mailto|tel|sms|javascript|data|blob):#i', $href)) {
        return null;
    }
    if (preg_match('#^https?://#i', $href)) {
        if (!str_starts_with($href, $base . '/')) {
            return null;
        }
        $href = substr($href, strlen($base));
    } elseif (str_starts_with($href, '//')) {
        return null;
    } elseif (!str_starts_with($href, '/')) {
        $dir = rtrim(dirname((string) parse_url($current, PHP_URL_PATH)), '/');
        $href = ($href[0] === '?' ? (string) parse_url($current, PHP_URL_PATH) : "$dir/") . $href;
    }
    return $href === '/' ? '/index.php' : $href;
}

function free_port(): int
{
    $socket = stream_socket_server('tcp://127.0.0.1:0');
    $port = (int) substr(strrchr((string) stream_socket_get_name($socket, false), ':'), 1);
    fclose($socket);
    return $port;
}

/** Copy Pillbox without git, its settings or its storage. */
function copy_tree(string $from, string $to): void
{
    $skip = ['.git', 'config/config.php', 'config/settings.php', 'storage'];
    mkdir($to, 0700, true);
    $items = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($from, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::SELF_FIRST);
    foreach ($items as $path => $info) {
        $relative = str_replace('\\', '/', substr($path, strlen($from) + 1));
        foreach ($skip as $s) {
            if ($relative === $s || str_starts_with($relative, "$s/")) {
                continue 2;
            }
        }
        $info->isDir() ? @mkdir("$to/$relative", 0700, true) : copy($path, "$to/$relative");
    }
    mkdir("$to/storage", 0700, true);
}

function remove_tree(string $dir): void
{
    if (!is_dir($dir)) {
        return;
    }
    $items = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($items as $path => $info) {
        $info->isDir() && !$info->isLink() ? rmdir($path) : unlink($path);
    }
    rmdir($dir);
}

/** --unit: inside the temporary copy, check quiet hours and the weekly review directly. Prints what failed; returns the exit code. */
function smoke_unit(string $username): int
{
    define('PILLBOX_NO_SESSION', true);
    require __DIR__ . '/../src/bootstrap.php';
    $user = q('SELECT * FROM users WHERE username = ?', [$username])->fetch();
    if (!$user) {
        fwrite(STDERR, "No user $username\n");
        return 1;
    }
    set_current_user($user);
    $bad = [];
    $at = fn (string $local) => new DateTimeImmutable($local, user_tz($user));
    $night = ['quiet_from' => '22:00:00', 'quiet_to' => '07:00:00'] + $user;
    $day = ['quiet_from' => '13:00:00', 'quiet_to' => '15:00:00'] + $user;
    foreach ([[$night, '2026-01-05 23:30', true], [$night, '2026-01-05 03:00', true], [$night, '2026-01-05 07:00', false], [$night, '2026-01-05 21:59', false],
              [$night, '2026-01-05 22:00', true], [$day, '2026-01-05 14:00', true], [$day, '2026-01-05 16:00', false],
              [['quiet_from' => null, 'quiet_to' => null] + $user, '2026-01-05 03:00', false], [['quiet_from' => '07:00:00', 'quiet_to' => '07:00:00'] + $user, '2026-01-05 07:00', false]] as [$u, $time, $want]) {
        if (quiet_hours_now($u, $at($time)->setTimezone(new DateTimeZone('UTC'))) !== $want) {
            $bad[] = 'quiet_hours_now ' . ($u['quiet_from'] ?? 'none') . '-' . ($u['quiet_to'] ?? 'none') . " at $time should be " . ($want ? 'quiet' : 'not quiet');
        }
    }
    if (quiet_hours_text($night) !== '22:00 to 07:00') {
        $bad[] = 'quiet_hours_text: ' . var_export(quiet_hours_text($night), true);
    }
    quiet_hours_doses(['quiet_from' => '00:00:00', 'quiet_to' => '23:59:00', 'quiet_doses' => 0] + $user);
    $today = local_today();
    $review = weekly_review($user, $today);
    foreach (['doses', 'diary', 'coming', 'snoozed', 'appointments'] as $key) {
        if (!is_array($review[$key] ?? null)) {
            $bad[] = "weekly_review has no $key";
        }
    }
    if (!$review['doses']) {
        $bad[] = 'weekly_review: the demo medicines should have doses this week';
    }
    if (weekly_summary_line($review) === '') {
        $bad[] = 'weekly_summary_line is empty';
    }
    weekly_review_lines($review, $today);
    ob_start();
    weekly_review_card($user, $today->modify('next sunday'));
    $card = ob_get_clean();
    if (!str_contains($card, 'weekly.php')) {
        $bad[] = 'weekly_review_card shows nothing on a Sunday';
    }
    ob_start();
    weekly_review_card($user, $today->modify('next wednesday'));
    if (ob_get_clean() !== '') {
        $bad[] = 'weekly_review_card shows on a Wednesday';
    }
    // Sunday evening: one notification and email run, and only once.
    q('UPDATE users SET weekly_push = 1, last_weekly_on = NULL, quiet_from = NULL, quiet_to = NULL WHERE id = ?', [$user['id']]);
    $sunday = $at($today->modify('next sunday')->format('Y-m-d') . ' 19:00')->setTimezone(new DateTimeZone('UTC'));
    send_weekly_reviews($sunday);
    $first = q('SELECT last_weekly_on FROM users WHERE id = ?', [$user['id']])->fetchColumn();
    if ($first !== $today->modify('next sunday')->format('Y-m-d')) {
        $bad[] = 'send_weekly_reviews did not run on Sunday evening (last_weekly_on ' . var_export($first, true) . ')';
    }
    q('UPDATE users SET last_weekly_on = NULL, quiet_from = ?, quiet_to = ? WHERE id = ?', ['18:00:00', '23:00:00', $user['id']]);
    send_weekly_reviews($sunday);
    if (q('SELECT last_weekly_on FROM users WHERE id = ?', [$user['id']])->fetchColumn() !== null) {
        $bad[] = 'send_weekly_reviews ran during quiet hours';
    }
    q('UPDATE users SET quiet_from = NULL, quiet_to = NULL WHERE id = ?', [$user['id']]);
    // Repeat prescriptions: two medicines, one with 10 days left and one with 40, line up on one order day.
    $pid = (int) $user['id'];
    foreach ([['Smoketestamol', 10], ['Smokeprazole', 40]] as [$name, $stock]) {
        q("INSERT INTO medications (user_id, name, strength, stock_count, start_date) VALUES (?, ?, '10mg', ?, CURDATE())", [$pid, $name, $stock]);
        q("INSERT INTO medication_schedules (medication_id, dose_time, dose_amount, days_mask) VALUES (?, '08:00:00', 1, 127)", [(int) db()->lastInsertId()]);
    }
    $plan = repeat_plan($pid, $today, 28);
    $mine = array_values(array_filter($plan['items'], fn ($i) => str_starts_with($i['med']['name'], 'Smoke')));
    if (count($mine) !== 2) {
        $bad[] = 'repeat_plan should have both test medicines, has ' . count($mine);
    } else {
        [$a, $b] = $mine[0]['med']['name'] === 'Smoketestamol' ? $mine : array_reverse($mine);
        if ($plan['order_day'] > $a['request']) {
            $bad[] = 'the order day is after the first repeat is due';
        }
        if ($b['join_on'] === null && abs($b['left_at_ready'] + $b['need_days'] - max(0, $a['left_at_ready']) - $a['need_days']) > 1.01) {
            $bad[] = 'the two repeats do not run out together: ' . json_encode([$a['left_at_ready'], $a['need_days'], $b['left_at_ready'], $b['need_days']]);
        }
        if ($a['need_qty'] < 1 || $b['need_qty'] < 1) {
            $bad[] = 'a repeat has no quantity to ask for';
        }
    }
    q("DELETE FROM medications WHERE user_id = ? AND name IN ('Smoketestamol', 'Smokeprazole')", [$pid]);
    // Notification actions: a token for one dose, which can't be changed.
    $token = push_action_token($pid, 42, '2026-01-05 08:00:00');
    if (push_action_check($token) !== [$pid, 42, '2026-01-05 08:00:00']) {
        $bad[] = 'push_action_check does not read its own token';
    }
    [$payload, $sig] = explode('.', $token);
    $forged = b64url_encode(json_encode([$pid + 1, 42, '2026-01-05 08:00:00', time() + 3600])) . '.' . $sig;
    if (push_action_check($forged) !== null || push_action_check($payload . '.x') !== null || push_action_check('') !== null) {
        $bad[] = 'push_action_check accepts a changed token';
    }
    // "Say it": the time words.
    $at = new DateTimeImmutable('2026-01-05 15:00', user_tz($user));
    foreach (['weight 80 at 9' => ['2026-01-05', '09:00'], 'temp 38 at 2' => ['2026-01-05', '14:00'], 'fall at 11pm yesterday' => ['2026-01-04', '23:00'], 'weight 80' => null] as $phrase => $want) {
        if (say_when(say_normalise($phrase), $at) !== $want) {
            $bad[] = "say_when \"$phrase\": " . json_encode(say_when(say_normalise($phrase), $at));
        }
    }
    if (say_numbers(say_normalise('bp 130 over 80 at 9:30')) !== [130.0, 80.0]) {
        $bad[] = 'say_numbers: ' . json_encode(say_numbers(say_normalise('bp 130 over 80 at 9:30')));
    }
    // Restart: a medicine whose dose times ended gets the last set back, from today.
    q("INSERT INTO medications (user_id, name, strength, start_date, is_active) VALUES (?, 'Smokerestartol', '5mg', '2025-01-01', 0)", [$pid]);
    $rid = (int) db()->lastInsertId();
    q("INSERT INTO medication_schedules (medication_id, dose_time, dose_amount, days_mask, valid_to) VALUES (?, '08:00:00', 1, 127, '2025-06-01'), (?, '20:00:00', 2, 127, '2025-06-01'), (?, '12:00:00', 9, 127, '2025-03-01')", [$rid, $rid, $rid]);
    $back = restart_schedules($rid, $today->format('Y-m-d'));
    $now = current_schedules($rid, $today->format('Y-m-d'));
    if ($back !== 2 || count($now) !== 2 || array_sum(array_column($now, 'dose_amount')) != 3 || restart_schedules($rid, $today->format('Y-m-d')) !== 0) {
        $bad[] = "restart_schedules: brought back $back, now " . json_encode(array_map(fn ($s) => [$s['dose_time'], $s['dose_amount']], $now));
    }
    q('DELETE FROM medications WHERE id = ?', [$rid]);
    // What's new: unseen for someone who last saw an older version, nothing once seen.
    if (whats_new_unseen(['seen_version' => '0.1'] + $user) === [] && isset(WHATS_NEW[pillbox_version()])) {
        $bad[] = "whats_new_unseen: nothing for someone on 0.1";
    }
    if (whats_new_unseen(['seen_version' => pillbox_version()] + $user) !== []) {
        $bad[] = "whats_new_unseen: something for someone who has seen this version";
    }
    // Dose plans: parsing, steps and splitting.
    $parsed = dose_plan_parse('lamotrigine up 25 mg every 2 weeks to 200 mg');
    if (($parsed['step'] ?? null) !== '25' || ($parsed['every'] ?? null) !== '2' || ($parsed['every_unit'] ?? null) !== 'weeks' || ($parsed['target'] ?? null) !== '200') {
        $bad[] = 'dose_plan_parse: ' . json_encode($parsed);
    }
    $parsed = dose_plan_parse('taper by 5mg a week until stopped');
    if (($parsed['step'] ?? null) !== '5' || ($parsed['target'] ?? null) !== '0' || ($parsed['direction'] ?? null) !== 'down') {
        $bad[] = 'dose_plan_parse (taper): ' . json_encode($parsed);
    }
    [$steps] = dose_plan_steps(25, 25, 100, 14, $today);
    if (array_map(fn ($s) => $s['amount'], $steps) != [25, 50, 75, 100] || $steps[3]['to'] !== null || $steps[0]['to'] != $today->modify('+13 days')) {
        $bad[] = 'dose_plan_steps up: ' . json_encode(array_map(fn ($s) => [$s['amount'], $s['from']->format('Y-m-d'), $s['to']?->format('Y-m-d')], $steps));
    }
    [$steps] = dose_plan_steps(20, 7.5, 0, 7, $today);
    if (array_map(fn ($s) => $s['amount'], $steps) != [20, 12.5, 5, 0]) {
        $bad[] = 'dose_plan_steps down: ' . json_encode(array_column($steps, 'amount'));
    }
    if (dose_plan_split(3, 2, 1) !== [1.0, 2.0] || dose_plan_split(1.5, 2, 0.5) !== [0.5, 1.0] || dose_plan_split(1.25, 1, 0.5) !== null) {
        $bad[] = 'dose_plan_split';
    }
    // Interactions: an anti-inflammatory with a blood thinner, found only once the second is added.
    $none = medicine_interactions($user, [['id' => 1, 'name' => 'Apixaban', 'brand' => '', 'reason' => '', 'instructions' => '']]);
    $both = medicine_interactions($user, [['id' => 1, 'name' => 'Apixaban', 'brand' => '', 'reason' => '', 'instructions' => ''], ['id' => 2, 'name' => 'Ibuprofen', 'brand' => '', 'reason' => '', 'instructions' => '']]);
    if (array_filter($none, fn ($w) => str_contains($w[1], 'bleeding')) || !array_filter($both, fn ($w) => str_contains($w[1], 'bleeding'))) {
        $bad[] = 'medicine_interactions: ibuprofen with apixaban';
    }
    // The newer Care areas.
    $plan = child_vaccine_plan('2025-03-01');
    if (!isset($plan['mmrv_1'], $plan['6in1_4'], $plan['mmrv_2']) || isset($plan['mmr_1']) || isset($plan['mmr_2']) || $plan['6in1_1'][1] !== '2025-04-26') {
        $bad[] = 'child_vaccine_plan (2025): ' . json_encode(array_keys($plan));
    }
    $plan = child_vaccine_plan('2023-01-01');
    if (!isset($plan['mmr_1'], $plan['mmr_2']) || isset($plan['mmrv_1']) || isset($plan['6in1_4'])) {
        $bad[] = 'child_vaccine_plan (2023): ' . json_encode(array_keys($plan));
    }
    if (prost_event_amount('ipss', ['q1' => 2, 'q2' => 3, 'q7' => 5, 'qol' => 6], null) !== 10.0 || ipss_band(10) !== 'moderate' || ipss_band(7) !== 'mild' || ipss_band(20) !== 'severe') {
        $bad[] = 'IPSS total';
    }
    if (lymph_difference(['a1' => 22, 'a2' => 22, 'u1' => 20, 'u2' => 20]) !== 10.0 || lymph_difference(['a1' => 20]) !== null) {
        $bad[] = 'lymph_difference';
    }
    if (schedules_more_than_weekly([['every_days' => null, 'cycle_phase' => null, 'days_mask' => 1]]) || !schedules_more_than_weekly([['every_days' => null, 'cycle_phase' => null, 'days_mask' => 127]])
        || schedules_more_than_weekly([['every_days' => 7, 'cycle_phase' => null, 'days_mask' => 127]])) {
        $bad[] = 'schedules_more_than_weekly';
    }
    if (trav_malaria_dates('atovaquone', '2026-03-10', '2026-03-20') !== ['2026-03-08', '2026-03-27'] || trav_malaria_dates('none', '2026-03-10', '2026-03-20') !== null) {
        $bad[] = 'trav_malaria_dates';
    }
    if (cycle_day_on([['start_date' => '2026-03-01'], ['start_date' => '2026-02-01']], '2026-03-05') !== 5 || cycle_day_on([['start_date' => '2026-03-01']], '2026-02-20') !== null) {
        $bad[] = 'cycle_day_on';
    }
    if (!med_time_critical($user, ['name' => 'Sinemet', 'time_critical' => 0]) || !med_time_critical($user, ['name' => 'Smoketestamol', 'time_critical' => 1]) || med_time_critical($user, ['name' => 'Smoketestamol', 'time_critical' => 0])) {
        $bad[] = 'med_time_critical';
    }
    $perms = share_permissions(['permissions' => json_encode(['care' => 'view', 'care_hidden' => []])]);
    $shared = share_permissions(['permissions' => json_encode(['care' => 'view', 'care_hidden' => [], 'care_shared' => ['hiv']])]);
    if (!in_array('hiv', $perms['care_hidden'], true) || !in_array('fertility', $perms['care_hidden'], true) || in_array('hiv', $shared['care_hidden'], true)) {
        $bad[] = 'private by default: ' . json_encode([$perms['care_hidden'], $shared['care_hidden']]);
    }
    $interactions = medicine_interactions($user, [['id' => 1, 'name' => 'Methotrexate', 'brand' => '', 'reason' => '', 'instructions' => ''], ['id' => 2, 'name' => 'Trimethoprim', 'brand' => '', 'reason' => '', 'instructions' => '']]);
    if (!array_filter($interactions, fn ($w) => str_contains($w[1], 'must not be taken with'))) {
        $bad[] = 'medicine_interactions: methotrexate with trimethoprim';
    }
    echo $bad ? implode("\n", $bad) . "\n" : "ok\n";
    return $bad ? 1 : 0;
}

/** --seed: inside the temporary copy, give the account the demo data and every Care category. Prints what was made, as JSON. */
function smoke_seed(string $username): void
{
    define('PILLBOX_NO_SESSION', true);
    require __DIR__ . '/../src/bootstrap.php';
    $user = q('SELECT * FROM users WHERE username = ?', [$username])->fetch();
    if (!$user) {
        fwrite(STDERR, "No user $username\n");
        exit(1);
    }
    $uid = (int) $user['id'];
    $areas = array_keys(care_categories());
    q("UPDATE users SET care_areas = ?, mind_enabled = 1, date_of_birth = '1979-03-14', sex = 'female', onboarded_at = UTC_TIMESTAMP(),
        enabled_metrics = 'blood_glucose,blood_ketones,blood_pressure,weight,sleep,mood,symptom' WHERE id = ?", [implode(',', $areas), $uid]);
    $user = q('SELECT * FROM users WHERE id = ?', [$uid])->fetch();
    set_current_user($user);
    seed_demo_data($uid);
    sync_screening($user);
    $docs = array_map(fn ($f) => basename($f, '.md'), glob(APP_ROOT . '/docs/*.md') ?: []);
    echo json_encode([
        'areas' => $areas,
        'docs' => array_values(array_filter($docs, fn ($d) => $d !== 'README')),
        'medications' => array_map('intval', q('SELECT id FROM medications WHERE user_id = ? ORDER BY id LIMIT 5', [$uid])->fetchAll(PDO::FETCH_COLUMN)),
        'appointments' => array_map('intval', q('SELECT id FROM appointments WHERE user_id = ? ORDER BY id LIMIT 3', [$uid])->fetchAll(PDO::FETCH_COLUMN)),
    ]), "\n";
}
