<?php
namespace Opencart\Catalog\Model\Extension\OcnMenuBuilder\Catalog;

use Opencart\System\Library\Extension\OcnThemeAiSimple\Notice;

if (!class_exists(Notice::class, false)) require_once DIR_EXTENSION . 'ocn_theme_ai_simple/system/library/notice.php';

class MenuBuilder extends \Opencart\System\Engine\Model {
	public const ICONS = [
		'bars', 'house', 'layer-group', 'laptop', 'desktop', 'mobile-screen-button', 'tablet-screen-button', 'camera',
		'headphones', 'keyboard', 'microchip', 'gamepad', 'plug', 'bag-shopping', 'cart-shopping', 'tag', 'tags', 'gift',
		'fire', 'star', 'heart', 'bolt', 'truck', 'box', 'shop', 'percent', 'rotate-left', 'circle-info', 'circle-question',
		'phone', 'envelope', 'comments', 'location-dot', 'clock', 'user', 'shield-halved', 'credit-card', 'globe',
		'file-lines', 'folder', 'link', 'list', 'book', 'gem', 'wrench', 'palette', 'shirt', 'bicycle'
	];

	public function apply(array $categories): array {
		if (!$categories || !$this->config->get('module_menu_builder_status')) return $categories;
		$settings = $this->config->get('module_menu_builder_sections');
		if (!is_array($settings) || !$settings) return $categories;
		$store = (int)$this->config->get('config_store_id');
		if ($store) {
			// OC merges store 0 into the storefront config. Do not expose the
			// default shop's links when this store has no menu of its own.
			$this->load->model('setting/setting');
			$local = $this->model_setting_setting->getSetting('module_menu_builder', $store);
			$settings = $local['module_menu_builder_sections'] ?? [];
			if (empty($local['module_menu_builder_status']) || !is_array($settings) || !$settings) return $categories;
		}

		// Only menu owners already present in the current storefront qualify.
		$owners = array_column($categories, null, 'category_id');
		$menus = $targets = [];
		foreach (array_slice($settings, 0, 24) as $entry) {
			$id = $entry['category_id'] ?? null;
			if (!is_int($id) || !isset($owners[$id]) || !empty($owners[$id]['parent_id'])
				|| empty($entry['status']) || empty($entry['groups']) || !is_array($entry['groups'])) continue;
			foreach (array_slice($entry['groups'], 0, 8) as $group) {
				if (!is_array($group)) continue;
				$ids = [];
				foreach (array_slice((array)($group['categories'] ?? []), 0, 20) as $target) {
					if (!is_int($target) || $target < 1) continue;
					$ids[$target] = $targets[$target] = $target;
				}
				$group['categories'] = array_values($ids);
				$menus[$id][] = $group;
			}
		}
		if (!$menus) return $categories;
		$this->load->model('setting/extension');
		$installed = $this->model_setting_extension->getExtensionByCode('module', 'menu_builder');
		if (($installed['extension'] ?? '') !== 'ocn_theme_ai_simple') return $categories;
		$language = (int)$this->config->get('config_language_id');
		$items = $targets ? $this->items($targets, $language) : [];
		foreach ($categories as &$category) {
			$id = $category['category_id'] ?? null;
			foreach ($menus[$id] ?? [] as $group) {
				$list = [];
				foreach ($group['categories'] as $target) {
					if (isset($items[$target])) $list[] = $items[$target];
				}
				$links = [];
				foreach (array_slice((array)($group['links'] ?? []), 0, 10) as $row) {
					$name = $this->label($row['name'] ?? [], $language);
					$href = $this->href($row['href'] ?? '');
					if ($name !== '' && $href !== '') $links[] = compact('name', 'href');
				}
				if (!$list && !$links) continue;
				$category['menu_groups'][] = [
					'title' => $this->label($group['title'] ?? [], $language),
					'image' => $this->image($group['image'] ?? ''),
					'categories' => $list,
					'links' => $links
				];
			}
		}
		unset($category);
		return $categories;
	}

