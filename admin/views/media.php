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
<div class="media-grid">
  <?php foreach ($rows as $m): ?>
    <figure class="media-item">
      <?php if (str_starts_with($m['mime'], 'image/')): ?><img src="<?= e(url($m['path'])) ?>" alt="" loading="lazy"><?php else: ?><div class="file-icon">PDF</div><?php endif; ?>
      <figcaption>
        <span title="<?= e($m['original_name']) ?>"><?= e(mb_strimwidth($m['original_name'], 0, 26, '…')) ?></span>
        <small><?= $m['width'] ? (int)$m['width'] . '×' . (int)$m['height'] . ' · ' : '' ?><?= number_format($m['size'] / 1024, 0) ?> KB</small>
        <span class="media-actions">
          <button type="button" class="btn btn-sm btn-ghost" data-copy="<?= e($m['path']) ?>">Yolu kopyala</button>
          <form method="post" action="<?= e(admin_url('media/delete/' . $m['id'])) ?>" class="inline" data-confirm="Dosya silinsin mi? Kullanıldığı yerlerde görünmez olur."><?= csrf_field() ?><button class="btn btn-sm btn-danger">Sil</button></form>
        </span>
      </figcaption>
    </figure>
  <?php endforeach; ?>
</div>
