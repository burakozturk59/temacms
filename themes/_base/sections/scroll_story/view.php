<?php
$steps = array_values(array_filter($s['steps'] ?? [], fn($st) => !empty($st['title']) || !empty($st['text'])));
if (!$steps) { return; }
// every step gets an image: its own, else the previous one, else the section default
$last = $s['image'] ?? '';
foreach ($steps as $i => $st) {
    $last = !empty($st['image']) ? $st['image'] : $last;
    $steps[$i]['_img'] = $last;
}
$frames = array_values(array_unique(array_filter(array_column($steps, '_img'))));
$n = count($steps);
?>
<section id="<?= e($section_id) ?>" class="section story story-img-<?= e(($s['image_position'] ?? '') === 'right' ? 'right' : 'left') ?> <?= e(section_bg($s)) ?>" data-story style="--n:<?= $n ?>">
  <div class="container">
    <?= section_head($s) ?>
    <div class="story-grid">
      <?php if ($frames): ?>
      <div class="story-media" aria-hidden="true">
        <div class="story-frame">
          <?php foreach ($frames as $f => $src): ?><img class="story-img<?= $f === 0 ? ' is-active' : '' ?>" src="<?= e(img($src)) ?>" alt="" loading="lazy" data-frame="<?= $f ?>"><?php endforeach; ?>
          <div class="story-count"><span data-story-now>01</span> / <?= str_pad((string)$n, 2, '0', STR_PAD_LEFT) ?></div>
          <div class="story-bar"><i></i></div>
        </div>
      </div>
      <?php endif; ?>
      <ol class="story-steps">
        <?php foreach ($steps as $i => $st): ?>
        <li class="story-step<?= $i === 0 ? ' is-active' : '' ?>" data-frame="<?= $st['_img'] !== '' ? (int)array_search($st['_img'], $frames, true) : 0 ?>" style="--i:<?= $i ?>">
          <?php if ($st['_img'] !== ''): ?><figure class="story-step-media"><img src="<?= e(img($st['_img'])) ?>" alt="<?= e($st['title'] ?? '') ?>" loading="lazy"></figure><?php endif; ?>
          <div class="story-step-body">
            <span class="story-label"><span class="story-no"><?= str_pad((string)($i + 1), 2, '0', STR_PAD_LEFT) ?></span><?php if (!empty($st['label'])): ?> <?= e($st['label']) ?><?php endif; ?></span>
            <?php if (!empty($st['title'])): ?><h3><?= hl($st['title']) ?></h3><?php endif; ?>
            <?php if (!empty($st['text'])): ?><p><?= nl2br(e($st['text'])) ?></p><?php endif; ?>
          </div>
        </li>
        <?php endforeach; ?>
      </ol>
    </div>
    <?php if (!empty($s['button_text'])): ?><div class="section-foot center"><a class="btn btn-primary" href="<?= e(url($s['button_url'] ?? '#')) ?>"><?= e($s['button_text']) ?><?= icon('arrow', 18) ?></a></div><?php endif; ?>
  </div>
</section>
