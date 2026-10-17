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
    /** Same rule as ThemePackage: no dots in the name (no x.php.jpg), raster formats only. */
    public const IMAGE_NAME = '/^[A-Za-z0-9_\-]+\.(jpg|jpeg|png|webp|gif)$/';
    private const URL_SETTINGS = ['header_cta_url', 'social_instagram', 'social_facebook', 'social_twitter', 'social_youtube'];
    private const MAX_TITLE = 200;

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
        foreach (glob("$dir/assets/*.css") ?: [] as $css) {
            if (preg_match('/@import|url\(\s*[\'"]?\s*(https?:)?\/\//i', (string)file_get_contents($css))) {
                $warn[] = 'assets/' . basename($css) . ': dış adres kullanılıyor (@import veya url(https://…)); ziyaretçi bilgisi üçüncü tarafa gider. Görseli demo-assets/ içine koyun.';
            }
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
                if (!is_string($type)) {
                    $err[] = 'theme.json: “sections” listesi yalnızca bölüm tipi adları (metin) içermeli.';
                } elseif (!isset($schemas[$type])) {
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
        $allowed = array_flip(array_filter((array)($t['sections'] ?? []), 'is_string'));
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
            if (mb_strlen($title) > self::MAX_TITLE) {
                $err[] = "demo.json: “{$slug}” sayfasının başlığı " . self::MAX_TITLE . ' karakterden uzun.';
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
                self::checkContent((array)($schemas[$type]['fields'] ?? []), (array)($sec['data'] ?? []), $at, $err);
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
            $cs = (string)($c['slug'] ?? $key);
            $collSlugs[$cs] = (string)$key;
            if (isset($slugs[$cs])) {
                $err[] = "demo.json: “{$cs}” sayfa adresi “{$key}” koleksiyonunun adresiyle çakışıyor.";
            }
        }
        $itemSlugs = [];
        foreach ((array)($d['items'] ?? []) as $coll => $rows) {
            if (!isset($collections[$coll])) {
                $err[] = "demo.json: “{$coll}” koleksiyonu theme.json'da tanımlı değil.";
                continue;
            }
            foreach ((array)$rows as $i => $row) {
                $at = "“{$coll}” koleksiyonu, " . ((int)$i + 1) . '. öğe';
                if (!is_array($row)) {
                    $err[] = "demo.json: {$at} bir nesne olmalı.";
                    continue;
                }
                $title = $row['title'] ?? null;
                if (!is_string($title) || trim($title) === '') {
                    $err[] = "demo.json: {$at}: başlık (title) eksik.";
                    continue;
                }
                if (mb_strlen($title) > self::MAX_TITLE) {
                    $err[] = "demo.json: {$at}: başlık " . self::MAX_TITLE . ' karakterden uzun.';
                }
                if (isset($row['data']) && !is_array($row['data'])) {
                    $err[] = "demo.json: {$at}: data bir nesne olmalı.";
                }
                $islug = slugify((string)($row['slug'] ?? $title));
                if (isset($itemSlugs[$coll][$islug])) {
                    $err[] = "demo.json: “{$coll}” koleksiyonunda “{$islug}” adresi birden fazla öğede kullanılmış.";
                }
                $itemSlugs[$coll][$islug] = true;
                self::checkContent((array)($collections[$coll]['fields'] ?? []), (array)($row['data'] ?? []), $at, $err);
            }
        }

        foreach ((array)($d['menus'] ?? []) as $loc => $items) {
            foreach ((array)$items as $m) {
                $url = (string)($m['url'] ?? '');
                if (!self::safeUrl($url)) {
                    $err[] = "demo.json: “{$loc}” menüsündeki “{$url}” bağlantısına izin verilmiyor.";
                    continue;
                }
                if (!str_starts_with($url, '/') || str_starts_with($url, '//')) {
                    continue; // external, tel:, mailto:, #anchor
                }
                $parts = array_values(array_filter(explode('/', (string)strtok($url, '#?')), 'strlen'));
                $ok = match (count($parts)) {
                    0 => true,
                    1 => isset($slugs[$parts[0]]) || isset($collSlugs[$parts[0]]),
                    2 => isset($collSlugs[$parts[0]]) && isset($itemSlugs[$collSlugs[$parts[0]]][$parts[1]]),
                    default => false,
                };
                if (!$ok) {
                    $err[] = "demo.json: “{$loc}” menüsündeki “{$url}” bağlantısı hiçbir sayfaya gitmiyor.";
                }
            }
        }

        $settings = (array)($d['settings'] ?? []);
        foreach (self::URL_SETTINGS as $k) {
            if (isset($settings[$k]) && !self::safeUrl((string)$settings[$k])) {
                $err[] = "demo.json: settings.{$k} bağlantısına izin verilmiyor (/sayfa, https://, tel: veya mailto: olmalı).";
            }
        }
        $map = (string)($settings['map_embed'] ?? '');
        if ($map !== '' && !preg_match('#^https://(www\.)?google\.[a-z.]+/maps/#', $map)) {
            $err[] = 'demo.json: settings.map_embed yalnızca Google Haritalar yerleştirme adresi (https://www.google.com/maps/…) olabilir.';
        }
        foreach (['color_scheme' => ['light', 'auto', 'toggle'], 'motion_level' => ['off', 'subtle', 'rich']] as $k => $allowed) {
            if (isset($settings[$k]) && !in_array($settings[$k], $allowed, true)) {
                $err[] = "demo.json: settings.{$k} şunlardan biri olmalı: " . implode(', ', $allowed) . '.';
            }
        }
        foreach (['booking_open', 'booking_close'] as $k) {
            if (isset($settings[$k]) && !preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', (string)$settings[$k])) {
                $err[] = "demo.json: settings.{$k} SS:DD biçiminde olmalı (ör. 09:30).";
            }
        }
        foreach (['booking_slot' => [10, 240], 'booking_capacity' => [1, 50], 'booking_notice' => [0, 168], 'booking_max_days' => [1, 365]] as $k => [$min, $max]) {
            if (isset($settings[$k]) && (!ctype_digit((string)$settings[$k]) || (int)$settings[$k] < $min || (int)$settings[$k] > $max)) {
                $err[] = "demo.json: settings.{$k} {$min}–{$max} arasında bir sayı olmalı.";
            }
        }
        for ($i = 1; $i <= 7; $i++) {
            if (isset($settings["booking_day_$i"]) && !in_array($settings["booking_day_$i"], ['0', '1'], true)) {
                $err[] = "demo.json: settings.booking_day_{$i} \"0\" ya da \"1\" olmalı.";
            }
        }
        if (($settings['color_scheme'] ?? 'light') !== 'light' && empty($t['options']['dark'])) {
            $err[] = 'demo.json: settings.color_scheme koyu mod istiyor ama theme.json içinde options.dark paleti yok.';
        }
        if (str_contains((string)($settings['custom_css'] ?? ''), '<')) {
            $err[] = 'demo.json: settings.custom_css içinde “<” karakteri kullanılamaz.';
        }

        self::checkImagesAll($d, $t, $schemas, $dir, $err);
        self::checkImageFiles($dir, $err);
    }

    /** richtext must already be clean HTML; url fields only allow safe schemes. Recurses into repeaters. */
    private static function checkContent(array $fields, array $data, string $at, array &$err): void
    {
        foreach ($fields as $f) {
            $name = (string)($f['name'] ?? '');
            $v = $data[$name] ?? null;
            $type = $f['type'] ?? '';
            if ($type === 'repeater' && is_array($v)) {
                foreach ($v as $row) {
                    self::checkContent((array)($f['fields'] ?? []), (array)$row, $at, $err);
                }
            } elseif ($type === 'richtext' && is_string($v) && self::unsafeHtml($v)) {
                $err[] = "demo.json: {$at}: “{$name}” alanında izin verilmeyen HTML var (script, olay özniteliği, style ya da javascript: bağlantısı).";
            } elseif ($type === 'url' && is_string($v) && !self::safeUrl($v)) {
                $err[] = "demo.json: {$at}: “{$name}” bağlantısına izin verilmiyor: “{$v}” (/sayfa, https://, tel: veya mailto: olmalı; javascript: ve data: kullanılamaz).";
            }
        }
    }

    public static function unsafeHtml(string $v): bool
    {
        return clean_html($v) !== $v || (bool)preg_match('/(javascript|vbscript|data)\s*:/i', html_entity_decode($v, ENT_QUOTES | ENT_HTML5));
    }

    public static function safeUrl(string $v): bool
    {
        $v = trim($v);
        if (preg_match('/^([a-z][a-z0-9+.\-]*):/i', $v, $m)) {
            return in_array(strtolower($m[1]), ['http', 'https', 'tel', 'mailto'], true);
        }
        return !preg_match('/[\x00-\x1f<>"]/', $v);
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
        if (str_starts_with($v, 'demo-assets/')) {
            if (!preg_match(self::IMAGE_NAME, substr($v, 12))) {
                $err[] = "demo.json: “{$v}” görsel adı geçersiz (yalnızca harf, rakam, tire; jpg, png, webp veya gif; SVG ve çift uzantı kullanılamaz).";
            } elseif (!is_file("$dir/$v")) {
                $err[] = "demo.json: “{$v}” görseli temada yok.";
            }
            return;
        }
        $err[] = "demo.json: “{$v}” görsel değeri demo-assets/… ya da https:// ile başlamalı (http:// ve uploads/ taşınamaz).";
    }

    /** Every file in demo-assets/ and the preview must be a real raster image with an allowed name. */
    private static function checkImageFiles(string $dir, array &$err): void
    {
        foreach (glob("$dir/preview.{jpg,jpeg,png,webp}", GLOB_BRACE) ?: [] as $f) {
            if (!self::isImage($f)) {
                $err[] = 'Önizleme görseli (' . basename($f) . ') geçerli bir görsel değil.';
            }
        }
        foreach (is_dir("$dir/demo-assets") ? (scandir("$dir/demo-assets") ?: []) : [] as $name) {
            if ($name === '.' || $name === '..') {
                continue;
            }
            $f = "$dir/demo-assets/$name";
            if (is_dir($f) || !preg_match(self::IMAGE_NAME, $name)) {
                $err[] = "demo-assets/{$name}: bu klasörde yalnızca jpg, png, webp veya gif görseller olabilir (çift uzantı yok).";
            } elseif (!self::isImage($f)) {
                $err[] = "demo-assets/{$name} geçerli bir görsel değil.";
            }
        }
    }

    private static function isImage(string $file): bool
    {
        $info = @getimagesize($file);
        return is_array($info) && in_array($info[2] ?? 0, [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_GIF, IMAGETYPE_WEBP], true);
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
