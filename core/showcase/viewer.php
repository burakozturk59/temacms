<?php
/** @var array $demo @var array $demos */
$idx = array_search($demo['slug'], array_column($demos, 'slug'), true);
$prev = $demos[($idx - 1 + count($demos)) % count($demos)];
$next = $demos[($idx + 1) % count($demos)];
$cta = Showcase::ctaFor($demo);
$src = url('demo/' . $demo['slug'] . '/');
$ico = [
    'desktop' => '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="2" y="4" width="20" height="13" rx="2"/><path d="M8 21h8M12 17v4"/></svg>',
    'tablet' => '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="5" y="2" width="14" height="20" rx="2"/><path d="M11 18h2"/></svg>',
    'mobile' => '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="7" y="2" width="10" height="20" rx="2"/><path d="M11 18h2"/></svg>',
];
?><!doctype html>
<html lang="tr">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title><?= e($demo['name']) ?> — Demo önizleme</title>
<link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap">
<style><?= file_get_contents(CORE . '/showcase/showcase.css') ?></style>
</head>
<body class="sc sc-viewer" data-device="desktop">
<header class="vw-bar">
  <div class="vw-left">
    <a class="vw-back" href="<?= e(url('demolar')) ?>" title="Tüm demolar"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="m15 18-6-6 6-6"/></svg><span>Demolar</span></a>
    <div class="vw-title">
      <strong><?= e($demo['name']) ?></strong>
      <small><?= e($demo['category']) ?><?= $demo['is_new'] ? ' · <em>Yeni</em>' : '' ?></small>
    </div>
  </div>

  <div class="vw-center">
    <div class="vw-devices" role="radiogroup" aria-label="Cihaz">
      <?php foreach (['desktop' => 'Masaüstü', 'tablet' => 'Tablet', 'mobile' => 'Mobil'] as $k => $label): ?>
        <button type="button" data-dev="<?= $k ?>" class="<?= $k === 'desktop' ? 'on' : '' ?>" title="<?= $label ?>" aria-label="<?= $label ?>"><?= $ico[$k] ?></button>
      <?php endforeach; ?>
    </div>
    <?php if (count($demo['pages']) > 1): ?>
    <select class="vw-pages" data-pages aria-label="Sayfa">
      <?php foreach ($demo['pages'] as $p): ?><option value="<?= e(url('demo/' . $demo['slug'] . '/' . $p['slug'])) ?>"><?= e($p['title']) ?></option><?php endforeach; ?>
    </select>
    <?php endif; ?>
  </div>

  <div class="vw-right">
    <?php if (count($demos) > 1): ?>
      <a class="vw-icon" href="<?= e(url('demolar/' . $prev['slug'])) ?>" title="Önceki: <?= e($prev['name']) ?>"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="m15 18-6-6 6-6"/></svg></a>
      <a class="vw-icon" href="<?= e(url('demolar/' . $next['slug'])) ?>" title="Sonraki: <?= e($next['name']) ?>"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="m9 18 6-6-6-6"/></svg></a>
    <?php endif; ?>
    <a class="vw-icon" href="<?= e($src) ?>" target="_blank" rel="noopener" title="Yeni sekmede aç" data-newtab><svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M14 3h7v7M10 14 21 3M21 14v7H3V3h7"/></svg></a>
    <?php if ($cta): ?><a class="sc-btn sc-btn-primary" href="<?= e($cta['href']) ?>"<?= $cta['external'] ? ' target="_blank" rel="noopener"' : ' target="_top"' ?>><?= e($cta['label']) ?></a><?php endif; ?>
  </div>
</header>

<main class="vw-stage">
  <div class="vw-frame" data-frame>
    <div class="vw-loading" data-loading><span></span>Yükleniyor…</div>
    <iframe src="<?= e($src) ?>" title="<?= e($demo['name']) ?> önizleme" data-iframe></iframe>
  </div>
</main>

<script>
(() => {
  const body = document.body, iframe = document.querySelector('[data-iframe]');
  const loading = document.querySelector('[data-loading]'), newtab = document.querySelector('[data-newtab]');
  const pages = document.querySelector('[data-pages]');
  const set = dev => {
    body.dataset.device = dev;
    document.querySelectorAll('[data-dev]').forEach(b => b.classList.toggle('on', b.dataset.dev === dev));
    try { localStorage.setItem('sc-device', dev); } catch (e) {}
  };
  document.querySelectorAll('[data-dev]').forEach(b => b.addEventListener('click', () => set(b.dataset.dev)));
  let saved = null; try { saved = localStorage.getItem('sc-device'); } catch (e) {}
  set(window.innerWidth < 760 ? 'desktop' : (saved || 'desktop'));
  iframe.addEventListener('load', () => {
    loading.hidden = true;
    try { // keep the new-tab link and page picker in sync with navigation inside the demo
      const href = iframe.contentWindow.location.pathname;
      newtab.href = href;
      if (pages) [...pages.options].forEach(o => o.selected = o.value.replace(/\/$/, '') === href.replace(/\/$/, ''));
    } catch (e) {}
  });
  if (pages) pages.addEventListener('change', () => { loading.hidden = false; iframe.src = pages.value; });
  document.addEventListener('keydown', e => {
    if (e.target.closest('select,input')) return;
    if (e.key === '1') set('desktop'); if (e.key === '2') set('tablet'); if (e.key === '3') set('mobile');
  });
})();
</script>
</body>
</html>
