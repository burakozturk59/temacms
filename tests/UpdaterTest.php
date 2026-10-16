<?php
/** Shared fixtures: a fake site root, a signing key, and in-memory "server" responses for Updater's fetch hook. */
final class UpdFx
{
    public static string $sec = '';
    public static string $pub = '';
    /** @var array<string,string> url => body */
    public static array $server = [];

    public static function keys(): void
    {
        if (self::$sec === '') {
            $kp = sodium_crypto_sign_keypair();
            self::$sec = base64_encode(sodium_crypto_sign_secretkey($kp));
            self::$pub = base64_encode(sodium_crypto_sign_publickey($kp));
        }
    }

    public static function root(): string
    {
        $root = tmpdir();
        foreach (['core', 'uploads', 'storage'] as $d) {
            mkdir("$root/$d");
        }
        file_put_contents("$root/core/a.php", 'v1');
        file_put_contents("$root/core/old.php", 'eski');
        file_put_contents("$root/config.php", 'gizli');
        file_put_contents("$root/.htaccess", 'musteri');
        file_put_contents("$root/uploads/x.jpg", 'resim');
        file_put_contents("$root/storage/installed-files.json", json_encode(['core/a.php', 'core/old.php']));
        return $root;
    }

    /** Builds a signed package, publishes it on the fake server and returns its feed entry. */
    public static function publish(array $files, string $version = '1.6.0', string $channel = 'stable', array $opts = []): array
    {
        self::keys();
        $manifest = ['product' => 'temacms', 'version' => $version, 'files' => []];
        foreach ($files as $p => $body) {
            $manifest['files'][$p] = hash('sha256', $body);
        }
        $tmp = tmpdir() . '/p.zip';
        $zip = new ZipArchive();
        $zip->open($tmp, ZipArchive::CREATE);
        foreach ($files as $p => $body) {
            $zip->addFromString($p, $body);
        }
        $zip->addFromString('temacms-package.json', json_encode($manifest));
        $zip->close();
        $bytes = (string)file_get_contents($tmp);
        $sha = hash('sha256', $bytes);
        $name = "temacms-$version.zip";
        self::$server["https://upd.test/$name"] = $bytes;
        $key = $opts['sign_with'] ?? self::$sec;
        return ['version' => $version, 'url' => $name, 'sha256' => $sha, 'size' => strlen($bytes),
            'signature' => Release::sign(Release::message($version, $channel, $sha, strlen($bytes)), $key), 'notes' => '', 'min_php' => '8.0'];
    }

    public static function feed(array $channels): void
    {
        self::$server['https://upd.test/feed.json'] = json_encode(['product' => 'temacms', 'channels' => $channels]);
    }

    public static function updater(string $root, array $opts = []): Updater
    {
        self::keys();
        return new Updater($root, $opts + [
            'feed_url' => 'https://upd.test/feed.json', 'public_key' => self::$pub, 'channel' => 'stable', 'current' => '1.5.0',
            'fetch' => function (string $url, ?string $saveTo) {
                if (!isset(self::$server[$url])) {
                    throw new RuntimeException("404 $url");
                }
                if ($saveTo !== null) {
                    file_put_contents($saveTo, self::$server[$url]);
                    return $saveTo;
                }
                return self::$server[$url];
            },
            'health' => fn() => ['ok' => true, 'network_error' => false, 'version' => '1.6.0'],
        ]);
    }
}

