<?php
$layout = $s['layout'] ?? 'split';
$raw = (string)($s['image'] ?? '');
$img = $layout === 'cover' ? img_best($raw, 1600) : img($raw);
$heroSizes = '(max-width: 860px) 100vw, 46vw';
if ($index === 0 && $img !== '') { // preload the above-the-fold image (LCP)
    preload_image($raw, $heroSizes, $layout === 'cover');
}
?>
<section id="<?= e($section_id) ?>" class="hero hero-<?= e($layout) ?> hero-h-<?= e($s['height'] ?? 'normal') ?> <?= e(section_bg($s)) ?>"<?php if ($layout === 'cover' && $img): ?> style="--hero-bg:url('<?= e($img) ?>')"<?php endif; ?>>
  <div class="container hero-inner">
    <div class="hero-content">
      <?php if (!empty($s['eyebrow'])): ?><span class="eyebrow"><?= e($s['eyebrow']) ?></span><?php endif; ?>
      <?php if (!empty($s['title'])): ?><<?= $index === 0 ? 'h1' : 'h2' ?> class="hero-title"><?= hl($s['title']) ?></<?= $index === 0 ? 'h1' : 'h2' ?>><?php endif; ?>
      <?php if (!empty($s['text'])): ?><p class="lead"><?= nl2br(e($s['text'])) ?></p><?php endif; ?>
      <?php if (!empty($s['button_text']) || !empty($s['button2_text'])): ?>
      <div class="btn-row">
        <?php if (!empty($s['button_text'])): ?><a class="btn btn-primary btn-lg" href="<?= e(url($s['button_url'] ?? '#')) ?>"><?= e($s['button_text']) ?><?= icon('arrow', 18) ?></a><?php endif; ?>
        <?php if (!empty($s['button2_text'])): ?><a class="btn btn-outline btn-lg" href="<?= e(url($s['button2_url'] ?? '#')) ?>"><?= e($s['button2_text']) ?></a><?php endif; ?>
      </div>
      <?php endif; ?>
      <?php if (!empty($s['badges'])): ?>
      <ul class="hero-badges">
        <?php foreach ($s['badges'] as $b): ?><li><?= icon($b['icon'] ?: 'check', 18) ?><span><?= e($b['text']) ?></span></li><?php endforeach; ?>
      </ul>
      <?php endif; ?>
    </div>
    <?php if ($layout === 'split' && $img): ?>
    <div class="hero-media"><?= img_tag($raw, nohl($s['title'] ?? ''), $heroSizes, $index === 0 ? ['loading' => 'eager', 'fetchpriority' => 'high'] : []) ?>
      <?php if (!empty($s['card_title'])): ?>
        <div class="hero-float">
          <span class="hero-float-icon"><?= icon($s['card_icon'] ?: 'star', 20) ?></span>
          <span><strong><?= e($s['card_title']) ?></strong><?php if (!empty($s['card_text'])): ?><small><?= e($s['card_text']) ?></small><?php endif; ?></span>
        </div>
      <?php endif; ?>
    </div>
    <?php endif; ?>
  </div>
</section>
