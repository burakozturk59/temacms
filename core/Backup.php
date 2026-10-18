<?php
declare(strict_types=1);

/**
 * Pre-update backups: storage/backups/update-<version>-<YmdHis>/{files.zip, db.sql, meta.json}.
 * files.zip holds exactly what an update may overwrite (Release::files($root, true)); db.sql holds the site's prefixed tables.
 */
final class Backup
{
    private const MAX_STATEMENT = 512 * 1024;

    /**
     * Backs up the given project files (those an update will write or delete) and the database.
     * $installed is the installed-files list before the update; a rollback restores exactly that list.
     * The folder only counts as a backup once its "complete" marker exists; a failed backup leaves nothing behind.
     */
    public static function create(string $root, string $label, array $files, array $installed): string
    {
        $root = rtrim($root, '/');
        $base = "$root/storage/backups";
        // random suffix: the folder holds a database dump, its name must not be guessable
        $dir = "$base/update-" . preg_replace('/[^0-9A-Za-z.\-]/', '', $label) . '-' . date('Ymd-His') . '-' . bin2hex(random_bytes(4));
        if (!is_dir($base) && !mkdir($base, 0755, true) || !mkdir($dir, 0755)) {
            throw new RuntimeException('Yedek klasörü oluşturulamadı: ' . $dir);
        }
        try {
            $zip = new ZipArchive();
            if ($zip->open("$dir/files.zip", ZipArchive::CREATE | ZipArchive::EXCL) !== true) {
                throw new RuntimeException('Yedek arşivi oluşturulamadı.');
            }
            $n = 0;
            foreach (array_unique($files) as $rel) {
                if (is_string($rel) && Release::safeEntry($rel) && is_file("$root/$rel")) {
                    $zip->addFile("$root/$rel", $rel);
                    $n++;
                }
            }
            if ($n === 0) {
                $zip->addFromString('.temacms-empty', '');
            }
            if (!$zip->close()) {
                throw new RuntimeException('Yedek arşivi yazılamadı (disk dolu olabilir).');
            }
            self::dumpDb("$dir/db.sql");
            $meta = json_encode([
                'version' => $label, 'created_at' => date('Y-m-d H:i:s'),
                'db_version' => (int)Settings::get('db_version', 1), 'prefix' => DB::prefix(), 'installed' => array_values($installed),
            ], JSON_UNESCAPED_SLASHES);
            if (file_put_contents("$dir/meta.json", $meta) === false || file_put_contents("$dir/complete", '1') === false) {
                throw new RuntimeException('Yedek bilgisi yazılamadı (disk dolu olabilir).');
            }
        } catch (Throwable $ex) {
            self::rmdir($dir);
            throw $ex instanceof RuntimeException ? $ex : new RuntimeException('Yedek alınamadı: ' . $ex->getMessage());
        }
        return $dir;
    }

    /** Statements are separated by ";\n"; quoted values never contain a raw newline, so the restore can split on it safely. */
    public static function dumpDb(string $file): void
    {
        $pdo = DB::pdo();
        $out = fopen($file, 'wb');
        if (!$out) {
            throw new RuntimeException('Veritabanı yedeği yazılamadı.');
        }
        fwrite($out, "SET NAMES utf8mb4;\nSET FOREIGN_KEY_CHECKS=0;\n");
        foreach (self::tables() as $t) {
            $create = $pdo->query("SHOW CREATE TABLE `$t`")->fetch(PDO::FETCH_NUM)[1];
            fwrite($out, "DROP TABLE IF EXISTS `$t`;\n" . str_replace(";\n", ";", $create) . ";\n");
            $st = $pdo->query("SELECT * FROM `$t`", PDO::FETCH_NUM);
            $batch = [];
            $bytes = 0;
            foreach ($st as $row) {
                $values = '(' . implode(',', array_map(fn($v) => $v === null ? 'NULL' : $pdo->quote((string)$v), $row)) . ')';
                // flush before the statement outgrows max_allowed_packet on small hosts (often 1-4 MB)
                if ($batch && $bytes + strlen($values) > self::MAX_STATEMENT) {
                    fwrite($out, "INSERT INTO `$t` VALUES " . implode(',', $batch) . ";\n");
                    $batch = [];
                    $bytes = 0;
                }
                $batch[] = $values;
                $bytes += strlen($values) + 1;
            }
            if ($batch) {
                fwrite($out, "INSERT INTO `$t` VALUES " . implode(',', $batch) . ";\n");
            }
        }
        fwrite($out, "SET FOREIGN_KEY_CHECKS=1;\n");
        if (!fclose($out)) {
            throw new RuntimeException('Veritabanı yedeği yazılamadı (disk dolu olabilir).');
        }
    }

