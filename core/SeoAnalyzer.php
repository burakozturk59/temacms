<?php
declare(strict_types=1);

/**
 * Rank Math–style on-page analysis with a 0–100 score.
 * Turkish-aware: İ/ı lowercasing, suffix-tolerant keyword matching ("çiçekçi" matches "çiçekçiye"),
 * Turkish transition words for readability.
 *
 * Input context (same shape as Seo contexts):
 *   type page|home|item, page|item row (with decoded sections / data), coll (for items), focus keyword string.
 */
final class SeoAnalyzer
{
    public const GROUPS = ['basic' => 'Temel SEO', 'extra' => 'Ek kontroller', 'title' => 'Başlık okunabilirliği', 'read' => 'İçerik okunabilirliği'];

    private const TRANSITIONS = [
        'ayrıca', 'ancak', 'fakat', 'ama', 'çünkü', 'dolayısıyla', 'bu nedenle', 'bu yüzden', 'bununla birlikte', 'örneğin',
        'mesela', 'sonuç olarak', 'kısacası', 'özetle', 'ilk olarak', 'öncelikle', 'ikinci olarak', 'son olarak', 'ardından',
        'daha sonra', 'öte yandan', 'buna rağmen', 'yine de', 'aksine', 'benzer şekilde', 'aynı zamanda', 'üstelik', 'hatta',
        'yani', 'böylece', 'bu sayede', 'özellikle', 'kısaca', 'diğer yandan', 'bunun yanında', 'bunun yanı sıra', 'en önemlisi',
    ];
    private const POWER_WORDS = ['ücretsiz', 'en iyi', 'hızlı', 'kolay', 'garantili', 'özel', 'yeni', 'rehber', 'uzman', 'profesyonel',
        'aynı gün', 'indirim', 'kampanya', 'güvenilir', 'kaliteli', 'taze', 'orijinal', 'şimdi', 'hemen', 'avantajlı', 'eşsiz', 'lezzetli'];
    private const SKIP_KEYS = ['eyebrow', 'badge', 'button_text', 'button2_text', 'button_url', 'button2_url', 'url', 'anchor', 'background',
        'head_layout', 'style', 'layout', 'height', 'columns', 'icon', 'collection', 'category', 'limit', 'show_filter', 'show_images',
        'show_phone', 'show_form', 'show_map', 'mobile_layout', 'speed', 'direction', 'rating', 'card_icon', 'form_title', 'note',
        'subject_options', 'width', 'align', 'period', 'featured', 'days', 'opens', 'closes', 'value', 'price', 'duration', 'role'];

    /* ================= text helpers ================= */

    public static function lower(string $s): string
    {
        return mb_strtolower(strtr($s, ['I' => 'ı', 'İ' => 'i']), 'UTF-8');
    }

    /** Count keyword occurrences; matches at a word start and tolerates Turkish suffixes. */
    public static function count(string $haystack, string $kw): int
    {
        $kw = trim(self::lower($kw));
        if ($kw === '') {
            return 0;
        }
        $pattern = '/(?<![\p{L}\p{N}])' . preg_replace('/\s+/u', '\s+', preg_quote($kw, '/')) . '/u';
        return (int)preg_match_all($pattern, self::lower($haystack));
    }

    private static function words(string $t): array
    {
        return preg_split('/[^\p{L}\p{N}\'’-]+/u', trim($t), -1, PREG_SPLIT_NO_EMPTY) ?: [];
    }

    private static function plain(string $html): string
    {
        $t = html_entity_decode(strip_tags(str_replace(['</p>', '<br>', '<br/>', '<br />', '</li>', '</h2>', '</h3>'], ["\n\n", "\n", "\n", "\n", "\n", "\n\n", "\n\n"], $html)), ENT_QUOTES, 'UTF-8');
        return trim((string)preg_replace('/[ \t]+/u', ' ', nohl($t)));
    }

    /* ================= content extraction ================= */

