<?php
namespace Opencart\Admin\Model\Extension\OcnMenuBuilder;

use InvalidArgumentException;
use Opencart\System\Library\Extension\OcnThemeAiSimple\Notice;

if (!class_exists(Notice::class, false)) require_once DIR_EXTENSION . 'ocn_theme_ai_simple/system/library/notice.php';

class MenuTree extends \Opencart\System\Engine\Model {
	public const CODE = 'ocn_menu_builder.menu_builder';
	public const POSITIONS = ['content_top', 'content_bottom', 'column_left', 'column_right'];
	public const LIMIT = 100;
	public const DEPTH = 4;
	public const ICONS = [
		'bars', 'house', 'layer-group', 'laptop', 'desktop', 'mobile-screen-button', 'tablet-screen-button', 'camera',
		'headphones', 'keyboard', 'microchip', 'gamepad', 'plug', 'bag-shopping', 'cart-shopping', 'tag', 'tags', 'gift',
		'fire', 'star', 'heart', 'bolt', 'truck', 'box', 'shop', 'percent', 'rotate-left', 'circle-info', 'circle-question',
		'phone', 'envelope', 'comments', 'location-dot', 'clock', 'user', 'shield-halved', 'credit-card', 'globe',
		'file-lines', 'folder', 'link', 'list', 'book', 'gem', 'wrench', 'palette', 'shirt', 'bicycle'
	];

	public function icons(): array {
		return self::ICONS;
	}

	public function options(array $input): array {
		$display = $input['display'] ?? 'grid';
		$mobile = $input['mobile'] ?? '';
		if (!in_array($display, ['grid', 'horizontal', 'vertical'], true)
			|| !in_array($mobile, ['', 'levels', 'accordion'], true)) throw new InvalidArgumentException('error_tree_options');
		$options = compact('display', 'mobile');
		foreach (['columns' => 6, 'more' => 12] as $field => $limit) {
			$value = $input[$field] ?? 0;
			if ((!is_int($value) && !is_string($value)) || (string)(int)$value !== (string)$value
				|| $value < 0 || $value > $limit) throw new InvalidArgumentException('error_tree_options');
			$options[$field] = (int)$value;
		}
		return $options;
	}

	private function thumb(string $logo): string {
		if ($logo === '') return '';
		$this->load->model('extension/ocn_menu_builder/menu_builder');
		return $this->model_extension_ocn_menu_builder_menu_builder->getThumb($logo);
	}

	public function menus(int $store): array {
		$this->load->model('setting/module');
		$list = [];
		foreach ($this->model_setting_module->getModulesByCode(self::CODE) as $row) {
			$data = json_decode($row['setting'], true);
			if ((int)($data['store_id'] ?? -1) !== $store) continue;
			$list[(int)$row['module_id']] = ['name' => $row['name'], 'status' => !empty($data['status'])];
		}
		return $list;
	}

	public function instance(int $id): array {
		$row = $this->db->query("SELECT setting FROM " . DB_PREFIX . "module WHERE module_id=$id AND code='" . self::CODE . "'")->row;
		return json_decode($row['setting'] ?? '', true) ?: [];
	}

	public function targets(int $store, string $type, string $search = '', array $ids = [], ?int $parent = null): array {
		if (!in_array($type, ['category','information','manufacturer','product'], true)) return [];
		$language = (int)$this->config->get('config_language_id');
		$key = $type . '_id';
		$name = match ($type) {
			'information' => 'd.title',
			'manufacturer' => 't.name',
			default => 'd.name'
		};
		$sql = "SELECT t.$key AS id, $name AS name FROM " . DB_PREFIX . "$type t
			JOIN " . DB_PREFIX . "{$type}_to_store s ON s.$key=t.$key AND s.store_id=$store";
		if ($type !== 'manufacturer') {
			$sql .= " JOIN " . DB_PREFIX . "{$type}_description d ON t.$key=d.$key AND d.language_id=$language AND t.status=1";
		}
		$sql .= " WHERE TRIM($name)<>''";
		if ($type === 'product') $sql .= " AND t.date_available<=CURRENT_TIMESTAMP";
		if ($ids) {
			$sql .= " AND t.$key IN (" . implode(',', array_map('intval', $ids)) . ")";
		} elseif ($parent !== null && $type === 'category') {
			$sql .= " AND t.parent_id=$parent ORDER BY t.sort_order, name, id LIMIT " . (self::LIMIT + 1);
		} else {
			$term = $this->db->escape($search);
			$model = $type === 'product' ? " OR t.model LIKE '%$term%'" : '';
			$sql .= " AND ($name LIKE '%$term%'$model OR t.$key=" . (int)$search . ") ORDER BY name, id LIMIT 30";
		}
		$items = [];
		foreach ($this->db->query($sql)->rows as $row) {
			$items[] = ['id' => (int)$row['id'], 'name' => html_entity_decode($row['name'], ENT_QUOTES, 'UTF-8')];
		}
		return $items;
	}

