<?php /** @var array $rows */ ?>
<div class="card table-card">
<?php if (!$rows): ?><div class="empty"><p>Henüz mesaj yok.</p></div><?php else: ?>
<table class="table">
  <thead><tr><th>Gönderen</th><th>İletişim</th><th>Mesaj</th><th>Tarih</th><th></th></tr></thead>
  <tbody>
  <?php foreach ($rows as $m): ?>
    <tr class="<?= $m['is_read'] ? '' : 'unread' ?>">
      <td><a class="strong" href="<?= e(admin_url('messages/view/' . $m['id'])) ?>"><?= e($m['name']) ?></a>
        <?php $meta = json_decode((string)($m['meta'] ?? ''), true) ?: []; if (!empty($meta['date'])): ?><br><span class="badge"><?= ($meta['booking'] ?? '') === 'reservation' ? 'Rezervasyon' : 'Randevu' ?> · <?= e(date('d.m', strtotime($meta['date']))) ?> <?= e($meta['time'] ?? '') ?><?= isset($meta['guests']) ? ' · ' . (int)$meta['guests'] . ' kişi' : '' ?></span><?php endif; ?></td>
      <td class="muted"><?= e($m['email'] ?? '') ?><br><?= e($m['phone'] ?? '') ?></td>
      <td><?= e(excerpt($m['message'], 80)) ?></td>
      <td class="muted nowrap"><?= e(date('d.m.Y H:i', strtotime($m['created_at']))) ?></td>
      <td class="right"><form method="post" action="<?= e(admin_url('messages/delete/' . $m['id'])) ?>" class="inline" data-confirm="Mesaj silinsin mi?"><?= csrf_field() ?><button class="btn btn-sm btn-danger">Sil</button></form></td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table>
<?php endif; ?>
</div>
