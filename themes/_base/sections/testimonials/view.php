<section id="<?= e($section_id) ?>" class="section testimonials <?= e(section_bg($s)) ?>">
  <div class="container">
    <?= section_head($s) ?>
    <div class="card-grid cols-3">
      <?php foreach ($s['items'] ?? [] as $t): ?>
        <figure class="testimonial reveal">
          <div class="stars" aria-label="<?= (int)($t['rating'] ?? 5) ?> yıldız"><?= str_repeat(icon('star', 16), (int)($t['rating'] ?? 5)) ?></div>
          <blockquote>“<?= e($t['text'] ?? '') ?>”</blockquote>
          <figcaption>
            <?php if (!empty($t['avatar'])): ?><img src="<?= e(img($t['avatar'])) ?>" alt="" loading="lazy"><?php else: ?><span class="avatar-initial"><?= e(mb_substr($t['name'] ?? '?', 0, 1)) ?></span><?php endif; ?>
            <span><strong><?= e($t['name'] ?? '') ?></strong><small><?= e($t['role'] ?? '') ?></small></span>
          </figcaption>
        </figure>
      <?php endforeach; ?>
    </div>
  </div>
</section>
