<?php
$demo = fn(array $sections) => ['pages' => [['title' => 'Ana', 'slug' => 'ana', 'is_home' => true, 'sections' => $sections]]];
$sections = fn() => json_decode((string)DB::value("SELECT sections FROM {pages} WHERE slug = 'ana'"), true);

return [
    'section_uid_format' => fn() => ok((bool)preg_match('/^s_[a-f0-9]{10}$/', section_uid()), 'biçim'),
    'import_keeps_demo_uid' => function () use ($demo, $sections) {
        test_db();
        $slug = test_theme($demo([['uid' => 's_aaaaaaaaaa', 'type' => 'text', 'data' => ['title' => 'Merhaba']]]));
        (new Importer($slug, false))->run(true);
        eq('s_aaaaaaaaaa', $sections()[0]['uid'] ?? null);
    },
    'import_generates_missing_uid' => function () use ($demo, $sections) {
        test_db();
        $slug = test_theme($demo([['type' => 'text', 'data' => ['title' => 'A']], ['uid' => 'bozuk uid', 'type' => 'text', 'data' => []]]));
        (new Importer($slug, false))->run(true);
        $s = $sections();
        ok((bool)preg_match('/^s_[a-f0-9]{10}$/', $s[0]['uid'] ?? ''), 'uid üretilmeli');
        ok((bool)preg_match('/^s_[a-f0-9]{10}$/', $s[1]['uid'] ?? ''), 'geçersiz uid değiştirilmeli');
        ok($s[0]['uid'] !== $s[1]['uid'], 'benzersiz');
    },
    'export_preserves_uid' => function () use ($demo) {
        test_db();
        $slug = test_theme($demo([['uid' => 's_bbbbbbbbbb', 'type' => 'text', 'data' => ['title' => 'B']], ['type' => 'text', 'data' => []]]));
        (new Importer($slug, false))->run(true);
        DB::query("UPDATE {pages} SET sections = ? WHERE slug = 'ana'", [json_encode([['uid' => 's_bbbbbbbbbb', 'type' => 'text', 'data' => []], ['type' => 'text', 'data' => []]])]);
        $out = (new Exporter($slug))->build(false);
        eq('s_bbbbbbbbbb', $out['pages'][0]['sections'][0]['uid'] ?? null);
        ok((bool)preg_match('/^s_[a-f0-9]{10}$/', $out['pages'][0]['sections'][1]['uid'] ?? ''), 'eksik uid üretilmeli');
    },
    'prepare_resolves_demo_assets_path' => function () {
        test_db();
        $slug = test_theme(['pages' => []]);
        $data = (new Importer($slug, false))->prepare(['image' => 'demo-assets/yok.jpg', 'title' => 'x', 'list' => [['photo' => '']]]);
        eq('demo-assets/yok.jpg', $data['image'], 'dosya yoksa değer korunur');
        eq('x', $data['title']);
    },
    'editor_save_keeps_and_dedupes_uids' => function () {
        test_db();
        require_once ROOT . '/admin/controllers.php';
        $schemas = Theme::sectionSchemas();
        $_POST = ['title' => 'Ana', 'slug' => 'ana', 'sections' => [
            'a' => ['type' => 'text', 'uid' => 's_cccccccccc', 'data' => ['title' => 'A']],
            'b' => ['type' => 'text', 'uid' => 's_cccccccccc', 'data' => ['title' => 'Kopya']],
            'c' => ['type' => 'text', 'uid' => '', 'data' => ['title' => 'Yeni']],
        ]];
        $m = new ReflectionMethod('Admin', 'pageRowFromPost');
        $row = $m->invoke(null, $schemas, 0);
        $_POST = [];
        $uids = array_column(json_decode($row['sections'], true), 'uid');
        eq('s_cccccccccc', $uids[0]);
        ok(valid_section_uid($uids[1]) && $uids[1] !== $uids[0], 'kopya yeni uid almalı');
        ok(valid_section_uid($uids[2]) && $uids[2] !== $uids[1], 'yeni bölüm uid almalı');
    },
    'import_carries_scheme_and_motion' => function () {
        test_db();
        $slug = test_theme(['settings' => ['color_scheme' => 'toggle', 'motion_level' => 'rich'], 'pages' => [['title' => 'Ana', 'slug' => 'ana', 'is_home' => true, 'sections' => []]]]);
        (new Importer($slug, false))->run(true);
        eq('toggle', Settings::get('color_scheme'));
        eq('rich', Settings::get('motion_level'));
        $out = (new Exporter($slug))->build(false);
        eq('toggle', $out['settings']['color_scheme'] ?? null);
    },
];
