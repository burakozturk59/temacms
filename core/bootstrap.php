<?php
declare(strict_types=1);

define('ROOT', dirname(__DIR__));
define('CORE', ROOT . '/core');
define('THEMES', ROOT . '/themes');
define('UPLOADS', ROOT . '/uploads');
define('STORAGE', ROOT . '/storage');
define('CONFIG_FILE', ROOT . '/config.php');
define('APP_VERSION', '1.5.0');

mb_internal_encoding('UTF-8');
date_default_timezone_set('Europe/Istanbul');

require CORE . '/helpers.php';
require CORE . '/DB.php';
require CORE . '/Settings.php';
require CORE . '/Auth.php';
require CORE . '/Theme.php';
require CORE . '/Fields.php';
require CORE . '/Media.php';
require CORE . '/Mailer.php';
require CORE . '/Importer.php';
require CORE . '/Exporter.php';
require CORE . '/Schema.php';
require CORE . '/DemoPreview.php';
require CORE . '/Seo.php';
require CORE . '/SeoAnalyzer.php';
require CORE . '/SeoAudit.php';
require CORE . '/Privacy.php';
require CORE . '/Revisions.php';
require CORE . '/Redirects.php';
require CORE . '/Sitemap.php';

$config = is_file(CONFIG_FILE) ? require CONFIG_FILE : null;
define('INSTALLED', is_array($config) && is_file(STORAGE . '/installed.lock'));

if (!empty($config['debug'])) {
    ini_set('display_errors', '1');
    error_reporting(E_ALL);
} else {
    ini_set('display_errors', '0');
}

// Security headers
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: SAMEORIGIN');
header('Referrer-Policy: strict-origin-when-cross-origin');
header('Permissions-Policy: camera=(), microphone=(), geolocation=()');
header_remove('X-Powered-By');

// Hardened session
$secure = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
session_name('tpsid');
session_set_cookie_params([
    'lifetime' => 0,
    'path'     => base_path() . '/',
    'secure'   => $secure,
    'httponly' => true,
    'samesite' => 'Lax',
]);
ini_set('session.use_strict_mode', '1');
ini_set('session.use_only_cookies', '1');
session_start();

if (INSTALLED) {
    DB::connect($config['db']);
    Schema::upgrade($config['db']);
    define('ADMIN_PATH', trim($config['admin_path'] ?? 'yonetim', '/'));
} else {
    define('ADMIN_PATH', 'yonetim');
}
