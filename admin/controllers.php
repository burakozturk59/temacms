<?php
declare(strict_types=1);

final class Admin
{
    /* ---------- helpers ---------- */

    public static function view(string $view, array $vars = [], string $title = ''): never
    {
        $content = render_file(ROOT . "/admin/views/$view.php", $vars);
        echo render_file(ROOT . '/admin/views/layout.php', ['content' => $content, 'title' => $title, 'view' => $view] + $vars);
        exit;
    }

    public static function notFound(): never
    {
        http_response_code(404);
        self::view('notfound', [], 'Bulunamadı');
    }

    /** Fields every section gets in addition to its own schema. */
    public static function commonSectionFields(): array
    {
        return [
            ['name' => 'background', 'type' => 'select', 'label' => 'Arka plan', 'options' => ['default' => 'Varsayılan', 'light' => 'Açık', 'dark' => 'Koyu', 'primary' => 'Ana renk'], 'default' => 'default'],
            ['name' => 'head_layout', 'type' => 'select', 'label' => 'Başlık düzeni', 'options' => ['center' => 'Ortalı', 'left' => 'Sola yaslı', 'split' => 'İki kolon (başlık | açıklama)'], 'default' => 'center'],
            ['name' => 'anchor', 'type' => 'text', 'label' => 'Bağlantı kimliği (#)', 'placeholder' => 'ornek: hakkimizda', 'help' => 'Menüden #kimlik ile bu bölüme kaydırmak için.'],
        ];
    }

    public static function sectionFields(array $schema): array
    {
        return array_merge($schema['fields'] ?? [], self::commonSectionFields());
    }

    /* ---------- auth ---------- */

    public static function login(): never
    {
        if (Auth::check()) {
            redirect(admin_url());
        }
        $error = '';
        if (is_post()) {
            $r = Auth::attempt((string)($_POST['email'] ?? ''), (string)($_POST['password'] ?? ''));
            if ($r === true) {
                redirect(admin_url());
            }
            $error = is_string($r) ? $r : 'E-posta veya şifre hatalı.';
        }
        echo render_file(ROOT . '/admin/views/login.php', ['error' => $error]);
        exit;
    }

    /* ---------- launch readiness ---------- */

    /** "Is the site ready to go live?" checklist shown on the dashboard. */
    public static function launchChecks(): array
    {
        $demo = [];
        try {
            $demo = Importer::demoData(Theme::active())['settings'] ?? [];
        } catch (Throwable) {
        }
        $priv = Privacy::privacyUrl();
        $privOk = $priv !== '' && DB::value('SELECT id FROM {pages} WHERE slug = ? AND status = "published"', [trim($priv, '/')]);
        $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
        $demoContact = ($demo['phone'] ?? null) && setting('phone', '') === $demo['phone'] || ($demo['email'] ?? null) && setting('email', '') === $demo['email'];
        return [
            ['Logo yüklendi', (bool)setting('logo', ''), 'Ayarlar → Genel bölümünden logonuzu yükleyin.', admin_url('settings')],
            ['Site simgesi (favicon) var', (bool)(setting('favicon', '') || setting('app_icon', '')), 'Tarayıcı sekmesinde ve ana ekranda görünen simge.', admin_url('settings')],
            ['İletişim bilgileri eksiksiz', setting('phone', '') && setting('email', '') && setting('address', ''), 'Telefon, e-posta ve adres girin.', admin_url('settings') . '#iletisim'],
            ['Demo iletişim bilgileri değiştirildi', !$demoContact, 'Telefon veya e-posta hâlâ demodaki örnek değerde.', admin_url('settings') . '#iletisim'],
            ['Arama motorlarına açık', setting('seo_noindex_site', '0') !== '1', 'SEO → Genel\'deki "Siteyi gizle" seçeneğini kapatın.', admin_url('seo') . '#genel'],
            ['Bakım modu kapalı', setting('maintenance_mode', '0') !== '1', 'Ziyaretçiler şu an "Çok yakında" sayfasını görüyor.', admin_url('settings') . '#bakim-modu'],
            ['KVKK aydınlatma metni yayında', (bool)$privOk, 'Ayarlar → KVKK & Çerezler\'den örnek sayfayı tek tıkla oluşturabilirsiniz.', admin_url('settings') . '#kvkk-cerezler'],
            ['Çerez onay penceresi açık', setting('cookie_banner', '1') === '1', 'Analiz kodu kullanıyorsanız KVKK gereği açık olmalı.', admin_url('settings') . '#kvkk-cerezler'],
            ['Form bildirimleri SMTP ile gidiyor', setting('notify_email', '') && setting('smtp_host', ''), 'Bildirim e-postası ve SMTP sunucusu girin, ardından test e-postası gönderin.', admin_url('settings') . '#e-posta-smtp'],
            ['Google Search Console bağlı', (bool)setting('verify_google', ''), 'Doğrulama kodunu SEO → Doğrulama & Analiz\'e yapıştırın.', admin_url('seo') . '#dogrulama-analiz'],
            ['Güvenli bağlantı (HTTPS)', $https, 'Hosting panelinden ücretsiz SSL\'i açın.', ''],
            ['Yönetim adresi tahmin edilemez', ADMIN_PATH !== 'yonetim', 'Kurulumda varsayılan "/yonetim" kullanıldı; config.php\'deki admin_path ile değiştirebilirsiniz.', ''],
            ['Hata ayıklama kapalı', empty($GLOBALS['config']['debug']), 'config.php içinde debug => false olmalı.', ''],
            ['Görseller optimize edildi', Media::pendingCount() === 0, 'Medya sayfasından "Görselleri optimize et"e basın.', admin_url('media')],
        ];
    }

    /* ---------- dashboard ---------- */

    public static function dashboard(): never
    {
        $stats = [
            'pages' => (int)DB::value('SELECT COUNT(*) FROM {pages}'),
            'items' => (int)DB::value('SELECT COUNT(*) FROM {items}'),
            'media' => (int)DB::value('SELECT COUNT(*) FROM {media}'),
            'unread' => (int)DB::value('SELECT COUNT(*) FROM {messages} WHERE is_read = 0'),
        ];
        $messages = DB::all('SELECT * FROM {messages} ORDER BY id DESC LIMIT 5');
        $pages = DB::all('SELECT id, title, slug, status, is_home, updated_at FROM {pages} ORDER BY updated_at DESC LIMIT 5');
        $audit = Auth::isAdmin() ? SeoAudit::run() : null;
        $launch = Auth::isAdmin() ? self::launchChecks() : [];
        self::view('dashboard', compact('stats', 'messages', 'pages', 'audit', 'launch'), 'Genel bakış');
    }

    /* ---------- pages ---------- */

    public static function pages(): never
    {
        $pages = DB::all('SELECT * FROM {pages} ORDER BY is_home DESC, sort, id');
        self::view('pages', compact('pages'), 'Sayfalar');
    }

    public static function pageEdit(int $id): never
    {
        $page = $id ? DB::one('SELECT * FROM {pages} WHERE id = ?', [$id]) : null;
        if ($id && !$page) {
            self::notFound();
        }
        $schemas = Theme::sectionSchemas();
        $errors = [];

        if (is_post()) {
            $row = self::pageRowFromPost($schemas, $id);
            $title = $row['title'];
            $slug = $row['slug'];
            if ($title === '') {
                $errors[] = 'Sayfa başlığı zorunludur.';
            }
            if (DB::value('SELECT id FROM {pages} WHERE slug = ? AND id <> ?', [$slug, $id])) {
                $errors[] = 'Bu adres (slug) başka bir sayfada kullanılıyor.';
            }
            if (!$errors) {
                if ($row['is_home']) {
                    DB::query('UPDATE {pages} SET is_home = 0');
                }
                if ($id) {
                    DB::update('pages', $row, ['id' => $id]);
                    if ($page['status'] === 'published' && !$page['is_home'] && $page['slug'] !== $slug) {
                        Redirects::slugChanged($page['slug'], $slug);
                        flash('success', "Adres değişti: /{$page['slug']} → /$slug için 301 yönlendirmesi otomatik eklendi.");
                    }
                } else {
                    $row['created_at'] = $row['updated_at'];
                    $row['sort'] = (int)DB::value('SELECT COALESCE(MAX(sort),0)+1 FROM {pages}');
                    $id = DB::insert('pages', $row);
                }
                Revisions::snapshot('page', $id, $row);
                if ($row['status'] === 'published' && Seo::isIndexable($row)) {
                    Sitemap::ping([$row['is_home'] ? '' : $slug]);
                }
                flash('success', 'Sayfa kaydedildi.');
                redirect(admin_url('pages/edit/' . $id));
            }
            $page = array_merge($page ?? [], $row, ['id' => $id]);
        }

        $page ??= ['id' => 0, 'title' => '', 'slug' => '', 'status' => 'published', 'is_home' => 0, 'sections' => '[]', 'meta_title' => '', 'meta_description' => ''];
        [$page, $loaded, $pending, $revisions] = self::revisionState('page', $page);
        $sections = json_decode($page['sections'] ?: '[]', true) ?: [];
        self::view('page_edit', compact('page', 'sections', 'schemas', 'errors', 'loaded', 'pending', 'revisions'), $page['id'] ? 'Sayfayı düzenle' : 'Yeni sayfa');
    }

    public static function pageDelete(int $id): never
    {
        $p = DB::one('SELECT * FROM {pages} WHERE id = ?', [$id]);
        if ($p && $p['is_home']) {
            flash('error', 'Ana sayfa silinemez. Önce başka bir sayfayı ana sayfa yapın.');
        } elseif ($p) {
            DB::delete('pages', ['id' => $id]);
            flash('success', 'Sayfa silindi.');
        }
        redirect(admin_url('pages'));
    }

    public static function pageDuplicate(int $id): never
    {
        $p = DB::one('SELECT * FROM {pages} WHERE id = ?', [$id]);
        if ($p) {
            unset($p['id']);
            $p['title'] .= ' (kopya)';
            $base = $p['slug'] . '-kopya';
            $slug = $base;
            for ($i = 2; DB::value('SELECT id FROM {pages} WHERE slug = ?', [$slug]); $i++) {
                $slug = $base . '-' . $i;
            }
            $p['slug'] = $slug;
            $p['is_home'] = 0;
            $p['status'] = 'draft';
            $p['created_at'] = $p['updated_at'] = date('Y-m-d H:i:s');
            $new = DB::insert('pages', $p);
            flash('success', 'Sayfa kopyalandı (taslak).');
            redirect(admin_url('pages/edit/' . $new));
        }
        redirect(admin_url('pages'));
    }

