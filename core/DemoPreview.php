<?php
declare(strict_types=1);

/**
 * Live, read-only preview of a theme's demo straight from themes/<slug>/demo.json.
 * Nothing is imported: settings, pages, menus and collection items are served from
 * the JSON in memory, so a demo can be browsed before (or without) installing it.
 * URL space: /demo/<slug>/[page-slug | collection-slug/item-slug]
 */
final class DemoPreview
{
    private static ?string $slug = null;
    private static array $data = [];

    public static function start(string $slug): void
    {
        self::$slug = $slug;
        self::$data = Importer::demoData($slug);
    }

    public static function active(): bool
    {
        return self::$slug !== null;
    }

    public static function slug(): string
    {
        return (string)self::$slug;
    }

    /** Base path of the preview, e.g. "demo/cicekci". */
    public static function base(): string
    {
        return 'demo/' . self::$slug;
    }

    public static function setting(string $key, mixed $default): mixed
    {
        if ($key === 'theme') {
            return self::$slug;
        }
        if ($key === 'theme_options_' . self::$slug) {
            return self::$data['options'] ?? [];
        }
        $v = self::$data['settings'][$key] ?? null;
        if ($v === null || $v === '') {
            return $default;
        }
        return in_array($key, ['logo', 'favicon', 'app_icon'], true) ? self::asset((string)$v) : $v;
    }

    /** demo-assets/x.jpg -> themes/<slug>/demo-assets/x.jpg; remote URLs stay as they are. */
    public static function asset(string $v): string
    {
        return str_starts_with($v, 'demo-assets/') && !str_contains($v, '..') ? 'themes/' . self::$slug . '/' . $v : $v;
    }

    public static function menu(string $location): array
    {
        return self::$data['menus'][$location] ?? [];
    }

    /** Collection items shaped like database rows. */
    public static function items(string $collection): array
    {
        $out = [];
        foreach (self::$data['items'][$collection] ?? [] as $i => $row) {
            if (($row['status'] ?? 'published') !== 'published') {
                continue;
            }
            $out[] = [
                'id' => $i + 1, 'collection' => $collection, 'title' => $row['title'],
                'slug' => slugify($row['slug'] ?? $row['title']), 'status' => 'published', 'sort' => $i,
                'data' => self::walk($row['data'] ?? []),
            ];
        }
        return $out;
    }

    /** Find a page by slug ('' = home), shaped like a database row. */
    public static function page(string $slug): ?array
    {
        $pages = self::$data['pages'] ?? [];
        foreach ($pages as $i => $p) {
            $ps = slugify($p['slug'] ?? $p['title']);
            if (($slug === '' && !empty($p['is_home'])) || ($slug !== '' && $ps === $slug)) {
                return [
                    'id' => $i + 1, 'title' => $p['title'], 'slug' => $ps, 'status' => 'published',
                    'is_home' => !empty($p['is_home']) ? 1 : 0,
                    'sections' => json_encode(self::walk($p['sections'] ?? []), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                    'meta_title' => $p['meta_title'] ?? null, 'meta_description' => $p['meta_description'] ?? null,
                    'updated_at' => date('Y-m-d H:i:s'),
                ];
            }
        }
        return $slug === '' && $pages ? self::page(slugify($pages[0]['slug'] ?? $pages[0]['title'])) : null;
    }

    private static function walk(array $data): array
    {
        foreach ($data as $k => $v) {
            if (is_array($v)) {
                $data[$k] = self::walk($v);
            } elseif (is_string($v) && str_starts_with($v, 'demo-assets/')) {
                $data[$k] = self::asset($v);
            }
        }
        return $data;
    }

    /** Render a request inside the preview. $rest is the path after /demo/<slug>/. */
    public static function dispatch(string $rest): never
    {
        header('X-Robots-Tag: noindex, nofollow');
        $rest = trim($rest, '/');
        if (!str_contains($rest, '/')) {
            if ($page = self::page($rest)) {
                echo Theme::renderPage($page);
                exit;
            }
        } else {
            [$cslug, $islug] = explode('/', $rest, 2);
            foreach (Theme::collections() as $key => $c) {
                if (($c['slug'] ?? $key) === $cslug && !empty($c['detail'])) {
                    foreach (self::items($key) as $it) {
                        if ($it['slug'] === $islug) {
                            $it['data'] = json_encode($it['data'], JSON_UNESCAPED_UNICODE);
                            echo Theme::renderItem(Theme::collection($key), $it);
                            exit;
                        }
                    }
                }
            }
        }
        http_response_code(404);
        echo Theme::renderNotFound();
        exit;
    }
}
