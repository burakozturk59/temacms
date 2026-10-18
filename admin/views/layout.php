<?php
/** @var string $content @var string $title @var string $view */
$user = Auth::user();
$unread = (int)DB::value('SELECT COUNT(*) FROM {messages} WHERE is_read = 0');
$req = trim(substr(parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH) ?: '', strlen(base_path() . '/' . ADMIN_PATH)), '/');
$active = fn(string $p) => ($p === '' ? $req === '' : ($req === $p || str_starts_with($req, $p . '/'))) ? ' class="active"' : '';
$theme = Theme::meta();
?><!doctype html>
<html lang="tr">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="robots" content="noindex,nofollow">
<meta name="csrf" content="<?= e(csrf_token()) ?>">
<title><?= e($title) ?> — <?= e(setting('site_title', 'TemaCMS')) ?></title>
<link rel="stylesheet" href="<?= e(url('admin/assets/admin.css')) ?>?v=<?= APP_VERSION ?>">
</head>
<body data-admin="<?= e(admin_url()) ?>"<?php if (Admin::updateCheckDue()): ?> data-update-check="<?= e(admin_url('update/check')) ?>"<?php endif; ?>>
<div class="app">
  <aside class="sidebar" id="sidebar">
    <a class="brand" href="<?= e(admin_url()) ?>"><span class="logo-mark">T</span><span><?= e(setting('site_title', 'TemaCMS')) ?><small><?= e($theme['name']) ?></small></span></a>
    <nav>
      <a href="<?= e(admin_url()) ?>"<?= $active('') ?>><?= icon('sparkles', 18) ?> Genel bakış</a>
      <div class="nav-label">İçerik</div>
      <a href="<?= e(admin_url('pages')) ?>"<?= $active('pages') ?>><?= icon('tag', 18) ?> Sayfalar</a>
      <?php foreach (Theme::collections() as $key => $c): ?>
        <a href="<?= e(admin_url('items/' . $key)) ?>"<?= $active('items/' . $key) ?>><?= icon($c['icon'] ?? 'tag', 18) ?> <?= e($c['label']) ?></a>
      <?php endforeach; ?>
      <a href="<?= e(admin_url('posts')) ?>"<?= $active('posts') ?>><?= icon('info', 18) ?> Blog</a>
      <a href="<?= e(admin_url('media')) ?>"<?= $active('media') ?>><?= icon('gift', 18) ?> Medya</a>
      <?php $pendingBookings = Booking::pendingCount(); ?>
      <a href="<?= e(admin_url('bookings')) ?>"<?= $active('bookings') ?>><?= icon('calendar', 18) ?> Randevular <?php if ($pendingBookings): ?><span class="count"><?= $pendingBookings ?></span><?php endif; ?></a>
      <a href="<?= e(admin_url('messages')) ?>"<?= $active('messages') ?>><?= icon('mail', 18) ?> Mesajlar <?php if ($unread): ?><span class="count"><?= $unread ?></span><?php endif; ?></a>
      <div class="nav-label">Tasarım</div>
      <a href="<?= e(admin_url('menus')) ?>"<?= $active('menus') ?>><?= icon('menu', 18) ?> Menüler</a>
      <a href="<?= e(admin_url('appearance')) ?>"<?= $active('appearance') ?>><?= icon('flower', 18) ?> Görünüm</a>
      <?php if (Auth::isAdmin()): ?>
      <a href="<?= e(admin_url('themes')) ?>"<?= $active('themes') ?>><?= icon('award', 18) ?> Temalar & Demolar</a>
      <a href="<?= e(url('demolar')) ?>" target="_blank"><?= icon('grid', 18) ?> Demo vitrini ↗</a>
      <?php endif; ?>
      <div class="nav-label">Sistem</div>
      <?php if (Auth::isAdmin()): ?><a href="<?= e(admin_url('seo')) ?>"<?= $active('seo') ?>><?= icon('zap', 18) ?> SEO</a><?php endif; ?>
      <a href="<?= e(admin_url('settings')) ?>"<?= $active('settings') ?>><?= icon('settings', 18) ?> Ayarlar</a>
      <?php if (Auth::isAdmin()): ?>
      <a href="<?= e(admin_url('users')) ?>"<?= $active('users') ?>><?= icon('users', 18) ?> Kullanıcılar</a>
      <a href="<?= e(admin_url('update')) ?>"<?= $active('update') ?> data-update-link><?= icon('download', 18) ?> Güncellemeler <?php if (Admin::updateState()): ?><span class="count">1</span><?php endif; ?></a>
      <?php endif; ?>
    </nav>
  </aside>
  <div class="main">
    <header class="topbar">
      <button class="icon-btn menu-toggle" type="button" onclick="document.getElementById('sidebar').classList.toggle('open')" aria-label="Menü"><?= icon('menu', 20) ?></button>
      <h1><?= e($title) ?></h1>
      <div class="topbar-right">
        <a class="btn btn-ghost btn-sm" href="<?= e(url('')) ?>" target="_blank">Siteyi gör ↗</a>
        <details class="user-menu">
          <summary><span class="avatar"><?= e(mb_strtoupper(mb_substr($user['name'], 0, 1))) ?></span></summary>
          <div class="dropdown">
            <strong><?= e($user['name']) ?></strong><small><?= e($user['email']) ?></small>
            <a href="<?= e(admin_url('profile')) ?>">Profilim</a>
            <form method="post" action="<?= e(admin_url('logout')) ?>"><?= csrf_field() ?><button type="submit">Çıkış yap</button></form>
          </div>
        </details>
      </div>
    </header>
    <main class="content">
      <div class="toasts" aria-live="polite" data-toasts>
        <?php foreach (flashes() as $f): ?>
          <div class="toast toast-<?= e($f['type']) ?>" role="<?= $f['type'] === 'error' ? 'alert' : 'status' ?>"><span class="toast-ic"><?= $f['type'] === 'error' ? '!' : '✓' ?></span><span><?= e($f['msg']) ?></span><button type="button" class="toast-x" aria-label="Kapat">✕</button></div>
        <?php endforeach; ?>
      </div>
      <?= $content ?>
    </main>
  </div>
</div>

<div class="modal" id="media-modal" hidden>
  <div class="modal-box">
    <div class="modal-head">
      <strong>Medya kütüphanesi</strong>
      <label class="btn btn-primary btn-sm">Yükle<input type="file" accept="image/*" multiple hidden data-modal-upload></label>
      <button type="button" class="icon-btn" data-close-modal><?= icon('x', 18) ?></button>
    </div>
    <div class="media-grid modal-grid" data-media-list><p class="muted">Yükleniyor…</p></div>
  </div>
</div>
<script src="<?= e(url('admin/assets/admin.js')) ?>?v=<?= APP_VERSION ?>"></script>
</body>
</html>
