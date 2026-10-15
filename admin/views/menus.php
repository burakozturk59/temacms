<?php /** @var array $locations @var array $pages */ ?>
<form method="post" data-unsaved>
  <?= csrf_field() ?>
  <div class="grid-2">
    <?php foreach ($locations as $loc => $label): ?>
      <section class="card">
        <h2><?= e($label) ?></h2>
        <?= Fields::renderAll(Admin::menuFields(), ['items' => menu($loc)], "menu[$loc]") ?>
      </section>
    <?php endforeach; ?>
  </div>
  <div class="card">
    <h3>Sayfa adresleri</h3>
    <p class="muted small">Menüye eklemek için adresi kopyalayın. Aynı sayfadaki bir bölüme gitmek için <code>#kimlik</code> kullanın.</p>
    <div class="chips"><?php foreach ($pages as $p): ?><code class="chip" data-copy="/<?= e($p['is_home'] ? '' : $p['slug']) ?>"><?= e($p['title']) ?>: /<?= e($p['is_home'] ? '' : $p['slug']) ?></code><?php endforeach; ?></div>
  </div>
  <div class="sticky-save"><button class="btn btn-primary">Menüleri kaydet</button></div>
</form>
