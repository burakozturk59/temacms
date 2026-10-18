<?php
// Development server router:  php -S localhost:8000 router.php
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$file = __DIR__ . $path;
if (preg_match('#^/(core|storage|admin/views|tests|tools|docs|dist)(/|$)|^/admin/.*\.php$|^/config\.php$|^/themes/.*\.php$|\.(json|lock|log|sql|gz)$#', $path)
    && !preg_match('#^/install/#', $path)) {
    http_response_code(403);
    exit('Forbidden');
}
if (preg_match('#^/uploads/.*\.(php|phtml|phar)$#i', $path)) {
    http_response_code(403);
    exit('Forbidden');
}
if ($path !== '/' && is_file($file)) {
    return false;
}
if (str_starts_with($path, '/install')) {
    $_SERVER['SCRIPT_NAME'] = '/install/index.php';
    require __DIR__ . '/install/index.php';
    return true;
}
$_SERVER['SCRIPT_NAME'] = '/index.php';
require __DIR__ . '/index.php';