    /** Editor state for version history: optionally load ?revision=ID into the form (not saved until "Kaydet"). */
    private static function revisionState(string $kind, array $row): array
    {
        $loaded = null;
        $pending = null;
        $list = [];
        if (!empty($row['id']) && !is_post()) {
            if ($rid = (int)($_GET['revision'] ?? 0)) {
                if ($rev = Revisions::get($kind, (int)$row['id'], $rid)) {
                    $row = array_merge($row, $rev['data']);
                    $loaded = $rev;
                }
            } else {
                $pending = Revisions::pendingAutosave($kind, (int)$row['id'], (string)($row['updated_at'] ?? ''));
            }
            $list = Revisions::list($kind, (int)$row['id']);
        }
        return [$row, $loaded, $pending, $list];
    }

    public static function sectionCard(string $key, array $schema, array $sec, bool $open): string
    {
        return render_file(ROOT . '/admin/views/_section_card.php', compact('key', 'schema', 'sec', 'open'));
    }

    /* ---------- section presets ---------- */

    /** Ready-made sections: every filled section from the active theme's demo + sections the user saved. */
    public static function sectionPresets(): array
    {
        $schemas = Theme::sectionSchemas();
        $out = ['demo' => [], 'saved' => []];
        try {
            $demo = Importer::demoData(Theme::active());
        } catch (Throwable) {
            $demo = [];
        }
        $slug = Theme::active();
        foreach ($demo['pages'] ?? [] as $pi => $p) {
            foreach ($p['sections'] ?? [] as $si => $sec) {
                if (!isset($schemas[$sec['type'] ?? ''])) {
                    continue;
                }
                $title = nohl((string)($sec['data']['title'] ?? ''));
                $out['demo'][] = [
                    'id' => "demo:$pi:$si", 'type' => $sec['type'], 'icon' => $schemas[$sec['type']]['icon'] ?? 'tag',
                    'name' => $schemas[$sec['type']]['label'] . ($title !== '' ? ' — ' . $title : ''), 'page' => $p['title'],
                ];
            }
        }
        foreach ((array)Settings::get('section_presets', []) as $pr) {
            if (isset($schemas[$pr['type'] ?? ''])) {
                $out['saved'][] = ['id' => 'saved:' . $pr['id'], 'type' => $pr['type'], 'icon' => $schemas[$pr['type']]['icon'] ?? 'tag', 'name' => $pr['name'], 'page' => ''];
            }
        }
        unset($slug);
        return $out;
    }

    private static function presetData(string $id): ?array
    {
        if (preg_match('/^demo:(\d+):(\d+)$/', $id, $m)) {
            $demo = Importer::demoData(Theme::active());
            $sec = $demo['pages'][(int)$m[1]]['sections'][(int)$m[2]] ?? null;
            if (!$sec) {
                return null;
            }
            // demo-assets/x.jpg lives in the theme folder
            array_walk_recursive($sec['data'], function (&$v) {
                if (is_string($v) && str_starts_with($v, 'demo-assets/')) {
                    $v = 'themes/' . Theme::active() . '/' . $v;
                }
            });
            return $sec;
        }
        if (preg_match('/^saved:([a-f0-9]+)$/', $id, $m)) {
            foreach ((array)Settings::get('section_presets', []) as $pr) {
                if (($pr['id'] ?? '') === $m[1]) {
                    return ['type' => $pr['type'], 'data' => $pr['data']];
                }
            }
        }
        return null;
    }

    /** HTML for a new section card filled from a preset. */
    public static function presetCard(): never
    {
        $sec = self::presetData((string)($_POST['preset'] ?? ''));
        $schemas = Theme::sectionSchemas();
        if (!$sec || !isset($schemas[$sec['type']])) {
            json_out(['error' => 'Hazır bölüm bulunamadı.'], 404);
        }
        $sec['data'] = Fields::sanitizeAll(self::sectionFields($schemas[$sec['type']]), $sec['data'] ?? []);
        // a demo preset keeps the demo section's uid, so "Demodan içerik al" knows the site already has it
        json_out(['html' => self::sectionCard('p' . bin2hex(random_bytes(4)), $schemas[$sec['type']], ['data' => $sec['data'], 'uid' => $sec['uid'] ?? null], true)]);
    }

    public static function presetSave(): never
    {
        $schemas = Theme::sectionSchemas();
        $sec = array_values((array)($_POST['sections'] ?? []))[0] ?? null;
        $type = (string)($sec['type'] ?? '');
        $name = mb_substr(trim(strip_tags((string)($_POST['name'] ?? ''))), 0, 80);
        if (!$sec || !isset($schemas[$type]) || $name === '') {
            json_out(['error' => 'Bölüm kaydedilemedi.'], 422);
        }
        $list = (array)Settings::get('section_presets', []);
        $id = bin2hex(random_bytes(5));
        $list[] = ['id' => $id, 'name' => $name, 'type' => $type, 'data' => Fields::sanitizeAll(self::sectionFields($schemas[$type]), $sec['data'] ?? []), 'created' => date('c')];
        Settings::set('section_presets', array_slice($list, -60));
        json_out(['ok' => true, 'id' => 'saved:' . $id, 'name' => $name, 'icon' => icon($schemas[$type]['icon'] ?? 'tag', 22)]);
    }

    public static function presetDelete(): never
    {
        $id = preg_replace('/^saved:/', '', (string)($_POST['preset'] ?? ''));
        Settings::set('section_presets', array_values(array_filter((array)Settings::get('section_presets', []), fn($p) => ($p['id'] ?? '') !== $id)));
        json_out(['ok' => true]);
    }

    /** Render the unsaved editor form as the real page (for the live preview iframe). */
    public static function livePreview(string $kind, string $collection = ''): never
    {
        $id = (int)($_POST['_id'] ?? 0);
        if ($kind === 'item') {
            $coll = self::coll($collection);
            $row = self::itemRowFromPost($coll, $id) + ['id' => $id, 'collection' => $collection];
            $html = Theme::renderItem($coll, $row);
        } else {
            $row = self::pageRowFromPost(Theme::sectionSchemas(), $id) + ['id' => $id];
            $html = Theme::renderPage($row);
        }
        $head = '<script>document.documentElement.classList.add("js-fallback","is-live-preview")</script>'
            . '<style>#consent,.to-top{display:none!important}.js .reveal,.hero-title .w,.hero-intro>*{opacity:1!important;filter:none!important;transform:none!important}</style>';
        $foot = '<script>document.addEventListener("click",function(e){var a=e.target.closest("a,form button");if(a){e.preventDefault();}},true);'
            . 'document.addEventListener("submit",function(e){e.preventDefault()},true);</script>';
        $html = preg_replace('/<head>/i', '<head>' . $head, $html, 1);
        $html = preg_replace('#</body>#i', $foot . '</body>', (string)$html, 1);
        header('Content-Type: text/html; charset=utf-8');
        header('X-Robots-Tag: noindex');
        echo $html;
        exit;
    }

    /** Background autosave of the editor form (pages and items). */
    public static function autosave(string $kind, int $id, string $collection = ''): never
    {
        if ($kind === 'item') {
            $coll = self::coll($collection);
            if (!DB::value('SELECT id FROM {items} WHERE id = ? AND collection = ?', [$id, $collection])) {
                json_out(['ok' => false], 404);
            }
            $row = self::itemRowFromPost($coll, $id);
        } else {
            if (!DB::value('SELECT id FROM {pages} WHERE id = ?', [$id])) {
                json_out(['ok' => false], 404);
            }
            $row = self::pageRowFromPost(Theme::sectionSchemas(), $id);
        }
        Revisions::snapshot($kind, $id, $row, true);
        json_out(['ok' => true, 'time' => date('H:i')]);
    }

    /* ---------- collections ---------- */

    private static function coll(string $key): array
    {
        $c = Theme::collection($key);
        if (!$c) {
            self::notFound();
        }
        return $c;
    }

    public static function items(string $key): never
    {
        $coll = self::coll($key);
        $rows = DB::all('SELECT * FROM {items} WHERE collection = ? ORDER BY sort, id', [$key]);
        foreach ($rows as &$r) {
            $r['data'] = json_decode($r['data'], true) ?: [];
        }
        unset($r);
        self::view('items', compact('coll', 'rows'), $coll['label']);
    }

    public static function itemEdit(string $key, int $id): never
    {
        $coll = self::coll($key);
        $item = $id ? DB::one('SELECT * FROM {items} WHERE id = ? AND collection = ?', [$id, $key]) : null;
        if ($id && !$item) {
            self::notFound();
        }
        $errors = [];
        if (is_post()) {
            $row = self::itemRowFromPost($coll, $id);
            $title = $row['title'];
            $slug = $row['slug'];
            if ($title === '') {
                $errors[] = 'Başlık zorunludur.';
            }
            if (DB::value('SELECT id FROM {items} WHERE collection = ? AND slug = ? AND id <> ?', [$key, $slug, $id])) {
                $errors[] = 'Bu adres (slug) kullanılıyor.';
            }
            if (!$errors) {
                $base = ($coll['slug'] ?? $key) . '/';
                if ($id) {
                    DB::update('items', $row, ['id' => $id]);
                    if (!empty($coll['detail']) && $item['status'] === 'published' && $item['slug'] !== $slug) {
                        Redirects::slugChanged($base . $item['slug'], $base . $slug);
                        flash('success', "Adres değişti: /$base{$item['slug']} → /$base$slug için 301 yönlendirmesi otomatik eklendi.");
                    }
                } else {
                    $row += ['collection' => $key, 'created_at' => $row['updated_at'], 'sort' => (int)DB::value('SELECT COALESCE(MAX(sort),0)+1 FROM {items} WHERE collection = ?', [$key])];
                    $id = DB::insert('items', $row);
                }
                Revisions::snapshot('item', $id, $row);
                if (!empty($coll['detail']) && $row['status'] === 'published' && Seo::isIndexable($row)) {
                    Sitemap::ping([$base . $slug]);
                }
                flash('success', ($coll['singular'] ?? 'Öğe') . ' kaydedildi.');
                redirect(admin_url("items/$key/edit/$id"));
            }
            $item = array_merge($item ?? [], $row, ['id' => $id]);
        }
        $item ??= ['id' => 0, 'title' => '', 'slug' => '', 'status' => 'published', 'data' => '{}'];
        [$item, $loaded, $pending, $revisions] = self::revisionState('item', $item);
        $data = json_decode($item['data'] ?: '{}', true) ?: [];
        self::view('item_edit', compact('coll', 'item', 'data', 'errors', 'loaded', 'pending', 'revisions'), ($id ? 'Düzenle: ' : 'Yeni ') . ($coll['singular'] ?? 'öğe'));
    }

    public static function itemDelete(string $key, int $id): never
    {
        self::coll($key);
        DB::delete('items', ['id' => $id, 'collection' => $key]);
        flash('success', 'Silindi.');
        redirect(admin_url("items/$key"));
    }

