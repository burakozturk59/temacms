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

    public static function install(PDO $pdo, string $prefix): void
    {
        foreach (self::statements($prefix) as $sql) {
            $pdo->exec($sql);
        }
    }
}
