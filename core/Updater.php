<?php
declare(strict_types=1);

/**
 * One-click updates from a signed feed (see build.php --release).
 *
 * install(): lock → download → verify size, sha256 and Ed25519 signature → verify every zip entry against the
 * package manifest → back up code + database → write files → delete files dropped from the release →
 * HTTP health check against the new code → roll back automatically when the new code does not answer correctly.
 */
final class Updater
{
    private const MAX_SIZE = 50 * 1024 * 1024;
    private const CACHE_TTL = 12 * 3600;
    private const LOCK_TTL = 900;
    /** Folders where files removed from a release are deleted. */
    private const OWNED = ['core/', 'admin/', 'themes/'];

    private string $root;
    private string $feedUrl;
    private string $publicKey;
    private string $channel;
    private string $current;
    private bool $allowHttp;
    /** @var callable(string, ?string): string */
    private $fetch;
    /** @var callable(): array{ok:bool, network_error:bool, version:?string} */
    private $health;

    public function __construct(string $root, array $opts = [])
    {
        $this->root = rtrim($root, '/');
        $this->feedUrl = trim((string)($opts['feed_url'] ?? ''));
        $this->publicKey = (string)($opts['public_key'] ?? '');
        $this->channel = ($opts['channel'] ?? 'stable') === 'beta' ? 'beta' : 'stable';
        $this->current = (string)($opts['current'] ?? APP_VERSION);
        $this->allowHttp = !empty($opts['allow_http']);
        $this->fetch = $opts['fetch'] ?? [self::class, 'httpFetch'];
        $this->health = $opts['health'] ?? fn() => $this->selfCheck();
    }

    public static function fromConfig(array $config): self
    {
        return new self(ROOT, [
            'feed_url' => (string)($config['update_url'] ?? '') ?: UPDATE_FEED_URL,
            'public_key' => (string)($config['update_public_key'] ?? '') ?: UPDATE_PUBLIC_KEY,
            'channel' => (string)Settings::get('update_channel', 'stable'),
            'allow_http' => !empty($config['debug']),
        ]);
    }

    public function configured(): bool
    {
        return $this->feedUrl !== '' && $this->publicKey !== '';
    }

    public function channel(): string
    {
        return $this->channel;
    }

    /** The newer release on this channel, or null. Cached for 12 hours unless $force. */
    public function check(bool $force = false): ?array
    {
        if (!$this->configured()) {
            throw new RuntimeException('Güncelleme kaynağı ayarlanmamış.');
        }
        $cache = Settings::get('update_cache');
        $fresh = is_array($cache) && ($cache['channel'] ?? '') === $this->channel && ($cache['feed'] ?? '') === $this->feedUrl
            && time() - (int)($cache['checked_at'] ?? 0) < self::CACHE_TTL;
        if ($force || !$fresh) {
            $this->assertUrl($this->feedUrl);
            $feed = json_decode(($this->fetch)($this->feedUrl, null), true);
            if (!is_array($feed) || ($feed['product'] ?? '') !== 'temacms') {
                throw new RuntimeException('Güncelleme beslemesi okunamadı.');
            }
            $entry = $feed['channels'][$this->channel] ?? null;
            $entry = is_array($entry) ? $this->normalize($entry) : null;
            $cache = ['checked_at' => time(), 'channel' => $this->channel, 'feed' => $this->feedUrl, 'entry' => $entry];
            Settings::set('update_cache', $cache);
        }
        $entry = $cache['entry'] ?? null;
        if (!is_array($entry) || !version_compare($entry['version'], $this->current, '>')) {
            return null;
        }
        if (!empty($entry['min_php']) && version_compare(PHP_VERSION, (string)$entry['min_php'], '<')) {
            $entry['blocked'] = 'Bu sürüm için PHP ' . $entry['min_php'] . ' gerekli (sunucunuzda ' . PHP_VERSION . ').';
        }
        return $entry;
    }

