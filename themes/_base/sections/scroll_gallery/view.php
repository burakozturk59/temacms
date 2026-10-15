<?php
$items = array_values(array_filter($s['items'] ?? [], fn($it) => !empty($it['image']) || !empty($it['title'])));
if (!$items) { return; }
$size = in_array($s['card_size'] ?? '', ['large', 'tall'], true) ? $s['card_size'] : 'normal';
?>
<section id="<?= e($section_id) ?>" class="section hscroll hs-<?= e($size) ?> <?= e(section_bg($s)) ?>" data-hscroll style="--n:<?= count($items) ?>">
  <div class="hs-sticky">
    <div class="container"><?= section_head($s + ['head_layout' => 'left']) ?></div>
    <div class="hs-viewport">
      <ul class="hs-track" data-hs-track>
        <?php foreach ($items as $i => $it):
            $href = trim((string)($it['url'] ?? ''));
            $tag = $href !== '' ? 'a' : 'div'; ?>
        <li class="hs-item reveal">
          <<?= $tag ?> class="hs-card"<?= $href !== '' ? ' href="' . e(url($href)) . '"' : '' ?>>
            <?php if (!empty($it['image'])): ?><span class="hs-img"><?= img_tag($it['image'], (string)($it['title'] ?? ''), '(max-width: 860px) 80vw, 40vw') ?></span><?php endif; ?>
            <span class="hs-body">
              <span class="hs-meta"><span class="hs-no"><?= str_pad((string)($i + 1), 2, '0', STR_PAD_LEFT) ?></span><?php if (!empty($it['tag'])): ?><span class="hs-tag"><?= e($it['tag']) ?></span><?php endif; ?></span>
              <?php if (!empty($it['title'])): ?><h3><?= e($it['title']) ?></h3><?php endif; ?>
              <?php if (!empty($it['text'])): ?><p><?= e($it['text']) ?></p><?php endif; ?>
            </span>
          </<?= $tag ?>>
        </li>
        <?php endforeach; ?>
        <?php if (!empty($s['button_text'])): ?>
        <li class="hs-item hs-end reveal"><a class="hs-card hs-cta" href="<?= e(url($s['button_url'] ?? '#')) ?>"><span><?= e($s['button_text']) ?></span><?= icon('arrow', 28) ?></a></li>
        <?php endif; ?>
      </ul>
    </div>
    <div class="container hs-foot" aria-hidden="true"><div class="hs-progress"><i></i></div></div>
  </div>
</section>
