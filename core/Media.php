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

    /**
     * SVG allowlist check: parsed as XML without entity expansion; rejects DOCTYPE/ENTITY, processing instructions,
     * script-capable elements (in any namespace), event attributes, style and any non-local href.
     */
    public static function svgSafe(string $svg): bool
    {
        // UTF-8 only: a UTF-16 file would hide <!DOCTYPE>/<!ENTITY> from the byte check below
        if (str_contains($svg, "\0") || str_starts_with($svg, "\xFF\xFE") || str_starts_with($svg, "\xFE\xFF") || !mb_check_encoding($svg, 'UTF-8')
            || preg_match('/<!DOCTYPE|<!ENTITY|<\?xml-stylesheet|encoding\s*=\s*["\'](?!utf-8)/i', $svg) || !class_exists('DOMDocument')) {
            return false;
        }
        $doc = new DOMDocument();
        $prev = libxml_use_internal_errors(true);
        $ok = $doc->loadXML($svg, LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($prev);
        if (!$ok || $doc->doctype !== null || !$doc->documentElement || strtolower($doc->documentElement->localName) !== 'svg') {
            return false;
        }
        foreach ((new DOMXPath($doc))->query('//node()') ?: [] as $n) {
            if ($n instanceof DOMEntityReference) {
                return false;
            }
        }
        $bad = ['script', 'foreignobject', 'style', 'iframe', 'embed', 'object', 'animate', 'set', 'animatemotion', 'animatetransform', 'handler', 'listener', 'a'];
        foreach ($doc->getElementsByTagName('*') as $el) {
            if (in_array(strtolower($el->localName), $bad, true) || ($el->namespaceURI !== null && $el->namespaceURI !== 'http://www.w3.org/2000/svg')) {
                return false; // also no XHTML (forms) or other namespaces inside the SVG
            }
            foreach ($el->attributes as $attr) {
                $name = strtolower($attr->localName);
                $value = (string)preg_replace('/[\x00-\x20]+/', '', html_entity_decode($attr->value, ENT_QUOTES | ENT_HTML5));
                if (str_starts_with($name, 'on') || $name === 'style' || preg_match('/javascript:|data:|url\(/i', $value)
                    || ($name === 'href' && !str_starts_with($value, '#'))) {
                    return false;
                }
            }
        }
        foreach ($doc->childNodes as $n) {
            if ($n instanceof DOMProcessingInstruction) {
                return false;
            }
        }
        return true;
    }

    /** Decompression-bomb guard: refuses raster images over 40 megapixels before GD loads them. */
    public static function tooManyPixels(string $file): bool
    {
        $info = @getimagesize($file);
        return is_array($info) && (int)$info[0] * (int)$info[1] > 40_000_000;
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
        if ($mime === 'image/svg+xml' && !self::svgSafe((string)file_get_contents($src))) {
            throw new RuntimeException('SVG dosyası güvenli değil (betik, dış bağlantı, stil ya da tanım içeriyor). Logoyu PNG olarak yükleyin.');
        }
        if (str_starts_with($mime, 'image/') && $mime !== 'image/svg+xml' && self::tooManyPixels($src)) {
            throw new RuntimeException('Görsel çok büyük (en fazla 40 megapiksel). Yüklemeden önce küçültün.');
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
        $variants = self::makeVariants($rel, $mime, (int)$w);
        $id = DB::insert('media', [
            'path' => $rel, 'original_name' => mb_substr($originalName, 0, 250), 'mime' => $mime,
            'size' => filesize($dest), 'width' => $w, 'height' => $h, 'hash' => $hash, 'created_at' => date('Y-m-d H:i:s'),
            'variants' => $variants ? json_encode($variants, JSON_UNESCAPED_SLASHES) : null,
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

    public const VARIANT_WIDTHS = [480, 960, 1600];

    /**
     * Responsive WebP copies next to the original: name-480.webp, name-960.webp, name-1600.webp
     * (only widths smaller than the original) plus a full-size WebP when the original is JPEG/PNG.
     * @return list<array{w:int,path:string}>
     */
    public static function makeVariants(string $rel, string $mime, int $width): array
    {
        if (!in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true) || $width < 1 || !function_exists('imagewebp')) {
            return [];
        }
        $src = ROOT . '/' . $rel;
        $im = match ($mime) {
            'image/jpeg' => @imagecreatefromjpeg($src),
            'image/png' => @imagecreatefrompng($src),
            default => @imagecreatefromwebp($src),
        };
        if (!$im) {
            return [];
        }
        $h0 = imagesy($im);
        $widths = array_values(array_filter(self::VARIANT_WIDTHS, fn($w) => $w < $width));
        if ($mime !== 'image/webp') {
            $widths[] = min($width, 2400);
        }
        $out = [];
        $base = preg_replace('/\.[a-z0-9]+$/i', '', $rel);
        foreach (array_unique($widths) as $w) {
            $h = (int)round($h0 * $w / $width);
            $dst = imagecreatetruecolor($w, $h);
            imagealphablending($dst, false);
            imagesavealpha($dst, true);
            imagecopyresampled($dst, $im, 0, 0, 0, 0, $w, $h, $width, $h0);
            $path = $base . '-' . $w . '.webp';
            if (@imagewebp($dst, ROOT . '/' . $path, 80)) {
                @chmod(ROOT . '/' . $path, 0644);
                $out[] = ['w' => $w, 'path' => $path];
            }
            imagedestroy($dst);
        }
        imagedestroy($im);
        return $out;
    }

    /** Create variants for library images that don't have them yet (older uploads). Returns how many were processed. */
    public static function optimizePending(int $limit = 40): int
    {
        @set_time_limit(120);
        $rows = DB::all('SELECT id, path, mime, width FROM {media} WHERE variants IS NULL AND mime IN ("image/jpeg","image/png","image/webp") LIMIT ' . (int)$limit);
        foreach ($rows as $m) {
            $v = is_file(ROOT . '/' . $m['path']) ? self::makeVariants($m['path'], $m['mime'], (int)$m['width']) : [];
            DB::update('media', ['variants' => json_encode($v, JSON_UNESCAPED_SLASHES)], ['id' => $m['id']]);
        }
        return count($rows);
    }

    public static function pendingCount(): int
    {
        return (int)DB::value('SELECT COUNT(*) FROM {media} WHERE variants IS NULL AND mime IN ("image/jpeg","image/png","image/webp")');
    }

    /** Library info for a stored path (dimensions, responsive variants, alt), cached per request. */
    public static function info(string $path): ?array
    {
        static $map = null;
        if (!INSTALLED || DemoPreview::active() || !str_starts_with($path, 'uploads/')) {
            return null;
        }
        if ($map === null) {
            $map = [];
            foreach (DB::all('SELECT path, width, height, alt, variants FROM {media}') as $m) {
                $m['variants'] = json_decode((string)$m['variants'], true) ?: [];
                $map[$m['path']] = $m;
            }
        }
        return $map[$path] ?? null;
    }

    /** [width, height] of a library image, or null. */
    public static function dimensions(string $path): ?array
    {
        $i = self::info($path);
        return $i && $i['width'] ? [(int)$i['width'], (int)$i['height']] : null;
    }

    public static function delete(int $id): void
    {
        $m = DB::one('SELECT * FROM {media} WHERE id = ?', [$id]);
        if (!$m) {
            return;
        }
        $paths = [$m['path']];
        foreach (json_decode((string)($m['variants'] ?? ''), true) ?: [] as $v) {
            $paths[] = $v['path'];
        }
        foreach ($paths as $p) {
            $file = realpath(ROOT . '/' . $p);
            if ($file && str_starts_with($file, realpath(UPLOADS)) && is_file($file)) {
                unlink($file);
            }
        }
        DB::delete('media', ['id' => $id]);
    }
}
