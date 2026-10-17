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
    // --- content safety (demo.json reaches every customer site) ---
    'richtext_script_rejected' => fn() => check_fails('HTML', function ($t) { return $t; }, function ($d) {
        $d['pages'][2]['sections'][1]['data']['text'] = '<p>a</p><script>alert(1)</script>';
        return $d;
    }),
    'richtext_event_handler_rejected' => fn() => check_fails('HTML', null, function ($d) {
        $d['pages'][2]['sections'][1]['data']['text'] = '<p>a<img src=x onerror=alert(1)></p>';
        return $d;
    }),
    'richtext_js_link_rejected' => fn() => check_fails('HTML', null, function ($d) {
        $d['pages'][2]['sections'][1]['data']['text'] = '<p><a href=javascript:alert(1)>x</a></p>';
        return $d;
    }),
    'item_richtext_rejected' => fn() => check_fails('HTML', null, function ($d) {
        $d['items']['products'][0]['data']['description'] = '<p onclick="x()">a</p>';
        return $d;
    }),
    'url_field_scheme_rejected' => fn() => check_fails('javascript:', null, function ($d) {
        $d['pages'][0]['sections'][0]['data']['button_url'] = 'javascript:alert(1)';
        return $d;
    }),
    'settings_url_scheme_rejected' => fn() => check_fails('header_cta_url', null, function ($d) {
        $d['settings']['header_cta_url'] = 'JavaScript:alert(1)';
        return $d;
    }),
    'map_embed_rejected' => function () {
        foreach (['javascript:alert(1)', 'https://kotu.example/maps/'] as $v) {
            check_fails('map_embed', null, function ($d) use ($v) { $d['settings']['map_embed'] = $v; return $d; });
        }
    },
    'custom_css_breakout_rejected' => fn() => check_fails('custom_css', null, function ($d) {
        $d['settings']['custom_css'] = '.a{}</</stylestyle><script>alert(1)</script>';
        return $d;
    }),
    'safe_content_passes' => function () {
        $r = ThemeCheck::run(clone_theme('cicekci', null, function ($d) {
            $d['pages'][2]['sections'][1]['data']['text'] = '<p>Merhaba <strong>dünya</strong> <a href="/iletisim">yazın</a></p>';
            $d['settings']['header_cta_url'] = 'tel:+902125550000';
            $d['settings']['map_embed'] = 'https://www.google.com/maps/embed?pb=1';
            $d['settings']['custom_css'] = '.btn{border-radius:999px}';
            return $d;
        }));
        eq([], $r['errors']);
    },
    // --- images ---
    'double_extension_image_rejected' => function () {
        $slug = clone_theme('cicekci', null, function ($d) { $d['pages'][0]['sections'][0]['data']['image'] = 'demo-assets/x.php.jpg'; return $d; });
        mkdir(THEMES . "/$slug/demo-assets");
        copy(THEMES . '/cicekci/preview.jpg', THEMES . "/$slug/demo-assets/x.php.jpg");
        ok(has_msg(ThemeCheck::run($slug)['errors'], 'x.php.jpg'));
    },
    'svg_image_rejected' => function () {
        $slug = clone_theme('cicekci', null, function ($d) { $d['settings']['logo'] = 'demo-assets/logo.svg'; return $d; });
        mkdir(THEMES . "/$slug/demo-assets");
        file_put_contents(THEMES . "/$slug/demo-assets/logo.svg", '<svg xmlns="http://www.w3.org/2000/svg"/>');
        ok(has_msg(ThemeCheck::run($slug)['errors'], 'logo.svg'));
    },
    'fake_image_bytes_rejected' => function () {
        $slug = clone_theme('cicekci', null, function ($d) { $d['pages'][0]['sections'][0]['data']['image'] = 'demo-assets/a.jpg'; return $d; });
        mkdir(THEMES . "/$slug/demo-assets");
        file_put_contents(THEMES . "/$slug/demo-assets/a.jpg", '<?php echo 1;');
        file_put_contents(THEMES . "/$slug/preview.jpg", 'resim değil');
        $e = ThemeCheck::run($slug)['errors'];
        ok(has_msg($e, 'a.jpg') && has_msg($e, 'preview'), implode(' | ', $e));
    },
    'stray_file_in_demo_assets_rejected' => function () {
        $slug = clone_theme();
        mkdir(THEMES . "/$slug/demo-assets");
        file_put_contents(THEMES . "/$slug/demo-assets/kabuk.php", '<?php');
        ok(has_msg(ThemeCheck::run($slug)['errors'], 'kabuk.php'));
    },
    // --- data that would break an install ---
    'item_without_title' => fn() => check_fails('başlık', null, function ($d) { unset($d['items']['products'][0]['title']); return $d; }),
    'item_row_not_array' => fn() => check_fails('products', null, function ($d) { $d['items']['products'][] = 'metin'; return $d; }),
    'duplicate_item_slug' => fn() => check_fails('birden fazla öğe', null, function ($d) {
        $d['items']['products'][1]['slug'] = $d['items']['products'][0]['slug'] = 'ayni';
        return $d;
    }),
    'title_too_long' => fn() => check_fails('200', null, function ($d) { $d['pages'][1]['title'] = str_repeat('a', 201); return $d; }),
    'menu_item_link_checked' => function () {
        check_fails('/urunler/yok-boyle-urun', null, function ($d) { $d['menus']['header'][] = ['label' => 'X', 'url' => '/urunler/yok-boyle-urun']; return $d; });
        $r = ThemeCheck::run(clone_theme('cicekci', null, function ($d) {
            $d['menus']['header'][] = ['label' => 'X', 'url' => '/urunler/' . slugify($d['items']['products'][0]['slug'] ?? $d['items']['products'][0]['title'])];
            return $d;
        }));
        eq([], $r['errors']);
    },
    'page_slug_collides_with_collection' => fn() => check_fails('çakışıyor', null, function ($d) { $d['pages'][1]['slug'] = 'urunler'; return $d; }),
    'non_string_section_type_is_error' => fn() => check_fails('sections', function ($t) { $t['sections'][] = ['x']; return $t; }),
    'scheme_and_motion_settings_validated' => function () {
        check_fails('color_scheme', null, function ($d) { $d['settings']['color_scheme'] = 'pembe'; return $d; });
        check_fails('motion_level', null, function ($d) { $d['settings']['motion_level'] = 'cok'; return $d; });
        $r = ThemeCheck::run(clone_theme('cicekci', null, function ($d) { $d['settings']['color_scheme'] = 'toggle'; $d['settings']['motion_level'] = 'rich'; return $d; }));
        eq([], $r['errors']);
    },
    'theme_check_validates_booking_settings' => function () {
        check_fails('booking_open', null, function ($d) { $d['settings']['booking_open'] = '25:00'; return $d; });
        check_fails('booking_capacity', null, function ($d) { $d['settings']['booking_capacity'] = 'çok'; return $d; });
    },
];