return [
    'newer_version_offered' => function () {
        test_db();
        UpdFx::feed(['stable' => UpdFx::publish(['core/a.php' => 'v2'], '1.7.0')]);
        eq('1.7.0', UpdFx::updater(UpdFx::root(), ['current' => '1.6.0'])->check(true)['version'] ?? null);
    },
    'older_or_equal_version_not_offered' => function () {
        test_db();
        UpdFx::feed(['stable' => UpdFx::publish(['core/a.php' => 'v2'], '1.6.0')]);
        eq(null, UpdFx::updater(UpdFx::root(), ['current' => '1.6.0'])->check(true));
        UpdFx::feed(['stable' => UpdFx::publish(['core/a.php' => 'v2'], '1.5.9')]);
        eq(null, UpdFx::updater(UpdFx::root(), ['current' => '1.6.0'])->check(true));
    },
    'channel_selects_entry' => function () {
        test_db();
        UpdFx::feed(['stable' => UpdFx::publish(['core/a.php' => 'v2'], '1.6.1'), 'beta' => UpdFx::publish(['core/a.php' => 'v3'], '1.7.0-beta.1', 'beta')]);
        eq('1.7.0-beta.1', UpdFx::updater(UpdFx::root(), ['channel' => 'beta', 'current' => '1.6.0'])->check(true)['version'] ?? null);
        eq('1.6.1', UpdFx::updater(UpdFx::root(), ['current' => '1.6.0'])->check(true)['version'] ?? null);
    },
    'check_is_cached' => function () {
        test_db();
        UpdFx::feed(['stable' => UpdFx::publish(['core/a.php' => 'v2'], '1.6.0')]);
        $u = UpdFx::updater(UpdFx::root());
        eq('1.6.0', $u->check(true)['version']);
        unset(UpdFx::$server['https://upd.test/feed.json']);
        eq('1.6.0', $u->check()['version'], 'önbellekten gelmeli');
    },
    'http_feed_rejected_without_allow' => function () {
        test_db();
        throws(fn() => UpdFx::updater(UpdFx::root(), ['feed_url' => 'http://upd.test/feed.json'])->check(true), RuntimeException::class);
    },
    'bad_signature_rejected_nothing_written' => function () {
        test_db();
        $root = UpdFx::root();
        $other = base64_encode(sodium_crypto_sign_secretkey(sodium_crypto_sign_keypair()));
        $entry = UpdFx::publish(['core/a.php' => 'v2'], '1.6.0', 'stable', ['sign_with' => $other]);
        throws(fn() => UpdFx::updater($root)->install($entry), RuntimeException::class);
        eq('v1', file_get_contents("$root/core/a.php"));
        ok(!is_dir("$root/storage/backups"), 'yedek oluşturulmamalı');
        eq([], glob("$root/storage/updates/*") ?: []);
    },
    'tampered_zip_rejected' => function () {
        test_db();
        $root = UpdFx::root();
        $entry = UpdFx::publish(['core/a.php' => 'v2']);
        UpdFx::$server['https://upd.test/' . $entry['url']] .= 'x';
        throws(fn() => UpdFx::updater($root)->install($entry), RuntimeException::class);
        eq('v1', file_get_contents("$root/core/a.php"));
    },
    'zip_slip_rejected' => function () {
        test_db();
        $root = UpdFx::root();
        $entry = UpdFx::publish(['core/a.php' => 'v2', '../evil.php' => 'kötü']);
        throws(fn() => UpdFx::updater($root)->install($entry), RuntimeException::class);
        ok(!is_file(dirname($root) . '/evil.php'), 'kök dışına yazıldı');
        eq('v1', file_get_contents("$root/core/a.php"));
    },
    'config_entry_rejected' => function () {
        test_db();
        $root = UpdFx::root();
        throws(fn() => UpdFx::updater($root)->install(UpdFx::publish(['core/a.php' => 'v2', 'config.php' => 'ele geçir'])), RuntimeException::class);
        eq('gizli', file_get_contents("$root/config.php"));
    },
    'install_replaces_and_deletes' => function () {
        test_db();
        $root = UpdFx::root();
        $res = UpdFx::updater($root)->install(UpdFx::publish(['core/a.php' => 'v2', 'core/new.php' => 'yeni']));
        eq('ok', $res['health']);
        eq('1.6.0', $res['version']);
        eq('v2', file_get_contents("$root/core/a.php"));
        eq('yeni', file_get_contents("$root/core/new.php"));
        ok(!is_file("$root/core/old.php"), 'old.php silinmeli');
        eq('gizli', file_get_contents("$root/config.php"));
        eq('musteri', file_get_contents("$root/.htaccess"));
        eq('resim', file_get_contents("$root/uploads/x.jpg"));
        eq(['core/a.php', 'core/new.php'], json_decode(file_get_contents("$root/storage/installed-files.json"), true));
        ok(is_dir($res['backup']), 'yedek yok');
        ok(!is_file("$root/storage/update.lock"), 'kilit bırakılmalı');
        eq([], glob("$root/storage/updates/*") ?: [], 'geçici dosyalar silinmeli');
    },
    'failed_health_rolls_back' => function () {
        test_db();
        $root = UpdFx::root();
        $u = UpdFx::updater($root, ['health' => fn() => ['ok' => false, 'network_error' => false, 'version' => null]]);
        throws(fn() => $u->install(UpdFx::publish(['core/a.php' => 'v2', 'core/new.php' => 'yeni'])), RuntimeException::class);
        eq('v1', file_get_contents("$root/core/a.php"));
        eq('eski', file_get_contents("$root/core/old.php"));
        ok(!is_file("$root/core/new.php"), 'new.php kalmamalı');
        ok(!is_file("$root/storage/update.lock"), 'kilit bırakılmalı');
    },
    'health_wrong_version_rolls_back' => function () {
        test_db();
        $root = UpdFx::root();
        $u = UpdFx::updater($root, ['health' => fn() => ['ok' => true, 'network_error' => false, 'version' => '1.5.0']]);
        throws(fn() => $u->install(UpdFx::publish(['core/a.php' => 'v2'])), RuntimeException::class);
        eq('v1', file_get_contents("$root/core/a.php"));
    },
    'health_network_error_keeps_update' => function () {
        test_db();
        $root = UpdFx::root();
        $u = UpdFx::updater($root, ['health' => fn() => ['ok' => false, 'network_error' => true, 'version' => null]]);
        eq('unverified', $u->install(UpdFx::publish(['core/a.php' => 'v2']))['health']);
        eq('v2', file_get_contents("$root/core/a.php"));
    },
    'copy_failure_restores_files' => function () {
        test_db();
        $root = UpdFx::root();
        mkdir("$root/core/b.php");
        file_put_contents("$root/core/b.php/engel", 'x');
        throws(fn() => UpdFx::updater($root)->install(UpdFx::publish(['core/a.php' => 'v2', 'core/b.php' => 'b'])), RuntimeException::class);
        eq('v1', file_get_contents("$root/core/a.php"));
        ok(!is_file("$root/storage/update.lock"), 'kilit bırakılmalı');
    },
    'stale_lock_is_ignored' => function () {
        test_db();
        $root = UpdFx::root();
        file_put_contents("$root/storage/update.lock", (string)(time() - 1200));
        ok(!Updater::locked($root), 'bayat kilit kilitli sayılmamalı');
        eq('ok', UpdFx::updater($root)->install(UpdFx::publish(['core/a.php' => 'v2']))['health']);
    },
    'fresh_lock_blocks' => function () {
        test_db();
        $root = UpdFx::root();
        file_put_contents("$root/storage/update.lock", (string)time());
        ok(Updater::locked($root), 'taze kilit');
        $ex = throws(fn() => UpdFx::updater($root)->install(UpdFx::publish(['core/a.php' => 'v2'])), RuntimeException::class);
        ok(str_contains($ex->getMessage(), 'Başka bir güncelleme sürüyor'), $ex->getMessage());
        eq('v1', file_get_contents("$root/core/a.php"));
    },
    'rollback_restores_files_and_db' => function () {
        test_db();
        $root = UpdFx::root();
        $u = UpdFx::updater($root);
        $res = $u->install(UpdFx::publish(['core/a.php' => 'v2']));
        Settings::set('sonradan', 'x');
        $u->rollback(basename($res['backup']));
        eq('v1', file_get_contents("$root/core/a.php"));
        eq(null, DB::value("SELECT `value` FROM {settings} WHERE `key` = 'sonradan'") ?: null);
    },
    'min_php_blocks' => function () {
        test_db();
        $e = UpdFx::publish(['core/a.php' => 'v2'], '1.6.0');
        $e['min_php'] = '99.0';
        UpdFx::feed(['stable' => $e]);
        $r = UpdFx::updater(UpdFx::root())->check(true);
        ok(isset($r['blocked']) && str_contains($r['blocked'], '99.0'), 'blocked bekleniyordu');
        throws(fn() => UpdFx::updater(UpdFx::root())->install($r), RuntimeException::class);
    },
];
