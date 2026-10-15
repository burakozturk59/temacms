<?php
declare(strict_types=1);

/**
 * Schema-driven form fields. The same field definitions power section editors,
 * collection item forms and theme option forms.
 *
 * Field: {name, type, label, help?, default?, placeholder?, options?, fields? (repeater)}
 * Types: text, textarea, richtext, image, url, color, number, select, toggle, icon, repeater, collection, password
 *
 * password: the stored value is never printed back into the form; an empty submission means "keep".
 */
final class Fields
{
    public static function renderAll(array $fields, array $values, string $prefix): string
    {
        $html = '';
        foreach ($fields as $f) {
            $html .= self::render($f, $values[$f['name']] ?? ($f['default'] ?? null), $prefix);
        }
        return $html;
    }

    public static function render(array $f, mixed $value, string $prefix): string
    {
        $type = $f['type'] ?? 'text';
        $name = $prefix . '[' . $f['name'] . ']';
        $id = 'f' . substr(md5($name . random_int(0, PHP_INT_MAX)), 0, 8);
        $label = e($f['label'] ?? $f['name']);
        $help = !empty($f['help']) ? '<small class="help">' . e($f['help']) . '</small>' : '';
        $ph = !empty($f['placeholder']) ? ' placeholder="' . e($f['placeholder']) . '"' : '';
        $wide = in_array($type, ['textarea', 'richtext', 'repeater', 'image'], true) || !empty($f['wide']) ? ' field-wide' : '';
        $v = is_array($value) ? $value : (string)($value ?? '');

        $control = match ($type) {
            'textarea' => '<textarea id="' . $id . '" name="' . e($name) . '" rows="' . (int)($f['rows'] ?? 3) . '"' . $ph . '>' . e($v) . '</textarea>',
            'richtext' => '<div class="rte" data-rte><div class="rte-bar">'
                . '<button type="button" data-cmd="bold" title="Kalın"><b>B</b></button>'
                . '<button type="button" data-cmd="italic" title="İtalik"><i>I</i></button>'
                . '<button type="button" data-cmd="formatBlock" data-val="h3" title="Başlık">H</button>'
                . '<button type="button" data-cmd="insertUnorderedList" title="Liste">•</button>'
                . '<button type="button" data-cmd="createLink" title="Bağlantı">🔗</button>'
                . '<button type="button" data-cmd="removeFormat" title="Biçimi temizle">⌫</button>'
                . '</div><div class="rte-body" contenteditable="true">' . clean_html((string)$v) . '</div>'
                . '<textarea name="' . e($name) . '" hidden>' . e($v) . '</textarea></div>',
            'image' => '<div class="image-field" data-image-field>'
                . '<div class="image-preview">' . ($v !== '' && !is_array($v) ? '<img src="' . e(img($v)) . '" alt="">' : '<span>Görsel yok</span>') . '</div>'
                . '<div class="image-actions"><input type="text" id="' . $id . '" name="' . e($name) . '" value="' . e($v) . '" placeholder="uploads/... veya https://...">'
                . '<button type="button" class="btn btn-sm" data-pick-media>Medyadan seç</button>'
                . '<button type="button" class="btn btn-sm btn-ghost" data-clear-media>Kaldır</button></div></div>',
            'color' => '<div class="color-field"><input type="color" value="' . e($v ?: '#000000') . '" data-color-sync>'
                . '<input type="text" id="' . $id . '" name="' . e($name) . '" value="' . e($v) . '" pattern="#[0-9a-fA-F]{3,8}"></div>',
            'number' => '<input type="number" id="' . $id . '" name="' . e($name) . '" value="' . e($v) . '"' . $ph . (isset($f['min']) ? ' min="' . (int)$f['min'] . '"' : '') . (isset($f['max']) ? ' max="' . (int)$f['max'] . '"' : '') . '>',
            'url' => '<input type="text" id="' . $id . '" name="' . e($name) . '" value="' . e($v) . '"' . ($ph ?: ' placeholder="/iletisim veya https://..."') . '>',
            'password' => '<input type="password" id="' . $id . '" name="' . e($name) . '" value="" autocomplete="new-password"'
                . ' placeholder="' . e($v !== '' && !is_array($v) ? '•••••••• (kayıtlı, değiştirmek için yazın)' : ($f['placeholder'] ?? '')) . '">',
            'toggle' => '<label class="toggle"><input type="hidden" name="' . e($name) . '" value="0"><input type="checkbox" id="' . $id . '" name="' . e($name) . '" value="1"' . ($v === '1' || $v === 'true' ? ' checked' : '') . '><span></span></label>',
            'select' => self::select($id, $name, self::normalizeOptions($f['options'] ?? []), (string)$v),
            'icon' => self::select($id, $name, ['' => '— Yok —'] + icon_list(), (string)$v, 'data-icon-select'),
            'collection' => self::select($id, $name, array_map(fn($c) => $c['label'], Theme::collections()), (string)$v),
            'repeater' => self::repeater($f, is_array($value) ? $value : [], $name),
            default => '<input type="text" id="' . $id . '" name="' . e($name) . '" value="' . e($v) . '"' . $ph . '>',
        };

        return '<div class="field field-' . e($type) . $wide . '"><label for="' . $id . '">' . $label . '</label>' . $control . $help . '</div>';
    }

