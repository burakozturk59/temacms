<?php /** @var array $rows @var string $filter @var array $counts */
$labels = ['pending' => 'Onay bekliyor', 'confirmed' => 'Onaylı', 'cancelled' => 'İptal'];
$tabs = ['' => 'Yaklaşan', 'bekleyen' => 'Onay bekleyen (' . $counts['pending'] . ')', 'onayli' => 'Onaylı (' . $counts['confirmed'] . ')', 'iptal' => 'İptal (' . $counts['cancelled'] . ')', 'tumu' => 'Tümü'];
$groups = [];
foreach ($rows as $r) {
    $groups[$r['date']][] = $r;
}
?>
<div class="media-filter">
  <?php foreach ($tabs as $k => $label): ?><a class="chip-link<?= $filter === $k ? ' on' : '' ?>" href="<?= e(admin_url('bookings')) ?><?= $k !== '' ? '?durum=' . $k : '' ?>"><?= e($label) ?></a><?php endforeach; ?>
  <a class="muted small" href="<?= e(admin_url('settings')) ?>#randevu">Çalışma saatleri ve ayarlar</a>
</div>
<?php if (!$groups): ?>
  <div class="card"><div class="empty"><p><strong>Yaklaşan randevu yok.</strong></p><p>İletişim bölümünde form türü "Randevu" ya da "Rezervasyon" seçili sayfalardan gelen talepler burada listelenir.</p></div></div>
<?php endif; ?>
<?php foreach ($groups as $date => $list): ?>
<section class="card booking-day">
  <h2><?= e(Booking::longDate($date)) ?><?= $date === date('Y-m-d') ? ' <span class="badge">Bugün</span>' : '' ?></h2>
  <ul class="booking-list">
    <?php foreach ($list as $b): ?>
      <li id="randevu-<?= (int)$b['id'] ?>" class="is-<?= e($b['status']) ?>">
        <span class="booking-time"><?= e($b['time']) ?></span>
        <span class="booking-who">
          <span><strong><?= e($b['name']) ?></strong><?= $b['service'] ? ' · ' . e($b['service']) : '' ?><?= $b['guests'] ? ' · ' . (int)$b['guests'] . ' kişi' : '' ?></span>
          <small class="muted"><?= e($b['phone'] ?? '') ?><?= $b['phone'] && $b['email'] ? ' · ' : '' ?><?= e($b['email'] ?? '') ?></small>
          <?php if ($b['note'] && $b['note'] !== '—'): ?><small><?= e(excerpt($b['note'], 160)) ?></small><?php endif; ?>
        </span>
        <span class="badge<?= $b['status'] === 'confirmed' ? ' badge-ok' : ($b['status'] === 'cancelled' ? ' badge-muted' : '') ?>"><?= e($labels[$b['status']]) ?></span>
        <span class="booking-actions">
          <?php if ($b['phone']): ?><a class="btn btn-sm btn-ghost" target="_blank" rel="noopener" href="<?= e(whatsapp_href($b['phone'], 'Merhaba ' . $b['name'] . ', ' . Booking::longDate($b['date']) . ' saat ' . $b['time'] . ' randevunuz ' . ($b['status'] === 'cancelled' ? 'iptal edildi.' : 'onaylandı.') . ' — ' . setting('site_title'))) ?>">WhatsApp</a><?php endif; ?>
          <?php foreach (['confirmed' => 'Onayla', 'cancelled' => 'İptal et'] as $st => $btn): if ($b['status'] === $st) { continue; } ?>
            <form method="post" action="<?= e(admin_url('bookings/status/' . (int)$b['id'])) ?>" class="inline"<?= $st === 'cancelled' ? ' data-confirm="Randevu iptal edilsin mi?"' : '' ?>><?= csrf_field() ?>
              <input type="hidden" name="status" value="<?= $st ?>"><input type="hidden" name="durum" value="<?= e($filter) ?>">
              <?php if ($b['email']): ?><input type="hidden" name="notify" value="1"><?php endif; ?>
              <button class="btn btn-sm <?= $st === 'confirmed' ? 'btn-primary' : 'btn-ghost' ?>" title="<?= $b['email'] ? 'Müşteriye e-posta gider' : '' ?>"><?= $btn ?></button>
            </form>
          <?php endforeach; ?>
        </span>
      </li>
    <?php endforeach; ?>
  </ul>
</section>
<?php endforeach; ?>
