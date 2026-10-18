<?php
declare(strict_types=1);

/**
 * SEO engine (Rank Math / Yoast style):
 *   title templates, meta description fallbacks, robots, canonical, Open Graph + Twitter cards,
 *   a single JSON-LD @graph (Organization/LocalBusiness, WebSite, WebPage, BreadcrumbList,
 *   Product / Service / Menu), search-engine verification and analytics tags.
 *
 * Context ($ctx) passed by Theme::renderPage / renderItem / renderNotFound:
 *   type: home|page|item|404, page?, item?, coll?, sections?, image?
 */
final class Seo
{
    public const SEPARATORS = ['—' => '—', '|' => '|', '-' => '-', '·' => '·', '•' => '•', '»' => '»', '/' => '/'];
    public const DEFAULT_TITLES = [
        'seo_title_home' => '%site% %sep% %tagline%',
        'seo_title_page' => '%title% %sep% %site%',
        'seo_title_item' => '%title% %sep% %collection% %sep% %site%',
    ];
    public const BUSINESS_TYPES = [
        '' => 'Otomatik (temaya göre)', 'LocalBusiness' => 'Yerel işletme (genel)', 'Florist' => 'Çiçekçi', 'AutoRepair' => 'Oto servis',
        'Restaurant' => 'Restoran', 'CafeOrCoffeeShop' => 'Kafe', 'Bakery' => 'Fırın / pastane', 'BeautySalon' => 'Güzellik salonu',
        'HairSalon' => 'Kuaför', 'Dentist' => 'Diş kliniği', 'MedicalClinic' => 'Klinik', 'LegalService' => 'Hukuk bürosu',
        'RealEstateAgent' => 'Emlak', 'Store' => 'Mağaza', 'Plumber' => 'Tesisatçı', 'Electrician' => 'Elektrikçi',
        'HomeAndConstructionBusiness' => 'İnşaat / tadilat', 'ProfessionalService' => 'Profesyonel hizmet', 'Organization' => 'Kurum (yerel değil)',
    ];
    private const DAYS = ['Mo' => 'Monday', 'Tu' => 'Tuesday', 'We' => 'Wednesday', 'Th' => 'Thursday', 'Fr' => 'Friday', 'Sa' => 'Saturday', 'Su' => 'Sunday'];

    /* ================= Titles & descriptions ================= */

    public static function sep(): string
    {
        $s = (string)setting('seo_sep', '—');
        return isset(self::SEPARATORS[$s]) ? $s : '—';
    }

    public static function template(string $tpl, array $vars): string
    {
        $vars += ['site' => (string)setting('site_title'), 'tagline' => (string)setting('tagline'), 'sep' => self::sep()];
        $out = preg_replace_callback('/%(\w+)%/', fn($m) => (string)($vars[$m[1]] ?? ''), $tpl);
        // tidy up empty variables: "A —  — B" -> "A — B", trailing separators
        $sep = preg_quote(self::sep(), '/');
        $out = preg_replace("/\\s*($sep)(\\s*$sep)+/u", ' $1', (string)$out);
        $out = preg_replace("/^\\s*$sep\\s*|\\s*$sep\\s*$/u", '', (string)$out);
        return trim((string)preg_replace('/\s{2,}/u', ' ', (string)$out));
    }

    public static function title(array $ctx): string
    {
        $type = $ctx['type'] ?? 'page';
        $seo = self::pageSeo($ctx);
        if (!empty($seo['title'])) {
            return self::template($seo['title'], self::vars($ctx));
        }
        if ($type === '404') {
            return self::template('Sayfa bulunamadı %sep% %site%', []);
        }
        $key = ['home' => 'seo_title_home', 'item' => 'seo_title_item', 'post' => 'seo_title_item'][$type] ?? 'seo_title_page';
        $tpl = (string)setting($key, '') ?: self::DEFAULT_TITLES[$key];
        return self::template($tpl, self::vars($ctx));
    }

    private static function vars(array $ctx): array
    {
        $v = ['title' => nohl((string)($ctx['item']['title'] ?? $ctx['page']['title'] ?? ''))];
        if (!empty($ctx['coll'])) {
            $v['collection'] = (string)($ctx['coll']['label'] ?? '');
            $v['category'] = (string)($ctx['item']['data']['category'] ?? '');
        }
        return $v;
    }

