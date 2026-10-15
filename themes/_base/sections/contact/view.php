<?php
$status = $_GET['form'] ?? '';
$msgs = ['ok' => ['success', 'Mesajınız alındı. En kısa sürede dönüş yapacağız.'], 'invalid' => ['error', 'Lütfen adınızı, mesajınızı ve e-posta ya da telefon bilginizi girin.'], 'expired' => ['error', 'Oturum süresi doldu, lütfen tekrar deneyin.'], 'limit' => ['error', 'Çok fazla mesaj gönderildi. Lütfen biraz sonra tekrar deneyin.']];
$subjects = array_filter(array_map('trim', explode("\n", (string)($s['subject_options'] ?? ''))));
$map = setting('map_embed', '');
$back = '/' . current_path();
?>
<section id="<?= e($section_id) ?>" class="section contact <?= e(section_bg($s)) ?>">
  <div class="container">
    <?= section_head($s) ?>
    <div class="contact-grid">
      <div class="contact-info reveal">
        <?php if ($p = setting('phone', '')): ?><a class="info-row" href="<?= e(phone_href($p)) ?>"><span class="feature-icon"><?= icon('phone', 22) ?></span><span><small>Telefon</small><strong><?= e($p) ?></strong></span></a><?php endif; ?>
        <?php if ($w = setting('whatsapp', '')): ?><a class="info-row" href="<?= e(whatsapp_href($w)) ?>" target="_blank" rel="noopener"><span class="feature-icon"><?= icon('whatsapp', 22) ?></span><span><small>WhatsApp</small><strong><?= e($w) ?></strong></span></a><?php endif; ?>
        <?php if ($m = setting('email', '')): ?><a class="info-row" href="mailto:<?= e($m) ?>"><span class="feature-icon"><?= icon('mail', 22) ?></span><span><small>E-posta</small><strong><?= e($m) ?></strong></span></a><?php endif; ?>
        <?php if ($a = setting('address', '')): ?><div class="info-row"><span class="feature-icon"><?= icon('map', 22) ?></span><span><small>Adres</small><strong><?= nl2br(e($a)) ?></strong></span></div><?php endif; ?>
        <?php if ($h = setting('working_hours', '')): ?><div class="info-row"><span class="feature-icon"><?= icon('clock', 22) ?></span><span><small>Çalışma saatleri</small><strong><?= e($h) ?></strong></span></div><?php endif; ?>
      </div>
      <?php if (($s['show_form'] ?? '1') === '1'): ?>
      <form class="contact-form card reveal" id="iletisim-formu" method="post" action="<?= e(url('form/contact')) ?>">
        <h3><?= e($s['form_title'] ?? 'Bize yazın') ?></h3>
        <?php if (DemoPreview::active()): ?><div class="form-alert form-success">Bu bir demo önizlemesidir; form gönderimi kapalıdır.</div><?php endif; ?>
        <?php if (isset($msgs[$status])): ?><div class="form-alert form-<?= $msgs[$status][0] ?>"><?= e($msgs[$status][1]) ?></div><?php endif; ?>
        <?= csrf_field() ?>
        <input type="hidden" name="_back" value="<?= e($back) ?>">
        <input type="hidden" name="_ts" value="<?= time() ?>">
        <div class="hp" aria-hidden="true"><label>Web sitesi<input name="website" tabindex="-1" autocomplete="off"></label></div>
        <div class="form-row">
          <label>Adınız<input name="name" required maxlength="150" autocomplete="name"></label>
          <label>Telefon<input name="phone" type="tel" maxlength="50" autocomplete="tel"></label>
        </div>
        <label>E-posta<input name="email" type="email" maxlength="190" autocomplete="email"></label>
        <?php if ($subjects): ?>
          <label>Konu<select name="subject"><?php foreach ($subjects as $sub): ?><option><?= e($sub) ?></option><?php endforeach; ?></select></label>
        <?php endif; ?>
        <label>Mesajınız<textarea name="message" rows="4" required maxlength="5000"></textarea></label>
        <button class="btn btn-primary btn-block" type="submit"<?= DemoPreview::active() ? ' disabled' : '' ?>><?= e($s['button_text'] ?? 'Gönder') ?></button>
      </form>
      <?php endif; ?>
    </div>
    <?php if (($s['show_map'] ?? '1') === '1' && $map): ?>
      <div class="map reveal"><iframe src="<?= e($map) ?>" loading="lazy" referrerpolicy="no-referrer-when-downgrade" title="Harita" allowfullscreen></iframe></div>
    <?php endif; ?>
  </div>
</section>
