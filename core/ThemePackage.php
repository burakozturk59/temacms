<?php
declare(strict_types=1);

/** Thrown when a theme does not pass ThemeCheck; $errors lists every problem. */
final class ThemeCheckFailed extends RuntimeException
{
    /** @param list<string> $errors */
    public function __construct(public array $errors)
    {
        parent::__construct('Tema kontrolden geçmedi: ' . implode(' · ', array_slice($errors, 0, 3)) . (count($errors) > 3 ? ' …' : ''));
    }
}

/**
 * Theme packages: data + CSS only (theme.json, demo.json, assets/*.css, preview image, demo-assets images).
 * scaffold() starts a new theme, pack() zips one, import() unpacks a zip only after ThemeCheck passes.
 */
final class ThemePackage
{
    /** Every file a theme package may contain (path inside the theme folder). */
    private const ALLOWED = '#^(theme\.json|demo\.json|assets/[a-z0-9_\-]+\.css|preview\.(jpg|jpeg|png|webp)|demo-assets/[A-Za-z0-9_\-]+\.(jpg|jpeg|png|webp|gif))$#';
    private const MAX_FILE = 8 * 1024 * 1024;
    private const MAX_TOTAL = 40 * 1024 * 1024;
    private const MAX_FILES = 400;

    /** Creates themes/<slug> from an existing theme's settings with a one-page starter demo. */
    public static function scaffold(string $slug, string $name, string $category, string $from = 'cicekci'): void
    {
        self::assertSlug($slug);
        if (file_exists(THEMES . "/$slug")) {
            throw new RuntimeException("“{$slug}” adında bir tema zaten var.");
        }
        if (!Theme::exists($from)) {
            throw new RuntimeException("Başlangıç teması bulunamadı: {$from}");
        }
        $t = json_decode((string)file_get_contents(THEMES . "/$from/theme.json"), true);
        $t = ['name' => trim($name), 'category' => trim($category), 'version' => '1.0.0',
            'changelog' => [['version' => '1.0.0', 'date' => date('Y-m-d'), 'notes' => 'İlk sürüm.']],
            'description' => trim($name) . ' teması.'] + $t;

        $hero = ['uid' => section_uid(), 'type' => 'hero', 'data' => ['eyebrow' => trim($category), 'title' => trim($name), 'text' => '']];
        $demo = [
            'settings' => ['site_title' => trim($name)],
            'menus' => ['header' => [['label' => 'Ana Sayfa', 'url' => '/']], 'footer' => []],
            'pages' => [['title' => 'Ana Sayfa', 'slug' => 'ana-sayfa', 'is_home' => true, 'sections' => in_array('hero', $t['sections'] ?? [], true) ? [$hero] : []]],
            'items' => [],
        ];

        $dir = THEMES . "/$slug";
        if (!mkdir("$dir/assets", 0755, true)) {
            throw new RuntimeException('Tema klasörü oluşturulamadı.');
        }
        try {
            $ok = file_put_contents("$dir/theme.json", json_encode($t, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n")
                && file_put_contents("$dir/demo.json", json_encode($demo, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n")
                && file_put_contents("$dir/assets/style.css", "/* {$t['name']} — temaya özel stiller. Ortak stiller: themes/_base/assets/base.css */\n")
                && self::placeholderPreview("$dir/preview.jpg", (string)($t['options']['colors']['primary'] ?? '#888888'), THEMES . "/$from/preview.jpg");
            if (!$ok) {
                throw new RuntimeException('Tema dosyaları yazılamadı (disk dolu ya da izin yok).');
            }
        } catch (Throwable $ex) {
            Backup::rmdir($dir); // no half-made theme blocking a retry
            throw $ex;
        }
    }

    /** Copies colours and fonts chosen in Görünüm into theme.json, so the theme's defaults match its demo. */
    public static function syncOptions(string $slug, array $options): void
    {
        $file = THEMES . "/$slug/theme.json";
        $t = json_decode((string)@file_get_contents($file), true);
        if (!is_array($t)) {
            throw new RuntimeException("Tema bulunamadı: {$slug}");
        }
        foreach (['colors', 'fonts'] as $group) {
            foreach ((array)($options[$group] ?? []) as $k => $v) {
                if (isset($t['options'][$group][$k]) && is_string($v) && $v !== '') {
                    $t['options'][$group][$k] = $v;
                }
            }
        }
        file_put_contents($file, json_encode($t, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n");
    }

    /** Zips a theme (only allowed files) into <dir>/tema-<slug>-<version>.zip (default dist/) and returns the path. */
    public static function pack(string $slug, ?string $dir = null): string
    {
        if (!Theme::exists($slug)) {
            throw new RuntimeException("Tema bulunamadı: {$slug}");
        }
        $src = THEMES . "/$slug";
        $version = (string)(json_decode((string)file_get_contents("$src/theme.json"), true)['version'] ?? '0.0.0');
        $dist = rtrim($dir ?? ROOT . '/dist', '/');
        if (!is_dir($dist) && !mkdir($dist, 0755, true)) {
            throw new RuntimeException("{$dist} klasörü oluşturulamadı.");
        }
        $file = "$dist/tema-$slug-$version.zip";
        @unlink($file);
        $zip = new ZipArchive();
        if ($zip->open($file, ZipArchive::CREATE | ZipArchive::EXCL) !== true) {
            throw new RuntimeException('Paket oluşturulamadı.');
        }
        $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($src, FilesystemIterator::SKIP_DOTS));
        foreach ($it as $f) {
            $rel = ltrim(str_replace('\\', '/', substr($f->getPathname(), strlen($src))), '/');
            if ($f->isFile() && !$f->isLink() && preg_match(self::ALLOWED, $rel)) {
                $zip->addFile($f->getPathname(), "$slug/$rel");
            }
        }
        $zip->close();
        return $file;
    }

    /**
     * Installs a theme package. Nothing is written unless every entry is allowed and ThemeCheck passes.
     * An existing theme is replaced only with $overwrite and a higher version; the old folder goes to storage/backups.
     */
    public static function import(string $zipFile, bool $overwrite = false): string
    {
        $zip = new ZipArchive();
        if ($zip->open($zipFile) !== true) {
            throw new RuntimeException('Paket açılamadı (geçerli bir .zip değil).');
        }
        $staging = STORAGE . '/tmp-tema-' . bin2hex(random_bytes(6));
        try {
            if ($zip->numFiles === 0 || $zip->numFiles > self::MAX_FILES) {
                throw new RuntimeException('Paketteki dosya sayısı geçersiz.');
            }
            $slug = null;
            $total = 0;
            $files = [];
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $st = $zip->statIndex($i);
                $name = (string)$st['name'];
                if (str_ends_with($name, '/') || str_starts_with(basename($name), '.') || str_starts_with($name, '__MACOSX/')) {
                    continue; // folders, .DS_Store, macOS resource forks
                }
                if (!Release::safeEntry($name) || !preg_match('#^([a-z0-9][a-z0-9\-]*)/(.+)$#', $name, $m)) {
                    throw new RuntimeException("İzin verilmeyen dosya yolu: {$name}");
                }
                if ($slug !== null && $m[1] !== $slug) {
                    throw new RuntimeException('Paket tek bir tema klasörü içermeli.');
                }
                $slug = $m[1];
                if (!preg_match(self::ALLOWED, $m[2])) {
                    throw new RuntimeException("Pakette izin verilmeyen dosya: {$m[2]} (yalnızca theme.json, demo.json, assets/*.css, preview görseli ve demo-assets görselleri)");
                }
                if ($st['size'] > self::MAX_FILE || ($total += $st['size']) > self::MAX_TOTAL) {
                    throw new RuntimeException("Dosya çok büyük: {$m[2]} (dosya başına en fazla 8 MB, toplam 40 MB)");
                }
                $files[$m[2]] = $i;
            }
            if ($slug === null) {
                throw new RuntimeException('Paket boş.');
            }
            self::assertSlug($slug);
            foreach ($files as $rel => $i) {
                $target = "$staging/$rel";
                if (!is_dir(dirname($target)) && !mkdir(dirname($target), 0755, true)) {
                    throw new RuntimeException('Geçici klasör oluşturulamadı.');
                }
                $body = $zip->getFromIndex($i);
                if ($body === false || file_put_contents($target, $body) === false) {
                    throw new RuntimeException('Dosya açılamadı: ' . $rel);
                }
            }
            $check = ThemeCheck::run($slug, $staging);
            if ($check['errors']) {
                throw new ThemeCheckFailed($check['errors']);
            }

            $dest = THEMES . "/$slug";
            if (file_exists($dest)) {
                $old = (string)(json_decode((string)@file_get_contents("$dest/theme.json"), true)['version'] ?? '0.0.0');
                $new = (string)json_decode((string)file_get_contents("$staging/theme.json"), true)['version'];
                if (!$overwrite) {
                    throw new RuntimeException("“{$slug}” teması zaten var (v{$old}). Güncellemek için üzerine yazmayı seçin.");
                }
                if (!version_compare($new, $old, '>')) {
                    throw new RuntimeException("Paketteki sürüm (v{$new}) mevcut sürümden (v{$old}) yüksek olmalı. theme.json içindeki version değerini artırın.");
                }
                $backups = STORAGE . '/backups';
                if (!is_dir($backups)) {
                    mkdir($backups, 0755, true);
                }
                $backup = "$backups/tema-$slug-v$old-" . date('Ymd-His') . '-' . bin2hex(random_bytes(3));
                if (!rename($dest, $backup)) {
                    throw new RuntimeException('Mevcut tema yedeklenemedi.');
                }
            }
            if (isset($backup)) {
                self::pruneBackups($slug);
            }
            if (!rename($staging, $dest)) {
                if (isset($backup)) {
                    @rename($backup, $dest); // put the previous version back
                }
                throw new RuntimeException('Tema yerine konamadı.');
            }
            return $slug;
        } finally {
            $zip->close();
            if (is_dir($staging)) {
                Backup::rmdir($staging);
            }
        }
    }

    /** Keeps the newest $keep backups of a theme replaced in the studio. */
    public static function pruneBackups(string $slug, int $keep = 5): void
    {
        $dirs = glob(STORAGE . '/backups/tema-' . $slug . '-v*', GLOB_ONLYDIR) ?: [];
        usort($dirs, fn($a, $b) => filemtime($b) <=> filemtime($a));
        foreach (array_slice($dirs, $keep) as $d) {
            Backup::rmdir($d);
        }
    }

    private static function assertSlug(string $slug): void
    {
        if (!preg_match('/^[a-z0-9][a-z0-9\-]{1,40}$/', $slug) || $slug === '_base') {
            throw new RuntimeException("Tema adı geçersiz: “{$slug}” (küçük harf, rakam ve tire; ör. kuafor).");
        }
    }

    /** A plain preview in the theme's main colour until a real screenshot replaces it. */
    private static function placeholderPreview(string $file, string $hex, string $fallback): bool
    {
        if (function_exists('imagecreatetruecolor') && preg_match('/^#?([0-9a-f]{6})$/i', $hex, $m)) {
            $im = imagecreatetruecolor(1200, 800);
            imagefill($im, 0, 0, (int)imagecolorallocate($im, hexdec(substr($m[1], 0, 2)), hexdec(substr($m[1], 2, 2)), hexdec(substr($m[1], 4, 2))));
            $ok = imagejpeg($im, $file, 80);
            imagedestroy($im);
            return $ok;
        }
        return copy($fallback, $file);
    }
}
