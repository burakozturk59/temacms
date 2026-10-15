<?php
declare(strict_types=1);

/** Site-wide SEO health check: finds problems across pages, items, menus, media and settings. */
final class SeoAudit
{
    /**
     * @return array{score:int, issues:list<array{level:string,title:string,detail:string,link:string,items:list<array{label:string,link:string}>}>, ok:list<string>}
     */
    public static function run(): array
    {
        $issues = [];
        $ok = [];
        $add = function (string $level, string $title, string $detail, string $link = '', array $items = []) use (&$issues) {
            $issues[] = compact('level', 'title', 'detail', 'link', 'items');
        };

        if (setting('seo_noindex_site', '0') === '1') {
            $add('critical', 'Site arama motorlarından gizli', 'SEO → Genel bölümündeki "Siteyi arama motorlarından gizle" açık. Yayına çıktıysanız kapatın, yoksa Google siteyi listelemez.', admin_url('seo') . '#genel');
        }

        // ----- content rows -----
        $rows = [];
        foreach (DB::all('SELECT * FROM {pages} WHERE status = "published" ORDER BY sort') as $p) {
            $rows[] = ['kind' => 'page', 'row' => $p, 'label' => nohl($p['title']), 'edit' => admin_url('pages/edit/' . $p['id']), 'ctx' => SeoAnalyzer::pageContext($p)];
        }
        foreach (Theme::collections() as $key => $c) {
            if (empty($c['detail'])) {
                continue;
            }
            $c['key'] = $key;
            foreach (DB::all('SELECT * FROM {items} WHERE collection = ? AND status = "published" ORDER BY sort', [$key]) as $it) {
                $rows[] = ['kind' => 'item', 'row' => $it, 'label' => $it['title'] . ' (' . $c['singular'] . ')', 'edit' => admin_url("items/$key/edit/" . $it['id']), 'ctx' => SeoAnalyzer::itemContext($it, $c)];
            }
        }
        $indexable = array_values(array_filter($rows, fn($r) => Seo::isIndexable($r['row'])));

        $noFocus = $low = $noDesc = $noindex = [];
        $titles = [];
        foreach ($rows as $r) {
            $seo = json_decode((string)($r['row']['seo'] ?? ''), true) ?: [];
            $item = ['label' => $r['label'], 'link' => $r['edit']];
            if (!Seo::isIndexable($r['row'])) {
                $noindex[] = $item;
                continue;
            }
            if (empty($seo['focus'])) {
                $noFocus[] = $item;
            } elseif (isset($seo['score']) && (int)$seo['score'] < 50) {
                $low[] = ['label' => $r['label'] . ' — ' . (int)$seo['score'] . ' puan', 'link' => $r['edit']];
            }
            $hasDesc = $r['kind'] === 'page' ? !empty($r['row']['meta_description']) : !empty($seo['description']);
            if (!$hasDesc) {
                $noDesc[] = $item;
            }
            $titles[mb_strtolower(Seo::title($r['ctx']))][] = $item;
        }
        if ($noFocus) {
            $add('warning', count($noFocus) . ' içerikte odak anahtar kelime yok', 'Her sayfa için hangi aramada çıkmak istediğinizi belirleyin; SEO puanı ve öneriler buna göre hesaplanır.', '', $noFocus);
        } elseif ($indexable) {
            $ok[] = 'Tüm içeriklerin odak anahtar kelimesi var.';
        }
        if ($low) {
            $add('warning', count($low) . ' içeriğin SEO puanı düşük (50 altı)', 'Düzenleyicideki SEO panelinde kırmızı işaretli kontrolleri düzeltin.', '', $low);
        }
        if ($noDesc) {
            $add('info', count($noDesc) . ' içerikte meta açıklama otomatik üretiliyor', 'Otomatik açıklama çalışır, ama arama sonucunda tıklanma oranı için elle yazılmış ve anahtar kelime içeren bir açıklama daha etkilidir.', '', $noDesc);
        }
        $dups = array_filter($titles, fn($g) => count($g) > 1);
        if ($dups) {
            $items = [];
            foreach ($dups as $t => $g) {
                foreach ($g as $i) {
                    $items[] = ['label' => $i['label'] . ' — “' . $t . '”', 'link' => $i['link']];
                }
            }
            $add('warning', count($dups) . ' SEO başlığı birden fazla sayfada aynı', 'Aynı başlığa sahip sayfalar Google\'da birbiriyle yarışır. Her sayfaya özgün bir başlık verin.', '', $items);
        } elseif ($indexable) {
            $ok[] = 'SEO başlıklarının hepsi özgün.';
        }
        if ($noindex) {
            $add('info', count($noindex) . ' yayındaki içerik arama motorlarından gizli (noindex)', 'Bilerek yaptıysanız sorun yok.', '', $noindex);
        }

        // ----- broken internal links -----
        $broken = self::brokenLinks();
        if ($broken) {
            $add('warning', count($broken) . ' kırık iç bağlantı', 'Bu bağlantılar var olmayan bir sayfaya gidiyor. Bağlantıyı düzeltin veya SEO → Yönlendirmeler\'den yönlendirme ekleyin.', '', $broken);
        } else {
            $ok[] = 'Kırık iç bağlantı yok.';
        }

        // ----- media -----
        $noAlt = (int)DB::value('SELECT COUNT(*) FROM {media} WHERE mime LIKE "image/%" AND (alt IS NULL OR alt = "")');
        if ($noAlt) {
            $add('info', "$noAlt görselin alt metni yok", 'Alt metin, görme engelli ziyaretçiler ve Google Görseller için önemlidir. Medya sayfasından ekleyebilirsiniz.', admin_url('media') . '?alt=eksik');
        }
        $pending = Media::pendingCount();
        if ($pending) {
            $add('warning', "$pending görsel optimize edilmemiş", 'WebP ve farklı boyutlar oluşturulursa sayfalar daha hızlı açılır.', admin_url('media'));
        } else {
            $ok[] = 'Tüm görseller optimize edilmiş (WebP).';
        }

        // ----- business & verification -----
        if (Seo::businessType() !== 'Organization') {
            $missing = [];
            foreach (['phone' => 'telefon', 'address' => 'adres'] as $k => $l) {
                if (!setting($k, '')) {
                    $missing[] = $l;
                }
            }
            if (!setting('biz_hours', [])) {
                $missing[] = 'açılış saatleri';
            }
            if (!is_numeric(setting('biz_lat', '')) || !is_numeric(setting('biz_lng', ''))) {
                $missing[] = 'harita koordinatı';
            }
            if ($missing) {
                $add('warning', 'İşletme bilgileri eksik: ' . implode(', ', $missing), 'Google\'ın yerel aramalarda ve haritada işletmeyi göstermesi için bu bilgiler önemlidir.', admin_url('seo') . '#isletme-schema');
            } else {
                $ok[] = 'İşletme bilgileri (yerel SEO) eksiksiz.';
            }
        }
        if (!setting('verify_google', '')) {
            $add('info', 'Google Search Console doğrulanmamış', 'Sitenin Google\'daki performansını görmek ve sitemap göndermek için Search Console\'u bağlayın.', admin_url('seo') . '#dogrulama-analiz');
        }
        if (!setting('ga4_id', '') && !setting('gtm_id', '')) {
            $add('info', 'Ziyaretçi analizi bağlı değil', 'Google Analytics 4 veya Tag Manager ekleyerek ziyaretçileri ölçebilirsiniz.', admin_url('seo') . '#dogrulama-analiz');
        }
        if (!setting('seo_default_image', '') && !setting('logo', '')) {
            $add('info', 'Varsayılan paylaşım görseli yok', 'Görseli olmayan sayfalar sosyal medyada görselsiz paylaşılır.', admin_url('seo') . '#genel');
        }

        $penalty = 0;
        foreach ($issues as $i) {
            $penalty += ['critical' => 35, 'warning' => 9, 'info' => 2][$i['level']];
        }
        $scores = [];
        foreach ($indexable as $r) {
            $s = json_decode((string)($r['row']['seo'] ?? ''), true) ?: [];
            $scores[] = isset($s['score']) ? (int)$s['score'] : 30;
        }
        $content = $scores ? array_sum($scores) / count($scores) : 50;
        $score = (int)max(0, min(100, round(0.5 * $content + 0.5 * (100 - $penalty))));
        usort($issues, fn($a, $b) => ['critical' => 0, 'warning' => 1, 'info' => 2][$a['level']] <=> ['critical' => 0, 'warning' => 1, 'info' => 2][$b['level']]);
        return ['score' => $score, 'issues' => $issues, 'ok' => $ok];
    }

