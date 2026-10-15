<?php /** @var array $groups @var array $values */ ?>
<form method="post" data-unsaved>
  <?= csrf_field() ?>
  <div class="tabs" data-tabs>
    <div class="tab-bar">
      <?php $i = 0; foreach ($groups as $label => $_): ?><button type="button" class="<?= $i++ === 0 ? 'active' : '' ?>" data-tab="<?= e(slugify($label)) ?>"><?= e($label) ?></button><?php endforeach; ?>
    </div>
    <?php $i = 0; foreach ($groups as $label => $fields): ?>
      <section class="card tab-panel" data-panel="<?= e(slugify($label)) ?>" <?= $i++ === 0 ? '' : 'hidden' ?>>
        <div class="fields-grid"><?= Fields::renderAll($fields, $values, 's') ?></div>
      </section>
    <?php endforeach; ?>
  </div>
  <div class="sticky-save"><button class="btn btn-primary">Ayarları kaydet</button></div>
</form>
