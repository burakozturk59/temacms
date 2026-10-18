<?php
declare(strict_types=1);

/** Thin PDO wrapper. Every query goes through prepared statements. */
final class DB
{
    private static ?PDO $pdo = null;
    private static string $prefix = 'tp_';

    public static function connect(array $c): PDO
    {
        $dsn = sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4', $c['host'], (int)($c['port'] ?? 3306), $c['name']);
        self::$pdo = new PDO($dsn, $c['user'], $c['pass'], [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ]);
        self::$prefix = $c['prefix'] ?? 'tp_';
        // MySQL NOW() must agree with PHP's date(): rate limits and time windows compare the two
        self::$pdo->exec("SET time_zone = '" . date('P') . "'");
        return self::$pdo;
    }

    public static function pdo(): PDO
    {
        if (!self::$pdo) {
            throw new RuntimeException('Veritabanı bağlantısı yok.');
        }
        return self::$pdo;
    }

    public static function prefix(): string
    {
        return self::$prefix;
    }

    /** Table name with prefix. */
    public static function t(string $table): string
    {
        return '`' . self::$prefix . $table . '`';
    }

    public static function query(string $sql, array $params = []): PDOStatement
    {
        $sql = preg_replace_callback('/\{(\w+)\}/', fn($m) => self::t($m[1]), $sql);
        $st = self::pdo()->prepare($sql);
        $st->execute($params);
        return $st;
    }

    public static function all(string $sql, array $params = []): array
    {
        return self::query($sql, $params)->fetchAll();
    }

    public static function one(string $sql, array $params = []): ?array
    {
        $r = self::query($sql, $params)->fetch();
        return $r === false ? null : $r;
    }

    public static function value(string $sql, array $params = []): mixed
    {
        $r = self::query($sql, $params)->fetchColumn();
        return $r === false ? null : $r;
    }

    public static function insert(string $table, array $data): int
    {
        $cols = array_keys($data);
        $sql = 'INSERT INTO ' . self::t($table) . ' (`' . implode('`,`', $cols) . '`) VALUES (' . implode(',', array_fill(0, count($cols), '?')) . ')';
        self::pdo()->prepare($sql)->execute(array_values($data));
        return (int)self::pdo()->lastInsertId();
    }

    public static function update(string $table, array $data, array $where): int
    {
        $set = implode(',', array_map(fn($c) => "`$c`=?", array_keys($data)));
        $w = implode(' AND ', array_map(fn($c) => "`$c`=?", array_keys($where)));
        $st = self::pdo()->prepare('UPDATE ' . self::t($table) . " SET $set WHERE $w");
        $st->execute([...array_values($data), ...array_values($where)]);
        return $st->rowCount();
    }

    public static function delete(string $table, array $where): int
    {
        $w = implode(' AND ', array_map(fn($c) => "`$c`=?", array_keys($where)));
        $st = self::pdo()->prepare('DELETE FROM ' . self::t($table) . " WHERE $w");
        $st->execute(array_values($where));
        return $st->rowCount();
    }
}
