<?php
$items = $s['items'] ?? [];
$card = function (array $t, bool $reveal = true): string {
    $rating = max(1, min(5, (int)($t['rating'] ?? 5)));
    $who = !empty($t['avatar'])
        ? '<img src="' . e(img($t['avatar'])) . '" alt="" loading="lazy">'
        : '<span class="avatar-initial">' . e(mb_substr($t['name'] ?? '?', 0, 1)) . '</span>';
    return '<figure class="testimonial' . ($reveal ? ' reveal' : '') . '">'
        . '<div class="stars" aria-label="' . $rating . ' yıldız">' . str_repeat(icon('star', 16), $rating) . '</div>'
        . '<blockquote>“' . e($t['text'] ?? '') . '”</blockquote>'
        . '<figcaption>' . $who . '<span><strong>' . e($t['name'] ?? '') . '</strong><small>' . e($t['role'] ?? '') . '</small></span></figcaption></figure>';
};
$marquee = ($s['layout'] ?? '') === 'marquee' && count($items) >= 2;
?>
<section id="<?= e($section_id) ?>" class="section testimonials<?= $marquee ? ' testimonials-marquee' : '' ?> <?= e(section_bg($s)) ?>">
  <div class="container">
    <?= section_head($s) ?>
    <?php if (!$marquee): ?>
    <div class="card-grid cols-3"><?php foreach ($items as $t) { echo $card($t); } ?></div>
    <?php endif; ?>
  </div>
  <?php if ($marquee):
      // repeat so each row is comfortably wider than the screen
      $row = $items;
      while (count($row) < 6) { $row = array_merge($row, $items); }
      $rows = [$row, array_reverse($row)];
  ?>
    <div class="tm-rows" aria-label="Müşteri yorumları">
      <?php foreach ($rows as $ri => $r): ?>
        <div class="marquee-viewport tm-row">
          <div class="marquee-track" style="--speed:<?= 30 + count($r) * 6 ?>s<?= $ri ? ';animation-direction:reverse' : '' ?>">
            <div class="marquee-group"<?= $ri ? ' aria-hidden="true"' : '' ?>><?php foreach ($r as $t) { echo $card($t, false); } ?></div>
            <div class="marquee-group" aria-hidden="true"><?php foreach ($r as $t) { echo $card($t, false); } ?></div>
          </div>
        </div>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
</section>
