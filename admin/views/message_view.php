<?php /** @var array $m */ ?>
<p><a href="<?= e(admin_url('messages')) ?>">← Mesajlar</a></p>
<div class="card message">
  <h2><?= e($m['subject'] ?: 'İletişim formu mesajı') ?></h2>
  <dl class="meta">
    <dt>Gönderen</dt><dd><?= e($m['name']) ?></dd>
    <?php if ($m['email']): ?><dt>E-posta</dt><dd><a href="mailto:<?= e($m['email']) ?>"><?= e($m['email']) ?></a></dd><?php endif; ?>
    <?php if ($m['phone']): ?><dt>Telefon</dt><dd><a href="<?= e(phone_href($m['phone'])) ?>"><?= e($m['phone']) ?></a></dd><?php endif; ?>
    <?php $meta = json_decode((string)($m['meta'] ?? ''), true) ?: []; if (!empty($meta['date'])): ?>
      <dt><?= ($meta['booking'] ?? '') === 'reservation' ? 'Rezervasyon' : 'Randevu' ?></dt><dd><strong><?= e(date('d.m.Y', strtotime($meta['date']))) ?> · <?= e($meta['time'] ?? '') ?></strong><?= isset($meta['guests']) ? ' · ' . (int)$meta['guests'] . ' kişi' : '' ?><?php if (!empty($meta['booking_id'])): ?> · <a href="<?= e(admin_url('bookings')) ?>?durum=tumu#randevu-<?= (int)$meta['booking_id'] ?>">Randevular sayfasında aç</a><?php endif; ?></dd>
    <?php endif; ?>
    <dt>Gönderilme</dt><dd><?= e(date('d.m.Y H:i', strtotime($m['created_at']))) ?></dd>
    <?php if (!empty($meta['consent_at'])): ?><dt>KVKK onayı</dt><dd><?= e(date('d.m.Y H:i', strtotime($meta['consent_at']))) ?></dd><?php endif; ?>
    <dt>Sayfa</dt><dd><?= e($m['page']) ?></dd>
  </dl>
  <div class="message-body"><?= nl2br(e($m['message'])) ?></div>
  <div class="actions">
    <?php if ($m['email']): ?><a class="btn btn-primary" href="mailto:<?= e($m['email']) ?>?subject=<?= rawurlencode('Re: ' . ($m['subject'] ?: setting('site_title'))) ?>">E-postayla yanıtla</a><?php endif; ?>
    <?php if ($m['phone']): ?><a class="btn btn-ghost" href="<?= e(whatsapp_href($m['phone'])) ?>" target="_blank">WhatsApp</a><?php endif; ?>
    <form method="post" action="<?= e(admin_url('messages/delete/' . $m['id'])) ?>" class="inline" data-confirm="Mesaj silinsin mi?"><?= csrf_field() ?><button class="btn btn-danger">Sil</button></form>
  </div>
</div>