    /** Per-page/item SEO overrides: legacy meta columns + the seo JSON column. */
    public static function pageSeo(array $ctx): array
    {
        $row = $ctx['item'] ?? $ctx['page'] ?? null;
        if (!$row) {
            return [];
        }
        $seo = is_array($row['seo'] ?? null) ? $row['seo'] : (json_decode((string)($row['seo'] ?? ''), true) ?: []);
        if (!empty($row['meta_title'])) {
            $seo['title'] ??= $row['meta_title'];
        }
        if (!empty($row['meta_description'])) {
            $seo['description'] ??= $row['meta_description'];
        }
        return array_filter($seo, fn($x) => $x !== '' && $x !== null);
    }

    public static function description(array $ctx): string
    {
        $seo = self::pageSeo($ctx);
        if (!empty($seo['description'])) {
            return self::clip($seo['description']);
        }
        if (!empty($ctx['item'])) {
            $d = $ctx['item']['data'];
            $t = (string)($d['summary'] ?? '') ?: (string)($d['description'] ?? '');
            if (trim(strip_tags($t)) !== '') {
                return self::clip($t);
            }
        }
        // first meaningful text on the page
        foreach ($ctx['sections'] ?? [] as $sec) {
            $d = $sec['data'] ?? [];
            foreach (['text', 'subtitle', 'content'] as $k) {
                if (!empty($d[$k]) && is_string($d[$k]) && mb_strlen(trim(strip_tags($d[$k]))) > 40) {
                    return self::clip($d[$k]);
                }
            }
        }
        return self::clip((string)setting('meta_description', ''));
    }

    private static function clip(string $s): string
    {
        $t = trim((string)preg_replace('/\s+/u', ' ', strip_tags(nohl($s))));
        if (mb_strlen($t) <= 160) {
            return $t;
        }
        $cut = mb_substr($t, 0, 157);
        $cut = (string)preg_replace('/\s+\S*$/u', '', $cut);
        return rtrim($cut, ' ,.;:') . '…';
    }

    /** Best share image: explicit → first section image → item image → default → logo. */
    public static function image(array $ctx): string
    {
        $seo = self::pageSeo($ctx);
        if (!empty($seo['og_image'])) {
            return (string)$seo['og_image'];
        }
        if (!empty($ctx['item']['data']['image'])) {
            return (string)$ctx['item']['data']['image'];
        }
        foreach ($ctx['sections'] ?? [] as $sec) {
            if (!empty($sec['data']['image']) && is_string($sec['data']['image'])) {
                return $sec['data']['image'];
            }
        }
        return (string)(setting('seo_default_image', '') ?: setting('logo', ''));
    }

    public static function absolute(string $v): string
    {
        if ($v === '') {
            return '';
        }
        if (preg_match('#^https?://#i', $v)) {
            return $v;
        }
        return site_origin() . img($v);
    }

    public static function canonical(array $ctx): string
    {
        $seo = self::pageSeo($ctx);
        if (!empty($seo['canonical']) && preg_match('#^https?://#i', $seo['canonical'])) {
            return $seo['canonical'];
        }
        if (($ctx['type'] ?? '') === 'blog' && (int)($ctx['paged'] ?? 1) > 1) {
            return full_url('blog') . '?sayfa=' . (int)$ctx['paged'];
        }
        return full_url(current_path());
    }

    public static function robots(array $ctx): string
    {
        $seo = self::pageSeo($ctx);
        $noindex = DemoPreview::active() || ($ctx['type'] ?? '') === '404' || setting('seo_noindex_site', '0') === '1' || ($seo['noindex'] ?? '') === '1';
        $nofollow = DemoPreview::active() || setting('seo_noindex_site', '0') === '1' || ($seo['nofollow'] ?? '') === '1';
        $r = [$noindex ? 'noindex' : 'index', $nofollow ? 'nofollow' : 'follow'];
        if (!$noindex) {
            $r[] = 'max-image-preview:large';
            $r[] = 'max-snippet:-1';
            $r[] = 'max-video-preview:-1';
        }
        return implode(', ', $r);
    }

    public static function isIndexable(?array $row): bool
    {
        if (setting('seo_noindex_site', '0') === '1') {
            return false;
        }
        $seo = json_decode((string)($row['seo'] ?? ''), true) ?: [];
        return ($seo['noindex'] ?? '') !== '1';
    }

