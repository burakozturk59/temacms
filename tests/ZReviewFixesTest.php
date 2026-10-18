<?php
return [
    'utf16_svg_with_entities_rejected' => function () {
        $svg = '<?xml version="1.0" encoding="UTF-16"?><!DOCTYPE svg [<!ENTITY e "&#60;script&#62;alert(1)&#60;/script&#62;">]><svg xmlns="http://www.w3.org/2000/svg">&e;</svg>';
        $utf16 = "\xFF\xFE" . mb_convert_encoding($svg, 'UTF-16LE', 'UTF-8');
        ok(!Media::svgSafe($utf16), 'UTF-16 SVG reddedilmeli');
        ok(!Media::svgSafe('<svg xmlns="http://www.w3.org/2000/svg"><foo:form xmlns:foo="http://www.w3.org/1999/xhtml"/></svg>'), 'XHTML öğesi reddedilmeli');
    },
    'sanitize_is_linear_on_many_unknown_tags' => function () {
        $html = str_repeat('<div><p>satır</p></div>', 3000) . str_repeat('<x>a</x>', 3000);
        $before = memory_get_usage();
        [$out] = sanitize_html($html);
        ok(memory_get_peak_usage() - $before < 60 * 1024 * 1024, 'bellek: ' . round((memory_get_peak_usage() - $before) / 1048576) . ' MB');
        eq(3000, substr_count($out, '<p>satır</p>'));
    },
    'sanitize_keeps_text_after_stray_close' => function () {
        ok(str_contains(clean_html('a</div>sonraki metin'), 'sonraki metin'));
    },
    'sanitize_keeps_blank_target_with_rel' => function () {
        $out = clean_html('<a href="https://ornek.com" target="_blank">x</a>');
        ok(str_contains($out, 'target="_blank"') && str_contains($out, 'rel="noopener noreferrer"'), $out);
        ok(!str_contains(clean_html('<a href="/a" target="evil">x</a>'), 'target'), 'yalnızca _blank');
        ok(!ThemeCheck::unsafeHtml('<p><a href="https://ornek.com" target="_blank" rel="noopener noreferrer">x</a></p>'), 'güvenli bağlantı tema kontrolünü geçmeli');
    },
    'booking_inputs_truncated_no_sql_error' => function () {
        booking_setup();
        $id = Booking::create(booking_row(next_weekday(2), '10:00', ['email' => str_repeat('a', 300) . '@example.test', 'phone' => str_repeat('5', 80), 'name' => str_repeat('Ş', 200)]));
        $r = Booking::find($id);
        ok(mb_strlen((string)$r['email']) <= 190 && mb_strlen((string)$r['phone']) <= 50 && mb_strlen($r['name']) <= 150);
    },
    'booking_close_at_midnight' => function () {
        booking_setup(['booking_open' => '20:00', 'booking_close' => '00:00', 'booking_slot' => '60']);
        eq(['20:00', '21:00', '22:00', '23:00'], array_column(Booking::slots(next_weekday(2)), 'time'));
    },
    'booking_without_own_transaction' => function () {
        booking_setup();
        DB::pdo()->beginTransaction();
        $id = Booking::create(booking_row(next_weekday(2), '11:00'), false);
        DB::pdo()->rollBack();
        eq(null, Booking::find($id), 'dış işlem geri alınınca randevu da gitmeli');
    },
    'map_embed_my_maps_and_country_domains' => function () {
        ok(valid_map_embed('https://www.google.com/maps/d/embed?mid=abc'));
        ok(valid_map_embed('https://www.google.de/maps/embed?pb=1'));
        ok(!valid_map_embed('https://www.google.evil.example/maps/embed'));
        ok(!valid_map_embed('https://google.co.evil/maps/embed'));
    },
    'rss_no_double_encoding' => function () {
        test_db();
        blog_post(['title' => 'A', 'excerpt' => '', 'content' => '<p>Tom &amp; Jerry</p>']);
        ok(str_contains(Blog::rss(), 'Tom &amp; Jerry') && !str_contains(Blog::rss(), '&amp;amp;'));
    },
    'blog_page_canonical_has_page' => function () {
        test_db();
        eq(full_url('blog') . '?sayfa=2', Seo::canonical(['type' => 'blog', 'paged' => 2, 'page' => ['title' => 'Blog']]));
        ok(!str_contains(Seo::canonical(['type' => 'blog', 'paged' => 1, 'page' => ['title' => 'Blog']]), 'sayfa'), '1. sayfa parametresiz');
    },
    'auto_backup_cleans_stale_partials_and_marks_start' => function () {
        test_db();
        $root = tmpdir();
        mkdir("$root/storage/backups/gunluk-20260101-000000-aaaaaaaa", 0755, true);
        file_put_contents("$root/storage/backups/gunluk-20260101-000000-aaaaaaaa/db.sql", 'yarım');
        touch("$root/storage/backups/gunluk-20260101-000000-aaaaaaaa", time() - 7200);
        AutoBackup::run($root);
        ok(!is_dir("$root/storage/backups/gunluk-20260101-000000-aaaaaaaa"), 'yarım kalan yedek silinmeli');
        eq(1, count(AutoBackup::list($root)));
    },
    'db_session_timezone_matches_php' => function () {
        test_db();
        $db = strtotime((string)DB::value('SELECT NOW()'));
        ok(abs($db - time()) < 120, 'MySQL NOW() ile PHP saati aynı olmalı: ' . date('c', $db));
    },
    'dummy_hash_uses_default_cost' => function () {
        $info = password_get_info(Auth::dummyHash());
        eq(password_get_info(password_hash('x', PASSWORD_DEFAULT))['options'], $info['options']);
    },
];
