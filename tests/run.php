<?php
declare(strict_types=1);

/**
 * Zero-dependency test runner:  php tests/run.php [filter]
 * Every tests/*Test.php returns array<string, callable>; the key is the test name.
 */
require dirname(__DIR__) . '/core/cli.php';
error_reporting(E_ALL);
set_error_handler(function (int $no, string $str, string $file, int $line) {
    if (!(error_reporting() & $no)) {
        return false; // silenced with @
    }
    throw new ErrorException($str, 0, $no, $file, $line);
});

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
