<?php
declare(strict_types=1);

/**
 * Theme engine.
 *  themes/_base/            shared section library + default templates
 *  themes/<slug>/theme.json theme meta, design options, collections, allowed sections
 *  themes/<slug>/demo.json  demo content imported at install
 *  themes/<slug>/sections/<type>/{schema.json,view.php}  overrides or theme-only sections
 */
final class Theme
{
    private static array $metaCache = [];
    public static ?array $currentPage = null;
    /** Above-the-fold image to preload (set by the first hero section). */
    public static ?array $preload = null;

    public static function preloadTag(): string
    {
        $p = self::$preload;
        if (!$p || empty($p['href'])) {
            return '';
        }
        return '<link rel="preload" as="image" href="' . e($p['href']) . '"'
            . (!empty($p['srcset']) ? ' imagesrcset="' . e($p['srcset']) . '" imagesizes="' . e($p['sizes'] ?? '100vw') . '"' : '')
            . ' fetchpriority="high">' . "\n";
    }

    public static function active(): string
    {
        $slug = (string)Settings::get('theme', '');
        return self::exists($slug) ? $slug : (self::all()[0]['slug'] ?? '_base');
    }

    public static function exists(string $slug): bool
    {
        return $slug !== '' && $slug !== '_base' && preg_match('/^[a-z0-9\-]+$/', $slug) && is_file(THEMES . "/$slug/theme.json");
    }

    public static function meta(?string $slug = null): array
    {
        $slug ??= self::active();
        if (!isset(self::$metaCache[$slug])) {
            $file = THEMES . "/$slug/theme.json";
            $m = is_file($file) ? json_decode((string)file_get_contents($file), true) : [];
            $m = is_array($m) ? $m : [];
            $m['slug'] = $slug;
            $m += ['name' => $slug, 'version' => '1.0.0', 'description' => '', 'category' => '', 'collections' => [], 'options' => [], 'sections' => []];
            self::$metaCache[$slug] = $m;
        }
        return self::$metaCache[$slug];
    }

    /** @return array<int,array> */
    public static function all(): array
    {
        $out = [];
        foreach (glob(THEMES . '/*/theme.json') ?: [] as $f) {
            $slug = basename(dirname($f));
            if ($slug === '_base') {
                continue;
            }
            $out[] = self::meta($slug);
        }
        usort($out, fn($a, $b) => strcmp($a['name'], $b['name']));
        return $out;
    }

    public static function previewUrl(string $slug): string
    {
        foreach (['preview.jpg', 'preview.png', 'preview.webp', 'preview.svg'] as $f) {
            if (is_file(THEMES . "/$slug/$f")) {
                return url("themes/$slug/$f");
            }
        }
        return '';
    }

    /* ---------- Collections ---------- */
    public static function collections(?string $slug = null): array
    {
        return self::meta($slug)['collections'] ?? [];
    }

    public static function collection(string $key): ?array
    {
        $c = self::collections()[$key] ?? null;
        if ($c) {
            $c['key'] = $key;
            $c['slug'] ??= $key;
        }
        return $c;
    }

    /* ---------- Sections ---------- */
    public static function sectionSchemas(?string $slug = null): array
    {
        $slug ??= self::active();
        $schemas = [];
        foreach ([THEMES . '/_base/sections', THEMES . "/$slug/sections"] as $dir) {
            foreach (glob($dir . '/*/schema.json') ?: [] as $f) {
                $type = basename(dirname($f));
                $s = json_decode((string)file_get_contents($f), true);
                if (is_array($s)) {
                    $s['type'] = $type;
                    $schemas[$type] = $s;
                }
            }
        }
        $allowed = self::meta($slug)['sections'] ?? [];
        if ($allowed) {
            $schemas = array_intersect_key($schemas, array_flip($allowed));
            // keep theme order
            $ordered = [];
            foreach ($allowed as $t) {
                if (isset($schemas[$t])) {
                    $ordered[$t] = $schemas[$t];
                }
            }
            $schemas = $ordered;
        }
        return $schemas;
    }

    private static function resolve(string $rel): ?string
    {
        $slug = self::active();
        foreach ([THEMES . "/$slug/$rel", THEMES . "/_base/$rel"] as $f) {
            if (is_file($f)) {
                return $f;
            }
        }
        return null;
    }

