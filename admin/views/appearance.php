<?php /** @var array $fields @var array $options @var array $meta */ ?>
<form method="post" data-unsaved>
  <?= csrf_field() ?>
  <div class="grid-2">
    <section class="card">
      <h2>Renkler</h2>
      <p class="muted small">“<?= e($meta['name']) ?>” temasının renk paleti. Değişiklikler tüm siteye uygulanır.</p>
      <div class="fields-grid"><?= Fields::renderAll($fields['colors'] ?? [], $options['colors'] ?? [], 'opt[colors]') ?></div>
    </section>
    <section class="card">
      <h2>Yazı tipleri</h2>
      <div class="fields-grid"><?= Fields::renderAll($fields['fonts'] ?? [], $options['fonts'] ?? [], 'opt[fonts]') ?></div>
      <h2 style="margin-top:24px">Özel CSS</h2>
      <p class="muted small">İleri düzey: temaya ek CSS kuralları.</p>
      <textarea name="custom_css" rows="8" class="code" spellcheck="false"><?= e(setting('custom_css', '')) ?></textarea>
    </section>
  </div>
  <div class="sticky-save">
    <button class="btn btn-ghost" name="reset" value="1" data-confirm-click="Tema varsayılan renk ve yazı tiplerine dönülsün mü?">Varsayılana dön</button>
    <button class="btn btn-primary">Kaydet</button>
  </div>
</form>
