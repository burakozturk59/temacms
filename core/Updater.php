<?php
declare(strict_types=1);

/**
 * One-click updates from a signed feed (see build.php --release).
 *
 * install(): lock → download → verify size, sha256 and Ed25519 signature → verify every zip entry against the
 * package manifest → back up the affected files + database → journal → swap files in (originals renamed to .bak)
 * → HTTP health check against the new code → rename the originals back when the new code does not answer correctly.
 * A journal left by a process that died midway is replayed by recover() on the next request.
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
    /** @var callable(string): void called after each file is written */
    private $progress;
    /** @var resource|null */
    private $lockHandle = null;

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
        $this->progress = $opts['progress'] ?? static function (string $rel): void {
        };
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
        ignore_user_abort(true);
        $entry = $this->normalize($entry);
        $this->lock();
        try {
            $zipFile = $this->download($entry);
            $files = $this->readPackage($zipFile, $entry['version']);
            $oldList = $this->installedList();
            $oldDbVersion = (int)Settings::get('db_version', 1);
            $delete = array_values(array_filter(array_diff($oldList, array_keys($files)),
                fn($f) => Release::safeEntry($f) && $this->owned($f) && is_file("$this->root/$f")));
            $backup = Backup::create($this->root, $this->current, array_merge(array_keys($files), $delete), $oldList);

            // Journal first: if the process dies while files are being swapped, recover() puts the originals back.
            $id = bin2hex(random_bytes(8));
            $journal = [
                'id' => $id, 'backup' => $backup, 'old_list' => $oldList, 'delete' => $delete,
                'write' => self::writeOrder(array_keys($files)),
                'created' => array_values(array_filter(array_keys($files), fn($f) => !file_exists("$this->root/$f"))),
            ];
            if (file_put_contents($this->journalFile(), json_encode($journal, JSON_UNESCAPED_SLASHES)) === false) {
                throw new RuntimeException('Güncelleme günlüğü yazılamadı (disk dolu olabilir).');
            }
            $writing = true;
            $root = $this->root;
            register_shutdown_function(function () use (&$writing, $root) {
                if ($writing) {
                    self::recover($root, true); // fatal error or timeout mid-swap
                }
            });
            try {
                foreach ($journal['write'] as $rel) {
                    $this->swapIn($rel, $files[$rel], $id);
                    ($this->progress)($rel);
                }
                foreach ($delete as $rel) {
                    if (!rename("$this->root/$rel", "$this->root/$rel.bak-$id")) {
                        throw new RuntimeException('Silinemedi: ' . $rel);
                    }
                }
                $this->writeInstalledList(array_keys($files));
            } catch (Throwable $ex) {
                $writing = false;
                self::recover($this->root, true);
                throw new RuntimeException('Dosyalar yazılamadı, önceki sürüme dönüldü: ' . $ex->getMessage());
            }
            $writing = false;
            if (function_exists('opcache_reset')) {
                @opcache_reset();
            }

            try {
                $h = ($this->health)();
            } catch (Throwable) {
                $h = ['ok' => false, 'network_error' => true, 'version' => null];
            }
            if (!empty($h['network_error'])) {
                $health = 'unverified';
            } elseif (!empty($h['ok']) && ($h['version'] ?? null) === $entry['version']) {
                $health = 'ok';
            } else {
                self::recover($this->root, true);
                Settings::flush();
                if ((int)Settings::get('db_version', 1) !== $oldDbVersion) {
                    Backup::restoreDb("$backup/db.sql");
                }
                throw new RuntimeException('Güncelleme doğrulanamadı, önceki sürüme dönüldü.');
            }
            $this->finish($journal);
            return ['version' => $entry['version'], 'backup' => $backup, 'health' => $health];
        } finally {
            $this->cleanup();
            Backup::prune($this->root, 3);
            $this->unlock();
        }
    }

    /** Restores code and database from a backup made before an update. */
    public function rollback(string $backupId): void
    {
        $b = Backup::find($this->root, $backupId);
        if (!$b) {
            throw new RuntimeException('Yedek bulunamadı veya eksik.');
        }
        $this->lock();
        try {
            $current = $this->installedList();
            // throws before anything is touched when the archive is missing or broken
            Backup::restoreFiles($this->root, $b['dir']);
            // files the update added: ours now, but neither backed up nor listed before the update
            foreach (array_diff($current, $b['installed'], Backup::archiveFiles($b['dir'])) as $rel) {
                if (Release::safeEntry($rel) && $this->owned($rel) && is_file("$this->root/$rel")) {
                    @unlink("$this->root/$rel");
                }
            }
            $this->writeInstalledList($b['installed']);
            if (is_file($b['dir'] . '/db.sql')) {
                Backup::restoreDb($b['dir'] . '/db.sql');
            }
            if (function_exists('opcache_reset')) {
                @opcache_reset();
            }
        } finally {
            $this->unlock();
        }
    }

    public static function locked(string $root): bool
    {
        $f = rtrim($root, '/') . '/storage/update.lock';
        return is_file($f) && time() - (int)@file_get_contents($f) < self::LOCK_TTL;
    }

    /**
     * Puts the pre-update files back from an unfinished install's journal (.bak copies are renamed back, so this
     * needs no free disk space). Runs after a failed swap and on boot when an install died; skipped while
     * another install holds a fresh lock unless $force.
     */
    public static function recover(string $root, bool $force = false): bool
    {
        $root = rtrim($root, '/');
        $file = "$root/storage/update-pending.json";
        if (!is_file($file) || (!$force && self::locked($root))) {
            return false;
        }
        $j = json_decode((string)@file_get_contents($file), true);
        $id = is_array($j) ? (string)($j['id'] ?? '') : '';
        if (!preg_match('/^[a-f0-9]{16}$/', $id)) {
            @unlink($file);
            return false;
        }
        $created = array_flip(array_filter((array)($j['created'] ?? []), 'is_string'));
        foreach (array_merge((array)($j['write'] ?? []), (array)($j['delete'] ?? [])) as $rel) {
            if (!is_string($rel) || !Release::safeEntry($rel)) {
                continue;
            }
            $path = "$root/$rel";
            if (is_file("$path.bak-$id")) {
                @rename("$path.bak-$id", $path);
            } elseif (isset($created[$rel]) && is_file($path)) {
                @unlink($path);
            }
            @unlink("$path.tmp-$id");
        }
        $old = array_values(array_filter((array)($j['old_list'] ?? []), 'is_string'));
        sort($old);
        file_put_contents("$root/storage/installed-files.json", json_encode($old, JSON_UNESCAPED_SLASHES));
        @unlink($file);
        if (function_exists('opcache_reset')) {
            @opcache_reset();
        }
        return true;
    }

    /** Health answer → verdict. Only our own endpoint's JSON or a server error (5xx) can trigger a rollback. */
    public static function healthResult(int $code, string|false $body): array
    {
        if ($body === false || $code === 0) {
            return ['ok' => false, 'network_error' => true, 'version' => null];
        }
        $j = json_decode($body, true);
        if (is_array($j) && array_key_exists('ok', $j)) {
            return ['ok' => $code === 200 && $j['ok'] === true, 'network_error' => false, 'version' => isset($j['version']) ? (string)$j['version'] : null];
        }
        // a fatal error in the new code rolls back; redirects, WAF or basic-auth pages cannot be verified
        return ['ok' => false, 'network_error' => $code < 500, 'version' => null];
    }

    /* ---------- internals ---------- */

    /** Entry points last, so the classes they require already exist if the process dies midway. */
    private static function writeOrder(array $files): array
    {
        $last = ['core/load.php', 'core/bootstrap.php', 'index.php'];
        $rest = array_values(array_diff($files, $last));
        sort($rest);
        return array_merge($rest, array_values(array_intersect($last, $files)));
    }

    /** Moves the original aside (.bak) and puts the new file in place; a rollback is then a rename. */
    private function swapIn(string $rel, string $body, string $id): void
    {
        $target = "$this->root/$rel";
        $dir = dirname($target);
        if (!is_dir($dir) && !mkdir($dir, 0755, true)) {
            throw new RuntimeException('Klasör oluşturulamadı: ' . $dir);
        }
        if (is_dir($target)) {
            throw new RuntimeException('Dosyanın yerinde klasör var: ' . $rel);
        }
        if (is_file($target) && !rename($target, "$target.bak-$id")) {
            throw new RuntimeException('Yedeklenemedi: ' . $rel);
        }
        $tmp = "$target.tmp-$id";
        if (file_put_contents($tmp, $body) === false || !rename($tmp, $target)) {
            @unlink($tmp);
            throw new RuntimeException('Yazılamadı: ' . $rel);
        }
    }

    /** The update stays: drop the .bak copies and the journal. */
    private function finish(array $journal): void
    {
        foreach (array_merge($journal['write'], $journal['delete']) as $rel) {
            @unlink("$this->root/$rel.bak-" . $journal['id']);
        }
        @unlink($this->journalFile());
    }

    private function journalFile(): string
    {
        return "$this->root/storage/update-pending.json";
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
        $f = "$this->root/storage/update.lock";
        // flock is held for the whole install; the timestamp lets other requests spot a lock left by a dead process
        $h = @fopen($f, 'c+');
        if (!$h || !flock($h, LOCK_EX | LOCK_NB) || self::locked($this->root)) {
            if ($h) {
                fclose($h);
            }
            throw new RuntimeException('Başka bir güncelleme sürüyor. Birkaç dakika sonra tekrar deneyin.');
        }
        ftruncate($h, 0);
        fwrite($h, (string)time());
        fflush($h);
        $this->lockHandle = $h;
    }

    private function unlock(): void
    {
        @unlink("$this->root/storage/update.lock");
        if ($this->lockHandle) {
            flock($this->lockHandle, LOCK_UN);
            fclose($this->lockHandle);
            $this->lockHandle = null;
        }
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
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 30, CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_FOLLOWLOCATION => true, CURLOPT_MAXREDIRS => 3, CURLOPT_REDIR_PROTOCOLS => CURLPROTO_HTTPS | CURLPROTO_HTTP,
            CURLOPT_USERAGENT => 'Mozilla/5.0 (compatible; TemaCMS/' . APP_VERSION . ' health check)',
            CURLOPT_HTTPHEADER => ['Accept: application/json'],
        ]);
        $body = curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        curl_close($ch);
        @unlink("$this->root/storage/update-health.json");
        return self::healthResult($code, is_string($body) ? $body : false);
    }
}
