<?php
declare(strict_types=1);

/*
 * Release signing: the updater's signature check (release_signature_valid() in src/updater.php).
 *
 *   php tests/release_signing_test.php [FILE SIGNATURE_FILE PUBLIC_KEY]
 *
 * Without arguments it signs with a throwaway key in PHP and checks that good signatures pass and
 * anything else fails. With arguments it checks a signature made by "bin/release.sh sign" (OpenSSL)
 * too, so CI proves that what the release script writes is what installs accept. It also checks
 * that src/updater.php holds a usable public key. Needs no database.
 */

require __DIR__ . '/../src/updater.php';

$failures = 0;
function check(bool $ok, string $what): void
{
    global $failures;
    echo ($ok ? '  ok    ' : '  FAIL  ') . $what . "\n";
    $failures += $ok ? 0 : 1;
}

if (!function_exists('sodium_crypto_sign_verify_detached')) {
    fwrite(STDERR, "This needs PHP's sodium extension.\n");
    exit(2);
}

$dir = sys_get_temp_dir() . '/pillbox-signing-' . bin2hex(random_bytes(4));
mkdir($dir, 0700);
register_shutdown_function(function () use ($dir) {
    array_map('unlink', glob("$dir/*") ?: []);
    rmdir($dir);
});

echo "Signatures made in PHP\n";
$keys = sodium_crypto_sign_keypair();
$public = sodium_crypto_sign_publickey($keys);
$file = "$dir/pillbox-9.9.9.zip";
file_put_contents($file, random_bytes(50000));
$signature = base64_encode(sodium_crypto_sign_detached((string) file_get_contents($file), sodium_crypto_sign_secretkey($keys))) . "\n";
check(release_signature_valid($file, $signature, $public), 'a good signature is accepted');
$other = sodium_crypto_sign_publickey(sodium_crypto_sign_keypair());
check(!release_signature_valid($file, $signature, $other), "someone else's key is refused");
$changed = "$dir/changed.zip";
file_put_contents($changed, (string) file_get_contents($file) . 'x');
check(!release_signature_valid($changed, $signature, $public), 'a changed file is refused');
$flipped = (string) file_get_contents($file);
$flipped[1000] = chr(ord($flipped[1000]) ^ 1);
file_put_contents($changed, $flipped);
check(!release_signature_valid($changed, $signature, $public), 'one changed bit is refused');
check(!release_signature_valid($file, '', $public), 'no signature is refused');
check(!release_signature_valid($file, 'not base64!', $public), 'a garbled signature is refused');
check(!release_signature_valid($file, base64_encode(random_bytes(64)), $public), 'a random signature is refused');
check(!release_signature_valid($file, $signature, ''), 'no public key is refused');
check(!release_signature_valid("$dir/missing.zip", $signature, $public), 'a missing file is refused');

echo "\nThe public key in src/updater.php\n";
$key = base64_decode(RELEASE_PUBLIC_KEY, true);
check(is_string($key) && strlen($key) === SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES, 'RELEASE_PUBLIC_KEY is a 32-byte Ed25519 key');

if ($argc >= 4) {
    echo "\nA signature made by bin/release.sh (OpenSSL)\n";
    [, $osFile, $osSig, $osPub] = $argv;
    $osKey = (string) base64_decode($osPub, true);
    check(release_signature_valid($osFile, (string) file_get_contents($osSig), $osKey), 'it is accepted');
    $size = filesize($osSig);
    check($size >= 1000 && $size <= 1024, "the .sig is padded to between 1000 and 1024 bytes, which 1.3.5 and 1.3.6 need ($size)");
    file_put_contents($changed, (string) file_get_contents($osFile) . "\n");
    check(!release_signature_valid($changed, (string) file_get_contents($osSig), $osKey), 'and refused once the file changes');
}

echo $failures ? "\n$failures failed.\n" : "\nAll passed.\n";
exit($failures ? 1 : 0);
