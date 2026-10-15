<section id="<?= e($section_id) ?>" class="section stats <?= e(section_bg($s)) ?>">
  <div class="container">
    <?php if (!empty($s['title'])): ?><div class="section-head"><h2><?= e($s['title']) ?></h2></div><?php endif; ?>
    <div class="stats-grid">
      <?php foreach ($s['items'] ?? [] as $st): ?>
        <div class="stat reveal"><strong data-count><?= e($st['value'] ?? '') ?></strong><span><?= e($st['label'] ?? '') ?></span></div>
      <?php endforeach; ?>
    </div>
  </div>
</section>
