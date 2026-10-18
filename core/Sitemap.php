<?php
declare(strict_types=1);

/** XML sitemaps (index + per type, with images), robots.txt, llms.txt and IndexNow pings. */
final class Sitemap
{
    /** Handle sitemap/robots/llms/IndexNow-key routes. Returns false if the path is not ours. */
    public static function route(string $path): bool
    {
        if ($path === 'sitemap.xml') {
            self::index();
        }
        if ($path === 'sitemap-sayfalar.xml') {
            self::pages();
        }
        if ($path === 'sitemap-blog.xml') {
            self::blog();
        }
        if (preg_match('#^sitemap-([a-z0-9\-]+)\.xml$#', $path, $m)) {
            foreach (Theme::collections() as $key => $c) {
                if (!empty($c['detail']) && ($c['slug'] ?? $key) === $m[1]) {
                    self::collection($key);
                }
            }
        }
        if ($path === 'robots.txt') {
            self::robots();
        }
        if ($path === 'llms.txt' && setting('llms_enabled', '1') === '1') {
            self::llms();
        }
        $key = (string)setting('indexnow_key', '');
        if ($key !== '' && $path === $key . '.txt' && setting('indexnow_enabled', '0') === '1') {
            header('Content-Type: text/plain; charset=utf-8');
            echo $key;
            exit;
        }
        return false;
    }

    private static function out(string $xml): never
    {
        header('Content-Type: application/xml; charset=utf-8');
        header('X-Robots-Tag: noindex, follow');
        echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n" . $xml;
        exit;
    }

    private static function date(?string $d): string
    {
        return date('c', $d ? (int)strtotime($d) : time());
    }

    private static function index(): never
    {
        $x = '<sitemapindex xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">';
        $last = DB::value('SELECT MAX(updated_at) FROM {pages} WHERE status = "published"');
        $x .= '<sitemap><loc>' . e(full_url('sitemap-sayfalar.xml')) . '</loc><lastmod>' . self::date($last) . '</lastmod></sitemap>';
        foreach (Theme::collections() as $key => $c) {
            if (empty($c['detail'])) {
                continue;
            }
            $last = DB::value('SELECT MAX(updated_at) FROM {items} WHERE collection = ? AND status = "published"', [$key]);
            if ($last) {
                $x .= '<sitemap><loc>' . e(full_url('sitemap-' . ($c['slug'] ?? $key) . '.xml')) . '</loc><lastmod>' . self::date($last) . '</lastmod></sitemap>';
            }
        }
        $last = DB::value("SELECT MAX(updated_at) FROM {posts} WHERE status = 'published' AND published_at <= ?", [date('Y-m-d H:i:s')]);
        if ($last) {
            $x .= '<sitemap><loc>' . e(full_url('sitemap-blog.xml')) . '</loc><lastmod>' . self::date($last) . '</lastmod></sitemap>';
        }
        self::out($x . '</sitemapindex>');
    }

    private static function blog(): never
    {
        $entries = [];
        if (setting('seo_noindex_site', '0') !== '1') {
            foreach (Blog::published(1, 1000)['posts'] as $p) {
                if (Seo::isIndexable($p)) {
                    $entries[] = ['loc' => full_url('blog/' . $p['slug']), 'mod' => $p['updated_at'], 'images' => [(string)$p['cover']]];
                }
            }
        }
        self::urlset($entries);
    }

    private static function urlset(array $entries): never
    {
        $x = '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:image="http://www.google.com/schemas/sitemap-image/1.1">';
        foreach ($entries as $en) {
            $x .= '<url><loc>' . e($en['loc']) . '</loc><lastmod>' . self::date($en['mod']) . '</lastmod>';
            foreach (array_unique(array_filter($en['images'] ?? [])) as $img) {
                $x .= '<image:image><image:loc>' . e(Seo::absolute($img)) . '</image:loc></image:image>';
            }
            $x .= '</url>';
        }
        self::out($x . '</urlset>');
    }

    private static function pages(): never
    {
        $entries = [];
        if (setting('seo_noindex_site', '0') !== '1') {
            foreach (DB::all('SELECT * FROM {pages} WHERE status = "published" ORDER BY is_home DESC, sort') as $p) {
                if (!Seo::isIndexable($p)) {
                    continue;
                }
                $imgs = [];
                $sec = json_decode($p['sections'], true) ?: [];
                array_walk_recursive($sec, function ($v, $k) use (&$imgs) {
                    if (is_string($k) && preg_match('/^(image|image2|photo)$/', $k) && is_string($v) && $v !== '') {
                        $imgs[] = $v;
                    }
                });
                $entries[] = ['loc' => full_url($p['is_home'] ? '' : $p['slug']), 'mod' => $p['updated_at'], 'images' => array_slice($imgs, 0, 20)];
            }
        }
        self::urlset($entries);
    }

