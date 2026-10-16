<?php
declare(strict_types=1);

/**
 * Validates a theme folder (theme.json, demo.json, assets/style.css, preview image) before it is merged or imported.
 * Errors block the theme; warnings are shown but allowed. Used by tools/tema.php, the studio panel and ThemePackage.
 */
final class ThemeCheck
{
    private const COLOR_KEYS = ['primary', 'secondary', 'accent', 'bg', 'surface', 'text', 'muted', 'dark', 'border'];
    private const FIELD_TYPES = ['text', 'textarea', 'richtext', 'image', 'color', 'number', 'url', 'toggle', 'select', 'icon', 'collection', 'repeater'];
    /** Fields every section gets besides its own schema (see Admin::commonSectionFields). */
    private const COMMON_FIELDS = ['background', 'head_layout', 'anchor'];
    private const MIN_CONTRAST = 4.5;

    /** @return array{errors: list<string>, warnings: list<string>} */
    public static function run(string $slug, ?string $dir = null): array
    {
        $dir = rtrim($dir ?? THEMES . "/$slug", '/');
        $err = [];
        $warn = [];

        if (!preg_match('/^[a-z0-9][a-z0-9\-]*$/', $slug) || $slug === '_base') {
            $err[] = "Tema klasör adı geçersiz: “{$slug}” (küçük harf, rakam ve tire).";
        }
        $theme = self::json("$dir/theme.json", $err);
        $demo = self::json("$dir/demo.json", $err);
        foreach (['assets/style.css' => 'assets/style.css'] as $f => $label) {
            if (!is_file("$dir/$f")) {
                $err[] = "$label dosyası yok.";
            }
        }
        if (!glob("$dir/preview.{jpg,jpeg,png,webp}", GLOB_BRACE)) {
            $err[] = 'Önizleme görseli (preview.jpg) yok.';
        }
        if (is_dir("$dir/sections")) {
            $err[] = 'Temaya özel sections/ klasörü kullanılamaz (PHP içerir). Yeni bölüm tipleri themes/_base/sections altına kodla eklenir.';
        }
        if ($theme === null || $demo === null) {
            return ['errors' => $err, 'warnings' => $warn];
        }

        $schemas = self::baseSchemas();
        self::checkTheme($theme, $schemas, $err, $warn);
        // colours chosen in Görünüm travel in demo.json "options" and override theme.json on import
        $demoColors = $demo['options']['colors'] ?? null;
        if (is_array($demoColors) && $demoColors) {
            $before = count($err);
            self::contrast($demoColors + (array)($theme['options']['colors'] ?? []), 'açık', $err);
            for ($i = $before; $i < count($err); $i++) {
                $err[$i] = str_replace('theme.json:', 'demo.json (options):', $err[$i]);
            }
        }
        self::checkDemo($demo, $theme, $schemas, $dir, $err, $warn);
        return ['errors' => $err, 'warnings' => $warn];
    }

    private static function checkTheme(array $t, array $schemas, array &$err, array &$warn): void
    {
        foreach (['name', 'category', 'version', 'description', 'schema_type'] as $k) {
            if (!is_string($t[$k] ?? null) || trim($t[$k]) === '') {
                $err[] = "theme.json: “{$k}” alanı eksik.";
            }
        }
        if (isset($t['version']) && !preg_match('/^\d+\.\d+\.\d+$/', (string)$t['version'])) {
            $err[] = 'theme.json: “version” 1.0.0 biçiminde olmalı.';
        }
        $colors = $t['options']['colors'] ?? null;
        if (!is_array($colors)) {
            $err[] = 'theme.json: options.colors eksik.';
            $colors = [];
        }
        foreach (self::COLOR_KEYS as $k) {
            if (!self::hex($colors[$k] ?? null)) {
                $err[] = "theme.json: options.colors.$k geçerli bir renk değil (#rrggbb).";
            }
        }
        self::contrast($colors, 'açık', $err);
        if (!empty($t['options']['dark']) && is_array($t['options']['dark'])) {
            self::contrast($t['options']['dark'], 'koyu', $err);
        }
        foreach (['heading', 'body'] as $k) {
            if (!is_string($t['options']['fonts'][$k] ?? null) || trim($t['options']['fonts'][$k]) === '') {
                $err[] = "theme.json: options.fonts.$k eksik.";
            }
        }
        if (!is_array($t['sections'] ?? null) || !$t['sections']) {
            $err[] = 'theme.json: “sections” listesi boş.';
        } else {
            foreach ($t['sections'] as $type) {
                if (!isset($schemas[$type])) {
                    $err[] = "theme.json: “{$type}” diye bir bölüm tipi yok.";
                }
            }
        }
        foreach ((array)($t['collections'] ?? []) as $key => $c) {
            if (!preg_match('/^[a-z0-9_]+$/', (string)$key) || !is_string($c['label'] ?? null)) {
                $err[] = "theme.json: “{$key}” koleksiyonunun anahtarı veya label alanı geçersiz.";
            }
            self::checkFields((array)($c['fields'] ?? []), "koleksiyon $key", $err);
        }
    }

