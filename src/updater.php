<?php
declare(strict_types=1);

/*
 * Built-in updater (Admin page): download the latest GitHub release, check its signature, back
 * up the current files to storage/backups/, then copy the new files over the old ones.
 * config/config.php, storage/ and .git are never touched. The database updates itself on
 * the next page load (ensure_schema). Backups can be restored the same way.
 *
 * Releases are signed: bin/release.sh builds pillbox-<version>.zip from the release's tag and
 * signs it with the maintainer's Ed25519 key, and both files are attached to the GitHub release.
 * The updater only installs that zip, and only when its signature matches RELEASE_PUBLIC_KEY
 * (or app.release_public_key in config.php, for a fork with its own key). So someone who could
 * change a release on GitHub, or the download on its way, still can't get their code installed.
 */

const UPDATE_KEEP = ['config/config.php', 'storage', '.git'];   // never overwritten or backed up
const UPDATE_MAX_BYTES = 60 * 1024 * 1024;
// The Ed25519 public key that release zips are signed with (base64), from "bin/release.sh keygen".
const RELEASE_PUBLIC_KEY = 'q9tDHabi+El/4ZSEcNgfK8HQBwAC2oUJ6qRO86ZeABw=';

/** The public key releases must be signed with (32 bytes), or '' if none is set. */
function release_public_key(): string
{
    $key = base64_decode(trim((string) (config('app.release_public_key', '') ?: RELEASE_PUBLIC_KEY)), true);
    return is_string($key) && strlen($key) === 32 ? $key : '';
}

/** Is $signature (base64, as in a .sig file) a valid signature of the file at $path by $publicKey? */
function release_signature_valid(string $path, string $signature, string $publicKey): bool
{
    $sig = base64_decode(trim($signature), true);
    if (!function_exists('sodium_crypto_sign_verify_detached') || !is_string($sig) || strlen($sig) !== SODIUM_CRYPTO_SIGN_BYTES
        || strlen($publicKey) !== SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES || !is_file($path)) {
        return false;
    }
    return sodium_crypto_sign_verify_detached($sig, (string) file_get_contents($path), $publicKey);
}

/** What stops the updater working here, if anything. @return string[] problems */
function updater_problems(): array
{
    $problems = [];
    if (!class_exists('ZipArchive')) {
        $problems[] = "PHP's zip extension isn't installed, so releases can't be unpacked.";
    }
    if (!function_exists('curl_init')) {
        $problems[] = "PHP's curl extension isn't installed, so releases can't be downloaded.";
    }
    if (!function_exists('sodium_crypto_sign_verify_detached')) {
        $problems[] = "PHP's sodium extension isn't installed, so a release's signature can't be checked.";
    }
    if (release_public_key() === '') {
        $problems[] = "No release signing key is set (RELEASE_PUBLIC_KEY in src/updater.php, or app.release_public_key in config.php), so a release's signature can't be checked.";
    }
    if (is_dir(APP_ROOT . '/.git')) {
        $problems[] = 'This copy is a git checkout: update it with "git pull" instead.';
    }
    foreach (['', '/public', '/src', '/database', '/config', '/bin'] as $dir) {
        if (is_dir(APP_ROOT . $dir) && !is_writable(APP_ROOT . $dir)) {
            $problems[] = 'The web server can\'t write to ' . ($dir === '' ? 'the Pillbox folder' : ltrim($dir, '/') . '/') . ', so it can\'t replace the files.';
        }
    }
    return $problems;
}

function updater_dir(string $sub): string
{
    $dir = storage_path($sub);
    if (!is_dir($dir)) {
        mkdir($dir, 0770, true);
    }
    return $dir;
}

/** Is this path (relative to the Pillbox folder) one the updater must leave alone? */
function update_kept(string $relative): bool
{
    foreach (UPDATE_KEEP as $keep) {
        if ($relative === $keep || str_starts_with($relative, $keep . '/')) {
            return true;
        }
    }
    return false;
}

