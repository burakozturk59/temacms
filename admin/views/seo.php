<?php /** @var array $groups @var array $values @var array $redirects @var array $notFound @var array $audit */
$tabs = array_merge(['Denetim'], array_keys($groups), ['Yönlendirmeler', '404 kayıtları']);
$levels = ['critical' => ['Kritik', 'lvl-critical'], 'warning' => ['Uyarı', 'lvl-warning'], 'info' => ['Öneri', 'lvl-info']];
$codes = Redirects::CODES;
?>
<div class="seo-links">
  <a class="chip-link" href="<?= e(url('sitemap.xml')) ?>" target="_blank">sitemap.xml ↗</a>
  <a class="chip-link" href="<?= e(url('robots.txt')) ?>" target="_blank">robots.txt ↗</a>
  <?php if (setting('llms_enabled', '1') === '1'): ?><a class="chip-link" href="<?= e(url('llms.txt')) ?>" target="_blank">llms.txt ↗</a><?php endif; ?>
  <a class="chip-link" href="https://search.google.com/test/rich-results?url=<?= rawurlencode(full_url('')) ?>" target="_blank" rel="noopener">Zengin sonuç testi ↗</a>
  <?php if (setting('seo_noindex_site', '0') === '1'): ?><span class="badge badge-bad">Site arama motorlarından gizli</span><?php endif; ?>
</div>

<div class="tabs" data-tabs>
  <div class="tab-bar">
    <?php foreach ($tabs as $i => $label): ?>
      <button type="button" class="<?= $i === 0 ? 'active' : '' ?>" data-tab="<?= e(slugify($label)) ?>"><?= e($label) ?>
        <?php if ($label === '404 kayıtları' && $notFound): ?><span class="count-badge"><?= count($notFound) ?></span><?php endif; ?>
      </button>
    <?php endforeach; ?>
  </div>

  <section class="card tab-panel" data-panel="denetim">
    <div class="audit-head">
      <?= SeoAudit::ring($audit['score'], 84) ?>
      <div>
        <h2>SEO sağlığı</h2>
        <p class="muted small">İçerik puanlarının ortalaması ve site geneli sorunlara göre hesaplanır. Her kaydettiğinizde güncellenir.</p>
      </div>
    </div>
    <?php if (!$audit['issues']): ?><div class="alert alert-success">Hiç sorun bulunamadı. Harika!</div><?php endif; ?>
    <div class="audit-list">
      <?php foreach ($audit['issues'] as $iss): [$lvlLabel, $lvlCls] = $levels[$iss['level']]; ?>
        <details class="audit-item <?= $lvlCls ?>"<?= $iss['level'] === 'critical' ? ' open' : '' ?>>
          <summary><span class="lvl"><?= $lvlLabel ?></span><strong><?= e($iss['title']) ?></strong><?php if ($iss['items']): ?><em><?= count($iss['items']) ?></em><?php endif; ?></summary>
          <div class="audit-body">
            <p><?= e($iss['detail']) ?></p>
            <?php if ($iss['items']): ?>
              <ul><?php foreach (array_slice($iss['items'], 0, 30) as $it): ?><li><a href="<?= e($it['link']) ?>"><?= e($it['label']) ?></a></li><?php endforeach; ?></ul>
            <?php endif; ?>
            <?php if ($iss['link']): ?><a class="btn btn-sm" href="<?= e($iss['link']) ?>" data-goto-tab>Düzelt →</a><?php endif; ?>
          </div>
        </details>
      <?php endforeach; ?>
    </div>
    <?php if ($audit['ok']): ?>
      <ul class="audit-ok"><?php foreach ($audit['ok'] as $o): ?><li>✓ <?= e($o) ?></li><?php endforeach; ?></ul>
    <?php endif; ?>
  </section>

  <form method="post" data-unsaved>
    <?= csrf_field() ?>
    <input type="hidden" name="_tab" value="genel" data-current-tab>
    <?php foreach ($groups as $label => $fields): ?>
      <section class="card tab-panel" data-panel="<?= e(slugify($label)) ?>" hidden>
        <?php if ($label === 'Genel'): ?>
          <div class="serp-preview" aria-label="Google önizlemesi">
            <small>Ana sayfanın Google'daki görünümü</small>
            <div class="serp-url"><?= e(preg_replace('#^https?://#', '', full_url(''))) ?></div>
            <div class="serp-title" data-serp-title><?= e(Seo::title(['type' => 'home'])) ?></div>
            <div class="serp-desc" data-serp-desc><?= e(Seo::description(['type' => 'home'])) ?></div>
          </div>
        <?php endif; ?>
        <?php if ($label === 'Sitemap & Robots' && setting('indexnow_enabled', '0') === '1' && setting('indexnow_key', '')): ?>
          <p class="help">IndexNow anahtarı: <code><?= e(setting('indexnow_key')) ?></code> · <a href="<?= e(url(setting('indexnow_key') . '.txt')) ?>" target="_blank">doğrulama dosyası ↗</a></p>
        <?php endif; ?>
        <div class="fields-grid"><?= Fields::renderAll($fields, $values, 's') ?></div>
        <div class="actions"><button class="btn btn-primary">Kaydet</button></div>
      </section>
    <?php endforeach; ?>
  </form>

  <section class="card tab-panel" data-panel="yonlendirmeler" hidden>
    <h2>Yeni yönlendirme</h2>
    <p class="muted small">Yayındaki bir sayfanın veya ürünün adresini değiştirdiğinizde 301 yönlendirmesi otomatik eklenir.</p>
    <form method="post" action="<?= e(admin_url('seo/redirect')) ?>" class="redirect-form" data-redirect-form>
      <?= csrf_field() ?>
      <input type="hidden" name="id" value="">
      <div class="field"><label>Eski adres</label><input name="source" required placeholder="/eski-sayfa veya tam adres"></div>
      <div class="field"><label>Yeni adres</label><input name="target" placeholder="/yeni-sayfa veya https://…"></div>
      <div class="field"><label>Tür</label><select name="code"><?php foreach ($codes as $c => $l): ?><option value="<?= $c ?>"><?= e($l) ?></option><?php endforeach; ?></select></div>
      <div class="field field-btn"><button class="btn btn-primary">Kaydet</button></div>
    </form>
    <?php if ($redirects): ?>
    <div class="table-card" style="margin-top:20px">
      <table class="table">
        <thead><tr><th>Eski adres</th><th>Yeni adres</th><th>Tür</th><th>Tıklama</th><th></th></tr></thead>
        <tbody>
        <?php foreach ($redirects as $r): ?>
          <tr>
            <td><code>/<?= e($r['source']) ?></code></td>
            <td><?= $r['code'] == 410 ? '<span class="muted">—</span>' : '<code>' . e(preg_match('#^https?://#', $r['target']) ? $r['target'] : '/' . $r['target']) . '</code>' ?></td>
            <td><span class="badge<?= $r['code'] == 301 ? '' : ' badge-muted' ?>"><?= (int)$r['code'] ?></span></td>
            <td class="muted"><?= (int)$r['hits'] ?><?= $r['last_hit'] ? ' · ' . e(date('d.m.Y', strtotime($r['last_hit']))) : '' ?></td>
            <td class="right nowrap">
              <button type="button" class="btn btn-sm btn-ghost" data-edit-redirect='<?= e(json_encode(['id' => $r['id'], 'source' => '/' . $r['source'], 'target' => $r['target'] === '' || preg_match('#^https?://#', $r['target']) ? $r['target'] : '/' . $r['target'], 'code' => (int)$r['code']])) ?>'>Düzenle</button>
              <form method="post" action="<?= e(admin_url('seo/redirect-delete/' . $r['id'])) ?>" class="inline" data-confirm="Yönlendirme silinsin mi?"><?= csrf_field() ?><button class="btn btn-sm btn-danger">Sil</button></form>
            </td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <?php else: ?><p class="muted" style="margin-top:16px">Henüz yönlendirme yok.</p><?php endif; ?>
  </section>

  <section class="card tab-panel" data-panel="404-kayitlari" hidden>
    <div class="card-head">
      <div><h2>Bulunamayan sayfalar</h2><p class="muted small">Ziyaretçilerin ve arama motorlarının ulaşamadığı adresler. Doğru sayfaya yönlendirerek ziyaret ve sıralama kaybını önleyin.</p></div>
      <?php if ($notFound): ?><form method="post" action="<?= e(admin_url('seo/404-clear')) ?>" data-confirm="Tüm 404 kayıtları silinsin mi?"><?= csrf_field() ?><button class="btn btn-sm btn-ghost">Tümünü temizle</button></form><?php endif; ?>
    </div>
    <?php if ($notFound): ?>
    <div class="table-card">
      <table class="table">
        <thead><tr><th>Adres</th><th>Gelen yer</th><th>Sayı</th><th>Son</th><th></th></tr></thead>
        <tbody>
        <?php foreach ($notFound as $n): ?>
          <tr>
            <td><code>/<?= e($n['path']) ?></code></td>
            <td class="muted small"><?= e($n['referrer'] ? mb_strimwidth($n['referrer'], 0, 48, '…') : '—') ?></td>
            <td><strong><?= (int)$n['hits'] ?></strong></td>
            <td class="muted nowrap"><?= e(date('d.m.Y H:i', strtotime($n['last_seen']))) ?></td>
            <td class="right nowrap">
              <button type="button" class="btn btn-sm btn-primary" data-redirect-404="/<?= e($n['path']) ?>">Yönlendir</button>
              <form method="post" action="<?= e(admin_url('seo/404-clear/' . $n['id'])) ?>" class="inline"><?= csrf_field() ?><button class="btn btn-sm btn-ghost" title="Sil">✕</button></form>
            </td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <?php else: ?><p class="muted">Kayıt yok — harika.</p><?php endif; ?>
  </section>
