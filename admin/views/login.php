<?php /** @var string $error */ ?><!doctype html>
<html lang="tr">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="robots" content="noindex,nofollow">
<title>Giriş — <?= e(setting('site_title', 'TemaCMS')) ?></title>
<link rel="stylesheet" href="<?= e(url('admin/assets/admin.css')) ?>?v=<?= APP_VERSION ?>">
</head>
<body class="login">
  <form class="card login-card" method="post" action="<?= e(admin_url('login')) ?>">
    <div class="install-brand"><span class="logo-mark">T</span> <?= e(setting('site_title', 'TemaCMS')) ?></div>
    <h1>Yönetim paneli</h1>
    <?php if ($error): ?><div class="alert alert-error"><?= e($error) ?></div><?php endif; ?>
    <?= csrf_field() ?>
    <div class="field"><label for="email">E-posta</label><input id="email" name="email" type="email" required autofocus autocomplete="username" value="<?= e($_POST['email'] ?? '') ?>"></div>
    <div class="field"><label for="password">Şifre</label><input id="password" name="password" type="password" required autocomplete="current-password"></div>
    <button class="btn btn-primary btn-block">Giriş yap</button>
    <a class="back-link" href="<?= e(url('')) ?>">← Siteye dön</a>
  </form>
</body>
</html>
