<?php
$keys = sodium_crypto_sign_keypair();
$sec = base64_encode(sodium_crypto_sign_secretkey($keys));
$pub = base64_encode(sodium_crypto_sign_publickey($keys));
$msg = Release::message('1.6.0', 'stable', str_repeat('a', 64), 10);

return [
    'message_format' => fn() => eq("temacms-update\n1.6.0\nstable\n" . str_repeat('a', 64) . "\n10", $msg),
    'sign_verify_roundtrip' => fn() => ok(Release::verify($msg, Release::sign($msg, $sec), $pub)),
    'tampered_sha_fails' => function () use ($msg, $sec, $pub) {
        $bad = Release::message('1.6.0', 'stable', 'b' . str_repeat('a', 63), 10);
        ok(!Release::verify($bad, Release::sign($msg, $sec), $pub));
    },
    'wrong_key_fails' => function () use ($msg, $sec) {
        $other = base64_encode(sodium_crypto_sign_publickey(sodium_crypto_sign_keypair()));
        ok(!Release::verify($msg, Release::sign($msg, $sec), $other));
    },
    'garbage_signature_fails' => function () use ($msg, $pub) {
        ok(!Release::verify($msg, 'xx', $pub));
        ok(!Release::verify($msg, base64_encode('kısa'), 'bozuk-anahtar'));
    },
    'private_paths_rejected' => function () {
        foreach (['config.php', '.htaccess', 'uploads/a', 'storage/a', 'install/a', '/etc/x', 'a\\b', 'core/../../x', "core/a\0.php", '', 'C:/x'] as $p) {
            ok(!Release::safeEntry($p), "kabul edilmemeli: $p");
        }
        foreach (['core/a.php', 'themes/_base/x.css', 'index.php', 'admin/.htaccess'] as $p) {
            ok(Release::safeEntry($p), "kabul edilmeli: $p");
        }
    },
    'update_files_exclude_private' => function () {
        $files = Release::files(ROOT, true);
        ok(in_array('core/bootstrap.php', $files, true), 'core/bootstrap.php yok');
        foreach ($files as $f) {
            ok(Release::safeEntry($f), "pakete girmemeli: $f");
            ok(!preg_match('#^(tests|docs|dist|tools|\.github|\.superpowers|\.claude|\.git)/|^(build\.php|build\.sh|router\.php|\.gitignore)$#', $f), "pakete girmemeli: $f");
        }
    },
    'full_files_include_install' => function () {
        $files = Release::files(ROOT, false);
        ok((bool)array_filter($files, fn($f) => str_starts_with($f, 'install/')), 'install/ yok');
        ok(!in_array('config.php', $files, true), 'config.php pakette');
    },
    'manifest_hashes' => function () {
        $m = Release::manifest(ROOT, ['index.php'], '9.9.9');
        eq('temacms', $m['product']);
        eq('9.9.9', $m['version']);
        eq(hash_file('sha256', ROOT . '/index.php'), $m['files']['index.php']);
    },
];
