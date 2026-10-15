<?php /** @var array $rows @var int $pending */ ?>
<?php if ($pending): ?>
<div class="alert alert-info optimize-bar">
  <span><strong><?= $pending ?> görsel</strong> henüz optimize edilmemiş. WebP ve farklı boyutlar oluşturulursa sayfalar daha hızlı açılır (Google sıralamasında etkili).</span>
  <form method="post" action="<?= e(admin_url('media/optimize')) ?>" class="inline"><?= csrf_field() ?><button class="btn btn-primary btn-sm" data-loading="Optimize ediliyor…">Görselleri optimize et</button></form>
</div>
<?php endif; ?>
<form class="card dropzone" method="post" action="<?= e(admin_url('media/upload')) ?>" enctype="multipart/form-data" data-dropzone>
  <?= csrf_field() ?>
  <input type="hidden" name="_redirect" value="1">
  <p><strong>Dosyaları buraya sürükleyin</strong> veya</p>
  <label class="btn btn-primary">Dosya seç<input type="file" name="files[]" multiple accept="image/*,application/pdf" hidden onchange="this.form.submit()"></label>
  <small class="muted">JPG, PNG, WEBP, GIF, SVG, PDF · en fazla 8 MB</small>
</form>
<?php $missingAlt = count(array_filter($rows, fn($m) => str_starts_with($m['mime'], 'image/') && trim((string)$m['alt']) === '')); $onlyMissing = ($_GET['alt'] ?? '') === 'eksik'; ?>
<div class="media-filter">
  <a class="chip-link<?= !$onlyMissing ? ' on' : '' ?>" href="<?= e(admin_url('media')) ?>">Tümü (<?= count($rows) ?>)</a>
  <a class="chip-link<?= $onlyMissing ? ' on' : '' ?>" href="<?= e(admin_url('media')) ?>?alt=eksik">Alt metni eksik (<?= $missingAlt ?>)</a>
  <label class="media-search"><input type="search" placeholder="Dosya adı veya alt metin ara…" data-media-search aria-label="Medyada ara"></label>
  <span class="muted small">Alt metin yazıldığında otomatik kaydedilir.</span>
</div>
<div class="media-grid">
  <?php foreach ($rows as $m): if ($onlyMissing && (!str_starts_with($m['mime'], 'image/') || trim((string)$m['alt']) !== '')) { continue; } ?>
    <figure class="media-item" data-search-text="<?= e(mb_strtolower($m['original_name'] . ' ' . ($m['alt'] ?? ''))) ?>">
      <?php if (str_starts_with($m['mime'], 'image/')): ?><img src="<?= e(url($m['path'])) ?>" alt="" loading="lazy"><?php else: ?><div class="file-icon">PDF</div><?php endif; ?>
      <figcaption>
        <span title="<?= e($m['original_name']) ?>"><?= e(mb_strimwidth($m['original_name'], 0, 26, '…')) ?></span>
        <small><?= $m['width'] ? (int)$m['width'] . '×' . (int)$m['height'] . ' · ' : '' ?><?= number_format($m['size'] / 1024, 0) ?> KB<?= !empty($m['variants']) && $m['variants'] !== '[]' ? ' · <b class="webp">WebP</b>' : '' ?></small>
        <?php if (str_starts_with($m['mime'], 'image/')): ?>
          <label class="alt-field<?= trim((string)$m['alt']) === '' ? ' is-missing' : '' ?>"><span>Alt metin</span><input type="text" value="<?= e($m['alt']) ?>" maxlength="250" placeholder="Görselde ne var?" data-alt="<?= e(admin_url('media/alt/' . $m['id'])) ?>"></label>
        <?php endif; ?>
        <span class="media-actions">
          <button type="button" class="btn btn-sm btn-ghost" data-copy="<?= e($m['path']) ?>">Yolu kopyala</button>
          <?php if (in_array($m['mime'], ['image/jpeg', 'image/png', 'image/webp'], true)): ?><button type="button" class="btn btn-sm btn-ghost" data-crop="<?= e(admin_url('media/crop/' . $m['id'])) ?>" data-src="<?= e(url($m['path'])) ?>" data-w="<?= (int)$m['width'] ?>" data-h="<?= (int)$m['height'] ?>">Kırp</button><?php endif; ?>
          <form method="post" action="<?= e(admin_url('media/delete/' . $m['id'])) ?>" class="inline" data-confirm="Dosya silinsin mi? Kullanıldığı yerlerde görünmez olur."><?= csrf_field() ?><button class="btn btn-sm btn-danger">Sil</button></form>
        </span>
      </figcaption>
    </figure>
  <?php endforeach; ?>
</div>

<div class="modal" id="crop-modal" hidden>
  <div class="modal-box">
    <div class="modal-head"><strong>Görseli kırp</strong>
      <div class="seo-tabs crop-ratios">
        <button type="button" class="on" data-ratio="0">Serbest</button><button type="button" data-ratio="1">1:1</button><button type="button" data-ratio="1.3333">4:3</button>
        <button type="button" data-ratio="1.7778">16:9</button><button type="button" data-ratio="0.8">4:5</button><button type="button" data-ratio="1.9048" data-out="1200x630">Paylaşım 1200×630</button>
      </div>
      <button type="button" class="icon-btn" data-close-modal>✕</button></div>
    <div class="crop-stage"><div class="crop-wrap"><img alt="" data-crop-img><div class="crop-box" data-crop-box><i data-h="nw"></i><i data-h="ne"></i><i data-h="sw"></i><i data-h="se"></i></div></div></div>
    <div class="modal-foot"><span class="muted small" data-crop-info></span><button type="button" class="btn btn-ghost" data-close-modal>Vazgeç</button><button type="button" class="btn btn-primary" data-crop-save>Kırpılmış kopyayı kaydet</button></div>
  </div>
</div>
