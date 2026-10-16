<?php /** @var array $result @var string $slug @var array $meta @var bool $blocked */ $blocked ??= false; ?>
<p><a href="<?= e(admin_url('themes')) ?>">← Temalar & Demolar</a></p>
<section class="card">
  <h2><?= e($meta['name'] ?? $slug) ?><?= $slug !== '' ? ' <small class="muted">themes/' . e($slug) . '</small>' : '' ?></h2>
  <?php if ($blocked): ?><div class="alert alert-error">Tema kontrolden geçmedi; aşağıdaki hatalar düzeltilmeden paket hazırlanmaz veya içe aktarılmaz.</div><?php endif; ?>
  <?php if (!$result['errors'] && !$result['warnings']): ?>
    <div class="update-ok"><span class="update-ic">✓</span><div><strong>Tema kontrolden temiz geçti.</strong><p class="muted small">Paketi indirip ekibe gönderebilir veya PR açabilirsiniz.</p></div></div>
  <?php endif; ?>
  <?php if ($result['errors']): ?>
    <h3 class="check-h">Hatalar (<?= count($result['errors']) ?>)</h3>
    <ul class="check-list is-error"><?php foreach ($result['errors'] as $m): ?><li><?= e($m) ?></li><?php endforeach; ?></ul>
  <?php endif; ?>
  <?php if ($result['warnings']): ?>
    <h3 class="check-h">Uyarılar (<?= count($result['warnings']) ?>)</h3>
    <ul class="check-list is-warn"><?php foreach ($result['warnings'] as $m): ?><li><?= e($m) ?></li><?php endforeach; ?></ul>
  <?php endif; ?>
  <?php if ($slug !== ''): ?>
  <div class="actions">
    <a class="btn btn-ghost" href="<?= e(admin_url('themes/check/' . $slug)) ?>">Yeniden kontrol et</a>
    <?php if (!$result['errors']): ?><form method="post" action="<?= e(admin_url('themes/pack/' . $slug)) ?>" class="inline"><?= csrf_field() ?><button class="btn btn-primary">Paketi indir (.zip)</button></form><?php endif; ?>
  </div>
  <?php endif; ?>
</section>
