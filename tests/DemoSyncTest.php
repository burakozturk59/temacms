<?php
/** Demo fixture: home page with hero + text, about page, two products. */
function sync_demo(): array
{
    return [
        'pages' => [
            ['title' => 'Ana Sayfa', 'slug' => 'ana', 'is_home' => true, 'sections' => [
                ['uid' => 's_000000000a', 'type' => 'hero', 'data' => ['title' => 'Merhaba']],
                ['uid' => 's_000000000b', 'type' => 'text', 'data' => ['title' => 'Biz kimiz']],
            ]],
            ['title' => 'Hakkımızda', 'slug' => 'hakkimizda', 'sections' => [
                ['uid' => 's_000000000c', 'type' => 'about', 'data' => ['title' => 'Hikâyemiz']],
            ]],
        ],
        'items' => ['products' => [
            ['title' => 'Gül Buketi', 'slug' => 'gul-buketi', 'data' => ['price' => '500 TL']],
            ['title' => 'Orkide', 'slug' => 'orkide', 'data' => ['price' => '900 TL']],
        ]],
    ];
}

function sync_setup(): string
{
    test_db();
    $slug = test_theme(sync_demo());
    (new Importer($slug, false))->run(true);
    return $slug;
}

function page_sections(string $slug): array
{
    return json_decode((string)DB::value('SELECT sections FROM {pages} WHERE slug = ?', [$slug]), true);
}

function empty_diff(): array
{
    return ['pages' => [], 'sections' => [], 'items' => []];
}

/** Demo with one new page, a new 2nd section on the home page and a new product. */
function grown_demo(): array
{
    $d = sync_demo();
    array_splice($d['pages'][0]['sections'], 1, 0, [['uid' => 's_00000000ff', 'type' => 'stats', 'data' => ['title' => 'Rakamlarla biz']]]);
    $d['pages'][] = ['title' => 'Düğün Çiçekleri', 'slug' => 'dugun', 'sections' => [['uid' => 's_00000000d1', 'type' => 'text', 'data' => ['title' => 'Düğün']]]];
    $d['items']['products'][] = ['title' => 'Lale', 'slug' => 'lale', 'data' => ['price' => '300 TL']];
    return $d;
}