	public function header(int $id): array {
		$row = $this->db->query("SELECT setting FROM " . DB_PREFIX . "module WHERE module_id=$id AND code='ocn_menu_builder.menu_builder'")->row;
		return $this->tree(json_decode($row['setting'] ?? '', true) ?: []);
	}

	// Match the actual route, never the category path a shopper followed to a product.
	private function visibleNodes(array $nodes, int $store, int $language): array {
		$get = $this->request->get ?? [];
		$page = match ($get['route'] ?? '') {
			'', 'common/home' => 'home',
			'product/category' => 'category',
			'product/product' => 'product',
			'product/manufacturer', 'product/manufacturer.info' => 'manufacturer',
			'information/information' => 'information',
			'product/search' => 'search',
			default => ''
		};
		$categories = [];
		$manufacturer = 0;
		$product = $page === 'product' ? (int)($get['product_id'] ?? 0) : 0;
		if ($page === 'category' && is_string($get['path'] ?? null)) {
			$parts = explode('_', $get['path']);
			$categories[(int)end($parts)] = true;
		}
		if (($get['route'] ?? '') === 'product/manufacturer.info') $manufacturer = (int)($get['manufacturer_id'] ?? 0);
		$filter = function (array $nodes, string $parent) use (&$filter, $page, &$product, &$categories, &$manufacturer, $store, $language): array {
			$result = [];
			foreach ($nodes as $node) {
				if (empty($node['status']) || (!empty($node['page']) && $node['page'] !== $page)) continue;
				$device = $node['device'] ?? '';
				if ($parent && $device && $parent !== $device) continue;
				$node['device'] = $device ?: $parent;
				$category = $node['category_id'] ?? 0;
				$brand = $node['manufacturer_id'] ?? 0;
				if ($product && ($category || $brand)) {
					$sql = "SELECT p.manufacturer_id,c.category_id FROM " . DB_PREFIX . "product p
						JOIN " . DB_PREFIX . "product_to_store s ON p.product_id=s.product_id AND s.store_id=$store
						JOIN " . DB_PREFIX . "product_description d ON p.product_id=d.product_id AND d.language_id=$language
						LEFT JOIN " . DB_PREFIX . "product_to_category c ON p.product_id=c.product_id
						WHERE p.product_id=$product AND p.status=1 AND p.date_available<=CURRENT_TIMESTAMP";
					foreach ($this->db->query($sql)->rows as $row) {
						$manufacturer = (int)$row['manufacturer_id'];
						$categories[(int)$row['category_id']] = true;
					}
					$product = 0;
				}
				if (($brand && $brand !== $manufacturer) || ($category && !isset($categories[$category]))) continue;
				if ($node['type'] === 'selection') {
					$node['children'] = [];
					foreach ($node['products'] as $id) $node['children'][] = ['type' => 'product', 'id' => $id, 'status' => 1, 'compact' => true];
				}
				$node['children'] = $filter($node['children'] ?? [], $node['device']);
				$result[] = $node;
			}
			return $result;
		};
		return $filter($nodes, '');
	}