    private static function collection(string $key): never
    {
        $c = Theme::collection($key);
        $entries = [];
        if (setting('seo_noindex_site', '0') !== '1') {
            foreach (DB::all('SELECT * FROM {items} WHERE collection = ? AND status = "published" ORDER BY sort', [$key]) as $it) {
                if (!Seo::isIndexable($it)) {
                    continue;
                }
                $d = json_decode($it['data'], true) ?: [];
                $entries[] = ['loc' => full_url(($c['slug'] ?? $key) . '/' . $it['slug']), 'mod' => $it['updated_at'], 'images' => [$d['image'] ?? '']];
            }
        }
        self::urlset($entries);
    }

    private static function robots(): never
    {
        header('Content-Type: text/plain; charset=utf-8');
        $out = "User-agent: *\n";
        if (setting('seo_noindex_site', '0') === '1') {
            $out .= "Disallow: /\n";
        } else {
            $out .= "Disallow: /" . ADMIN_PATH . "/\nDisallow: /install/\nDisallow: /demo/\nDisallow: /form/\nDisallow: /*?preview=\n";
            $extra = trim((string)setting('robots_custom', ''));
            if ($extra !== '') {
                $out .= "\n" . $extra . "\n";
            }
            $out .= "\nSitemap: " . full_url('sitemap.xml') . "\n";
        }
        echo $out;
        exit;
    }

    /** llms.txt: a plain summary of the site for AI search assistants. */
    private static function llms(): never
    {
        header('Content-Type: text/plain; charset=utf-8');
        $o = '# ' . setting('site_title') . "\n\n";
        if ($d = (string)setting('meta_description', '')) {
            $o .= '> ' . $d . "\n\n";
        }
        $info = array_filter([
            'Telefon' => setting('phone', ''), 'WhatsApp' => setting('whatsapp', ''), 'E-posta' => setting('email', ''),
            'Adres' => str_replace("\n", ', ', (string)setting('address', '')), 'Çalışma saatleri' => setting('working_hours', ''),
        ]);
        foreach ($info as $k => $v) {
            $o .= "- $k: $v\n";
        }
        $o .= "\n## Sayfalar\n\n";
        foreach (DB::all('SELECT * FROM {pages} WHERE status = "published" ORDER BY is_home DESC, sort') as $p) {
            if (!Seo::isIndexable($p)) {
                continue;
            }
            $desc = Seo::description(['type' => 'page', 'page' => $p, 'sections' => json_decode($p['sections'], true) ?: []]);
            $o .= '- [' . nohl($p['title']) . '](' . full_url($p['is_home'] ? '' : $p['slug']) . ')' . ($desc ? ': ' . $desc : '') . "\n";
        }
        foreach (Theme::collections() as $key => $c) {
            $rows = items($key);
            if (!$rows) {
                continue;
            }
            $o .= "\n## " . $c['label'] . "\n\n";
            foreach ($rows as $r) {
                $line = '- ' . (!empty($c['detail']) ? '[' . $r['title'] . '](' . full_url(($c['slug'] ?? $key) . '/' . $r['slug']) . ')' : $r['title']);
                if (!empty($r['data']['price'])) {
                    $line .= ' — ' . $r['data']['price'];
                }
                if ($s = (string)($r['data']['summary'] ?? '')) {
                    $line .= ': ' . excerpt($s, 160);
                }
                $o .= $line . "\n";
            }
        }
        echo $o;
        exit;
    }

    /** Tell IndexNow-enabled search engines (Bing, Yandex, …) about changed URLs. Never blocks for long. */
    public static function ping(array $paths): void
    {
        $key = (string)setting('indexnow_key', '');
        $host = (string)($_SERVER['HTTP_HOST'] ?? '');
        if (setting('indexnow_enabled', '0') !== '1' || $key === '' || !function_exists('curl_init')
            || preg_match('/^(localhost|127\.|\[::1\]|.*\.(test|local|localhost))(:\d+)?$/i', $host)) {
            return;
        }
        $urls = array_values(array_unique(array_map('full_url', $paths)));
        $ch = curl_init('https://api.indexnow.org/indexnow');
        curl_setopt_array($ch, [
            CURLOPT_POST => true, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 3, CURLOPT_CONNECTTIMEOUT => 2,
            CURLOPT_HTTPHEADER => ['Content-Type: application/json; charset=utf-8'],
            CURLOPT_POSTFIELDS => json_encode(['host' => preg_replace('/:\d+$/', '', $host), 'key' => $key, 'keyLocation' => full_url($key . '.txt'), 'urlList' => $urls]),
        ]);
        @curl_exec($ch);
        curl_close($ch);
    }
}
