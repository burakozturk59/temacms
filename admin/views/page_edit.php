<?php
/** @var array $page @var array $sections @var array $schemas @var array $errors */
$sectionCard = function (string $key, array $schema, array $sec, bool $open) {
    $data = $sec['data'] ?? [];
    $summary = '';
    foreach (['title', 'heading', 'text'] as $k) {
        if (!empty($data[$k]) && is_string($data[$k])) {
            $summary = excerpt($data[$k], 60);
            break;
        }
    }
    $prefix = "sections[$key]";
    ob_start(); ?>
    <div class="section-card<?= $open ? ' open' : '' ?><?= !empty($sec['hidden']) ? ' is-hidden' : '' ?>" data-section>
      <div class="section-head" data-toggle-section>
        <span class="drag" title="Sürükleyerek sırala">⋮⋮</span>
        <span class="section-icon"><?= icon($schema['icon'] ?? 'tag', 18) ?></span>
        <strong><?= e($schema['label'] ?? $schema['type']) ?></strong>
        <span class="section-sub" data-summary><?= e($summary) ?></span>
        <span class="section-tools">
          <label class="icon-btn" title="Sitede gizle"><input type="checkbox" name="<?= e($prefix) ?>[hidden]" value="1" <?= !empty($sec['hidden']) ? 'checked' : '' ?> data-hide-section hidden><span class="eye">👁</span></label>
          <button type="button" class="icon-btn" data-move="up" title="Yukarı taşı">↑</button>
          <button type="button" class="icon-btn" data-move="down" title="Aşağı taşı">↓</button>
          <button type="button" class="icon-btn" data-duplicate title="Çoğalt">⧉</button>
          <button type="button" class="icon-btn danger" data-remove-section title="Sil">✕</button>
        </span>
      </div>
      <div class="section-body">
        <input type="hidden" name="<?= e($prefix) ?>[type]" value="<?= e($schema['type']) ?>">
        <?php if (!empty($schema['description'])): ?><p class="muted small"><?= e($schema['description']) ?></p><?php endif; ?>
        <div class="fields-grid"><?= Fields::renderAll(Admin::sectionFields($schema), $data, $prefix . '[data]') ?></div>
      </div>
    </div>
    <?php return ob_get_clean();
};
?>
<?php foreach ($errors as $er): ?><div class="alert alert-error"><?= e($er) ?></div><?php endforeach; ?>

<form method="post" class="editor" id="page-form" data-unsaved>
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
      <div class="side-actions">
        <button class="btn btn-primary btn-block">Kaydet</button>
        <?php if ($page['id']): ?><a class="btn btn-ghost btn-block" target="_blank" href="<?= e(url($page['is_home'] ? '' : $page['slug'])) ?>?preview=1">Önizle ↗</a><?php endif; ?>
        <button type="button" class="btn btn-ghost btn-block btn-sm" data-expand-all>Tüm bölümleri aç/kapat</button>
      </div>
    </div>
  </aside>
</form>

<?php foreach ($schemas as $type => $schema): ?>
<template id="tpl-section-<?= e($type) ?>"><?= $sectionCard('__S__', $schema, ['data' => []], true) ?></template>
<?php endforeach; ?>

<div class="modal" id="section-picker" hidden>
  <div class="modal-box">
    <div class="modal-head"><strong>Bölüm ekle</strong><button type="button" class="icon-btn" data-close-modal><?= icon('x', 18) ?></button></div>
    <div class="picker-grid">
      <?php foreach ($schemas as $type => $schema): ?>
        <button type="button" class="picker-item" data-add-section="<?= e($type) ?>">
          <span class="section-icon"><?= icon($schema['icon'] ?? 'tag', 22) ?></span>
          <strong><?= e($schema['label'] ?? $type) ?></strong>
          <small><?= e($schema['description'] ?? '') ?></small>
        </button>
      <?php endforeach; ?>
    </div>
  </div>
</div>
