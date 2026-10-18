<?php
declare(strict_types=1);

/** @var string $path */
header('X-Robots-Tag: noindex, nofollow');
header('Cache-Control: no-store');

require ROOT . '/admin/controllers.php';

$sub = trim(substr($path, strlen(ADMIN_PATH)), '/');
$seg = $sub === '' ? [] : explode('/', $sub);

if (is_post()) {
    csrf_check();
}

$route = $seg[0] ?? '';
if ($route === 'update' && ($seg[1] ?? '') === 'health') {
    Admin::updateHealth();
}
if ($route === 'login') {
    Admin::login();
}
if ($route === 'logout' && is_post()) {
    Auth::logout();
    redirect(admin_url('login'));
}

Auth::require();

$id = isset($seg[2]) ? (int)$seg[2] : 0;
match (true) {
    $route === '' => Admin::dashboard(),

    $route === 'pages' && !isset($seg[1]) => Admin::pages(),
    $route === 'pages' && $seg[1] === 'new' => Admin::pageEdit(0),
    $route === 'pages' && $seg[1] === 'edit' => Admin::pageEdit($id),
    $route === 'pages' && $seg[1] === 'delete' && is_post() => Admin::pageDelete($id),
    $route === 'pages' && $seg[1] === 'duplicate' && is_post() => Admin::pageDuplicate($id),
    $route === 'pages' && $seg[1] === 'autosave' && is_post() => Admin::autosave('page', $id),
    $route === 'pages' && $seg[1] === 'preview' && is_post() => Admin::livePreview('page'),
    $route === 'pages' && $seg[1] === 'preset-card' && is_post() => Admin::presetCard(),
    $route === 'pages' && $seg[1] === 'preset-save' && is_post() => Admin::presetSave(),
    $route === 'pages' && $seg[1] === 'preset-delete' && is_post() => Admin::presetDelete(),

    $route === 'items' && isset($seg[1]) && !isset($seg[2]) => Admin::items($seg[1]),
    $route === 'items' && ($seg[2] ?? '') === 'new' => Admin::itemEdit($seg[1], 0),
    $route === 'items' && ($seg[2] ?? '') === 'edit' => Admin::itemEdit($seg[1], (int)($seg[3] ?? 0)),
    $route === 'items' && ($seg[2] ?? '') === 'delete' && is_post() => Admin::itemDelete($seg[1], (int)($seg[3] ?? 0)),
    $route === 'items' && ($seg[2] ?? '') === 'sort' && is_post() => Admin::itemSort($seg[1]),
    $route === 'items' && ($seg[2] ?? '') === 'autosave' && is_post() => Admin::autosave('item', (int)($seg[3] ?? 0), $seg[1]),
    $route === 'items' && ($seg[2] ?? '') === 'preview' && is_post() => Admin::livePreview('item', $seg[1]),

    $route === 'menus' => Admin::menus(),

    $route === 'media' && !isset($seg[1]) => Admin::media(),
    $route === 'media' && $seg[1] === 'upload' && is_post() => Admin::mediaUpload(),
    $route === 'media' && $seg[1] === 'delete' && is_post() => Admin::mediaDelete($id),
    $route === 'media' && $seg[1] === 'optimize' && is_post() => Admin::mediaOptimize(),
    $route === 'media' && $seg[1] === 'alt' && is_post() => Admin::mediaAlt($id),
    $route === 'media' && $seg[1] === 'crop' && is_post() => Admin::mediaCrop($id),

    $route === 'posts' && !isset($seg[1]) => Admin::posts(),
    $route === 'posts' && $seg[1] === 'new' => Admin::postEdit(0),
    $route === 'posts' && $seg[1] === 'edit' => Admin::postEdit($id),
    $route === 'posts' && $seg[1] === 'delete' && is_post() => Admin::postDelete($id),
    $route === 'bookings' && !isset($seg[1]) => Admin::bookings(),
    $route === 'bookings' && $seg[1] === 'status' && is_post() => Admin::bookingStatus($id),
    $route === 'messages' && !isset($seg[1]) => Admin::messages(),
    $route === 'messages' && $seg[1] === 'view' => Admin::messageView($id),
    $route === 'messages' && $seg[1] === 'delete' && is_post() => Admin::messageDelete($id),

    $route === 'appearance' => Admin::appearance(),
    $route === 'themes' && !isset($seg[1]) => Admin::themes(),
    $route === 'themes' && $seg[1] === 'activate' && is_post() => Admin::themeActivate(),
    $route === 'themes' && $seg[1] === 'export' && is_post() => Admin::themeExport(),
    $route === 'themes' && $seg[1] === 'new' && is_post() => Admin::themeNew(),
    $route === 'themes' && $seg[1] === 'check' && isset($seg[2]) => Admin::themeCheck((string)$seg[2]),
    $route === 'themes' && $seg[1] === 'pack' && isset($seg[2]) && is_post() => Admin::themePack((string)$seg[2]),
    $route === 'themes' && $seg[1] === 'upload' && is_post() => Admin::themeUpload(),
    $route === 'themes' && $seg[1] === 'sync' => Admin::themeSync(),
    $route === 'themes' && $seg[1] === 'sync-dismiss' && is_post() => Admin::themeSyncDismiss(),

    $route === 'seo' && !isset($seg[1]) => Admin::seo(),
    $route === 'seo' && $seg[1] === 'analyze' && is_post() => Admin::seoAnalyze(),
    $route === 'seo' && $seg[1] === 'redirect' && is_post() => Admin::seoRedirectSave(),
    $route === 'seo' && $seg[1] === 'redirect-delete' && is_post() => Admin::seoRedirectDelete($id),
    $route === 'seo' && $seg[1] === '404-clear' && is_post() => Admin::seoNotFoundClear($id),

    $route === 'update' && !isset($seg[1]) => Admin::update(),
    $route === 'update' && $seg[1] === 'check' && is_post() => Admin::updateCheck(),
    $route === 'update' && $seg[1] === 'install' && is_post() => Admin::updateInstall(),
    $route === 'update' && $seg[1] === 'rollback' && isset($seg[2]) && is_post() => Admin::updateRollback((string)$seg[2]),
    $route === 'update' && $seg[1] === 'backup-now' && is_post() => Admin::backupNow(),
    $route === 'update' && $seg[1] === 'backup-download' && isset($seg[2]) && is_post() => Admin::backupDownload((string)$seg[2]),
    $route === 'update' && $seg[1] === 'backup-restore' && isset($seg[2]) && is_post() => Admin::backupRestore((string)$seg[2]),

    $route === 'settings' && ($seg[1] ?? '') === 'test-mail' && is_post() => Admin::settingsTestMail(),
    $route === 'settings' && ($seg[1] ?? '') === 'kvkk-page' && is_post() => Admin::settingsKvkkPage(),
    $route === 'settings' => Admin::settings(),

    $route === 'users' && !isset($seg[1]) => Admin::users(),
    $route === 'users' && $seg[1] === 'new' => Admin::userEdit(0),
    $route === 'users' && $seg[1] === 'edit' => Admin::userEdit($id),
    $route === 'users' && $seg[1] === 'delete' && is_post() => Admin::userDelete($id),
    $route === 'profile' => Admin::userEdit((int)Auth::user()['id'], true),

    default => Admin::notFound(),
};
