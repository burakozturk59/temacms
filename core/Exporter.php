<?php
declare(strict_types=1);

/**
 * Exports the current site as a demo package for the active theme:
 * themes/<slug>/demo.json + themes/<slug>/demo-assets/*  (used for building new demos in the admin panel)
 */
final class Exporter
{
    private string $slug;
    private string $assetDir;
    private array $copied = [];

    public function __construct(?string $slug = null)
    {
        $this->slug = $slug ?? Theme::active();
        $this->assetDir = THEMES . '/' . $this->slug . '/demo-assets';
    }

    public function build(bool $copyAssets): array
    {
        $settings = [];
        foreach (Importer::SETTING_KEYS as $k) {
            $v = Settings::get($k);
            if ($v !== null && $v !== '') {
                $settings[$k] = in_array($k, ['logo', 'favicon', 'app_icon', 'seo_default_image'], true) && $copyAssets ? $this->asset((string)$v) : $v;
            }
        }
        $pages = [];
        foreach (DB::all('SELECT * FROM {pages} ORDER BY sort, id') as $p) {
            $sections = with_section_uids(json_decode($p['sections'], true) ?: []);
            $pages[] = array_filter([
                'title' => $p['title'], 'slug' => $p['slug'], 'is_home' => (bool)$p['is_home'],
                'status' => $p['status'], 'meta_title' => $p['meta_title'], 'meta_description' => $p['meta_description'],
                'seo' => ($seo = json_decode((string)($p['seo'] ?? ''), true)) ? ($copyAssets ? $this->walk($seo) : $seo) : null,
                'sections' => $copyAssets ? $this->walk($sections) : $sections,
            ], fn($x) => $x !== null && $x !== '');
        }
        $menus = [];
        foreach (DB::all('SELECT * FROM {menus}') as $m) {
            $menus[$m['location']] = json_decode($m['items'], true) ?: [];
        }
        $items = [];
        foreach (DB::all('SELECT * FROM {items} ORDER BY collection, sort, id') as $it) {
            $data = json_decode($it['data'], true) ?: [];
            $items[$it['collection']][] = [
                'title' => $it['title'], 'slug' => $it['slug'], 'status' => $it['status'],
                'data' => $copyAssets ? $this->walk($data) : $data,
            ] + (($seo = json_decode((string)($it['seo'] ?? ''), true)) ? ['seo' => $copyAssets ? $this->walk($seo) : $seo] : []);
        }
        $options = Settings::get('theme_options_' . $this->slug, []);

        return [
            'exported_at' => date('c'),
            'settings' => $settings,
            'options' => $options ?: new stdClass(),
            'pages' => $pages,
            'menus' => $menus ?: new stdClass(),
            'items' => $items ?: new stdClass(),
        ];
    }

    /** Write demo.json into the theme folder, keeping a backup of the previous one. */
    public function writeToTheme(): string
    {
        $data = $this->build(true);
        $file = THEMES . '/' . $this->slug . '/demo.json';
        if (is_file($file)) {
            if (!is_dir(STORAGE . '/backups')) {
                mkdir(STORAGE . '/backups', 0755, true);
            }
            copy($file, STORAGE . '/backups/' . $this->slug . '-demo-' . date('Ymd-His') . '.json');
        }
        $json = json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if (file_put_contents($file, $json) === false) {
            throw new RuntimeException('demo.json yazılamadı. Tema klasörü yazılabilir mi?');
        }
        return $file;
    }

    private function walk(array $data): array
    {
        foreach ($data as $k => $v) {
            if (is_array($v)) {
                $data[$k] = $this->walk($v);
            } elseif (is_string($v) && str_starts_with($v, 'uploads/')) {
                $data[$k] = $this->asset($v);
            }
        }
        return $data;
    }

    private function asset(string $path): string
    {
        if (!str_starts_with($path, 'uploads/') || str_contains($path, '..')) {
            return $path;
        }
        if (isset($this->copied[$path])) {
            return $this->copied[$path];
        }
        $src = ROOT . '/' . $path;
        if (!is_file($src)) {
            return $path;
        }
        if (!is_dir($this->assetDir)) {
            mkdir($this->assetDir, 0755, true);
        }
        $name = basename($path);
        copy($src, $this->assetDir . '/' . $name);
        return $this->copied[$path] = 'demo-assets/' . $name;
    }
}
