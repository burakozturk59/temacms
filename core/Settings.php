<?php
declare(strict_types=1);

/** Key/value site settings, cached per request. Values are JSON-encoded. */
final class Settings
{
    private static ?array $cache = null;

    private static function load(): void
    {
        if (self::$cache !== null) {
            return;
        }
        self::$cache = [];
        foreach (DB::all('SELECT `key`, `value` FROM {settings}') as $r) {
            self::$cache[$r['key']] = json_decode($r['value'], true);
        }
    }

    public static function get(string $key, mixed $default = null): mixed
    {
        if (DemoPreview::active()) {
            return DemoPreview::setting($key, $default);
        }
        self::load();
        return self::$cache[$key] ?? $default;
    }

    public static function set(string $key, mixed $value): void
    {
        self::load();
        $json = json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        DB::query('INSERT INTO {settings} (`key`,`value`) VALUES (?,?) ON DUPLICATE KEY UPDATE `value`=VALUES(`value`)', [$key, $json]);
        self::$cache[$key] = $value;
    }

    /** Forget the per-request cache (after writes done outside this class). */
    public static function flush(): void
    {
        self::$cache = null;
    }

    public static function all(): array
    {
        self::load();
        return self::$cache;
    }
}

/** Shortcut used in theme templates. */
function setting(string $key, mixed $default = ''): mixed
{
    return Settings::get($key, $default);
}
