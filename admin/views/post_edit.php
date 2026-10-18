<?php /** @var ?array $post @var array $values @var array $fields */ ?>
<p><a href="<?= e(admin_url('posts')) ?>">← Blog yazıları</a></p>
<form method="post" class="card" data-unsaved>
  <?= csrf_field() ?>
  <div class="fields-grid"><?= Fields::renderAll($fields, $values, 'p') ?></div>
  <div class="sticky-save">
    <?php if ($post): ?><a class="btn btn-ghost" href="<?= e(url('blog/' . $post['slug']) . '?preview=1') ?>" target="_blank">Önizle ↗</a><?php endif; ?>
    <button class="btn btn-primary">Kaydet</button>
  </div>
</form>