	// Resolve all selected products in one query, including both OC 4.1 price tiers for one unit.
	private function products(array $ids, int $store, int $language): array {
		$group = (int)$this->config->get('config_customer_group_id');
		$visible = !$this->config->get('config_customer_price') || $this->customer->isLogged();
		$prices = '';
		if ($visible) {
			$prices = ',p.price,p.tax_class_id';
			foreach (['discount', 'special'] as $special => $field) {
				$prices .= ",(SELECT CASE d.type WHEN 'P' THEN p.price - p.price * (d.price / 100.0)
					WHEN 'S' THEN p.price - d.price ELSE d.price END FROM " . DB_PREFIX . "product_discount d
					WHERE d.product_id=p.product_id AND d.customer_group_id=$group AND d.quantity=1 AND d.special=$special
					AND (d.date_start='0000-00-00' OR d.date_start<CURRENT_TIMESTAMP)
					AND (d.date_end='0000-00-00' OR d.date_end>CURRENT_TIMESTAMP)
					ORDER BY d.priority,d.price LIMIT 1) AS $field";
			}
		}
		$sql = "SELECT p.product_id,p.image,t.name$prices,
			(SELECT pi.image FROM " . DB_PREFIX . "product_image pi WHERE pi.product_id=p.product_id
				ORDER BY pi.sort_order,pi.product_image_id LIMIT 1) AS second_image
			FROM " . DB_PREFIX . "product p
			JOIN " . DB_PREFIX . "product_to_store s ON p.product_id=s.product_id AND s.store_id=$store
			JOIN " . DB_PREFIX . "product_description t ON p.product_id=t.product_id AND t.language_id=$language
			WHERE p.status=1 AND p.date_available<=CURRENT_TIMESTAMP AND TRIM(t.name)<>''
			AND p.product_id IN (" . implode(',', $ids) . ")";
		$result = [];
		foreach ($this->db->query($sql)->rows as $row) {
			$id = (int)$row['product_id'];
			$price = $special = '';
			if ($visible) {
				$format = fn(float $amount): string => $this->currency->format(
					$this->tax->calculate($amount, $row['tax_class_id'], $this->config->get('config_tax')), $this->session->data['currency']);
				$price = $format($row['discount'] ?? $row['price']);
				if ((float)$row['special']) $special = $format($row['special']);
			}
			$result[$id] = [
				'name' => $row['name'], 'image' => $row['image'], 'price' => $price, 'special' => $special,
				'second_image' => $row['second_image'] !== $row['image'] ? $row['second_image'] : '',
				'href' => $this->url->link('product/product', ['language' => $this->config->get('config_language'), 'product_id' => $id])
			];
		}
		return $result;
	}

	public function tree(array $settings): array {
		$store = (int)$this->config->get('config_store_id');
		if (empty($settings['status']) || ($settings['store_id'] ?? -1) !== $store || empty($settings['nodes'])) return [];
		$this->load->model('setting/extension');
		$installed = $this->model_setting_extension->getExtensionByCode('module', 'menu_builder');
		if (($installed['extension'] ?? '') !== 'ocn_theme_ai_simple') return [];
		$language = (int)$this->config->get('config_language_id');
		$code = $this->config->get('config_language');
		$ids = $targets = [];
		$collect = function (array $nodes) use (&$collect, &$ids): void {
			foreach ($nodes as $node) {
				if (empty($node['status'])) continue;
				if (!empty($node['id'])) $ids[$node['type']][(int)$node['id']] = (int)$node['id'];
				if ($node['children']) $collect($node['children']);
			}
		};
		$settings['nodes'] = $this->visibleNodes($settings['nodes'], $store, $language);
		$collect($settings['nodes']);
		if (!empty($ids['product'])) $targets['product'] = $this->products($ids['product'], $store, $language);
		if (!empty($ids['category'])) $targets['category'] = $this->items($ids['category'], $language);
		foreach (['manufacturer','information'] as $type) {
			if (empty($ids[$type])) continue;
			$key = $type . '_id';
			$values = implode(',', $ids[$type]);
			$sql = $type === 'information'
				? "SELECT i.information_id AS id, d.title AS name FROM " . DB_PREFIX . "information i
					JOIN " . DB_PREFIX . "information_description d ON i.information_id=d.information_id AND d.language_id=$language AND i.status=1"
				: "SELECT i.manufacturer_id AS id, i.name FROM " . DB_PREFIX . "manufacturer i";
			$sql .= " JOIN " . DB_PREFIX . "{$type}_to_store s ON i.$key=s.$key AND s.store_id=$store WHERE i.$key IN ($values)";
			$route = $type === 'information' ? 'information/information' : 'product/manufacturer.info';
			foreach ($this->db->query($sql)->rows as $row) {
				$targets[$type][$row['id']] = ['name' => $row['name'], 'href' => $this->url->link($route, ['language' => $code, $key => $row['id']])];
			}
		}
		$render = function (array $nodes) use (&$render, $language, $targets): array {
			$result = [];
			foreach ($nodes as $node) {
				if (empty($node['status'])) continue;
				$label = $this->label($node['labels'] ?? [], $language);
				$href = '';
				$item = [];
				if (isset($node['id'])) {
					$item = $targets[$node['type']][$node['id']] ?? null;
					if (!$item) continue;
					if ($label === '') $label = html_entity_decode($item['name'], ENT_QUOTES, 'UTF-8');
					$href = html_entity_decode($item['href'], ENT_QUOTES, 'UTF-8');
				} elseif (in_array($node['type'], ['link','banner'], true)) {
					$href = $this->href($node['href']);
					if (!$href) continue;
				}
				if ($label === '') continue;
				$children = $render($node['children']);
				if (!$href && !$children) continue;
				$device = $node['device'];
				if (!$href) {
					$devices = array_unique(array_column($children, 'device'));
					if (count($devices) === 1) $device = reset($devices);
				}
				[$width, $height] = match ($node['type']) {
					'banner' => [640, 320],
					'product' => empty($node['compact']) ? [360, 360] : [112, 112],
					default => [96, 64]
				};
				$logo = $this->image($node['logo'] ?? '', $width, $height);
				if (!$logo && $node['type'] === 'banner') continue;
				if (!$logo && !empty($item['image'])) $logo = $this->image($item['image'], $width, $height);
				$icon = $node['icon'] ?? '';
				$tone = $node['tone'] ?? 'primary';
				$hover = $node['hover'] ?? '';
				$defaultPhoto = $node['type'] === 'product' && empty($node['logo']);
				if ($hover === '' && $defaultPhoto && $logo) $hover = $item['second_image'] ?? '';
				$result[] = [
					'name' => $label, 'href' => $href, 'children' => $children,
					'hover' => $hover !== '' ? $this->image($hover, $width, $height) : '',
					'icon' => in_array($icon, self::ICONS, true) ? $icon : '',
					'type' => $node['type'], 'device' => $device, 'logo' => $logo,
					'price' => $item['price'] ?? '', 'special' => $item['special'] ?? '',
					'tone' => in_array($tone, ['primary', 'success', 'danger', 'warning'], true) ? $tone : 'primary',
					'badge' => $this->label($node['badge'] ?? [], $language, 24),
					'caption' => $this->label($node['caption'] ?? [], $language)
				];
			}
			return $result;
		};
		$nodes = $render($settings['nodes']);
		if (!$nodes) return [];
		$display = $settings['display'] ?? 'grid';
		$mobile = $settings['mobile'] ?? '';
		$columns = $settings['columns'] ?? 0;
		$more = $settings['more'] ?? 0;
		return [
			'nodes' => $nodes, 'title' => $this->label($settings['title'] ?? [], $language),
			'display' => in_array($display, ['horizontal', 'vertical'], true) ? $display : 'grid',
			'mobile' => in_array($mobile, ['levels', 'accordion'], true) ? $mobile : '',
			'columns' => is_int($columns) && $columns >= 1 && $columns <= 6 ? $columns : 0,
			'more' => is_int($more) && $more >= 1 && $more <= 12 ? $more : 0
		];
	}

	private function label(mixed $translations, int $language, int $limit = 100): string {
		$text = is_array($translations) ? ($translations[$language] ?? '') : '';
		return is_string($text) && strip_tags($text) === $text && mb_strlen($text, 'UTF-8') <= $limit ? trim($text) : '';
	}

	private function href(mixed $href): string {
		if (!is_string($href) || !Notice::validLink($href)) return '';
		if (!str_starts_with($href, 'index.php?')) return $href;
		if (!preg_match('~^index\.php\?route=[^&#]+~D', $href)) return '';
		$parts = explode('#', $href, 2);
		parse_str(substr($parts[0], 10), $query);
		if (!array_key_exists('language', $query)) {
			$parts[0] .= '&language=' . rawurlencode($this->config->get('config_language'));
		}
		return implode('#', $parts);
	}

	private function image(mixed $path, int $width = 160, int $height = 100): string {
		// Recheck files after settings import, deletion or symlink changes.
		if (!is_string($path) || !str_starts_with($path, 'catalog/') || mb_strlen($path, 'UTF-8') > 255
			|| preg_match('~(?:^|/)\.{1,2}(?:/|$)|//|[\x00-\x1f\x7f\\\\:?#<>"]~', $path)
			|| !preg_match('/\.(?:png|jpe?g|gif|webp)$/iD', $path)
			|| html_entity_decode($path, ENT_QUOTES, 'UTF-8') !== $path) return '';
		$base = realpath(DIR_IMAGE . 'catalog');
		$file = realpath(DIR_IMAGE . $path);
		if (!$base || !$file || !str_starts_with($file, $base . DIRECTORY_SEPARATOR) || !is_file($file)) return '';
		if (!in_array(@getimagesize($file)[2] ?? null, [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_GIF, IMAGETYPE_WEBP], true)) return '';
		try {
			$this->load->model('tool/image');
			return (string)$this->model_tool_image->resize($path, $width, $height);
		} catch (\Throwable) {
			return '';
		}
	}

	// Fetch the selected categories, their ancestors and one level of
	// children in one query. No catalog-wide traversal or per-item counts.
	private function items(array $targets, int $language): array {
		$ids = implode(',', $targets);
		$store = (int)$this->config->get('config_store_id');
		$rows = $this->db->query("SELECT c.category_id,c.parent_id,d.name FROM " . DB_PREFIX . "category c
			JOIN " . DB_PREFIX . "category_to_store s ON s.category_id=c.category_id AND s.store_id=$store
			JOIN " . DB_PREFIX . "category_description d ON d.category_id=c.category_id AND d.language_id=$language
			WHERE c.status=1 AND (c.category_id IN ($ids) OR c.parent_id IN ($ids) OR c.category_id IN (
				SELECT cp.path_id FROM " . DB_PREFIX . "category_path cp WHERE cp.category_id IN ($ids)))
			ORDER BY c.sort_order,LOWER(d.name),c.category_id")->rows;
		$nodes = $children = [];
		foreach ($rows as $row) {
			$id = (int)$row['category_id'];
			$parent = (int)$row['parent_id'];
			$nodes[$id] = $row;
			if (isset($targets[$parent])) $children[$parent][] = $id;
		}

		$items = [];
		$code = $this->config->get('config_language');
		foreach ($targets as $id) {
			// Build the true path, even for a group linked from another root.
			// A missing translation, inactive ancestor or cycle invalidates it.
			$path = [];
			for ($node = $id; $node; $node = (int)$nodes[$node]['parent_id']) {
				if (!isset($nodes[$node]) || isset($path[$node]) || trim($nodes[$node]['name']) === '') continue 2;
				$path[$node] = $node;
			}
			$path = implode('_', array_reverse($path));
			$sub = [];
			foreach ($children[$id] ?? [] as $child) {
				if (trim($nodes[$child]['name']) === '') continue;
				$sub[] = [
					'category_id' => $child, 'name' => $nodes[$child]['name'],
					'href' => $this->url->link('product/category', ['language' => $code, 'path' => $path . '_' . $child])
				];
			}
			$items[$id] = [
				'category_id' => $id, 'name' => $nodes[$id]['name'], 'children' => $sub,
				'href' => $this->url->link('product/category', ['language' => $code, 'path' => $path])
			];
		}
		return $items;
	}
}