</div>

<script>
(() => {
  // open the tab named in the URL hash and remember the active one for the redirect after saving
  const show = name => { const b = document.querySelector('[data-tab="' + name + '"]'); if (b) b.click(); };
  if (location.hash) show(decodeURIComponent(location.hash.slice(1)));
  // "Düzelt" links pointing at another tab of this page
  document.addEventListener('click', e => {
    const a = e.target.closest('[data-goto-tab]');
    if (a && a.pathname === location.pathname && a.hash) { e.preventDefault(); show(a.hash.slice(1)); window.scrollTo({ top: 0, behavior: 'smooth' }); }
  });
  document.querySelectorAll('[data-tab]').forEach(b => b.addEventListener('click', () => {
    const f = document.querySelector('[data-current-tab]'); if (f) f.value = b.dataset.tab;
    history.replaceState(null, '', '#' + b.dataset.tab);
  }));
  const form = document.querySelector('[data-redirect-form]');
  const fill = (d) => { show('yonlendirmeler'); form.id.value = d.id || ''; form.source.value = d.source || ''; form.target.value = d.target || ''; form.code.value = d.code || 301; form.target.focus(); form.scrollIntoView({ block: 'center' }); };
  document.addEventListener('click', e => {
    const ed = e.target.closest('[data-edit-redirect]'); if (ed) fill(JSON.parse(ed.dataset.editRedirect));
    const nf = e.target.closest('[data-redirect-404]'); if (nf) fill({ source: nf.dataset.redirect404 });
  });
})();
</script>
