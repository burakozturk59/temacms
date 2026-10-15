<?php
declare(strict_types=1);

/**
 * Release packager:  php build.php   (or ./build.sh)
 *
 * dist/temacms-<version>.zip             Fresh install: everything incl. install/, empty uploads/ and storage/.
 * dist/temacms-<version>-guncelleme.zip  Update: no install/, config.php, uploads/ or storage/,
 *                                        safe to extract over a live site.
 */

if (PHP_SAPI !== 'cli') {
    exit("Bu betik yalnızca komut satırından çalışır.\n");
}
if (!class_exists('ZipArchive')) {
    fwrite(STDERR, "Hata: PHP zip eklentisi (ZipArchive) gerekli.\n");
    exit(1);
}

$root = __DIR__;
$src = (string)file_get_contents("$root/core/bootstrap.php");
if (!preg_match("/define\\('APP_VERSION',\\s*'([^']+)'\\)/", $src, $m)) {
    fwrite(STDERR, "Hata: core/bootstrap.php içinde APP_VERSION bulunamadı.\n");
    exit(1);
}
$version = $m[1];

// Never shipped in any package (paths relative to the project root)
$alwaysSkip = ['.git', '.claude', 'dist', 'config.php', 'router.php', 'build.php', 'build.sh', '.gitignore'];
// Files that only matter on a developer machine
$junk = ['.DS_Store', 'Thumbs.db'];

/** @return list<string> project-relative file paths, sorted */
function collect(string $root, array $skip, array $junk): array
{
    $files = [];
    $it = new RecursiveIteratorIterator(
        new RecursiveCallbackFilterIterator(
            new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS),
            function (SplFileInfo $f) use ($root, $skip, $junk) {
                $rel = ltrim(str_replace('\\', '/', substr($f->getPathname(), strlen($root))), '/');
                if (in_array($rel, $skip, true) || in_array($f->getFilename(), $junk, true)) {
                    return false;
                }
                // uploads/ and storage/ ship empty: only their protection files
                if (preg_match('#^(uploads|storage)/(.+)$#', $rel, $m)) {
                    return in_array($m[2], ['.htaccess', '.gitkeep'], true);
                }
                return !$f->isLink();
            }
        ),
        RecursiveIteratorIterator::LEAVES_ONLY
    );
    foreach ($it as $f) {
        if ($f->isFile()) {
            $files[] = ltrim(str_replace('\\', '/', substr($f->getPathname(), strlen($root))), '/');
        }
    }
    sort($files);
    return $files;
}

function pack_zip(string $root, string $target, array $files): void
{
    if (is_file($target)) {
        unlink($target);
    }
    $zip = new ZipArchive();
    if ($zip->open($target, ZipArchive::CREATE | ZipArchive::EXCL) !== true) {
        fwrite(STDERR, "Hata: $target oluşturulamadı.\n");
        exit(1);
    }
    foreach ($files as $rel) {
        $zip->addFile("$root/$rel", $rel);
    }
    $zip->close();
    printf("  %-40s %4d dosya, %s KB\n", basename($target), count($files), number_format(filesize($target) / 1024, 0, ',', '.'));
}

$dist = "$root/dist";
if (!is_dir($dist) && !mkdir($dist, 0755, true)) {
    fwrite(STDERR, "Hata: dist/ klasörü oluşturulamadı.\n");
    exit(1);
}

$full = collect($root, $alwaysSkip, $junk);
$update = array_values(array_filter($full, fn($f) => !preg_match('#^(install|uploads|storage)/#', $f)));

echo "TemaCMS $version paketleniyor...\n";
pack_zip($root, "$dist/temacms-$version.zip", $full);
pack_zip($root, "$dist/temacms-$version-guncelleme.zip", $update);
echo "Hazır: dist/\n";