    /* ================= <head> output ================= */

    public static function head(array $ctx): string
    {
        $title = self::title($ctx);
        $desc = self::description($ctx);
        $canonical = self::canonical($ctx);
        $seo = self::pageSeo($ctx);
        $img = self::image($ctx);
        $imgAbs = self::absolute(DemoPreview::active() ? DemoPreview::asset($img) : $img);
        $ogTitle = $seo['og_title'] ?? $title;
        $ogDesc = $seo['og_description'] ?? $desc;
        $type = $ctx['type'] ?? 'page';

        $h = '<title>' . e($title) . "</title>\n";
        if ($desc !== '') {
            $h .= '<meta name="description" content="' . e($desc) . "\">\n";
        }
        $h .= '<meta name="robots" content="' . e(self::robots($ctx)) . "\">\n";
        if ($type !== '404') {
            $h .= '<link rel="canonical" href="' . e($canonical) . "\">\n";
        }
        $og = [
            'og:locale' => 'tr_TR', 'og:type' => $type === 'home' ? 'website' : 'article',
            'og:title' => $ogTitle, 'og:description' => $ogDesc, 'og:url' => $canonical, 'og:site_name' => (string)setting('site_title'),
        ];
        if ($imgAbs !== '') {
            $og['og:image'] = $imgAbs;
            if ($dim = Media::dimensions($img)) {
                $og['og:image:width'] = (string)$dim[0];
                $og['og:image:height'] = (string)$dim[1];
            }
            $og['og:image:alt'] = $ogTitle;
        }
        if (!empty($ctx['page']['updated_at']) || !empty($ctx['item']['updated_at'])) {
            $og['article:modified_time'] = date('c', strtotime((string)($ctx['item']['updated_at'] ?? $ctx['page']['updated_at'])));
        }
        foreach ($og as $k => $v) {
            if ($v !== '') {
                $h .= '<meta property="' . $k . '" content="' . e($v) . "\">\n";
            }
        }
        $h .= '<meta name="twitter:card" content="' . ($imgAbs !== '' ? 'summary_large_image' : 'summary') . "\">\n";
        $h .= '<meta name="twitter:title" content="' . e($ogTitle) . "\">\n";
        if ($ogDesc !== '') {
            $h .= '<meta name="twitter:description" content="' . e($ogDesc) . "\">\n";
        }
        if ($imgAbs !== '') {
            $h .= '<meta name="twitter:image" content="' . e($imgAbs) . "\">\n";
        }
        if (!DemoPreview::active()) {
            $h .= self::verification();
        }
        if ($type !== '404') {
            $h .= '<script type="application/ld+json">' . json_encode(self::graph($ctx, $title, $desc, $canonical, $imgAbs), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) . "</script>\n";
        }
        return $h . self::analyticsHead();
    }

    private static function verification(): string
    {
        $h = '';
        foreach (['verify_google' => 'google-site-verification', 'verify_bing' => 'msvalidate.01', 'verify_yandex' => 'yandex-verification'] as $k => $name) {
            $v = (string)setting($k, '');
            if ($v !== '' && preg_match('/^[A-Za-z0-9_\-\.=+\/]{4,120}$/', $v)) {
                $h .= '<meta name="' . $name . '" content="' . e($v) . "\">\n";
            }
        }
        return $h;
    }

    private static function trackingAllowed(): bool
    {
        return !DemoPreview::active() && INSTALLED && !Auth::check();
    }

    public static function analyticsHead(): string
    {
        if (!self::trackingAllowed()) {
            return '';
        }
        $h = '';
        $gtm = (string)setting('gtm_id', '');
        $ga = (string)setting('ga4_id', '');
        if (preg_match('/^GTM-[A-Z0-9]{4,12}$/', $gtm)) {
            $h .= "<script>(function(w,d,s,l,i){w[l]=w[l]||[];w[l].push({'gtm.start':new Date().getTime(),event:'gtm.js'});var f=d.getElementsByTagName(s)[0],j=d.createElement(s),dl=l!='dataLayer'?'&l='+l:'';j.async=true;j.src='https://www.googletagmanager.com/gtm.js?id='+i+dl;f.parentNode.insertBefore(j,f);})(window,document,'script','dataLayer','" . $gtm . "');</script>\n";
        }
        if (preg_match('/^G-[A-Z0-9]{4,15}$/', $ga)) {
            $h .= '<script async src="https://www.googletagmanager.com/gtag/js?id=' . $ga . "\"></script>\n";
            $h .= "<script>window.dataLayer=window.dataLayer||[];function gtag(){dataLayer.push(arguments)}gtag('js',new Date());gtag('config','" . $ga . "');</script>\n";
        }
        return Privacy::gate($h);
    }

