<section id="<?= e($section_id) ?>" class="section about about-img-<?= e($s['image_position'] ?? 'left') ?> <?= e(section_bg($s)) ?>">
  <div class="container split">
    <div class="split-media reveal">
      <?php if (!empty($s['image'])): ?><img class="img-main" src="<?= e(img($s['image'])) ?>" alt="<?= e(nohl($s['title'] ?? '')) ?>" loading="lazy"><?php endif; ?>
      <?php if (!empty($s['image2'])): ?><img class="img-second" src="<?= e(img($s['image2'])) ?>" alt="" loading="lazy"><?php endif; ?>
      <?php if (!empty($s['badge_value'])): ?><div class="img-badge"><strong><?= e($s['badge_value']) ?></strong><span><?= e($s['badge_label'] ?? '') ?></span></div><?php endif; ?>
    </div>
    <div class="split-content reveal">
      <?php if (!empty($s['eyebrow'])): ?><span class="eyebrow"><?= e($s['eyebrow']) ?></span><?php endif; ?>
      <?php if (!empty($s['title'])): ?><h2><?= hl($s['title']) ?></h2><?php endif; ?>
      <div class="prose"><?= $s['text'] ?? '' ?></div>
      <?php if (!empty($s['bullets'])): ?>
        <ul class="check-list"><?php foreach ($s['bullets'] as $b): ?><li><?= icon('check', 18) ?><?= e($b['text']) ?></li><?php endforeach; ?></ul>
      <?php endif; ?>
      <?php if (!empty($s['button_text'])): ?><a class="btn btn-primary" href="<?= e(url($s['button_url'] ?? '#')) ?>"><?= e($s['button_text']) ?></a><?php endif; ?>
    </div>
  </div>
</section>
