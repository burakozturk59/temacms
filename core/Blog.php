<?php
declare(strict_types=1);

/**
 * Blog posts: /blog (paged list), /blog/<slug> and /blog/feed.xml. Posts are richtext, cleaned on save,
 * and visible once published with a publish date in the past (scheduling works by setting a future date).
 */
final class Blog
{
    public static function title(): string
    {
        return trim((string)setting('blog_title', '')) ?: 'Blog';
    }

    public static function perPage(): int
    {
        return max(1, min(48, (int)setting('blog_per_page', '9')));
    }

    /** @return array{posts: list<array>, total: int, pages: int, page: int} */
    public static function published(int $page = 1, ?int $per = null): array
    {
        $per ??= self::perPage();
        $page = max(1, $page);
        $where = "status = 'published' AND published_at <= ?";
        $now = date('Y-m-d H:i:s');
        $total = (int)DB::value("SELECT COUNT(*) FROM {posts} WHERE $where", [$now]);
        $posts = DB::all("SELECT * FROM {posts} WHERE $where ORDER BY published_at DESC, id DESC LIMIT " . (int)$per . ' OFFSET ' . (int)(($page - 1) * $per), [$now]);
        return ['posts' => $posts, 'total' => $total, 'pages' => (int)max(1, ceil($total / $per)), 'page' => $page];
    }

    public static function latest(int $n = 3): array
    {
        return DemoPreview::active() ? [] : self::published(1, max(1, min(12, $n)))['posts'];
    }

    /** A visible post by slug; $any also finds drafts and scheduled posts (admin preview). */
    public static function find(string $slug, bool $any = false): ?array
    {
        $row = DB::one('SELECT * FROM {posts} WHERE slug = ?', [$slug]);
        if (!$row || $any) {
            return $row;
        }
        return $row['status'] === 'published' && $row['published_at'] <= date('Y-m-d H:i:s') ? $row : null;
    }

    public static function save(array $in, int $id = 0): int
    {
        $title = mb_substr(trim(strip_tags((string)($in['title'] ?? ''))), 0, 200);
        if ($title === '') {
            throw new RuntimeException('Yazının başlığı gerekli.');
        }
        $slug = slugify((string)($in['slug'] ?? '') ?: $title) ?: 'yazi';
        $base = $slug;
        for ($n = 2; DB::value('SELECT id FROM {posts} WHERE slug = ? AND id <> ?', [$slug, $id]); $n++) {
            $slug = $base . '-' . $n;
        }
        $when = strtotime((string)($in['published_at'] ?? '')) ?: time();
        $seo = array_filter([
            'title' => mb_substr(trim(strip_tags((string)($in['seo_title'] ?? ''))), 0, 200),
            'description' => mb_substr(trim(strip_tags((string)($in['seo_description'] ?? ''))), 0, 300),
            'noindex' => !empty($in['noindex']) ? '1' : '',
        ]);
        $row = [
            'title' => $title, 'slug' => $slug,
            'excerpt' => mb_substr(trim(strip_tags((string)($in['excerpt'] ?? ''))), 0, 500) ?: null,
            'content' => clean_html((string)($in['content'] ?? '')),
            'cover' => Fields::safeImage((string)($in['cover'] ?? '')) ?: null,
            'status' => ($in['status'] ?? '') === 'published' ? 'published' : 'draft',
            'published_at' => date('Y-m-d H:i:s', $when),
            'seo' => $seo ? json_encode($seo, JSON_UNESCAPED_UNICODE) : null,
            'updated_at' => date('Y-m-d H:i:s'),
        ];
        if ($id) {
            DB::update('posts', $row, ['id' => $id]);
            return $id;
        }
        return DB::insert('posts', $row + ['author_id' => Auth::user()['id'] ?? null, 'created_at' => date('Y-m-d H:i:s')]);
    }

    public static function url(array $post): string
    {
        return url('blog/' . $post['slug']);
    }

    public static function readingMinutes(string $html): int
    {
        return max(1, (int)round(str_word_count(strip_tags($html), 0, 'ÇĞİÖŞÜçğıöşü') / 220));
    }

    /** SEO context for Seo::head(): the post is shaped like a collection item of the "Blog" collection. */
    public static function seoContext(array $post): array
    {
        return [
            'type' => 'post',
            'item' => ['title' => $post['title'], 'seo' => $post['seo'], 'updated_at' => $post['updated_at'], 'published_at' => $post['published_at'],
                'data' => ['summary' => (string)$post['excerpt'] ?: strip_tags((string)$post['content']), 'image' => (string)$post['cover']]],
            'coll' => ['key' => '__blog', 'label' => self::title(), 'slug' => 'blog'],
        ];
    }

    public static function rss(): string
    {
        $site = (string)setting('site_title', '');
        $x = '<?xml version="1.0" encoding="UTF-8"?>' . "\n" . '<rss version="2.0" xmlns:atom="http://www.w3.org/2005/Atom"><channel>';
        $x .= '<title>' . self::xml(self::title() . ($site !== '' ? ' — ' . $site : '')) . '</title>';
        $x .= '<link>' . self::xml(full_url('blog')) . '</link>';
        $x .= '<atom:link href="' . self::xml(full_url('blog/feed.xml')) . '" rel="self" type="application/rss+xml"/>';
        $x .= '<description>' . self::xml((string)setting('blog_description', '') ?: self::title()) . '</description><language>tr-TR</language>';
        foreach (self::published(1, 20)['posts'] as $p) {
            $link = full_url('blog/' . $p['slug']);
            $x .= '<item><title>' . self::xml($p['title']) . '</title><link>' . self::xml($link) . '</link><guid>' . self::xml($link) . '</guid>'
                . '<pubDate>' . date(DATE_RSS, strtotime($p['published_at'])) . '</pubDate>'
                . '<description>' . self::xml((string)$p['excerpt'] ?: mb_substr(trim(strip_tags((string)$p['content'])), 0, 300)) . '</description></item>';
        }
        return $x . '</channel></rss>';
    }

    private static function xml(string $s): string
    {
        return htmlspecialchars(html_entity_decode(strip_tags($s), ENT_QUOTES | ENT_HTML5, 'UTF-8'), ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }
}
