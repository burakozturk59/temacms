<?php
declare(strict_types=1);

final class Schema
{
    public static function statements(string $p): array
    {
        $opt = 'ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';
        return [
            "CREATE TABLE IF NOT EXISTS `{$p}users` (
                id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                name VARCHAR(120) NOT NULL,
                email VARCHAR(190) NOT NULL UNIQUE,
                password VARCHAR(255) NOT NULL,
                role ENUM('admin','editor') NOT NULL DEFAULT 'editor',
                last_login DATETIME NULL,
                created_at DATETIME NOT NULL
            ) $opt",
            "CREATE TABLE IF NOT EXISTS `{$p}settings` (
                `key` VARCHAR(100) PRIMARY KEY,
                `value` MEDIUMTEXT NOT NULL
            ) $opt",
            "CREATE TABLE IF NOT EXISTS `{$p}pages` (
                id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                title VARCHAR(200) NOT NULL,
                slug VARCHAR(200) NOT NULL UNIQUE,
                status ENUM('published','draft') NOT NULL DEFAULT 'published',
                is_home TINYINT(1) NOT NULL DEFAULT 0,
                sections MEDIUMTEXT NOT NULL,
                meta_title VARCHAR(200) NULL,
                meta_description VARCHAR(300) NULL,
                sort INT NOT NULL DEFAULT 0,
                updated_at DATETIME NOT NULL,
                created_at DATETIME NOT NULL
            ) $opt",
            "CREATE TABLE IF NOT EXISTS `{$p}items` (
                id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                collection VARCHAR(60) NOT NULL,
                title VARCHAR(200) NOT NULL,
                slug VARCHAR(200) NOT NULL,
                data MEDIUMTEXT NOT NULL,
                status ENUM('published','draft') NOT NULL DEFAULT 'published',
                sort INT NOT NULL DEFAULT 0,
                updated_at DATETIME NOT NULL,
                created_at DATETIME NOT NULL,
                UNIQUE KEY coll_slug (collection, slug),
                KEY coll_sort (collection, sort)
            ) $opt",
            "CREATE TABLE IF NOT EXISTS `{$p}menus` (
                location VARCHAR(60) PRIMARY KEY,
                items TEXT NOT NULL
            ) $opt",
            "CREATE TABLE IF NOT EXISTS `{$p}media` (
                id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                path VARCHAR(255) NOT NULL,
                original_name VARCHAR(255) NOT NULL,
                mime VARCHAR(100) NOT NULL,
                size INT UNSIGNED NOT NULL,
                width INT UNSIGNED NULL,
                height INT UNSIGNED NULL,
                hash CHAR(40) NULL,
                created_at DATETIME NOT NULL,
                KEY hash (hash)
            ) $opt",
            "CREATE TABLE IF NOT EXISTS `{$p}messages` (
                id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                name VARCHAR(150) NOT NULL,
                email VARCHAR(190) NULL,
                phone VARCHAR(50) NULL,
                subject VARCHAR(200) NULL,
                message TEXT NOT NULL,
                page VARCHAR(200) NULL,
                ip VARCHAR(45) NOT NULL,
                is_read TINYINT(1) NOT NULL DEFAULT 0,
                created_at DATETIME NOT NULL
            ) $opt",
            "CREATE TABLE IF NOT EXISTS `{$p}login_attempts` (
                id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                ip VARCHAR(45) NOT NULL,
                email VARCHAR(190) NOT NULL,
                created_at DATETIME NOT NULL,
                KEY ip_time (ip, created_at)
            ) $opt",
        ];
    }

    /** Every table the CMS owns (without prefix). Backups and restores touch only these. */
    public const TABLES = ['users', 'settings', 'pages', 'items', 'menus', 'media', 'messages', 'login_attempts', 'redirects', 'not_found', 'revisions', 'bookings', 'posts'];

    /** Current database version. Bump it and add a step to migrations() for every schema change. */
    public const VERSION = 6;

    public static function install(PDO $pdo, string $prefix): void
    {
        foreach (self::statements($prefix) as $sql) {
            $pdo->exec($sql);
        }
        self::migrate($pdo, $prefix, 1);
    }

    /** Incremental changes applied on top of the base tables, keyed by the version they produce. */
    private static function migrations(string $p): array
    {
        $opt = 'ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';
        return [
            2 => [
                "ALTER TABLE `{$p}pages` ADD `seo` TEXT NULL",
                "ALTER TABLE `{$p}items` ADD `seo` TEXT NULL",
                "ALTER TABLE `{$p}media` ADD `alt` VARCHAR(255) NULL",
                "ALTER TABLE `{$p}media` ADD `variants` TEXT NULL",
                "CREATE TABLE IF NOT EXISTS `{$p}redirects` (
                    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                    source VARCHAR(255) NOT NULL UNIQUE,
                    target VARCHAR(500) NOT NULL,
                    code SMALLINT UNSIGNED NOT NULL DEFAULT 301,
                    hits INT UNSIGNED NOT NULL DEFAULT 0,
                    last_hit DATETIME NULL,
                    created_at DATETIME NOT NULL
                ) $opt",
                "CREATE TABLE IF NOT EXISTS `{$p}not_found` (
                    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                    path VARCHAR(255) NOT NULL UNIQUE,
                    referrer VARCHAR(255) NULL,
                    hits INT UNSIGNED NOT NULL DEFAULT 1,
                    first_seen DATETIME NOT NULL,
                    last_seen DATETIME NOT NULL,
                    KEY last_seen (last_seen)
                ) $opt",
            ],
            3 => [
                "ALTER TABLE `{$p}messages` ADD `meta` TEXT NULL",
            ],
            4 => [
                "CREATE TABLE IF NOT EXISTS `{$p}revisions` (
                    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                    kind VARCHAR(10) NOT NULL,
                    ref_id INT UNSIGNED NOT NULL,
                    autosave TINYINT(1) NOT NULL DEFAULT 0,
                    user_id INT UNSIGNED NULL,
                    data MEDIUMTEXT NOT NULL,
                    created_at DATETIME NOT NULL,
                    KEY ref (kind, ref_id, created_at)
                ) $opt",
            ],
            5 => [
                "CREATE TABLE IF NOT EXISTS `{$p}bookings` (
                    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                    name VARCHAR(150) NOT NULL,
                    phone VARCHAR(50) NULL,
                    email VARCHAR(190) NULL,
                    service VARCHAR(200) NULL,
                    date DATE NOT NULL,
                    time CHAR(5) NOT NULL,
                    guests SMALLINT UNSIGNED NULL,
                    note TEXT NULL,
                    status ENUM('pending','confirmed','cancelled') NOT NULL DEFAULT 'pending',
                    message_id INT UNSIGNED NULL,
                    ip VARCHAR(45) NULL,
                    created_at DATETIME NOT NULL,
                    updated_at DATETIME NOT NULL,
                    KEY slot (date, time, status)
                ) $opt",
            ],
            6 => [
                "CREATE TABLE IF NOT EXISTS `{$p}posts` (
                    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                    title VARCHAR(200) NOT NULL,
                    slug VARCHAR(200) NOT NULL UNIQUE,
                    excerpt VARCHAR(500) NULL,
                    content MEDIUMTEXT NULL,
                    cover VARCHAR(500) NULL,
                    status ENUM('published','draft') NOT NULL DEFAULT 'draft',
                    published_at DATETIME NOT NULL,
                    seo TEXT NULL,
                    author_id INT UNSIGNED NULL,
                    created_at DATETIME NOT NULL,
                    updated_at DATETIME NOT NULL,
                    KEY pub (status, published_at)
                ) $opt",
            ],
        ];
    }

    /** Bring an existing database up to VERSION. Each statement is idempotent-safe (duplicate column errors are ignored). */
    public static function migrate(PDO $pdo, string $prefix, int $from): int
    {
        foreach (self::migrations($prefix) as $version => $steps) {
            if ($version <= $from) {
                continue;
            }
            foreach ($steps as $sql) {
                try {
                    $pdo->exec($sql);
                } catch (PDOException $ex) {
                    // 1060 duplicate column, 1050 table exists, 1061 duplicate key: already applied
                    if (!in_array((int)($ex->errorInfo[1] ?? 0), [1060, 1050, 1061], true)) {
                        throw $ex;
                    }
                }
            }
            $from = $version;
        }
        $pdo->prepare("INSERT INTO `{$prefix}settings` (`key`,`value`) VALUES ('db_version', ?) ON DUPLICATE KEY UPDATE `value` = VALUES(`value`)")
            ->execute([json_encode($from)]);
        return $from;
    }

    /** Called on every request of an installed site: cheap check, migrates once after an update. */
    public static function upgrade(array $db): void
    {
        $current = (int)Settings::get('db_version', 1);
        if ($current < self::VERSION) {
            self::migrate(DB::pdo(), $db['prefix'] ?? 'tp_', $current);
            Settings::flush();
        }
    }
}
