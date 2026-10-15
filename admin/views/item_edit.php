<?php /** @var array $coll @var array $item @var array $data @var array $errors */ ?>
<?php foreach ($errors as $er): ?><div class="alert alert-error"><?= e($er) ?></div><?php endforeach; ?>
<?php $base = admin_url('items/' . $coll['key'] . '/edit/' . (int)$item['id']); ?>
<?= render_file(ROOT . '/admin/views/_history_notice.php', ['loaded' => $loaded ?? null, 'pending' => $pending ?? null, 'base' => $base]) ?>
<p><a href="<?= e(admin_url('items/' . $coll['key'])) ?>">← <?= e($coll['label']) ?></a></p>
<form method="post" class="editor" data-preview-url="<?= e(admin_url('items/' . $coll['key'] . '/preview')) ?>" data-preview-id="<?= (int)$item['id'] ?>" data-unsaved<?= $item['id'] ? ' data-autosave="' . e(admin_url('items/' . $coll['key'] . '/autosave/' . (int)$item['id'])) . '"' : '' ?>>
  <?= csrf_field() ?>
  <div class="editor-main">
    <div class="field title-field"><input name="title" value="<?= e($item['title']) ?>" placeholder="<?= e($coll['singular'] ?? 'Başlık') ?> adı" required data-slug-source></div>
    <div class="card"><div class="fields-grid"><?= Fields::renderAll($coll['fields'] ?? [], $data, 'data') ?></div></div>
  </div>
  <aside class="editor-side">
    <div class="card sticky">
      <div class="field"><label>Adres (slug)</label><input name="slug" value="<?= e($item['slug']) ?>" data-slug-target placeholder="otomatik"></div>
      <div class="field"><label>Durum</label>
        <select name="status"><option value="published" <?= $item['status'] === 'published' ? 'selected' : '' ?>>Yayında</option><option value="draft" <?= $item['status'] === 'draft' ? 'selected' : '' ?>>Taslak</option></select>
      </div>
      <?= render_file(ROOT . '/admin/views/_seo_panel.php', ['kind' => 'item', 'id' => (int)$item['id'], 'collection' => $coll['key'], 'seo' => json_decode((string)($item['seo'] ?? ''), true) ?: []]) ?>
      <details class="seo-box">
        <summary>SEO ayarları</summary>
        <div class="seo-advanced"><?= Fields::renderAll(array_slice(Admin::seoFields(true), 1), json_decode((string)($item['seo'] ?? ''), true) ?: [], 'seo') ?></div>
      </details>
      <?= render_file(ROOT . '/admin/views/_history_list.php', ['revisions' => $revisions ?? [], 'loaded' => $loaded ?? null, 'base' => $base]) ?>
      <button class="btn btn-primary btn-block">Kaydet</button>
      <?php if (!empty($coll['detail'])): ?><button type="button" class="btn btn-ghost btn-block" data-live-preview><?= icon('image', 16) ?> Canlı önizleme</button><?php endif; ?>
      <?php if ($item['id'] && !empty($coll['detail'])): ?><a class="btn btn-ghost btn-block" target="_blank" href="<?= e(item_url($coll['key'], $item)) ?>">Görüntüle ↗</a><?php endif; ?>
    </div>
  </aside>
</form>
