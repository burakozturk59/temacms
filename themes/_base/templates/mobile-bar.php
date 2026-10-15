<?php
/* App-style mobile navigation: bottom tab bar + bottom sheet menu. Visible only on small screens. */
$links = menu('header');
$action = mobile_action();
$tabs = array_slice($links, 0, $action ? 3 : 4);
$left = array_slice($tabs, 0, $action ? 2 : 2);
$right = array_slice($tabs, 2);
$tab = function (array $m): string {
    $href = url($m['url'] ?? '#');
    $cur = is_current_url($m['url'] ?? '') ? ' aria-current="page"' : '';
    return '<a class="tab" href="' . e($href) . '"' . $cur . '>' . icon(menu_icon($m), 22) . '<span>' . e(mb_strimwidth((string)($m['label'] ?? ''), 0, 12, '…')) . '</span></a>';
};
$social = social_links();
$address = (string)setting('address', '');
?>
<nav class="tabbar" aria-label="Mobil menü">
  <?php foreach ($left as $m) { echo $tab($m); } ?>
  <?php if ($action): ?>
    <a class="tab tab-main <?= e($action['class']) ?>" href="<?= e($action['href']) ?>"<?= $action['external'] ? ' target="_blank" rel="noopener"' : '' ?>>
      <span class="tab-main-btn"><?= icon($action['icon'], 24) ?></span><span><?= e($action['label']) ?></span>
    </a>
  <?php endif; ?>
  <?php foreach ($right as $m) { echo $tab($m); } ?>
  <button class="tab" type="button" data-sheet-open aria-haspopup="dialog"><?= icon('dots', 22) ?><span>Diğer</span></button>
</nav>

<div class="sheet" id="app-sheet" role="dialog" aria-modal="true" aria-label="Menü" hidden>
  <div class="sheet-backdrop" data-sheet-close></div>
  <div class="sheet-panel" data-sheet-panel>
    <div class="sheet-grip" data-sheet-grip><span></span></div>
    <div class="sheet-head">
      <div class="sheet-brand">
        <?php if ($l = setting('logo', '')): ?><img src="<?= e(img($l)) ?>" alt=""><?php endif; ?>
        <div><strong><?= e(setting('site_title')) ?></strong><?php if ($t = setting('tagline', '')): ?><small><?= e($t) ?></small><?php endif; ?></div>
      </div>
      <button class="sheet-x" type="button" data-sheet-close aria-label="Kapat"><?= icon('x', 20) ?></button>
    </div>

    <div class="sheet-quick">
      <?php if ($p = setting('phone', '')): ?><a href="<?= e(phone_href($p)) ?>"><span><?= icon('phone', 22) ?></span>Ara</a><?php endif; ?>
      <?php if ($w = setting('whatsapp', '')): ?><a href="<?= e(whatsapp_href($w)) ?>" target="_blank" rel="noopener"><span class="is-wa"><?= icon('whatsapp', 22) ?></span>WhatsApp</a><?php endif; ?>
      <?php if ($address !== ''): ?><a href="https://www.google.com/maps/search/?api=1&query=<?= rawurlencode(str_replace("\n", ' ', $address)) ?>" target="_blank" rel="noopener"><span><?= icon('navigate', 22) ?></span>Yol tarifi</a><?php endif; ?>
      <?php if ($m = setting('email', '')): ?><a href="mailto:<?= e($m) ?>"><span><?= icon('mail', 22) ?></span>E-posta</a><?php endif; ?>
    </div>

    <ul class="sheet-links">
      <?php foreach ($links as $m): ?>
        <li><a href="<?= e(url($m['url'] ?? '#')) ?>"<?= is_current_url($m['url'] ?? '') ? ' aria-current="page"' : '' ?>><span class="sheet-ic"><?= icon(menu_icon($m), 20) ?></span><?= e($m['label'] ?? '') ?><?= icon('chevron', 18) ?></a></li>
      <?php endforeach; ?>
    </ul>

    <?php if (($h = setting('working_hours', '')) || $address !== ''): ?>
    <div class="sheet-info">
      <?php if ($h): ?><p><?= icon('clock', 18) ?><span><?= e($h) ?></span></p><?php endif; ?>
      <?php if ($address !== ''): ?><p><?= icon('map', 18) ?><span><?= nl2br(e($address)) ?></span></p><?php endif; ?>
    </div>
    <?php endif; ?>

    <?php if ($social): ?>
      <div class="sheet-social"><?php foreach ($social as $k => $v): ?><a href="<?= e($v) ?>" target="_blank" rel="noopener" aria-label="<?= e(ucfirst($k)) ?>"><?= icon($k, 20) ?></a><?php endforeach; ?></div>
    <?php endif; ?>
  </div>
</div>
