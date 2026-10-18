<?php
return [
    'installed_list_only_owned_files' => function () {
        $root = tmpdir();
        foreach (['core', 'admin', 'themes/x', 'blog', 'tests', 'storage'] as $d) {
            mkdir("$root/$d", 0755, true);
        }
        foreach (['core/a.php', 'admin/b.php', 'themes/x/theme.json', 'index.php', 'blog/wp.php', 'tests/t.php', 'config.php', '.htaccess', 'storage/x'] as $f) {
            file_put_contents("$root/$f", 'x');
        }
        eq(['admin/b.php', 'core/a.php', 'index.php', 'themes/x/theme.json'], Release::installedList($root));
    },
    'backup_ignores_other_prefix_tables' => function () {
        test_db();
        DB::pdo()->exec('CREATE TABLE IF NOT EXISTS tt_shop_orders (id INT)');
        try {
            $file = tmpdir() . '/db.sql';
            Backup::dumpDb($file);
            ok(!str_contains((string)file_get_contents($file), 'tt_shop_orders'), 'başka kurulumun tablosu yedeğe girmemeli');
        } finally {
            DB::pdo()->exec('DROP TABLE tt_shop_orders');
        }
    },
    'theme_backups_pruned' => function () {
        $slug = 'zz-test-' . bin2hex(random_bytes(3));
        $dir = STORAGE . '/backups';
        @mkdir($dir, 0755, true);
        for ($i = 1; $i <= 7; $i++) {
            mkdir("$dir/tema-$slug-v1.0.$i-20260101-00000$i-aaaaaa");
            touch("$dir/tema-$slug-v1.0.$i-20260101-00000$i-aaaaaa", time() - 100 + $i);
        }
        try {
            ThemePackage::pruneBackups($slug, 5);
            $left = glob("$dir/tema-$slug-*") ?: [];
            eq(5, count($left));
            ok(!is_dir("$dir/tema-$slug-v1.0.1-20260101-000001-aaaaaa"), 'en eski silinmeli');
        } finally {
            foreach (glob("$dir/tema-$slug-*") ?: [] as $d) {
                rrmdir($d);
            }
        }
    },
    'external_css_url_warns' => function () {
        $slug = clone_theme();
        file_put_contents(THEMES . "/$slug/assets/style.css", "@import url('https://fonts.example/x.css');\n.a{background:url(https://izleyici.example/p.gif)}");
        $r = ThemeCheck::run($slug);
        eq([], $r['errors']);
        ok(has_msg($r['warnings'], 'dış adres'), implode(' | ', $r['warnings']));
    },
    'import_sanitizes_unsafe_content' => function () {
        test_db();
        $slug = test_theme([
            'settings' => ['map_embed' => 'javascript:alert(1)', 'custom_css' => '.a{}</style><script>x</script>', 'header_cta_url' => 'javascript:alert(1)'],
            'pages' => [['title' => 'Ana', 'slug' => 'ana', 'is_home' => true, 'sections' => [
                ['uid' => 's_00000000e1', 'type' => 'about', 'data' => ['title' => 'A', 'text' => '<p>a<img src=x onerror=alert(1)></p>', 'button_url' => 'javascript:alert(2)']],
            ]]],
        ]);
        (new Importer($slug, false))->run(true);
        eq('', (string)Settings::get('map_embed', ''));
        ok(!str_contains((string)Settings::get('custom_css'), '<'), 'custom_css');
        ok(!str_contains((string)Settings::get('header_cta_url'), 'javascript'), 'cta url');
        $sec = json_decode((string)DB::value("SELECT sections FROM {pages} WHERE slug = 'ana'"), true)[0]['data'];
        ok(!str_contains($sec['text'], 'onerror') && !str_contains($sec['text'], '<img'), $sec['text']);
        ok(!str_contains($sec['button_url'], 'javascript'), 'button_url');
    },
];
