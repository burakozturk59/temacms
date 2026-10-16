<?php /** @var array $diff @var string $slug @var array $meta */
$total = count($diff['pages']) + count($diff['sections']) + count($diff['items']);
$colls = Theme::collections($slug);
?>
<p><a href="<?= e(admin_url('themes')) ?>">← Temalar & Demolar</a></p>
<?php if (!$total): ?>
<section class="card"><div class="empty"><p><strong>Demonuzla güncelsiniz.</strong></p><p>“<?= e($meta['name']) ?>” demosuna yeni sayfa, bölüm veya öğe eklendiğinde burada listelenir.</p></div></section>
<?php else: ?>
<div class="alert alert-info">“<?= e($meta['name']) ?>” demosunda sitenizde olmayan <strong><?= $total ?> içerik</strong> var. Seçtikleriniz eklenir: <strong>sayfa ve öğeler taslak</strong>, <strong>bölümler gizli</strong> olarak gelir; kontrol edip yayınlarsınız. Mevcut içeriğiniz değişmez.</div>
<form method="post" action="<?= e(admin_url('themes/sync')) ?>" class="sync-form"><?= csrf_field() ?>
  <?php if ($diff['pages']): ?>
  <section class="card">
    <h2>Yeni sayfalar</h2>
    <ul class="sync-list">
      <?php foreach ($diff['pages'] as $p): ?>
        <li>
          <label class="check"><input type="checkbox" name="pick[pages][]" value="<?= e($p['slug']) ?>" checked> <span><strong><?= e($p['title']) ?></strong><small class="muted"><?= (int)$p['sections'] ?> bölüm</small></span></label>
          <span class="sync-actions"><a class="btn btn-sm btn-ghost" href="<?= e(url('demo/' . $slug . '/' . $p['slug'])) ?>" target="_blank">Önizle ↗</a><button class="btn btn-sm btn-ghost" formaction="<?= e(admin_url('themes/sync-dismiss')) ?>" name="keys[]" value="page:<?= e($p['slug']) ?>">Bir daha gösterme</button></span>
        </li>
      <?php endforeach; ?>
    </ul>
  </section>
  <?php endif; ?>
  <?php if ($diff['sections']): ?>
  <section class="card">
    <h2>Mevcut sayfalarınıza yeni bölümler</h2>
    <ul class="sync-list">
      <?php foreach ($diff['sections'] as $s): ?>
        <li>
          <label class="check"><input type="checkbox" name="pick[sections][]" value="<?= e($s['uid']) ?>" checked> <span><strong><?= e($s['label']) ?></strong><small class="muted">“<?= e($s['page_title']) ?>” sayfasına</small></span></label>
          <span class="sync-actions"><a class="btn btn-sm btn-ghost" href="<?= e(url('demo/' . $slug . '/' . $s['page_slug'])) ?>" target="_blank">Önizle ↗</a><button class="btn btn-sm btn-ghost" formaction="<?= e(admin_url('themes/sync-dismiss')) ?>" name="keys[]" value="section:<?= e($s['uid']) ?>">Bir daha gösterme</button></span>
        </li>
      <?php endforeach; ?>
    </ul>
  </section>
  <?php endif; ?>
  <?php if ($diff['items']): ?>
  <section class="card">
    <h2>Yeni öğeler</h2>
    <ul class="sync-list">
      <?php foreach ($diff['items'] as $it): ?>
        <li>
          <label class="check"><input type="checkbox" name="pick[items][]" value="<?= e($it['collection'] . '/' . $it['slug']) ?>" checked> <span><strong><?= e($it['title']) ?></strong><small class="muted"><?= e($colls[$it['collection']]['label'] ?? $it['collection']) ?></small></span></label>
          <span class="sync-actions"><button class="btn btn-sm btn-ghost" formaction="<?= e(admin_url('themes/sync-dismiss')) ?>" name="keys[]" value="item:<?= e($it['collection'] . '/' . $it['slug']) ?>">Bir daha gösterme</button></span>
        </li>
      <?php endforeach; ?>
    </ul>
  </section>
  <?php endif; ?>
  <div class="sticky-save">
    <?php foreach (array_merge(array_map(fn($p) => 'page:' . $p['slug'], $diff['pages']), array_map(fn($x) => 'section:' . $x['uid'], $diff['sections']), array_map(fn($i) => 'item:' . $i['collection'] . '/' . $i['slug'], $diff['items'])) as $k): ?><input type="hidden" name="all_keys[]" value="<?= e($k) ?>"><?php endforeach; ?>
    <button class="btn btn-ghost" formaction="<?= e(admin_url('themes/sync-dismiss')) ?>" name="dismiss_all" value="1" data-confirm-click="Listelenen içeriklerin hiçbiri bir daha önerilmesin mi?">Tümünü gizle</button>
    <label class="check"><input type="checkbox" name="download_images" value="1" checked> Görselleri medya kütüphanesine indir</label>
    <button class="btn btn-primary" data-loading="Ekleniyor…">Seçilenleri ekle</button>
  </div>
</form>
<?php endif; ?>
