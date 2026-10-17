<?php /** @var array $stats @var array $messages @var array $pages @var ?array $audit @var array $launch */ $t = Theme::meta(); ?>
<?php if ($launch): $done = count(array_filter($launch, fn($c) => $c[1])); $total = count($launch); $all = $done === $total; ?>
<details class="card launch"<?= $all ? '' : ' open' ?>>
  <summary>
    <div class="launch-head">
      <strong><?= $all ? 'Site yayına hazır ✓' : 'Yayına hazırlık' ?></strong>
      <span class="muted small"><?= $done ?> / <?= $total ?> tamamlandı</span>
    </div>
    <div class="launch-bar" role="progressbar" aria-valuemin="0" aria-valuemax="<?= $total ?>" aria-valuenow="<?= $done ?>"><span style="width:<?= round($done / $total * 100) ?>%"></span></div>
  </summary>
  <ul class="launch-list">
    <?php foreach ($launch as [$label, $ok, $hint, $link]): ?>
      <li class="<?= $ok ? 'is-ok' : '' ?>">
        <span class="launch-ic"><?= $ok ? '✓' : '' ?></span>
        <span class="launch-txt"><strong><?= e($label) ?></strong><?php if (!$ok): ?><small><?= e($hint) ?></small><?php endif; ?></span>
        <?php if (!$ok && $link): ?><a class="btn btn-sm btn-ghost" href="<?= e($link) ?>">Düzelt</a><?php endif; ?>
      </li>
    <?php endforeach; ?>
  </ul>
</details>
<?php endif; ?>

<?php if (Auth::isAdmin() && ($upd = Admin::updateState())): ?>
<div class="alert alert-info update-banner"><span><strong>TemaCMS <?= e($upd['version']) ?> hazır.</strong> Yeni özellikler ve düzeltmeler içeriyor.</span><a class="btn btn-sm btn-primary" href="<?= e(admin_url('update')) ?>">Notları gör ve kur</a></div>
<?php endif; ?>

<?php if ($syncCount = DemoSync::pendingCount(Theme::active())): ?>
<div class="alert alert-info update-banner"><span><strong>Temanızın demosunda <?= $syncCount ?> yeni içerik var.</strong> Yeni sayfa, bölüm veya öğeleri mevcut içeriğinizi değiştirmeden ekleyebilirsiniz.</span><a class="btn btn-sm btn-primary" href="<?= e(admin_url('themes/sync')) ?>">İncele</a></div>
<?php endif; ?>

<?php $today = DB::all("SELECT time, name, service, status FROM {bookings} WHERE date = ? AND status <> 'cancelled' ORDER BY time", [date('Y-m-d')]); $waiting = Booking::pendingCount(); ?>
<?php if ($today || $waiting): ?>
<section class="card booking-today">
  <div class="card-head"><h2>Bugünkü randevular<?= $today ? ' (' . count($today) . ')' : '' ?></h2><a href="<?= e(admin_url('bookings')) ?>"><?= $waiting ? $waiting . ' onay bekliyor →' : 'Tümü →' ?></a></div>
  <?php if (!$today): ?><p class="muted">Bugün randevu yok.</p><?php else: ?>
  <ul class="list"><?php foreach ($today as $b): ?><li><span><strong><?= e($b['time']) ?></strong> <?= e($b['name']) ?><?= $b['service'] ? ' <span class="muted">· ' . e($b['service']) . '</span>' : '' ?></span><?php if ($b['status'] === 'pending'): ?><span class="badge">Onay bekliyor</span><?php endif; ?></li><?php endforeach; ?></ul>
  <?php endif; ?>
</section>
<?php endif; ?>

<div class="stats">
  <a class="stat" href="<?= e(admin_url('pages')) ?>"><span><?= $stats['pages'] ?></span>Sayfa</a>
  <a class="stat" href="<?= e(admin_url('items/' . array_key_first(Theme::collections() ?: ['x' => 1]))) ?>"><span><?= $stats['items'] ?></span>Koleksiyon öğesi</a>
  <a class="stat" href="<?= e(admin_url('media')) ?>"><span><?= $stats['media'] ?></span>Medya dosyası</a>
  <a class="stat<?= $stats['unread'] ? ' stat-hot' : '' ?>" href="<?= e(admin_url('messages')) ?>"><span><?= $stats['unread'] ?></span>Okunmamış mesaj</a>
</div>

<div class="grid-2">
  <section class="card">
    <div class="card-head"><h2>Son mesajlar</h2><a href="<?= e(admin_url('messages')) ?>">Tümü →</a></div>
    <?php if (!$messages): ?><p class="muted">Henüz mesaj yok. İletişim formundan gelen mesajlar burada görünür.</p><?php endif; ?>
    <ul class="list">
      <?php foreach ($messages as $m): ?>
        <li><a href="<?= e(admin_url('messages/view/' . $m['id'])) ?>"><?php if (!$m['is_read']): ?><span class="dot"></span><?php endif; ?><strong><?= e($m['name']) ?></strong> <span class="muted"><?= e(excerpt($m['message'], 60)) ?></span></a><small><?= e(date('d.m.Y H:i', strtotime($m['created_at']))) ?></small></li>
      <?php endforeach; ?>
    </ul>
  </section>
  <section class="card">
    <div class="card-head"><h2>Son düzenlenen sayfalar</h2><a href="<?= e(admin_url('pages/new')) ?>">+ Yeni sayfa</a></div>
    <ul class="list">
      <?php foreach ($pages as $p): ?>
        <li><a href="<?= e(admin_url('pages/edit/' . $p['id'])) ?>"><strong><?= e($p['title']) ?></strong> <?php if ($p['is_home']): ?><span class="badge">Ana sayfa</span><?php endif; ?><?php if ($p['status'] === 'draft'): ?><span class="badge badge-muted">Taslak</span><?php endif; ?></a><small><?= e(date('d.m.Y H:i', strtotime($p['updated_at']))) ?></small></li>
      <?php endforeach; ?>
    </ul>
  </section>
</div>

<?php if ($audit): $top = array_slice($audit['issues'], 0, 3); ?>
<section class="card seo-health">
  <?= SeoAudit::ring($audit['score'], 76) ?>
  <div class="seo-health-body">
    <div class="card-head"><h2>SEO sağlığı</h2><a href="<?= e(admin_url('seo')) ?>">Ayrıntılı denetim →</a></div>
    <?php if ($top): ?>
      <ul class="list"><?php foreach ($top as $iss): ?><li><span><span class="lvl-dot lvl-<?= e($iss['level']) ?>"></span><?= e($iss['title']) ?></span></li><?php endforeach; ?></ul>
    <?php else: ?><p class="muted">Sorun bulunamadı.</p><?php endif; ?>
  </div>
</section>
<?php endif; ?>

<section class="card theme-banner">
  <div>
    <small class="muted">Etkin tema</small>
    <h2><?= e($t['name']) ?> <small class="muted">v<?= e($t['version']) ?></small></h2>
    <p class="muted"><?= e($t['description']) ?></p>
  </div>
  <div class="actions">
    <a class="btn btn-ghost" href="<?= e(admin_url('appearance')) ?>">Renk & yazı tipi</a>
    <a class="btn btn-ghost" href="<?= e(admin_url('settings')) ?>">İletişim bilgileri</a>
    <?php if (Auth::isAdmin()): ?><a class="btn btn-primary" href="<?= e(admin_url('themes')) ?>">Temalar & Demolar</a><?php endif; ?>
  </div>
</section>
