<?php
declare(strict_types=1);

require __DIR__ . '/core/bootstrap.php';

$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
$path = rawurldecode($path);
if (base_path() !== '' && str_starts_with($path, base_path())) {
    $path = substr($path, strlen(base_path()));
}
$path = trim($path, '/');

// Demo showcase and live previews work even before installation
if ($path === 'demolar' || str_starts_with($path, 'demolar/') || str_starts_with($path, 'demo/')) {
    require CORE . '/Showcase.php';
    Showcase::dispatch($path);
}

if (!INSTALLED) {
    redirect(url('install/'));
}
if ($path === 'index.php') {
    $path = '';
}

// Admin panel
if ($path === ADMIN_PATH || str_starts_with($path, ADMIN_PATH . '/')) {
    require ROOT . '/admin/router.php';
    exit;
}

require CORE . '/Site.php';
Site::dispatch($path);
