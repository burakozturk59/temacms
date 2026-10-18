<?php
declare(strict_types=1);

/** 301/302/307/410 redirects and the 404 monitor. Paths are stored without leading/trailing slashes. */
final class Redirects
{
    public const CODES = [301 => '301 Kalıcı', 302 => '302 Geçici', 307 => '307 Geçici (yöntemi korur)', 410 => '410 Kaldırıldı'];
    private const LOG_LIMIT = 1000;

    /** Normalise user input ("https://site.com/eski-sayfa/", "/eski-sayfa") to "eski-sayfa". */
    public static function normalize(string $path): string
    {
        $path = trim($path);
        if (preg_match('#^https?://#i', $path)) {
            $path = (string)(parse_url($path, PHP_URL_PATH) ?? '');
        }
        $path = rawurldecode(explode('?', $path, 2)[0]);
        if (base_path() !== '' && str_starts_with($path, base_path() . '/')) {
            $path = substr($path, strlen(base_path()));
        }
        return mb_substr(trim($path, "/ \t"), 0, 255);
    }

    /** Send the visitor on if a redirect matches. Called before page lookup. */
    public static function handle(string $path): void
    {
        if ($path === '' || DemoPreview::active()) {
            return;
        }
        $r = DB::one('SELECT * FROM {redirects} WHERE source = ?', [$path]);
        if (!$r) {
            return;
        }
        DB::query('UPDATE {redirects} SET hits = hits + 1, last_hit = ? WHERE id = ?', [date('Y-m-d H:i:s'), $r['id']]);
        $code = (int)$r['code'];
        if ($code === 410) {
            http_response_code(410);
            header('X-Robots-Tag: noindex');
            echo Theme::renderNotFound();
            exit;
        }
        $target = (string)$r['target'];
        header('Location: ' . (preg_match('#^https?://#i', $target) ? $target : url($target)), true, in_array($code, [301, 302, 307], true) ? $code : 301);
        exit;
    }

    public static function save(string $source, string $target, int $code, ?int $id = null): void
    {
        $source = self::normalize($source);
        $target = $code === 410 ? '' : trim($target);
        if ($source === '') {
            throw new RuntimeException('Kaynak adres boş olamaz.');
        }
        if ($code !== 410) {
            if (!preg_match('#^https?://#i', $target)) {
                $target = self::normalize($target);
            }
            if ($target === $source) {
                throw new RuntimeException('Kaynak ve hedef aynı olamaz.');
            }
        }
        if (!isset(self::CODES[$code])) {
            $code = 301;
        }
        if ($code !== 410 && !preg_match('#^https?://#i', $target)) {
            // follow the existing chain from the target: reaching the source again would loop forever
            $seen = [$source => true];
            for ($hop = $target, $i = 0; $hop !== '' && $i < 25; $i++) {
                if (isset($seen[$hop])) {
                    throw new RuntimeException('Bu yönlendirme bir döngü oluşturur (' . $source . ' → … → ' . $source . ').');
                }
                $seen[$hop] = true;
                $hop = (string)DB::value('SELECT target FROM {redirects} WHERE source = ? AND code <> 410', [$hop]);
            }
        }
        $row = ['source' => $source, 'target' => $target, 'code' => $code];
        $existing = DB::value('SELECT id FROM {redirects} WHERE source = ?', [$source]);
        if ($id || $existing) {
            DB::update('redirects', $row, ['id' => $id ?: (int)$existing]);
        } else {
            DB::insert('redirects', $row + ['created_at' => date('Y-m-d H:i:s')]);
        }
        // a redirect resolves the matching 404 entry; also break chains pointing at the new source
        DB::delete('not_found', ['path' => $source]);
        DB::query('UPDATE {redirects} SET target = ? WHERE target = ? AND source <> ?', [$target, $source, $target]);
    }

    /** Automatic redirect when a published page/item changes its address. */
    public static function slugChanged(string $old, string $new): void
    {
        $old = self::normalize($old);
        $new = self::normalize($new);
        if ($old === '' || $old === $new) {
            return;
        }
        DB::delete('redirects', ['source' => $new]); // the new address is live again
        self::save($old, $new, 301);
    }

    public static function log404(string $path): void
    {
        if (DemoPreview::active() || !INSTALLED || $path === '' || mb_strlen($path) > 255
            || preg_match('#\.(js|css|map|png|jpe?g|gif|webp|svg|ico|woff2?|ttf)$#i', $path)) {
            return;
        }
        $now = date('Y-m-d H:i:s');
        $ref = mb_substr((string)($_SERVER['HTTP_REFERER'] ?? ''), 0, 255) ?: null;
        DB::query('INSERT INTO {not_found} (path, referrer, hits, first_seen, last_seen) VALUES (?, ?, 1, ?, ?)
                   ON DUPLICATE KEY UPDATE hits = hits + 1, last_seen = VALUES(last_seen), referrer = COALESCE(VALUES(referrer), referrer)', [$path, $ref, $now, $now]);
        if (random_int(1, 50) === 1) { // keep the table small
            $count = (int)DB::value('SELECT COUNT(*) FROM {not_found}');
            if ($count > self::LOG_LIMIT) {
                DB::query('DELETE FROM {not_found} ORDER BY last_seen ASC LIMIT ' . ($count - self::LOG_LIMIT));
            }
        }
    }
}