    public static function analyticsBody(): string
    {
        $gtm = (string)setting('gtm_id', '');
        if (!self::trackingAllowed() || Privacy::bannerEnabled() || !preg_match('/^GTM-[A-Z0-9]{4,12}$/', $gtm)) {
            return '';
        }
        return '<noscript><iframe src="https://www.googletagmanager.com/ns.html?id=' . $gtm . '" height="0" width="0" style="display:none;visibility:hidden"></iframe></noscript>';
    }

    /* ================= Structured data ================= */

    public static function businessType(): string
    {
        $t = (string)setting('biz_type', '');
        if ($t !== '' && isset(self::BUSINESS_TYPES[$t])) {
            return $t;
        }
        return (string)(Theme::meta()['schema_type'] ?? 'LocalBusiness');
    }

    public static function organization(): array
    {
        $home = full_url('');
        $type = self::businessType();
        $node = [
            '@type' => $type, '@id' => $home . '#organization', 'name' => (string)setting('site_title'),
            'url' => $home, 'description' => (string)setting('meta_description', ''),
        ];
        if ($logo = (string)setting('logo', '')) {
            $node['logo'] = ['@type' => 'ImageObject', '@id' => $home . '#logo', 'url' => self::absolute($logo)];
            $node['image'] = ['@id' => $home . '#logo'];
        }
        foreach (['telephone' => 'phone', 'email' => 'email'] as $k => $s) {
            if ($v = (string)setting($s, '')) {
                $node[$k] = $v;
            }
        }
        if ($type !== 'Organization') {
            if ($addr = trim((string)setting('address', ''))) {
                $node['address'] = array_filter([
                    '@type' => 'PostalAddress',
                    'streetAddress' => trim((string)preg_replace('/\s*\n\s*/', ', ', $addr)),
                    'addressLocality' => (string)setting('biz_district', ''),
                    'addressRegion' => (string)setting('biz_city', ''),
                    'postalCode' => (string)setting('biz_postal', ''),
                    'addressCountry' => 'TR',
                ]);
            }
            $lat = (string)setting('biz_lat', '');
            $lng = (string)setting('biz_lng', '');
            if (is_numeric($lat) && is_numeric($lng)) {
                $node['geo'] = ['@type' => 'GeoCoordinates', 'latitude' => (float)$lat, 'longitude' => (float)$lng];
            }
            if ($pr = (string)setting('biz_price_range', '')) {
                $node['priceRange'] = $pr;
            }
            $hours = self::openingHours();
            if ($hours) {
                $node['openingHoursSpecification'] = $hours;
            } elseif ($wh = (string)setting('working_hours', '')) {
                $node['openingHours'] = $wh;
            }
        }
        $same = array_values(social_links());
        if ($same) {
            $node['sameAs'] = $same;
        }
        return array_filter($node, fn($v) => $v !== '' && $v !== []);
    }

    private static function openingHours(): array
    {
        $out = [];
        foreach ((array)setting('biz_hours', []) as $row) {
            $days = self::expandDays((string)($row['days'] ?? ''));
            $open = (string)($row['opens'] ?? '');
            $close = (string)($row['closes'] ?? '');
            if (!$days || !preg_match('/^\d{1,2}:\d{2}$/', $open) || !preg_match('/^\d{1,2}:\d{2}$/', $close)) {
                continue;
            }
            $out[] = ['@type' => 'OpeningHoursSpecification', 'dayOfWeek' => array_map(fn($d) => 'https://schema.org/' . $d, $days), 'opens' => $open, 'closes' => $close];
        }
        return $out;
    }

    private static function expandDays(string $spec): array
    {
        $keys = array_keys(self::DAYS);
        if (preg_match('/^(Mo|Tu|We|Th|Fr|Sa|Su)-(Mo|Tu|We|Th|Fr|Sa|Su)$/', $spec, $m)) {
            $a = array_search($m[1], $keys, true);
            $b = array_search($m[2], $keys, true);
            return array_map(fn($k) => self::DAYS[$k], array_slice($keys, $a, $b - $a + 1));
        }
        return isset(self::DAYS[$spec]) ? [self::DAYS[$spec]] : [];
    }

