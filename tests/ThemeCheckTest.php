<?php
/** Runs the check on a broken copy of the florist theme and asserts an error mentioning $needle. */
function check_fails(string $needle, ?callable $theme = null, ?callable $demo = null): void
{
    $r = ThemeCheck::run(clone_theme('cicekci', $theme, $demo));
    ok(has_msg($r['errors'], $needle), "“{$needle}” hatası bekleniyordu, gelen: " . implode(' | ', $r['errors']));
}

return [
    'existing_themes_pass' => function () {
        foreach (['cicekci', 'restoran', 'tamirci'] as $slug) {
            $r = ThemeCheck::run($slug);
            eq([], $r['errors'], $slug);
        }
    },
    'missing_required_field' => fn() => check_fails('schema_type', function ($t) { unset($t['schema_type']); return $t; }),
    'bad_version' => fn() => check_fails('version', function ($t) { $t['version'] = 'bir'; return $t; }),
    'bad_hex_color' => fn() => check_fails('primary', function ($t) { $t['options']['colors']['primary'] = 'pembe'; return $t; }),
    'low_text_contrast' => fn() => check_fails('kontrast', function ($t) { $t['options']['colors']['text'] = '#f0f0f0'; return $t; }),
    'low_dark_contrast' => fn() => check_fails('koyu', function ($t) { $t['options']['dark']['text'] = '#222222'; return $t; }),
    'unknown_section_type' => fn() => check_fails('olmayan_bolum', function ($t) { $t['sections'][] = 'olmayan_bolum'; return $t; }),
    'unknown_field_type' => fn() => check_fails('garip', function ($t) { $t['collections']['products']['fields'][0]['type'] = 'garip'; return $t; }),
    'missing_uid' => fn() => check_fails('uid', null, function ($d) { unset($d['pages'][0]['sections'][0]['uid']); return $d; }),
    'duplicate_uid' => fn() => check_fails('birden fazla', null, function ($d) {
        $d['pages'][1]['sections'][0]['uid'] = $d['pages'][0]['sections'][0]['uid'];
        return $d;
    }),
    'section_not_allowed' => fn() => check_fails('izinli değil', function ($t) {
        $t['sections'] = array_values(array_diff($t['sections'], ['hero']));
        return $t;
    }),
    'second_home' => fn() => check_fails('ana sayfa', null, function ($d) { $d['pages'][1]['is_home'] = true; return $d; }),
    'duplicate_page_slug' => fn() => check_fails('sayfa adresi', null, function ($d) { $d['pages'][1]['slug'] = $d['pages'][2]['slug']; return $d; }),
    'undefined_collection' => fn() => check_fails('tanımlı değil', null, function ($d) { $d['items']['hayalet'] = [['title' => 'X']]; return $d; }),
    'broken_menu_link' => fn() => check_fails('/yok-boyle-sayfa', null, function ($d) { $d['menus']['header'][] = ['label' => 'Yok', 'url' => '/yok-boyle-sayfa']; return $d; }),
    'missing_demo_asset' => fn() => check_fails('demo-assets/yok.jpg', null, function ($d) { $d['pages'][0]['sections'][0]['data']['image'] = 'demo-assets/yok.jpg'; return $d; }),
    'insecure_image_url' => fn() => check_fails('http://', null, function ($d) { $d['pages'][0]['sections'][0]['data']['image'] = 'http://ornek.com/a.jpg'; return $d; }),
    'missing_files' => function () {
        $slug = clone_theme();
        unlink(THEMES . "/$slug/preview.jpg");
        unlink(THEMES . "/$slug/assets/style.css");
        $r = ThemeCheck::run($slug);
        ok(has_msg($r['errors'], 'preview') && has_msg($r['errors'], 'style.css'), implode(' | ', $r['errors']));
    },
    'unknown_data_field_is_warning' => function () {
        $r = ThemeCheck::run(clone_theme('cicekci', null, function ($d) { $d['pages'][0]['sections'][0]['data']['uydurma'] = 'x'; return $d; }));
        eq([], $r['errors']);
        ok(has_msg($r['warnings'], 'uydurma'), implode(' | ', $r['warnings']));
    },
    'theme_php_sections_rejected' => function () {
        $slug = clone_theme();
        mkdir(THEMES . "/$slug/sections/ozel", 0755, true);
        file_put_contents(THEMES . "/$slug/sections/ozel/view.php", '<?php echo 1;');
        ok(has_msg(ThemeCheck::run($slug)['errors'], 'sections/'), 'temaya özel PHP bölümü reddedilmeli');
    },
    'check_runs_on_any_dir' => function () {
        $dir = tmpdir() . '/kuafor';
        exec('cp -R ' . escapeshellarg(THEMES . '/cicekci') . ' ' . escapeshellarg($dir));
        eq([], ThemeCheck::run('kuafor', $dir)['errors']);
    },
    'demo_options_low_contrast' => fn() => check_fails('demo.json', null, function ($d) {
        $d['options'] = ['colors' => ['text' => '#fafafa']];
        return $d;
    }),
];
