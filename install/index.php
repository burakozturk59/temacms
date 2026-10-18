<?php
declare(strict_types=1);

require dirname(__DIR__) . '/core/bootstrap.php';

$justFinished = (int)($_GET['step'] ?? 0) === 5 && !empty($_SESSION['install']['log']);
// an existing config.php also counts as installed (a half-finished install must not be re-run by a stranger)
if ((INSTALLED || is_file(CONFIG_FILE)) && !$justFinished) {
    http_response_code(403);
    exit('<!doctype html><meta charset="utf-8"><title>Kurulu</title><body style="font-family:system-ui;padding:40px">'
        . '<h2>Sistem zaten kurulu.</h2><p>Yeniden kurmak için <code>storage/installed.lock</code> ve <code>config.php</code> dosyalarını sunucudan silin. Kurulum yarıda kaldıysa da aynı şekilde <code>config.php</code> dosyasını silip baştan başlayın.</p>'
        . '<p><a href="' . e(url('')) . '">Siteye git</a></p></body>');
}

$step = (int)($_GET['step'] ?? 1);
$S = &$_SESSION['install'];
$S ??= [];
// coming from the demo showcase: preselect that demo
if (isset($_GET['theme']) && Theme::exists((string)$_GET['theme'])) {
    $S['theme'] = (string)$_GET['theme'];
}
$error = '';

