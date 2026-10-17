<?php /** @var ?array $entry @var string $error @var int $checkedAt @var array $backups @var array $daily @var bool $configured @var string $channel */ ?>
<section class="card update-card">
  <div class="update-head">
    <div>
      <h2>TemaCMS <?= e(APP_VERSION) ?></h2>
      <p class="muted small">Kanal: <strong><?= $channel === 'beta' ? 'Beta' : 'Kararlı' ?></strong> · <a href="<?= e(admin_url('settings')) ?>#guncellemeler">değiştir</a>
        <?php if ($checkedAt): ?> · Son kontrol: <?= e(date('d.m.Y H:i', $checkedAt)) ?><?php endif; ?></p>
    </div>
    <?php if ($configured): ?>
    <form method="post" action="<?= e(admin_url('update/check')) ?>" class="inline"><?= csrf_field() ?><button class="btn btn-ghost" data-loading="Kontrol ediliyor…">Şimdi kontrol et</button></form>
    <?php endif; ?>
  </div>

  <?php if (!$configured): ?>
    <div class="alert alert-info">Bu kurulumda güncelleme kaynağı ayarlanmamış. Güncellemeler elle (güncelleme paketi yüklenerek) yapılır.</div>
  <?php elseif ($error !== ''): ?>
    <div class="alert alert-error">Güncelleme sunucusuna ulaşılamadı: <?= e($error) ?></div>
  <?php elseif (!$entry): ?>
    <div class="update-ok"><span class="update-ic">✓</span><div><strong>Siteniz güncel.</strong><p class="muted small">Yeni bir sürüm yayınlandığında burada ve Genel bakış'ta görünür.</p></div></div>
  <?php else: ?>
    <div class="update-new">
      <span class="badge">Yeni sürüm</span>
      <h3>TemaCMS <?= e($entry['version']) ?></h3>
      <?php if (!empty($entry['released'])): ?><p class="muted small">Yayın tarihi: <?= e(date('d.m.Y', strtotime((string)$entry['released']))) ?></p><?php endif; ?>
      <?php if (trim($entry['notes']) !== ''): ?><div class="update-notes"><?= nl2br(e($entry['notes'])) ?></div><?php endif; ?>
      <?php if (!empty($entry['blocked'])): ?>
        <div class="alert alert-error"><?= e($entry['blocked']) ?></div>
      <?php else: ?>
        <form method="post" action="<?= e(admin_url('update/install')) ?>" class="update-install"><?= csrf_field() ?>
          <p class="help">Kurulumdan önce dosyaların ve veritabanının yedeği alınır. Kurulum birkaç dakika sürebilir; bu sırada ziyaretçiler kısa bir bakım sayfası görür. Sorun çıkarsa site otomatik olarak önceki sürüme döner.</p>
          <label class="field"><span>Onaylamak için parolanız</span><input type="password" name="password" required autocomplete="current-password"></label>
          <button class="btn btn-primary" data-loading="Kuruluyor… sayfayı kapatmayın">Güncellemeyi kur</button>
        </form>
      <?php endif; ?>
    </div>
  <?php endif; ?>
</section>

<section class="card">
  <h2>Yedekler</h2>
  <p class="muted small">Her güncellemeden önce otomatik alınır; son 3 yedek saklanır. Geri yükleme dosyaları ve veritabanını yedeğin alındığı ana döndürür (o andan sonraki içerik değişiklikleri kaybolur).</p>
  <?php if (!$backups): ?><p class="muted">Henüz yedek yok.</p><?php else: ?>
  <ul class="backup-list">
    <?php foreach ($backups as $b): ?>
      <li>
        <span><strong>Sürüm <?= e($b['version']) ?></strong><small class="muted"><?= $b['created_at'] ? e(date('d.m.Y H:i', strtotime($b['created_at']))) : '' ?></small></span>
        <details>
          <summary class="btn btn-sm btn-ghost">Geri yükle</summary>
          <form method="post" action="<?= e(admin_url('update/rollback/' . rawurlencode($b['id']))) ?>" class="backup-restore" data-confirm="Site bu yedeğe döndürülsün mü? Yedekten sonraki içerik değişiklikleri kaybolur."><?= csrf_field() ?>
            <input type="password" name="password" required placeholder="Parolanız" aria-label="Parolanız" autocomplete="current-password">
            <button class="btn btn-sm btn-danger" data-loading="Geri yükleniyor…">Geri yükle</button>
          </form>
        </details>
      </li>
    <?php endforeach; ?>
  </ul>
  <?php endif; ?>
</section>

<section class="card" id="otomatik-yedekler">
  <div class="update-head">
    <div>
      <h2>Otomatik veritabanı yedekleri</h2>
      <p class="muted small"><?= (string)setting('auto_backup', '1') === '1' ? 'Günde bir kez arka planda alınır, son 7 yedek saklanır.' : 'Otomatik yedek kapalı (Ayarlar → Güncellemeler).' ?> Yüklenen görseller dahil değildir; onları hosting panelinin yedeği korur.</p>
    </div>
    <form method="post" action="<?= e(admin_url('update/backup-now')) ?>" class="inline"><?= csrf_field() ?><button class="btn btn-ghost" data-loading="Yedek alınıyor…">Şimdi yedek al</button></form>
  </div>
  <?php if (!$daily): ?><p class="muted">Henüz otomatik yedek yok.</p><?php else: ?>
  <ul class="backup-list">
    <?php foreach ($daily as $b): ?>
      <li>
        <span><strong><?= $b['created_at'] ? e(date('d.m.Y H:i', strtotime($b['created_at']))) : e($b['id']) ?></strong><small class="muted"><?= e(number_format($b['size'] / 1024, 0, ',', '.')) ?> KB</small></span>
        <details>
          <summary class="btn btn-sm btn-ghost">İndir / geri yükle</summary>
          <form method="post" class="backup-restore"><?= csrf_field() ?>
            <input type="password" name="password" required placeholder="Parolanız" aria-label="Parolanız" autocomplete="current-password">
            <button class="btn btn-sm btn-ghost" formaction="<?= e(admin_url('update/backup-download/' . rawurlencode($b['id']))) ?>">İndir</button>
            <button class="btn btn-sm btn-danger" formaction="<?= e(admin_url('update/backup-restore/' . rawurlencode($b['id']))) ?>" data-confirm-click="Veritabanı bu yedeğe döndürülsün mü? Yedekten sonraki içerik değişiklikleri kaybolur.">Geri yükle</button>
          </form>
        </details>
      </li>
    <?php endforeach; ?>
  </ul>
  <?php endif; ?>
</section>
