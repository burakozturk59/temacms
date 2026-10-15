<?php $img = img_best($s['image'] ?? '', 1600); ?>
<section id="<?= e($section_id) ?>" class="page-header <?= $img ? 'has-bg' : '' ?> <?= e(section_bg($s)) ?>"<?php if ($img): ?> style="--hero-bg:url('<?= e($img) ?>')"<?php endif; ?>>
  <div class="container">
    <h1><?= hl($s['title'] ?? Theme::$currentPage['title'] ?? '') ?></h1>
    <?php if (!empty($s['text'])): ?><p class="lead"><?= e($s['text']) ?></p><?php endif; ?>
    <?php if (($s['show_breadcrumb'] ?? '1') === '1' && Theme::$currentPage && empty(Theme::$currentPage['is_home'])): ?><?= breadcrumb_html(['type' => 'page', 'page' => Theme::$currentPage]) ?><?php endif; ?>
  </div>
</section>
