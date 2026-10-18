<?php
declare(strict_types=1);

/**
 * "Demodan içerik al": finds what the active theme's demo.json has that this site does not, and adds picked parts
 * without touching existing content. New pages and items arrive as drafts, new sections hidden.
 * Demo sections are matched by their uid; sections from installs older than uids are matched in order by type.
 * Everything the site already received from the demo (at install or through apply) is remembered in a baseline,
 * so content the owner deleted is not offered again.
 */
final class DemoSync
{
    /** @return array{pages: list<array>, sections: list<array>, items: list<array>} */
    public static function diff(string $slug): array
    {
        $demo = Importer::demoData($slug);
        $dismissed = array_flip(array_merge(self::dismissed($slug), self::baseline($slug)));
        $schemas = Theme::sectionSchemas($slug);
        $collections = Theme::collections($slug);

        $pages = [];
        $siteUids = [];
        foreach (DB::all('SELECT id, title, slug, sections FROM {pages}') as $p) {
            $p['sections'] = json_decode((string)$p['sections'], true) ?: [];
            $pages[$p['slug']] = $p;
            foreach ($p['sections'] as $sec) {
                if (valid_section_uid($sec['uid'] ?? null)) {
                    $siteUids[$sec['uid']] = true;
                }
            }
        }

        $out = ['pages' => [], 'sections' => [], 'items' => []];
        foreach ($demo['pages'] ?? [] as $dp) {
            $pslug = slugify((string)($dp['slug'] ?? $dp['title'] ?? ''));
            $dsecs = array_values(array_filter($dp['sections'] ?? [], fn($s) => isset($schemas[$s['type'] ?? ''])));
            if (!isset($pages[$pslug])) {
                if (!isset($dismissed["page:$pslug"])) {
                    $out['pages'][] = ['slug' => $pslug, 'title' => (string)$dp['title'], 'sections' => count($dsecs)];
                }
                continue;
            }
            $site = $pages[$pslug];
            $adopted = array_flip(self::legacyMatches($site['sections'], $dsecs, $siteUids));
            $prev = null;
            foreach ($dsecs as $sec) {
                $uid = $sec['uid'] ?? null;
                if (!valid_section_uid($uid)) {
                    continue;
                }
                $present = isset($siteUids[$uid]) || isset($adopted[$uid]);
                if (!$present && !isset($dismissed["section:$uid"])) {
                    $title = nohl((string)($sec['data']['title'] ?? ''));
                    $out['sections'][] = [
                        'uid' => $uid, 'page_id' => (int)$site['id'], 'page_slug' => $pslug, 'page_title' => $site['title'], 'type' => $sec['type'],
                        'label' => $schemas[$sec['type']]['label'] . ($title !== '' ? ' — ' . $title : ''), 'after_uid' => $prev,
                    ];
                }
                if ($present) {
                    $prev = $uid; // anchor = nearest demo section the page really has
                }
            }
        }

        foreach ($demo['items'] ?? [] as $coll => $rows) {
            if (!isset($collections[$coll])) {
                continue;
            }
            foreach ($rows as $row) {
                $islug = slugify((string)($row['slug'] ?? $row['title'] ?? ''));
                if ($islug === '' || isset($dismissed["item:$coll/$islug"])
                    || DB::value('SELECT id FROM {items} WHERE collection = ? AND slug = ?', [$coll, $islug])) {
                    continue;
                }
                $out['items'][] = ['collection' => (string)$coll, 'slug' => $islug, 'title' => (string)$row['title']];
            }
        }
        return $out;
    }

    /**
     * Sections saved before uids existed, matched to demo sections in order by type, so a demo section
     * inserted in between does not shift the rest.
     * @param array<string,true> $siteUids uids already used anywhere on the site
     * @return array<int,string> site section index => demo uid
     */
    private static function legacyMatches(array $siteSections, array $demoSections, array $siteUids): array
    {
        $legacy = [];
        foreach ($siteSections as $i => $x) {
            if (!valid_section_uid($x['uid'] ?? null)) {
                $legacy[] = [$i, (string)($x['type'] ?? '')];
            }
        }
        $out = [];
        $cursor = 0;
        foreach ($demoSections as $sec) {
            $uid = $sec['uid'] ?? null;
            if (!valid_section_uid($uid) || isset($siteUids[$uid])) {
                continue;
            }
            for ($k = $cursor; $k < count($legacy); $k++) {
                if ($legacy[$k][1] === ($sec['type'] ?? '')) {
                    $out[$legacy[$k][0]] = $uid;
                    $cursor = $k + 1;
                    break;
                }
            }
        }
        return $out;
    }

