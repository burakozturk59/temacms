<?php $img = img_best($s['image'] ?? '', 1600); $p = setting('phone', ''); ?>
<section id="<?= e($section_id) ?>" class="section cta-section <?= e(section_bg($s)) ?>">
  <div class="container">
    <div class="cta-box reveal <?= $img ? 'has-bg' : '' ?>"<?php if ($img): ?> style="--hero-bg:url('<?= e($img) ?>')"<?php endif; ?>>
      <div>
        <?php if (!empty($s['title'])): ?><h2><?= hl($s['title']) ?></h2><?php endif; ?>
        <?php if (!empty($s['text'])): ?><p><?= nl2br(e($s['text'])) ?></p><?php endif; ?>
      </div>
      <div class="btn-row">
        <?php if (!empty($s['button_text'])): ?><a class="btn btn-light btn-lg" href="<?= e(url($s['button_url'] ?? '#')) ?>"><?= e($s['button_text']) ?></a><?php endif; ?>
        <?php if (($s['show_phone'] ?? '1') === '1' && $p): ?><a class="btn btn-ghost-light btn-lg" href="<?= e(phone_href($p)) ?>"><?= icon('phone', 18) ?> <?= e($p) ?></a><?php endif; ?>
      </div>
    </div>
  </div>
</section>
