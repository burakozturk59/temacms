<?php
$key = $s['collection'] ?? '';
$coll = Theme::collection($key);
if (!$coll) { return; }
$rows = items($key, (int)($s['limit'] ?? 0), (string)($s['category'] ?? ''));
$cats = array_values(array_unique(array_filter(array_map(fn($r) => $r['data']['category'] ?? '', $rows))));
$wa = setting('whatsapp', '');
?>
<section id="<?= e($section_id) ?>" class="section collection collection-<?= e($key) ?> <?= e(section_bg($s)) ?>">
  <div class="container">
    <?= section_head($s) ?>
    <?php if (($s['show_filter'] ?? '') === '1' && count($cats) > 1): ?>
      <div class="filter-bar" data-filter>
        <button type="button" class="active" data-cat="">Tümü</button>
        <?php foreach ($cats as $c): ?><button type="button" data-cat="<?= e($c) ?>"><?= e($c) ?></button><?php endforeach; ?>
      </div>
    <?php endif; ?>
    <div class="card-grid cols-<?= (int)($s['columns'] ?? 3) ?> m-<?= e(in_array($s['mobile_layout'] ?? '', ['grid', 'list'], true) ? $s['mobile_layout'] : 'carousel') ?>" data-filter-items>
      <?php foreach ($rows as $r): $d = $r['data']; $href = !empty($coll['detail']) ? item_url($key, $r) : ''; ?>
        <article class="card item-card reveal" data-cat="<?= e($d['category'] ?? '') ?>">
          <?php if (!empty($d['image'])): ?>
            <<?= $href ? 'a href="' . e($href) . '"' : 'div' ?> class="card-img">
              <?= img_tag($d['image'], $r['title'], '(max-width: 560px) 82vw, (max-width: 860px) 50vw, 33vw') ?>
              <?php if (!empty($d['badge'])): ?><span class="card-badge"><?= e($d['badge']) ?></span><?php endif; ?>
            </<?= $href ? 'a' : 'div' ?>>
          <?php elseif (!empty($d['icon'])): ?><span class="feature-icon"><?= icon($d['icon'], 26) ?></span><?php endif; ?>
          <div class="card-body">
            <?php if (!empty($d['category'])): ?><span class="card-cat"><?= e($d['category']) ?></span><?php endif; ?>
            <h3><?php if ($href): ?><a href="<?= e($href) ?>"><?= e($r['title']) ?></a><?php else: ?><?= e($r['title']) ?><?php endif; ?></h3>
            <?php $sum = $d['summary'] ?? $d['description'] ?? ''; if ($sum): ?><p><?= e(excerpt((string)$sum, 110)) ?></p><?php endif; ?>
            <div class="card-foot">
              <?php if (!empty($d['price'])): ?><span class="price"><?= e($d['price']) ?></span><?php endif; ?>
              <?php if (!empty($d['duration'])): ?><span class="muted small"><?= icon('clock', 16) ?> <?= e($d['duration']) ?></span><?php endif; ?>
              <?php if ($href): ?><a class="card-link" href="<?= e($href) ?>"><?= e($coll['link_text'] ?? 'İncele') ?> <?= icon('arrow', 16) ?></a>
              <?php elseif ($wa): ?><a class="card-link" target="_blank" rel="noopener" href="<?= e(whatsapp_href($wa, 'Merhaba, "' . $r['title'] . '" hakkında bilgi almak istiyorum.')) ?>"><?= e($coll['cta_text'] ?? 'Bilgi al') ?> <?= icon('arrow', 16) ?></a><?php endif; ?>
            </div>
          </div>
        </article>
      <?php endforeach; ?>
    </div>
    <?php if (!empty($s['button_text'])): ?><div class="center section-foot"><a class="btn btn-outline" href="<?= e(url($s['button_url'] ?? '#')) ?>"><?= e($s['button_text']) ?></a></div><?php endif; ?>
  </div>
</section>
