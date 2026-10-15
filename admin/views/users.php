<?php /** @var array $rows */ ?>
<div class="toolbar"><p class="muted"><strong>Yönetici</strong> her şeye erişir. <strong>Editör</strong> içerik düzenler; tema, demo ve kullanıcı yönetemez.</p><a class="btn btn-primary" href="<?= e(admin_url('users/new')) ?>">+ Yeni kullanıcı</a></div>
<div class="card table-card">
<table class="table">
  <thead><tr><th>Ad</th><th>E-posta</th><th>Rol</th><th>Son giriş</th><th></th></tr></thead>
  <tbody>
  <?php foreach ($rows as $u): ?>
    <tr>
      <td><a class="strong" href="<?= e(admin_url('users/edit/' . $u['id'])) ?>"><?= e($u['name']) ?></a></td>
      <td><?= e($u['email']) ?></td>
      <td><span class="badge<?= $u['role'] === 'admin' ? '' : ' badge-muted' ?>"><?= $u['role'] === 'admin' ? 'Yönetici' : 'Editör' ?></span></td>
      <td class="muted"><?= $u['last_login'] ? e(date('d.m.Y H:i', strtotime($u['last_login']))) : '—' ?></td>
      <td class="right"><?php if ((int)$u['id'] !== (int)Auth::user()['id']): ?><form method="post" action="<?= e(admin_url('users/delete/' . $u['id'])) ?>" class="inline" data-confirm="Kullanıcı silinsin mi?"><?= csrf_field() ?><button class="btn btn-sm btn-danger">Sil</button></form><?php endif; ?></td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table>
</div>