    /** @return array{h1:string, headings:list<string>, blocks:list<string>, intro:string, images:list<array{src:string,alt:string}>, links:list<string>} */
    public static function extract(array $ctx): array
    {
        $out = ['h1' => '', 'headings' => [], 'blocks' => [], 'intro' => '', 'images' => [], 'links' => []];
        if (($ctx['type'] ?? '') === 'item') {
            $it = $ctx['item'];
            $out['h1'] = (string)$it['title'];
            foreach ($ctx['coll']['fields'] ?? [] as $f) {
                $v = $it['data'][$f['name']] ?? null;
                if (in_array($f['type'], ['textarea', 'richtext'], true) && is_string($v) && trim($v) !== '') {
                    self::addHtml($out, $v);
                } elseif ($f['type'] === 'image' && is_string($v) && $v !== '') {
                    $out['images'][] = ['src' => $v, 'alt' => (string)$it['title']];
                } elseif ($f['type'] === 'repeater' && is_array($v)) {
                    foreach ($v as $row) {
                        foreach ($row as $rv) {
                            if (is_string($rv) && trim($rv) !== '') {
                                $out['blocks'][] = self::plain($rv);
                            }
                        }
                    }
                }
            }
            $out['intro'] = $out['blocks'][0] ?? '';
            return $out;
        }

        foreach ($ctx['sections'] ?? [] as $i => $sec) {
            $d = $sec['data'] ?? [];
            $type = $sec['type'] ?? '';
            $title = nohl((string)($d['title'] ?? ''));
            if ($title !== '') {
                if ($i === 0 && $type === 'hero' && $out['h1'] === '') {
                    $out['h1'] = $title;
                } elseif ($type === 'page_header' && $out['h1'] === '') {
                    $out['h1'] = $title;
                } else {
                    $out['headings'][] = $title;
                }
            }
            foreach ($d as $k => $v) {
                if (in_array($k, self::SKIP_KEYS, true) || $k === 'title') {
                    continue;
                }
                if (is_string($v) && preg_match('/^(image|image2|photo|avatar)$/', $k)) {
                    if ($v !== '') {
                        $out['images'][] = ['src' => $v, 'alt' => $title];
                    }
                } elseif (is_string($v) && trim($v) !== '') {
                    self::addHtml($out, $v);
                } elseif (is_array($v)) {
                    foreach ($v as $row) {
                        if (!is_array($row)) {
                            continue;
                        }
                        $rowTitle = (string)($row['title'] ?? $row['name'] ?? $row['question'] ?? '');
                        if ($rowTitle !== '') {
                            $out['headings'][] = nohl($rowTitle);
                        }
                        foreach ($row as $rk => $rv) {
                            if (!is_string($rv) || $rv === '' || in_array($rk, self::SKIP_KEYS, true) || in_array($rk, ['title', 'name', 'question'], true)) {
                                continue;
                            }
                            if (preg_match('/^(image|photo|avatar)$/', $rk)) {
                                $out['images'][] = ['src' => $rv, 'alt' => (string)($row['caption'] ?? $rowTitle)];
                            } else {
                                $out['blocks'][] = self::plain($rv);
                            }
                        }
                        if (!empty($row['url']) && is_string($row['url'])) {
                            $out['links'][] = $row['url'];
                        }
                    }
                }
            }
            foreach (['button_url', 'button2_url'] as $k) {
                if (!empty($d[$k])) {
                    $out['links'][] = (string)$d[$k];
                }
            }
            // collection listings render their items on the page
            if (in_array($type, ['collection_grid', 'price_list'], true) && !empty($d['collection'])) {
                foreach (items((string)$d['collection'], (int)($d['limit'] ?? 0)) as $r) {
                    $out['headings'][] = $r['title'];
                    if ($s = (string)($r['data']['summary'] ?? '')) {
                        $out['blocks'][] = self::plain($s);
                    }
                    if (!empty($r['data']['image'])) {
                        $out['images'][] = ['src' => $r['data']['image'], 'alt' => $r['title']];
                    }
                    $out['links'][] = '/' . (Theme::collection((string)$d['collection'])['slug'] ?? '') . '/' . $r['slug'];
                }
            }
            if ($out['intro'] === '' && $out['blocks']) {
                $out['intro'] = $out['blocks'][0];
            }
        }
        return $out;
    }

