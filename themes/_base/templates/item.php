<?php
/** @var array $coll @var array $item */
$d = $item['data'];
$image = $d['image'] ?? '';
$desc = $d['description'] ?? $d['summary'] ?? '';
$wa = setting('whatsapp', '');
$related = array_filter(items($coll['key'], 4), fn($r) => $r['id'] !== $item['id']);
?>
<section class="section item-detail">
  <div class="container">
    <nav class="breadcrumb"><a href="<?= e(url('')) ?>">Ana sayfa</a> / <span><?= e($coll['label']) ?></span> / <span><?= e($item['title']) ?></span></nav>
    <div class="item-grid">
      <div class="item-media"><?php if ($image): preload_image($image, '(max-width: 860px) 100vw, 50vw'); ?><?= img_tag($image, $item['title'], '(max-width: 860px) 100vw, 50vw', ['loading' => 'eager', 'fetchpriority' => 'high']) ?><?php endif; ?></div>
      <div class="item-body">
        <?php if (!empty($d['category'])): ?><span class="eyebrow"><?= e($d['category']) ?></span><?php endif; ?>
        <h1><?= e($item['title']) ?></h1>
        <?php if (!empty($d['price'])): ?><p class="item-price"><?= e($d['price']) ?></p><?php endif; ?>
        <?php if (!empty($d['duration'])): ?><p class="muted"><?= icon('clock', 18) ?> <?= e($d['duration']) ?></p><?php endif; ?>
        <div class="prose"><?= str_contains((string)$desc, '<') ? clean_html((string)$desc) : nl2br(e($desc)) ?></div>
        <?php if (!empty($d['features']) && is_array($d['features'])): ?>
          <ul class="check-list"><?php foreach ($d['features'] as $f): ?><li><?= icon('check', 18) ?><?= e($f['text'] ?? '') ?></li><?php endforeach; ?></ul>
        <?php endif; ?>
        <div class="btn-row">
          <?php if ($wa): ?><a class="btn btn-primary" target="_blank" rel="noopener" href="<?= e(whatsapp_href($wa, 'Merhaba, "' . $item['title'] . '" hakkında bilgi almak istiyorum.')) ?>"><?= icon('whatsapp', 20) ?> <?= e($coll['cta_text'] ?? 'WhatsApp ile sor') ?></a><?php endif; ?>
          <?php if ($p = setting('phone', '')): ?><a class="btn btn-outline" href="<?= e(phone_href($p)) ?>"><?= icon('phone', 18) ?> Hemen ara</a><?php endif; ?>
        </div>
      </div>
    </div>
  </div>
</section>
<?php if ($wa || setting('phone', '')): ?>
<div class="m-cta">
  <?php if ($p = setting('phone', '')): ?><a class="m-cta-icon" href="<?= e(phone_href($p)) ?>" aria-label="Hemen ara"><?= icon('phone', 20) ?></a><?php endif; ?>
  <?php if ($wa): ?><a class="btn btn-primary" target="_blank" rel="noopener" href="<?= e(whatsapp_href($wa, 'Merhaba, "' . $item['title'] . '" hakkında bilgi almak istiyorum.')) ?>"><?= icon('whatsapp', 20) ?> <?= e($coll['cta_text'] ?? 'WhatsApp ile sor') ?></a><?php endif; ?>
</div>
<?php endif; ?>
<?php if ($related): ?>
<section class="section bg-light">
  <div class="container">
    <div class="section-head"><h2>Diğer <?= e(mb_strtolower($coll['label'])) ?></h2></div>
    <div class="card-grid cols-3 m-carousel">
      <?php foreach (array_slice($related, 0, 3) as $r): ?>
        <a class="card item-card" href="<?= e(item_url($coll['key'], $r)) ?>">
          <?php if (!empty($r['data']['image'])): ?><div class="card-img"><?= img_tag($r['data']['image'], $r['title'], '(max-width: 860px) 82vw, 33vw') ?></div><?php endif; ?>
          <div class="card-body"><h3><?= e($r['title']) ?></h3><?php if (!empty($r['data']['price'])): ?><span class="price"><?= e($r['data']['price']) ?></span><?php endif; ?></div>
        </a>
      <?php endforeach; ?>
    </div>
  </div>
</section>
<?php endif; ?>
