<?php /** @var array $coll @var array $rows */
$imgField = null;
$extra = null;
foreach ($coll['fields'] ?? [] as $f) {
    if (!$imgField && $f['type'] === 'image') { $imgField = $f['name']; }
    if (!$extra && in_array($f['name'], ['price', 'category'], true)) { $extra = $f; }
}
?>
<div class="toolbar">
  <p class="muted"><?= e($coll['description'] ?? 'Sıralamak için satırları sürükleyin.') ?></p>
  <a class="btn btn-primary" href="<?= e(admin_url('items/' . $coll['key'] . '/new')) ?>">+ Yeni <?= e(mb_strtolower($coll['singular'] ?? 'öğe')) ?></a>
</div>
<div class="card table-card">
<?php if (!$rows): ?>
  <div class="empty"><p>Henüz <?= e(mb_strtolower($coll['label'])) ?> eklenmemiş.</p></div>
<?php else: ?>
<table class="table">
  <thead><tr><th style="width:28px"></th><?php if ($imgField): ?><th style="width:64px"></th><?php endif; ?><th>Başlık</th><?php if ($extra): ?><th><?= e($extra['label']) ?></th><?php endif; ?><?php if (!empty($coll['detail'])): ?><th>SEO</th><?php endif; ?><th>Durum</th><th></th></tr></thead>
  <tbody data-sortable-rows data-sort-url="<?= e(admin_url('items/' . $coll['key'] . '/sort')) ?>">
  <?php foreach ($rows as $r): ?>
    <tr data-id="<?= (int)$r['id'] ?>" draggable="true">
      <td class="drag">⋮⋮</td>
      <?php if ($imgField): ?><td><?php if (!empty($r['data'][$imgField])): ?><img class="thumb" src="<?= e(img($r['data'][$imgField])) ?>" alt="" loading="lazy"><?php endif; ?></td><?php endif; ?>
      <td><a class="strong" href="<?= e(admin_url('items/' . $coll['key'] . '/edit/' . $r['id'])) ?>"><?= e($r['title']) ?></a></td>
      <?php if ($extra): ?><td><?= e($r['data'][$extra['name']] ?? '') ?></td><?php endif; ?>
      <?php if (!empty($coll['detail'])): $is = json_decode((string)($r['seo'] ?? ''), true) ?: []; ?><td><?= SeoAnalyzer::badge(isset($is['score']) ? (int)$is['score'] : null) ?></td><?php endif; ?>
      <td><?= $r['status'] === 'published' ? '<span class="badge badge-ok">Yayında</span>' : '<span class="badge badge-muted">Taslak</span>' ?></td>
      <td class="right nowrap">
        <?php if (!empty($coll['detail'])): ?><a class="btn btn-sm btn-ghost" href="<?= e(item_url($coll['key'], $r)) ?>" target="_blank">Gör</a><?php endif; ?>
        <form method="post" action="<?= e(admin_url('items/' . $coll['key'] . '/delete/' . $r['id'])) ?>" class="inline" data-confirm="“<?= e($r['title']) ?>” silinsin mi?"><?= csrf_field() ?><button class="btn btn-sm btn-danger">Sil</button></form>
      </td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table>
<?php endif; ?>
</div>