    public static function dayOptions(): array
    {
        return ['Mo-Fr' => 'Pazartesi – Cuma', 'Mo-Sa' => 'Pazartesi – Cumartesi', 'Mo-Su' => 'Her gün', 'Sa-Su' => 'Hafta sonu',
            'Mo-Th' => 'Pazartesi – Perşembe', 'Fr-Sa' => 'Cuma – Cumartesi',
            'Mo' => 'Pazartesi', 'Tu' => 'Salı', 'We' => 'Çarşamba', 'Th' => 'Perşembe', 'Fr' => 'Cuma', 'Sa' => 'Cumartesi', 'Su' => 'Pazar'];
    }

    /** Breadcrumb trail as [[name, url], ...] — also used by the visual breadcrumb. */
    public static function breadcrumbs(array $ctx): array
    {
        $trail = [['Ana sayfa', full_url('')]];
        if (($ctx['type'] ?? '') === 'post') {
            $trail[] = [Blog::title(), full_url('blog')];
            $trail[] = [$ctx['item']['title'], self::canonical($ctx)];
        } elseif (($ctx['type'] ?? '') === 'blog') {
            $trail[] = [Blog::title(), full_url('blog')];
        } elseif (($ctx['type'] ?? '') === 'item' && !empty($ctx['coll'])) {
            if ($listing = self::listingPage((string)$ctx['coll']['key'])) {
                $trail[] = [nohl($listing['title']), full_url($listing['slug'])];
            }
            $trail[] = [$ctx['item']['title'], self::canonical($ctx)];
        } elseif (($ctx['type'] ?? '') === 'page' && !empty($ctx['page'])) {
            $trail[] = [nohl($ctx['page']['title']), self::canonical($ctx)];
        }
        return $trail;
    }

    /** The page that lists a collection (first non-home page with a collection_grid for it). */
    public static function listingPage(string $collection): ?array
    {
        static $cache = [];
        if (array_key_exists($collection, $cache)) {
            return $cache[$collection];
        }
        $pages = DemoPreview::active() ? [] : DB::all('SELECT title, slug, is_home, sections FROM {pages} WHERE status = "published" ORDER BY is_home ASC, sort');
        foreach ($pages as $p) {
            foreach (json_decode($p['sections'], true) ?: [] as $s) {
                if (in_array($s['type'] ?? '', ['collection_grid', 'price_list'], true) && ($s['data']['collection'] ?? '') === $collection && !$p['is_home']) {
                    return $cache[$collection] = $p;
                }
            }
        }
        return $cache[$collection] = null;
    }

    public static function price(string $s): ?float
    {
        if (!preg_match('/(\d{1,3}(?:\.\d{3})+|\d+)(?:,(\d{1,2}))?/', $s, $m)) {
            return null;
        }
        return (float)(str_replace('.', '', $m[1]) . (isset($m[2]) ? '.' . $m[2] : ''));
    }

