<?php /** @var string $key @var array $schema @var array $sec @var bool $open */
$data = $sec['data'] ?? [];
$summary = '';
foreach (['title', 'heading', 'text'] as $k) {
    if (!empty($data[$k]) && is_string($data[$k])) {
        $summary = excerpt(nohl($data[$k]), 60);
        break;
    }
}
$prefix = "sections[$key]";
?>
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
      <button type="button" class="icon-btn" data-save-preset title="Hazır bölüm olarak kaydet">☆</button>
      <button type="button" class="icon-btn" data-duplicate title="Çoğalt">⧉</button>
      <button type="button" class="icon-btn danger" data-remove-section title="Sil">✕</button>
    </span>
  </div>
  <div class="section-body">
    <input type="hidden" name="<?= e($prefix) ?>[type]" value="<?= e($schema['type']) ?>">
    <input type="hidden" name="<?= e($prefix) ?>[uid]" value="<?= e(valid_section_uid($sec['uid'] ?? null) ? $sec['uid'] : '') ?>" data-section-uid>
    <?php if (!empty($schema['description'])): ?><p class="muted small"><?= e($schema['description']) ?></p><?php endif; ?>
    <div class="fields-grid"><?= Fields::renderAll(Admin::sectionFields($schema), $data, $prefix . '[data]') ?></div>
  </div>
</div>
