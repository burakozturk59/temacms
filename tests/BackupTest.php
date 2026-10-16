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
        $dir = Backup::create($root, '1.5.0');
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
        $dir = Backup::create($root, '1.5.0');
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
        }
        mkdir("$root/storage/backups/manual-x");
        Backup::prune($root, 3);
        $left = array_values(array_diff(scandir("$root/storage/backups"), ['.', '..']));
        sort($left);
        eq(['manual-x', 'update-1.0.2-20260101-000003', 'update-1.0.3-20260101-000004', 'update-1.0.4-20260101-000005'], $left);
        eq('update-1.0.4-20260101-000005', Backup::list($root)[0]['id']);
    },
];
