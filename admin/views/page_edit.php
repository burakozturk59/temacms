<?php
/** @var array $page @var array $sections @var array $schemas @var array $errors */
$sectionCard = fn(string $key, array $schema, array $sec, bool $open) => Admin::sectionCard($key, $schema, $sec, $open);
?>
<?php foreach ($errors as $er): ?><div class="alert alert-error"><?= e($er) ?></div><?php endforeach; ?>
<?php $base = admin_url('pages/edit/' . (int)$page['id']); ?>
<?= render_file(ROOT . '/admin/views/_history_notice.php', ['loaded' => $loaded ?? null, 'pending' => $pending ?? null, 'base' => $base]) ?>

<form method="post" class="editor" id="page-form" data-preview-url="<?= e(admin_url('pages/preview')) ?>" data-preview-id="<?= (int)$page['id'] ?>" data-unsaved<?= $page['id'] ? ' data-autosave="' . e(admin_url('pages/autosave/' . (int)$page['id'])) . '"' : '' ?>>
  <?= csrf_field() ?>
  <div class="editor-main">
    <div class="field title-field"><input name="title" value="<?= e($page['title']) ?>" placeholder="Sayfa başlığı" required data-slug-source></div>

    <div class="sections" id="sections" data-sortable>
      <?php foreach ($sections as $i => $sec):
          $schema = $schemas[$sec['type'] ?? ''] ?? null;
          if (!$schema) { continue; }
          echo $sectionCard('s' . $i . bin2hex(random_bytes(2)), $schema, $sec, false);
      endforeach; ?>
    </div>
    <div class="empty-sections" <?= $sections ? 'hidden' : '' ?>><p>Bu sayfada henüz bölüm yok.</p></div>
    <button type="button" class="btn btn-add-section" data-open-picker>+ Bölüm ekle</button>
  </div>

  <aside class="editor-side">
    <div class="card sticky">
      <div class="field"><label>Adres (slug)</label><div class="input-prefix"><span>/</span><input name="slug" value="<?= e($page['slug']) ?>" data-slug-target placeholder="otomatik"></div></div>
      <div class="field"><label>Durum</label>
        <select name="status"><option value="published" <?= $page['status'] === 'published' ? 'selected' : '' ?>>Yayında</option><option value="draft" <?= $page['status'] === 'draft' ? 'selected' : '' ?>>Taslak</option></select>
      </div>
      <label class="check"><input type="checkbox" name="is_home" value="1" <?= $page['is_home'] ? 'checked' : '' ?>> Ana sayfa olarak ayarla</label>
      <?= render_file(ROOT . '/admin/views/_seo_panel.php', ['kind' => 'page', 'id' => (int)$page['id'], 'collection' => '', 'seo' => json_decode((string)($page['seo'] ?? ''), true) ?: []]) ?>
      <details class="seo-box">
        <summary>SEO ayarları</summary>
        <div class="field"><label>SEO başlığı</label><input name="meta_title" value="<?= e($page['meta_title']) ?>" maxlength="200" placeholder="Boş = başlık şablonu" data-count="60"><small class="help">Değişkenler: %title% %site% %sep%</small></div>
        <div class="field"><label>Meta açıklama</label><textarea name="meta_description" rows="3" maxlength="300" placeholder="Boş = sayfa metninden otomatik" data-count="160"><?= e($page['meta_description']) ?></textarea></div>
        <div class="seo-advanced"><?= Fields::renderAll(array_slice(Admin::seoFields(false), 1), json_decode((string)($page['seo'] ?? ''), true) ?: [], 'seo') ?></div>
      </details>
      <?= render_file(ROOT . '/admin/views/_history_list.php', ['revisions' => $revisions ?? [], 'loaded' => $loaded ?? null, 'base' => $base]) ?>
      <div class="side-actions">
        <button class="btn btn-primary btn-block">Kaydet</button>
        <button type="button" class="btn btn-ghost btn-block" data-live-preview><?= icon('image', 16) ?> Canlı önizleme</button>
        <?php if ($page['id']): ?><a class="btn btn-ghost btn-block" target="_blank" href="<?= e(url($page['is_home'] ? '' : $page['slug'])) ?>?preview=1">Önizle ↗</a><?php endif; ?>
        <button type="button" class="btn btn-ghost btn-block btn-sm" data-expand-all>Tüm bölümleri aç/kapat</button>
      </div>
    </div>
  </aside>
</form>

<?php foreach ($schemas as $type => $schema): ?>
<template id="tpl-section-<?= e($type) ?>"><?= $sectionCard('__S__', $schema, ['data' => []], true) ?></template>
<?php endforeach; ?>

<?php $presets = Admin::sectionPresets(); ?>
<div class="modal" id="section-picker" hidden data-preset-urls='<?= e(json_encode(['card' => admin_url('pages/preset-card'), 'save' => admin_url('pages/preset-save'), 'delete' => admin_url('pages/preset-delete')])) ?>'>
  <div class="modal-box">
    <div class="modal-head"><strong>Bölüm ekle</strong>
      <div class="seo-tabs picker-tabs"><button type="button" class="on" data-picker-tab="blank">Boş bölüm</button><button type="button" data-picker-tab="presets">Hazır bölümler <span class="muted">(<?= count($presets['demo']) + count($presets['saved']) ?>)</span></button></div>
      <button type="button" class="icon-btn" data-close-modal><?= icon('x', 18) ?></button></div>
    <div class="picker-grid" data-picker-pane="blank">
      <?php foreach ($schemas as $type => $schema): ?>
        <button type="button" class="picker-item" data-add-section="<?= e($type) ?>">
          <span class="section-icon"><?= icon($schema['icon'] ?? 'tag', 22) ?></span>
          <strong><?= e($schema['label'] ?? $type) ?></strong>
          <small><?= e($schema['description'] ?? '') ?></small>
        </button>
      <?php endforeach; ?>
    </div>
    <div class="picker-presets" data-picker-pane="presets" hidden>
      <h4>Kaydettiklerim</h4>
      <div class="picker-grid preset-grid" data-saved-presets>
        <?php foreach ($presets['saved'] as $pr): ?>
          <div class="picker-item preset-item"><button type="button" class="preset-add" data-add-preset="<?= e($pr['id']) ?>"><span class="section-icon"><?= icon($pr['icon'], 22) ?></span><strong><?= e($pr['name']) ?></strong></button><button type="button" class="icon-btn danger" data-delete-preset="<?= e($pr['id']) ?>" title="Sil">✕</button></div>
        <?php endforeach; ?>
        <p class="muted small preset-empty"<?= $presets['saved'] ? ' hidden' : '' ?>>Henüz yok. Bir bölümün araç çubuğundaki ☆ ile kaydedebilirsiniz.</p>
      </div>
      <h4>Tema demosundan</h4>
      <div class="picker-grid preset-grid">
        <?php foreach ($presets['demo'] as $pr): ?>
          <button type="button" class="picker-item" data-add-preset="<?= e($pr['id']) ?>"><span class="section-icon"><?= icon($pr['icon'], 22) ?></span><strong><?= e($pr['name']) ?></strong><small><?= e($pr['page']) ?> sayfasından</small></button>
        <?php endforeach; ?>
      </div>
    </div>
  </div>
</div>
