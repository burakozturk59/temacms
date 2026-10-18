<?php
$status = $_GET['form'] ?? '';
$msgs = ['ok' => ['success', 'Mesajınız alındı. En kısa sürede dönüş yapacağız.'], 'invalid' => ['error', 'Lütfen işaretli alanları kontrol edin.'], 'expired' => ['error', 'Oturum süresi doldu, lütfen tekrar deneyin.'], 'limit' => ['error', 'Çok fazla mesaj gönderildi. Lütfen biraz sonra tekrar deneyin.']];
$subjects = array_filter(array_map('trim', explode("\n", (string)($s['subject_options'] ?? ''))));
$map = (string)setting('map_embed', '');
$map = valid_map_embed($map) ? $map : '';
$back = '/' . current_path();
$booking = in_array($s['booking'] ?? '', ['appointment', 'reservation'], true) ? $s['booking'] : 'none';
$privacy = Privacy::privacyUrl();
$fid = 'f-' . $section_id;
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
      <form class="contact-form card reveal" id="iletisim-formu" method="post" action="<?= e(url('form/contact')) ?>" novalidate data-ajax-form<?php if ($booking !== 'none' && Booking::managed() && !DemoPreview::active()): ?> data-slots="<?= e(url('form/slots')) ?>"<?php endif; ?>>
        <h3><?= e($s['form_title'] ?? 'Bize yazın') ?></h3>
        <?php if (DemoPreview::active()): ?><div class="form-alert form-success">Bu bir demo önizlemesidir; form gönderimi kapalıdır.</div><?php endif; ?>
        <div class="form-alert<?= isset($msgs[$status]) ? ' form-' . $msgs[$status][0] : '' ?>" role="status" aria-live="polite" data-form-status<?= isset($msgs[$status]) ? '' : ' hidden' ?>><?= isset($msgs[$status]) ? e($msgs[$status][1]) : '' ?></div>
        <?= csrf_field() ?>
        <input type="hidden" name="_back" value="<?= e($back) ?>">
        <input type="hidden" name="_ts" value="<?= time() ?>">
        <input type="hidden" name="_booking" value="<?= e($booking) ?>">
        <div class="hp" aria-hidden="true"><label>Web sitesi<input name="website" tabindex="-1" autocomplete="off"></label></div>
        <div class="form-row">
          <div class="ff"><label for="<?= $fid ?>-name">Adınız <span aria-hidden="true">*</span></label><input id="<?= $fid ?>-name" name="name" required maxlength="150" autocomplete="name" aria-describedby="<?= $fid ?>-name-err"><small class="ff-err" id="<?= $fid ?>-name-err"></small></div>
          <div class="ff"><label for="<?= $fid ?>-phone">Telefon</label><input id="<?= $fid ?>-phone" name="phone" type="tel" maxlength="50" autocomplete="tel" inputmode="tel" aria-describedby="<?= $fid ?>-phone-err"><small class="ff-err" id="<?= $fid ?>-phone-err"></small></div>
        </div>
        <div class="ff"><label for="<?= $fid ?>-email">E-posta</label><input id="<?= $fid ?>-email" name="email" type="email" maxlength="190" autocomplete="email" aria-describedby="<?= $fid ?>-email-err"><small class="ff-err" id="<?= $fid ?>-email-err"></small></div>
        <?php if ($booking !== 'none'): ?>
          <div class="form-row form-row-<?= $booking === 'reservation' ? '3' : '2' ?>">
            <div class="ff"><label for="<?= $fid ?>-date">Tarih <span aria-hidden="true">*</span></label><input id="<?= $fid ?>-date" name="date" type="date" required min="<?= date('Y-m-d') ?>"<?php if (Booking::managed()): ?> max="<?= date('Y-m-d', strtotime('+' . Booking::config()['max_days'] . ' days')) ?>"<?php endif; ?> aria-describedby="<?= $fid ?>-date-err"><small class="ff-err" id="<?= $fid ?>-date-err"></small></div>
            <div class="ff"><label for="<?= $fid ?>-time">Saat <span aria-hidden="true">*</span></label><input id="<?= $fid ?>-time" name="time" type="time" required step="900" aria-describedby="<?= $fid ?>-time-err"><small class="ff-err" id="<?= $fid ?>-time-err"></small></div>
            <?php if ($booking === 'reservation'): ?>
              <div class="ff"><label for="<?= $fid ?>-guests">Kişi sayısı <span aria-hidden="true">*</span></label><input id="<?= $fid ?>-guests" name="guests" type="number" required min="1" max="50" value="2" inputmode="numeric" aria-describedby="<?= $fid ?>-guests-err"><small class="ff-err" id="<?= $fid ?>-guests-err"></small></div>
            <?php endif; ?>
          </div>
        <?php endif; ?>
        <?php if ($subjects): ?>
          <div class="ff"><label for="<?= $fid ?>-subject">Konu</label><select id="<?= $fid ?>-subject" name="subject"><?php foreach ($subjects as $sub): ?><option><?= e($sub) ?></option><?php endforeach; ?></select></div>
        <?php endif; ?>
        <div class="ff"><label for="<?= $fid ?>-message"><?= $booking === 'none' ? 'Mesajınız' : 'Notunuz' ?><?= $booking === 'none' ? ' <span aria-hidden="true">*</span>' : '' ?></label><textarea id="<?= $fid ?>-message" name="message" rows="4"<?= $booking === 'none' ? ' required' : '' ?> maxlength="5000" aria-describedby="<?= $fid ?>-message-err"></textarea><small class="ff-err" id="<?= $fid ?>-message-err"></small></div>
        <?php if (Privacy::formConsent()): ?>
          <div class="ff ff-check"><label><input type="checkbox" name="consent" value="1" required aria-describedby="<?= $fid ?>-consent-err"> <span><?php if ($privacy): ?><a href="<?= e(url($privacy)) ?>" target="_blank">KVKK aydınlatma metnini</a><?php else: ?>KVKK aydınlatma metnini<?php endif; ?> okudum, bilgilerimin bu talep için işlenmesini kabul ediyorum.</span></label><small class="ff-err" id="<?= $fid ?>-consent-err"></small></div>
        <?php endif; ?>
        <p class="form-note muted small">Telefon veya e-postadan en az birini yazın; size buradan döneceğiz.</p>
        <button class="btn btn-primary btn-block" type="submit"<?= DemoPreview::active() ? ' disabled' : '' ?>><span class="btn-label"><?= e($s['button_text'] ?? 'Gönder') ?></span><span class="btn-spinner" aria-hidden="true"></span></button>
      </form>
      <?php endif; ?>
    </div>
    <?php if (($s['show_map'] ?? '1') === '1' && $map): ?>
      <div class="map reveal"><iframe src="<?= e($map) ?>" loading="lazy" referrerpolicy="no-referrer-when-downgrade" title="Harita" sandbox="allow-scripts allow-same-origin allow-popups allow-popups-to-escape-sandbox" allowfullscreen></iframe></div>
    <?php endif; ?>
  </div>
</section>
