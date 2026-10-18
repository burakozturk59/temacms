<?php
declare(strict_types=1);

/**
 * Daily database backups without cron: the first request after 24 hours runs one after the response is sent.
 * storage/backups/gunluk-<YmdHis>-<random>/{db.sql.gz, meta.json, complete}; the newest 7 are kept.
 * Uploaded images are not included (they rarely change and hosting panels back them up).
 */
final class AutoBackup
{
    private const INTERVAL = 86400;
    private const KEEP = 7;

    public static function due(): bool
    {
        return (string)Settings::get('auto_backup', '1') === '1'
            && time() - (int)Settings::get('auto_backup_last', 0) >= self::INTERVAL;
    }

    /** Called on every web request of an installed site: cheap check, the work happens after the response. */
    public static function schedule(string $root): void
    {
        if (PHP_SAPI === 'cli' || !self::due()) {
            return;
        }
        register_shutdown_function(function () use ($root) {
            if (session_status() === PHP_SESSION_ACTIVE) {
                session_write_close(); // the visitor's next request must not wait for this backup's session lock
            }
            ignore_user_abort(true);
            if (function_exists('fastcgi_finish_request')) {
                @fastcgi_finish_request(); // PHP-FPM: the visitor does not wait for the backup
            } elseif (function_exists('litespeed_finish_request')) {
                @litespeed_finish_request(); // LiteSpeed (Hostinger)
            }
            $lock = @fopen(rtrim($root, '/') . '/storage/auto-backup.lock', 'c');
            if (!$lock || !flock($lock, LOCK_EX | LOCK_NB)) {
                return; // another request is already backing up
            }
            try {
                Settings::flush();
                if (self::due()) {
                    @set_time_limit(120);
                    self::run($root);
                }
            } catch (Throwable $ex) {
                error_log('TemaCMS otomatik yedek: ' . $ex->getMessage());
                Settings::set('auto_backup_last', time() - self::INTERVAL + 3600); // try again in an hour, not on every request
            } finally {
                flock($lock, LOCK_UN);
                fclose($lock);
            }
        });
    }

    /** Takes a backup now and returns its id. */
    public static function run(string $root): string
    {
        $base = rtrim($root, '/') . '/storage/backups';
        if (!is_dir($base) && !mkdir($base, 0755, true)) {
            throw new RuntimeException('Yedek klasörü oluşturulamadı.');
        }
        // a backup killed midway (timeout, OOM) leaves a folder without "complete": remove those, and mark the
        // attempt first so a dying backup is retried in an hour instead of on every request
        foreach (glob("$base/gunluk-*", GLOB_ONLYDIR) ?: [] as $old) {
            if (!is_file("$old/complete") && filemtime($old) < time() - 3600) {
                Backup::rmdir($old);
            }
        }
        Settings::set('auto_backup_last', time() - self::INTERVAL + 3600);
        $id = 'gunluk-' . date('Ymd-His') . '-' . bin2hex(random_bytes(4));
        $dir = "$base/$id";
        mkdir($dir, 0755);
        try {
            $plain = "$dir/db.sql";
            Backup::dumpDb($plain);
            self::gzip($plain, "$dir/db.sql.gz");
            unlink($plain);
            file_put_contents("$dir/meta.json", json_encode(['created_at' => date('Y-m-d H:i:s'), 'version' => APP_VERSION, 'db_version' => (int)Settings::get('db_version', 1)]));
            if (file_put_contents("$dir/complete", '1') === false) {
                throw new RuntimeException('Yedek tamamlanamadı (disk dolu olabilir).');
            }
        } catch (Throwable $ex) {
            Backup::rmdir($dir);
            throw $ex;
        }
        Settings::set('auto_backup_last', time());
        self::prune($root, self::KEEP);
        return $id;
    }

    /** @return list<array{id:string, dir:string, created_at:string, size:int}> newest first, complete backups only */
    public static function list(string $root): array
    {
        $out = [];
        foreach (glob(rtrim($root, '/') . '/storage/backups/gunluk-*', GLOB_ONLYDIR) ?: [] as $dir) {
            if (!is_file("$dir/complete") || !is_file("$dir/db.sql.gz")) {
                continue;
            }
            $meta = json_decode((string)@file_get_contents("$dir/meta.json"), true) ?: [];
            $out[] = ['id' => basename($dir), 'dir' => $dir, 'created_at' => (string)($meta['created_at'] ?? ''), 'size' => (int)filesize("$dir/db.sql.gz")];
        }
        usort($out, fn($a, $b) => strcmp($b['id'], $a['id']));
        return $out;
    }

    public static function find(string $root, string $id): ?array
    {
        if (!preg_match('/^gunluk-\d{8}-\d{6}-[a-f0-9]{8}$/', $id)) {
            return null;
        }
        foreach (self::list($root) as $b) {
            if ($b['id'] === $id) {
                return $b;
            }
        }
        return null;
    }

    /** Replaces the database with the backup (atomic: a broken file leaves the current database as it is). */
    public static function restore(string $root, string $id): void
    {
        $b = self::find($root, $id);
        if (!$b) {
            throw new RuntimeException('Yedek bulunamadı.');
        }
        $tmp = rtrim($root, '/') . '/storage/restore-' . bin2hex(random_bytes(4)) . '.sql';
        try {
            $in = gzopen($b['dir'] . '/db.sql.gz', 'rb');
            $out = fopen($tmp, 'wb');
            if (!$in || !$out) {
                throw new RuntimeException('Yedek açılamadı.');
            }
            while (!gzeof($in)) {
                fwrite($out, (string)gzread($in, 1 << 16));
            }
            gzclose($in);
            fclose($out);
            Backup::restoreDb($tmp);
        } finally {
            @unlink($tmp);
        }
    }

    public static function prune(string $root, int $keep): void
    {
        $all = glob(rtrim($root, '/') . '/storage/backups/gunluk-*', GLOB_ONLYDIR) ?: [];
        rsort($all);
        foreach (array_slice($all, $keep) as $d) {
            Backup::rmdir($d);
        }
    }

    private static function gzip(string $src, string $dest): void
    {
        $in = fopen($src, 'rb');
        $out = gzopen($dest, 'wb6');
        if (!$in || !$out) {
            throw new RuntimeException('Yedek sıkıştırılamadı.');
        }
        while (!feof($in)) {
            gzwrite($out, (string)fread($in, 1 << 16));
        }
        fclose($in);
        if (!gzclose($out)) {
            throw new RuntimeException('Yedek yazılamadı (disk dolu olabilir).');
        }
    }
}