    private static function graph(array $ctx, string $title, string $desc, string $canonical, string $image): array
    {
        $home = full_url('');
        $type = $ctx['type'] ?? 'page';
        $org = self::organization();
        $graph = [
            $org,
            ['@type' => 'WebSite', '@id' => $home . '#website', 'url' => $home, 'name' => (string)setting('site_title'), 'inLanguage' => 'tr-TR', 'publisher' => ['@id' => $org['@id']]],
        ];
        $page = [
            '@type' => $type === 'item' ? 'ItemPage' : ($type === 'home' ? 'WebPage' : 'WebPage'),
            '@id' => $canonical . '#webpage', 'url' => $canonical, 'name' => $title, 'description' => $desc,
            'isPartOf' => ['@id' => $home . '#website'], 'inLanguage' => 'tr-TR',
        ];
        if ($type === 'home') {
            $page['about'] = ['@id' => $org['@id']];
        }
        if ($image !== '') {
            $page['primaryImageOfPage'] = ['@type' => 'ImageObject', 'url' => $image];
        }
        $modified = $ctx['item']['updated_at'] ?? $ctx['page']['updated_at'] ?? null;
        if ($modified) {
            $page['dateModified'] = date('c', strtotime((string)$modified));
        }
        $crumbs = self::breadcrumbs($ctx);
        if (count($crumbs) > 1) {
            $page['breadcrumb'] = ['@id' => $canonical . '#breadcrumb'];
            $graph[] = [
                '@type' => 'BreadcrumbList', '@id' => $canonical . '#breadcrumb',
                'itemListElement' => array_map(fn($c, $i) => ['@type' => 'ListItem', 'position' => $i + 1, 'name' => $c[0], 'item' => $c[1]], $crumbs, array_keys($crumbs)),
            ];
        }
        $graph[] = array_filter($page);

        if ($type === 'item' && !empty($ctx['coll'])) {
            $graph[] = self::itemNode($ctx, $canonical, $image, $desc);
        }
        if ($type === 'post') {
            $graph[] = array_filter([
                '@type' => 'BlogPosting', '@id' => $canonical . '#article', 'headline' => mb_substr((string)$ctx['item']['title'], 0, 110),
                'description' => $desc, 'image' => $image ?: null, 'url' => $canonical, 'mainEntityOfPage' => ['@id' => $canonical . '#webpage'],
                'datePublished' => date('c', strtotime((string)$ctx['item']['published_at'])), 'dateModified' => date('c', strtotime((string)$ctx['item']['updated_at'])),
                'author' => ['@id' => full_url('') . '#organization'], 'publisher' => ['@id' => full_url('') . '#organization'], 'inLanguage' => 'tr-TR',
            ]);
        }
        foreach ($ctx['sections'] ?? [] as $sec) {
            if (($sec['type'] ?? '') === 'price_list' && !empty($sec['data']['collection'])) {
                $graph[] = self::menuNode((string)$sec['data']['collection'], $canonical);
                break;
            }
        }
        return ['@context' => 'https://schema.org', '@graph' => array_values(array_filter($graph))];
    }

    private static function itemNode(array $ctx, string $url, string $image, string $desc): array
    {
        $d = $ctx['item']['data'];
        $kind = (string)($ctx['coll']['schema'] ?? 'Product');
        $org = ['@id' => full_url('') . '#organization'];
        $price = isset($d['price']) ? self::price((string)$d['price']) : null;
        $offer = $price !== null ? [
            '@type' => 'Offer', 'price' => number_format($price, 2, '.', ''), 'priceCurrency' => 'TRY',
            'availability' => 'https://schema.org/InStock', 'url' => $url, 'seller' => $org,
        ] : null;
        if ($kind === 'Service') {
            return array_filter([
                '@type' => 'Service', '@id' => $url . '#service', 'name' => $ctx['item']['title'], 'description' => $desc,
                'image' => $image ?: null, 'provider' => $org, 'serviceType' => $ctx['item']['title'],
                'areaServed' => (string)setting('biz_city', '') ?: null, 'offers' => $offer, 'url' => $url,
            ]);
        }
        return array_filter([
            '@type' => 'Product', '@id' => $url . '#product', 'name' => $ctx['item']['title'], 'description' => $desc,
            'image' => $image ?: null, 'category' => $d['category'] ?? null, 'brand' => ['@type' => 'Brand', 'name' => (string)setting('site_title')],
            'offers' => $offer, 'url' => $url,
        ]);
    }

    private static function menuNode(string $collection, string $url): array
    {
        $groups = [];
        foreach (items($collection) as $r) {
            $groups[$r['data']['category'] ?? 'Menü'][] = $r;
        }
        $sections = [];
        foreach ($groups as $name => $rows) {
            $sections[] = [
                '@type' => 'MenuSection', 'name' => $name,
                'hasMenuItem' => array_map(function ($r) {
                    $p = self::price((string)($r['data']['price'] ?? ''));
                    return array_filter([
                        '@type' => 'MenuItem', 'name' => $r['title'], 'description' => $r['data']['summary'] ?? null,
                        'offers' => $p !== null ? ['@type' => 'Offer', 'price' => number_format($p, 2, '.', ''), 'priceCurrency' => 'TRY'] : null,
                    ]);
                }, $rows),
            ];
        }
        return ['@type' => 'Menu', '@id' => $url . '#menu', 'name' => (string)setting('site_title') . ' menüsü', 'inLanguage' => 'tr-TR', 'hasMenuSection' => $sections];
    }
}
