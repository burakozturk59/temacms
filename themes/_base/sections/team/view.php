<section id="<?= e($section_id) ?>" class="section team <?= e(section_bg($s)) ?>">
  <div class="container">
    <?= section_head($s) ?>
    <div class="card-grid cols-4">
      <?php foreach ($s['items'] ?? [] as $m): ?>
        <div class="member reveal">
          <div class="member-photo"><?php if (!empty($m['photo'])): ?><img src="<?= e(img($m['photo'])) ?>" alt="<?= e($m['name'] ?? '') ?>" loading="lazy"><?php endif; ?></div>
          <h3><?= e($m['name'] ?? '') ?></h3><p><?= e($m['role'] ?? '') ?></p>
        </div>
      <?php endforeach; ?>
    </div>
  </div>
</section>