	public function editorNodes(array $nodes, int $store): array {
		$ids = $names = [];
		$walk = function (array &$items, bool $fill) use (&$walk, &$ids, &$names): void {
			foreach ($items as &$node) {
				if ($fill) {
					$node += ['device' => '', 'page' => '', 'category_id' => 0, 'manufacturer_id' => 0];
					$node += ['icon' => '', 'logo' => '', 'tone' => 'primary', 'caption' => [], 'badge' => []];
					$node['thumb'] = $this->thumb($node['logo']);
					$node['hover'] ??= '';
					$node['hover_thumb'] = $this->thumb($node['hover']);
				}
				if (isset($node['id'])) {
					$type = $node['type'];
					$id = $node['id'];
					if ($fill) $node['target'] = $names[$type][$id] ?? '';
					else $ids[$type][$id] = $id;
				}
				foreach (['category','manufacturer'] as $type) {
					$id = $node[$type . '_id'] ?? 0;
					if ($fill) $node[$type . '_name'] = $names[$type][$id] ?? '';
					elseif ($id) $ids[$type][$id] = $id;
				}
				foreach ($node['products'] ?? [] as $id) {
					if ($fill) $node['product_names'][$id] = $names['product'][$id] ?? '';
					else $ids['product'][$id] = $id;
				}
				$walk($node['children'], $fill);
			}
		};
		$walk($nodes, false);
		foreach ($ids as $type => $selected) {
			$names[$type] = array_column($this->targets($store, $type, '', $selected), 'name', 'id');
		}
		$walk($nodes, true);
		return $nodes;
	}

	private function labels(mixed $values, array $languages, int $limit = 100, string $error = 'error_tree'): array {
		if (!is_array($values)) throw new InvalidArgumentException($error);
		$result = [];
		foreach ($values as $id => $text) {
			if (!isset($languages[$id]) || !is_string($text) || mb_strlen($text) > $limit || strip_tags($text) !== $text
				|| preg_match('/[\x00-\x1f\x7f]/', $text)) throw new InvalidArgumentException($error);
			if (trim($text) !== '') $result[$id] = trim($text);
		}
		return $result;
	}

	private function branch(mixed $nodes, int $depth, array $languages, array &$ids, int &$count): array {
		if (!is_array($nodes) || !array_is_list($nodes) || ($nodes && $depth > self::DEPTH)) throw new InvalidArgumentException('error_tree');
		$items = [];
		foreach ($nodes as $node) {
			if (++$count > self::LIMIT || !is_array($node)) throw new InvalidArgumentException('error_tree');
			$type = $node['type'] ?? '';
			$labels = $this->labels($node['labels'] ?? [], $languages);
			$item = ['type' => $type, 'labels' => $labels, 'status' => (int)!empty($node['status'])];
			$icon = $node['icon'] ?? '';
			$tone = $node['tone'] ?? 'primary';
			$logo = $node['logo'] ?? '';
			if (($icon !== '' && !in_array($icon, self::ICONS, true))
				|| !in_array($tone, ['primary', 'success', 'danger', 'warning'], true)) throw new InvalidArgumentException('error_tree_decor');
			if (!is_string($logo) || ($logo !== '' && $this->thumb($logo) === '')) throw new InvalidArgumentException('error_menu_builder_image');
			$item += compact('icon', 'tone', 'logo');
			$item['hover'] = $node['hover'] ?? '';
			if (!is_string($item['hover']) || ($item['hover'] !== '' && $this->thumb($item['hover']) === '')) throw new InvalidArgumentException('error_menu_builder_image');
			$item['badge'] = $this->labels($node['badge'] ?? [], $languages, 24, 'error_tree_decor');
			$item['caption'] = $this->labels($node['caption'] ?? [], $languages, 100, 'error_tree_decor');
			$item['page'] = $node['page'] ?? '';
			$item['device'] = $node['device'] ?? '';
			if (!in_array($item['page'], ['', 'home', 'category', 'product', 'manufacturer', 'information', 'search'], true)
				|| !in_array($item['device'], ['', 'desktop', 'mobile'], true)) throw new InvalidArgumentException('error_tree_conditions');
			foreach (['category', 'manufacturer'] as $scope) {
				$id = $node[$scope . '_id'] ?? 0;
				if (!is_int($id) || $id < 0 || $id > 2147483647) throw new InvalidArgumentException('error_tree_conditions');
				$item[$scope . '_id'] = $id;
				if ($id) $ids[$scope][$id] = $id;
			}
			if (in_array($type, ['selection','product','banner'], true) && !empty($node['children'])) throw new InvalidArgumentException('error_tree_leaf');
			if (in_array($type, ['category', 'information', 'manufacturer', 'product'], true)) {
				$id = $node['id'] ?? 0;
				if (!is_int($id) || $id < 1 || $id > 2147483647) throw new InvalidArgumentException('error_target');
				$ids[$type][$id] = $item['id'] = $id;
			} elseif (in_array($type, ['group', 'link', 'banner', 'selection'], true)) {
				if (!$labels) throw new InvalidArgumentException('error_node_name');
				if ($type === 'selection') {
					$products = $node['products'] ?? [];
					if (!is_array($products) || !array_is_list($products) || !$products || count($products) > 8) throw new InvalidArgumentException('error_tree_selection');
					$selected = [];
					foreach ($products as $id) {
						if (!is_int($id) || $id < 1 || $id > 2147483647 || isset($selected[$id])) throw new InvalidArgumentException('error_tree_selection');
						$ids['product'][$id] = $selected[$id] = $id;
					}
					$item['products'] = $products;
				}
				if ($type === 'banner' && !$logo) throw new InvalidArgumentException('error_menu_builder_image');
				if ($type === 'link' || $type === 'banner') {
					$link = $node['href'] ?? '';
					if (!is_string($link) || !$link || !Notice::validLink($link)
						|| (str_starts_with($link, 'index.php?') && !str_starts_with($link, 'index.php?route='))) {
						throw new InvalidArgumentException('error_menu_builder_link');
					}
					$item['href'] = $link;
				}
			} else {
				throw new InvalidArgumentException('error_tree');
			}
			$item['children'] = $this->branch($node['children'] ?? [], $depth + 1, $languages, $ids, $count);
			if ($type === 'group' && !$item['children']) throw new InvalidArgumentException('error_empty_group');
			$items[] = $item;
		}
		return $items;
	}

