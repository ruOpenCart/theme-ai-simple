<?php
namespace Opencart\System\Library\Extension\OcnThemeAiSimple;

final class HomeLayout {
    public const PAGES = [
        'category' => ['top', 'intro', 'children', 'listing', 'bottom'],
        'manufacturer' => ['top', 'intro', 'listing', 'bottom'],
        'information' => ['top', 'article', 'back', 'bottom']
    ];

    public static function page(string $type, mixed $input): array {
        $keys = self::PAGES[$type] ?? [];
        $input = is_array($input) ? $input : [];
        $blocks = self::order(array_fill_keys($keys, []), $input);
        foreach (['listing', 'article', 'intro'] as $key) {
            if (isset($blocks[$key])) $blocks[$key]['device'] = 'all';
        }
        if (isset($blocks['listing'])) {
            foreach (['width', 'tablet_width', 'phone_width'] as $field) $blocks['listing'][$field] = '12';
        }
        return ['enabled' => (int)(($input['enabled'] ?? 0) == 1), 'blocks' => $blocks, 'finish' => self::finish($input)];
    }

    public const FINISH = [
        'radius' => ['auto','0','8','16','24'],
        'shadow' => ['none','light','deep'],
        'border' => ['none','thin','accent'],
        'gap' => ['auto','0','8','16','24','32']
    ];

    public static function finish(mixed $layout): array {
        $result = [];
        foreach (self::FINISH as $key => $values) {
            $value = $layout['finish'][$key] ?? null;
            $result[$key] = in_array($value, $values, true) ? $value : $values[0];
        }
        return $result;
    }

    public static function drafts(string $type, mixed $raw): ?array {
        if (!is_string($raw) || !in_array($type, ['category','manufacturer'], true)) return null;
        $data = json_decode(htmlspecialchars_decode($raw, ENT_COMPAT), true);
        if (!is_array($data['items'] ?? null) || !is_array($data['base'] ?? null)) return null;
        $result = ['items'=>[]];
        foreach (['base'=>$data['base']] + $data['items'] as $id => $layout) {
            if ($id !== 'base' && (!is_int($id) || $id < 1)) return null;
            if (!isset($layout['enabled']) || !is_array($layout['blocks'] ?? null)
                || array_diff(self::PAGES[$type], array_keys($layout['blocks']))) return null;
            if ($id === 'base') $result['base'] = self::page($type, $layout);
            else $result['items'][$id] = self::page($type, $layout);
        }
        return $result;
    }

    // Only routes already assigned by Design > Layouts are eligible.
    public static function blocks(object $db, int $store, int $fallback, mixed $settings): array {
        $route = $db->query("SELECT layout_id FROM " . DB_PREFIX . "layout_route WHERE store_id = " . $store . " AND 'common/home' LIKE route ORDER BY route DESC LIMIT 1");
        $id = (int)($route->row['layout_id'] ?? $fallback);
        $rows = $db->query("SELECT code FROM " . DB_PREFIX . "layout_module WHERE layout_id = " . $id . " AND position IN ('content_top','content_bottom') ORDER BY position DESC,sort_order,layout_module_id")->rows;
        $seen = $blocks = [];
        foreach ($rows as $row) {
            $code = $row['code'];
            if (!preg_match('/^[a-z0-9_]+\.[a-z0-9_]+(?:\.\d+)?$/iD', $code)) continue;
            $seen[$code] = ($seen[$code] ?? 0) + 1;
            $key = str_replace('.', '-', $code) . '-' . $seen[$code];
            $blocks[$key] = ['code' => $code, 'label' => $code];
            $parts = explode('.', $code);
            if (isset($parts[2])) {
                $info = $db->query("SELECT name FROM " . DB_PREFIX . "module WHERE module_id=" . (int)$parts[2])->row;
                $blocks[$key]['label'] = $info['name'] ?? $code;
            }
        }
        return self::order($blocks, $settings);
    }

    public const BLOCK_FIELDS = [
        'width' => ['12','8','6','4'],
        'tablet_width' => ['auto','12','8','6','4'],
        'phone_width' => ['12','6'],
        'tone' => ['none','muted','accent'],
        'space' => ['0','8','16','24','32'],
        'device' => ['all','desktop','phone','hidden','tablet','pc'],
        'frame' => ['inherit','none','thin','accent']
    ];

    private static function block(array $values): array {
        $result = [];
        foreach (self::BLOCK_FIELDS as $field => $allowed) {
            $result[$field] = in_array($values[$field] ?? null, $allowed, true) ? $values[$field] : $allowed[0];
        }
        return $result;
    }

    public static function sections(mixed $input): array {
        if (is_string($input)) $input = json_decode(htmlspecialchars_decode($input, ENT_COMPAT), true);
        if (!is_array($input)) return [];
        $result = [];
        foreach (array_slice($input, 0, 12) as $item) {
            $name = $item['name'] ?? null;
            if (!is_string($name) || !preg_match('/^[^\p{C}<>]{1,48}$/uD', trim($name))) continue;
            $result[] = ['name' => trim($name), 'fields' => self::block((array)($item['fields'] ?? []))];
        }
        return $result;
    }

    public static function order(array $blocks, mixed $settings): array {
        $saved = self::clean($settings)['blocks'];
        $result = [];
        foreach (array_intersect_key($saved, $blocks) + $blocks as $key => $_) {
            $result[$key] = $blocks[$key] + ($saved[$key] ?? []) + self::block([]);
        }
        return $result;
    }

    public static function clean(mixed $settings): array {
        $result = ['enabled'=> (int)(($settings['enabled'] ?? '') == '1'), 'blocks'=>[], 'finish'=>self::finish($settings)];
        foreach (array_slice((array)($settings['blocks'] ?? []), 0, 100, true) as $key=>$row) {
            if (!is_array($row) || !preg_match('/^[a-z0-9_-]{1,160}$/iD', $key)) continue;
            $result['blocks'][$key] = self::block($row);
        }
        return $result;
    }
}

