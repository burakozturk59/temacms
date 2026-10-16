<?php
declare(strict_types=1);

/** Command-line bootstrap (tests/run.php, tools/*.php): constants and core classes, no session, headers or database. */
if (PHP_SAPI !== 'cli') {
    exit("Yalnızca komut satırından çalışır.\n");
}
define('ROOT', dirname(__DIR__));
define('CORE', ROOT . '/core');
define('THEMES', ROOT . '/themes');
define('UPLOADS', ROOT . '/uploads');
define('STORAGE', ROOT . '/storage');
define('CONFIG_FILE', ROOT . '/config.php');
preg_match("/define\\('APP_VERSION',\\s*'([^']+)'\\)/", (string)file_get_contents(CORE . '/bootstrap.php'), $m);
define('APP_VERSION', $m[1] ?? '0.0.0');
define('ADMIN_PATH', 'yonetim');
define('INSTALLED', true);
mb_internal_encoding('UTF-8');
date_default_timezone_set('Europe/Istanbul');
require CORE . '/load.php';
