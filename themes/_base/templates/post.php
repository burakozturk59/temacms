<?php /** @var array $post */
$others = array_values(array_filter(Blog::latest(4), fn($p) => (int)$p['id'] !== (int)$post['id']));
?>
<article class="section post">
  <div class="container narrow">
    <?= breadcrumb_html(Blog::seoContext($post)) ?>
    <header class="post-head">
      <h1><?= e($post['title']) ?></h1>
      <p class="post-meta muted"><time datetime="<?= e(date('c', strtotime($post['published_at']))) ?>"><?= e(Booking::longDate(substr($post['published_at'], 0, 10))) ?></time> · <?= Blog::readingMinutes((string)$post['content']) ?> dk okuma</p>
      <?php if ($post['excerpt']): ?><p class="lead"><?= e($post['excerpt']) ?></p><?php endif; ?>
    </header>
    <?php if ($post['cover']): preload_image($post['cover'], '(max-width: 860px) 100vw, 820px'); ?>
      <figure class="post-cover"><?= img_tag($post['cover'], $post['title'], '(max-width: 860px) 100vw, 820px', ['loading' => 'eager', 'fetchpriority' => 'high']) ?></figure>
    <?php endif; ?>
    <div class="prose post-body"><?= clean_html((string)$post['content']) ?></div>
    <p class="post-back"><a href="<?= e(url('blog')) ?>">← Tüm yazılar</a></p>
  </div>
</article>
<?php if ($others): ?>
<section class="section bg-light">
  <div class="container">
    <div class="section-head"><h2>Diğer yazılar</h2></div>
    <div class="card-grid cols-3 m-carousel">
      <?php foreach (array_slice($others, 0, 3) as $p): ?>
        <a class="card item-card post-card" href="<?= e(Blog::url($p)) ?>">
          <?php if ($p['cover']): ?><div class="card-img"><?= img_tag($p['cover'], $p['title'], '(max-width: 860px) 82vw, 33vw') ?></div><?php endif; ?>
          <div class="card-body"><h3><?= e($p['title']) ?></h3><span class="card-link">Oku <?= icon('arrow', 16) ?></span></div>
        </a>
      <?php endforeach; ?>
    </div>
  </div>
</section>
<?php endif; ?>