    public static function pendingCount(string $slug): int
    {
        try {
            $d = self::diff($slug);
        } catch (Throwable) {
            return 0;
        }
        return count($d['pages']) + count($d['sections']) + count($d['items']);
    }

    /**
     * Adds the picked demo content. Keys not in the current diff are ignored.
     * @param array{pages?: list<string>, sections?: list<string>, items?: list<string>} $pick
     * @return list<string> log lines
     */
    public static function apply(string $slug, array $pick, bool $downloadImages): array
    {
        @set_time_limit(300);
        $diff = self::diff($slug);
        $demo = Importer::demoData($slug);
        $imp = new Importer($slug, $downloadImages);
        $now = date('Y-m-d H:i:s');
        $log = [];
        $added = [];

        $wantPages = array_intersect(array_column($diff['pages'], 'slug'), (array)($pick['pages'] ?? []));
        foreach ($demo['pages'] ?? [] as $dp) {
            $pslug = slugify((string)($dp['slug'] ?? $dp['title'] ?? ''));
            if (!in_array($pslug, $wantPages, true)) {
                continue;
            }
            DB::insert('pages', [
                'title' => $dp['title'], 'slug' => $pslug, 'status' => 'draft', 'is_home' => 0,
                'sections' => json_encode(array_map([$imp, 'sanitizeSection'], $imp->prepare(with_section_uids($dp['sections'] ?? []))), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                'meta_title' => $dp['meta_title'] ?? null, 'meta_description' => $dp['meta_description'] ?? null,
                'seo' => !empty($dp['seo']) ? json_encode($imp->prepare($dp['seo']), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : null,
                'sort' => (int)DB::value('SELECT COALESCE(MAX(sort), 0) + 1 FROM {pages}'), 'updated_at' => $now, 'created_at' => $now,
            ]);
            $added = array_merge($added, self::demoKeys(['pages' => [$dp]]));
            $log[] = '“' . $dp['title'] . '” sayfası taslak olarak eklendi';
        }

        $wantSections = (array)($pick['sections'] ?? []);
        $byPage = [];
        foreach ($diff['sections'] as $s) {
            if (in_array($s['uid'], $wantSections, true)) {
                $byPage[$s['page_slug']][] = $s;
            }
        }
        $demoSections = [];
        $demoByPage = [];
        $siteUids = [];
        foreach ($demo['pages'] ?? [] as $dp) {
            $demoByPage[slugify((string)($dp['slug'] ?? $dp['title'] ?? ''))] = $dp['sections'] ?? [];
            foreach ($dp['sections'] ?? [] as $sec) {
                if (valid_section_uid($sec['uid'] ?? null)) {
                    $demoSections[$sec['uid']] = $sec;
                }
            }
        }
        foreach (DB::all('SELECT sections FROM {pages}') as $p) {
            foreach (json_decode((string)$p['sections'], true) ?: [] as $sec) {
                if (valid_section_uid($sec['uid'] ?? null)) {
                    $siteUids[$sec['uid']] = true;
                }
            }
        }
        foreach ($byPage as $pslug => $list) {
            $page = DB::one('SELECT * FROM {pages} WHERE slug = ?', [$pslug]);
            if (!$page) {
                continue;
            }
            Revisions::snapshot('page', (int)$page['id'], $page);
            $sections = json_decode((string)$page['sections'], true) ?: [];
            // legacy sections take the uid of the demo section they match, so new ones land next to their demo neighbours
            foreach (self::legacyMatches($sections, $demoByPage[$pslug] ?? [], $siteUids) as $i => $uid) {
                $sections[$i] = ['uid' => $uid] + $sections[$i];
            }
            $chain = []; // anchor => last section inserted after it, so picked neighbours keep their demo order
            foreach ($list as $s) {
                $new = $imp->sanitizeSection($imp->prepare($demoSections[$s['uid']]));
                $new['hidden'] = true;
                $anchor = $chain[$s['after_uid'] ?? ''] ?? $s['after_uid'];
                $chain[$s['after_uid'] ?? ''] = $s['uid'];
                $pos = count($sections);
                if ($anchor === null) {
                    $pos = 0;
                } else {
                    foreach ($sections as $i => $sec) {
                        if (($sec['uid'] ?? null) === $anchor) {
                            $pos = $i + 1;
                            break;
                        }
                    }
                }
                array_splice($sections, $pos, 0, [$new]);
                $added[] = 'section:' . $s['uid'];
                $log[] = '“' . $page['title'] . '” sayfasına “' . $s['label'] . '” bölümü gizli olarak eklendi';
            }
            DB::update('pages', ['sections' => json_encode($sections, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), 'updated_at' => $now], ['id' => $page['id']]);
        }

        $wantItems = array_intersect(array_map(fn($i) => $i['collection'] . '/' . $i['slug'], $diff['items']), (array)($pick['items'] ?? []));
        foreach ($demo['items'] ?? [] as $coll => $rows) {
            foreach ($rows as $row) {
                $islug = slugify((string)($row['slug'] ?? $row['title'] ?? ''));
                if (!in_array("$coll/$islug", $wantItems, true)) {
                    continue;
                }
                DB::insert('items', [
                    'collection' => $coll, 'title' => $row['title'], 'slug' => $islug,
                    'data' => json_encode($imp->sanitizeItem((string)$coll, $imp->prepare($row['data'] ?? [])), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                    'seo' => !empty($row['seo']) ? json_encode($imp->prepare($row['seo']), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : null,
                    'status' => 'draft', 'sort' => (int)DB::value('SELECT COALESCE(MAX(sort), -1) + 1 FROM {items} WHERE collection = ?', [$coll]),
                    'updated_at' => $now, 'created_at' => $now,
                ]);
                $added[] = "item:$coll/$islug";
                $log[] = '“' . $row['title'] . '” taslak olarak eklendi';
            }
        }
        self::remember($slug, $added);
        return $log;
    }

    /** Keys (page:slug, section:uid, item:coll/slug) of everything in a demo (or part of one). */
    public static function demoKeys(array $demo): array
    {
        $keys = [];
        foreach ($demo['pages'] ?? [] as $dp) {
            $keys[] = 'page:' . slugify((string)($dp['slug'] ?? $dp['title'] ?? ''));
            foreach ($dp['sections'] ?? [] as $sec) {
                if (valid_section_uid($sec['uid'] ?? null)) {
                    $keys[] = 'section:' . $sec['uid'];
                }
            }
        }
        foreach ($demo['items'] ?? [] as $coll => $rows) {
            foreach ($rows as $row) {
                $keys[] = "item:$coll/" . slugify((string)($row['slug'] ?? $row['title'] ?? ''));
            }
        }
        return $keys;
    }

    /** Records demo content the site has received, so it is never offered again (even after the owner deletes it). */
    public static function remember(string $slug, array $keys): void
    {
        if ($keys) {
            Settings::set('demo_baseline_' . $slug, array_values(array_unique(array_merge(self::baseline($slug), $keys))));
        }
    }

    /**
     * Gives uid-less sections (saved before uids existed) the uid of the demo section they match,
     * so saving such a page in the editor keeps it recognisable for "Demodan içerik al".
     */
    public static function adoptUids(string $slug, string $pageSlug, array $sections): array
    {
        try {
            $demo = Importer::demoData($slug);
        } catch (Throwable) {
            return $sections;
        }
        $demoSections = [];
        foreach ($demo['pages'] ?? [] as $dp) {
            if (slugify((string)($dp['slug'] ?? $dp['title'] ?? '')) === $pageSlug) {
                $demoSections = $dp['sections'] ?? [];
            }
        }
        if (!$demoSections) {
            return $sections;
        }
        $used = [];
        foreach (DB::all('SELECT slug, sections FROM {pages}') as $p) {
            if ($p['slug'] === $pageSlug) {
                continue;
            }
            foreach (json_decode((string)$p['sections'], true) ?: [] as $sec) {
                if (valid_section_uid($sec['uid'] ?? null)) {
                    $used[$sec['uid']] = true;
                }
            }
        }
        foreach ($sections as $sec) {
            if (valid_section_uid($sec['uid'] ?? null)) {
                $used[$sec['uid']] = true;
            }
        }
        foreach (self::legacyMatches($sections, $demoSections, $used) as $i => $uid) {
            $sections[$i]['uid'] = $uid;
        }
        return $sections;
    }

    /** @return list<string> */
    private static function baseline(string $slug): array
    {
        return array_values(array_filter((array)Settings::get('demo_baseline_' . $slug, []), 'is_string'));
    }

    /** Hides demo content the site owner does not want ("Bir daha gösterme"). Keys: page:slug, section:uid, item:coll/slug */
    public static function dismiss(string $slug, array $keys): void
    {
        $keys = array_filter($keys, fn($k) => is_string($k) && preg_match('#^(page:[a-z0-9\-]+|section:s_[a-f0-9]{10}|item:[a-z0-9_\-]+/[a-z0-9\-]+)$#', $k));
        Settings::set('demo_sync_dismissed_' . $slug, array_values(array_unique(array_merge(self::dismissed($slug), $keys))));
    }

    /** @return list<string> */
    private static function dismissed(string $slug): array
    {
        return array_values(array_filter((array)Settings::get('demo_sync_dismissed_' . $slug, []), 'is_string'));
    }
}
