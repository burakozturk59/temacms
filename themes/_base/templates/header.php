<?php
$logo = setting('logo', '');
$cta = setting('header_cta_text', '');
?>
<header class="site-header" data-header>
  <div class="container header-inner">
    <a class="site-logo" href="<?= e(url('')) ?>">
      <?php if ($logo): ?><img src="<?= e(img($logo)) ?>" alt="<?= e(setting('site_title')) ?>"><?php else: ?><span><?= e(setting('site_title')) ?></span><?php endif; ?>
    </a>
    <nav class="site-nav" id="site-nav" aria-label="Ana menü">
      <ul>
        <?php foreach (menu('header') as $m): ?>
          <li><a href="<?= e(url($m['url'] ?? '#')) ?>"<?= is_current_url($m['url'] ?? '') ? ' aria-current="page"' : '' ?><?= !empty($m['new_tab']) && $m['new_tab'] === '1' ? ' target="_blank" rel="noopener"' : '' ?>><?= e($m['label'] ?? '') ?></a></li>
        <?php endforeach; ?>
      </ul>
      <?php if ($cta): ?><a class="btn btn-primary header-cta" href="<?= e(url(setting('header_cta_url', '#'))) ?>"><?= e($cta) ?></a><?php endif; ?>
    </nav>
    <?php if (Theme::colorScheme() === 'toggle'): ?>
      <button type="button" class="scheme-toggle" data-scheme-toggle aria-label="Koyu / açık tema"><span class="i-moon"><?= icon('moon', 19) ?></span><span class="i-sun"><?= icon('sun', 19) ?></span></button>
    <?php endif; ?>
    <?php if (mobile_app_enabled()): ?>
      <?php if ($p = setting('phone', '')): ?><a class="appbar-action" href="<?= e(phone_href($p)) ?>" aria-label="Hemen ara"><?= icon('phone', 20) ?></a><?php endif; ?>
    <?php else: ?>
    <button class="nav-toggle" type="button" aria-controls="site-nav" aria-expanded="false" aria-label="Menüyü aç" data-nav-toggle><?= icon('menu', 24) ?></button>
    <?php endif; ?>
  </div>
</header>
