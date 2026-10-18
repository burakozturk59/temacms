<?php
return [
    'due_when_never_run' => function () {
        test_db();
        ok(AutoBackup::due());
    },
    'not_due_within_a_day_or_when_disabled' => function () {
        test_db();
        Settings::set('auto_backup_last', time() - 7200);
        ok(!AutoBackup::due(), '2 saat önce alındı');
        Settings::set('auto_backup_last', time() - 90000);
        ok(AutoBackup::due(), '25 saat önce alındı');
        Settings::set('auto_backup', '0');
        ok(!AutoBackup::due(), 'kapalıyken');
    },
    'run_writes_compressed_dump_and_restores' => function () {
        test_db();
        $root = tmpdir();
        mkdir("$root/storage");
        $now = date('Y-m-d H:i:s');
        DB::insert('pages', ['title' => 'Yedekteki sayfa', 'slug' => 'y', 'sections' => '[]', 'updated_at' => $now, 'created_at' => $now]);
        $id = AutoBackup::run($root);
        $b = AutoBackup::find($root, $id);
        ok($b !== null && is_file($b['dir'] . '/db.sql.gz') && is_file($b['dir'] . '/complete'), 'yedek dosyaları');
        ok($b['size'] > 0, 'boyut');
        ok((int)Settings::get('auto_backup_last') >= time() - 5, 'son yedek zamanı');
        DB::query('DELETE FROM {pages}');
        AutoBackup::restore($root, $id);
        eq('Yedekteki sayfa', DB::value("SELECT title FROM {pages} WHERE slug = 'y'"));
    },
    'keeps_last_seven' => function () {
        test_db();
        $root = tmpdir();
        mkdir("$root/storage/backups", 0755, true);
        for ($i = 1; $i <= 9; $i++) {
            $d = "$root/storage/backups/gunluk-2026010$i-000000-aaaaaaaa";
            mkdir($d);
            file_put_contents("$d/db.sql.gz", gzencode('x'));
            file_put_contents("$d/complete", '1');
        }
        AutoBackup::prune($root, 7);
        eq(7, count(AutoBackup::list($root)));
        eq(null, AutoBackup::find($root, 'gunluk-20260101-000000-aaaaaaaa'));
    },
    'find_rejects_bad_ids' => function () {
        $root = tmpdir();
        eq(null, AutoBackup::find($root, '../../config'));
        eq(null, AutoBackup::find($root, 'update-1.0.0-x'));
    },
    'update_backups_not_mixed_with_daily' => function () {
        test_db();
        $root = tmpdir();
        mkdir("$root/storage");
        AutoBackup::run($root);
        eq([], Backup::list($root));
    },
];
