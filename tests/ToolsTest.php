<?php
/** Runs tools/tema.php with the given arguments; returns [exit code, output]. */
function tema(string $args): array
{
    exec(PHP_BINARY . ' ' . escapeshellarg(ROOT . '/tools/tema.php') . ' ' . $args . ' 2>&1', $out, $code);
    return [$code, implode("\n", $out)];
}

return [
    'kontrol_real_themes_clean' => function () {
        [$code, $out] = tema('kontrol cicekci restoran tamirci');
        eq(0, $code, $out);
        ok(str_contains($out, 'cicekci') && str_contains($out, 'tamirci'), $out);
    },
    'kontrol_broken_theme_exits_1' => function () {
        $slug = clone_theme('cicekci', null, function ($d) { unset($d['pages'][0]['sections'][0]['uid']); return $d; });
        [$code, $out] = tema('kontrol ' . escapeshellarg($slug));
        eq(1, $code);
        ok(str_contains($out, 'uid'), $out);
    },
    'yeni_creates_theme' => function () {
        $slug = 'zz-test-' . bin2hex(random_bytes(3));
        register_shutdown_function(fn() => rrmdir(THEMES . "/$slug"));
        [$code, $out] = tema('yeni ' . escapeshellarg($slug) . ' --ad=' . escapeshellarg('Kuaför Deneme') . ' --kategori=Kuaför --kaynak=tamirci');
        eq(0, $code, $out);
        eq('Kuaför Deneme', json_decode((string)file_get_contents(THEMES . "/$slug/theme.json"), true)['name']);
    },
    'sema_lists_every_section' => function () {
        $file = tmpdir() . '/bolumler.md';
        [$code, $out] = tema('sema --cikti=' . escapeshellarg($file));
        eq(0, $code, $out);
        $md = (string)file_get_contents($file);
        foreach (array_keys(ThemeCheck::baseSchemas()) as $type) {
            ok(str_contains($md, "## `$type`"), "eksik: $type");
        }
        ok(str_contains($md, 'repeater') && str_contains($md, 'uid'), 'alan tipleri ve uid kuralı anlatılmalı');
        ok(!str_contains($md, 'Kullanan temalar'), 'çıktı tema listesine bağlı olmamalı (her yeni temada CI kırılırdı)');
    },
    'unknown_command_shows_help' => function () {
        [$code, $out] = tema('uydurma');
        eq(2, $code);
        ok(str_contains($out, 'kontrol'), $out);
    },
];
