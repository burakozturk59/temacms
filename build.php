<?php
declare(strict_types=1);

/**
 * Release packager (command line only).
 *
 *   php build.php                                   dist/temacms-<v>.zip (fresh install) + dist/temacms-<v>-guncelleme.zip (update)
 *   php build.php --keygen                          creates the signing key pair once and prints the public key
 *   php build.php --release=stable --notes="..."    signed update package + dist/feed/ (upload that folder to the update domain)
 *
 * The secret key lives outside the repository: $TEMACMS_SIGN_KEY or ~/.temacms/update-signing.key.
 */

if (PHP_SAPI !== 'cli') {
    exit("Bu betik yalnızca komut satırından çalışır.\n");
}
if (!class_exists('ZipArchive')) {
    fwrite(STDERR, "Hata: PHP zip eklentisi (ZipArchive) gerekli.\n");
    exit(1);
}
require __DIR__ . '/core/Release.php';

function fail(string $msg): never
{
    fwrite(STDERR, "Hata: $msg\n");
    exit(1);
}

function key_path(): string
{
    return getenv('TEMACMS_SIGN_KEY') ?: rtrim((string)getenv('HOME'), '/') . '/.temacms/update-signing.key';
}

function pack_zip(string $root, string $target, array $files, ?array $manifest = null): void
{
    if (is_file($target)) {
        unlink($target);
    }
    $zip = new ZipArchive();
    if ($zip->open($target, ZipArchive::CREATE | ZipArchive::EXCL) !== true) {
        fail("$target oluşturulamadı.");
    }
    foreach ($files as $rel) {
        $zip->addFile("$root/$rel", $rel);
    }
    if ($manifest !== null) {
        $zip->addFromString('temacms-package.json', json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
    }
    $zip->close();
    printf("  %-40s %4d dosya, %s KB\n", basename($target), count($files), number_format(filesize($target) / 1024, 0, ',', '.'));
}

$opts = getopt('', ['keygen', 'release:', 'notes:']);
$root = __DIR__;

if (isset($opts['keygen'])) {
    $path = key_path();
    if (is_file($path)) {
        fail("$path zaten var. Anahtarı değiştirmek tüm sitelerin yeni paketleri reddetmesine yol açar; bilerek yapıyorsanız dosyayı elle taşıyın.");
    }
    if (!is_dir(dirname($path)) && !mkdir(dirname($path), 0700, true)) {
        fail(dirname($path) . ' oluşturulamadı.');
    }
    $kp = sodium_crypto_sign_keypair();
    $pub = base64_encode(sodium_crypto_sign_publickey($kp));
    file_put_contents($path, json_encode(['secret' => base64_encode(sodium_crypto_sign_secretkey($kp)), 'public' => $pub]));
    chmod($path, 0600);
    echo "İmza anahtarı oluşturuldu: $path\n";
    echo "Bu dosyayı güvenli bir yere yedekleyin; kaybolursa siteler yeni güncellemeleri doğrulayamaz.\n\n";
    echo "core/update-key.php içindeki UPDATE_PUBLIC_KEY değeri:\n$pub\n";
    exit(0);
}

$src = (string)file_get_contents("$root/core/bootstrap.php");
if (!preg_match("/define\\('APP_VERSION',\\s*'([^']+)'\\)/", $src, $m)) {
    fail('core/bootstrap.php içinde APP_VERSION bulunamadı.');
}
$version = $m[1];

$dist = "$root/dist";
if (!is_dir($dist) && !mkdir($dist, 0755, true)) {
    fail('dist/ klasörü oluşturulamadı.');
}

$full = Release::files($root, false);
$update = Release::files($root, true);
$manifest = Release::manifest($root, $update, $version);

echo "TemaCMS $version paketleniyor...\n";
pack_zip($root, "$dist/temacms-$version.zip", $full);
$updateZip = "$dist/temacms-$version-guncelleme.zip";
pack_zip($root, $updateZip, $update, $manifest);

if (isset($opts['release'])) {
    $channel = (string)$opts['release'];
    if (!in_array($channel, ['stable', 'beta'], true)) {
        fail('--release değeri stable veya beta olmalı.');
    }
    $key = json_decode((string)@file_get_contents(key_path()), true);
    if (!is_array($key) || empty($key['secret'])) {
        fail('İmza anahtarı bulunamadı (' . key_path() . '). Önce: php build.php --keygen');
    }
    $feedDir = "$dist/feed";
    if (!is_dir($feedDir) && !mkdir($feedDir, 0755, true)) {
        fail('dist/feed/ oluşturulamadı.');
    }
    $name = basename($updateZip);
    copy($updateZip, "$feedDir/$name");
    $sha = hash_file('sha256', $updateZip);
    $size = filesize($updateZip);
    $feed = json_decode((string)@file_get_contents("$feedDir/feed.json"), true);
    if (!is_array($feed) || ($feed['product'] ?? '') !== 'temacms') {
        $feed = ['product' => 'temacms', 'channels' => []];
    }
    $feed['channels'][$channel] = [
        'version' => $version, 'url' => $name, 'sha256' => $sha, 'size' => $size,
        'signature' => Release::sign(Release::message($version, $channel, $sha, $size), $key['secret']),
        'notes' => (string)($opts['notes'] ?? ''), 'released' => date('Y-m-d'), 'min_php' => '8.0',
    ];
    file_put_contents("$feedDir/feed.json", json_encode($feed, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    echo "Besleme güncellendi ($channel → $version): dist/feed/ klasörünü güncelleme alan adınıza yükleyin.\n";
}
echo "Hazır: dist/\n";
