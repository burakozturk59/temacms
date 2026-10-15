<?php
/** @var string $content @var array $meta */
$title = $meta['title'] ?? setting('site_title');
$desc = $meta['description'] ?? setting('meta_description');
$image = $meta['image'] ?? '';
$fav = setting('favicon', '');
$slug = Theme::active();
$schema = array_filter([
    '@context' => 'https://schema.org',
    '@type' => Theme::meta()['schema_type'] ?? 'LocalBusiness',
    'name' => setting('site_title'),
    'description' => setting('meta_description'),
    'telephone' => setting('phone'),
    'email' => setting('email'),
    'address' => setting('address'),
    'openingHours' => setting('working_hours'),
    'url' => full_url(''),
    'image' => setting('logo') ? full_url(setting('logo')) : null,
]);
?><!doctype html>
<html lang="tr">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title><?= e($title) ?></title>
<?php if ($desc): ?><meta name="description" content="<?= e($desc) ?>"><?php endif; ?>
<link rel="canonical" href="<?= e(full_url(current_path())) ?>">
<meta property="og:type" content="website">
<meta property="og:title" content="<?= e($title) ?>">
<?php if ($desc): ?><meta property="og:description" content="<?= e($desc) ?>"><?php endif; ?>
<?php if ($image): ?><meta property="og:image" content="<?= e(preg_match('#^https?://#', $image) ? $image : full_url($image)) ?>"><?php endif; ?>
<?php if ($fav): ?><link rel="icon" href="<?= e(img($fav)) ?>"><?php endif; ?>
<meta name="theme-color" content="<?= e(Theme::options()['colors']['primary'] ?? '#000') ?>">
<?= Theme::headAssets() ?>
<script type="application/ld+json"><?= json_encode($schema, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) ?></script>
</head>
<body class="theme-<?= e($slug) ?>">
<a class="skip" href="#main">İçeriğe geç</a>
<?= Theme::partial('header') ?>
<main id="main"><?= $content ?></main>
<?= Theme::partial('footer') ?>
<?php if ($wa = setting('whatsapp', '')): ?>
<a class="wa-float" href="<?= e(whatsapp_href($wa, 'Merhaba, ' . setting('site_title') . ' web sitenizden ulaşıyorum.')) ?>" target="_blank" rel="noopener" aria-label="WhatsApp ile yazın"><?= icon('whatsapp', 28) ?></a>
<?php endif; ?>
<script src="<?= e(url('themes/_base/assets/base.js')) ?>?v=<?= APP_VERSION ?>" defer></script>
</body>
</html>
