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
<meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover">
<title><?= e($title) ?></title>
<?php if ($desc): ?><meta name="description" content="<?= e($desc) ?>"><?php endif; ?>
<link rel="canonical" href="<?= e(full_url(current_path())) ?>">
<meta property="og:type" content="website">
<meta property="og:title" content="<?= e($title) ?>">
<?php if ($desc): ?><meta property="og:description" content="<?= e($desc) ?>"><?php endif; ?>
<?php if ($image): ?><meta property="og:image" content="<?= e(preg_match('#^https?://#', $image) ? $image : full_url($image)) ?>"><?php endif; ?>
<?php if ($fav): ?><link rel="icon" href="<?= e(img($fav)) ?>"><?php endif; ?>
<meta name="theme-color" content="<?= e(Theme::options()['colors']['bg'] ?? '#ffffff') ?>">
<?php if (DemoPreview::active()): ?><meta name="robots" content="noindex,nofollow"><?php else: ?><link rel="manifest" href="<?= e(url('manifest.webmanifest')) ?>"><?php endif; ?>
<meta name="mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-status-bar-style" content="default">
<meta name="apple-mobile-web-app-title" content="<?= e(setting('app_name', '') ?: setting('site_title')) ?>">
<?php if (!DemoPreview::active()): ?><link rel="apple-touch-icon" href="<?= e(url('app-icon-180.png')) ?>"><?php endif; ?>
<script>(function(d){var r=d.documentElement;r.classList.add('js');if(!matchMedia('(prefers-reduced-motion: reduce)').matches)r.classList.add('intro-pending');setTimeout(function(){if(!r.classList.contains('js-ready'))r.classList.add('js-fallback');r.classList.remove('intro-pending')},2500)})(document)</script>
<?= Theme::headAssets() ?>
<script type="application/ld+json"><?= json_encode($schema, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) ?></script>
</head>
<body class="theme-<?= e($slug) ?><?= mobile_app_enabled() ? ' has-app' : '' ?><?= !empty($meta['overlay']) ? ' header-overlay' : '' ?> <?= e(motion_classes()) ?>">
<a class="skip" href="#main">İçeriğe geç</a>
<?php if (class_exists('Site', false) && Site::maintenance() && Auth::check()): ?>
<div class="maintenance-bar" role="status">Bakım modu açık — ziyaretçiler “<?= e(trim((string)setting('maintenance_title', '')) ?: 'Çok yakında') ?>” sayfasını görüyor. <a href="<?= e(admin_url('settings') . '#bakim-modu') ?>">Ayarlar</a></div>
<style>.maintenance-bar{position:relative;z-index:1000;background:#1f2937;color:#fff;font:500 13px/1.4 system-ui,sans-serif;text-align:center;padding:8px 14px}.maintenance-bar a{color:#fcd34d;margin-left:6px}</style>
<?php endif; ?>
<?= Theme::partial('header') ?>
<main id="main"><?= $content ?></main>
<?= Theme::partial('footer') ?>
<?php if (mobile_app_enabled()): ?><?= Theme::partial('mobile-bar') ?><?php endif; ?>
<?php if ($wa = setting('whatsapp', '')): ?>
<a class="wa-float" href="<?= e(whatsapp_href($wa, 'Merhaba, ' . setting('site_title') . ' web sitenizden ulaşıyorum.')) ?>" target="_blank" rel="noopener" aria-label="WhatsApp ile yazın"><?= icon('whatsapp', 28) ?></a>
<?php endif; ?>
<script src="<?= e(url('themes/_base/assets/app.js')) ?>?v=<?= APP_VERSION ?>" defer></script>
<script src="<?= e(url('themes/_base/assets/base.js')) ?>?v=<?= APP_VERSION ?>" defer></script>
<?php if (!str_contains(motion_classes(), 'motion-off')): ?><script src="<?= e(url('themes/_base/assets/motion.js')) ?>?v=<?= APP_VERSION ?>" defer></script><?php endif; ?>
</body>
</html>
