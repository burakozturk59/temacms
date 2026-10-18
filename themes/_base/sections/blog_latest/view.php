<?php
$posts = Blog::latest((int)($s['limit'] ?? 3) ?: 3);
if (!$posts) {
    return; // nothing to show yet
}
$cols = ($s['columns'] ?? '3') === '2' ? 2 : 3;
?>
<section id="<?= e($section_id) ?>" class="section blog-latest <?= e(section_bg($s)) ?>">
  <div class="container">
    <?= section_head($s) ?>
    <div class="card-grid cols-<?= $cols ?> m-carousel">
      <?php foreach ($posts as $p): ?>
        <a class="card item-card post-card reveal" href="<?= e(Blog::url($p)) ?>">
          <?php if ($p['cover']): ?><div class="card-img"><?= img_tag($p['cover'], $p['title'], '(max-width: 860px) 82vw, 33vw') ?></div><?php endif; ?>
          <div class="card-body">
            <span class="card-cat"><?= e(Booking::longDate(substr($p['published_at'], 0, 10))) ?></span>
            <h3><?= e($p['title']) ?></h3>
            <?php if ($p['excerpt']): ?><p><?= e(excerpt($p['excerpt'], 140)) ?></p><?php endif; ?>
            <div class="card-foot"><span class="card-link">Oku <?= icon('arrow', 16) ?></span></div>
          </div>
        </a>
      <?php endforeach; ?>
    </div>
    <div class="center section-foot"><a class="btn btn-outline" href="<?= e(url('blog')) ?>"><?= e(($s['button_text'] ?? '') ?: 'Tüm yazılar') ?></a></div>
  </div>
</section>