    /** Internal links (menus, buttons, rich text) that point to no page, item or redirect. */
    public static function brokenLinks(): array
    {
        $valid = ['' => true];
        foreach (DB::all('SELECT slug, is_home FROM {pages} WHERE status = "published"') as $p) {
            $valid[$p['is_home'] ? '' : $p['slug']] = true;
        }
        foreach (Theme::collections() as $key => $c) {
            if (!empty($c['detail'])) {
                foreach (DB::all('SELECT slug FROM {items} WHERE collection = ? AND status = "published"', [$key]) as $it) {
                    $valid[($c['slug'] ?? $key) . '/' . $it['slug']] = true;
                }
            }
        }
        foreach (DB::all('SELECT source FROM {redirects} WHERE code <> 410') as $r) {
            $valid[$r['source']] = true;
        }
        foreach (['sitemap.xml', 'robots.txt', 'llms.txt', 'demolar'] as $sys) {
            $valid[$sys] = true;
        }
        $found = [];
        $check = function (string $url, string $where, string $link) use (&$found, $valid) {
            $url = trim($url);
            if ($url === '' || !str_starts_with($url, '/') || str_starts_with($url, '//')) {
                return;
            }
            $path = trim((string)parse_url($url, PHP_URL_PATH), '/');
            if (str_starts_with($path, 'uploads/') || str_starts_with($path, 'demo/') || str_starts_with($path, 'demolar/') || isset($valid[$path])) {
                return;
            }
            $found[$url . '|' . $where] = ['label' => $url . ' — ' . $where, 'link' => $link];
        };
        foreach (DB::all('SELECT * FROM {menus}') as $m) {
            foreach (json_decode($m['items'], true) ?: [] as $mi) {
                $check((string)($mi['url'] ?? ''), ($m['location'] === 'header' ? 'Üst menü' : 'Alt menü') . ': ' . ($mi['label'] ?? ''), admin_url('menus'));
            }
        }
        foreach (DB::all('SELECT id, title, sections FROM {pages}') as $p) {
            $walk = function ($v, $k = '') use (&$walk, $check, $p) {
                if (is_array($v)) {
                    foreach ($v as $kk => $vv) {
                        $walk($vv, is_string($kk) ? $kk : $k);
                    }
                } elseif (is_string($v)) {
                    if (preg_match('/(^|_)url$/', $k)) {
                        $check($v, nohl($p['title']) . ' sayfası', admin_url('pages/edit/' . $p['id']));
                    } elseif (str_contains($v, '<a ') && preg_match_all('/href=["\'](\/[^"\']*)["\']/i', $v, $m)) {
                        foreach ($m[1] as $h) {
                            $check($h, nohl($p['title']) . ' sayfası (metin içi)', admin_url('pages/edit/' . $p['id']));
                        }
                    }
                }
            };
            $walk(json_decode($p['sections'], true) ?: []);
        }
        foreach (['header_cta_url' => 'Üst menü butonu'] as $k => $l) {
            $check((string)setting($k, ''), $l, admin_url('settings'));
        }
        return array_values($found);
    }

    /** Small ring + label used on the dashboard and SEO page. */
    public static function ring(int $score, int $size = 72): string
    {
        $cls = $score >= 80 ? 'is-good' : ($score >= 50 ? 'is-ok' : '');
        return '<div class="seo-ring ' . $cls . '" style="--p:' . $score . ';width:' . $size . 'px;height:' . $size . 'px"><span style="width:' . ($size - 12) . 'px;height:' . ($size - 12) . 'px">' . $score . '</span></div>';
    }
}
