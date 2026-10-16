<?php
declare(strict_types=1);

/**
 * Zero-dependency test runner:  php tests/run.php [filter]
 * Every tests/*Test.php returns array<string, callable>; the key is the test name.
 */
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
error_reporting(E_ALL);
set_error_handler(function (int $no, string $str, string $file, int $line) {
    if (!(error_reporting() & $no)) {
        return false; // silenced with @
    }
    throw new ErrorException($str, 0, $no, $file, $line);
});

require CORE . '/load.php';
require __DIR__ . '/lib.php';

$filter = $argv[1] ?? '';
$pass = $fail = 0;
foreach (glob(__DIR__ . '/*Test.php') ?: [] as $file) {
    $suite = basename($file, 'Test.php');
    if ($filter !== '' && stripos($suite, $filter) === false) {
        continue;
    }
    $tests = require $file;
    foreach ($tests as $name => $fn) {
        try {
            $fn();
            $pass++;
            echo "✓ $suite::$name\n";
        } catch (Throwable $ex) {
            $fail++;
            $where = $ex instanceof TestFailure ? '' : ' (' . get_class($ex) . ' ' . str_replace(ROOT . '/', '', $ex->getFile()) . ':' . $ex->getLine() . ')';
            echo "✗ $suite::$name — " . $ex->getMessage() . "$where\n";
        }
    }
}
echo "\n$pass geçti, $fail başarısız\n";
exit($fail ? 1 : 0);
