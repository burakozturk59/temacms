<?php /** @var array $groups @var array $values */ ?>
<form method="post" data-unsaved>
  <?= csrf_field() ?>
  <div class="tabs" data-tabs>
    <div class="tab-bar">
      <?php $i = 0; foreach ($groups as $label => $_): ?><button type="button" class="<?= $i++ === 0 ? 'active' : '' ?>" data-tab="<?= e(slugify($label)) ?>"><?= e($label) ?></button><?php endforeach; ?>
    </div>
    <?php $i = 0; foreach ($groups as $label => $fields): ?>
      <section class="card tab-panel" data-panel="<?= e(slugify($label)) ?>" <?= $i++ === 0 ? '' : 'hidden' ?>>
        <div class="fields-grid"><?= Fields::renderAll($fields, $values, 's') ?></div>
        <?php if ($label === 'KVKK & Çerezler' && Auth::isAdmin()): ?>
          <div class="test-mail">
            <p class="help">Henüz bir aydınlatma metniniz yoksa, site bilgilerinizle doldurulmuş bir taslak sayfa oluşturabilirsiniz. Hukuki danışmanlık yerine geçmez; yayından önce kontrol ettirin.</p>
            <button type="submit" class="btn" form="kvkk-page-form">Örnek aydınlatma metni sayfası oluştur</button>
          </div>
        <?php endif; ?>
        <?php if ($label === 'E-posta (SMTP)'): ?>
          <div class="test-mail">
            <p class="help">Ayarları kaydettikten sonra bir test e-postası göndererek çalıştığını doğrulayın.</p>
            <div class="test-mail-row">
              <input type="email" name="to" form="test-mail-form" placeholder="<?= e(Auth::user()['email'] ?? '') ?>" aria-label="Test e-postasının gönderileceği adres">
              <button type="submit" class="btn" form="test-mail-form">Test e-postası gönder</button>
            </div>
          </div>
        <?php endif; ?>
      </section>
    <?php endforeach; ?>
  </div>
  <div class="sticky-save"><button class="btn btn-primary">Ayarları kaydet</button></div>
</form>
<form method="post" id="kvkk-page-form" action="<?= e(admin_url('settings/kvkk-page')) ?>" hidden><?= csrf_field() ?></form>
<?php if (isset($groups['E-posta (SMTP)'])): ?>
<form method="post" id="test-mail-form" action="<?= e(admin_url('settings/test-mail')) ?>" hidden><?= csrf_field() ?></form>
<?php endif; ?>
