<?php
function blog_post(array $over = []): int
{
    return Blog::save($over + ['title' => 'Masajın faydaları', 'excerpt' => 'Kısa özet.', 'content' => '<p>İçerik</p>', 'status' => 'published', 'published_at' => date('Y-m-d H:i', time() - 3600)]);
}

return [
    'save_sanitizes_and_unique_slug' => function () {
        test_db();
        $a = blog_post(['title' => '<b>Masaj</b> rehberi', 'content' => '<p>Merhaba<img src=x onerror=alert(1)></p><script>x</script>']);
        $b = blog_post(['title' => 'Masaj rehberi']);
        $ra = DB::one('SELECT * FROM {posts} WHERE id = ?', [$a]);
        eq('Masaj rehberi', $ra['title']);
        eq('masaj-rehberi', $ra['slug']);
        eq('masaj-rehberi-2', DB::value('SELECT slug FROM {posts} WHERE id = ?', [$b]));
        ok(!str_contains($ra['content'], 'onerror') && !str_contains($ra['content'], 'script'), $ra['content']);
    },
    'unsafe_cover_rejected' => function () {
        test_db();
        $id = blog_post(['cover' => 'javascript:alert(1)']);
        eq('', (string)DB::value('SELECT cover FROM {posts} WHERE id = ?', [$id]));
    },
    'published_excludes_drafts_and_future' => function () {
        test_db();
        blog_post(['title' => 'Yayında']);
        blog_post(['title' => 'Taslak', 'status' => 'draft']);
        blog_post(['title' => 'Gelecek', 'published_at' => date('Y-m-d H:i', time() + 86400)]);
        eq(['Yayında'], array_column(Blog::published()['posts'], 'title'));
        ok(Blog::find('taslak') === null && Blog::find('gelecek') === null, 'yayında olmayan bulunmamalı');
        ok(Blog::find('taslak', true) !== null, 'önizleme için bulunmalı');
    },
    'pagination' => function () {
        test_db();
        for ($i = 1; $i <= 5; $i++) {
            blog_post(['title' => "Yazı $i", 'published_at' => date('Y-m-d H:i', time() - 3600 * (10 - $i))]);
        }
        $p1 = Blog::published(1, 2);
        eq(5, $p1['total']);
        eq(3, $p1['pages']);
        eq(['Yazı 5', 'Yazı 4'], array_column($p1['posts'], 'title'));
        eq(['Yazı 1'], array_column(Blog::published(3, 2)['posts'], 'title'));
        eq([], Blog::published(9, 2)['posts']);
    },
    'rss_is_valid_and_escaped' => function () {
        test_db();
        Settings::set('site_title', 'Nefes & Co');
        blog_post(['title' => 'Çay & "sohbet" ' . "'özel'", 'excerpt' => 'A > B & C']);
        $xml = Blog::rss();
        $doc = simplexml_load_string($xml);
        ok($doc !== false, 'geçerli XML olmalı');
        eq('Çay & "sohbet" ' . "'özel'", (string)$doc->channel->item[0]->title);
        eq('A > B & C', (string)$doc->channel->item[0]->description);
    },
    'post_head_has_blogposting' => function () {
        test_db();
        $id = blog_post(['title' => 'Uyku ve masaj', 'cover' => 'https://images.example/k.jpg']);
        $head = Seo::head(Blog::seoContext(DB::one('SELECT * FROM {posts} WHERE id = ?', [$id])));
        ok(str_contains($head, '"BlogPosting"'), 'BlogPosting yok');
        ok(str_contains($head, '<title>Uyku ve masaj'), 'başlık');
        ok(str_contains($head, 'og:image'), 'görsel');
    },
    'reading_minutes' => function () {
        eq(1, Blog::readingMinutes('<p>kısa</p>'));
        eq(3, Blog::readingMinutes('<p>' . str_repeat('kelime ', 600) . '</p>'));
    },
];
