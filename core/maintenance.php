<?php
/** Maintenance / "coming soon" page shown to visitors while Ayarlar → Bakım modu is on. */
$siteTitle = (string)setting('site_title', '');
$updating = Updater::locked(ROOT);
$title = $updating ? 'Kısa bir bakım yapıyoruz' : (trim((string)setting('maintenance_title', '')) ?: 'Çok yakında');
$message = $updating ? 'Sitemiz güncelleniyor, birkaç dakika içinde yeniden buradayız.' : (trim((string)setting('maintenance_message', '')) ?: 'Sitemiz yenileniyor. Kısa süre sonra yeniden buradayız.');
$logo = (string)setting('logo', '');
$fav = (string)setting('favicon', '');
$phone = (string)setting('phone', '');
$email = (string)setting('email', '');
$wa = (string)setting('whatsapp', '');
?><!doctype html>
<html lang="tr">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="robots" content="noindex">
<title><?= e($title . ($siteTitle !== '' ? ' — ' . $siteTitle : '')) ?></title>
<?php if ($fav): ?><link rel="icon" href="<?= e(img($fav)) ?>"><?php endif; ?>
<?= Theme::fontLinks() ?>
<?= Theme::cssVars() ?>
<style>
*{box-sizing:border-box}
html,body{height:100%;margin:0}
body{display:grid;place-items:center;padding:32px 20px;background:var(--c-bg,#fff);color:var(--c-text,#222);
  font:17px/1.65 var(--f-body,system-ui,sans-serif);text-align:center;-webkit-font-smoothing:antialiased}
main{max-width:560px;width:100%}
.logo{max-height:64px;max-width:220px;margin:0 auto 32px;display:block}
.brand{font:600 20px/1.2 var(--f-heading,inherit);letter-spacing:.02em;margin-bottom:32px;color:var(--c-primary,currentColor)}
.dot{display:inline-block;width:10px;height:10px;border-radius:50%;background:var(--c-accent,var(--c-primary,#888));margin-bottom:22px;
  animation:pulse 2.4s ease-in-out infinite}
@keyframes pulse{50%{transform:scale(1.6);opacity:.45}}
@media (prefers-reduced-motion:reduce){.dot{animation:none}}
h1{font:600 clamp(34px,7vw,56px)/1.1 var(--f-heading,inherit);margin:0 0 16px;color:var(--c-dark,var(--c-text,#111))}
p{margin:0 auto;max-width:46ch;color:var(--c-muted,#666);white-space:pre-line}
.contact{margin-top:36px;padding-top:24px;border-top:1px solid var(--c-border,rgba(0,0,0,.1));display:flex;gap:10px 24px;justify-content:center;flex-wrap:wrap;font-size:15px}
.contact a{color:var(--c-primary,inherit);text-decoration:none;font-weight:500}
.contact a:hover{text-decoration:underline}
</style>
</head>
<body>
<main>
  <?php if ($logo): ?><img class="logo" src="<?= e(img($logo)) ?>" alt="<?= e($siteTitle) ?>"><?php elseif ($siteTitle !== ''): ?><div class="brand"><?= e($siteTitle) ?></div><?php endif; ?>
  <span class="dot" aria-hidden="true"></span>
  <h1><?= e($title) ?></h1>
  <p><?= e($message) ?></p>
  <?php if ($phone || $email || $wa): ?>
  <div class="contact">
    <?php if ($phone): ?><a href="<?= e(phone_href($phone)) ?>"><?= e($phone) ?></a><?php endif; ?>
    <?php if ($email): ?><a href="mailto:<?= e($email) ?>"><?= e($email) ?></a><?php endif; ?>
    <?php if ($wa): ?><a href="<?= e(whatsapp_href($wa)) ?>" target="_blank" rel="noopener">WhatsApp</a><?php endif; ?>
  </div>
  <?php endif; ?>
</main>
</body>
</html>