/** Download and install the latest release. @return string what happened */
function updater_install(array $latest): string
{
    if ($problems = updater_problems()) {
        throw new RuntimeException($problems[0]);
    }
    if (!update_available($latest)) {
        throw new RuntimeException('There is no newer release to install.');
    }
    if (empty($latest['zip']) || empty($latest['signature'])) {
        throw new RuntimeException("Version {$latest['version']} has no signed download, so it can't be installed from here. Nothing was changed.");
    }
    // Only ever this Pillbox's own repository's release files, from GitHub's API, whatever the release data says.
    $repo = trim((string) config('app.github_repo', 'MichelleFindlay/pillbox'), '/');
    foreach ([$latest['zip'], $latest['signature']] as $url) {
        if (!preg_match('#^https://api\.github\.com/repos/' . preg_quote($repo, '#') . '/releases/assets/\d+$#i', (string) $url)) {
            throw new RuntimeException("The release's download address isn't the expected GitHub one, so nothing was changed.");
        }
    }
    $zipFile = updater_dir('updates') . '/pillbox-' . preg_replace('/[^0-9A-Za-z.\-]/', '', $latest['version']) . '.zip';
    // A signature is 88 characters; releases pad it with newlines to over 1000 bytes, because 1.3.5 and 1.3.6 refused
    // anything smaller (trim() takes the padding off again).
    updater_download($latest['signature'], $zipFile . '.sig', 4096, 64);
    $signature = (string) file_get_contents($zipFile . '.sig');
    @unlink($zipFile . '.sig');
    updater_download($latest['zip'], $zipFile);
    if (!release_signature_valid($zipFile, $signature, release_public_key())) {
        @unlink($zipFile);
        throw new RuntimeException("The download's signature doesn't match this Pillbox's release key, so it wasn't installed. Nothing was changed.");
    }

    $zip = new ZipArchive();
    if ($zip->open($zipFile) !== true) {
        throw new RuntimeException('The download is not a valid zip file.');
    }
    // GitHub wraps everything in one top-level folder ("Owner-repo-abc123/").
    $prefix = explode('/', (string) $zip->getNameIndex(0))[0] . '/';
    $version = trim((string) $zip->getFromName($prefix . 'VERSION'));
    if ($version !== $latest['version'] || $zip->locateName($prefix . 'src/bootstrap.php') === false || $zip->locateName($prefix . 'public/index.php') === false) {
        $zip->close();
        throw new RuntimeException("The download doesn't look like Pillbox {$latest['version']}, so nothing was changed.");
    }

    $backup = updater_backup();

    $written = 0;
    for ($i = 0; $i < $zip->numFiles; $i++) {
        $name = (string) $zip->getNameIndex($i);
        $relative = substr($name, strlen($prefix));
        if (!str_starts_with($name, $prefix) || $relative === '' || str_ends_with($name, '/') || str_contains($relative, '..') || update_kept($relative)
            || str_contains($relative, '\\') || str_starts_with($relative, '/') || str_contains($relative, "\0") || !preg_match('#^[A-Za-z0-9._\-/ ]+$#', $relative)) {
            continue; // nothing outside Pillbox's folder, and no odd names
        }
        $target = APP_ROOT . '/' . $relative;
        if (!is_dir(dirname($target))) {
            mkdir(dirname($target), 0775, true);
        }
        // Write next to the file, then swap it in, so a page never reads half a file.
        $tmp = $target . '.pillbox-update';
        if (file_put_contents($tmp, $zip->getFromIndex($i)) === false || !rename($tmp, $target)) {
            @unlink($tmp);
            $zip->close();
            throw new RuntimeException("Couldn't write $relative. Some files may have been updated: restore the backup " . basename($backup) . ' if Pillbox misbehaves.');
        }
        $written++;
    }
    $zip->close();
    @unlink($zipFile);
    if (function_exists('opcache_reset')) {
        opcache_reset();
    }
    updater_log("Updated from " . pillbox_version() . " to {$latest['version']} ($written files). Backup: " . basename($backup));
    return "Updated to {$latest['version']}. A backup of the previous version was saved as " . basename($backup) . '.';
}