    public static function renderSection(array $section, int $index = 0): string
    {
        $type = preg_replace('/[^a-z0-9_\-]/', '', (string)($section['type'] ?? ''));
        $file = self::resolve("sections/$type/view.php");
        if (!$file) {
            return '';
        }
        $s = is_array($section['data'] ?? null) ? $section['data'] : [];
        $id = !empty($s['anchor']) ? slugify((string)$s['anchor']) : "s-$index-$type";
        return render_file($file, ['s' => $s, 'section_id' => $id, 'index' => $index, 'type' => $type]);
    }

    public static function partial(string $name, array $vars = []): string
    {
        $file = self::resolve("templates/$name.php");
        return $file ? render_file($file, $vars) : '';
    }

    /** Wrap content in the theme layout. */
    public static function layout(string $content, array $meta = []): string
    {
        $file = self::resolve('templates/layout.php');
        return render_file($file, ['content' => $content, 'meta' => $meta]);
    }

    public static function renderPage(array $page): string
    {
        self::$currentPage = $page;
        $sections = json_decode($page['sections'] ?: '[]', true) ?: [];
        $visible = array_values(array_filter($sections, fn($x) => empty($x['hidden'])));
        $first = $visible[0] ?? [];
        // transparent header over a full-bleed first section
        $overlay = (($first['type'] ?? '') === 'hero' && ($first['data']['layout'] ?? '') === 'cover' && !empty($first['data']['image']))
            || (($first['type'] ?? '') === 'page_header' && !empty($first['data']['image']));
        $html = '';
        foreach ($sections as $i => $sec) {
            if (!empty($sec['hidden'])) {
                continue;
            }
            $html .= self::renderSection($sec, $i);
        }
        return self::layout($html, [
            'seo' => ['type' => $page['is_home'] ? 'home' : 'page', 'page' => $page, 'sections' => $visible],
            'overlay' => $overlay,
        ]);
    }

    public static function renderItem(array $coll, array $item): string
    {
        $item['data'] = json_decode($item['data'] ?: '{}', true) ?: [];
        $html = self::partial('item', ['coll' => $coll, 'item' => $item]);
        return self::layout($html, ['seo' => ['type' => 'item', 'item' => $item, 'coll' => $coll]]);
    }

    /** /blog listing (one page of posts). */
    public static function renderBlog(array $data): string
    {
        $desc = (string)setting('blog_description', '');
        return self::layout(self::partial('blog', $data), ['seo' => ['type' => 'blog', 'paged' => $data['page'] ?? 1, 'page' => [
            'title' => Blog::title(), 'seo' => $desc !== '' ? json_encode(['description' => $desc], JSON_UNESCAPED_UNICODE) : null,
        ]]]);
    }

    public static function renderPost(array $post): string
    {
        return self::layout(self::partial('post', ['post' => $post]), ['seo' => Blog::seoContext($post)]);
    }

    public static function renderNotFound(): string
    {
        return self::layout(self::partial('404'), ['seo' => ['type' => '404']]);
    }

    /* ---------- Design options ---------- */
    public static function options(): array
    {
        $defaults = self::meta()['options'] ?? [];
        $saved = Settings::get('theme_options_' . self::active(), []);
        return array_replace_recursive($defaults, is_array($saved) ? $saved : []);
    }

    public static function headAssets(): string
    {
        $ver = APP_VERSION . '-' . (self::meta()['version'] ?? '1');
        $out = self::fontLinks();
        $out .= '<link rel="stylesheet" href="' . url('themes/_base/assets/base.css') . '?v=' . e($ver) . '">';
        $out .= '<link rel="stylesheet" href="' . url('themes/_base/assets/mobile.css') . '?v=' . e($ver) . '" media="(max-width: 860px)">';
        if (is_file(THEMES . '/' . self::active() . '/assets/style.css')) {
            $out .= '<link rel="stylesheet" href="' . url('themes/' . self::active() . '/assets/style.css') . '?v=' . e($ver) . '">';
        }
        $out .= self::cssVars();
        $custom = (string)Settings::get('custom_css', '');
        if ($custom !== '') {
            // "<" can never appear in CSS output: CSS-escaped, so no tag (</style>) can be formed
            $out .= '<style>' . str_replace('<', '\\3c ', $custom) . '</style>';
        }
        return $out;
    }

    /** Google Fonts links for the theme's chosen fonts. */
    public static function fontLinks(): string
    {
        $families = [];
        foreach (self::options()['fonts'] ?? [] as $v) {
            $v = preg_replace('/[^A-Za-z0-9 ]/', '', (string)$v);
            if ($v !== '') {
                $families[$v] = true;
            }
        }
        if (!$families) {
            return '';
        }
        $q = implode('&', array_map(fn($f) => 'family=' . str_replace(' ', '+', $f) . ':wght@400;500;600;700', array_keys($families)));
        return '<link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>'
            . '<link rel="stylesheet" href="https://fonts.googleapis.com/css2?' . e($q) . '&display=swap">';
    }

