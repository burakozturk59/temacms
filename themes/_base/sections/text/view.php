<section id="<?= e($section_id) ?>" class="section text-section <?= e(section_bg($s)) ?>">
  <div class="container <?= ($s['width'] ?? 'narrow') === 'narrow' ? 'narrow' : '' ?> <?= ($s['align'] ?? '') === 'center' ? 'center' : '' ?>">
    <?php if (!empty($s['title'])): ?><h2><?= e($s['title']) ?></h2><?php endif; ?>
    <div class="prose"><?= $s['content'] ?? '' ?></div>
  </div>
</section>
