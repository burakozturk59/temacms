<?php $social = social_links(); ?>
<footer class="site-footer">
  <div class="container footer-grid">
    <div class="footer-brand">
      <a class="site-logo" href="<?= e(url('')) ?>">
        <?php if ($l = setting('logo', '')): ?><img src="<?= e(img($l)) ?>" alt="<?= e(setting('site_title')) ?>"><?php else: ?><span><?= e(setting('site_title')) ?></span><?php endif; ?>
      </a>
      <?php if ($t = setting('footer_text', '')): ?><p><?= nl2br(e($t)) ?></p><?php endif; ?>
      <?php if ($social): ?>
        <div class="social">
          <?php foreach ($social as $k => $v): ?><a href="<?= e($v) ?>" target="_blank" rel="noopener" aria-label="<?= e(ucfirst($k)) ?>"><?= icon($k, 20) ?></a><?php endforeach; ?>
        </div>
      <?php endif; ?>
    </div>
    <?php if ($fm = menu('footer')): ?>
    <div>
      <h4>Bağlantılar</h4>
      <ul class="footer-links">
        <?php foreach ($fm as $m): ?><li><a href="<?= e(url($m['url'] ?? '#')) ?>"><?= e($m['label'] ?? '') ?></a></li><?php endforeach; ?>
      </ul>
    </div>
    <?php endif; ?>
    <div>
      <h4>İletişim</h4>
      <ul class="footer-contact">
        <?php if ($p = setting('phone', '')): ?><li><?= icon('phone', 18) ?><a href="<?= e(phone_href($p)) ?>"><?= e($p) ?></a></li><?php endif; ?>
        <?php if ($m = setting('email', '')): ?><li><?= icon('mail', 18) ?><a href="mailto:<?= e($m) ?>"><?= e($m) ?></a></li><?php endif; ?>
        <?php if ($a = setting('address', '')): ?><li><?= icon('map', 18) ?><span><?= nl2br(e($a)) ?></span></li><?php endif; ?>
        <?php if ($h = setting('working_hours', '')): ?><li><?= icon('clock', 18) ?><span><?= e($h) ?></span></li><?php endif; ?>
      </ul>
    </div>
  </div>
  <div class="container footer-bottom">
    <span>© <?= date('Y') ?> <?= e(setting('site_title')) ?>. Tüm hakları saklıdır.</span>
    <span class="footer-legal">
      <?php if ($pu = Privacy::privacyUrl()): ?><a href="<?= e(url($pu)) ?>">KVKK aydınlatma metni</a><?php endif; ?>
      <?php if (Privacy::bannerEnabled()): ?><a href="#" data-consent-open>Çerez tercihleri</a><?php endif; ?>
    </span>
  </div>
  <div class="footer-wordmark" aria-hidden="true"><span><?= e(setting('app_name', '') ?: setting('site_title')) ?></span></div>
</footer>
