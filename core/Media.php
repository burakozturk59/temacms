<?php
declare(strict_types=1);

/** Upload handling: whitelist by real MIME (finfo), random file names, size limit. */
final class Media
{
    public const MAX_BYTES = 8 * 1024 * 1024;
    public const ALLOWED = [
        'image/jpeg' => 'jpg',
        'image/png'  => 'png',
        'image/webp' => 'webp',
        'image/gif'  => 'gif',
        'image/svg+xml' => 'svg',
        'application/pdf' => 'pdf',
    ];

    public static function upload(array $file): array
    {
        if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'])) {
            throw new RuntimeException('Dosya yüklenemedi.');
        }
        if ($file['size'] > self::MAX_BYTES) {
            throw new RuntimeException('Dosya çok büyük (en fazla 8 MB).');
        }
        return self::store($file['tmp_name'], (string)$file['name'], true);
    }

    /** Store a local file (uploaded or demo asset) into uploads/YYYY/MM and register it. */
    public static function store(string $src, string $originalName, bool $move = false): array
    {
        $mime = (new finfo(FILEINFO_MIME_TYPE))->file($src) ?: '';
        if ($mime === 'text/xml' || $mime === 'image/svg') {
            $mime = 'image/svg+xml';
        }
        if (!isset(self::ALLOWED[$mime])) {
            throw new RuntimeException('Bu dosya türüne izin verilmiyor: ' . $mime);
        }
        if ($mime === 'image/svg+xml') {
            $svg = (string)file_get_contents($src);
            if (preg_match('/<script|on\w+\s*=|javascript:|<foreignObject/i', $svg)) {
                throw new RuntimeException('SVG dosyası güvenli değil.');
            }
        }
        // Reuse an identical file that is already in the library (e.g. re-importing a demo)
        $hash = sha1_file($src);
        $existing = DB::one('SELECT id, path, mime FROM {media} WHERE hash = ? LIMIT 1', [$hash]);
        if ($existing && is_file(ROOT . '/' . $existing['path'])) {
            if ($move) {
                @unlink($src);
            }
            return ['id' => (int)$existing['id'], 'path' => $existing['path'], 'url' => url($existing['path']), 'mime' => $existing['mime']];
        }
        $ext = self::ALLOWED[$mime];
        $dir = date('Y/m');
        if (!is_dir(UPLOADS . '/' . $dir)) {
            mkdir(UPLOADS . '/' . $dir, 0755, true);
        }
        $base = slugify(pathinfo($originalName, PATHINFO_FILENAME));
        $name = substr($base, 0, 40) . '-' . bin2hex(random_bytes(4)) . '.' . $ext;
        $rel = 'uploads/' . $dir . '/' . $name;
        $dest = ROOT . '/' . $rel;
        $ok = $move ? move_uploaded_file($src, $dest) : copy($src, $dest);
        if (!$ok) {
            throw new RuntimeException('Dosya kaydedilemedi. uploads klasörü yazılabilir mi?');
        }
        @chmod($dest, 0644);
        [$w, $h] = str_starts_with($mime, 'image/') && $mime !== 'image/svg+xml' ? (@getimagesize($dest) ?: [null, null]) : [null, null];
        $id = DB::insert('media', [
            'path' => $rel, 'original_name' => mb_substr($originalName, 0, 250), 'mime' => $mime,
            'size' => filesize($dest), 'width' => $w, 'height' => $h, 'hash' => $hash, 'created_at' => date('Y-m-d H:i:s'),
        ]);
        return ['id' => $id, 'path' => $rel, 'url' => url($rel), 'mime' => $mime];
    }

    /**
     * Download remote images into the media library in parallel (used when importing demos).
     * @param string[] $urls
     * @return array<string,string> url => local path (failed downloads are omitted)
     */
    public static function fetchMany(array $urls, int $concurrency = 8): array
    {
        $urls = array_values(array_unique(array_filter($urls, fn($u) => preg_match('#^https?://#i', $u))));
        $result = [];
        if (!$urls) {
            return $result;
        }
        if (!function_exists('curl_multi_init')) {
            foreach ($urls as $u) {
                $data = @file_get_contents($u, false, stream_context_create(['http' => ['timeout' => 20]]), 0, self::MAX_BYTES);
                if ($data && ($p = self::storeBytes($data, $u))) {
                    $result[$u] = $p;
                }
            }
            return $result;
        }
        foreach (array_chunk($urls, $concurrency) as $chunk) {
            $mh = curl_multi_init();
            $handles = [];
            foreach ($chunk as $u) {
                $ch = curl_init($u);
                curl_setopt_array($ch, [
                    CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => true, CURLOPT_MAXREDIRS => 3,
                    CURLOPT_CONNECTTIMEOUT => 10, CURLOPT_TIMEOUT => 30, CURLOPT_USERAGENT => 'TemaCMS/1.0',
                    CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
                ]);
                curl_multi_add_handle($mh, $ch);
                $handles[$u] = $ch;
            }
            do {
                $status = curl_multi_exec($mh, $running);
                if ($running) {
                    curl_multi_select($mh, 1.0);
                }
            } while ($running && $status === CURLM_OK);
            foreach ($handles as $u => $ch) {
                $data = curl_multi_getcontent($ch);
                $code = curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
                if ($code === 200 && $data && strlen($data) <= self::MAX_BYTES && ($p = self::storeBytes($data, $u))) {
                    $result[$u] = $p;
                }
                curl_multi_remove_handle($mh, $ch);
                curl_close($ch);
            }
            curl_multi_close($mh);
        }
        return $result;
    }

    private static function storeBytes(string $data, string $url): ?string
    {
        $tmp = tempnam(sys_get_temp_dir(), 'tpimg');
        file_put_contents($tmp, $data);
        try {
            $name = basename(parse_url($url, PHP_URL_PATH) ?: 'gorsel') ?: 'gorsel';
            return self::store($tmp, $name)['path'];
        } catch (Throwable) {
            return null;
        } finally {
            @unlink($tmp);
        }
    }

    public static function delete(int $id): void
    {
        $m = DB::one('SELECT * FROM {media} WHERE id = ?', [$id]);
        if (!$m) {
            return;
        }
        $file = realpath(ROOT . '/' . $m['path']);
        if ($file && str_starts_with($file, realpath(UPLOADS)) && is_file($file)) {
            unlink($file);
        }
        DB::delete('media', ['id' => $id]);
    }
}
