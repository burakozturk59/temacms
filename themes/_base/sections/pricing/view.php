<section id="<?= e($section_id) ?>" class="section pricing <?= e(section_bg($s)) ?>">
  <div class="container">
    <?= section_head($s) ?>
    <div class="card-grid cols-<?= min(4, max(1, count($s['plans'] ?? []))) ?>">
      <?php foreach ($s['plans'] ?? [] as $p): ?>
        <div class="plan reveal<?= ($p['featured'] ?? '') === '1' ? ' featured' : '' ?>">
          <h3><?= e($p['name'] ?? '') ?></h3>
          <div class="plan-price"><strong><?= e($p['price'] ?? '') ?></strong> <span><?= e($p['period'] ?? '') ?></span></div>
          <ul class="check-list"><?php foreach (array_filter(array_map('trim', explode("\n", (string)($p['features'] ?? '')))) as $f): ?><li><?= icon('check', 18) ?><?= e($f) ?></li><?php endforeach; ?></ul>
          <?php if (!empty($p['button_text'])): ?><a class="btn <?= ($p['featured'] ?? '') === '1' ? 'btn-primary' : 'btn-outline' ?> btn-block" href="<?= e(url($p['button_url'] ?? '#')) ?>"><?= e($p['button_text']) ?></a><?php endif; ?>
        </div>
      <?php endforeach; ?>
    </div>
  </div>
</section>
