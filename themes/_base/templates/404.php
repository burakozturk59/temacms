<?php
$links = array_filter(menu('header'), fn($m) => trim($m['url'] ?? '') !== '');
$wa = setting('whatsapp', '');
$p = setting('phone', '');
?>
<section class="section notfound">
  <div class="container narrow center">
    <p class="nf-code" aria-hidden="true">404</p>
    <h1>Aradığınız sayfa bulunamadı</h1>
    <p class="lead">Sayfa taşınmış, adı değişmiş ya da kaldırılmış olabilir. Aşağıdaki sayfalardan devam edebilirsiniz.</p>
    <?php if ($links): ?>
      <ul class="nf-links">
        <?php foreach ($links as $m): ?><li><a href="<?= e(url($m['url'])) ?>"><?= icon(menu_icon($m), 18) ?><?= e($m['label'] ?? '') ?></a></li><?php endforeach; ?>
      </ul>
    <?php endif; ?>
    <div class="btn-row nf-actions">
      <a class="btn btn-primary" href="<?= e(url('')) ?>">Ana sayfaya dön<?= icon('arrow', 18) ?></a>
      <?php if ($wa): ?><a class="btn btn-outline" href="<?= e(whatsapp_href($wa, 'Merhaba, sitenizde aradığımı bulamadım.')) ?>" target="_blank" rel="noopener"><?= icon('whatsapp', 18) ?> Bize yazın</a>
      <?php elseif ($p): ?><a class="btn btn-outline" href="<?= e(phone_href($p)) ?>"><?= icon('phone', 18) ?> Bizi arayın</a><?php endif; ?>
    </div>
  </div>
</section>
