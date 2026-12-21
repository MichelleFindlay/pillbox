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
    'screening' => ['lung'], 'care_areas' => $seed['areas'], 'mind_enabled' => '1'], $jar), 'account.php', 'the health profile saves');
$screening = http('GET', '/care.php?area=screening', null, $jar);
expect_page($screening, 'the Screening page');
check(str_contains($screening['body'], 'Lung cancer screening'), 'an opt-in screening programme appears once ticked');
check(str_contains($screening['body'], 'AAA screening'), 'screening follows the sex on the GP record');
$vaccines = http('GET', '/care.php?area=vaccinations', null, $jar);
expect_redirect(http('POST', '/care.php?area=vaccinations', ['csrf' => csrf($vaccines), 'action' => 'check_preset', 'kind' => 'shingles'], $jar),
    'care.php?area=vaccinations', 'a Care check can be added');
check(str_contains(http('GET', '/care.php?area=vaccinations', null, $jar)['body'], 'Shingles vaccine'), 'and it is listed');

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
            echo '::error title=' . strtr(mb_substr($what, 0, 100), [',' => ' ', ':' => ' ', "\n" => ' ']) . '::' . strtr(mb_substr($detail, 0, 500), ["\n" => '%0A', '%' => '%25']) . "\n";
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
    if ($post !== null) {
        curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($post));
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