/** Download a release asset from GitHub's API to $file (at most $maxBytes). */
/** Download $url to $file: refused if it's over $maxBytes or under $minBytes (an error page rather than the file). */
function updater_download(string $url, string $file, int $maxBytes = UPDATE_MAX_BYTES, int $minBytes = 1000): void
{
    $out = fopen($file, 'wb');
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_FILE => $out, CURLOPT_FOLLOWLOCATION => true, CURLOPT_MAXREDIRS => 5, CURLOPT_TIMEOUT => 120, CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_PROTOCOLS => CURLPROTO_HTTPS, CURLOPT_REDIR_PROTOCOLS => CURLPROTO_HTTPS,
        CURLOPT_HTTPHEADER => array_filter(['User-Agent: Pillbox/' . pillbox_version(), 'Accept: application/octet-stream',
            (string) config('app.github_token', '') !== '' ? 'Authorization: Bearer ' . config('app.github_token') : null]),
        CURLOPT_NOPROGRESS => false,
        CURLOPT_PROGRESSFUNCTION => fn ($ch, $total, $done) => $done > $maxBytes ? 1 : 0,
    ]);
    $ok = curl_exec($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    $finalHost = strtolower((string) parse_url((string) curl_getinfo($ch, CURLINFO_EFFECTIVE_URL), PHP_URL_HOST));
    fclose($out);
    // GitHub sends release files from its own download hosts: anywhere else, don't trust it (the signature is checked as well).
    if ($ok && !in_array($finalHost, ['api.github.com', 'github.com'], true) && !str_ends_with($finalHost, '.githubusercontent.com')) {
        @unlink($file);
        throw new RuntimeException('The release download came from an unexpected address, so nothing was changed.');
    }
    if (!$ok || $status !== 200 || filesize($file) < $minBytes) {
        @unlink($file);
        throw new RuntimeException("The release couldn't be downloaded from GitHub (HTTP $status). Try again later.");
    }
}

/** Zip the current files (not config.php, storage/ or .git). @return string the backup's path */
function updater_backup(): string
{
    $file = updater_dir('backups') . '/pillbox-' . preg_replace('/[^0-9A-Za-z.\-]/', '', pillbox_version()) . '-' . gmdate('Ymd-His') . '.zip';
    $zip = new ZipArchive();
    if ($zip->open($file, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
        throw new RuntimeException("Couldn't create a backup in storage/backups/, so nothing was changed.");
    }
    $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(APP_ROOT, FilesystemIterator::SKIP_DOTS));
    foreach ($files as $path => $info) {
        $relative = substr($path, strlen(APP_ROOT) + 1);
        if ($info->isFile() && !update_kept(str_replace('\\', '/', $relative))) {
            $zip->addFile($path, str_replace('\\', '/', $relative));
        }
    }
    if (!$zip->close()) {
        throw new RuntimeException("Couldn't finish the backup, so nothing was changed.");
    }
    return $file;
}

/** Backups available to restore, newest first. */
function updater_backups(): array
{
    $files = glob(storage_path('backups') . '/pillbox-*.zip') ?: [];
    usort($files, fn ($a, $b) => filemtime($b) <=> filemtime($a));
    return array_map(fn ($f) => ['name' => basename($f), 'size' => filesize($f), 'time' => filemtime($f)], $files);
}

/** Put a backup's files back. */
function updater_restore(string $name): string
{
    if (!preg_match('/^pillbox-[0-9A-Za-z.\-]+\.zip$/', $name) || !is_file($file = storage_path('backups') . '/' . $name)) {
        throw new RuntimeException('That backup was not found.');
    }
    $zip = new ZipArchive();
    if ($zip->open($file) !== true || $zip->locateName('src/bootstrap.php') === false) {
        throw new RuntimeException("That backup can't be read.");
    }
    for ($i = 0; $i < $zip->numFiles; $i++) {
        $relative = (string) $zip->getNameIndex($i);
        if (str_ends_with($relative, '/') || str_contains($relative, '..') || update_kept($relative)) {
            continue;
        }
        $target = APP_ROOT . '/' . $relative;
        if (!is_dir(dirname($target))) {
            mkdir(dirname($target), 0775, true);
        }
        file_put_contents($target . '.pillbox-update', $zip->getFromIndex($i));
        rename($target . '.pillbox-update', $target);
    }
    $version = trim((string) $zip->getFromName('VERSION'));
    $zip->close();
    if (function_exists('opcache_reset')) {
        opcache_reset();
    }
    updater_log("Restored backup $name (version $version).");
    return "Restored version $version from $name.";
}

function updater_log(string $line): void
{
    @file_put_contents(storage_path('update.log'), gmdate('Y-m-d H:i:s') . " UTC  $line\n", FILE_APPEND | LOCK_EX);
}
