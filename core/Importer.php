<?php
declare(strict_types=1);

/**
 * Imports a theme's demo.json: settings, pages (with sections), menus and collection items.
 * Image references:
 *   "demo-assets/x.jpg"  -> copied from themes/<slug>/demo-assets into the media library
 *   "https://..."        -> optionally downloaded into the media library
 */
final class Importer
{
    public const SETTING_KEYS = [
        'site_title', 'tagline', 'logo', 'favicon', 'phone', 'email', 'address', 'whatsapp', 'working_hours',
        'map_embed', 'meta_description', 'footer_text', 'social_instagram', 'social_facebook', 'social_twitter', 'social_youtube',
        'header_cta_text', 'header_cta_url', 'custom_css', 'seo_sep', 'seo_title_home', 'seo_title_page', 'seo_title_item', 'seo_default_image',
        'biz_type', 'biz_price_range', 'biz_city', 'biz_district', 'biz_postal', 'biz_lat', 'biz_lng', 'biz_hours', 'mobile_app', 'mobile_action', 'app_name', 'app_icon',
        'color_scheme', 'motion_level',
        'booking_open', 'booking_close', 'booking_slot', 'booking_capacity', 'booking_notice', 'booking_max_days',
        'booking_day_1', 'booking_day_2', 'booking_day_3', 'booking_day_4', 'booking_day_5', 'booking_day_6', 'booking_day_7',
    ];

    private string $slug;
    private bool $download;
    private array $imageMap = [];
    public array $log = [];

    public function __construct(string $slug, bool $downloadImages = true)
    {
        if (!Theme::exists($slug)) {
            throw new RuntimeException('Tema bulunamadı: ' . $slug);
        }
        $this->slug = $slug;
        $this->download = $downloadImages;
    }

    public static function demoData(string $slug): array
    {
        $f = THEMES . "/$slug/demo.json";
        $d = is_file($f) ? json_decode((string)file_get_contents($f), true) : null;
        if (!is_array($d)) {
            throw new RuntimeException("Demo içeriği okunamadı ($slug/demo.json).");
        }
        return $d;
    }