    private static function checkFields(array $fields, string $where, array &$err): void
    {
        foreach ($fields as $f) {
            $type = (string)($f['type'] ?? '');
            if (!in_array($type, self::FIELD_TYPES, true)) {
                $err[] = "theme.json: $where içindeki “" . ($f['name'] ?? '?') . "” alanının tipi tanınmıyor: “{$type}”.";
            }
            if ($type === 'repeater') {
                self::checkFields((array)($f['fields'] ?? []), $where, $err);
            }
        }
    }

    private static function checkDemo(array $d, array $t, array $schemas, string $dir, array &$err, array &$warn): void
    {
        $allowed = array_flip((array)($t['sections'] ?? []));
        $pages = (array)($d['pages'] ?? []);
        if (!$pages) {
            $err[] = 'demo.json: hiç sayfa yok.';
        }
        $slugs = [];
        $homes = 0;
        $uids = [];
        foreach ($pages as $p) {
            $title = (string)($p['title'] ?? '');
            $slug = slugify((string)($p['slug'] ?? $title));
            if ($title === '' || $slug === '') {
                $err[] = 'demo.json: başlığı veya adresi olmayan sayfa var.';
                continue;
            }
            if (isset($slugs[$slug])) {
                $err[] = "demo.json: “{$slug}” sayfa adresi birden fazla sayfada kullanılmış.";
            }
            $slugs[$slug] = true;
            $homes += !empty($p['is_home']) ? 1 : 0;
            foreach ((array)($p['sections'] ?? []) as $i => $sec) {
                $type = (string)($sec['type'] ?? '');
                $at = "“{$title}” sayfası, " . ($i + 1) . ". bölüm ($type)";
                if (!isset($schemas[$type])) {
                    $err[] = "demo.json: $at: böyle bir bölüm tipi yok.";
                    continue;
                }
                if (!isset($allowed[$type])) {
                    $err[] = "demo.json: $at: bu bölüm theme.json “sections” listesinde izinli değil.";
                }
                $uid = $sec['uid'] ?? null;
                if (!valid_section_uid($uid)) {
                    $err[] = "demo.json: $at: geçerli bir uid yok (s_ + 10 hane, ör. s_3fa9c01b2e).";
                } elseif (isset($uids[$uid])) {
                    $err[] = "demo.json: $at: “{$uid}” uid'i birden fazla bölümde kullanılmış.";
                } else {
                    $uids[$uid] = true;
                }
                $known = array_merge(array_column((array)($schemas[$type]['fields'] ?? []), 'name'), self::COMMON_FIELDS);
                foreach (array_keys((array)($sec['data'] ?? [])) as $k) {
                    if (!in_array($k, $known, true)) {
                        $warn[] = "demo.json: $at: “{$k}” alanı bölüm şemasında yok, sitede görünmez.";
                    }
                }
            }
        }
        if ($pages && $homes !== 1) {
            $err[] = "demo.json: tam olarak bir ana sayfa (is_home) olmalı, $homes tane var.";
        }

        $collections = (array)($t['collections'] ?? []);
        $collSlugs = [];
        foreach ($collections as $key => $c) {
            $collSlugs[(string)($c['slug'] ?? $key)] = true;
        }
        foreach ((array)($d['items'] ?? []) as $coll => $rows) {
            if (!isset($collections[$coll])) {
                $err[] = "demo.json: “{$coll}” koleksiyonu theme.json'da tanımlı değil.";
            }
        }

        foreach ((array)($d['menus'] ?? []) as $loc => $items) {
            foreach ((array)$items as $m) {
                $url = (string)($m['url'] ?? '');
                if (!str_starts_with($url, '/')) {
                    continue; // external, tel:, mailto:, #anchor
                }
                $first = explode('/', trim((string)strtok($url, '#?'), '/'))[0];
                if ($first !== '' && !isset($slugs[$first]) && !isset($collSlugs[$first])) {
                    $err[] = "demo.json: “{$loc}” menüsündeki “{$url}” bağlantısı hiçbir sayfaya gitmiyor.";
                }
            }
        }

        self::checkImagesAll($d, $t, $schemas, $dir, $err);
    }

