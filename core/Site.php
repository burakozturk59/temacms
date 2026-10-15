<?php
declare(strict_types=1);

/** Public site routes. */
final class Site
{
    public static function dispatch(string $path): void
    {
        if ($path === 'sitemap.xml') {
            self::sitemap();
        }
        if ($path === 'robots.txt') {
            header('Content-Type: text/plain; charset=utf-8');
            echo "User-agent: *\nDisallow: /" . ADMIN_PATH . "/\nSitemap: " . full_url('sitemap.xml') . "\n";
            exit;
        }
        if ($path === 'form/contact' && is_post()) {
            self::contact();
        }

        // Single page
        if ($path === '') {
            $page = DB::one('SELECT * FROM {pages} WHERE is_home = 1 AND status = "published" LIMIT 1')
                ?? DB::one('SELECT * FROM {pages} WHERE status = "published" ORDER BY sort LIMIT 1');
        } elseif (!str_contains($path, '/')) {
            $page = DB::one('SELECT * FROM {pages} WHERE slug = ? AND status = "published"', [$path]);
            if ($page && $page['is_home']) {
                redirect(url(''));
            }
        } else {
            $page = null;
        }

        // Admin preview of drafts
        if (!$page && isset($_GET['preview']) && Auth::check() && !str_contains($path, '/')) {
            $page = DB::one('SELECT * FROM {pages} WHERE slug = ?', [$path ?: '__none__']);
        }

        if ($page) {
            echo Theme::renderPage($page);
            exit;
        }

        // Collection item detail: /{collection-slug}/{item-slug}
        $parts = explode('/', $path);
        if (count($parts) === 2) {
            foreach (Theme::collections() as $key => $c) {
                if (($c['slug'] ?? $key) === $parts[0] && !empty($c['detail'])) {
                    $item = DB::one('SELECT * FROM {items} WHERE collection = ? AND slug = ? AND status = "published"', [$key, $parts[1]]);
                    if ($item) {
                        echo Theme::renderItem(Theme::collection($key), $item);
                        exit;
                    }
                }
            }
        }

        abort(404);
    }

    private static function contact(): never
    {
        $back = Fields::safeUrl((string)($_POST['_back'] ?? '/')) ?: '/';
        $back = str_starts_with($back, '/') && !str_starts_with($back, '//') ? $back : '/';
        $go = fn(string $status) => redirect(url($back) . (str_contains($back, '?') ? '&' : '?') . 'form=' . $status . '#iletisim-formu');

        $t = $_POST['_csrf'] ?? '';
        if (!is_string($t) || !hash_equals(csrf_token(), $t)) {
            $go('expired');
        }
        // Honeypot + minimum fill time
        if (!empty($_POST['website']) || (time() - (int)($_POST['_ts'] ?? 0)) < 3) {
            $go('ok');
        }
        $recent = (int)DB::value('SELECT COUNT(*) FROM {messages} WHERE ip = ? AND created_at > (NOW() - INTERVAL 10 MINUTE)', [client_ip()]);
        if ($recent >= 5) {
            $go('limit');
        }
        $name = mb_substr(trim(strip_tags((string)($_POST['name'] ?? ''))), 0, 150);
        $msg = mb_substr(trim(strip_tags((string)($_POST['message'] ?? ''))), 0, 5000);
        $email = filter_var(trim((string)($_POST['email'] ?? '')), FILTER_VALIDATE_EMAIL) ?: null;
        $phone = mb_substr(preg_replace('/[^0-9+\s()\-]/', '', (string)($_POST['phone'] ?? '')), 0, 50) ?: null;
        if ($name === '' || $msg === '' || (!$email && !$phone)) {
            $go('invalid');
        }
        DB::insert('messages', [
            'name' => $name, 'email' => $email, 'phone' => $phone,
            'subject' => mb_substr(trim(strip_tags((string)($_POST['subject'] ?? ''))), 0, 200) ?: null,
            'message' => $msg, 'page' => mb_substr($back, 0, 200), 'ip' => client_ip(), 'created_at' => date('Y-m-d H:i:s'),
        ]);
        $to = (string)setting('notify_email', '');
        if ($to !== '' && filter_var($to, FILTER_VALIDATE_EMAIL)) {
            @mail($to, '=?UTF-8?B?' . base64_encode('Yeni mesaj: ' . $name) . '?=', "Ad: $name\nE-posta: $email\nTelefon: $phone\n\n$msg", "Content-Type: text/plain; charset=UTF-8");
        }
        $go('ok');
    }

    private static function sitemap(): never
    {
        header('Content-Type: application/xml; charset=utf-8');
        echo '<?xml version="1.0" encoding="UTF-8"?><urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">';
        foreach (DB::all('SELECT slug, is_home, updated_at FROM {pages} WHERE status = "published"') as $p) {
            echo '<url><loc>' . e(full_url($p['is_home'] ? '' : $p['slug'])) . '</loc><lastmod>' . date('Y-m-d', strtotime($p['updated_at'])) . '</lastmod></url>';
        }
        foreach (Theme::collections() as $key => $c) {
            if (empty($c['detail'])) {
                continue;
            }
            foreach (DB::all('SELECT slug, updated_at FROM {items} WHERE collection = ? AND status = "published"', [$key]) as $it) {
                echo '<url><loc>' . e(full_url(($c['slug'] ?? $key) . '/' . $it['slug'])) . '</loc><lastmod>' . date('Y-m-d', strtotime($it['updated_at'])) . '</lastmod></url>';
            }
        }
        echo '</urlset>';
        exit;
    }
}