    /**
     * Loads the dump into temporary tables first; the live tables are swapped only after every statement succeeded,
     * so a broken or truncated dump leaves the database untouched.
     */
    public static function restoreDb(string $file): void
    {
        $pdo = DB::pdo();
        $in = fopen($file, 'rb');
        if (!$in) {
            throw new RuntimeException('Veritabanı yedeği okunamadı.');
        }
        $prefix = DB::prefix();
        $tmp = 'zr' . bin2hex(random_bytes(3)) . '_';
        $loaded = [];
        $rename = function (string $sql) use ($prefix, $tmp, &$loaded): string {
            return (string)preg_replace_callback('/^(DROP TABLE IF EXISTS|CREATE TABLE|INSERT INTO) `' . preg_quote($prefix, '/') . '([A-Za-z0-9_]+)`/', function ($m) use ($tmp, &$loaded) {
                $loaded[$m[2]] = true;
                return $m[1] . ' `' . $tmp . $m[2] . '`';
            }, $sql);
        };
        try {
            $pdo->exec('SET FOREIGN_KEY_CHECKS=0');
            $sql = '';
            while (($line = fgets($in)) !== false) {
                $sql .= $line;
                if (str_ends_with($line, ";\n")) {
                    $pdo->exec($rename(substr($sql, 0, -2)));
                    $sql = '';
                }
            }
            if (trim($sql) !== '' || !$loaded) {
                throw new RuntimeException('Veritabanı yedeği eksik veya bozuk.');
            }
            // one RENAME statement swaps every table atomically
            $old = 'zo' . bin2hex(random_bytes(3)) . '_';
            $live = self::tables();
            $pairs = [];
            foreach ($live as $t) {
                $pairs[] = "`$t` TO `$old" . substr($t, strlen($prefix)) . '`';
            }
            foreach (array_keys($loaded) as $name) {
                $pairs[] = "`$tmp$name` TO `$prefix$name`";
            }
            $pdo->exec('RENAME TABLE ' . implode(', ', $pairs));
            foreach ($live as $t) {
                $pdo->exec("DROP TABLE IF EXISTS `$old" . substr($t, strlen($prefix)) . '`');
            }
        } catch (Throwable $ex) {
            foreach (array_keys($loaded) as $name) {
                $pdo->exec("DROP TABLE IF EXISTS `$tmp$name`");
            }
            throw new RuntimeException('Veritabanı geri yüklenemedi, mevcut veritabanı korundu: ' . $ex->getMessage());
        } finally {
            fclose($in);
            $pdo->exec('SET FOREIGN_KEY_CHECKS=1');
            Settings::flush();
        }
    }

    public static function restoreFiles(string $root, string $dir): void
    {
        $zip = new ZipArchive();
        if (!is_file("$dir/complete") || $zip->open("$dir/files.zip") !== true || $zip->numFiles === 0) {
            throw new RuntimeException('Yedek arşivi açılamadı veya eksik.');
        }
        $root = rtrim($root, '/');
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $name = (string)$zip->getNameIndex($i);
            if (str_ends_with($name, '/') || $name === '.temacms-empty' || !Release::safeEntry($name)) {
                continue;
            }
            $target = "$root/$name";
            if (!is_dir(dirname($target))) {
                mkdir(dirname($target), 0755, true);
            }
            if (is_dir($target)) {
                rmdir($target);
            }
            $tmp = $target . '.tmp-' . bin2hex(random_bytes(3));
            if (file_put_contents($tmp, $zip->getFromIndex($i)) === false || !rename($tmp, $target)) {
                @unlink($tmp);
                throw new RuntimeException('Yedekten geri yüklenemedi: ' . $name);
            }
        }
        $zip->close();
    }

    /** @return list<string> project paths stored in a backup's files.zip */
    public static function archiveFiles(string $dir): array
    {
        $zip = new ZipArchive();
        $out = [];
        if ($zip->open("$dir/files.zip") === true) {
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $name = (string)$zip->getNameIndex($i);
                if ($name !== '.temacms-empty' && !str_ends_with($name, '/')) {
                    $out[] = $name;
                }
            }
            $zip->close();
        }
        return $out;
    }

    /** @return list<array{id:string, dir:string, version:string, created_at:string, installed:list<string>}> newest first, complete backups only */
    public static function list(string $root): array
    {
        $out = [];
        foreach (glob(rtrim($root, '/') . '/storage/backups/update-*', GLOB_ONLYDIR) ?: [] as $dir) {
            if (!is_file("$dir/complete")) {
                continue; // unfinished backup: never offered for restore
            }
            $meta = json_decode((string)@file_get_contents("$dir/meta.json"), true) ?: [];
            preg_match('/(\d{8}-\d{6})/', basename($dir), $m);
            $out[] = ['id' => basename($dir), 'dir' => $dir, 'version' => (string)($meta['version'] ?? '?'),
                'created_at' => (string)($meta['created_at'] ?? ''), 'installed' => array_values(array_filter((array)($meta['installed'] ?? []), 'is_string')),
                'sort' => ($m[1] ?? '') . basename($dir)];
        }
        usort($out, fn($a, $b) => strcmp($b['sort'], $a['sort']));
        return array_map(function ($b) {
            unset($b['sort']);
            return $b;
        }, $out);
    }

    public static function find(string $root, string $id): ?array
    {
        foreach (self::list($root) as $b) {
            if ($b['id'] === $id) {
                return $b;
            }
        }
        return null;
    }

    public static function prune(string $root, int $keep = 3): void
    {
        foreach (array_slice(self::list($root), $keep) as $b) {
            self::rmdir($b['dir']);
        }
        foreach (glob(rtrim($root, '/') . '/storage/backups/update-*', GLOB_ONLYDIR) ?: [] as $dir) {
            if (!is_file("$dir/complete") && filemtime($dir) < time() - 3600) {
                self::rmdir($dir);
            }
        }
    }

    /** @return list<string> */
    private static function tables(): array
    {
        $like = str_replace(['\\', '_', '%'], ['\\\\', '\\_', '\\%'], DB::prefix()) . '%';
        $ours = array_map(fn($t) => DB::prefix() . $t, Schema::TABLES);
        // LIKE 'tp_%' also matches another install's 'tp_shop_*' tables in the same database: keep only ours
        return array_values(array_intersect(DB::pdo()->query('SHOW TABLES LIKE ' . DB::pdo()->quote($like))->fetchAll(PDO::FETCH_COLUMN), $ours));
    }

    public static function rmdir(string $dir): void
    {
        if (!is_dir($dir) || is_link($dir)) {
            @unlink($dir);
            return;
        }
        foreach (scandir($dir) ?: [] as $f) {
            if ($f !== '.' && $f !== '..') {
                self::rmdir("$dir/$f");
            }
        }
        @rmdir($dir);
    }
}
