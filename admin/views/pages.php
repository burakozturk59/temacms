<?php /** @var array $pages */ ?>
<div class="toolbar">
  <p class="muted">Sayfalar bölümlerden oluşur. Bölüm ekleyip sıralayarak sayfanızı tasarlayın.</p>
  <a class="btn btn-primary" href="<?= e(admin_url('pages/new')) ?>">+ Yeni sayfa</a>
</div>
<div class="card table-card">
<table class="table">
  <thead><tr><th>Başlık</th><th>Adres</th><th>Bölüm</th><th>SEO</th><th>Durum</th><th>Güncelleme</th><th></th></tr></thead>
  <tbody>
  <?php foreach ($pages as $p): $n = count(json_decode($p['sections'], true) ?: []); ?>
    <tr>
      <td><a class="strong" href="<?= e(admin_url('pages/edit/' . $p['id'])) ?>"><?= e($p['title']) ?></a> <?php if ($p['is_home']): ?><span class="badge">Ana sayfa</span><?php endif; ?></td>
      <td><code>/<?= e($p['is_home'] ? '' : $p['slug']) ?></code></td>
      <td><?= $n ?></td>
      <td><?php $ps = json_decode((string)($p['seo'] ?? ''), true) ?: []; ?><?= SeoAnalyzer::badge(isset($ps['score']) ? (int)$ps['score'] : null) ?></td>
      <td><?= $p['status'] === 'published' ? '<span class="badge badge-ok">Yayında</span>' : '<span class="badge badge-muted">Taslak</span>' ?></td>
      <td class="muted"><?= e(date('d.m.Y H:i', strtotime($p['updated_at']))) ?></td>
      <td class="right nowrap">
        <a class="btn btn-sm btn-ghost" href="<?= e(url($p['is_home'] ? '' : $p['slug'])) ?><?= $p['status'] === 'draft' ? '?preview=1' : '' ?>" target="_blank">Gör</a>
        <form method="post" action="<?= e(admin_url('pages/duplicate/' . $p['id'])) ?>" class="inline"><?= csrf_field() ?><button class="btn btn-sm btn-ghost">Kopyala</button></form>
        <?php if (!$p['is_home']): ?>
        <form method="post" action="<?= e(admin_url('pages/delete/' . $p['id'])) ?>" class="inline" data-confirm="“<?= e($p['title']) ?>” sayfası silinsin mi?"><?= csrf_field() ?><button class="btn btn-sm btn-danger">Sil</button></form>
        <?php endif; ?>
      </td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table>
</div>
