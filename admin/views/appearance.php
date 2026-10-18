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
      <h2 style="margin-top:24px">Koyu mod</h2>
      <?php $hasDark = !empty($meta['options']['dark']); $cs = (string)setting('color_scheme', 'light'); ?>
      <?php if ($hasDark): ?>
        <div class="field">
          <select name="color_scheme">
            <option value="light"<?= $cs === 'light' ? ' selected' : '' ?>>Kapalı (her zaman açık tema)</option>
            <option value="auto"<?= $cs === 'auto' ? ' selected' : '' ?>>Cihaza göre (telefon/bilgisayar koyu moddaysa koyu)</option>
            <option value="toggle"<?= $cs === 'toggle' ? ' selected' : '' ?>>Ziyaretçi seçsin (üst menüde ay/güneş butonu)</option>
          </select>
          <small class="help">Koyu renkler temayla birlikte gelir: <?php foreach ($meta['options']['dark'] as $k => $v): ?><span class="swatch-dot" style="background:<?= e($v) ?>" title="<?= e($k) ?>"></span><?php endforeach; ?></small>
        </div>
      <?php else: ?><p class="muted small">Bu tema koyu renk paleti içermiyor.</p><?php endif; ?>
      <?php if (Auth::isAdmin()): ?>
      <h2 style="margin-top:24px">Özel CSS</h2>
      <p class="muted small">İleri düzey: temaya ek CSS kuralları (yalnızca yöneticiler).</p>
      <textarea name="custom_css" rows="8" class="code" spellcheck="false"><?= e(setting('custom_css', '')) ?></textarea>
      <?php endif; ?>
    </section>
  </div>
  <div class="sticky-save">
    <button class="btn btn-ghost" name="reset" value="1" data-confirm-click="Tema varsayılan renk ve yazı tiplerine dönülsün mü?">Varsayılana dön</button>
    <button class="btn btn-primary">Kaydet</button>
  </div>
</form>
