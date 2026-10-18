<?php
/** True when the HTML could run script, judged as a browser parses it: on* attributes, script schemes, dangerous tags. */
function runs_script(string $html): bool
{
    $doc = new DOMDocument();
    libxml_use_internal_errors(true);
    $doc->loadHTML('<?xml encoding="UTF-8"><div>' . $html . '</div>', LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD);
    libxml_clear_errors();
    foreach ($doc->getElementsByTagName('*') as $el) {
        if (in_array(strtolower($el->localName), ['script', 'svg', 'math', 'iframe', 'object', 'embed', 'img', 'style'], true)) {
            return true;
        }
        foreach ($el->attributes as $attr) {
            $n = strtolower($attr->name);
            $v = preg_replace('/[\x00-\x20]+/', '', html_entity_decode($attr->value, ENT_QUOTES | ENT_HTML5));
            if (str_starts_with($n, 'on') || in_array($n, ['style', 'autofocus', 'srcdoc'], true) || preg_match('/^(javascript|vbscript|data):/i', $v)) {
                return true;
            }
        }
    }
    return false;
}

return [
    // H2 — richtext sanitizer
    'clean_html_blocks_bypass_payloads' => function () {
        $payloads = [
            '<a href="#"/onmouseover="alert(1)">x</a>',
            '<a href=x/onclick=alert(1)>x</a>',
            '<a href=javascript:alert(2)>x</a>',
            '<a href="java&#115;cript:alert(3)">x</a>',
            "<a href=\"jav\tascript:alert(4)\">x</a>",
            '<a href="javascript&colon;alert(5)">x</a>',
            '<a href="#"/autofocus/tabindex="0"/onfocus="alert(6)">y</a>',
            '<p onclick=alert(7)>a</p>',
            '<img src=x onerror=alert(8)>',
            '<svg/onload=alert(9)>',
            '<span style="background:url(javascript:alert(10))">s</span>',
            '<a href="data:text/html,<script>alert(11)</script>">d</a>',
            '<scr<script>ipt>alert(12)</script>',
            '<p><a href=" JaVaScRiPt:alert(13)">x</a></p>',
        ];
        foreach ($payloads as $p) {
            $out = clean_html($p);
            ok(!runs_script($out), "temizlenmedi: $p → $out");
        }
    },
    'clean_html_keeps_safe_markup' => function () {
        $safe = '<p>Merhaba <strong>dünya</strong>, <em>“tırnak”</em> &amp; <a href="/iletisim">yazın</a></p><ul><li>Bir</li><li>İki</li></ul><h3>Başlık</h3><p><a href="https://ornek.com/a?b=1&amp;c=2">dış</a> <a href="mailto:a@b.co">posta</a> <a href="tel:+902125550000">ara</a><br>satır</p>';
        eq($safe, clean_html($safe));
    },
    'unsafe_html_detects_payloads_not_safe_markup' => function () {
        ok(ThemeCheck::unsafeHtml('<a href=javascript:alert(1)>x</a>'));
        ok(!ThemeCheck::unsafeHtml('<p>Merhaba <a href="/iletisim">yazın</a></p>'));
    },
    // H1 — custom CSS
    'custom_css_cannot_break_out_of_style' => function () {
        test_db();
        Settings::set('custom_css', '.x{}</sty</sty</stylelele><img src=x onerror=alert(1)>');
        $head = Theme::headAssets();
        ok(substr_count(strtolower($head), '</style') === substr_count(strtolower($head), '<style'), 'stil etiketinden kaçış: ' . $head);
        ok(!str_contains($head, '<img'), 'img sızdı');
    },
    // H3 — SVG
    'svg_bypasses_rejected' => function () {
        $bad = [
            '<svg xmlns="http://www.w3.org/2000/svg"><x:script xmlns:x="http://www.w3.org/2000/svg">alert(1)</x:script></svg>',
            '<?xml version="1.0"?><!DOCTYPE svg [<!ENTITY s "&#60;script&#62;alert(1)&#60;/script&#62;">]><svg xmlns="http://www.w3.org/2000/svg">&s;</svg>',
            '<svg xmlns="http://www.w3.org/2000/svg"><a href="javascript:alert(1)"><text>x</text></a></svg>',
            '<svg xmlns="http://www.w3.org/2000/svg"><animate onbegin="alert(1)"/></svg>',
            '<svg xmlns="http://www.w3.org/2000/svg"><set attributeName="href" to="javascript:alert(1)"/></svg>',
            '<svg xmlns="http://www.w3.org/2000/svg"><use href="https://kotu.example/x.svg#a"/></svg>',
            '<svg xmlns="http://www.w3.org/2000/svg"><style>@import url(https://kotu.example/x.css)</style></svg>',
        ];
        foreach ($bad as $svg) {
            ok(!Media::svgSafe($svg), "kabul edilmemeli: $svg");
        }
        ok(Media::svgSafe('<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24"><path d="M0 0h24v24H0z" fill="#333"/><circle cx="12" cy="12" r="4"/></svg>'), 'temiz logo kabul edilmeli');
    },
    // M4 — open redirect
    'safe_back_path_only' => function () {
        eq('/iletisim', safe_back('/iletisim'));
        eq('/hizmetler?x=1', safe_back('/hizmetler?x=1'));
        foreach (['/\\evil.example/x', '//evil.example', 'https://evil.example', "/a\r\nLocation: x", 'javascript:alert(1)', '/\\/x', ''] as $v) {
            eq('/', safe_back($v), var_export($v, true));
        }
    },
    // M2 — login lockout
    'lockout_is_per_ip_and_email' => function () {
        test_db();
        $_SERVER['REMOTE_ADDR'] = '203.0.113.9';
        for ($i = 0; $i < 5; $i++) {
            DB::insert('login_attempts', ['ip' => '198.51.100.7', 'email' => 'admin@site.test', 'created_at' => date('Y-m-d H:i:s')]);
        }
        ok(!Auth::isLocked('admin@site.test'), 'başka IP\'den saldırgan, yöneticiyi kilitlememeli');
        $_SERVER['REMOTE_ADDR'] = '198.51.100.7';
        ok(Auth::isLocked('admin@site.test'), 'saldırgan IP kilitlenmeli');
        $_SERVER['REMOTE_ADDR'] = '203.0.113.9';
        for ($i = 0; $i < 30; $i++) {
            DB::insert('login_attempts', ['ip' => '192.0.2.' . $i, 'email' => 'admin@site.test', 'created_at' => date('Y-m-d H:i:s')]);
        }
        ok(Auth::isLocked('admin@site.test'), 'çok sayıda IP\'den dağıtık deneme e-postayı kilitlemeli');
        unset($_SERVER['REMOTE_ADDR']);
    },
    'old_login_attempts_pruned' => function () {
        test_db();
        DB::insert('login_attempts', ['ip' => '1.1.1.1', 'email' => 'x@y.z', 'created_at' => date('Y-m-d H:i:s', time() - 86400 * 2)]);
        Auth::isLocked('x@y.z');
        eq(0, (int)DB::value('SELECT COUNT(*) FROM {login_attempts}'));
    },
    // M3 — IPv6 rate limit key
    'rate_ip_groups_ipv6_by_64' => function () {
        eq('203.0.113.5', rate_ip('203.0.113.5'));
        eq(rate_ip('2001:db8:1:2:aaaa::1'), rate_ip('2001:0db8:0001:0002:ffff:ffff:ffff:ffff'));
        ok(rate_ip('2001:db8:1:2::1') !== rate_ip('2001:db8:1:3::1'));
    },
    // M1 — editor-visible settings
    'editor_cannot_see_sensitive_settings' => function () {
        require_once ROOT . '/admin/controllers.php';
        $names = [];
        foreach (Admin::settingsGroupsFor(false) as $fields) {
            foreach ($fields as $f) {
                $names[] = $f['name'];
            }
        }
        foreach (['notify_email', 'showcase_visibility', 'privacy_url', 'cookie_banner', 'form_consent', 'smtp_host', 'maintenance_mode', 'auto_backup'] as $n) {
            ok(!in_array($n, $names, true), "editör görmemeli: $n");
        }
        ok(in_array('site_title', $names, true), 'editör site adını görmeli');
    },
    // L6 — redirect loops
    'redirect_cycle_rejected' => function () {
        test_db();
        Redirects::save('/a', '/b', 301);
        Redirects::save('/b', '/c', 301);
        throws(fn() => Redirects::save('/c', '/a', 301), RuntimeException::class);
    },
    // L1 — map embed
    'map_embed_strict' => function () {
        ok(valid_map_embed('https://www.google.com/maps/embed?pb=1'));
        ok(valid_map_embed('https://www.google.com.tr/maps/embed?pb=1'));
        ok(!valid_map_embed('https://google.attacker.example/maps/x'));
        ok(!valid_map_embed('https://www.google.com/maps/x'), 'yalnızca yerleştirme adresi');
    },
    // L2 — decompression bomb
    'huge_image_dimensions_rejected' => function () {
        $f = tmpdir() . '/bomb.png';
        // minimal PNG with a 20000×20000 IHDR (no pixel data needed for getimagesize)
        $ihdr = pack('NNCCCCC', 20000, 20000, 8, 6, 0, 0, 0);
        $png = "\x89PNG\r\n\x1a\n" . pack('N', 13) . 'IHDR' . $ihdr . pack('N', crc32('IHDR' . $ihdr));
        file_put_contents($f, $png);
        ok(Media::tooManyPixels($f), '400 MP reddedilmeli');
        ok(!Media::tooManyPixels(THEMES . '/cicekci/preview.jpg'));
    },
];