    /** <style> with :root --c-* colour and --f-* font variables from the theme's design options. */
    public static function cssVars(): string
    {
        $o = self::options();
        $css = ':root{';
        foreach ($o['colors'] ?? [] as $k => $v) {
            if (preg_match('/^#[0-9a-fA-F]{3,8}$/', (string)$v)) {
                $css .= '--c-' . preg_replace('/[^a-z0-9\-]/', '', $k) . ':' . $v . ';';
            }
        }
        foreach ($o['fonts'] ?? [] as $k => $v) {
            $v = preg_replace('/[^A-Za-z0-9 ]/', '', (string)$v);
            if ($v !== '') {
                $css .= '--f-' . preg_replace('/[^a-z0-9\-]/', '', $k) . ":'$v',system-ui,sans-serif;";
            }
        }
        $css .= '}';
        // optional dark palette (theme.json options.dark), shown per Görünüm > Koyu mod
        $scheme = self::colorScheme();
        if ($scheme !== 'light') {
            $dark = 'color-scheme:dark;';
            foreach (self::meta()['options']['dark'] ?? [] as $k => $v) {
                if (preg_match('/^#[0-9a-fA-F]{3,8}$/', (string)$v)) {
                    $dark .= '--c-' . preg_replace('/[^a-z0-9\-]/', '', $k) . ':' . $v . ';';
                }
            }
            $css .= '@media (prefers-color-scheme:dark){:root:not([data-scheme=light]){' . $dark . '}}';
            if ($scheme === 'toggle') {
                $css .= ':root[data-scheme=dark]{' . $dark . '}';
            }
        }
        return '<style>' . $css . '</style>';
    }

    /** light (off) | auto (follow the device) | toggle (visitor can switch). Needs a dark palette in theme.json. */
    public static function colorScheme(): string
    {
        $v = (string)setting('color_scheme', 'light');
        if (empty(self::meta()['options']['dark'])) {
            return 'light';
        }
        return in_array($v, ['auto', 'toggle'], true) ? $v : 'light';
    }
}

/* ---------- Template helpers ---------- */

function items(string $collection, int $limit = 0, string $category = ''): array
{
    if (DemoPreview::active()) {
        $rows = DemoPreview::items($collection);
        if ($category !== '') {
            $rows = array_values(array_filter($rows, fn($r) => ($r['data']['category'] ?? '') === $category));
        }
        return $limit > 0 ? array_slice($rows, 0, $limit) : $rows;
    }
    $sql = 'SELECT * FROM {items} WHERE collection = ? AND status = "published"';
    $params = [$collection];
    $sql .= ' ORDER BY sort ASC, id ASC';
    if ($limit > 0 && $category === '') {
        $sql .= ' LIMIT ' . (int)$limit;
    }
    $rows = DB::all($sql, $params);
    foreach ($rows as &$r) {
        $r['data'] = json_decode($r['data'] ?: '{}', true) ?: [];
    }
    unset($r);
    if ($category !== '') {
        $rows = array_values(array_filter($rows, fn($r) => ($r['data']['category'] ?? '') === $category));
        if ($limit > 0) {
            $rows = array_slice($rows, 0, $limit);
        }
    }
    return $rows;
}

function item_url(string $collection, array $item): string
{
    $c = Theme::collection($collection);
    return url(($c['slug'] ?? $collection) . '/' . $item['slug']);
}

function menu(string $location): array
{
    if (DemoPreview::active()) {
        return DemoPreview::menu($location);
    }
    $json = DB::value('SELECT items FROM {menus} WHERE location = ?', [$location]);
    return $json ? (json_decode($json, true) ?: []) : [];
}

/** Icon for a menu link: explicit icon, otherwise guessed from the address/label. */
function menu_icon(array $m): string
{
    if (!empty($m['icon'])) {
        return (string)$m['icon'];
    }
    $u = mb_strtolower(($m['url'] ?? '') . ' ' . ($m['label'] ?? ''));
    $map = [
        'home' => ['ana sayfa', 'anasayfa'], 'calendar' => ['rezervasyon', 'randevu'], 'mail' => ['iletisim', 'iletişim'],
        'info' => ['hakkimizda', 'hakkımızda', 'hakkinda'], 'utensils' => ['menu', 'menü'], 'wrench' => ['hizmet'],
        'flower' => ['urun', 'ürün', 'cicek', 'çiçek'], 'image' => ['galeri'], 'users' => ['ekip'], 'tag' => ['fiyat', 'paket'],
    ];
    if (trim($m['url'] ?? '') === '/') {
        return 'home';
    }
    foreach ($map as $icon => $needles) {
        foreach ($needles as $n) {
            if (str_contains($u, $n)) {
                return $icon;
            }
        }
    }
    return 'grid';
}

