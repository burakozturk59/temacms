<?php
/** @var array $demos */
$cats = array_values(array_unique(array_filter(array_map(fn($d) => $d['category'], $demos))));
sort($cats);
$months = ['', 'Oca', 'Şub', 'Mar', 'Nis', 'May', 'Haz', 'Tem', 'Ağu', 'Eyl', 'Eki', 'Kas', 'Ara'];
$date = fn(int $t) => date('j', $t) . ' ' . $months[(int)date('n', $t)] . ' ' . date('Y', $t);
$isAdmin = INSTALLED && Auth::check();
?><!doctype html>
<html lang="tr">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Demo Vitrini — <?= e(Showcase::brand()) ?></title>
<meta name="description" content="<?= count($demos) ?> hazır web sitesi demosu. Canlı önizleyin, beğendiğinizi seçin.">
<link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap">
<style><?= file_get_contents(CORE . '/showcase/showcase.css') ?></style>
</head>
<body class="sc">
<header class="sc-top">
  <div class="sc-wrap sc-top-in">
    <a class="sc-brand" href="<?= e(url('demolar')) ?>"><span class="sc-mark"><?= e(mb_strtoupper(mb_substr(Showcase::brand(), 0, 1))) ?></span><?= e(Showcase::brand()) ?><small>Demo Vitrini</small></a>
    <nav class="sc-top-nav">
      <?php if ($isAdmin): ?><a href="<?= e(admin_url('themes')) ?>">Yönetim paneli</a><?php endif; ?>
      <?php if (INSTALLED): ?><a href="<?= e(url('')) ?>">Siteye dön</a><?php else: ?><a class="sc-btn sc-btn-dark" href="<?= e(url('install/')) ?>">Kuruluma başla</a><?php endif; ?>
    </nav>
  </div>
</header>

<?php if ($isAdmin && Showcase::visibility() === 'admin'): ?>
  <div class="sc-wrap"><div class="sc-note">Bu vitrin şu an <strong>yalnızca yöneticilere</strong> açık. Ziyaretçilerin de görmesi için <a href="<?= e(admin_url('settings')) ?>">Ayarlar → Demo vitrini</a> bölümünden “Herkese açık” seçin.</div></div>
<?php endif; ?>

<section class="sc-hero">
  <div class="sc-wrap">
    <span class="sc-pill"><i></i><?= count($demos) ?> hazır demo</span>
    <h1>Sektörünüze uygun <em>hazır demolar</em></h1>
    <p>Her demo; sayfaları, içerikleri ve tasarımıyla hazır gelir. Canlı önizleyin, masaüstü ve mobilde nasıl göründüğünü görün.</p>
    <div class="sc-tools">
      <div class="sc-chips" role="tablist" aria-label="Kategori">
        <button class="on" data-cat="">Tümü <span><?= count($demos) ?></span></button>
        <?php foreach ($cats as $c): $n = count(array_filter($demos, fn($d) => $d['category'] === $c)); ?>
          <button data-cat="<?= e($c) ?>"><?= e($c) ?> <span><?= $n ?></span></button>
        <?php endforeach; ?>
      </div>
      <label class="sc-search"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/></svg><input type="search" placeholder="Demo ara…" data-search aria-label="Demo ara"></label>
    </div>
  </div>
</section>

<main class="sc-wrap">
  <?php if (!$demos): ?>
    <div class="sc-empty">Henüz demo yok. <code>themes/</code> klasörüne <code>theme.json</code> ve <code>demo.json</code> içeren bir tema ekleyin.</div>
  <?php endif; ?>
  <div class="sc-grid" data-grid>
    <?php foreach ($demos as $i => $d): $c = $d['options']['colors'] ?? []; ?>
      <article class="sc-card" data-cat="<?= e($d['category']) ?>" data-text="<?= e(mb_strtolower($d['name'] . ' ' . $d['category'] . ' ' . $d['description'])) ?>" style="--i:<?= $i ?>;--p:<?= e($c['primary'] ?? '#333') ?>">
        <a class="sc-shot" href="<?= e(url('demolar/' . $d['slug'])) ?>" aria-label="<?= e($d['name']) ?> canlı önizleme">
          <span class="sc-bar"><i></i><i></i><i></i><b><?= e(parse_url(full_url(''), PHP_URL_HOST)) ?>/<?= e($d['slug']) ?></b></span>
          <span class="sc-img">
            <?php if ($d['preview']): ?><img src="<?= e($d['preview']) ?>" alt="" loading="lazy"><?php else: ?><span class="sc-noimg" style="background:linear-gradient(135deg,<?= e($c['bg'] ?? '#fff') ?> 55%,<?= e($c['primary'] ?? '#333') ?> 55% 80%,<?= e($c['secondary'] ?? '#999') ?> 80%)"></span><?php endif; ?>
            <span class="sc-hover"><span>Canlı önizle <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M5 12h14M12 5l7 7-7 7"/></svg></span></span>
          </span>
        </a>
        <div class="sc-body">
          <div class="sc-row">
            <span class="sc-cat"><?= e($d['category']) ?></span>
            <?php if ($d['is_new']): ?><span class="sc-new">Yeni</span><?php endif; ?>
            <span class="sc-swatch" aria-hidden="true"><?php foreach (['primary', 'secondary', 'accent', 'bg'] as $k): if (!empty($c[$k])): ?><i style="background:<?= e($c[$k]) ?>"></i><?php endif; endforeach; ?></span>
          </div>
          <h2><a href="<?= e(url('demolar/' . $d['slug'])) ?>"><?= e($d['name']) ?></a></h2>
          <p><?= e($d['description']) ?></p>
          <ul class="sc-meta">
            <li><?= count($d['pages']) ?> sayfa</li>
            <?php foreach ($d['collections'] as $col): ?><li><?= e($col['label']) ?></li><?php endforeach; ?>
            <li>v<?= e($d['version']) ?></li>
            <li title="Son güncelleme"><?= e($date($d['updated'])) ?></li>
          </ul>
          <div class="sc-actions">
            <a class="sc-btn sc-btn-dark" href="<?= e(url('demolar/' . $d['slug'])) ?>">Canlı önizle</a>
            <a class="sc-btn sc-btn-ghost" href="<?= e(url('demo/' . $d['slug'] . '/')) ?>" target="_blank" rel="noopener" title="Yeni sekmede aç">Tam ekran ↗</a>
          </div>
        </div>
      </article>
    <?php endforeach; ?>
  </div>
  <p class="sc-none" data-none hidden>Aramanıza uygun demo bulunamadı.</p>
</main>

<footer class="sc-foot sc-wrap">© <?= date('Y') ?> <?= e(Showcase::brand()) ?> · TemaCMS ile hazırlandı</footer>

<script>
(() => {
  const grid = document.querySelector('[data-grid]'), none = document.querySelector('[data-none]');
  const search = document.querySelector('[data-search]');
  let cat = '';
  const apply = () => {
    const q = (search.value || '').toLocaleLowerCase('tr').trim();
    let shown = 0;
    grid.querySelectorAll('.sc-card').forEach(c => {
      const ok = (!cat || c.dataset.cat === cat) && (!q || c.dataset.text.includes(q));
      c.hidden = !ok; if (ok) shown++;
    });
    none.hidden = shown > 0;
  };
  document.querySelectorAll('[data-cat]').forEach(b => b.tagName === 'BUTTON' && b.addEventListener('click', () => {
    document.querySelectorAll('.sc-chips button').forEach(x => x.classList.toggle('on', x === b));
    cat = b.dataset.cat; apply();
  }));
  search.addEventListener('input', apply);
})();
</script>
</body>
</html>