    /** @param array $overrides settings that win over demo values (e.g. site title from installer) */
    public function run(bool $replaceContent = true, array $overrides = []): void
    {
        @set_time_limit(300);
        $d = self::demoData($this->slug);
        $now = date('Y-m-d H:i:s');

        // Download every remote image up-front, in parallel
        if ($this->download) {
            $remote = [];
            $this->collect($d, $remote);
            $this->imageMap = Media::fetchMany($remote);
            $this->log[] = count($this->imageMap) . '/' . count(array_unique($remote)) . ' demo görseli indirildi';
        }

        if ($replaceContent) {
            DB::query('DELETE FROM {pages}');
            DB::query('DELETE FROM {items}');
            DB::query('DELETE FROM {menus}');
        }

        Settings::set('theme', $this->slug);
        Settings::set('theme_options_' . $this->slug, []);

        foreach (array_merge($d['settings'] ?? [], $overrides) as $k => $v) {
            if (in_array($k, self::SETTING_KEYS, true)) {
                Settings::set($k, in_array($k, ['logo', 'favicon', 'app_icon', 'seo_default_image'], true) ? $this->image((string)$v) : self::sanitizeSetting($k, $v));
            }
        }
        if (!empty($d['options']) && is_array($d['options'])) {
            Settings::set('theme_options_' . $this->slug, $d['options']);
        }

        foreach ($d['pages'] ?? [] as $i => $p) {
            $slug = slugify($p['slug'] ?? $p['title']);
            if ($replaceContent === false && DB::value('SELECT id FROM {pages} WHERE slug = ?', [$slug])) {
                $slug .= '-' . substr(bin2hex(random_bytes(2)), 0, 4);
            }
            DB::insert('pages', [
                'title' => $p['title'], 'slug' => $slug, 'status' => $p['status'] ?? 'published',
                'is_home' => !empty($p['is_home']) ? 1 : 0,
                'sections' => json_encode(array_map([$this, 'sanitizeSection'], $this->walk(with_section_uids($p['sections'] ?? []))), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                'meta_title' => $p['meta_title'] ?? null, 'meta_description' => $p['meta_description'] ?? null,
                'seo' => !empty($p['seo']) ? json_encode($this->walk($p['seo']), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : null,
                'sort' => $i, 'updated_at' => $now, 'created_at' => $now,
            ]);
        }
        $this->log[] = count($d['pages'] ?? []) . ' sayfa oluşturuldu';

        foreach ($d['menus'] ?? [] as $loc => $menuItems) {
            DB::query('REPLACE INTO {menus} (location, items) VALUES (?, ?)', [$loc, json_encode($menuItems, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)]);
        }

        $n = 0;
        foreach ($d['items'] ?? [] as $coll => $rows) {
            foreach ($rows as $i => $row) {
                $slug = slugify($row['slug'] ?? $row['title']);
                while (DB::value('SELECT id FROM {items} WHERE collection = ? AND slug = ?', [$coll, $slug])) {
                    $slug .= '-' . random_int(2, 99);
                }
                DB::insert('items', [
                    'collection' => $coll, 'title' => $row['title'], 'slug' => $slug,
                    'data' => json_encode($this->sanitizeItem((string)$coll, $this->walk($row['data'] ?? [])), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                    'seo' => !empty($row['seo']) ? json_encode($this->walk($row['seo']), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : null,
                    'status' => $row['status'] ?? 'published', 'sort' => $i, 'updated_at' => $now, 'created_at' => $now,
                ]);
                $n++;
            }
        }
        $this->log[] = "$n koleksiyon öğesi eklendi";
        DemoSync::remember($this->slug, DemoSync::demoKeys($d));
    }

    /** Processes images in one piece of demo data (a page, section or item): remote ones are downloaded, demo-assets/ copied to the media library. */
    public function prepare(array $data): array
    {
        if ($this->download) {
            $remote = [];
            $this->collect($data, $remote);
            $remote = array_values(array_diff(array_unique($remote), array_keys($this->imageMap)));
            if ($remote) {
                $this->imageMap += Media::fetchMany($remote);
            }
        }
        return $this->walk($data);
    }

    /**
     * Demo content is not trusted blindly: richtext is cleaned, unsafe links dropped (same rules the admin panel
     * applies on save), so a bad demo.json cannot put script on a customer site even if it slipped past ThemeCheck.
     */
    public function sanitizeSection(array $sec): array
    {
        $fields = Theme::sectionSchemas($this->slug)[$sec['type'] ?? '']['fields'] ?? [];
        $sec['data'] = self::sanitizeFields($fields, (array)($sec['data'] ?? []));
        return $sec;
    }

    public function sanitizeItem(string $collection, array $data): array
    {
        return self::sanitizeFields(Theme::collections($this->slug)[$collection]['fields'] ?? [], $data);
    }

    private static function sanitizeFields(array $fields, array $data): array
    {
        foreach ($fields as $f) {
            $k = (string)($f['name'] ?? '');
            if (!isset($data[$k])) {
                continue;
            }
            $type = $f['type'] ?? '';
            if ($type === 'repeater' && is_array($data[$k])) {
                $data[$k] = array_map(fn($row) => is_array($row) ? self::sanitizeFields((array)($f['fields'] ?? []), $row) : [], $data[$k]);
            } elseif ($type === 'richtext' && is_string($data[$k])) {
                $data[$k] = self::cleanRichtext($data[$k]);
            } elseif ($type === 'url' && is_string($data[$k]) && !ThemeCheck::safeUrl($data[$k])) {
                $data[$k] = '';
            }
        }
        return $data;
    }

    public static function cleanRichtext(string $html): string
    {
        $html = clean_html($html);
        if (ThemeCheck::unsafeHtml($html)) {
            $html = strip_tags($html, '<p><br><strong><b><em><i><u><ul><ol><li><h2><h3><h4><blockquote>'); // drop links and spans that still carry a scheme
            $html = (string)preg_replace('/\s+[a-z\-]+\s*=\s*("[^"]*"|\'[^\']*\'|[^\s>]+)/i', '', $html);
        }
        return $html;
    }

    private static function sanitizeSetting(string $key, mixed $v): mixed
    {
        if (!is_string($v)) {
            return $v;
        }
        return match (true) {
            $key === 'map_embed' => preg_match('#^https://(www\.)?google\.[a-z.]+/maps/#', $v) ? $v : '',
            $key === 'custom_css' => str_replace('<', '', $v),
            in_array($key, ['header_cta_url', 'social_instagram', 'social_facebook', 'social_twitter', 'social_youtube'], true) => ThemeCheck::safeUrl($v) ? $v : '',
            default => $v,
        };
    }

    /** Gather remote image URLs under image-like keys. */
    private function collect(array $data, array &$out, string $parentKey = ''): void
    {
        foreach ($data as $k => $v) {
            $key = is_string($k) ? $k : $parentKey;
            if (is_array($v)) {
                $this->collect($v, $out, $key);
            } elseif (is_string($v) && self::isImageKey($key) && preg_match('#^https?://#i', $v)) {
                $out[] = $v;
            }
        }
    }

    private static function isImageKey(string $k): bool
    {
        return (bool)preg_match('/(image|logo|favicon|photo|avatar|background|bg|picture)/i', $k);
    }

    /** Recursively process image-like keys. */
    private function walk(array $data): array
    {
        foreach ($data as $k => $v) {
            if (is_array($v)) {
                $data[$k] = $this->walk($v);
            } elseif (is_string($v) && is_string($k) && self::isImageKey($k)) {
                $data[$k] = $this->image($v);
            }
        }
        return $data;
    }

    private function image(string $v): string
    {
        $v = trim($v);
        if ($v === '' || isset($this->imageMap[$v])) {
            return $this->imageMap[$v] ?? '';
        }
        $result = $v;
        if (str_starts_with($v, 'demo-assets/') && !str_contains($v, '..')) {
            $src = THEMES . '/' . $this->slug . '/' . $v;
            if (is_file($src)) {
                try {
                    $result = Media::store($src, basename($v))['path'];
                } catch (Throwable) {
                    $result = 'themes/' . $this->slug . '/' . $v;
                }
            }
        }
        return $this->imageMap[$v] = $result;
    }
}
