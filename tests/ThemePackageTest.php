<?php
/** Zip with the given entries (path => contents). */
function make_zip(array $entries): string
{
    $file = tmpdir() . '/tema.zip';
    $zip = new ZipArchive();
    $zip->open($file, ZipArchive::CREATE);
    foreach ($entries as $p => $body) {
        $zip->addFromString($p, $body);
    }
    $zip->close();
    return $file;
}

/** Entries of a valid theme package for $slug, built from the florist theme. */
function theme_entries(string $slug, ?callable $theme = null): array
{
    $t = json_decode((string)file_get_contents(THEMES . '/cicekci/theme.json'), true);
    if ($theme) {
        $t = $theme($t);
    }
    return [
        "$slug/theme.json" => json_encode($t, JSON_UNESCAPED_UNICODE),
        "$slug/demo.json" => (string)file_get_contents(THEMES . '/cicekci/demo.json'),
        "$slug/assets/style.css" => '.x{color:red}',
        "$slug/preview.jpg" => (string)file_get_contents(THEMES . '/cicekci/preview.jpg'),
    ];
}

function new_slug(): string
{
    $slug = 'zz-test-' . bin2hex(random_bytes(3));
    register_shutdown_function(fn() => rrmdir(THEMES . "/$slug"));
    return $slug;
}

return [
    'scaffold_passes_check' => function () {
        $slug = new_slug();
        ThemePackage::scaffold($slug, 'Kuaför Deneme', 'Kuaför');
        $t = json_decode((string)file_get_contents(THEMES . "/$slug/theme.json"), true);
        eq('Kuaför Deneme', $t['name']);
        eq('Kuaför', $t['category']);
        eq('1.0.0', $t['version']);
        eq([], ThemeCheck::run($slug)['errors']);
    },
    'scaffold_refuses_existing_or_bad_slug' => function () {
        throws(fn() => ThemePackage::scaffold('cicekci', 'X', 'Y'), RuntimeException::class);
        throws(fn() => ThemePackage::scaffold('Kötü Ad', 'X', 'Y'), RuntimeException::class);
        throws(fn() => ThemePackage::scaffold(new_slug(), 'X', 'Y', 'olmayan-tema'), RuntimeException::class);
    },
    'pack_import_roundtrip' => function () {
        $slug = clone_theme();
        mkdir(THEMES . "/$slug/demo-assets");
        copy(THEMES . '/cicekci/preview.jpg', THEMES . "/$slug/demo-assets/a.jpg");
        $before = ['theme.json', 'demo.json', 'assets/style.css', 'preview.jpg', 'demo-assets/a.jpg'];
        $hashes = array_map(fn($f) => hash_file('sha256', THEMES . "/$slug/$f"), $before);
        $zip = ThemePackage::pack($slug);
        register_shutdown_function(fn() => @unlink($zip));
        rrmdir(THEMES . "/$slug");
        eq($slug, ThemePackage::import($zip));
        eq($hashes, array_map(fn($f) => hash_file('sha256', THEMES . "/$slug/$f"), $before));
    },
    'dangerous_entries_rejected' => function () {
        foreach (['demo-assets/x.php.jpg' => 'x', 'assets/x.php' => '<?php', 'assets/app.js' => 'alert(1)', 'demo-assets/x.svg' => '<svg/>', 'sections/hero/view.php' => '<?php', '../evil.css' => 'x', 'notlar.txt' => 'x'] as $bad => $body) {
            $slug = new_slug();
            $entries = theme_entries($slug);
            $entries[str_starts_with($bad, '../') ? $bad : "$slug/$bad"] = $body;
            throws(fn() => ThemePackage::import(make_zip($entries)), RuntimeException::class);
            ok(!is_dir(THEMES . "/$slug"), "yazılmamalı: $bad");
        }
    },
    'single_top_folder_required' => function () {
        $slug = new_slug();
        $entries = theme_entries($slug) + ['baska/theme.json' => '{}'];
        throws(fn() => ThemePackage::import(make_zip($entries)), RuntimeException::class);
        ok(!is_dir(THEMES . "/$slug"));
    },
    'failing_check_writes_nothing' => function () {
        $slug = new_slug();
        $entries = theme_entries($slug, function ($t) { $t['options']['colors']['text'] = '#fefefe'; return $t; });
        $ex = throws(fn() => ThemePackage::import(make_zip($entries)), ThemeCheckFailed::class);
        ok(has_msg($ex->errors, 'kontrast'), implode(' | ', $ex->errors));
        ok(!is_dir(THEMES . "/$slug"));
    },
    'overwrite_rules' => function () {
        $slug = new_slug();
        register_shutdown_function(function () use ($slug) {
            foreach (glob(STORAGE . "/backups/tema-$slug-*") ?: [] as $d) {
                rrmdir($d);
            }
        });
        ThemePackage::import(make_zip(theme_entries($slug, function ($t) { $t['version'] = '1.0.0'; return $t; })));
        $same = make_zip(theme_entries($slug, function ($t) { $t['version'] = '1.0.0'; return $t; }));
        throws(fn() => ThemePackage::import($same), RuntimeException::class);
        throws(fn() => ThemePackage::import($same, true), RuntimeException::class);
        $newer = theme_entries($slug, function ($t) { $t['version'] = '1.1.0'; return $t; });
        throws(fn() => ThemePackage::import(make_zip($newer)), RuntimeException::class);
        ThemePackage::import(make_zip($newer), true);
        eq('1.1.0', json_decode((string)file_get_contents(THEMES . "/$slug/theme.json"), true)['version']);
    },
    'oversized_package_rejected' => function () {
        $slug = new_slug();
        $entries = theme_entries($slug);
        $entries["$slug/demo-assets/buyuk.jpg"] = str_repeat('a', 9 * 1024 * 1024);
        throws(fn() => ThemePackage::import(make_zip($entries)), RuntimeException::class);
        ok(!is_dir(THEMES . "/$slug"));
    },
    'sync_options_into_theme_json' => function () {
        $slug = clone_theme();
        ThemePackage::syncOptions($slug, ['colors' => ['primary' => '#123456', 'hacker' => 'x'], 'fonts' => ['heading' => 'Inter'], 'baska' => 1]);
        $t = json_decode((string)file_get_contents(THEMES . "/$slug/theme.json"), true);
        eq('#123456', $t['options']['colors']['primary']);
        eq('Inter', $t['options']['fonts']['heading']);
        ok(isset($t['options']['colors']['bg']), 'diğer renkler korunmalı');
        ok(!isset($t['options']['colors']['hacker']) && !isset($t['options']['baska']), 'tanımsız anahtarlar alınmamalı');
    },
    'pack_into_given_dir' => function () {
        $dir = tmpdir();
        $zip = ThemePackage::pack('cicekci', $dir);
        eq($dir, dirname($zip));
        ok(is_file($zip));
    },
];