    public static function itemSort(string $key): never
    {
        self::coll($key);
        $ids = json_decode((string)file_get_contents('php://input'), true)['ids'] ?? [];
        foreach (array_values((array)$ids) as $i => $id) {
            DB::update('items', ['sort' => $i], ['id' => (int)$id, 'collection' => $key]);
        }
        json_out(['ok' => true]);
    }

    /* ---------- menus ---------- */

    public static function menuFields(): array
    {
        return [[
            'name' => 'items', 'type' => 'repeater', 'label' => 'Menü bağlantıları', 'item_label' => 'Bağlantı',
            'fields' => [
                ['name' => 'label', 'type' => 'text', 'label' => 'Etiket'],
                ['name' => 'url', 'type' => 'url', 'label' => 'Adres', 'placeholder' => '/hakkimizda veya #iletisim'],
                ['name' => 'icon', 'type' => 'icon', 'label' => 'Mobil ikon', 'help' => 'Boş bırakılırsa otomatik seçilir.'],
                ['name' => 'new_tab', 'type' => 'toggle', 'label' => 'Yeni sekmede aç'],
            ],
        ]];
    }

    public static function menus(): never
    {
        $locations = Theme::meta()['menus'] ?? ['header' => 'Üst menü', 'footer' => 'Alt menü'];
        if (is_post()) {
            foreach ($locations as $loc => $label) {
                $clean = Fields::sanitizeAll(self::menuFields(), $_POST['menu'][$loc] ?? []);
                DB::query('REPLACE INTO {menus} (location, items) VALUES (?, ?)', [$loc, json_encode($clean['items'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)]);
            }
            flash('success', 'Menüler kaydedildi.');
            redirect(admin_url('menus'));
        }
        $pages = DB::all('SELECT title, slug, is_home FROM {pages} WHERE status = "published" ORDER BY sort');
        self::view('menus', compact('locations', 'pages'), 'Menüler');
    }

    /* ---------- media ---------- */

    public static function media(): never
    {
        $rows = DB::all('SELECT * FROM {media} ORDER BY id DESC LIMIT 500');
        $pending = Media::pendingCount();
        if (($_GET['format'] ?? '') === 'json') {
            json_out(array_map(fn($m) => ['id' => (int)$m['id'], 'path' => $m['path'], 'url' => url($m['path']), 'name' => $m['original_name'], 'mime' => $m['mime']], $rows));
        }
        self::view('media', compact('rows', 'pending'), 'Medya');
    }

    public static function mediaUpload(): never
    {
        $out = [];
        $files = $_FILES['files'] ?? $_FILES['file'] ?? null;
        if (!$files) {
            json_out(['error' => 'Dosya seçilmedi.'], 422);
        }
        $list = is_array($files['name']) ? array_map(null, $files['name'], $files['tmp_name'], $files['error'], $files['size']) : [[$files['name'], $files['tmp_name'], $files['error'], $files['size']]];
        $errors = [];
        foreach ($list as [$name, $tmp, $err, $size]) {
            try {
                $out[] = Media::upload(['name' => $name, 'tmp_name' => $tmp, 'error' => $err, 'size' => $size]);
            } catch (Throwable $ex) {
                $errors[] = $name . ': ' . $ex->getMessage();
            }
        }
        if (isset($_POST['_redirect'])) {
            $out && flash('success', count($out) . ' dosya yüklendi.');
            $errors && flash('error', implode(' ', $errors));
            redirect(admin_url('media'));
        }
        json_out(['files' => $out, 'errors' => $errors], $out ? 200 : 422);
    }

    /** Crop a library image into a new copy (original stays untouched). Coordinates are in original pixels. */
    public static function mediaCrop(int $id): never
    {
        $m = DB::one('SELECT * FROM {media} WHERE id = ?', [$id]);
        if (!$m || !in_array($m['mime'], ['image/jpeg', 'image/png', 'image/webp'], true) || !is_file(ROOT . '/' . $m['path'])) {
            json_out(['error' => 'Bu dosya kırpılamaz.'], 422);
        }
        $src = match ($m['mime']) {
            'image/jpeg' => @imagecreatefromjpeg(ROOT . '/' . $m['path']),
            'image/png' => @imagecreatefrompng(ROOT . '/' . $m['path']),
            default => @imagecreatefromwebp(ROOT . '/' . $m['path']),
        };
        if (!$src) {
            json_out(['error' => 'Görsel okunamadı.'], 422);
        }
        $W = imagesx($src);
        $H = imagesy($src);
        $x = max(0, min($W - 1, (int)($_POST['x'] ?? 0)));
        $y = max(0, min($H - 1, (int)($_POST['y'] ?? 0)));
        $w = max(1, min($W - $x, (int)($_POST['w'] ?? $W)));
        $h = max(1, min($H - $y, (int)($_POST['h'] ?? $H)));
        // optional exact output size (e.g. 1200x630 for social sharing), never upscaled
        $ow = (int)($_POST['out_w'] ?? 0);
        $oh = (int)($_POST['out_h'] ?? 0);
        if ($ow < 1 || $oh < 1 || $ow > $w || $oh > $h) {
            $ow = $w;
            $oh = $h;
        }
        $dst = imagecreatetruecolor($ow, $oh);
        imagealphablending($dst, false);
        imagesavealpha($dst, true);
        imagecopyresampled($dst, $src, 0, 0, $x, $y, $ow, $oh, $w, $h);
        $tmp = tempnam(sys_get_temp_dir(), 'tpcrop');
        $ok = match ($m['mime']) {
            'image/png' => imagepng($dst, $tmp),
            'image/webp' => imagewebp($dst, $tmp, 88),
            default => imagejpeg($dst, $tmp, 88),
        };
        if (!$ok) {
            json_out(['error' => 'Kırpılan görsel kaydedilemedi.'], 500);
        }
        try {
            $base = pathinfo($m['original_name'], PATHINFO_FILENAME);
            $r = Media::store($tmp, $base . '-kirpilmis-' . $ow . 'x' . $oh . '.' . pathinfo($m['path'], PATHINFO_EXTENSION));
        } finally {
            @unlink($tmp);
        }
        if (!empty($m['alt'])) {
            DB::update('media', ['alt' => $m['alt']], ['id' => $r['id']]);
        }
        flash('success', "Kırpılmış kopya oluşturuldu ({$ow}×{$oh}). Orijinal görsel olduğu gibi duruyor.");
        json_out(['ok' => true, 'path' => $r['path']]);
    }

    public static function mediaAlt(int $id): never
    {
        $alt = mb_substr(trim(strip_tags((string)($_POST['alt'] ?? ''))), 0, 250);
        DB::update('media', ['alt' => $alt !== '' ? $alt : null], ['id' => $id]);
        json_out(['ok' => true, 'alt' => $alt]);
    }

    public static function mediaOptimize(): never
    {
        $done = 0;
        $start = time();
        while (Media::pendingCount() > 0 && time() - $start < 25) {
            $n = Media::optimizePending(20);
            if ($n === 0) {
                break;
            }
            $done += $n;
        }
        $left = Media::pendingCount();
        flash('success', "$done görsel optimize edildi (WebP + farklı boyutlar)." . ($left ? " $left görsel kaldı, tekrar çalıştırın." : ''));
        redirect(admin_url('media'));
    }

    public static function mediaDelete(int $id): never
    {
        Media::delete($id);
        flash('success', 'Dosya silindi.');
        redirect(admin_url('media'));
    }

    /* ---------- messages ---------- */

    public static function messages(): never
    {
        $rows = DB::all('SELECT * FROM {messages} ORDER BY id DESC LIMIT 300');
        self::view('messages', compact('rows'), 'Mesajlar');
    }

    public static function messageView(int $id): never
    {
        $m = DB::one('SELECT * FROM {messages} WHERE id = ?', [$id]) ?? self::notFound();
        DB::update('messages', ['is_read' => 1], ['id' => $id]);
        self::view('message_view', compact('m'), 'Mesaj');
    }

    public static function messageDelete(int $id): never
    {
        DB::delete('messages', ['id' => $id]);
        flash('success', 'Mesaj silindi.');
        redirect(admin_url('messages'));
    }

    /* ---------- appearance & themes ---------- */

    public static function fontChoices(): array
    {
        return ['Inter', 'Poppins', 'Montserrat', 'Roboto', 'Open Sans', 'Lato', 'Nunito', 'Raleway', 'Work Sans', 'DM Sans', 'Manrope', 'Outfit',
            'Playfair Display', 'Cormorant Garamond', 'Lora', 'Merriweather', 'DM Serif Display', 'Fraunces', 'Oswald', 'Bebas Neue', 'Barlow Condensed', 'Archivo', 'Space Grotesk'];
    }

    public static function appearance(): never
    {
        $slug = Theme::active();
        $meta = Theme::meta();
        $labels = ['primary' => 'Ana renk', 'secondary' => 'İkincil renk', 'accent' => 'Vurgu rengi', 'bg' => 'Arka plan', 'surface' => 'Kart / yüzey', 'text' => 'Metin', 'muted' => 'Soluk metin', 'dark' => 'Koyu alan', 'border' => 'Çizgi'];
        $fields = [];
        foreach (array_keys($meta['options']['colors'] ?? []) as $k) {
            $fields['colors'][] = ['name' => $k, 'type' => 'color', 'label' => $labels[$k] ?? ucfirst($k)];
        }
        $fontOpts = array_combine(self::fontChoices(), self::fontChoices());
        foreach (array_keys($meta['options']['fonts'] ?? []) as $k) {
            $fontOpts += [$meta['options']['fonts'][$k] => $meta['options']['fonts'][$k]];
            $fields['fonts'][] = ['name' => $k, 'type' => 'select', 'label' => $k === 'heading' ? 'Başlık yazı tipi' : 'Metin yazı tipi', 'options' => $fontOpts];
        }
        if (is_post()) {
            if (isset($_POST['reset'])) {
                Settings::set('theme_options_' . $slug, []);
                flash('success', 'Tema varsayılanlarına dönüldü.');
            } else {
                $opts = [];
                foreach ($fields as $group => $fs) {
                    $opts[$group] = array_filter(Fields::sanitizeAll($fs, $_POST['opt'][$group] ?? []), fn($v) => $v !== '');
                }
                Settings::set('theme_options_' . $slug, $opts);
                if (Auth::isAdmin()) { // CSS runs on every public page: administrators only, and never a "<"
                    Settings::set('custom_css', mb_substr(str_replace('<', '', (string)($_POST['custom_css'] ?? '')), 0, 20000));
                }
                Settings::set('color_scheme', in_array($_POST['color_scheme'] ?? '', ['auto', 'toggle'], true) ? $_POST['color_scheme'] : 'light');
                flash('success', 'Görünüm ayarları kaydedildi.');
            }
            redirect(admin_url('appearance'));
        }
        $options = Theme::options();
        self::view('appearance', compact('fields', 'options', 'meta'), 'Görünüm');
    }

    public static function themes(): never
    {
        $themes = Theme::all();
        $active = Theme::active();
        self::view('themes', compact('themes', 'active'), 'Temalar & Demolar');
    }

    public static function themeActivate(): never
    {
        Auth::require(true);
        $slug = (string)($_POST['theme'] ?? '');
        if (!Theme::exists($slug)) {
            flash('error', 'Tema bulunamadı.');
            redirect(admin_url('themes'));
        }
        $mode = (string)($_POST['mode'] ?? 'activate');
        try {
            if ($mode === 'replace' || $mode === 'merge') {
                if ($mode === 'replace' && ($_POST['confirm'] ?? '') !== 'ONAY') {
                    throw new RuntimeException('İçeriği değiştirmek için onay kutusuna ONAY yazın.');
                }
                $imp = new Importer($slug, !empty($_POST['download_images']));
                $imp->run($mode === 'replace', !empty($_POST['use_demo_title']) ? [] : ['site_title' => Settings::get('site_title')]);
                flash('success', 'Demo içe aktarıldı: ' . implode(', ', $imp->log));
            } else {
                Settings::set('theme', $slug);
                flash('success', 'Tema etkinleştirildi. Mevcut içerik korundu.');
            }
        } catch (Throwable $ex) {
            flash('error', $ex->getMessage());
        }
        redirect(admin_url('themes'));
    }

    public static function themeExport(): never
    {
        Auth::require(true);
        try {
            $exp = new Exporter();
            if (($_POST['target'] ?? '') === 'download') {
                $json = json_encode($exp->build(false), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                header('Content-Type: application/json; charset=utf-8');
                header('Content-Disposition: attachment; filename="' . Theme::active() . '-demo-' . date('Ymd') . '.json"');
                echo $json;
                exit;
            }
            $file = $exp->writeToTheme();
            if (self::studio()) {
                // the studio's Görünüm choices become the theme's own defaults
                ThemePackage::syncOptions(Theme::active(), (array)Settings::get('theme_options_' . Theme::active(), []));
            }
            flash('success', 'Demo paketi kaydedildi: ' . str_replace(ROOT . '/', '', $file) . ' (görseller demo-assets/ klasörüne kopyalandı)');
        } catch (Throwable $ex) {
            flash('error', $ex->getMessage());
        }
        redirect(admin_url('themes'));
    }

    /* ---------- theme studio (config.php: 'theme_studio' => true) ---------- */

    /** Studio tools are for the team's demo studio and dev sites only; customer sites answer 404. */
    public static function studio(): bool
    {
        return !empty($GLOBALS['config']['theme_studio']);
    }

    private static function requireStudio(): void
    {
        Auth::require(true);
        if (!self::studio()) {
            self::notFound();
        }
    }

    public static function themeNew(): never
    {
        self::requireStudio();
        $name = mb_substr(trim(strip_tags((string)($_POST['name'] ?? ''))), 0, 80);
        $slug = slugify((string)($_POST['slug'] ?? '') ?: $name);
        try {
            if ($name === '') {
                throw new RuntimeException('Tema adı gerekli.');
            }
            ThemePackage::scaffold($slug, $name, mb_substr(trim(strip_tags((string)($_POST['category'] ?? ''))), 0, 60) ?: $name, (string)($_POST['from'] ?? 'cicekci'));
            flash('success', "“{$name}” teması oluşturuldu (themes/{$slug}). Başlangıç içeriğini kurup panelden düzenleyin, bitince “Demo paketi olarak kaydet” ve “Paketi indir”.");
            redirect(admin_url('themes') . '?import=' . rawurlencode($slug));
        } catch (Throwable $ex) {
            flash('error', $ex->getMessage());
            redirect(admin_url('themes'));
        }
    }

    public static function themeCheck(string $slug): never
    {
        self::requireStudio();
        if (!Theme::exists($slug)) {
            self::notFound();
        }
        $result = ThemeCheck::run($slug);
        $meta = Theme::meta($slug);
        self::view('theme_check', compact('result', 'slug', 'meta'), 'Tema kontrolü');
    }

    public static function themePack(string $slug): never
    {
        self::requireStudio();
        if (!Theme::exists($slug)) {
            self::notFound();
        }
        $result = ThemeCheck::run($slug);
        if ($result['errors']) {
            $meta = Theme::meta($slug);
            self::view('theme_check', compact('result', 'slug', 'meta') + ['blocked' => true], 'Tema kontrolü');
        }
        ignore_user_abort(true); // so the temporary zip is always removed
        $file = ThemePackage::pack($slug, STORAGE . '/tmp-paket-' . bin2hex(random_bytes(6)));
        register_shutdown_function(fn() => Backup::rmdir(dirname($file)));
        header('Content-Type: application/zip');
        header('Content-Disposition: attachment; filename="' . basename($file) . '"');
        header('Content-Length: ' . filesize($file));
        readfile($file);
        exit;
    }

    public static function themeUpload(): never
    {
        self::requireStudio();
        $f = $_FILES['package'] ?? null;
        try {
            if (!$f || ($f['error'] ?? 1) !== UPLOAD_ERR_OK || !is_uploaded_file($f['tmp_name'])) {
                throw new RuntimeException('Paket yüklenemedi. Dosya seçip tekrar deneyin (en fazla ' . ini_get('upload_max_filesize') . ').');
            }
            $slug = ThemePackage::import($f['tmp_name'], !empty($_POST['overwrite']));
            flash('success', "“{$slug}” teması içe aktarıldı ve kontrolden geçti.");
        } catch (ThemeCheckFailed $ex) {
            $result = ['errors' => $ex->errors, 'warnings' => []];
            self::view('theme_check', ['result' => $result, 'slug' => '', 'meta' => ['name' => (string)($f['name'] ?? 'Paket')], 'blocked' => true], 'Tema kontrolü');
        } catch (Throwable $ex) {
            flash('error', $ex->getMessage());
        }
        redirect(admin_url('themes'));
    }

    /* ---------- blog ---------- */

    private static function postFields(): array
    {
        return [
            ['name' => 'title', 'type' => 'text', 'label' => 'Başlık', 'wide' => true],
            ['name' => 'excerpt', 'type' => 'textarea', 'label' => 'Kısa özet', 'help' => 'Listede ve arama sonuçlarında görünür (en fazla 500 karakter).', 'wide' => true],
            ['name' => 'content', 'type' => 'richtext', 'label' => 'Yazı', 'wide' => true],
            ['name' => 'cover', 'type' => 'image', 'label' => 'Kapak görseli'],
            ['name' => 'status', 'type' => 'select', 'label' => 'Durum', 'options' => ['draft' => 'Taslak', 'published' => 'Yayında'], 'default' => 'draft'],
            ['name' => 'published_at', 'type' => 'text', 'label' => 'Yayın tarihi', 'placeholder' => date('Y-m-d H:i'), 'help' => 'İleri bir tarih verirseniz yazı o zaman görünür.'],
            ['name' => 'slug', 'type' => 'text', 'label' => 'Adres', 'help' => 'Boş bırakılırsa başlıktan oluşturulur: /blog/adres'],
            ['name' => 'seo_title', 'type' => 'text', 'label' => 'SEO başlığı (isteğe bağlı)'],
            ['name' => 'seo_description', 'type' => 'textarea', 'label' => 'SEO açıklaması (isteğe bağlı)'],
            ['name' => 'noindex', 'type' => 'toggle', 'label' => 'Arama motorlarında gösterme', 'default' => '0'],
        ];
    }

    public static function posts(): never
    {
        $rows = DB::all('SELECT id, title, slug, status, published_at, updated_at FROM {posts} ORDER BY published_at DESC, id DESC LIMIT 500');
        self::view('posts', compact('rows'), 'Blog yazıları');
    }

    public static function postEdit(int $id): never
    {
        $post = $id ? DB::one('SELECT * FROM {posts} WHERE id = ?', [$id]) : null;
        if ($id && !$post) {
            self::notFound();
        }
        if (is_post()) {
            try {
                $newId = Blog::save((array)($_POST['p'] ?? []), $id);
                flash('success', $id ? 'Yazı kaydedildi.' : 'Yazı oluşturuldu.');
                redirect(admin_url('posts/edit/' . $newId));
            } catch (Throwable $ex) {
                flash('error', $ex->getMessage());
                redirect(admin_url($id ? 'posts/edit/' . $id : 'posts/new'));
            }
        }
        $seo = json_decode((string)($post['seo'] ?? ''), true) ?: [];
        $values = $post ? [
            'title' => $post['title'], 'slug' => $post['slug'], 'excerpt' => (string)$post['excerpt'], 'content' => (string)$post['content'],
            'cover' => (string)$post['cover'], 'status' => $post['status'], 'published_at' => substr($post['published_at'], 0, 16),
            'seo_title' => $seo['title'] ?? '', 'seo_description' => $seo['description'] ?? '', 'noindex' => ($seo['noindex'] ?? '') === '1' ? '1' : '0',
        ] : ['published_at' => date('Y-m-d H:i'), 'status' => 'draft'];
        $fields = self::postFields();
        self::view('post_edit', compact('post', 'values', 'fields'), $post ? 'Yazıyı düzenle' : 'Yeni yazı');
    }

    public static function postDelete(int $id): never
    {
        DB::delete('posts', ['id' => $id]);
        flash('success', 'Yazı silindi.');
        redirect(admin_url('posts'));
    }

    /* ---------- bookings ---------- */

    public static function bookings(): never
    {
        $filter = (string)($_GET['durum'] ?? '');
        $map = ['bekleyen' => 'pending', 'onayli' => 'confirmed', 'iptal' => 'cancelled'];
        $rows = Booking::upcoming($map[$filter] ?? null, $filter === 'tumu');
        $counts = ['pending' => 0, 'confirmed' => 0, 'cancelled' => 0];
        foreach (DB::all('SELECT status, COUNT(*) AS n FROM {bookings} WHERE date >= ? GROUP BY status', [date('Y-m-d')]) as $r) {
            $counts[$r['status']] = (int)$r['n'];
        }
        self::view('bookings', compact('rows', 'filter', 'counts'), 'Randevular');
    }

    public static function bookingStatus(int $id): never
    {
        $b = Booking::find($id);
        $status = (string)($_POST['status'] ?? '');
        $back = admin_url('bookings') . (preg_match('/^[a-z]+$/', (string)($_POST['durum'] ?? '')) ? '?durum=' . $_POST['durum'] : '');
        if (!$b || !in_array($status, ['confirmed', 'cancelled'], true)) {
            flash('error', 'Randevu bulunamadı.');
            redirect($back);
        }
        Booking::setStatus($id, $status);
        $msg = $status === 'confirmed' ? 'Randevu onaylandı.' : 'Randevu iptal edildi.';
        if (!empty($_POST['notify']) && $b['email']) {
            $site = (string)setting('site_title', '');
            $when = Booking::longDate($b['date']) . ' · ' . $b['time'];
            $body = $status === 'confirmed'
                ? "Merhaba {$b['name']},\n\n{$site} randevunuz onaylandı.\n\n{$when}" . ($b['service'] ? "\n{$b['service']}" : '') . "\n\nAdres: " . setting('address', '') . "\nTelefon: " . setting('phone', '') . "\n\nGörüşmek üzere."
                : "Merhaba {$b['name']},\n\n{$site} için {$when} randevunuz iptal edildi. Yeni bir saat için bize ulaşabilirsiniz.\n\nTelefon: " . setting('phone', '');
            $sent = Mailer::send((string)$b['email'], ($status === 'confirmed' ? 'Randevunuz onaylandı' : 'Randevunuz iptal edildi') . ($site !== '' ? " — {$site}" : ''), $body);
            $msg .= $sent ? ' Müşteriye e-posta gönderildi.' : ' E-posta gönderilemedi (Ayarlar → E-posta).';
        }
        flash('success', $msg);
        redirect($back);
    }

    /* ---------- demo sync ---------- */

    public static function themeSync(): never
    {
        $slug = Theme::active();
        if (is_post()) {
            try {
                $log = DemoSync::apply($slug, (array)($_POST['pick'] ?? []), !empty($_POST['download_images']));
                flash($log ? 'success' : 'error', $log ? implode(' · ', $log) . '. Kontrol edip yayınlayabilirsiniz.' : 'Eklenecek bir şey seçilmedi.');
            } catch (Throwable $ex) {
                flash('error', $ex->getMessage());
            }
            redirect(admin_url('themes/sync'));
        }
        try {
            $diff = DemoSync::diff($slug);
        } catch (Throwable $ex) {
            flash('error', $ex->getMessage());
            redirect(admin_url('themes'));
        }
        $meta = Theme::meta($slug);
        self::view('demo_sync', compact('diff', 'slug', 'meta'), 'Demodan içerik al');
    }

    public static function themeSyncDismiss(): never
    {
        DemoSync::dismiss(Theme::active(), (array)(!empty($_POST['dismiss_all']) ? ($_POST['all_keys'] ?? []) : ($_POST['keys'] ?? [])));
        flash('success', 'Bu içerik bir daha önerilmeyecek.');
        redirect(admin_url('themes/sync'));
    }

    /* ---------- updates ---------- */

    private static function updater(): Updater
    {
        return Updater::fromConfig($GLOBALS['config'] ?? []);
    }

    /** Whether the panel should ask for an update check in the background (feed configured, cache older than 12 h). */
    public static function updateCheckDue(): bool
    {
        if (!Auth::isAdmin() || !self::updater()->configured()) {
            return false;
        }
        $uc = Settings::get('update_cache');
        return !is_array($uc) || time() - (int)($uc['checked_at'] ?? 0) > 43200;
    }

    /** Cached update state for the sidebar badge and dashboard card; never hits the network. */
    public static function updateState(): ?array
    {
        $cache = Settings::get('update_cache');
        $e = is_array($cache) ? ($cache['entry'] ?? null) : null;
        return is_array($e) && version_compare((string)($e['version'] ?? '0'), APP_VERSION, '>') ? $e : null;
    }

    public static function update(): never
    {
        Auth::require(true);
        $u = self::updater();
        $entry = null;
        $error = '';
        if ($u->configured()) {
            try {
                $entry = $u->check();
            } catch (Throwable $ex) {
                $error = $ex->getMessage();
            }
        }
        $cache = Settings::get('update_cache');
        $checkedAt = is_array($cache) ? (int)($cache['checked_at'] ?? 0) : 0;
        $backups = Backup::list(ROOT);
        $daily = AutoBackup::list(ROOT);
        $configured = $u->configured();
        $channel = $u->channel();
        self::view('update', compact('entry', 'error', 'checkedAt', 'backups', 'daily', 'configured', 'channel'), 'Güncellemeler');
    }

    public static function updateCheck(): never
    {
        Auth::require(true);
        $json = str_contains((string)($_SERVER['HTTP_ACCEPT'] ?? ''), 'application/json');
        try {
            $u = self::updater();
            if (!$u->configured()) {
                throw new RuntimeException('Güncelleme kaynağı ayarlanmamış.');
            }
            $entry = $u->check(!$json || !empty($_POST['force']));
            if ($json) {
                json_out(['available' => (bool)$entry, 'version' => $entry['version'] ?? null]);
            }
            flash('success', $entry ? 'Yeni sürüm bulundu: TemaCMS ' . $entry['version'] : 'TemaCMS güncel (' . APP_VERSION . ').');
        } catch (Throwable $ex) {
            if ($json) {
                json_out(['available' => false, 'error' => $ex->getMessage()], 200);
            }
            flash('error', $ex->getMessage());
        }
        redirect(admin_url('update'));
    }

    private static function confirmPassword(): bool
    {
        $u = DB::one('SELECT password FROM {users} WHERE id = ?', [(int)Auth::user()['id']]);
        if (!$u || !password_verify((string)($_POST['password'] ?? ''), $u['password'])) {
            flash('error', 'Parola hatalı. İşlem yapılmadı.');
            return false;
        }
        return true;
    }

    public static function updateInstall(): never
    {
        Auth::require(true);
        if (self::confirmPassword()) {
            try {
                $u = self::updater();
                $entry = $u->check();
                if (!$entry) {
                    throw new RuntimeException('Kurulacak yeni sürüm yok.');
                }
                $res = $u->install($entry);
                if ($res['health'] === 'unverified') {
                    flash('error', 'TemaCMS ' . $res['version'] . ' kuruldu, ancak sunucu kendi kendine bağlanamadığı için doğrulama yapılamadı. Siteyi kontrol edin; sorun varsa aşağıdaki yedekten geri alabilirsiniz.');
                } else {
                    flash('success', 'TemaCMS ' . $res['version'] . ' kuruldu. Önceki sürümün yedeği alındı.');
                }
            } catch (Throwable $ex) {
                flash('error', $ex->getMessage());
            }
        }
        redirect(admin_url('update'));
    }

    public static function updateRollback(string $id): never
    {
        Auth::require(true);
        if (self::confirmPassword()) {
            try {
                self::updater()->rollback($id);
                Settings::set('update_cache', null);
                flash('success', 'Yedek geri yüklendi.');
            } catch (Throwable $ex) {
                flash('error', $ex->getMessage());
            }
        }
        redirect(admin_url('update'));
    }

    public static function backupNow(): never
    {
        Auth::require(true);
        try {
            AutoBackup::run(ROOT);
            flash('success', 'Veritabanı yedeği alındı.');
        } catch (Throwable $ex) {
            flash('error', 'Yedek alınamadı: ' . $ex->getMessage());
        }
        redirect(admin_url('update') . '#otomatik-yedekler');
    }

    /** The dump holds password hashes and SMTP details: admin + password only. */
    public static function backupDownload(string $id): never
    {
        Auth::require(true);
        $b = AutoBackup::find(ROOT, $id);
        if (!$b || !self::confirmPassword()) {
            if (!$b) {
                flash('error', 'Yedek bulunamadı.');
            }
            redirect(admin_url('update') . '#otomatik-yedekler');
        }
        header('Content-Type: application/gzip');
        header('Content-Disposition: attachment; filename="' . $b['id'] . '.sql.gz"');
        header('Content-Length: ' . $b['size']);
        header('Cache-Control: no-store');
        readfile($b['dir'] . '/db.sql.gz');
        exit;
    }

    public static function backupRestore(string $id): never
    {
        Auth::require(true);
        if (self::confirmPassword()) {
            try {
                AutoBackup::find(ROOT, $id) ?? throw new RuntimeException('Yedek bulunamadı.');
                AutoBackup::run(ROOT); // the current state first, so a wrong restore can be undone
                AutoBackup::restore(ROOT, $id);
                flash('success', 'Veritabanı yedeği geri yüklendi. Geri yüklemeden önceki hal de yedeklendi.');
            } catch (Throwable $ex) {
                flash('error', $ex->getMessage());
            }
        }
        redirect(admin_url('update') . '#otomatik-yedekler');
    }

    /** Answers the post-install self check; no session needed, guarded by a one-time token. */
    public static function updateHealth(): never
    {
        $f = STORAGE . '/update-health.json';
        $d = json_decode((string)@file_get_contents($f), true);
        $t = (string)($_GET['t'] ?? '');
        if (!is_array($d) || $t === '' || time() > (int)($d['expires'] ?? 0) || !hash_equals((string)($d['token'] ?? ''), $t)) {
            json_out(['ok' => false], 403);
        }
        @unlink($f);
        json_out(['ok' => true, 'version' => APP_VERSION]);
    }

    /* ---------- settings ---------- */

    public static function settingsFields(): array
    {
        return [
            'Genel' => [
                ['name' => 'site_title', 'type' => 'text', 'label' => 'Site adı'],
                ['name' => 'tagline', 'type' => 'text', 'label' => 'Slogan'],
                ['name' => 'logo', 'type' => 'image', 'label' => 'Logo', 'help' => 'Boş bırakılırsa site adı yazı olarak gösterilir.'],
                ['name' => 'favicon', 'type' => 'image', 'label' => 'Site simgesi (favicon)'],
                ['name' => 'header_cta_text', 'type' => 'text', 'label' => 'Üst menü buton yazısı'],
                ['name' => 'header_cta_url', 'type' => 'url', 'label' => 'Üst menü buton adresi'],
                ['name' => 'footer_text', 'type' => 'textarea', 'label' => 'Alt bilgi metni'],
            ],
            'İletişim' => [
                ['name' => 'phone', 'type' => 'text', 'label' => 'Telefon'],
                ['name' => 'whatsapp', 'type' => 'text', 'label' => 'WhatsApp numarası', 'help' => 'Doluysa sitede WhatsApp butonu görünür.'],
                ['name' => 'email', 'type' => 'text', 'label' => 'E-posta'],
                ['name' => 'working_hours', 'type' => 'text', 'label' => 'Çalışma saatleri'],
                ['name' => 'address', 'type' => 'textarea', 'label' => 'Adres'],
                ['name' => 'map_embed', 'type' => 'url', 'label' => 'Google Haritalar yerleştirme adresi', 'help' => 'Google Haritalar → Paylaş → Harita yerleştir → iframe içindeki src adresi.', 'wide' => true],
                ['name' => 'notify_email', 'type' => 'text', 'label' => 'Form bildirim e-postası', 'help' => 'İletişim formu mesajları bu adrese de gönderilir.'],
            ],
            'Mobil uygulama' => [
                ['name' => 'mobile_app', 'type' => 'toggle', 'label' => 'Mobilde uygulama görünümü', 'default' => '1', 'help' => 'Alt sekme çubuğu, alttan açılan menü ve kaydırmalı kartlar.'],
                ['name' => 'mobile_action', 'type' => 'select', 'label' => 'Ortadaki ana buton', 'options' => ['auto' => 'Otomatik (WhatsApp → Telefon → Üst buton)', 'whatsapp' => 'WhatsApp', 'phone' => 'Telefonla ara', 'cta' => 'Üst menü butonu', 'none' => 'Gösterme'], 'default' => 'auto'],
                ['name' => 'app_name', 'type' => 'text', 'label' => 'Ana ekran adı', 'help' => 'Ana ekrana eklendiğinde simgenin altında görünen kısa ad (en fazla 12 karakter önerilir).'],
                ['name' => 'app_icon', 'type' => 'image', 'label' => 'Uygulama simgesi', 'help' => 'Kare, en az 512×512 PNG. Boşsa site renginden otomatik simge oluşturulur.'],
            ],
            'Hareket' => [
                ['name' => 'motion_level', 'type' => 'select', 'label' => 'Hareket seviyesi', 'options' => ['off' => 'Kapalı', 'subtle' => 'Ölçülü', 'rich' => 'Zengin'], 'default' => 'subtle', 'help' => 'Ölçülü: kaydırınca küçülen hero, perde gibi açılan görseller, sabitlenen bölümler. Zengin: aynı efektler daha belirgin, daha çok görselde. Kapalı: giriş ve kaydırma animasyonları kapanır, içerik doğrudan görünür. Ziyaretçi cihazında "hareketi azalt" açıksa efektler her durumda kapalıdır.'],
                ['name' => 'motion_inertia', 'type' => 'toggle', 'label' => 'Yumuşak kaydırma (inertia)', 'default' => '0', 'help' => 'Fare tekerleğiyle kaydırmayı süzülerek yavaşlatır. Yalnızca masaüstünde çalışır; dokunmatik ekranlar ve klavye etkilenmez.'],
            ],
            'Bakım modu' => [
                ['name' => 'maintenance_mode', 'type' => 'toggle', 'label' => 'Bakım / yapım aşamasında modu', 'default' => '0', 'help' => 'Açıkken ziyaretçiler yalnızca "Çok yakında" sayfasını görür. Giriş yapmış yöneticiler siteyi normal görmeye devam eder.'],
                ['name' => 'maintenance_title', 'type' => 'text', 'label' => 'Başlık', 'placeholder' => 'Çok yakında'],
                ['name' => 'maintenance_message', 'type' => 'textarea', 'label' => 'Ziyaretçiye gösterilecek mesaj', 'placeholder' => 'Sitemiz yenileniyor. Kısa süre sonra yeniden buradayız.'],
            ],
            'E-posta (SMTP)' => [
                ['name' => 'smtp_host', 'type' => 'text', 'label' => 'SMTP sunucusu', 'placeholder' => 'smtp.hostinger.com', 'help' => 'Boş bırakılırsa e-postalar sunucunun mail() fonksiyonuyla gönderilir.'],
                ['name' => 'smtp_port', 'type' => 'number', 'label' => 'Port', 'placeholder' => '587', 'min' => 1, 'max' => 65535, 'help' => 'TLS için genelde 587, SSL için 465.'],
                ['name' => 'smtp_secure', 'type' => 'select', 'label' => 'Şifreleme', 'options' => ['tls' => 'TLS (STARTTLS)', 'ssl' => 'SSL', 'none' => 'Yok'], 'default' => 'tls'],
                ['name' => 'smtp_user', 'type' => 'text', 'label' => 'Kullanıcı adı', 'placeholder' => 'info@alanadi.com'],
                ['name' => 'smtp_pass', 'type' => 'password', 'label' => 'Şifre', 'help' => 'Boş bırakırsanız kayıtlı şifre korunur.'],
                ['name' => 'smtp_from', 'type' => 'text', 'label' => 'Gönderen adresi', 'placeholder' => 'info@alanadi.com', 'help' => 'Boşsa kullanıcı adı kullanılır. Çoğu sunucu yalnızca kendi adresinizden gönderime izin verir.'],
            ],
            'KVKK & Çerezler' => [
                ['name' => 'cookie_banner', 'type' => 'toggle', 'label' => 'Çerez onay penceresi', 'default' => '1', 'help' => 'Açıkken Google Analytics / Tag Manager yalnızca ziyaretçi "Kabul et" dedikten sonra çalışır.'],
                ['name' => 'form_consent', 'type' => 'toggle', 'label' => 'Formlarda KVKK onay kutusu', 'default' => '1', 'help' => 'İletişim / randevu formlarında "Aydınlatma metnini okudum" onayı istenir.'],
                ['name' => 'cookie_title', 'type' => 'text', 'label' => 'Pencere başlığı', 'placeholder' => 'Çerezleri kullanıyoruz'],
                ['name' => 'privacy_url', 'type' => 'url', 'label' => 'Aydınlatma metni sayfası', 'placeholder' => '/kvkk-aydinlatma-metni'],
                ['name' => 'cookie_text', 'type' => 'textarea', 'label' => 'Pencere metni', 'wide' => true, 'placeholder' => 'Sitemizin düzgün çalışması için zorunlu çerezler, ziyaretleri anlamamız için ise izniniz olursa analiz çerezleri kullanıyoruz.'],
            ],
            'Blog' => [
                ['name' => 'blog_title', 'type' => 'text', 'label' => 'Blog başlığı', 'placeholder' => 'Blog'],
                ['name' => 'blog_description', 'type' => 'textarea', 'label' => 'Blog açıklaması', 'help' => '/blog sayfasının üstünde ve arama sonuçlarında görünür.'],
                ['name' => 'blog_per_page', 'type' => 'number', 'label' => 'Sayfa başına yazı', 'min' => 1, 'max' => 48, 'placeholder' => '9'],
            ],
            'Randevu' => array_merge([
                ['name' => 'booking_manage', 'type' => 'toggle', 'label' => 'Randevuları yönet (boş saatleri göster, çakışmayı engelle)', 'default' => '1', 'help' => 'Açıkken iletişim bölümündeki randevu/rezervasyon formu yalnızca aşağıdaki gün ve saatlerdeki boş zamanları gösterir; aynı saate fazla randevu alınmaz. Gelen randevular Randevular sayfasında.'],
                ['name' => 'booking_open', 'type' => 'text', 'label' => 'İlk randevu saati', 'placeholder' => '09:00'],
                ['name' => 'booking_close', 'type' => 'text', 'label' => 'Kapanış saati', 'placeholder' => '19:00', 'help' => 'Son randevu, bitişi bu saati geçmeyecek şekilde verilir.'],
                ['name' => 'booking_slot', 'type' => 'select', 'label' => 'Randevu süresi', 'options' => ['15' => '15 dakika', '20' => '20 dakika', '30' => '30 dakika', '45' => '45 dakika', '60' => '1 saat', '90' => '1,5 saat', '120' => '2 saat'], 'default' => '30'],
                ['name' => 'booking_capacity', 'type' => 'number', 'label' => 'Aynı saatte kaç randevu', 'min' => 1, 'max' => 50, 'placeholder' => '1', 'help' => 'Örn. iki terapist varsa 2; restoranda aynı saatte alınabilecek masa sayısı.'],
                ['name' => 'booking_notice', 'type' => 'number', 'label' => 'En az kaç saat önceden', 'min' => 0, 'max' => 168, 'placeholder' => '2'],
                ['name' => 'booking_max_days', 'type' => 'number', 'label' => 'En fazla kaç gün sonrası', 'min' => 1, 'max' => 365, 'placeholder' => '60'],
                ['name' => 'booking_closed_dates', 'type' => 'textarea', 'label' => 'Kapalı günler', 'placeholder' => "2026-12-31\n2027-01-01", 'help' => 'Tatil ve izin günleri; her satıra bir tarih (YYYY-AA-GG).'],
                ['name' => 'booking_auto_confirm', 'type' => 'toggle', 'label' => 'Gelen randevuları otomatik onayla', 'default' => '0'],
            ], array_map(fn($d, $label) => ['name' => 'booking_day_' . $d, 'type' => 'toggle', 'label' => $label . ' açık', 'default' => $d <= 6 ? '1' : '0'],
                range(1, 7), ['Pazartesi', 'Salı', 'Çarşamba', 'Perşembe', 'Cuma', 'Cumartesi', 'Pazar'])),
            'Güncellemeler' => [
                ['name' => 'auto_backup', 'type' => 'toggle', 'label' => 'Günlük otomatik veritabanı yedeği', 'default' => '1', 'help' => 'Günde bir kez, siteye gelen ilk ziyaretten sonra arka planda alınır; son 7 yedek saklanır. Yedekler Güncellemeler sayfasında.'],
                ['name' => 'update_channel', 'type' => 'select', 'label' => 'Güncelleme kanalı', 'options' => ['stable' => 'Kararlı (önerilen)', 'beta' => 'Beta — yeni özellikler önce gelir'], 'default' => 'stable', 'help' => 'Beta sürümler kararlıya geçmeden önce denemek içindir; müşteri sitelerinde Kararlı kalsın.'],
            ],
            'Demo vitrini' => [
                ['name' => 'showcase_visibility', 'type' => 'select', 'label' => 'Demo vitrini (/demolar)', 'options' => ['admin' => 'Yalnızca giriş yapmış yöneticiler', 'public' => 'Herkese açık', 'off' => 'Kapalı'], 'default' => 'admin', 'help' => 'Tüm demoları canlı önizlemeyle listeleyen sayfa. Kendi demo sunucunuzda “Herkese açık” yapın; müşteri sitelerinde kapalı veya yalnızca yönetici kalsın.'],
            ],
            'Sosyal medya' => [
                ['name' => 'social_instagram', 'type' => 'url', 'label' => 'Instagram'],
                ['name' => 'social_facebook', 'type' => 'url', 'label' => 'Facebook'],
                ['name' => 'social_twitter', 'type' => 'url', 'label' => 'X (Twitter)'],
                ['name' => 'social_youtube', 'type' => 'url', 'label' => 'YouTube'],
            ],
        ];
    }

    /** Groups only administrators may see and change. */
    private const ADMIN_SETTINGS = ['Bakım modu', 'E-posta (SMTP)', 'Güncellemeler', 'KVKK & Çerezler', 'Demo vitrini'];
    /** Single fields in shared groups that only administrators may see and change. */
    private const ADMIN_FIELDS = ['notify_email', 'map_embed'];

    /** Settings groups a user may see: editors get neither admin groups nor admin fields. */
    public static function settingsGroupsFor(bool $admin): array
    {
        $groups = self::settingsFields();
        if ($admin) {
            return $groups;
        }
        $groups = array_diff_key($groups, array_flip(self::ADMIN_SETTINGS));
        foreach ($groups as $label => $fields) {
            $groups[$label] = array_values(array_filter($fields, fn($f) => !in_array($f['name'], self::ADMIN_FIELDS, true)));
        }
        return array_filter($groups);
    }

    public static function settingsKvkkPage(): never
    {
        Auth::require(true);
        $id = Privacy::createPage();
        flash('success', 'KVKK aydınlatma metni taslağı oluşturuldu, alt menüye eklendi ve ayarlara bağlandı. Yayından önce metni işletmenize göre kontrol edin.');
        redirect(admin_url('pages/edit/' . $id));
    }

    public static function settings(): never
    {
        $groups = self::settingsGroupsFor(Auth::isAdmin());
        if (is_post()) {
            foreach ($groups as $fields) {
                $types = array_column($fields, 'type', 'name');
                foreach (Fields::sanitizeAll($fields, $_POST['s'] ?? []) as $k => $v) {
                    if ($types[$k] === 'password' && $v === '') {
                        continue; // empty password field = keep the stored one
                    }
                    if ($k === 'smtp_from' && $v !== '' && !filter_var($v, FILTER_VALIDATE_EMAIL)) {
                        flash('error', 'Gönderen adresi geçerli bir e-posta adresi olmalı.');
                        continue;
                    }
                    if ($k === 'map_embed' && $v !== '' && !valid_map_embed($v)) {
                        flash('error', 'Harita adresi yalnızca Google Haritalar yerleştirme adresi olabilir.');
                        continue;
                    }
                    Settings::set($k, $v);
                }
            }
            flash('success', 'Ayarlar kaydedildi.');
            redirect(admin_url('settings'));
        }
        self::view('settings', ['groups' => $groups, 'values' => Settings::all()], 'Ayarlar');
    }

    public static function settingsTestMail(): never
    {
        Auth::require(true);
        $to = trim((string)($_POST['to'] ?? '')) ?: (string)Auth::user()['email'];
        $via = Mailer::smtpEnabled() ? 'SMTP (' . setting('smtp_host') . ')' : 'PHP mail()';
        $ok = Mailer::send(
            $to,
            'Test e-postası — ' . setting('site_title'),
            "Bu bir test e-postasıdır.\n\nE-posta ayarlarınız çalışıyor. Gönderim yöntemi: $via\nGönderen site: " . full_url('') . "\nTarih: " . date('d.m.Y H:i')
        );
        $ok ? flash('success', "Test e-postası $to adresine gönderildi ($via).")
            : flash('error', 'Test e-postası gönderilemedi: ' . Mailer::$lastError);
        redirect(admin_url('settings') . '#e-posta-smtp');
    }

    /* ---------- SEO ---------- */

    /** Page row built from the editor form (shared by save and live SEO analysis). Includes the SEO score. */
    private static function pageRowFromPost(array $schemas, int $id): array
    {
        $title = mb_substr(trim(strip_tags((string)($_POST['title'] ?? ''))), 0, 200);
        $sections = [];
        $seen = [];
        $posted = array_values(array_filter((array)($_POST['sections'] ?? []), fn($sec) => is_array($sec) && isset($schemas[(string)($sec['type'] ?? '')])));
        // legacy sections (no uid yet) take their demo section's uid before any random one is given
        $posted = DemoSync::adoptUids(Theme::active(), slugify((string)($_POST['slug'] ?? '') ?: $title), $posted);
        foreach ($posted as $sec) {
            $type = (string)$sec['type'];
            // keep the section's uid; a duplicated card arrives with its original's uid and gets a new one
            $uid = valid_section_uid($sec['uid'] ?? null) && !isset($seen[$sec['uid']]) ? $sec['uid'] : section_uid();
            $seen[$uid] = true;
            $sections[] = [
                'uid' => $uid,
                'type' => $type,
                'hidden' => !empty($sec['hidden']),
                'data' => Fields::sanitizeAll(self::sectionFields($schemas[$type]), $sec['data'] ?? []),
            ];
        }
        $seo = array_filter(Fields::sanitizeAll(self::seoFields(false), $_POST['seo'] ?? []), fn($v) => $v !== '' && $v !== '0');
        $row = [
            'title' => $title, 'slug' => slugify((string)($_POST['slug'] ?? '') ?: $title),
            'status' => ($_POST['status'] ?? '') === 'draft' ? 'draft' : 'published',
            'is_home' => !empty($_POST['is_home']) ? 1 : 0,
            'sections' => json_encode($sections, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'meta_title' => mb_substr(trim(strip_tags((string)($_POST['meta_title'] ?? ''))), 0, 200) ?: null,
            'meta_description' => mb_substr(trim(strip_tags((string)($_POST['meta_description'] ?? ''))), 0, 300) ?: null,
            'updated_at' => date('Y-m-d H:i:s'),
        ];
        $row['seo'] = json_encode($seo, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $analysis = SeoAnalyzer::analyze(SeoAnalyzer::pageContext($row), (string)($seo['focus'] ?? ''), 'page:' . $id);
        if (!empty($seo['focus'])) {
            $seo['score'] = $analysis['score'];
        }
        $row['seo'] = json_encode($seo, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        self::$lastAnalysis = $analysis;
        return $row;
    }

    private static function itemRowFromPost(array $coll, int $id): array
    {
        $title = mb_substr(trim(strip_tags((string)($_POST['title'] ?? ''))), 0, 200);
        $data = Fields::sanitizeAll($coll['fields'] ?? [], $_POST['data'] ?? []);
        $seo = array_filter(Fields::sanitizeAll(self::seoFields(true), $_POST['seo'] ?? []), fn($v) => $v !== '' && $v !== '0');
        $row = [
            'title' => $title, 'slug' => slugify((string)($_POST['slug'] ?? '') ?: $title),
            'status' => ($_POST['status'] ?? '') === 'draft' ? 'draft' : 'published',
            'data' => json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'seo' => json_encode($seo, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'updated_at' => date('Y-m-d H:i:s'),
        ];
        $analysis = SeoAnalyzer::analyze(SeoAnalyzer::itemContext($row, $coll), (string)($seo['focus'] ?? ''), 'item:' . $id);
        if (!empty($seo['focus'])) {
            $seo['score'] = $analysis['score'];
        }
        $row['seo'] = json_encode($seo, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        self::$lastAnalysis = $analysis;
        return $row;
    }

    private static ?array $lastAnalysis = null;

    /** Live analysis for the editor sidebar: same form fields as save, nothing is written. */
    public static function seoAnalyze(): never
    {
        $type = (string)($_POST['_kind'] ?? 'page');
        $id = (int)($_POST['_id'] ?? 0);
        if ($type === 'item') {
            $coll = self::coll((string)($_POST['_collection'] ?? ''));
            $row = self::itemRowFromPost($coll, $id);
            $ctx = SeoAnalyzer::itemContext($row, $coll);
            $path = ($coll['slug'] ?? $coll['key']) . '/' . $row['slug'];
        } else {
            $row = self::pageRowFromPost(Theme::sectionSchemas(), $id);
            $ctx = SeoAnalyzer::pageContext($row);
            $path = $row['is_home'] ? '' : $row['slug'];
        }
        $a = self::$lastAnalysis;
        $seo = Seo::pageSeo($ctx);
        $img = Seo::image($ctx);
        json_out([
            'score' => $a['score'], 'focus' => $a['focus'], 'words' => $a['words'], 'hasFocus' => $a['focus'] !== '',
            'groups' => SeoAnalyzer::GROUPS, 'checks' => $a['checks'],
            'serp' => ['title' => Seo::title($ctx), 'url' => preg_replace('#^https?://#', '', full_url($path)), 'desc' => Seo::description($ctx)],
            'og' => ['title' => $seo['og_title'] ?? Seo::title($ctx), 'desc' => $seo['og_description'] ?? Seo::description($ctx), 'image' => $img ? Seo::absolute($img) : '', 'host' => (string)($_SERVER['HTTP_HOST'] ?? '')],
        ]);
    }


    /** Per page/item SEO fields (stored in the seo JSON column). Pages keep title/description in their own columns. */
    public static function seoFields(bool $withMeta): array
    {
        $f = [['name' => 'focus', 'type' => 'text', 'label' => 'Odak anahtar kelime', 'placeholder' => 'örn. kadıköy çiçekçi', 'help' => 'Bu sayfanın Google\'da çıkmasını istediğiniz arama.']];
        if ($withMeta) {
            $f[] = ['name' => 'title', 'type' => 'text', 'label' => 'SEO başlığı', 'help' => 'Boşsa başlık şablonu kullanılır. Değişkenler: %title% %site% %sep%'];
            $f[] = ['name' => 'description', 'type' => 'textarea', 'label' => 'Meta açıklama', 'rows' => 3, 'help' => '150–160 karakter idealdir. Boşsa kısa açıklamadan üretilir.'];
        }
        return array_merge($f, [
            ['name' => 'noindex', 'type' => 'toggle', 'label' => 'Arama motorlarında gösterme (noindex)'],
            ['name' => 'nofollow', 'type' => 'toggle', 'label' => 'Bağlantıları takip ettirme (nofollow)'],
            ['name' => 'canonical', 'type' => 'url', 'label' => 'Canonical adres', 'placeholder' => 'https://… (boş = bu sayfa)'],
            ['name' => 'og_title', 'type' => 'text', 'label' => 'Sosyal medya başlığı', 'placeholder' => 'Boş = SEO başlığı'],
            ['name' => 'og_description', 'type' => 'textarea', 'label' => 'Sosyal medya açıklaması', 'rows' => 2],
            ['name' => 'og_image', 'type' => 'image', 'label' => 'Paylaşım görseli', 'help' => '1200×630 önerilir. Boşsa sayfadaki ilk görsel kullanılır.'],
        ]);
    }

    public static function seoSettingsFields(): array
    {
        $sepOpts = Seo::SEPARATORS;
        return [
            'Genel' => [
                ['name' => 'seo_noindex_site', 'type' => 'toggle', 'label' => 'Siteyi arama motorlarından gizle', 'help' => 'Yapım aşamasındaki siteler için. Açıkken tüm sayfalar noindex olur ve robots.txt her şeyi engeller.'],
                ['name' => 'seo_sep', 'type' => 'select', 'label' => 'Başlık ayracı', 'options' => $sepOpts, 'default' => '—'],
                ['name' => 'seo_title_home', 'type' => 'text', 'label' => 'Ana sayfa başlık şablonu', 'placeholder' => Seo::DEFAULT_TITLES['seo_title_home'], 'wide' => true],
                ['name' => 'seo_title_page', 'type' => 'text', 'label' => 'Sayfa başlık şablonu', 'placeholder' => Seo::DEFAULT_TITLES['seo_title_page'], 'wide' => true],
                ['name' => 'seo_title_item', 'type' => 'text', 'label' => 'Ürün / hizmet başlık şablonu', 'placeholder' => Seo::DEFAULT_TITLES['seo_title_item'], 'wide' => true, 'help' => 'Değişkenler: %title% %site% %tagline% %sep% %collection% %category%'],
                ['name' => 'meta_description', 'type' => 'textarea', 'label' => 'Varsayılan meta açıklama', 'help' => 'Açıklaması olmayan sayfalarda kullanılır.'],
                ['name' => 'seo_default_image', 'type' => 'image', 'label' => 'Varsayılan paylaşım görseli', 'help' => '1200×630 önerilir.'],
            ],
            'İşletme & Schema' => [
                ['name' => 'biz_type', 'type' => 'select', 'label' => 'İşletme türü', 'options' => Seo::BUSINESS_TYPES, 'default' => '', 'help' => 'Google zengin sonuçları için. Telefon, adres ve sosyal hesaplar Ayarlar\'dan gelir.'],
                ['name' => 'biz_price_range', 'type' => 'select', 'label' => 'Fiyat aralığı', 'options' => ['' => 'Belirtme', '₺' => '₺ (uygun)', '₺₺' => '₺₺', '₺₺₺' => '₺₺₺', '₺₺₺₺' => '₺₺₺₺ (lüks)']],
                ['name' => 'biz_city', 'type' => 'text', 'label' => 'İl', 'placeholder' => 'İstanbul'],
                ['name' => 'biz_district', 'type' => 'text', 'label' => 'İlçe', 'placeholder' => 'Kadıköy'],
                ['name' => 'biz_postal', 'type' => 'text', 'label' => 'Posta kodu'],
                ['name' => 'biz_lat', 'type' => 'text', 'label' => 'Enlem', 'placeholder' => '40.9819', 'help' => 'Google Haritalar\'da konuma sağ tıklayıp koordinatı kopyalayın.'],
                ['name' => 'biz_lng', 'type' => 'text', 'label' => 'Boylam', 'placeholder' => '29.0576'],
                ['name' => 'biz_hours', 'type' => 'repeater', 'label' => 'Açılış saatleri (yapılandırılmış)', 'item_label' => 'Saat aralığı', 'fields' => [
                    ['name' => 'days', 'type' => 'select', 'label' => 'Günler', 'options' => Seo::dayOptions(), 'default' => 'Mo-Fr'],
                    ['name' => 'opens', 'type' => 'text', 'label' => 'Açılış', 'placeholder' => '09:00'],
                    ['name' => 'closes', 'type' => 'text', 'label' => 'Kapanış', 'placeholder' => '18:00'],
                ]],
            ],
            'Doğrulama & Analiz' => [
                ['name' => 'verify_google', 'type' => 'text', 'label' => 'Google Search Console doğrulama kodu', 'help' => 'Meta etiketinin tamamını ya da sadece content değerini yapıştırabilirsiniz.', 'wide' => true],
                ['name' => 'verify_bing', 'type' => 'text', 'label' => 'Bing Webmaster doğrulama kodu', 'wide' => true],
                ['name' => 'verify_yandex', 'type' => 'text', 'label' => 'Yandex Webmaster doğrulama kodu', 'wide' => true],
                ['name' => 'ga4_id', 'type' => 'text', 'label' => 'Google Analytics 4 ölçüm kimliği', 'placeholder' => 'G-XXXXXXXXXX'],
                ['name' => 'gtm_id', 'type' => 'text', 'label' => 'Google Tag Manager kimliği', 'placeholder' => 'GTM-XXXXXXX', 'help' => 'Giriş yapmış yöneticiler ölçülmez.'],
            ],
            'Sitemap & Robots' => [
                ['name' => 'indexnow_enabled', 'type' => 'toggle', 'label' => 'IndexNow ile anında bildir', 'help' => 'Sayfa veya ürün kaydedildiğinde Bing, Yandex ve diğer IndexNow destekli arama motorlarına bildirim gönderilir.'],
                ['name' => 'llms_enabled', 'type' => 'toggle', 'label' => 'llms.txt yayınla', 'default' => '1', 'help' => 'Yapay zekâ asistanlarına (ChatGPT, Perplexity…) sitenin düz metin özeti.'],
                ['name' => 'robots_custom', 'type' => 'textarea', 'label' => 'robots.txt ek kuralları', 'rows' => 5, 'wide' => true, 'help' => 'Varsayılan kuralların altına eklenir. Örn: Disallow: /ozel-sayfa'],
            ],
        ];
    }

    public static function seo(): never
    {
        Auth::require(true);
        $groups = self::seoSettingsFields();
        if (is_post()) {
            $in = $_POST['s'] ?? [];
            // verification: accept the whole <meta ... content="..."> tag
            foreach (['verify_google', 'verify_bing', 'verify_yandex'] as $k) {
                $raw = (string)($in[$k] ?? '');
                if (preg_match('/content\s*=\s*["\']([^"\']+)["\']/i', $raw, $m)) {
                    $in[$k] = $m[1];
                }
            }
            foreach (['ga4_id', 'gtm_id'] as $k) {
                $in[$k] = strtoupper(trim((string)($in[$k] ?? '')));
            }
            foreach ($groups as $fields) {
                foreach (Fields::sanitizeAll($fields, $in) as $k => $v) {
                    Settings::set($k, $v);
                }
            }
            if (Settings::get('indexnow_enabled') === '1' && !Settings::get('indexnow_key')) {
                Settings::set('indexnow_key', bin2hex(random_bytes(16)));
            }
            flash('success', 'SEO ayarları kaydedildi.');
            redirect(admin_url('seo') . '#' . slugify((string)($_POST['_tab'] ?? 'genel')));
        }
        $redirects = DB::all('SELECT * FROM {redirects} ORDER BY id DESC LIMIT 500');
        $notFound = DB::all('SELECT * FROM {not_found} ORDER BY hits DESC, last_seen DESC LIMIT 300');
        self::view('seo', ['groups' => $groups, 'values' => Settings::all(), 'redirects' => $redirects, 'notFound' => $notFound, 'audit' => SeoAudit::run()], 'SEO');
    }

    public static function seoRedirectSave(): never
    {
        Auth::require(true);
        try {
            Redirects::save((string)($_POST['source'] ?? ''), (string)($_POST['target'] ?? ''), (int)($_POST['code'] ?? 301), (int)($_POST['id'] ?? 0) ?: null);
            flash('success', 'Yönlendirme kaydedildi.');
        } catch (Throwable $ex) {
            flash('error', $ex->getMessage());
        }
        redirect(admin_url('seo') . '#yonlendirmeler');
    }

    public static function seoRedirectDelete(int $id): never
    {
        Auth::require(true);
        DB::delete('redirects', ['id' => $id]);
        flash('success', 'Yönlendirme silindi.');
        redirect(admin_url('seo') . '#yonlendirmeler');
    }

    public static function seoNotFoundClear(int $id = 0): never
    {
        Auth::require(true);
        $id ? DB::delete('not_found', ['id' => $id]) : DB::query('DELETE FROM {not_found}');
        flash('success', $id ? 'Kayıt silindi.' : '404 kayıtları temizlendi.');
        redirect(admin_url('seo') . '#404-kayitlari');
    }

    /* ---------- users ---------- */

    public static function users(): never
    {
        Auth::require(true);
        $rows = DB::all('SELECT id, name, email, role, last_login, created_at FROM {users} ORDER BY id');
        self::view('users', compact('rows'), 'Kullanıcılar');
    }

    public static function userEdit(int $id, bool $self = false): never
    {
        if (!$self) {
            Auth::require(true);
        }
        $u = $id ? DB::one('SELECT id, name, email, role FROM {users} WHERE id = ?', [$id]) : null;
        if ($id && !$u) {
            self::notFound();
        }
        $errors = [];
        if (is_post()) {
            $name = mb_substr(trim(strip_tags((string)($_POST['name'] ?? ''))), 0, 120);
            $email = mb_strtolower(trim((string)($_POST['email'] ?? '')));
            $pass = (string)($_POST['password'] ?? '');
            $role = $self ? ($u['role'] ?? 'editor') : (($_POST['role'] ?? '') === 'admin' ? 'admin' : 'editor');
            if ($name === '') {
                $errors[] = 'Ad zorunludur.';
            }
            if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $errors[] = 'Geçerli bir e-posta girin.';
            } elseif (DB::value('SELECT id FROM {users} WHERE email = ? AND id <> ?', [$email, $id])) {
                $errors[] = 'Bu e-posta kullanılıyor.';
            }
            if ((!$id || $pass !== '') && (strlen($pass) < 10 || !preg_match('/[A-Za-z]/', $pass) || !preg_match('/[0-9]/', $pass))) {
                $errors[] = 'Şifre en az 10 karakter olmalı, harf ve rakam içermelidir.';
            }
            if ($self && ($pass !== '' || $email !== ($u['email'] ?? '')) && !password_verify((string)($_POST['current_password'] ?? ''), (string)DB::value('SELECT password FROM {users} WHERE id = ?', [$id]))) {
                $errors[] = 'Mevcut şifre hatalı.';
            }
            if ($id && $role !== 'admin' && ($u['role'] ?? '') === 'admin' && (int)DB::value('SELECT COUNT(*) FROM {users} WHERE role = "admin"') <= 1) {
                $errors[] = 'Son yönetici hesabının rolü değiştirilemez.';
            }
            if (!$errors) {
                $row = ['name' => $name, 'email' => $email, 'role' => $role];
                if ($pass !== '') {
                    $row['password'] = password_hash($pass, PASSWORD_DEFAULT);
                }
                if ($id) {
                    DB::update('users', $row, ['id' => $id]);
                    if ($self && isset($row['password'])) {
                        $_SESSION['pw'] = Auth::passwordMark($row['password']); // stay signed in here; other sessions end
                    }
                } else {
                    $row['created_at'] = date('Y-m-d H:i:s');
                    $id = DB::insert('users', $row);
                }
                flash('success', 'Kullanıcı kaydedildi.');
                redirect($self ? admin_url('profile') : admin_url('users'));
            }
            $u = ['id' => $id, 'name' => $name, 'email' => $email, 'role' => $role];
        }
        $u ??= ['id' => 0, 'name' => '', 'email' => '', 'role' => 'editor'];
        self::view('user_edit', compact('u', 'errors', 'self'), $self ? 'Profilim' : ($id ? 'Kullanıcıyı düzenle' : 'Yeni kullanıcı'));
    }

    public static function userDelete(int $id): never
    {
        Auth::require(true);
        if ($id === (int)Auth::user()['id']) {
            flash('error', 'Kendi hesabınızı silemezsiniz.');
        } else {
            DB::delete('users', ['id' => $id]);
            flash('success', 'Kullanıcı silindi.');
        }
        redirect(admin_url('users'));
    }
}