    private static function addHtml(array &$out, string $v): void
    {
        if (preg_match_all('/<a\s[^>]*href=["\']([^"\']+)["\']/i', $v, $m)) {
            array_push($out['links'], ...$m[1]);
        }
        if (preg_match_all('/<h[23][^>]*>(.*?)<\/h[23]>/is', $v, $m)) {
            foreach ($m[1] as $h) {
                $out['headings'][] = self::plain($h);
            }
        }
        foreach (preg_split('/\n{2,}/u', self::plain($v)) ?: [] as $p) {
            if (trim($p) !== '') {
                $out['blocks'][] = trim($p);
            }
        }
    }

    /* ================= analysis ================= */

    /**
     * @return array{score:int, focus:string, words:int, checks:list<array{id:string,group:string,status:string,msg:string}>}
     */
    public static function analyze(array $ctx, string $focus, ?string $selfKey = null): array
    {
        $focus = trim((string)preg_replace('/\s+/u', ' ', explode(',', $focus)[0] ?? ''));
        $c = self::extract($ctx);
        $text = trim($c['h1'] . "\n" . implode("\n", $c['headings']) . "\n" . implode("\n\n", $c['blocks']));
        $body = implode("\n\n", $c['blocks']);
        $words = count(self::words($text));
        $title = Seo::title($ctx);
        $desc = Seo::description($ctx);
        $seo = Seo::pageSeo($ctx);
        $slug = (string)($ctx['item']['slug'] ?? $ctx['page']['slug'] ?? '');
        $isHome = ($ctx['type'] ?? '') === 'home';
        $host = (string)preg_replace('/:\d+$/', '', (string)($_SERVER['HTTP_HOST'] ?? ''));
        $checks = [];
        $add = function (string $id, string $group, int $weight, string $status, string $msg) use (&$checks) {
            $checks[] = compact('id', 'group', 'weight', 'status', 'msg');
        };
        $has = $focus !== '';
        $kwMsg = 'Önce bir odak anahtar kelime girin.';

        /* --- basic --- */
        $add('focus', 'basic', 2, $has ? 'good' : 'bad', $has ? "Odak anahtar kelime: “{$focus}”." : 'Odak anahtar kelime belirlenmemiş. Bu sayfanın Google\'da hangi aramada çıkmasını istiyorsanız onu yazın.');
        if ($has) {
            $inTitle = self::count($title, $focus) > 0;
            $atStart = $inTitle && mb_strpos(self::lower($title), self::lower($focus)) !== false && mb_strpos(self::lower($title), self::lower($focus)) < mb_strlen($title) / 2;
            $add('kw_title', 'basic', 8, $inTitle ? ($atStart ? 'good' : 'ok') : 'bad', $inTitle ? ($atStart ? 'Anahtar kelime SEO başlığının başında. Harika.' : 'Anahtar kelime başlıkta var; başa yaklaştırırsanız daha etkili olur.') : 'Anahtar kelime SEO başlığında geçmiyor.');
            $add('kw_desc', 'basic', 6, self::count($desc, $focus) > 0 ? 'good' : 'bad', self::count($desc, $focus) > 0 ? 'Anahtar kelime meta açıklamada geçiyor.' : 'Anahtar kelimeyi meta açıklamaya ekleyin.');
            if (!$isHome) {
                $inUrl = str_contains($slug, slugify($focus));
                $add('kw_url', 'basic', 5, $inUrl ? 'good' : 'bad', $inUrl ? 'Anahtar kelime sayfa adresinde (URL) geçiyor.' : 'Anahtar kelime adreste yok. Örnek: /' . slugify($focus));
            }
            $intro = mb_substr($c['h1'] . ' ' . $c['intro'], 0, 400);
            $add('kw_intro', 'basic', 5, self::count($intro, $focus) > 0 ? 'good' : 'bad', self::count($intro, $focus) > 0 ? 'Anahtar kelime içeriğin başında kullanılmış.' : 'Anahtar kelimeyi ana başlıkta veya ilk paragrafta kullanın.');
            $add('kw_content', 'basic', 6, self::count($text, $focus) > 0 ? 'good' : 'bad', self::count($text, $focus) > 0 ? 'Anahtar kelime içerikte geçiyor.' : 'Anahtar kelime içerikte hiç geçmiyor.');
        } else {
            foreach (['kw_title' => 'SEO başlığında anahtar kelime', 'kw_desc' => 'Meta açıklamada anahtar kelime', 'kw_content' => 'İçerikte anahtar kelime'] as $id => $l) {
                $add($id, 'basic', 6, 'bad', "$l: $kwMsg");
            }
        }
        $minGood = ($ctx['type'] ?? '') === 'item' ? 300 : 600;
        $add('length', 'basic', 6, $words >= $minGood ? 'good' : ($words >= $minGood / 2 ? 'ok' : 'bad'),
            "İçerik $words kelime. " . ($words >= $minGood ? 'Yeterli uzunlukta.' : "En az $minGood kelime önerilir; daha fazla bilgi ekleyin."));

        /* --- extra --- */
        if ($has) {
            $inH = false;
            foreach ($c['headings'] as $h) {
                if (self::count($h, $focus)) {
                    $inH = true;
                    break;
                }
            }
            $add('kw_heading', 'extra', 4, $inH ? 'good' : 'bad', $inH ? 'Anahtar kelime alt başlıklardan birinde geçiyor.' : 'Anahtar kelimeyi en az bir bölüm başlığında kullanın.');
            $inAlt = false;
            foreach ($c['images'] as $im) {
                $alt = $im['alt'] ?: (string)(Media::info($im['src'])['alt'] ?? '');
                if (self::count($alt, $focus)) {
                    $inAlt = true;
                    break;
                }
            }
            $add('kw_alt', 'extra', 3, $inAlt ? 'good' : ($c['images'] ? 'bad' : 'ok'), $inAlt ? 'Anahtar kelime bir görselin alt metninde geçiyor.' : ($c['images'] ? 'Anahtar kelimeyi en az bir görselin alt metnine veya o görselin bölüm başlığına ekleyin.' : 'Sayfada görsel yok.'));
            $n = self::count($text, $focus);
            $density = $words ? round($n * count(self::words($focus)) / $words * 100, 2) : 0;
            $add('density', 'extra', 4, $density >= 0.5 && $density <= 2.5 ? 'good' : ($density > 0 && $density < 4 ? 'ok' : 'bad'),
                "Anahtar kelime yoğunluğu %$density ($n kez). " . ($density > 2.5 ? 'Fazla tekrar etmeyin; doğal bir dil kullanın.' : ($density < 0.5 ? 'Biraz daha sık kullanın (%0,5–2,5 ideal).' : 'İdeal aralıkta.')));
            $used = self::focusUsedElsewhere($focus, $selfKey);
            $add('unique', 'extra', 2, $used ? 'bad' : 'good', $used ? "Bu anahtar kelime başka bir içerikte de kullanılıyor ($used). İki sayfa aynı arama için yarışır." : 'Bu anahtar kelime daha önce kullanılmamış.');
        }
        if (!$isHome) {
            $len = mb_strlen($slug) + 1;
            $add('url_len', 'extra', 2, $len <= 75 ? 'good' : 'bad', $len <= 75 ? "Adres uzunluğu uygun ($len karakter)." : "Adres çok uzun ($len karakter); kısaltın.");
        }
        $internal = $external = 0;
        foreach ($c['links'] as $l) {
            $l = trim($l);
            if ($l === '' || str_starts_with($l, '#') || str_starts_with($l, 'tel:') || str_starts_with($l, 'mailto:')) {
                continue;
            }
            if (preg_match('#^https?://([^/]+)#i', $l, $m)) {
                if (in_array(strtolower(preg_replace('/:\d+$/', '', $m[1])), [strtolower($host), 'wa.me'], true)) {
                    $internal += $m[1] === 'wa.me' ? 0 : 1;
                } else {
                    $external++;
                }
            } else {
                $internal++;
            }
        }
        $add('internal', 'extra', 3, $internal ? 'good' : 'bad', $internal ? "$internal iç bağlantı var." : 'Sitenizin diğer sayfalarına bağlantı verin (buton veya metin içi bağlantı).');
        $add('external', 'extra', 1, $external ? 'good' : 'ok', $external ? "$external dış bağlantı var." : 'Güvenilir bir dış kaynağa bağlantı vermek isteğe bağlıdır.');

        /* --- title readability --- */
        $tl = mb_strlen($title);
        $add('title_len', 'title', 4, $tl >= 30 && $tl <= 60 ? 'good' : ($tl > 0 && $tl <= 70 ? 'ok' : 'bad'), "SEO başlığı $tl karakter. " . ($tl > 60 ? 'Google 60 karakterden sonrasını kesebilir.' : ($tl < 30 ? 'Biraz daha açıklayıcı olabilir (30–60 ideal).' : 'İdeal uzunlukta.')));
        $dl = mb_strlen($desc);
        $add('desc_len', 'title', 4, $dl >= 120 && $dl <= 160 ? 'good' : ($dl >= 70 && $dl <= 175 ? 'ok' : 'bad'), "Meta açıklama $dl karakter. " . ($dl === 0 ? 'Açıklama yok.' : ($dl > 160 ? 'Google 160 karakterden sonrasını kesebilir.' : ($dl < 120 ? '120–160 karakter idealdir.' : 'İdeal uzunlukta.'))) . (empty($seo['description']) && $dl > 0 ? ' (Şu an sayfa metninden otomatik üretiliyor.)' : ''));
        $power = false;
        foreach (self::POWER_WORDS as $pw) {
            if (self::count($title, $pw)) {
                $power = true;
                break;
            }
        }
        $num = (bool)preg_match('/\d/u', $title);
        $add('title_hook', 'title', 1, $power || $num ? 'good' : 'ok', $power || $num ? 'Başlık dikkat çekici bir kelime veya sayı içeriyor.' : 'Tıklanma oranı için başlığa “ücretsiz”, “aynı gün”, “uzman” gibi bir kelime veya bir sayı ekleyebilirsiniz.');

        /* --- readability --- */
        $sentences = preg_split('/(?<=[.!?…])\s+/u', $body, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $sentences = array_values(array_filter($sentences, fn($s) => count(self::words($s)) >= 3));
        if ($sentences) {
            $long = count(array_filter($sentences, fn($s) => count(self::words($s)) > 20));
            $pct = (int)round($long / count($sentences) * 100);
            $add('sentences', 'read', 3, $pct <= 25 ? 'good' : ($pct <= 40 ? 'ok' : 'bad'), "Cümlelerin %$pct'i 20 kelimeden uzun. " . ($pct <= 25 ? 'Okunması kolay.' : 'Uzun cümleleri bölün.'));
            $tr = 0;
            foreach ($sentences as $s) {
                foreach (self::TRANSITIONS as $w) {
                    if (self::count($s, $w)) {
                        $tr++;
                        break;
                    }
                }
            }
            $tp = (int)round($tr / count($sentences) * 100);
            $add('transitions', 'read', 2, $tp >= 15 ? 'good' : ($tp >= 5 ? 'ok' : 'bad'), "Cümlelerin %$tp'inde geçiş kelimesi var (ayrıca, çünkü, örneğin…). " . ($tp >= 15 ? 'Akıcı.' : 'Metni bağlayan geçiş kelimeleri ekleyin.'));
        } else {
            $add('sentences', 'read', 3, 'bad', 'Değerlendirilecek metin yok. Sayfaya açıklayıcı paragraflar ekleyin.');
        }
        $longPara = count(array_filter($c['blocks'], fn($b) => count(self::words($b)) > 150));
        $add('paragraphs', 'read', 2, $longPara ? 'bad' : 'good', $longPara ? "$longPara paragraf 150 kelimeden uzun; bölün." : 'Paragraflar kısa ve okunaklı.');
        $add('media', 'read', 2, $c['images'] ? 'good' : 'bad', $c['images'] ? count($c['images']) . ' görsel kullanılmış.' : 'Sayfaya görsel ekleyin; görseller ilgiyi ve kalış süresini artırır.');

        $total = $got = 0;
        foreach ($checks as $ch) {
            $total += $ch['weight'];
            $got += $ch['weight'] * ['good' => 1, 'ok' => 0.5, 'bad' => 0][$ch['status']];
        }
        $score = $total ? (int)round($got / $total * 100) : 0;
        usort($checks, fn($a, $b) => [array_search($a['group'], array_keys(self::GROUPS)), ['bad' => 0, 'ok' => 1, 'good' => 2][$a['status']]]
            <=> [array_search($b['group'], array_keys(self::GROUPS)), ['bad' => 0, 'ok' => 1, 'good' => 2][$b['status']]]);
        return ['score' => $score, 'focus' => $focus, 'words' => $words, 'checks' => array_map(fn($ch) => array_diff_key($ch, ['weight' => 1]), $checks)];
    }

    /** "page:12" / "item:products:4" of another row using the same focus keyword, or ''. */
    private static function focusUsedElsewhere(string $focus, ?string $selfKey): string
    {
        $f = self::lower($focus);
        foreach (DB::all('SELECT id, title, seo FROM {pages}') as $p) {
            $s = json_decode((string)$p['seo'], true) ?: [];
            if (isset($s['focus']) && self::lower(trim(explode(',', $s['focus'])[0])) === $f && $selfKey !== 'page:' . $p['id']) {
                return '“' . nohl($p['title']) . '” sayfası';
            }
        }
        foreach (DB::all('SELECT id, collection, title, seo FROM {items}') as $it) {
            $s = json_decode((string)$it['seo'], true) ?: [];
            if (isset($s['focus']) && self::lower(trim(explode(',', $s['focus'])[0])) === $f && $selfKey !== 'item:' . $it['id']) {
                return '“' . $it['title'] . '”';
            }
        }
        return '';
    }

    /* ================= convenience for stored rows ================= */

    public static function pageContext(array $page): array
    {
        $sections = array_values(array_filter(json_decode((string)$page['sections'], true) ?: [], fn($x) => empty($x['hidden'])));
        return ['type' => !empty($page['is_home']) ? 'home' : 'page', 'page' => $page, 'sections' => $sections];
    }

    public static function itemContext(array $item, array $coll): array
    {
        $item['data'] = is_array($item['data']) ? $item['data'] : (json_decode((string)$item['data'], true) ?: []);
        return ['type' => 'item', 'item' => $item, 'coll' => $coll];
    }

    public static function badge(?int $score): string
    {
        if ($score === null) {
            return '<span class="seo-badge seo-none" title="Odak anahtar kelime yok">—</span>';
        }
        $cls = $score >= 80 ? 'seo-good' : ($score >= 50 ? 'seo-ok' : 'seo-bad');
        return '<span class="seo-badge ' . $cls . '" title="SEO puanı">' . $score . '</span>';
    }
}