    /** Downloads and verifies the package; returns the local zip path. Nothing outside storage/updates is touched. */
    public function download(array $entry): string
    {
        $entry = $this->normalize($entry);
        if (!empty($entry['blocked'])) {
            throw new RuntimeException($entry['blocked']);
        }
        if ($entry['size'] <= 0 || $entry['size'] > self::MAX_SIZE) {
            throw new RuntimeException('Paket doğrulanamadı: boyut geçersiz.');
        }
        $msg = Release::message($entry['version'], $this->channel, $entry['sha256'], $entry['size']);
        if (!Release::verify($msg, $entry['signature'], $this->publicKey)) {
            throw new RuntimeException('Paket doğrulanamadı: imza geçersiz.');
        }
        $this->assertUrl($entry['download_url']);
        $dir = $this->root . '/storage/updates';
        if (!is_dir($dir) && !mkdir($dir, 0755, true)) {
            throw new RuntimeException('storage/updates klasörü oluşturulamadı.');
        }
        $file = "$dir/paket-" . bin2hex(random_bytes(6)) . '.zip';
        try {
            ($this->fetch)($entry['download_url'], $file);
            clearstatcache(true, $file);
            if (!is_file($file) || filesize($file) !== $entry['size']) {
                throw new RuntimeException('Paket doğrulanamadı: boyut tutmuyor.');
            }
            if (!hash_equals($entry['sha256'], (string)hash_file('sha256', $file))) {
                throw new RuntimeException('Paket doğrulanamadı: özet (sha256) tutmuyor.');
            }
        } catch (Throwable $ex) {
            @unlink($file);
            throw $ex instanceof RuntimeException ? $ex : new RuntimeException('Paket indirilemedi: ' . $ex->getMessage());
        }
        return $file;
    }

    /** @return array{version:string, backup:string, health:string} health: ok | unverified */
    public function install(array $entry): array
    {
        @set_time_limit(300);
        $entry = $this->normalize($entry);
        $this->lock();
        try {
            $zipFile = $this->download($entry);
            $files = $this->readPackage($zipFile, $entry['version']);
            $oldList = $this->installedList();
            $oldDbVersion = (int)Settings::get('db_version', 1);
            $backup = Backup::create($this->root, $this->current);

            $created = [];
            try {
                foreach ($files as $rel => $body) {
                    $target = "$this->root/$rel";
                    if (!is_file($target)) {
                        $created[] = $rel;
                    }
                    $this->writeFile($target, $body);
                }
                foreach (array_diff($oldList, array_keys($files)) as $gone) {
                    if (Release::safeEntry($gone) && $this->owned($gone) && is_file("$this->root/$gone")) {
                        unlink("$this->root/$gone");
                    }
                }
                $this->writeInstalledList(array_keys($files));
            } catch (Throwable $ex) {
                $this->restore($backup, $created, $oldList, false);
                throw new RuntimeException('Dosyalar yazılamadı, önceki sürüme dönüldü: ' . $ex->getMessage());
            }
            if (function_exists('opcache_reset')) {
                @opcache_reset();
            }

            $h = ($this->health)();
            if (!empty($h['network_error'])) {
                $health = 'unverified';
            } elseif (!empty($h['ok']) && ($h['version'] ?? null) === $entry['version']) {
                $health = 'ok';
            } else {
                Settings::flush();
                $this->restore($backup, $created, $oldList, (int)Settings::get('db_version', 1) !== $oldDbVersion);
                throw new RuntimeException('Güncelleme doğrulanamadı, önceki sürüme dönüldü.');
            }
            Backup::prune($this->root, 3);
            return ['version' => $entry['version'], 'backup' => $backup, 'health' => $health];
        } finally {
            $this->cleanup();
            $this->unlock();
        }
    }

    /** Restores code and database from a backup made before an update. */
    public function rollback(string $backupId): void
    {
        $b = Backup::find($this->root, $backupId);
        if (!$b) {
            throw new RuntimeException('Yedek bulunamadı.');
        }
        $this->lock();
        try {
            $this->restore($b['dir'], [], null, true);
        } finally {
            $this->unlock();
        }
    }

    public static function locked(string $root): bool
    {
        $f = rtrim($root, '/') . '/storage/update.lock';
        return is_file($f) && time() - (int)@file_get_contents($f) < self::LOCK_TTL;
    }

    /* ---------- internals ---------- */