/* ---------- Step handlers ---------- */
if (is_post()) {
    csrf_check();
    try {
        if ($step === 2) {
            $db = [
                'host' => trim((string)$_POST['host']) ?: 'localhost',
                'port' => (int)($_POST['port'] ?: 3306),
                'name' => trim((string)$_POST['name']),
                'user' => trim((string)$_POST['user']),
                'pass' => (string)$_POST['pass'],
                'prefix' => preg_replace('/[^a-z0-9_]/', '', strtolower((string)$_POST['prefix'])) ?: 'tp_',
            ];
            if (!preg_match('/^[A-Za-z0-9_\-]+$/', $db['name'])) {
                throw new RuntimeException('Veritabanı adı geçersiz.');
            }
            if (!preg_match('/^[A-Za-z0-9.\-]{1,253}$/', $db['host']) || $db['port'] < 1 || $db['port'] > 65535) {
                throw new RuntimeException('Sunucu adı veya port geçersiz (ör. localhost, 3306).');
            }
            $pdo = new PDO("mysql:host={$db['host']};port={$db['port']};charset=utf8mb4", $db['user'], $db['pass'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
            $pdo->exec("CREATE DATABASE IF NOT EXISTS `{$db['name']}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
            $S['db'] = $db;
            redirect('?step=3');
        }
        if ($step === 3) {
            $theme = (string)($_POST['theme'] ?? '');
            if (!Theme::exists($theme)) {
                throw new RuntimeException('Lütfen bir demo seçin.');
            }
            $S['theme'] = $theme;
            redirect('?step=4');
        }
        if ($step === 4) {
            if (empty($S['db']) || empty($S['theme'])) {
                redirect('?step=1');
            }
            $site = trim((string)$_POST['site_title']);
            $name = trim((string)$_POST['admin_name']);
            $email = mb_strtolower(trim((string)$_POST['admin_email']));
            $pass = (string)$_POST['admin_pass'];
            $adminPath = slugify((string)($_POST['admin_path'] ?? 'yonetim'));
            if ($site === '' || $name === '') {
                throw new RuntimeException('Site adı ve yönetici adı zorunludur.');
            }
            if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                throw new RuntimeException('Geçerli bir e-posta adresi girin.');
            }
            if (strlen($pass) < 10 || !preg_match('/[A-Za-z]/', $pass) || !preg_match('/[0-9]/', $pass)) {
                throw new RuntimeException('Şifre en az 10 karakter olmalı, harf ve rakam içermelidir.');
            }
            if (in_array($adminPath, ['install', 'uploads', 'themes', 'core', 'storage', 'form'], true)) {
                throw new RuntimeException('Bu yönetim adresi kullanılamaz.');
            }
            $S['site'] = ['title' => $site, 'name' => $name, 'email' => $email, 'admin_path' => $adminPath, 'download' => !empty($_POST['download_images'])];

            // --- Run installation ---
            $db = $S['db'];
            $pdo = DB::connect($db);
            Schema::install($pdo, $db['prefix']);

            DB::query('DELETE FROM {users} WHERE email = ?', [$email]);
            DB::insert('users', [
                'name' => $name, 'email' => $email, 'password' => password_hash($pass, PASSWORD_DEFAULT),
                'role' => 'admin', 'created_at' => date('Y-m-d H:i:s'),
            ]);

            $imp = new Importer($S['theme'], $S['site']['download']);
            $imp->run(true, ['site_title' => $site]);
            Settings::set('notify_email', $email);

            // config.php is written last: if the import fails the installer can simply be run again
            $config = [
                'db' => $db,
                'admin_path' => $adminPath,
                'app_key' => bin2hex(random_bytes(32)),
                'debug' => false,
                'installed_at' => date('c'),
            ];
            $php = "<?php\n// TemaCMS yapılandırma dosyası — bu dosyayı paylaşmayın.\nreturn " . var_export($config, true) . ";\n";
            if (file_put_contents(CONFIG_FILE, $php) === false) {
                throw new RuntimeException('config.php yazılamadı. Ana klasöre yazma izni verin.');
            }
            @chmod(CONFIG_FILE, 0640);

            file_put_contents(STORAGE . '/installed.lock', date('c'));
            // the files this install shipped with, so the first update can also remove files a release dropped
            file_put_contents(STORAGE . '/installed-files.json', json_encode(Release::installedList(ROOT), JSON_UNESCAPED_SLASHES));
            $S['log'] = $imp->log;
            redirect('?step=5');
        }
    } catch (Throwable $ex) {
        // PDO messages can describe internal hosts: show only the error code to the browser
        $error = $ex instanceof PDOException ? 'Veritabanına bağlanılamadı (kod ' . $ex->getCode() . '). Sunucu, kullanıcı adı ve şifreyi kontrol edin.' : $ex->getMessage();
    }
}

/* ---------- Requirements ---------- */
$checks = [
    ['PHP 8.1 veya üstü', version_compare(PHP_VERSION, '8.1.0', '>='), PHP_VERSION],
    ['PDO MySQL eklentisi', extension_loaded('pdo_mysql'), ''],
    ['mbstring eklentisi', extension_loaded('mbstring'), ''],
    ['fileinfo eklentisi', extension_loaded('fileinfo'), ''],
    ['GD eklentisi (görsel)', extension_loaded('gd'), 'önerilir'],
    ['Ana klasör yazılabilir (config.php)', is_writable(ROOT), ''],
    ['uploads/ yazılabilir', is_writable(UPLOADS), ''],
    ['storage/ yazılabilir', is_writable(STORAGE), ''],
    ['themes/ yazılabilir (demo dışa aktarma)', is_writable(THEMES), 'önerilir'],
];
$reqOk = array_reduce($checks, fn($c, $x) => $c && ($x[1] || $x[2] === 'önerilir'), true);

$themes = Theme::all();
$steps = [1 => 'Gereksinimler', 2 => 'Veritabanı', 3 => 'Demo seçimi', 4 => 'Site & yönetici', 5 => 'Tamamlandı'];
if ($step === 5 && empty($S['log'])) {
    $step = 1;
}
?><!doctype html>
<html lang="tr">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="robots" content="noindex">
<title>Kurulum — TemaCMS</title>
<link rel="stylesheet" href="<?= e(url('admin/assets/admin.css')) ?>">
</head>
<body class="install">
<div class="install-wrap">
  <div class="install-brand"><span class="logo-mark">T</span> TemaCMS <small>Kurulum</small></div>
  <ol class="install-steps">
    <?php foreach ($steps as $n => $label): ?>
      <li class="<?= $n === $step ? 'active' : ($n < $step ? 'done' : '') ?>"><span><?= $n ?></span><?= e($label) ?></li>
    <?php endforeach; ?>
  </ol>

  <div class="card install-card">
  <?php if ($error): ?><div class="alert alert-error"><?= e($error) ?></div><?php endif; ?>

  <?php if ($step === 1): ?>
    <h1>Hoş geldiniz</h1>
    <p class="muted">Kuruluma başlamadan önce sunucunuzun gereksinimleri karşıladığını kontrol ediyoruz.</p>
    <table class="table">
      <?php foreach ($checks as [$label, $ok, $note]): ?>
        <tr><td><?= e($label) ?> <?php if ($note): ?><small class="muted">(<?= e($note) ?>)</small><?php endif; ?></td>
            <td class="right"><?= $ok ? '<span class="badge badge-ok">Uygun</span>' : '<span class="badge badge-bad">Eksik</span>' ?></td></tr>
      <?php endforeach; ?>
    </table>
    <div class="actions">
      <?php if ($reqOk): ?><a class="btn btn-primary" href="?step=2">Devam et →</a>
      <?php else: ?><p class="alert alert-error">Eksik gereksinimleri tamamlayıp sayfayı yenileyin.</p><?php endif; ?>
    </div>

  <?php elseif ($step === 2): $d = $S['db'] ?? []; ?>
    <h1>Veritabanı bağlantısı</h1>
    <p class="muted">Veritabanı yoksa otomatik oluşturulmaya çalışılır.</p>
    <form method="post" class="fields-grid">
      <?= csrf_field() ?>
      <div class="field"><label for="i-host">Sunucu</label><input id="i-host" name="host" value="<?= e($d['host'] ?? 'localhost') ?>" required></div>
      <div class="field"><label for="i-port">Port</label><input id="i-port" name="port" type="number" value="<?= e($d['port'] ?? 3306) ?>"></div>
      <div class="field"><label for="i-name">Veritabanı adı</label><input id="i-name" name="name" value="<?= e($d['name'] ?? 'temacms') ?>" required></div>
      <div class="field"><label for="i-prefix">Tablo öneki</label><input id="i-prefix" name="prefix" value="<?= e($d['prefix'] ?? 'tp_') ?>"></div>
      <div class="field"><label for="i-user">Kullanıcı adı</label><input id="i-user" name="user" value="<?= e($d['user'] ?? 'root') ?>" required autocomplete="off"></div>
      <div class="field"><label for="i-pass">Şifre</label><input id="i-pass" name="pass" type="password" autocomplete="new-password"></div>
      <div class="actions field-wide"><a class="btn btn-ghost" href="?step=1">← Geri</a><button class="btn btn-primary">Bağlan ve devam et →</button></div>
    </form>

  <?php elseif ($step === 3): ?>
    <h1>Bir demo seçin</h1>
    <p class="muted">Seçtiğiniz demonun tasarımı, sayfaları ve örnek içerikleri kurulur. Hepsini daha sonra panelden düzenleyebilirsiniz. <a href="<?= e(url('demolar')) ?>" target="_blank">Tüm demoları vitrinde gör ↗</a></p>
    <?php if (!$themes): ?><div class="alert alert-error">themes/ klasöründe hiç demo bulunamadı.</div><?php endif; ?>
    <form method="post">
      <?= csrf_field() ?>
      <div class="demo-grid">
        <?php foreach ($themes as $t): $prev = Theme::previewUrl($t['slug']); $c = $t['options']['colors'] ?? []; ?>
          <label class="demo-card">
            <input type="radio" name="theme" value="<?= e($t['slug']) ?>" <?= ($S['theme'] ?? '') === $t['slug'] ? 'checked' : '' ?> required>
            <div class="demo-thumb" style="--p:<?= e($c['primary'] ?? '#333') ?>;--s:<?= e($c['secondary'] ?? '#999') ?>;--b:<?= e($c['bg'] ?? '#fff') ?>">
              <?php if ($prev): ?><img src="<?= e($prev) ?>" alt="" loading="lazy"><?php else: ?><span><?= e($t['name']) ?></span><?php endif; ?>
            </div>
            <div class="demo-info">
              <strong><?= e($t['name']) ?></strong>
              <small><?= e($t['category']) ?> · v<?= e($t['version']) ?></small>
              <p><?= e($t['description']) ?></p>
              <a class="demo-preview-link" href="<?= e(url('demolar/' . $t['slug'])) ?>" target="_blank" rel="noopener">Canlı önizle ↗</a>
            </div>
          </label>
        <?php endforeach; ?>
      </div>
      <div class="actions"><a class="btn btn-ghost" href="?step=2">← Geri</a><button class="btn btn-primary">Bu demoyla devam et →</button></div>
    </form>

  <?php elseif ($step === 4): $th = Theme::exists($S['theme'] ?? '') ? Theme::meta($S['theme']) : null; ?>
    <h1>Site ve yönetici bilgileri</h1>
    <?php if ($th): ?><p class="muted">Seçilen demo: <strong><?= e($th['name']) ?></strong> (<a href="?step=3">değiştir</a>)</p><?php endif; ?>
    <form method="post" class="fields-grid">
      <?= csrf_field() ?>
      <div class="field field-wide"><label for="i-site_title">Site adı</label><input id="i-site_title" name="site_title" value="<?= e($_POST['site_title'] ?? '') ?>" required placeholder="Örn. Gül Bahçesi Çiçekçilik"></div>
      <div class="field"><label for="i-admin_name">Yönetici adı</label><input id="i-admin_name" name="admin_name" value="<?= e($_POST['admin_name'] ?? '') ?>" required></div>
      <div class="field"><label for="i-admin_email">E-posta</label><input id="i-admin_email" name="admin_email" type="email" value="<?= e($_POST['admin_email'] ?? '') ?>" required></div>
      <div class="field"><label for="i-admin_pass">Şifre</label><input id="i-admin_pass" name="admin_pass" type="password" minlength="10" required autocomplete="new-password"><small class="help">En az 10 karakter, harf ve rakam.</small></div>
      <div class="field"><label for="i-admin_path">Yönetim paneli adresi</label><div class="input-prefix"><span>/</span><input id="i-admin_path" name="admin_path" value="<?= e($_POST['admin_path'] ?? 'yonetim') ?>" pattern="[a-z0-9\-]+"></div><small class="help">Tahmin edilmesi zor bir adres botlara karşı ek koruma sağlar.</small></div>
      <div class="field field-wide"><label class="check"><input type="checkbox" name="download_images" value="1" checked> Demo görsellerini medya kütüphanesine indir <small class="muted">(internet bağlantısı gerekir, birkaç saniye sürebilir)</small></label></div>
      <div class="actions field-wide"><a class="btn btn-ghost" href="?step=3">← Geri</a><button class="btn btn-primary" data-loading="Kuruluyor…">Kurulumu başlat</button></div>
    </form>

  <?php elseif ($step === 5): $ap = $S['site']['admin_path'] ?? 'yonetim'; ?>
    <div class="success-mark">✓</div>
    <h1 class="center">Kurulum tamamlandı</h1>
    <ul class="install-log">
      <?php foreach ($S['log'] ?? [] as $l): ?><li><?= e($l) ?></li><?php endforeach; ?>
    </ul>
    <p class="center muted">Yönetim paneli adresiniz: <code><?= e(full_url($ap)) ?></code> — bu adresi not edin.</p>
    <div class="actions center">
      <a class="btn btn-ghost" href="<?= e(url('')) ?>" target="_blank">Siteyi görüntüle</a>
      <a class="btn btn-primary" href="<?= e(url($ap . '/login')) ?>">Yönetim paneline git →</a>
    </div>
    <?php unset($_SESSION['install']); ?>
  <?php endif; ?>
  </div>
  <p class="install-foot">TemaCMS v<?= APP_VERSION ?></p>
</div>
<script>document.querySelectorAll('[data-loading]').forEach(b=>b.closest('form').addEventListener('submit',()=>{b.disabled=true;b.textContent=b.dataset.loading}))</script>
</body>
</html>
