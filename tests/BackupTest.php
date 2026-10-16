<?php
/** Fake site root with a code file, private files and an empty storage/. */
function fake_root(): string
{
    $root = tmpdir();
    foreach (['core', 'uploads', 'storage', 'install'] as $d) {
        mkdir("$root/$d");
    }
    file_put_contents("$root/core/a.php", 'v1');
    file_put_contents("$root/config.php", 'gizli');
    file_put_contents("$root/uploads/a.jpg", 'resim');
    file_put_contents("$root/install/index.php", 'kurulum');
    return $root;
}

return [
    'db_roundtrip' => function () {
        test_db();
        $now = date('Y-m-d H:i:s');
        $text = "Çiçek 'özel' \\ satır\nikinci";
        DB::insert('pages', ['title' => $text, 'slug' => 'a', 'sections' => '[]', 'updated_at' => $now, 'created_at' => $now]);
        $file = tmpdir() . '/db.sql';
        Backup::dumpDb($file);
        DB::query('DELETE FROM {pages}');
        DB::insert('pages', ['title' => 'sonradan', 'slug' => 'b', 'sections' => '[]', 'updated_at' => $now, 'created_at' => $now]);
        Backup::restoreDb($file);
        $rows = DB::all('SELECT title, slug FROM {pages}');
        eq([['title' => $text, 'slug' => 'a']], $rows);
    },
    'dump_only_prefixed' => function () {
        test_db();
        DB::pdo()->exec('CREATE TABLE IF NOT EXISTS zz_x (id INT)');
        try {
            $file = tmpdir() . '/db.sql';
            Backup::dumpDb($file);
            $sql = (string)file_get_contents($file);
            ok(!str_contains($sql, 'zz_x'), 'zz_x dökümde');
            ok(str_contains($sql, '`tt_pages`'), 'tt_pages dökümde yok');
        } finally {
            DB::pdo()->exec('DROP TABLE zz_x');
        }
    },
    'create_writes_files_db_meta' => function () {
        test_db();
        $root = fake_root();
        $dir = Backup::create($root, '1.5.0', ['core/a.php'], ['core/a.php']);
        ok(is_file("$dir/files.zip") && is_file("$dir/db.sql") && is_file("$dir/meta.json"), 'yedek dosyaları eksik');
        $meta = json_decode((string)file_get_contents("$dir/meta.json"), true);
        eq('1.5.0', $meta['version']);
        eq('tt_', $meta['prefix']);
        $zip = new ZipArchive();
        $zip->open("$dir/files.zip");
        $names = [];
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $names[] = $zip->getNameIndex($i);
        }
        eq(['core/a.php'], $names);
    },
    'restore_files' => function () {
        test_db();
        $root = fake_root();
        $dir = Backup::create($root, '1.5.0', ['core/a.php'], []);
        file_put_contents("$root/core/a.php", 'v2');
        Backup::restoreFiles($root, $dir);
        eq('v1', file_get_contents("$root/core/a.php"));
        eq('gizli', file_get_contents("$root/config.php"));
    },
    'prune_keeps_three' => function () {
        $root = fake_root();
        mkdir("$root/storage/backups");
        foreach (['20260101-000001', '20260101-000002', '20260101-000003', '20260101-000004', '20260101-000005'] as $i => $ts) {
            mkdir("$root/storage/backups/update-1.0.$i-$ts");
            file_put_contents("$root/storage/backups/update-1.0.$i-$ts/meta.json", json_encode(['version' => "1.0.$i", 'created_at' => $ts]));
            touch("$root/storage/backups/update-1.0.$i-$ts/complete");
        }
        mkdir("$root/storage/backups/manual-x");
        Backup::prune($root, 3);
        $left = array_values(array_diff(scandir("$root/storage/backups"), ['.', '..']));
        sort($left);
        eq(['manual-x', 'update-1.0.2-20260101-000003', 'update-1.0.3-20260101-000004', 'update-1.0.4-20260101-000005'], $left);
        eq('update-1.0.4-20260101-000005', Backup::list($root)[0]['id']);
    },
    'create_backs_up_only_given_files' => function () {
        test_db();
        $root = fake_root();
        mkdir("$root/blog");
        file_put_contents("$root/blog/wp.php", 'baska uygulama');
        $dir = Backup::create($root, '1.5.0', ['core/a.php', 'core/yok.php', '../x', 'config.php'], []);
        $zip = new ZipArchive();
        $zip->open("$dir/files.zip");
        eq(1, $zip->numFiles, 'yalnızca var olan, güvenli, verilen dosyalar');
        eq('core/a.php', $zip->getNameIndex(0));
    },
    'meta_keeps_installed_list' => function () {
        test_db();
        $root = fake_root();
        $dir = Backup::create($root, '1.5.0', ['core/a.php'], ['core/a.php', 'core/old.php']);
        eq(['core/a.php', 'core/old.php'], Backup::find($root, basename($dir))['installed']);
    },
    'incomplete_backup_not_listed' => function () {
        test_db();
        $root = fake_root();
        $dir = Backup::create($root, '1.5.0', ['core/a.php'], []);
        unlink("$dir/complete");
        eq([], Backup::list($root));
        eq(null, Backup::find($root, basename($dir)));
    },
    'backup_dir_name_unguessable' => function () {
        test_db();
        $root = fake_root();
        $id = basename(Backup::create($root, '1.5.0', ['core/a.php'], []));
        ok((bool)preg_match('/^update-1\.5\.0-\d{8}-\d{6}-[a-f0-9]{8}$/', $id), $id);
    },
    'restore_db_failure_keeps_tables' => function () {
        test_db();
        $now = date('Y-m-d H:i:s');
        DB::insert('pages', ['title' => 'orijinal', 'slug' => 'a', 'sections' => '[]', 'updated_at' => $now, 'created_at' => $now]);
        $file = tmpdir() . '/db.sql';
        Backup::dumpDb($file);
        $sql = (string)file_get_contents($file);
        $pos = strpos($sql, 'DROP TABLE IF EXISTS `tt_settings`');
        file_put_contents($file, substr($sql, 0, $pos) . "INSERT INTO `tt_pages` VALUES (bozuk;\n" . substr($sql, $pos));
        throws(fn() => Backup::restoreDb($file), Throwable::class);
        eq('orijinal', DB::value("SELECT title FROM {pages} WHERE slug = 'a'"));
        ok((bool)DB::value("SHOW TABLES LIKE 'tt_users'"), 'tt_users silinmemeli');
        eq([], DB::pdo()->query("SHOW TABLES LIKE 'zr\\_%'")->fetchAll(), 'geçici tablolar kalmamalı');
    },
    'large_rows_batched_by_size' => function () {
        test_db();
        $now = date('Y-m-d H:i:s');
        foreach (['a', 'b', 'c'] as $slug) {
            DB::insert('pages', ['title' => $slug, 'slug' => $slug, 'sections' => str_repeat('x', 600000), 'updated_at' => $now, 'created_at' => $now]);
        }
        $file = tmpdir() . '/db.sql';
        Backup::dumpDb($file);
        $lines = array_filter(explode("\n", (string)file_get_contents($file)), fn($l) => str_starts_with($l, 'INSERT INTO `tt_pages`'));
        ok(count($lines) >= 2, 'büyük satırlar tek ifadeye sığdırılmamalı');
        foreach ($lines as $l) {
            ok(strlen($l) < 1300000, 'ifade çok büyük: ' . strlen($l));
        }
        Backup::restoreDb($file);
        eq(3, (int)DB::value('SELECT COUNT(*) FROM {pages}'));
    },
];
