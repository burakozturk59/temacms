<?php
declare(strict_types=1);

/**
 * Theme tools for the team (command line only; not shipped to customer sites).
 *
 *   php tools/tema.php yeni <slug> --ad="Kuaför" --kategori="Kuaför" [--kaynak=cicekci]
 *   php tools/tema.php kontrol <slug>... | --hepsi
 *   php tools/tema.php paketle <slug>
 *   php tools/tema.php ice-aktar <dosya.zip> [--uzerine-yaz]
 *   php tools/tema.php sema [--cikti=docs/tema-rehberi/bolumler.md]
 */
require dirname(__DIR__) . '/core/cli.php';

$pos = [];
$opt = [];
foreach (array_slice($argv, 1) as $a) {
    if (preg_match('/^--([a-z\-]+)(?:=(.*))?$/s', $a, $m)) {
        $opt[$m[1]] = $m[2] ?? true;
    } else {
        $pos[] = $a;
    }
}

function out(string $s): void
{
    fwrite(STDOUT, $s . "\n");
}

function help(): never
{
    fwrite(STDERR, <<<TXT
Kullanım:
  php tools/tema.php yeni <slug> --ad="Kuaför" --kategori="Kuaför" [--kaynak=cicekci]
  php tools/tema.php kontrol <slug>... | --hepsi
  php tools/tema.php paketle <slug>
  php tools/tema.php ice-aktar <dosya.zip> [--uzerine-yaz]
  php tools/tema.php sema [--cikti=docs/tema-rehberi/bolumler.md]

TXT);
    exit(2);
}

try {
    switch ($pos[0] ?? '') {
        case 'yeni':
            $slug = (string)($pos[1] ?? '');
            if ($slug === '' || !is_string($opt['ad'] ?? null) || !is_string($opt['kategori'] ?? null)) {
                help();
            }
            ThemePackage::scaffold($slug, $opt['ad'], $opt['kategori'], is_string($opt['kaynak'] ?? null) ? $opt['kaynak'] : 'cicekci');
            out("✓ themes/$slug oluşturuldu. Sıradaki: theme.json, demo.json ve assets/style.css dosyalarını taslağa göre doldurun,");
            out("  sonra: php tools/tema.php kontrol $slug");
            break;

        case 'kontrol':
            $slugs = !empty($opt['hepsi']) ? array_column(Theme::all(), 'slug') : array_slice($pos, 1);
            if (!$slugs) {
                help();
            }
            $failed = false;
            foreach ($slugs as $slug) {
                $r = ThemeCheck::run($slug);
                $failed = $failed || $r['errors'];
                out(($r['errors'] ? '✗' : '✓') . " $slug: " . count($r['errors']) . ' hata, ' . count($r['warnings']) . ' uyarı');
                foreach ($r['errors'] as $e) {
                    out("    ✗ $e");
                }
                foreach ($r['warnings'] as $w) {
                    out("    ! $w");
                }
            }
            exit($failed ? 1 : 0);

        case 'paketle':
            $slug = (string)($pos[1] ?? '') ?: help();
            $r = ThemeCheck::run($slug);
            if ($r['errors']) {
                throw new ThemeCheckFailed($r['errors']);
            }
            out('✓ ' . str_replace(ROOT . '/', '', ThemePackage::pack($slug)));
            break;

        case 'ice-aktar':
            $zip = (string)($pos[1] ?? '') ?: help();
            $slug = ThemePackage::import($zip, !empty($opt['uzerine-yaz']));
            out("✓ themes/$slug içe aktarıldı ve kontrolden geçti.");
            break;

        case 'sema':
            $file = is_string($opt['cikti'] ?? null) ? $opt['cikti'] : ROOT . '/docs/tema-rehberi/bolumler.md';
            if (!is_dir(dirname($file))) {
                mkdir(dirname($file), 0755, true);
            }
            file_put_contents($file, section_reference());
            out('✓ ' . str_replace(ROOT . '/', '', $file));
            break;

        default:
            help();
    }
} catch (ThemeCheckFailed $ex) {
    fwrite(STDERR, "✗ Tema kontrolden geçmedi:\n");
    foreach ($ex->errors as $e) {
        fwrite(STDERR, "    ✗ $e\n");
    }
    exit(1);
} catch (Throwable $ex) {
    fwrite(STDERR, '✗ ' . $ex->getMessage() . "\n");
    exit(1);
}

