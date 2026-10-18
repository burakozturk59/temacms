<?php /** @var array $posts @var int $page @var int $pages @var int $total */
$desc = (string)setting('blog_description', '');
?>
<section class="page-header">
  <div class="container">
    <h1><?= e(Blog::title()) ?></h1>
    <?php if ($desc !== ''): ?><p class="lead"><?= e($desc) ?></p><?php endif; ?>
    <?= breadcrumb_html(['type' => 'blog']) ?>
  </div>
</section>
<section class="section blog-list">
  <div class="container">
    <?php if (!$posts): ?>
      <div class="empty-state"><p>Henüz yazı yok. Yakında burada olacağız.</p></div>
    <?php else: ?>
    <div class="card-grid cols-3 m-list">
      <?php foreach ($posts as $i => $p): ?>
        <a class="card item-card post-card reveal" href="<?= e(Blog::url($p)) ?>">
          <?php if ($p['cover']): ?><div class="card-img"><?= img_tag($p['cover'], $p['title'], '(max-width: 860px) 40vw, 33vw', $i === 0 ? ['loading' => 'eager'] : []) ?></div><?php endif; ?>
          <div class="card-body">
            <span class="card-cat"><time datetime="<?= e(date('c', strtotime($p['published_at']))) ?>"><?= e(Booking::longDate(substr($p['published_at'], 0, 10))) ?></time> · <?= Blog::readingMinutes((string)$p['content']) ?> dk okuma</span>
            <h2 class="post-card-title"><?= e($p['title']) ?></h2>
            <?php if ($p['excerpt']): ?><p><?= e($p['excerpt']) ?></p><?php endif; ?>
            <div class="card-foot"><span class="card-link">Devamını oku <?= icon('arrow', 16) ?></span></div>
          </div>
        </a>
      <?php endforeach; ?>
    </div>
    <?php if ($pages > 1): ?>
      <nav class="pager" aria-label="Sayfalar">
        <?php if ($page > 1): ?><a class="btn btn-outline" href="<?= e(url('blog') . ($page > 2 ? '?sayfa=' . ($page - 1) : '')) ?>" rel="prev">← Daha yeni yazılar</a><?php endif; ?>
        <span class="muted"><?= $page ?> / <?= $pages ?></span>
        <?php if ($page < $pages): ?><a class="btn btn-outline" href="<?= e(url('blog') . '?sayfa=' . ($page + 1)) ?>" rel="next">Daha eski yazılar →</a><?php endif; ?>
      </nav>
    <?php endif; ?>
    <?php endif; ?>
  </div>
</section>
