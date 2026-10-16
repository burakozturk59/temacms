<?php
declare(strict_types=1);

/** Tiny assertion helpers for tests/run.php. A failed assertion throws TestFailure. */
final class TestFailure extends RuntimeException
{
}

function eq(mixed $expected, mixed $actual, string $msg = ''): void
{
    if ($expected !== $actual) {
        throw new TestFailure(($msg !== '' ? "$msg: " : '') . 'beklenen ' . var_export($expected, true) . ', gelen ' . var_export($actual, true));
    }
}

function ok(bool $cond, string $msg = ''): void
{
    if (!$cond) {
        throw new TestFailure($msg !== '' ? $msg : 'koşul sağlanmadı');
    }
}

function throws(callable $fn, string $class = Throwable::class): Throwable
{
    try {
        $fn();
    } catch (TestFailure $f) {
        throw $f;
    } catch (Throwable $ex) {
        if ($ex instanceof $class) {
            return $ex;
        }
        throw new TestFailure("$class bekleniyordu, " . get_class($ex) . ' geldi: ' . $ex->getMessage());
    }
    throw new TestFailure("$class bekleniyordu, istisna atılmadı");
}

/** Fresh temp directory, removed when the run ends. */
function tmpdir(): string
{
    $dir = sys_get_temp_dir() . '/temacms-test-' . bin2hex(random_bytes(4));
    mkdir($dir, 0755, true);
    register_shutdown_function(fn() => rrmdir($dir));
    return $dir;
}

function rrmdir(string $dir): void
{
    if (!is_dir($dir) || is_link($dir)) {
        @unlink($dir);
        return;
    }
    foreach (scandir($dir) ?: [] as $f) {
        if ($f !== '.' && $f !== '..') {
            rrmdir("$dir/$f");
        }
    }
    @rmdir($dir);
}

/**
 * Connects with the tt_ prefix and installs a clean schema (dropped at shutdown).
 * TEMACMS_TEST_DB="host:port:name:user:pass" points tests at a separate server; otherwise config.php's database is used.
 */
function test_db(): void
{
    static $ready = false;
    if ($env = getenv('TEMACMS_TEST_DB')) {
        [$host, $port, $name, $user, $pass] = array_pad(explode(':', $env, 5), 5, '');
        $db = compact('host', 'port', 'name', 'user', 'pass');
    } else {
        $db = (require CONFIG_FILE)['db'];
    }
    $db['prefix'] = 'tt_';
    $pdo = DB::connect($db);
    drop_test_tables($pdo);
    Schema::install($pdo, 'tt_');
    Settings::flush();
    if (!$ready) {
        $ready = true;
        register_shutdown_function(fn() => drop_test_tables($pdo));
    }
}

function drop_test_tables(PDO $pdo): void
{
    foreach ($pdo->query("SHOW TABLES LIKE 'tt\\_%'")->fetchAll(PDO::FETCH_COLUMN) as $t) {
        $pdo->exec("DROP TABLE `$t`");
    }
}

/**
 * Temporary theme under themes/ (removed at shutdown) built from the florist theme.json plus the given demo data.
 * Returns its slug.
 */
function test_theme(array $demo): string
{
    $slug = 'zz-test-' . bin2hex(random_bytes(3));
    $dir = THEMES . "/$slug";
    mkdir($dir);
    copy(THEMES . '/cicekci/theme.json', "$dir/theme.json");
    file_put_contents("$dir/demo.json", json_encode($demo, JSON_UNESCAPED_UNICODE));
    register_shutdown_function(fn() => rrmdir($dir));
    return $slug;
}

/** Rewrites a test theme's demo.json (clearing the stat cache so mtime-based caches notice). */
function set_demo(string $slug, array $demo): void
{
    file_put_contents(THEMES . "/$slug/demo.json", json_encode($demo, JSON_UNESCAPED_UNICODE));
    touch(THEMES . "/$slug/demo.json", time() + 1);
    clearstatcache();
}

/**
 * Full copy of an existing theme under themes/ (removed at shutdown); the callbacks may change theme.json / demo.json.
 * Returns its slug.
 */
function clone_theme(string $from = 'cicekci', ?callable $theme = null, ?callable $demo = null): string
{
    $slug = 'zz-test-' . bin2hex(random_bytes(3));
    $dir = THEMES . "/$slug";
    exec('cp -R ' . escapeshellarg(THEMES . "/$from") . ' ' . escapeshellarg($dir));
    register_shutdown_function(fn() => rrmdir($dir));
    foreach (['theme' => $theme, 'demo' => $demo] as $file => $fn) {
        if ($fn) {
            $data = json_decode((string)file_get_contents("$dir/$file.json"), true);
            file_put_contents("$dir/$file.json", json_encode($fn($data), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        }
    }
    return $slug;
}

/** True when one of the messages contains $needle. */
function has_msg(array $messages, string $needle): bool
{
    foreach ($messages as $m) {
        if (str_contains($m, $needle)) {
            return true;
        }
    }
    return false;
}
