<?php
declare(strict_types=1);

/**
 * Pre-update backups: storage/backups/update-<version>-<YmdHis>/{files.zip, db.sql, meta.json}.
 * files.zip holds exactly what an update may overwrite (Release::files($root, true)); db.sql holds the site's prefixed tables.
 */
final class Backup
{
    public static function create(string $root, string $label): string
    {
        $base = rtrim($root, '/') . '/storage/backups';
        $id = 'update-' . preg_replace('/[^0-9A-Za-z.\-]/', '', $label) . '-' . date('Ymd-His');
        $dir = "$base/$id";
        for ($n = 2; is_dir($dir); $n++) {
            $dir = "$base/$id-$n";
        }
        if (!mkdir($dir, 0755, true)) {
            throw new RuntimeException('Yedek klasörü oluşturulamadı: ' . $dir);
        }
        $zip = new ZipArchive();
        if ($zip->open("$dir/files.zip", ZipArchive::CREATE | ZipArchive::EXCL) !== true) {
            throw new RuntimeException('Yedek arşivi oluşturulamadı.');
        }
        foreach (Release::files($root, true) as $rel) {
            $zip->addFile(rtrim($root, '/') . "/$rel", $rel);
        }
        if (!$zip->close()) {
            throw new RuntimeException('Yedek arşivi yazılamadı (disk dolu olabilir).');
        }
        self::dumpDb("$dir/db.sql");
        file_put_contents("$dir/meta.json", json_encode([
            'version' => $label, 'created_at' => date('Y-m-d H:i:s'),
            'db_version' => (int)Settings::get('db_version', 1), 'prefix' => DB::prefix(),
        ]));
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
            foreach ($st as $row) {
                $batch[] = '(' . implode(',', array_map(fn($v) => $v === null ? 'NULL' : $pdo->quote((string)$v), $row)) . ')';
                if (count($batch) === 200) {
                    fwrite($out, "INSERT INTO `$t` VALUES " . implode(',', $batch) . ";\n");
                    $batch = [];
                }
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

    public static function restoreDb(string $file): void
    {
        $pdo = DB::pdo();
        $in = fopen($file, 'rb');
        if (!$in) {
            throw new RuntimeException('Veritabanı yedeği okunamadı.');
        }
        $pdo->exec('SET FOREIGN_KEY_CHECKS=0');
        foreach (self::tables() as $t) {
            $pdo->exec("DROP TABLE `$t`");
        }
        $sql = '';
        while (($line = fgets($in)) !== false) {
            $sql .= $line;
            if (str_ends_with($line, ";\n")) {
                $pdo->exec(substr($sql, 0, -2));
                $sql = '';
            }
        }
        fclose($in);
        $pdo->exec('SET FOREIGN_KEY_CHECKS=1');
        Settings::flush();
    }

    public static function restoreFiles(string $root, string $dir): void
    {
        $zip = new ZipArchive();
        if ($zip->open("$dir/files.zip") !== true) {
            throw new RuntimeException('Yedek arşivi açılamadı.');
        }
        $root = rtrim($root, '/');
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $name = (string)$zip->getNameIndex($i);
            if (str_ends_with($name, '/') || !Release::safeEntry($name)) {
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

    /** @return list<array{id:string, dir:string, version:string, created_at:string}> newest first */
    public static function list(string $root): array
    {
        $out = [];
        foreach (glob(rtrim($root, '/') . '/storage/backups/update-*', GLOB_ONLYDIR) ?: [] as $dir) {
            $meta = json_decode((string)@file_get_contents("$dir/meta.json"), true) ?: [];
            preg_match('/(\d{8}-\d{6})(-\d+)?$/', basename($dir), $m);
            $out[] = ['id' => basename($dir), 'dir' => $dir, 'version' => (string)($meta['version'] ?? '?'),
                'created_at' => (string)($meta['created_at'] ?? ''), 'sort' => ($m[1] ?? '') . ($m[2] ?? '')];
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
    }

    /** @return list<string> */
    private static function tables(): array
    {
        $like = str_replace(['\\', '_', '%'], ['\\\\', '\\_', '\\%'], DB::prefix()) . '%';
        return DB::pdo()->query('SHOW TABLES LIKE ' . DB::pdo()->quote($like))->fetchAll(PDO::FETCH_COLUMN);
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
