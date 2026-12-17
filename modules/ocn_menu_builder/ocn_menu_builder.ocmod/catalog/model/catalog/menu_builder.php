<?php
namespace Opencart\Catalog\Model\Extension\OcnMenuBuilder\Catalog;

use Opencart\System\Library\Extension\OcnThemeAiSimple\Notice;

if (!class_exists(Notice::class, false)) require_once DIR_EXTENSION . 'ocn_theme_ai_simple/system/library/notice.php';

class MenuBuilder extends \Opencart\System\Engine\Model {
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

	private function label(mixed $translations, int $language): string {
		$text = is_array($translations) ? ($translations[$language] ?? '') : '';
		return is_string($text) && strip_tags($text) === $text && mb_strlen($text, 'UTF-8') <= 100 ? trim($text) : '';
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

	private function image(mixed $path): string {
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
			return (string)$this->model_tool_image->resize($path, 160, 100);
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