    /** Image values (fields of type image, logo/icon settings, SEO images) must be a file under demo-assets/ or an https address. */
    private static function checkImagesAll(array $d, array $t, array $schemas, string $dir, array &$err): void
    {
        foreach (['logo', 'favicon', 'app_icon', 'seo_default_image'] as $k) {
            self::checkImage($d['settings'][$k] ?? '', $dir, $err);
        }
        foreach ((array)($d['pages'] ?? []) as $p) {
            self::checkImage($p['seo']['image'] ?? '', $dir, $err);
            foreach ((array)($p['sections'] ?? []) as $sec) {
                self::checkImageFields((array)($schemas[$sec['type'] ?? '']['fields'] ?? []), (array)($sec['data'] ?? []), $dir, $err);
            }
        }
        foreach ((array)($d['items'] ?? []) as $coll => $rows) {
            foreach ((array)$rows as $row) {
                self::checkImageFields((array)($t['collections'][$coll]['fields'] ?? []), (array)($row['data'] ?? []), $dir, $err);
                self::checkImage($row['seo']['image'] ?? '', $dir, $err);
            }
        }
    }

    private static function checkImageFields(array $fields, array $data, string $dir, array &$err): void
    {
        foreach ($fields as $f) {
            $v = $data[$f['name'] ?? ''] ?? null;
            if (($f['type'] ?? '') === 'image') {
                self::checkImage($v, $dir, $err);
            } elseif (($f['type'] ?? '') === 'repeater' && is_array($v)) {
                foreach ($v as $row) {
                    self::checkImageFields((array)($f['fields'] ?? []), (array)$row, $dir, $err);
                }
            }
        }
    }

    private static function checkImage(mixed $v, string $dir, array &$err): void
    {
        if (!is_string($v) || $v === '' || str_starts_with($v, 'https://')) {
            return;
        }
        if (str_starts_with($v, 'demo-assets/') && !str_contains($v, '..')) {
            if (!is_file("$dir/$v")) {
                $err[] = "demo.json: “{$v}” görseli temada yok.";
            }
            return;
        }
        $err[] = "demo.json: “{$v}” görsel değeri demo-assets/… ya da https:// ile başlamalı (http:// ve uploads/ taşınamaz).";
    }

    private static function contrast(array $c, string $palette, array &$err): void
    {
        $pairs = [['text', 'bg', 'metin / arka plan'], ['muted', 'bg', 'soluk metin / arka plan']];
        foreach ($pairs as [$fg, $bg, $label]) {
            if (self::hex($c[$fg] ?? null) && self::hex($c[$bg] ?? null) && ($r = self::ratio($c[$fg], $c[$bg])) < self::MIN_CONTRAST) {
                $err[] = sprintf('theme.json: %s palette %s kontrastı %.2f, en az %.1f olmalı.', $palette, $label, $r, self::MIN_CONTRAST);
            }
        }
        $on = $c['on-primary'] ?? '#ffffff';
        if (self::hex($c['primary'] ?? null) && self::hex($on) && ($r = self::ratio($on, $c['primary'])) < self::MIN_CONTRAST) {
            $err[] = sprintf('theme.json: %s palette buton yazısı / ana renk kontrastı %.2f, en az %.1f olmalı (on-primary rengini ayarlayın).', $palette, $r, self::MIN_CONTRAST);
        }
    }

    public static function ratio(string $a, string $b): float
    {
        [$l1, $l2] = [self::luminance($a), self::luminance($b)];
        return (max($l1, $l2) + 0.05) / (min($l1, $l2) + 0.05);
    }

    private static function luminance(string $hex): float
    {
        $hex = ltrim($hex, '#');
        if (strlen($hex) === 3) {
            $hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
        }
        $ch = array_map(function ($i) use ($hex) {
            $v = hexdec(substr($hex, $i, 2)) / 255;
            return $v <= 0.03928 ? $v / 12.92 : (($v + 0.055) / 1.055) ** 2.4;
        }, [0, 2, 4]);
        return 0.2126 * $ch[0] + 0.7152 * $ch[1] + 0.0722 * $ch[2];
    }

    private static function hex(mixed $v): bool
    {
        return is_string($v) && (bool)preg_match('/^#([0-9a-f]{3}|[0-9a-f]{6})$/i', $v);
    }

    private static function json(string $file, array &$err): ?array
    {
        if (!is_file($file)) {
            $err[] = basename($file) . ' dosyası yok.';
            return null;
        }
        $d = json_decode((string)file_get_contents($file), true);
        if (!is_array($d)) {
            $err[] = basename($file) . ' geçerli JSON değil: ' . json_last_error_msg();
            return null;
        }
        return $d;
    }

    /** @return array<string, array> section type => schema, from themes/_base/sections */
    public static function baseSchemas(): array
    {
        $out = [];
        foreach (glob(THEMES . '/_base/sections/*/schema.json') ?: [] as $f) {
            $s = json_decode((string)file_get_contents($f), true);
            if (is_array($s)) {
                $out[basename(dirname($f))] = $s;
            }
        }
        return $out;
    }
}