    /** @param list<string> $created files the update added; null $oldList = derive from the backup */
    private function restore(string $backupDir, array $created, ?array $oldList, bool $withDb): void
    {
        $zip = new ZipArchive();
        $backupFiles = [];
        if ($zip->open("$backupDir/files.zip") === true) {
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $backupFiles[] = (string)$zip->getNameIndex($i);
            }
            $zip->close();
        }
        // Files the update introduced do not exist in the backup: remove them
        foreach (array_unique(array_merge($created, array_diff($this->installedList(), $backupFiles))) as $rel) {
            if (Release::safeEntry($rel) && $this->owned($rel) && !in_array($rel, $backupFiles, true) && is_file("$this->root/$rel")) {
                @unlink("$this->root/$rel");
            }
        }
        Backup::restoreFiles($this->root, $backupDir);
        $this->writeInstalledList($oldList ?? $backupFiles);
        if ($withDb && is_file("$backupDir/db.sql")) {
            Backup::restoreDb("$backupDir/db.sql");
        }
        if (function_exists('opcache_reset')) {
            @opcache_reset();
        }
    }

    /**
     * Reads the package fully into memory and checks it before anything is written.
     * @return array<string,string> path => contents
     */
    private function readPackage(string $zipFile, string $version): array
    {
        $zip = new ZipArchive();
        if ($zip->open($zipFile) !== true) {
            throw new RuntimeException('Paket açılamadı.');
        }
        try {
            $manifest = json_decode((string)$zip->getFromName('temacms-package.json'), true);
            if (!is_array($manifest) || ($manifest['product'] ?? '') !== 'temacms' || ($manifest['version'] ?? '') !== $version || !is_array($manifest['files'] ?? null)) {
                throw new RuntimeException('Paket içeriği geçersiz (temacms-package.json).');
            }
            $files = [];
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $name = (string)$zip->getNameIndex($i);
                if ($name === 'temacms-package.json' || str_ends_with($name, '/')) {
                    continue;
                }
                if (!Release::safeEntry($name)) {
                    throw new RuntimeException('Pakette izin verilmeyen dosya: ' . $name);
                }
                $body = $zip->getFromIndex($i);
                if ($body === false || !isset($manifest['files'][$name]) || !hash_equals((string)$manifest['files'][$name], hash('sha256', $body))) {
                    throw new RuntimeException('Paketteki dosya doğrulanamadı: ' . $name);
                }
                $files[$name] = $body;
            }
            if (array_diff(array_keys($manifest['files']), array_keys($files))) {
                throw new RuntimeException('Pakette eksik dosya var.');
            }
            ksort($files);
            return $files;
        } finally {
            $zip->close();
        }
    }

    private function writeFile(string $target, string $body): void
    {
        $dir = dirname($target);
        if (!is_dir($dir) && !mkdir($dir, 0755, true)) {
            throw new RuntimeException('Klasör oluşturulamadı: ' . $dir);
        }
        if (is_dir($target)) {
            throw new RuntimeException('Dosyanın yerinde klasör var: ' . $target);
        }
        $tmp = $target . '.tmp-' . bin2hex(random_bytes(3));
        if (file_put_contents($tmp, $body) === false || !rename($tmp, $target)) {
            @unlink($tmp);
            throw new RuntimeException('Yazılamadı: ' . $target);
        }
    }

    private function owned(string $rel): bool
    {
        foreach (self::OWNED as $p) {
            if (str_starts_with($rel, $p)) {
                return true;
            }
        }
        return false;
    }

    /** @return list<string> */
    private function installedList(): array
    {
        $list = json_decode((string)@file_get_contents("$this->root/storage/installed-files.json"), true);
        return is_array($list) ? array_values(array_filter($list, 'is_string')) : [];
    }

    private function writeInstalledList(array $files): void
    {
        $files = array_values($files);
        sort($files);
        file_put_contents("$this->root/storage/installed-files.json", json_encode($files, JSON_UNESCAPED_SLASHES));
    }

    private function lock(): void
    {
        if (self::locked($this->root)) {
            throw new RuntimeException('Başka bir güncelleme sürüyor. Birkaç dakika sonra tekrar deneyin.');
        }
        $f = "$this->root/storage/update.lock";
        $h = fopen($f, 'c');
        if (!$h || !flock($h, LOCK_EX | LOCK_NB)) {
            throw new RuntimeException('Başka bir güncelleme sürüyor. Birkaç dakika sonra tekrar deneyin.');
        }
        ftruncate($h, 0);
        fwrite($h, (string)time());
        flock($h, LOCK_UN);
        fclose($h);
    }

    private function unlock(): void
    {
        @unlink("$this->root/storage/update.lock");
    }

    private function cleanup(): void
    {
        foreach (glob("$this->root/storage/updates/*") ?: [] as $f) {
            is_dir($f) ? Backup::rmdir($f) : @unlink($f);
        }
    }

    private function normalize(array $e): array
    {
        foreach (['version', 'url', 'sha256', 'signature'] as $k) {
            if (!is_string($e[$k] ?? null) || $e[$k] === '') {
                throw new RuntimeException('Güncelleme beslemesi eksik bilgi içeriyor: ' . $k);
            }
        }
        if (!preg_match('/^[0-9a-f]{64}$/', $e['sha256']) || !preg_match('/^\d+\.\d+\.\d+([.\-+][0-9A-Za-z.\-]+)?$/', $e['version'])) {
            throw new RuntimeException('Güncelleme beslemesi geçersiz.');
        }
        $e['size'] = (int)($e['size'] ?? 0);
        $e['notes'] = (string)($e['notes'] ?? '');
        $e['download_url'] = preg_match('#^https?://#i', $e['url']) ? $e['url'] : preg_replace('#/[^/]*$#', '/', $this->feedUrl) . ltrim($e['url'], '/');
        return $e;
    }

    private function assertUrl(string $url): void
    {
        $p = parse_url($url);
        $scheme = strtolower((string)($p['scheme'] ?? ''));
        $local = in_array($p['host'] ?? '', ['localhost', '127.0.0.1'], true);
        if (!($scheme === 'https' || ($scheme === 'http' && $this->allowHttp && $local))) {
            throw new RuntimeException('Güncelleme adresi https:// ile başlamalı.');
        }
    }

    public static function httpFetch(string $url, ?string $saveTo): string
    {
        $ch = curl_init($url);
        $out = null;
        $opts = [
            CURLOPT_FOLLOWLOCATION => true, CURLOPT_MAXREDIRS => 3, CURLOPT_CONNECTTIMEOUT => 15, CURLOPT_TIMEOUT => 120,
            CURLOPT_SSL_VERIFYPEER => true, CURLOPT_SSL_VERIFYHOST => 2, CURLOPT_FAILONERROR => true,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTPS | CURLPROTO_HTTP, CURLOPT_REDIR_PROTOCOLS => CURLPROTO_HTTPS,
            CURLOPT_USERAGENT => 'TemaCMS/' . APP_VERSION, CURLOPT_MAXFILESIZE => self::MAX_SIZE,
        ];
        if ($saveTo !== null) {
            $out = fopen($saveTo, 'wb');
            $opts[CURLOPT_FILE] = $out;
        } else {
            $opts[CURLOPT_RETURNTRANSFER] = true;
        }
        curl_setopt_array($ch, $opts);
        $res = curl_exec($ch);
        $err = curl_error($ch);
        curl_close($ch);
        if ($out) {
            fclose($out);
        }
        if ($res === false) {
            throw new RuntimeException('İndirilemedi: ' . $err);
        }
        return $saveTo ?? (string)$res;
    }

    /** Asks the freshly written code (a new PHP request) to report its version. */
    private function selfCheck(): array
    {
        $token = bin2hex(random_bytes(16));
        file_put_contents("$this->root/storage/update-health.json", json_encode(['token' => $token, 'expires' => time() + 300]));
        $ch = curl_init(full_url(ADMIN_PATH . '/update/health') . '?t=' . $token);
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 30, CURLOPT_CONNECTTIMEOUT => 10, CURLOPT_FOLLOWLOCATION => false]);
        $body = curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        curl_close($ch);
        @unlink("$this->root/storage/update-health.json");
        if ($body === false || $code === 0) {
            return ['ok' => false, 'network_error' => true, 'version' => null];
        }
        $j = json_decode((string)$body, true);
        return ['ok' => $code === 200 && !empty($j['ok']), 'network_error' => false, 'version' => is_array($j) ? ($j['version'] ?? null) : null];
    }
}