    private static function normalizeOptions(array $opts): array
    {
        if (array_is_list($opts)) {
            $o = [];
            foreach ($opts as $x) {
                $o[(string)$x] = (string)$x;
            }
            return $o;
        }
        return $opts;
    }

    private static function select(string $id, string $name, array $opts, string $v, string $attr = ''): string
    {
        $h = '<select id="' . $id . '" name="' . e($name) . '" ' . $attr . '>';
        foreach ($opts as $val => $lab) {
            $h .= '<option value="' . e($val) . '"' . ((string)$val === $v ? ' selected' : '') . '>' . e($lab) . '</option>';
        }
        return $h . '</select>';
    }

    private static function repeater(array $f, array $rows, string $name): string
    {
        $sub = $f['fields'] ?? [];
        $itemLabel = e($f['item_label'] ?? 'Öğe');
        $titleField = $sub[0]['name'] ?? '';
        $h = '<div class="repeater" data-repeater><div class="repeater-items" data-sortable>';
        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }
            $key = 'r' . bin2hex(random_bytes(4));
            $h .= self::repeaterItem($sub, $row, $name . '[' . $key . ']', $itemLabel, (string)($row[$titleField] ?? ''));
        }
        $h .= '</div><template>' . self::repeaterItem($sub, [], $name . '[__R__]', $itemLabel, '') . '</template>';
        $h .= '<button type="button" class="btn btn-sm btn-ghost" data-add-item>+ ' . $itemLabel . ' ekle</button></div>';
        return $h;
    }

    private static function repeaterItem(array $sub, array $row, string $prefix, string $label, string $title): string
    {
        $inner = '';
        foreach ($sub as $sf) {
            $inner .= self::render($sf, $row[$sf['name']] ?? ($sf['default'] ?? null), $prefix);
        }
        return '<div class="repeater-item"><div class="repeater-head"><span class="drag" title="Sürükle">⋮⋮</span><span class="repeater-title">' . ($title !== '' ? e($title) : $label) . '</span>'
            . '<button type="button" class="icon-btn" data-move="up" title="Yukarı">↑</button><button type="button" class="icon-btn" data-move="down" title="Aşağı">↓</button>'
            . '<button type="button" class="icon-btn danger" data-remove-item title="Sil">✕</button></div>'
            . '<div class="repeater-body fields-grid">' . $inner . '</div></div>';
    }

    /* ---------- Sanitizing ---------- */

    public static function sanitizeAll(array $fields, mixed $input): array
    {
        $input = is_array($input) ? $input : [];
        $out = [];
        foreach ($fields as $f) {
            $out[$f['name']] = self::sanitize($f, $input[$f['name']] ?? null);
        }
        return $out;
    }

    public static function sanitize(array $f, mixed $v): mixed
    {
        $type = $f['type'] ?? 'text';
        if ($type === 'repeater') {
            $rows = [];
            foreach ((is_array($v) ? $v : []) as $row) {
                $clean = self::sanitizeAll($f['fields'] ?? [], $row);
                if (array_filter($clean, fn($x) => $x !== '' && $x !== '0' && $x !== [])) {
                    $rows[] = $clean;
                }
            }
            return $rows;
        }
        if ($type === 'password') {
            // Kept verbatim (no trim/strip_tags): passwords may contain any character
            return is_scalar($v) ? mb_substr(str_replace(["\r", "\n", "\0"], '', (string)$v), 0, 500) : '';
        }
        $v = is_scalar($v) ? trim((string)$v) : '';
        return match ($type) {
            'richtext' => clean_html($v),
            'textarea' => mb_substr(strip_tags($v), 0, 5000),
            'color' => preg_match('/^#[0-9a-fA-F]{3,8}$/', $v) ? $v : '',
            'number' => is_numeric($v) ? $v : '',
            'toggle' => $v === '1' ? '1' : '0',
            'url' => self::safeUrl($v),
            'image' => self::safeImage($v),
            'select' => array_key_exists($v, self::normalizeOptions($f['options'] ?? [])) ? $v : (string)($f['default'] ?? ''),
            'icon' => array_key_exists($v, icon_list()) ? $v : '',
            default => mb_substr(strip_tags($v), 0, 500),
        };
    }

    public static function safeUrl(string $v): string
    {
        if ($v === '' || preg_match('#^(https?://|/|\#|mailto:|tel:)#i', $v)) {
            return mb_substr($v, 0, 500);
        }
        if (preg_match('#^[a-z0-9\-/]+$#i', $v)) {
            return '/' . $v;
        }
        return '';
    }

    public static function safeImage(string $v): string
    {
        if ($v === '') {
            return '';
        }
        if (preg_match('#^https?://#i', $v)) {
            return mb_substr($v, 0, 500);
        }
        $v = ltrim($v, '/');
        if (str_starts_with($v, base_path() !== '' ? ltrim(base_path(), '/') . '/' : '\0')) {
            $v = substr($v, strlen(ltrim(base_path(), '/')) + 1);
        }
        return (str_starts_with($v, 'uploads/') || str_starts_with($v, 'themes/')) && !str_contains($v, '..') ? $v : '';
    }
}