	public function normalize(array $input, int $store, array $languageIds): array {
		$name = is_string($input['name'] ?? null) ? trim($input['name']) : '';
		if (mb_strlen($name) < 3 || mb_strlen($name) > 64 || strpbrk($name, '<>') !== false) throw new InvalidArgumentException('error_tree_name');
		$languages = array_fill_keys($languageIds, true);
		$count = 0;
		$ids = [];
		$nodes = $this->branch($input['nodes'] ?? null, 1, $languages, $ids, $count);
		if (!$nodes) throw new InvalidArgumentException('error_tree');
		foreach ($ids as $type => $selected) {
			if (count($this->targets($store, $type, '', $selected)) !== count($selected)) throw new InvalidArgumentException('error_target');
		}
		return ['name' => $name, 'store_id' => $store, 'status' => (int)!empty($input['status']),
			'title' => $this->labels($input['title'] ?? [], $languages), 'nodes' => $nodes] + $this->options($input);
	}

	public function placements(int $id): array {
		if (!$id) return [];
		$code = self::CODE . '.' . $id;
		return $this->db->query("SELECT layout_id, position, sort_order FROM " . DB_PREFIX . "layout_module
			WHERE code='$code' ORDER BY layout_id, position, sort_order")->rows;
	}

	public function checkPlacements(mixed $input): array {
		if (!is_array($input) || !array_is_list($input)) throw new InvalidArgumentException('error_layout');
		$this->load->model('design/layout');
		$layouts = array_column($this->model_design_layout->getLayouts(), 'layout_id', 'layout_id');
		$rows = [];
		foreach ($input as $row) {
			$id = filter_var($row['layout_id'] ?? null, FILTER_VALIDATE_INT);
			$position = $row['position'] ?? '';
			$order = filter_var($row['sort_order'] ?? null, FILTER_VALIDATE_INT);
			if (!$id || !isset($layouts[$id]) || !in_array($position, self::POSITIONS, true)
				|| $order === false || abs($order) > 2147483647 || isset($rows[$id . $position])) throw new InvalidArgumentException('error_layout');
			$rows[$id . $position] = ['layout_id' => $id, 'position' => $position, 'sort_order' => $order];
		}
		return array_values($rows);
	}

	public function assign(int $id, array $rows): void {
		$code = self::CODE . '.' . $id;
		$this->db->query("DELETE FROM " . DB_PREFIX . "layout_module WHERE code='$code'");
		$this->load->model('design/layout');
		foreach ($rows as $row) $this->model_design_layout->addModule($row['layout_id'], ['code' => $code] + $row);
	}
}