return [
    'fresh_import_has_no_diff' => function () {
        $slug = sync_setup();
        eq(empty_diff(), DemoSync::diff($slug));
        eq(0, DemoSync::pendingCount($slug));
    },
    'new_demo_content_listed' => function () {
        $slug = sync_setup();
        set_demo($slug, grown_demo());
        $d = DemoSync::diff($slug);
        eq([['slug' => 'dugun', 'title' => 'Düğün Çiçekleri', 'sections' => 1]], $d['pages']);
        eq(1, count($d['sections']));
        eq('s_00000000ff', $d['sections'][0]['uid']);
        eq('s_000000000a', $d['sections'][0]['after_uid']);
        eq('Ana Sayfa', $d['sections'][0]['page_title']);
        eq('stats', $d['sections'][0]['type']);
        eq([['collection' => 'products', 'slug' => 'lale', 'title' => 'Lale']], $d['items']);
        eq(3, DemoSync::pendingCount($slug));
    },
    'customer_edits_not_listed' => function () {
        $slug = sync_setup();
        $s = page_sections('ana');
        $s[1]['data']['title'] = 'Müşterinin başlığı';
        DB::query("UPDATE {pages} SET sections = ? WHERE slug = 'ana'", [json_encode(array_reverse($s))]);
        DB::query("UPDATE {items} SET title = 'Kırmızı Gül' WHERE slug = 'gul-buketi'");
        eq(empty_diff(), DemoSync::diff($slug));
    },
    'section_moved_to_other_page_not_listed' => function () {
        $slug = sync_setup();
        $home = page_sections('ana');
        $moved = array_pop($home);
        DB::query("UPDATE {pages} SET sections = ? WHERE slug = 'ana'", [json_encode($home)]);
        DB::query("UPDATE {pages} SET sections = ? WHERE slug = 'hakkimizda'", [json_encode(array_merge(page_sections('hakkimizda'), [$moved]))]);
        eq([], DemoSync::diff($slug)['sections']);
    },
    'legacy_sections_match_by_type_and_index' => function () {
        $slug = sync_setup();
        foreach (['ana', 'hakkimizda'] as $p) {
            $s = array_map(function ($x) { unset($x['uid']); return $x; }, page_sections($p));
            DB::query('UPDATE {pages} SET sections = ? WHERE slug = ?', [json_encode($s), $p]);
        }
        eq([], DemoSync::diff($slug)['sections']);
    },
    'legacy_install_with_inserted_demo_section' => function () {
        $slug = sync_setup();
        foreach (['ana', 'hakkimizda'] as $p) {
            $s = array_map(function ($x) { unset($x['uid']); return $x; }, page_sections($p));
            DB::query('UPDATE {pages} SET sections = ? WHERE slug = ?', [json_encode($s), $p]);
        }
        $d = sync_demo();
        array_unshift($d['pages'][0]['sections'], ['uid' => 's_00000000f0', 'type' => 'stats', 'data' => []]);
        set_demo($slug, $d);
        eq(['s_00000000f0'], array_column(DemoSync::diff($slug)['sections'], 'uid'));
    },
    'legacy_apply_places_section_and_adopts_uids' => function () {
        $slug = sync_setup();
        $s = array_map(function ($x) { unset($x['uid']); return $x; }, page_sections('ana'));
        DB::query("UPDATE {pages} SET sections = ? WHERE slug = 'ana'", [json_encode($s)]);
        set_demo($slug, grown_demo());
        DemoSync::apply($slug, ['sections' => ['s_00000000ff']], false);
        eq(['s_000000000a', 's_00000000ff', 's_000000000b'], array_column(page_sections('ana'), 'uid'));
        eq([], DemoSync::diff($slug)['sections']);
    },
    'deleted_by_customer_not_relisted' => function () {
        $slug = sync_setup();
        $s = page_sections('ana');
        DB::query("UPDATE {pages} SET sections = ? WHERE slug = 'ana'", [json_encode([$s[0]])]);
        DB::query("DELETE FROM {items} WHERE slug = 'orkide'");
        DB::query("DELETE FROM {pages} WHERE slug = 'hakkimizda'");
        eq(empty_diff(), DemoSync::diff($slug), 'kurulumda gelip silinen içerik yeniden önerilmemeli');
    },
    'legacy_deleted_section_is_listed' => function () {
        $slug = sync_setup();
        Settings::set('demo_baseline_' . $slug, null); // installs from before the baseline existed
        $s = page_sections('ana');
        DB::query("UPDATE {pages} SET sections = ? WHERE slug = 'ana'", [json_encode([$s[0]])]);
        eq(['s_000000000b'], array_column(DemoSync::diff($slug)['sections'], 'uid'));
    },
    'applied_then_deleted_not_relisted' => function () {
        $slug = sync_setup();
        set_demo($slug, grown_demo());
        DemoSync::apply($slug, ['items' => ['products/lale']], false);
        DB::query("DELETE FROM {items} WHERE slug = 'lale'");
        eq([], DemoSync::diff($slug)['items']);
    },
    'editor_save_adopts_legacy_uids' => function () {
        $slug = sync_setup();
        Settings::set('theme', $slug);
        require_once ROOT . '/admin/controllers.php';
        $posted = [];
        foreach (page_sections('ana') as $i => $sec) {
            $posted["k$i"] = ['type' => $sec['type'], 'uid' => '', 'data' => $sec['data']]; // legacy cards render an empty uid
        }
        $_POST = ['title' => 'Ana Sayfa', 'slug' => 'ana', 'sections' => $posted];
        $row = (new ReflectionMethod('Admin', 'pageRowFromPost'))->invoke(null, Theme::sectionSchemas($slug), 0);
        $_POST = [];
        eq(['s_000000000a', 's_000000000b'], array_column(json_decode($row['sections'], true), 'uid'));
    },
    'dismissed_not_listed' => function () {
        $slug = sync_setup();
        set_demo($slug, grown_demo());
        DemoSync::dismiss($slug, ['page:dugun', 'section:s_00000000ff', 'item:products/lale', 'bozuk-anahtar']);
        eq(empty_diff(), DemoSync::diff($slug));
        eq(0, DemoSync::pendingCount($slug));
    },
    'apply_adds_safely' => function () {
        $slug = sync_setup();
        $before = page_sections('ana');
        set_demo($slug, grown_demo());
        $log = DemoSync::apply($slug, ['pages' => ['dugun'], 'sections' => ['s_00000000ff'], 'items' => ['products/lale']], false);
        ok(count($log) >= 3, 'günlük satırları');
        eq('draft', DB::value("SELECT status FROM {pages} WHERE slug = 'dugun'"));
        eq(0, (int)DB::value("SELECT is_home FROM {pages} WHERE slug = 'dugun'"));
        $after = page_sections('ana');
        eq(3, count($after));
        eq('s_00000000ff', $after[1]['uid']);
        eq(true, $after[1]['hidden']);
        eq($before[0], $after[0]);
        eq($before[1], $after[2]);
        $pid = (int)DB::value("SELECT id FROM {pages} WHERE slug = 'ana'");
        eq(1, (int)DB::value("SELECT COUNT(*) FROM {revisions} WHERE kind = 'page' AND ref_id = ?", [$pid]));
        eq('draft', DB::value("SELECT status FROM {items} WHERE collection = 'products' AND slug = 'lale'"));
        eq(2, (int)DB::value("SELECT sort FROM {items} WHERE slug = 'lale'") >= 2 ? 2 : 0, 'listenin sonuna');
        eq(empty_diff(), DemoSync::diff($slug));
    },
    'apply_first_demo_section_goes_first' => function () {
        $slug = sync_setup();
        $d = sync_demo();
        array_unshift($d['pages'][1]['sections'], ['uid' => 's_00000000aa', 'type' => 'text', 'data' => []]);
        set_demo($slug, $d);
        DemoSync::apply($slug, ['sections' => ['s_00000000aa']], false);
        eq('s_00000000aa', page_sections('hakkimizda')[0]['uid']);
    },
    'apply_missing_anchor_goes_last' => function () {
        $slug = sync_setup();
        $s = page_sections('ana');
        DB::query("UPDATE {pages} SET sections = ? WHERE slug = 'ana'", [json_encode([$s[0]])]);
        DemoSync::dismiss($slug, ['section:s_000000000b']);
        $d = sync_demo();
        $d['pages'][0]['sections'][] = ['uid' => 's_00000000ee', 'type' => 'cta', 'data' => []];
        set_demo($slug, $d);
        DemoSync::apply($slug, ['sections' => ['s_00000000ee']], false);
        eq(['s_000000000a', 's_00000000ee'], array_column(page_sections('ana'), 'uid'));
    },
    'apply_ignores_unknown_keys' => function () {
        $slug = sync_setup();
        $count = (int)DB::value('SELECT COUNT(*) FROM {pages}');
        DemoSync::apply($slug, ['pages' => ['ana', 'olmayan'], 'sections' => ['s_000000000a'], 'items' => ['products/gul-buketi', '../x']], false);
        eq($count, (int)DB::value('SELECT COUNT(*) FROM {pages}'));
        eq(2, count(page_sections('ana')));
    },
    'existing_slug_page_not_listed' => function () {
        $slug = sync_setup();
        set_demo($slug, grown_demo());
        $now = date('Y-m-d H:i:s');
        DB::insert('pages', ['title' => 'Bizim düğün sayfamız', 'slug' => 'dugun', 'sections' => '[]', 'updated_at' => $now, 'created_at' => $now]);
        eq([], DemoSync::diff($slug)['pages']);
    },
    'unknown_collection_skipped' => function () {
        $slug = sync_setup();
        $d = sync_demo();
        $d['items']['olmayan'] = [['title' => 'X', 'slug' => 'x']];
        set_demo($slug, $d);
        eq([], DemoSync::diff($slug)['items']);
    },
    'picked_sections_keep_demo_order' => function () {
        $slug = sync_setup();
        $d = sync_demo();
        array_splice($d['pages'][0]['sections'], 1, 0, [
            ['uid' => 's_00000000c1', 'type' => 'stats', 'data' => []],
            ['uid' => 's_00000000c2', 'type' => 'cta', 'data' => []],
        ]);
        set_demo($slug, $d);
        DemoSync::apply($slug, ['sections' => ['s_00000000c1', 's_00000000c2']], false);
        eq(['s_000000000a', 's_00000000c1', 's_00000000c2', 's_000000000b'], array_column(page_sections('ana'), 'uid'));
    },
    'anchor_falls_back_to_nearest_present' => function () {
        $slug = sync_setup();
        $d = sync_demo();
        array_splice($d['pages'][0]['sections'], 1, 0, [
            ['uid' => 's_00000000d1', 'type' => 'stats', 'data' => []],
            ['uid' => 's_00000000d2', 'type' => 'cta', 'data' => []],
        ]);
        set_demo($slug, $d);
        DemoSync::apply($slug, ['sections' => ['s_00000000d2']], false); // d1 not picked: d2 still goes right after a
        eq(['s_000000000a', 's_00000000d2', 's_000000000b'], array_column(page_sections('ana'), 'uid'));
    },
];