/** Markdown reference of every section type and its fields, generated from themes/_base/sections. */
function section_reference(): string
{
    $themes = Theme::all();
    $md = "# Bölüm başvurusu\n\n"
        . "> Bu dosya `php tools/tema.php sema` ile üretilir; elle düzenlemeyin.\n\n"
        . "demo.json içindeki her bölüm şu biçimdedir:\n\n"
        . "```json\n{\"uid\": \"s_3fa9c01b2e\", \"type\": \"hero\", \"data\": {\"title\": \"…\"}}\n```\n\n"
        . "- **uid** zorunludur: `s_` + 10 küçük onaltılık hane, demo içinde benzersiz. Bir kez verildikten sonra değiştirilmez (müşteri siteleri yeni bölümleri bununla tanır).\n"
        . "- **data** yalnızca aşağıdaki alanları içerir. Her bölüm ayrıca `background` (default, light, dark, primary), `head_layout` (center, left, split) ve `anchor` alanlarını alabilir.\n"
        . "- **image** alanları `demo-assets/dosya.jpg` (tema klasöründe) ya da `https://` adresi olur.\n"
        . "- Başlıklarda bir kelimeyi vurgulamak için yıldız kullanılır: `En *taze* çiçekler`.\n\n"
        . "Alan tipleri: `text` tek satır · `textarea` çok satır · `richtext` biçimli metin · `image` görsel · `url` bağlantı (/sayfa ya da https://) · "
        . "`number` sayı · `toggle` \"1\"/\"0\" · `select` seçeneklerden biri · `icon` simge adı · `color` #rrggbb · `collection` koleksiyon anahtarı · `repeater` öğe listesi.\n\n"
        . 'Simgeler: ' . implode(', ', array_map(fn($k) => "`$k`", array_keys(icon_list()))) . "\n\n";
    foreach (ThemeCheck::baseSchemas() as $type => $s) {
        $in = array_column(array_filter($themes, fn($t) => in_array($type, $t['sections'] ?? [], true)), 'slug');
        $md .= "## `$type` — " . ($s['label'] ?? $type) . "\n\n" . (!empty($s['description']) ? $s['description'] . "\n\n" : '')
            . 'Kullanan temalar: ' . ($in ? implode(', ', $in) : '—') . "\n\n"
            . "| Alan | Tip | Etiket | Not |\n|---|---|---|---|\n" . field_rows((array)($s['fields'] ?? []), '') . "\n";
    }
    return $md;
}

function field_rows(array $fields, string $prefix): string
{
    $rows = '';
    foreach ($fields as $f) {
        $note = [];
        if (!empty($f['options'])) {
            $opts = array_is_list($f['options']) ? $f['options'] : array_keys($f['options']);
            $note[] = 'seçenekler: ' . implode(', ', array_map(fn($o) => "`$o`", $opts));
        }
        if (isset($f['default'])) {
            $note[] = 'varsayılan: `' . $f['default'] . '`';
        }
        if (!empty($f['help'])) {
            $note[] = $f['help'];
        }
        $rows .= '| `' . $prefix . ($f['name'] ?? '?') . '` | ' . ($f['type'] ?? 'text') . ' | ' . str_replace('|', '/', (string)($f['label'] ?? ''))
            . ' | ' . str_replace(["|", "\n"], ['/', ' '], implode(' · ', $note)) . " |\n";
        if (($f['type'] ?? '') === 'repeater') {
            $rows .= field_rows((array)($f['fields'] ?? []), $prefix . ($f['name'] ?? '?') . '[].');
        }
    }
    return $rows;
}
