<?php /** @var array $themes @var string $active */ ?>
<div class="alert alert-info">
  <strong>Etkinleştir</strong>: tasarımı değiştirir, mevcut sayfa ve içerikleriniz korunur.
  <strong>Demoyu kur</strong>: demonun tüm sayfalarını, menülerini ve örnek içeriklerini yükler (mevcut içerik silinir).
</div>
<?php if (Admin::studio() && Auth::isAdmin()): ?>
<section class="card studio-card">
  <div class="card-head"><h2>Tema stüdyosu</h2><span class="badge">Yalnızca stüdyo</span></div>
  <p class="muted small">Yeni tema açın → başlangıç içeriğini kurun → sayfaları, renkleri (Görünüm) ve görselleri panelden hazırlayın → <strong>Demo paketi olarak kaydet</strong> → <strong>Paketi indir</strong>. Paket yalnızca veri, CSS ve görsel içerir; ekibe gönderilir ve PR ile projeye eklenir.</p>
  <div class="studio-grid">
    <form method="post" action="<?= e(admin_url('themes/new')) ?>" class="studio-form"><?= csrf_field() ?>
      <h3>Yeni tema</h3>
      <label class="field"><span>Tema adı</span><input name="name" required maxlength="80" placeholder="Kuaför"></label>
      <label class="field"><span>Kategori</span><input name="category" maxlength="60" placeholder="Kuaför / Güzellik"></label>
      <label class="field"><span>Klasör adı (isteğe bağlı)</span><input name="slug" maxlength="40" pattern="[a-z0-9\-]+" placeholder="kuafor"></label>
      <label class="field"><span>Başlangıç teması</span><select name="from"><?php foreach ($themes as $t): ?><option value="<?= e($t['slug']) ?>"><?= e($t['name']) ?></option><?php endforeach; ?></select></label>
      <button class="btn btn-primary">Tema oluştur</button>
    </form>
    <form method="post" action="<?= e(admin_url('themes/upload')) ?>" enctype="multipart/form-data" class="studio-form"><?= csrf_field() ?>
      <h3>Tema paketi yükle</h3>
      <p class="help">Ekipten gelen .zip paketi. Önce otomatik kontrol edilir; hata varsa hiçbir şey yazılmaz.</p>
      <label class="field"><span>Paket (.zip)</span><input type="file" name="package" accept=".zip,application/zip" required></label>
      <label class="check"><input type="checkbox" name="overwrite" value="1"> Aynı adlı temanın üzerine yaz (sürüm daha yüksek olmalı)</label>
      <button class="btn" data-loading="Kontrol ediliyor…">Yükle ve kontrol et</button>
    </form>
  </div>
