<?php
declare(strict_types=1);

/**
 * Demo showcase: lists every theme in themes/ automatically and lets visitors browse
 * a live preview of each demo (desktop / tablet / mobile) without installing it.
 *   /demolar            gallery
 *   /demolar/<slug>     device viewer with toolbar
 *   /demo/<slug>/...    the live demo itself (rendered by DemoPreview)
 * Visibility (Ayarlar > Demo vitrini): off | admin (default) | public. Always open before installation.
 */
final class Showcase
{
    public const NEW_DAYS = 21;

    public static function dispatch(string $path): never
    {
        self::guard();
        $parts = explode('/', $path, 3);
        $slug = $parts[1] ?? '';

        if ($parts[0] === 'demo') {
            if (!Theme::exists($slug)) {
                abort(404);
            }
            if (!isset($parts[2]) && !str_ends_with(parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH) ?: '', '/')) {
                redirect(url("demo/$slug/"));
            }
            DemoPreview::start($slug);
            DemoPreview::dispatch($parts[2] ?? '');
        }

        header('X-Robots-Tag: ' . (self::visibility() === 'public' ? 'index, follow' : 'noindex, nofollow'));
        if ($slug === '') {
            self::render('gallery', ['demos' => self::demos()]);
        }
        if (!Theme::exists($slug)) {
            abort(404);
        }
        $demo = array_values(array_filter(self::demos(), fn($d) => $d['slug'] === $slug))[0] ?? null;
        if (!$demo) {
            abort(404);
        }
        self::render('viewer', ['demo' => $demo, 'demos' => self::demos()]);
    }

    public static function visibility(): string
    {
        if (!INSTALLED) {
            return 'public';
        }
        $v = (string)Settings::get('showcase_visibility', 'admin');
        return in_array($v, ['off', 'admin', 'public'], true) ? $v : 'admin';
    }

    private static function guard(): void
    {
        $v = self::visibility();
        if ($v === 'off' || ($v === 'admin' && !Auth::isAdmin())) {
            http_response_code(404);
            exit('<!doctype html><meta charset="utf-8"><title>Bulunamadı</title><p style="font-family:system-ui;padding:40px">Sayfa bulunamadı.</p>');
        }
    }

    /** All demos, newest first. A theme appears here as soon as its folder has theme.json + demo.json. */
    public static function demos(): array
    {
        $out = [];
        foreach (Theme::all() as $t) {
            $dir = THEMES . '/' . $t['slug'];
            if (!is_file("$dir/demo.json")) {
                continue;
            }
            $demo = json_decode((string)file_get_contents("$dir/demo.json"), true) ?: [];
            $updated = max(filemtime("$dir/demo.json"), filemtime("$dir/theme.json"), is_file("$dir/assets/style.css") ? filemtime("$dir/assets/style.css") : 0);
            $items = 0;
            foreach ($demo['items'] ?? [] as $rows) {
                $items += count($rows);
            }
            $out[] = $t + [
                'preview' => Theme::previewUrl($t['slug']),
                'updated' => $updated,
                'is_new' => $updated > time() - self::NEW_DAYS * 86400,
                'pages' => array_map(fn($p) => ['title' => $p['title'], 'slug' => !empty($p['is_home']) ? '' : slugify($p['slug'] ?? $p['title'])], $demo['pages'] ?? []),
                'item_count' => $items,
                'site_title' => $demo['settings']['site_title'] ?? $t['name'],
            ];
        }
        usort($out, fn($a, $b) => $b['updated'] <=> $a['updated']);
        return $out;
    }

    /** Where "use this demo" goes: installer, admin import, or the site owner's WhatsApp. */
    public static function ctaFor(array $demo): array
    {
        if (!INSTALLED) {
            return ['href' => url('install/?step=1&theme=' . rawurlencode($demo['slug'])), 'label' => 'Bu demoyla kur', 'external' => false];
        }
        if (Auth::check() && Auth::isAdmin()) {
            return ['href' => admin_url('themes') . '?import=' . rawurlencode($demo['slug']), 'label' => 'Bu demoyu kur', 'external' => false];
        }
        $wa = (string)Settings::get('whatsapp', '');
        if ($wa !== '') {
            return ['href' => whatsapp_href($wa, 'Merhaba, "' . $demo['name'] . '" demosuyla ilgileniyorum.'), 'label' => 'Bu tasarımı istiyorum', 'external' => true];
        }
        $phone = (string)Settings::get('phone', '');
        return $phone !== '' ? ['href' => phone_href($phone), 'label' => 'Bilgi al', 'external' => false] : [];
    }

    public static function brand(): string
    {
        return INSTALLED ? (string)Settings::get('site_title', 'TemaCMS') : 'TemaCMS';
    }

    private static function render(string $view, array $vars): never
    {
        echo render_file(CORE . "/showcase/$view.php", $vars);
        exit;
    }
}
