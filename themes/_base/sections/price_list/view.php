<?php
$key = $s['collection'] ?? '';
if (!Theme::collection($key)) { return; }
$groups = [];
foreach (items($key) as $r) { $groups[$r['data']['category'] ?? 'Diğer'][] = $r; }
$style = $s['style'] ?? 'tabs';
$showImg = ($s['show_images'] ?? '1') === '1';
$gi = 0;
?>
<section id="<?= e($section_id) ?>" class="section price-list price-<?= e($style) ?> <?= e(section_bg($s)) ?>">
  <div class="container">
    <?= section_head($s) ?>
    <?php if ($style === 'tabs' && count($groups) > 1): ?>
      <div class="filter-bar" data-tabs-menu>
        <?php foreach (array_keys($groups) as $i => $g): ?><button type="button" class="<?= $i === 0 ? 'active' : '' ?>" data-tab="<?= $i ?>"><?= e($g) ?></button><?php endforeach; ?>
      </div>
    <?php endif; ?>
    <div class="price-groups">
      <?php foreach ($groups as $g => $rows): ?>
        <div class="price-group" data-tab-panel="<?= $gi ?>" <?= $style === 'tabs' && $gi > 0 ? 'hidden' : '' ?>>
          <?php if ($style !== 'tabs' || count($groups) === 1): ?><h3 class="price-group-title"><?= e($g) ?></h3><?php endif; ?>
          <ul class="price-items">
            <?php foreach ($rows as $r): $d = $r['data']; ?>
              <li class="price-item reveal">
                <?php if ($showImg && !empty($d['image'])): ?><img src="<?= e(img($d['image'])) ?>" alt="" loading="lazy"><?php endif; ?>
                <div class="price-info">
                  <div class="price-line"><h4><?= e($r['title']) ?><?php if (!empty($d['badge'])): ?> <span class="tag"><?= e($d['badge']) ?></span><?php endif; ?></h4><span class="dots"></span><span class="price"><?= e($d['price'] ?? '') ?></span></div>
                  <?php $sum = $d['summary'] ?? $d['description'] ?? ''; if ($sum): ?><p><?= e(excerpt((string)$sum, 160)) ?></p><?php endif; ?>
                </div>
              </li>
            <?php endforeach; ?>
          </ul>
        </div>
      <?php $gi++; endforeach; ?>
    </div>
    <?php if (!empty($s['note'])): ?><p class="center muted small section-foot"><?= e($s['note']) ?></p><?php endif; ?>
  </div>
</section>