</section>
<?php endif; ?>
<div class="demo-grid admin-demos">
  <?php foreach ($themes as $t): $prev = Theme::previewUrl($t['slug']); $c = $t['options']['colors'] ?? []; $isActive = $t['slug'] === $active; ?>
    <div class="demo-card<?= $isActive ? ' is-active' : '' ?>">
      <div class="demo-thumb" style="--p:<?= e($c['primary'] ?? '#333') ?>;--s:<?= e($c['secondary'] ?? '#999') ?>;--b:<?= e($c['bg'] ?? '#fff') ?>">
        <?php if ($prev): ?><img src="<?= e($prev) ?>" alt="" loading="lazy"><?php else: ?><span><?= e($t['name']) ?></span><?php endif; ?>
        <?php if ($isActive): ?><em class="badge badge-ok">Etkin</em><?php endif; ?>
      </div>
      <div class="demo-info">
        <strong><?= e($t['name']) ?></strong>
        <small><?= e($t['category']) ?> · v<?= e($t['version']) ?> · <?= count($t['collections']) ?> koleksiyon</small>
        <p><?= e($t['description']) ?></p>
        <div class="actions">
          <?php if (!$isActive): ?>
          <form method="post" action="<?= e(admin_url('themes/activate')) ?>" class="inline"><?= csrf_field() ?>
            <input type="hidden" name="theme" value="<?= e($t['slug']) ?>"><input type="hidden" name="mode" value="activate">
            <button class="btn btn-sm btn-ghost">Etkinleştir</button>
          </form>
          <?php endif; ?>
          <a class="btn btn-sm btn-ghost" href="<?= e(url('demolar/' . $t['slug'])) ?>" target="_blank">Canlı önizle ↗</a>
          <button type="button" class="btn btn-sm btn-primary" data-open="#import-<?= e($t['slug']) ?>">Demoyu kur</button>
          <?php if (Admin::studio() && Auth::isAdmin()): ?>
            <a class="btn btn-sm btn-ghost" href="<?= e(admin_url('themes/check/' . $t['slug'])) ?>">Kontrol</a>
            <form method="post" action="<?= e(admin_url('themes/pack/' . $t['slug'])) ?>" class="inline"><?= csrf_field() ?><button class="btn btn-sm btn-ghost">Paketi indir</button></form>
          <?php endif; ?>
          <?php if ($isActive): $pending = DemoSync::pendingCount($t['slug']); ?>
            <a class="btn btn-sm <?= $pending ? 'btn-primary' : 'btn-ghost' ?>" href="<?= e(admin_url('themes/sync')) ?>">Demodan içerik al<?= $pending ? ' (' . $pending . ' yeni)' : '' ?></a>
          <?php endif; ?>
        </div>
        <?php if (!empty($t['changelog']) && is_array($t['changelog'])): ?>
          <div class="theme-changelog">
            <?php foreach (array_slice($t['changelog'], 0, 3) as $c): ?><p><strong>v<?= e($c['version'] ?? '') ?></strong><?= !empty($c['date']) ? ' · ' . e(date('d.m.Y', strtotime((string)$c['date']))) : '' ?> — <?= e($c['notes'] ?? '') ?></p><?php endforeach; ?>
          </div>
        <?php endif; ?>
      </div>
      <div class="modal" id="import-<?= e($t['slug']) ?>" hidden>
        <form class="modal-box modal-sm" method="post" action="<?= e(admin_url('themes/activate')) ?>"><?= csrf_field() ?>
          <div class="modal-head"><strong>“<?= e($t['name']) ?>” demosunu kur</strong><button type="button" class="icon-btn" data-close-modal><?= icon('x', 18) ?></button></div>
          <div class="modal-body">
            <input type="hidden" name="theme" value="<?= e($t['slug']) ?>">
            <label class="radio-card"><input type="radio" name="mode" value="merge" checked><span><strong>İçeriğe ekle</strong><small>Demo sayfaları ve öğeleri mevcut içeriğe eklenir. Menüler ve ayarlar demonunkiyle değişir.</small></span></label>
            <label class="radio-card"><input type="radio" name="mode" value="replace"><span><strong>Tümünü değiştir</strong><small>Tüm sayfalar, menüler ve koleksiyon öğeleri silinip demo içeriği kurulur. Medya ve mesajlar korunur.</small></span></label>
            <div class="field"><label>Tümünü değiştir seçtiyseniz onaylamak için <code>ONAY</code> yazın</label><input name="confirm" autocomplete="off"></div>
            <label class="check"><input type="checkbox" name="download_images" value="1" checked> Demo görsellerini medya kütüphanesine indir</label>
            <label class="check"><input type="checkbox" name="use_demo_title" value="1"> Demonun site adını kullan (mevcut site adı: <?= e(setting('site_title')) ?>)</label>
          </div>
          <div class="modal-foot"><button type="button" class="btn btn-ghost" data-close-modal>Vazgeç</button><button class="btn btn-primary" data-loading="Kuruluyor…">Kur</button></div>
        </form>
      </div>
    </div>
  <?php endforeach; ?>
</div>

<section class="card">
  <h2>Demo geliştirme</h2>
  <p class="muted">Siteyi panelden istediğiniz gibi düzenleyin, sonra mevcut hali etkin temanın (<strong><?= e(Theme::meta()['name']) ?></strong>) demo paketi olarak kaydedin.
    Kaydedilen paket <code>themes/<?= e($active) ?>/demo.json</code> dosyasına yazılır, görseller <code>demo-assets/</code> klasörüne kopyalanır ve yeni kurulumlarda kullanılır. Önceki demo dosyası <code>storage/backups</code> altına yedeklenir.</p>
  <div class="actions">
    <form method="post" action="<?= e(admin_url('themes/export')) ?>" class="inline" data-confirm="Mevcut site, etkin temanın demo paketi olarak kaydedilsin mi?"><?= csrf_field() ?><input type="hidden" name="target" value="theme"><button class="btn btn-primary">Demo paketi olarak kaydet</button></form>
    <form method="post" action="<?= e(admin_url('themes/export')) ?>" class="inline"><?= csrf_field() ?><input type="hidden" name="target" value="download"><button class="btn btn-ghost">JSON olarak indir</button></form>
  </div>
</section>

<?php if (($imp = (string)($_GET['import'] ?? '')) !== '' && Theme::exists($imp)): ?>
<script>document.addEventListener('DOMContentLoaded',()=>{const m=document.getElementById('import-<?= e($imp) ?>');if(m){m.hidden=false;m.closest('.demo-card')?.scrollIntoView({block:'center'});}});</script>
<?php endif; ?>
