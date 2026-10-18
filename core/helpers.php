<?php
declare(strict_types=1);

/** HTML-escape output. */
function e(mixed $v): string
{
    return htmlspecialchars((string)($v ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/** Base path when installed in a sub-folder (e.g. /site). */
function base_path(): string
{
    static $base = null;
    if ($base === null) {
        $script = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '');
        $dir = rtrim(dirname($script), '/');
        if (str_ends_with($dir, '/install')) {
            $dir = substr($dir, 0, -8);
        }
        $base = $dir === '.' ? '' : $dir;
    }
    return $base;
}

function url(string $path = ''): string
{
    if (preg_match('#^(https?:)?//#', $path) || str_starts_with($path, 'mailto:') || str_starts_with($path, 'tel:') || str_starts_with($path, '#')) {
        return $path;
    }
    $path = ltrim($path, '/');
    // inside a live demo preview, keep page links within /demo/<slug>/
    if (DemoPreview::active() && !preg_match('#^(themes|uploads|form|demo|demolar|install)(/|$)|^(manifest\.webmanifest|app-icon-\d+\.png)$#', $path)) {
        $path = DemoPreview::base() . ($path !== '' ? '/' . $path : '/');
    }
    return base_path() . '/' . $path;
}

/** Scheme + host of the site: config.php 'site_url' when set (trusted), else the request's Host header. */
function site_origin(): string
{
    $configured = (string)($GLOBALS['config']['site_url'] ?? '');
    if (preg_match('#^(https?://[a-z0-9.\-]+(:\d+)?)#i', $configured, $m)) {
        return rtrim($m[1], '/');
    }
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
    return ($https ? 'https' : 'http') . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost');
}

function full_url(string $path = ''): string
{
    return site_origin() . url($path);
}

function admin_url(string $path = ''): string
{
    return url(ADMIN_PATH . ($path !== '' ? '/' . ltrim($path, '/') : ''));
}

/** Resolve an image value: absolute URL, uploads/..., or empty. */
function img(?string $v, string $fallback = ''): string
{
    $v = trim((string)$v);
    if ($v === '') {
        return $fallback;
    }
    return url(DemoPreview::active() ? DemoPreview::asset($v) : $v);
}

function redirect(string $to): never
{
    header('Location: ' . $to);
    exit;
}

function request_method(): string
{
    return strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
}

function is_post(): bool
{
    return request_method() === 'POST';
}

function input(string $key, mixed $default = null): mixed
{
    return $_POST[$key] ?? $_GET[$key] ?? $default;
}

function client_ip(): string
{
    return substr((string)($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0'), 0, 45);
}

/* ---------- CSRF ---------- */
function csrf_token(): string
{
    if (empty($_SESSION['_csrf'])) {
        $_SESSION['_csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['_csrf'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="_csrf" value="' . e(csrf_token()) . '">';
}

function csrf_check(): void
{
    $t = $_POST['_csrf'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
    if (!is_string($t) || !hash_equals(csrf_token(), $t)) {
        http_response_code(419);
        exit('Oturum doğrulaması başarısız (CSRF). Sayfayı yenileyip tekrar deneyin.');
    }
}

/* ---------- Flash ---------- */
function flash(string $type, string $msg): void
{
    $_SESSION['_flash'][] = ['type' => $type, 'msg' => $msg];
}

function flashes(): array
{
    $f = $_SESSION['_flash'] ?? [];
    unset($_SESSION['_flash']);
    return $f;
}

/* ---------- Strings ---------- */
/** Stable id for a page section (lets demo updates tell which demo sections a site already has). */
function section_uid(): string
{
    return 's_' . bin2hex(random_bytes(5));
}

function valid_section_uid(mixed $v): bool
{
    return is_string($v) && (bool)preg_match('/^s_[a-f0-9]{10}$/', $v);
}

/** Gives every section a valid uid, keeping existing ones. */
function with_section_uids(array $sections): array
{
    foreach ($sections as $i => $sec) {
        if (is_array($sec) && !valid_section_uid($sec['uid'] ?? null)) {
            $sections[$i] = ['uid' => section_uid()] + $sec;
        }
    }
    return $sections;
}

function slugify(string $text): string
{
    $map = ['ç' => 'c', 'Ç' => 'c', 'ğ' => 'g', 'Ğ' => 'g', 'ı' => 'i', 'I' => 'i', 'İ' => 'i', 'ö' => 'o', 'Ö' => 'o', 'ş' => 's', 'Ş' => 's', 'ü' => 'u', 'Ü' => 'u'];
    $text = strtr($text, $map);
    $text = mb_strtolower($text);
    $text = preg_replace('/[^a-z0-9]+/', '-', $text);
    return trim((string)$text, '-') ?: 'sayfa';
}

function excerpt(string $html, int $len = 140): string
{
    $t = trim(preg_replace('/\s+/', ' ', strip_tags($html)));
    return mb_strlen($t) > $len ? mb_substr($t, 0, $len) . '…' : $t;
}

/**
 * <img> with srcset (WebP variants), intrinsic width/height (no layout shift) and lazy loading.
 * $attrs: class, loading (lazy|eager), fetchpriority, sizes, …
 */
function img_tag(?string $v, string $alt = '', string $sizes = '100vw', array $attrs = []): string
{
    $v = trim((string)$v);
    if ($v === '') {
        return '';
    }
    $info = Media::info($v);
    $a = ['src' => img($v)];
    if ($info && $info['variants']) {
        $a['srcset'] = implode(', ', array_map(fn($x) => url($x['path']) . ' ' . $x['w'] . 'w', $info['variants']));
        $a['sizes'] = $attrs['sizes'] ?? $sizes;
    }
    if ($info && $info['width']) {
        $a['width'] = (string)$info['width'];
        $a['height'] = (string)$info['height'];
    }
    $a['alt'] = $alt !== '' ? $alt : (string)($info['alt'] ?? '');
    $a['loading'] = $attrs['loading'] ?? 'lazy';
    $a['decoding'] = 'async';
    unset($attrs['sizes'], $attrs['loading']);
    $a += $attrs;
    $h = '<img';
    foreach ($a as $k => $val) {
        $h .= ' ' . $k . '="' . e($val) . '"';
    }
    return $h . '>';
}

/** Preload the LCP image with the same srcset/sizes the <img> uses (no double download). */
function preload_image(?string $v, string $sizes = '100vw', bool $background = false): void
{
    $v = trim((string)$v);
    if ($v === '') {
        return;
    }
    $info = $background ? null : Media::info($v);
    Theme::$preload = [
        'href' => $background ? img_best($v, 1600) : img($v),
        'srcset' => $info && $info['variants'] ? implode(', ', array_map(fn($x) => url($x['path']) . ' ' . $x['w'] . 'w', $info['variants'])) : '',
        'sizes' => $sizes,
    ];
}

/** URL of the smallest WebP variant at least $width wide (for CSS backgrounds), else the original. */
function img_best(?string $v, int $width = 1600): string
{
    $v = trim((string)$v);
    $info = $v !== '' ? Media::info($v) : null;
    if ($info && $info['variants']) {
        $pick = null;
        foreach ($info['variants'] as $x) {
            if ($x['w'] >= $width && (!$pick || $x['w'] < $pick['w'])) {
                $pick = $x;
            }
        }
        $pick ??= end($info['variants']);
        return url($pick['path']);
    }
    return img($v);
}

/** Escape text and turn *word* into a highlighted <em class="hl">word</em>. */
function hl(?string $text): string
{
    return (string)preg_replace('/\*([^*\n]{1,60})\*/u', '<em class="hl">$1</em>', e($text));
}

/** Plain text without highlight markers (for alt/aria/meta). */
function nohl(?string $text): string
{
    return str_replace('*', '', (string)$text);
}

/** Allow a safe subset of HTML for rich text fields. */
function clean_html(string $html): string
{
    return sanitize_html($html)[0];
}

/**
 * Allowlist HTML sanitizer for richtext: the markup is parsed and rebuilt, keeping only basic text tags and
 * href on links (checked after entity decoding). Regex filters were bypassable (unquoted attributes, "/on…",
 * entity-encoded "javascript:"). Returns the clean HTML and how many tags or attributes were removed.
 * @return array{0: string, 1: int}
 */
function sanitize_html(string $html): array
{
    static $allowed = ['p', 'br', 'strong', 'b', 'em', 'i', 'u', 'a', 'ul', 'ol', 'li', 'h2', 'h3', 'h4', 'blockquote', 'span'];
    static $drop = ['script', 'style', 'iframe', 'object', 'embed', 'svg', 'math', 'template', 'noscript', 'textarea', 'select', 'title', 'head', 'link', 'meta', 'base', 'form', 'input', 'button', 'frame', 'frameset', 'applet', 'audio', 'video', 'img', 'picture', 'source'];
    if (trim($html) === '') {
        return ['', 0];
    }
    if (!class_exists('DOMDocument')) {
        $text = strip_tags($html, '<p><br><strong><b><em><i><u><ul><ol><li><h2><h3><h4><blockquote>');
        $text = (string)preg_replace('/<([a-z0-9]+)\b[^>]*>/i', '<$1>', $text);
        return [$text, (int)($text !== $html)];
    }
    $doc = new DOMDocument();
    $prev = libxml_use_internal_errors(true);
    // a wrapper the input cannot close (a stray "</div>" would close a <div> wrapper and drop the rest)
    $doc->loadHTML('<?xml encoding="UTF-8"><temacms-root>' . $html . '</temacms-root>', LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD | LIBXML_NONET);
    libxml_clear_errors();
    libxml_use_internal_errors($prev);
    $root = $doc->getElementsByTagName('temacms-root')->item(0);
    if (!$root) {
        return ['', 1];
    }
    $removed = 0;
    // single pass: an unknown wrapper's children move up in place and are processed next (linear time and memory)
    $clean = function (DOMNode $parent) use (&$clean, &$removed, $allowed, $drop): void {
        $child = $parent->firstChild;
        while ($child) {
            $next = $child->nextSibling;
            if ($child instanceof DOMElement) {
                $tag = strtolower($child->localName ?? '');
                if (!in_array($tag, $allowed, true)) {
                    $removed++;
                    if (in_array($tag, $drop, true)) {
                        $parent->removeChild($child);
                        $child = $next;
                        continue;
                    }
                    $first = $child->firstChild;
                    while ($child->firstChild) {
                        $parent->insertBefore($child->firstChild, $child);
                    }
                    $parent->removeChild($child);
                    $child = $first ?? $next;
                    continue;
                }
                $blank = false;
                foreach (iterator_to_array($child->attributes) as $attr) {
                    $name = strtolower($attr->name);
                    if ($tag === 'a' && $name === 'href' && safe_href($attr->value)) {
                        continue;
                    }
                    if ($tag === 'a' && $name === 'target' && $attr->value === '_blank') {
                        $blank = true;
                        continue;
                    }
                    $child->removeAttribute($attr->name);
                    if (!($tag === 'a' && $name === 'rel')) { // rel is rewritten below, not a removal of content
                        $removed++;
                    }
                }
                if ($blank) {
                    $child->setAttribute('rel', 'noopener noreferrer');
                }
                $clean($child);
            } elseif ($child instanceof DOMComment || $child instanceof DOMProcessingInstruction || $child instanceof DOMCdataSection) {
                $parent->removeChild($child);
            }
            $child = $next;
        }
    };
    $clean($root);
    $out = '';
    foreach ($root->childNodes as $child) {
        $out .= $doc->saveHTML($child);
    }
    return [$out, $removed];
}

/** Link targets allowed in richtext and menus: http(s), mailto, tel, site paths and anchors. */
function safe_href(string $v): bool
{
    $v = (string)preg_replace('/[\x00-\x20\x7f]+/', '', html_entity_decode($v, ENT_QUOTES | ENT_HTML5));
    if ($v === '' || str_starts_with($v, '#') || (str_starts_with($v, '/') && !str_starts_with($v, '//') && !str_contains($v, '\\'))) {
        return true;
    }
    if (preg_match('/^([a-z][a-z0-9+.\-]*):/i', $v, $m)) {
        return in_array(strtolower($m[1]), ['http', 'https', 'mailto', 'tel'], true);
    }
    return !str_contains($v, '\\') && !str_starts_with($v, '//'); // relative path like "iletisim"
}

/** A site path to send the visitor back to: must start with one "/" (no "//", no "\", no control characters). */
function safe_back(string $v): string
{
    return preg_match('#^/(?![/\\\\])[^\x00-\x1f\x7f\\\\]*$#', $v) ? $v : '/';
}

/** Rate-limit key: IPv4 as is, IPv6 grouped by its /64 (one subscriber usually gets a whole /64). */
function rate_ip(string $ip): string
{
    if (!str_contains($ip, ':')) {
        return $ip;
    }
    $bin = @inet_pton($ip);
    if ($bin === false || strlen($bin) !== 16) {
        return substr($ip, 0, 45);
    }
    return inet_ntop(substr($bin, 0, 8) . str_repeat("\0", 8)) . '/64';
}

/** Google Maps embed address (Haritalar → Paylaş → Harita yerleştir). */
function valid_map_embed(string $v): bool
{
    return (bool)preg_match('#^https://(www\.)?google\.(com|com\.tr|de|fr|nl|it|es|at|ch|be|co\.uk|az|com\.cy|ru)/maps/(d/)?embed(\?|/|$)#', $v);
}

function json_out(mixed $data, int $code = 200): never
{
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function phone_href(string $phone): string
{
    return 'tel:' . preg_replace('/[^0-9+]/', '', $phone);
}

function whatsapp_href(string $phone, string $text = ''): string
{
    $n = preg_replace('/[^0-9]/', '', $phone);
    if (str_starts_with($n, '0')) {
        $n = '90' . substr($n, 1);
    }
    return 'https://wa.me/' . $n . ($text !== '' ? '?text=' . rawurlencode($text) : '');
}

function render_file(string $file, array $vars = []): string
{
    extract($vars, EXTR_SKIP);
    ob_start();
    include $file;
    return (string)ob_get_clean();
}

function abort(int $code, string $msg = ''): never
{
    http_response_code($code);
    if ($code === 404 && INSTALLED) {
        echo Theme::renderNotFound();
    } else {
        echo '<h1>' . $code . '</h1><p>' . e($msg) . '</p>';
    }
    exit;
}

/* ---------- Icons (inline SVG, stroke style) ---------- */
function icon_list(): array
{
    return [
        'flower'   => 'Çiçek', 'leaf' => 'Yaprak', 'gift' => 'Hediye', 'heart' => 'Kalp', 'truck' => 'Teslimat',
        'clock'    => 'Saat', 'phone' => 'Telefon', 'mail' => 'E-posta', 'map' => 'Konum', 'star' => 'Yıldız',
        'wrench'   => 'Anahtar', 'car' => 'Araç', 'shield' => 'Kalkan', 'check' => 'Onay', 'award' => 'Ödül',
        'users'    => 'Ekip', 'calendar' => 'Takvim', 'utensils' => 'Çatal-Bıçak', 'coffee' => 'Kahve', 'flame' => 'Ateş',
        'sparkles' => 'Parıltı', 'settings' => 'Ayar', 'zap' => 'Enerji', 'smile' => 'Gülümseme', 'tag' => 'Etiket',
        'home' => 'Ev', 'grid' => 'Izgara', 'info' => 'Bilgi', 'image' => 'Görsel', 'user' => 'Kişi',
    ];
}

function icon(string $name, int $size = 24): string
{
    $p = [
        'download' => '<path d="M12 3v12"/><path d="m7 10 5 5 5-5"/><path d="M5 21h14"/>',
        'flower'   => '<circle cx="12" cy="12" r="3"/><path d="M12 9a3 3 0 1 1 3-3c0 1.7-3 3-3 3s-3-1.3-3-3a3 3 0 0 1 3-3"/><path d="M15 12a3 3 0 1 1 3 3c-1.7 0-3-3-3-3s1.3-3 3-3"/><path d="M12 15a3 3 0 1 1-3 3c0-1.7 3-3 3-3s3 1.3 3 3"/><path d="M9 12a3 3 0 1 1-3-3c1.7 0 3 3 3 3s-1.3 3-3 3"/>',
        'leaf'     => '<path d="M11 20A7 7 0 0 1 9.8 6.1C15.5 5 17 4.48 19 2c1 2 2 4.18 2 8 0 5.5-4.78 10-10 10Z"/><path d="M2 21c0-3 1.85-5.36 5.08-6C9.5 14.52 12 13 13 12"/>',
        'gift'     => '<rect x="3" y="8" width="18" height="4" rx="1"/><path d="M12 8v13"/><path d="M19 12v7a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2v-7"/><path d="M7.5 8a2.5 2.5 0 0 1 0-5C10 3 12 8 12 8s2-5 4.5-5a2.5 2.5 0 0 1 0 5"/>',
        'heart'    => '<path d="M19 14c1.49-1.46 3-3.21 3-5.5A5.5 5.5 0 0 0 16.5 3c-1.76 0-3 .5-4.5 2-1.5-1.5-2.74-2-4.5-2A5.5 5.5 0 0 0 2 8.5c0 2.3 1.5 4.05 3 5.5l7 7Z"/>',
        'truck'    => '<path d="M14 18V6a2 2 0 0 0-2-2H4a2 2 0 0 0-2 2v11a1 1 0 0 0 1 1h2"/><path d="M15 18H9"/><path d="M19 18h2a1 1 0 0 0 1-1v-3.65a1 1 0 0 0-.22-.62l-3.48-4.35A1 1 0 0 0 17.52 8H14"/><circle cx="17" cy="18" r="2"/><circle cx="7" cy="18" r="2"/>',
        'clock'    => '<circle cx="12" cy="12" r="10"/><path d="M12 6v6l4 2"/>',
        'phone'    => '<path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07 19.5 19.5 0 0 1-6-6 19.79 19.79 0 0 1-3.07-8.67A2 2 0 0 1 4.11 2h3a2 2 0 0 1 2 1.72c.13.96.36 1.9.7 2.81a2 2 0 0 1-.45 2.11L8.09 9.91a16 16 0 0 0 6 6l1.27-1.27a2 2 0 0 1 2.11-.45c.91.34 1.85.57 2.81.7A2 2 0 0 1 22 16.92z"/>',
        'mail'     => '<rect x="2" y="4" width="20" height="16" rx="2"/><path d="m22 7-8.97 5.7a1.94 1.94 0 0 1-2.06 0L2 7"/>',
        'map'      => '<path d="M20 10c0 6-8 12-8 12s-8-6-8-12a8 8 0 0 1 16 0Z"/><circle cx="12" cy="10" r="3"/>',
        'star'     => '<path d="M12 2l3.09 6.26L22 9.27l-5 4.87 1.18 6.88L12 17.77l-6.18 3.25L7 14.14 2 9.27l6.91-1.01L12 2z"/>',
        'wrench'   => '<path d="M14.7 6.3a1 1 0 0 0 0 1.4l1.6 1.6a1 1 0 0 0 1.4 0l3.77-3.77a6 6 0 0 1-7.94 7.94l-6.91 6.91a2.12 2.12 0 0 1-3-3l6.91-6.91a6 6 0 0 1 7.94-7.94l-3.76 3.76z"/>',
        'car'      => '<path d="M19 17h2c.6 0 1-.4 1-1v-3c0-.9-.7-1.7-1.5-1.9C18.7 10.6 16 10 16 10s-1.3-1.4-2.2-2.3c-.5-.4-1.1-.7-1.8-.7H5c-.6 0-1.1.4-1.4.9l-1.4 2.9A3.7 3.7 0 0 0 2 12v4c0 .6.4 1 1 1h2"/><circle cx="7" cy="17" r="2"/><path d="M9 17h6"/><circle cx="17" cy="17" r="2"/>',
        'shield'   => '<path d="M20 13c0 5-3.5 7.5-7.66 8.95a1 1 0 0 1-.67-.01C7.5 20.5 4 18 4 13V6a1 1 0 0 1 1-1c2 0 4.5-1.2 6.24-2.72a1.17 1.17 0 0 1 1.52 0C14.51 3.81 17 5 19 5a1 1 0 0 1 1 1z"/><path d="m9 12 2 2 4-4"/>',
        'check'    => '<path d="M20 6 9 17l-5-5"/>',
        'award'    => '<circle cx="12" cy="8" r="6"/><path d="M15.477 12.89 17 22l-5-3-5 3 1.523-9.11"/>',
        'users'    => '<path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/>',
        'calendar' => '<rect x="3" y="4" width="18" height="18" rx="2"/><path d="M16 2v4M8 2v4M3 10h18"/>',
        'utensils' => '<path d="M3 2v7c0 1.1.9 2 2 2h4a2 2 0 0 0 2-2V2"/><path d="M7 2v20"/><path d="M21 15V2a5 5 0 0 0-5 5v6c0 1.1.9 2 2 2h3Zm0 0v7"/>',
        'coffee'   => '<path d="M17 8h1a4 4 0 1 1 0 8h-1"/><path d="M3 8h14v9a4 4 0 0 1-4 4H7a4 4 0 0 1-4-4Z"/><path d="M6 2v2M10 2v2M14 2v2"/>',
        'flame'    => '<path d="M8.5 14.5A2.5 2.5 0 0 0 11 12c0-1.38-.5-2-1-3-1.07-2.14-.22-4.05 2-6 .5 2.5 2 4.9 4 6.5 2 1.6 3 3.5 3 5.5a7 7 0 1 1-14 0c0-1.15.43-2.29 1-3a2.5 2.5 0 0 0 2.5 2.5z"/>',
        'sparkles' => '<path d="M9.94 15.5A2 2 0 0 0 8.5 14.06l-6.13-1.58a.5.5 0 0 1 0-.96L8.5 9.94A2 2 0 0 0 9.94 8.5l1.58-6.13a.5.5 0 0 1 .96 0L14.06 8.5A2 2 0 0 0 15.5 9.94l6.13 1.58a.5.5 0 0 1 0 .96L15.5 14.06a2 2 0 0 0-1.44 1.44l-1.58 6.13a.5.5 0 0 1-.96 0z"/>',
        'settings' => '<path d="M12.22 2h-.44a2 2 0 0 0-2 2v.18a2 2 0 0 1-1 1.73l-.43.25a2 2 0 0 1-2 0l-.15-.08a2 2 0 0 0-2.73.73l-.22.38a2 2 0 0 0 .73 2.73l.15.1a2 2 0 0 1 1 1.72v.51a2 2 0 0 1-1 1.74l-.15.09a2 2 0 0 0-.73 2.73l.22.38a2 2 0 0 0 2.73.73l.15-.08a2 2 0 0 1 2 0l.43.25a2 2 0 0 1 1 1.73V20a2 2 0 0 0 2 2h.44a2 2 0 0 0 2-2v-.18a2 2 0 0 1 1-1.73l.43-.25a2 2 0 0 1 2 0l.15.08a2 2 0 0 0 2.73-.73l.22-.39a2 2 0 0 0-.73-2.73l-.15-.08a2 2 0 0 1-1-1.74v-.5a2 2 0 0 1 1-1.74l.15-.09a2 2 0 0 0 .73-2.73l-.22-.38a2 2 0 0 0-2.73-.73l-.15.08a2 2 0 0 1-2 0l-.43-.25a2 2 0 0 1-1-1.73V4a2 2 0 0 0-2-2z"/><circle cx="12" cy="12" r="3"/>',
        'zap'      => '<path d="M13 2 3 14h9l-1 8 10-12h-9l1-8z"/>',
        'smile'    => '<circle cx="12" cy="12" r="10"/><path d="M8 14s1.5 2 4 2 4-2 4-2"/><path d="M9 9h.01M15 9h.01"/>',
        'tag'      => '<path d="M12.586 2.586A2 2 0 0 0 11.172 2H4a2 2 0 0 0-2 2v7.172a2 2 0 0 0 .586 1.414l8.704 8.704a2.426 2.426 0 0 0 3.42 0l6.58-6.58a2.426 2.426 0 0 0 0-3.42z"/><circle cx="7.5" cy="7.5" r=".5" fill="currentColor"/>',
        'menu'     => '<path d="M4 6h16M4 12h16M4 18h16"/>',
        'home'     => '<path d="M3 10.5 12 3l9 7.5"/><path d="M5 9.5V20a1 1 0 0 0 1 1h4v-6h4v6h4a1 1 0 0 0 1-1V9.5"/>',
        'grid'     => '<rect x="3" y="3" width="7" height="7" rx="1.5"/><rect x="14" y="3" width="7" height="7" rx="1.5"/><rect x="3" y="14" width="7" height="7" rx="1.5"/><rect x="14" y="14" width="7" height="7" rx="1.5"/>',
        'info'     => '<circle cx="12" cy="12" r="10"/><path d="M12 16v-4M12 8h.01"/>',
        'image'    => '<rect x="3" y="3" width="18" height="18" rx="2"/><circle cx="9" cy="9" r="2"/><path d="m21 15-3.1-3.1a2 2 0 0 0-2.8 0L6 21"/>',
        'user'     => '<circle cx="12" cy="8" r="4"/><path d="M4 21a8 8 0 0 1 16 0"/>',
        'dots'     => '<circle cx="5" cy="12" r="1.6" fill="currentColor"/><circle cx="12" cy="12" r="1.6" fill="currentColor"/><circle cx="19" cy="12" r="1.6" fill="currentColor"/>',
        'chevron'  => '<path d="m9 18 6-6-6-6"/>',
        'moon'     => '<path d="M12 3a6 6 0 0 0 9 9 9 9 0 1 1-9-9Z"/>',
        'sun'      => '<circle cx="12" cy="12" r="4"/><path d="M12 2v2M12 20v2M4.93 4.93l1.41 1.41M17.66 17.66l1.41 1.41M2 12h2M20 12h2M6.34 17.66l-1.41 1.41M19.07 4.93l-1.41 1.41"/>',
        'navigate' => '<path d="m3 11 19-9-9 19-2-8-8-2z"/>',
        'x'        => '<path d="M18 6 6 18M6 6l12 12"/>',
        'arrow'    => '<path d="M5 12h14M12 5l7 7-7 7"/>',
        'whatsapp' => '<path d="M3 21l1.65-3.8a9 9 0 1 1 3.4 2.9L3 21"/><path d="M9 10a.5.5 0 0 0 1 0V9a.5.5 0 0 0-1 0v1a5 5 0 0 0 5 5h1a.5.5 0 0 0 0-1h-1a.5.5 0 0 0 0 1"/>',
        'instagram'=> '<rect x="2" y="2" width="20" height="20" rx="5"/><circle cx="12" cy="12" r="4"/><path d="M17.5 6.5h.01"/>',
        'facebook' => '<path d="M18 2h-3a5 5 0 0 0-5 5v3H7v4h3v8h4v-8h3l1-4h-4V7a1 1 0 0 1 1-1h3z"/>',
        'twitter'  => '<path d="M4 4l16 16M20 4 4 20"/>',
        'youtube'  => '<path d="M2.5 17a24.12 24.12 0 0 1 0-10 2 2 0 0 1 1.4-1.4 49.56 49.56 0 0 1 16.2 0A2 2 0 0 1 21.5 7a24.12 24.12 0 0 1 0 10 2 2 0 0 1-1.4 1.4 49.55 49.55 0 0 1-16.2 0A2 2 0 0 1 2.5 17"/><path d="m10 15 5-3-5-3z"/>',
    ];
    $path = $p[$name] ?? $p['check'];
    return '<svg class="icon icon-' . e($name) . '" width="' . $size . '" height="' . $size . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $path . '</svg>';
}