/** Primary action of the mobile tab bar: WhatsApp, phone or the header button. */
function mobile_action(): ?array
{
    $pref = (string)setting('mobile_action', 'auto');
    $wa = (string)setting('whatsapp', '');
    $phone = (string)setting('phone', '');
    if (($pref === 'auto' || $pref === 'whatsapp') && $wa !== '') {
        return ['href' => whatsapp_href($wa, 'Merhaba, ' . setting('site_title') . ' web sitenizden ulaşıyorum.'), 'icon' => 'whatsapp', 'label' => 'Yaz', 'external' => true, 'class' => 'is-wa'];
    }
    if (($pref === 'auto' || $pref === 'phone' || $pref === 'whatsapp') && $phone !== '') {
        return ['href' => phone_href($phone), 'icon' => 'phone', 'label' => 'Ara', 'external' => false, 'class' => ''];
    }
    if ($pref !== 'none' && ($cta = (string)setting('header_cta_text', '')) !== '') {
        return ['href' => url((string)setting('header_cta_url', '#')), 'icon' => 'calendar', 'label' => mb_strimwidth($cta, 0, 12, '…'), 'external' => false, 'class' => ''];
    }
    return null;
}

function mobile_app_enabled(): bool
{
    return setting('mobile_app', '1') !== '0';
}

/** Body classes for Ayarlar → Hareket: motion-off | motion-subtle | motion-rich, plus motion-inertia. */
function motion_classes(): string
{
    $level = (string)setting('motion_level', 'subtle');
    $level = in_array($level, ['off', 'subtle', 'rich'], true) ? $level : 'subtle';
    return 'motion-' . $level . ($level !== 'off' && setting('motion_inertia', '0') === '1' ? ' motion-inertia' : '');
}

function is_current_url(string $href): bool
{
    $path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
    return rtrim($path, '/') === rtrim(url($href), '/');
}

/** Visual breadcrumb (same trail as the BreadcrumbList schema). */
function breadcrumb_html(array $ctx): string
{
    $trail = Seo::breadcrumbs($ctx);
    if (count($trail) < 2) {
        return '';
    }
    $h = '<nav class="breadcrumb" aria-label="Sayfa yolu"><ol>';
    $last = count($trail) - 1;
    foreach ($trail as $i => [$name, $href]) {
        $h .= '<li>' . ($i < $last ? '<a href="' . e($href) . '">' . e($name) . '</a>' : '<span aria-current="page">' . e($name) . '</span>') . '</li>';
    }
    return $h . '</ol></nav>';
}

/** Standard section heading: eyebrow, title, subtitle. */
function section_head(array $s): string
{
    if (empty($s['eyebrow']) && empty($s['title']) && empty($s['subtitle'])) {
        return '';
    }
    $layout = in_array($s['head_layout'] ?? '', ['left', 'split'], true) ? $s['head_layout'] : 'center';
    $h = '<div class="section-head section-head-' . $layout . ' reveal"><div class="section-head-main">';
    if (!empty($s['eyebrow'])) {
        $h .= '<span class="eyebrow">' . e($s['eyebrow']) . '</span>';
    }
    if (!empty($s['title'])) {
        $h .= '<h2>' . hl($s['title']) . '</h2>';
    }
    $h .= '</div>';
    if (!empty($s['subtitle'])) {
        $h .= '<p class="lead">' . nl2br(e($s['subtitle'])) . '</p>';
    }
    return $h . '</div>';
}

/** Current request path relative to the install folder, without slashes. */
function current_path(): string
{
    $p = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
    if (base_path() !== '' && str_starts_with($p, base_path())) {
        $p = substr($p, strlen(base_path()));
    }
    return trim($p, '/');
}

function section_bg(array $s): string
{
    $cls = [];
    if (!empty($s['background']) && $s['background'] !== 'default') {
        $cls[] = 'bg-' . preg_replace('/[^a-z]/', '', (string)$s['background']);
    }
    return implode(' ', $cls);
}

function social_links(): array
{
    $out = [];
    foreach (['instagram', 'facebook', 'twitter', 'youtube'] as $k) {
        $v = trim((string)setting('social_' . $k, ''));
        if ($v !== '') {
            $out[$k] = $v;
        }
    }
    return $out;
}
