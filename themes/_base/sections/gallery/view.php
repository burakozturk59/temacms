<section id="<?= e($section_id) ?>" class="section gallery <?= e(section_bg($s)) ?>">
  <div class="container">
    <?= section_head($s) ?>
    <div class="gallery-grid gallery-<?= e($s['style'] ?? 'grid') ?> cols-<?= (int)($s['columns'] ?? 3) ?>">
      <?php foreach ($s['images'] ?? [] as $g): if (empty($g['image'])) continue; ?>
        <a class="gallery-item reveal" href="<?= e(img($g['image'])) ?>" data-lightbox>
          <?= img_tag($g['image'], (string)($g['caption'] ?? ''), '(max-width: 560px) 50vw, 25vw') ?>
          <?php if (!empty($g['caption'])): ?><span><?= e($g['caption']) ?></span><?php endif; ?>
        </a>
      <?php endforeach; ?>
    </div>
  </div>
</section>
