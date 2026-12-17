<?php
namespace Opencart\Admin\Model\Extension\OcnMenuBuilder;

use InvalidArgumentException;
use Opencart\System\Library\Extension\OcnThemeAiSimple\Notice;

if (!class_exists(Notice::class, false)) require_once DIR_EXTENSION . 'ocn_theme_ai_simple/system/library/notice.php';

class MenuBuilder extends \Opencart\System\Engine\Model {
	// Only the possible menu owners are needed when opening the editor.
	public function getCategories(int $storeId): array {
		$language = (int)$this->config->get('config_language_id');
		$rows = $this->db->query("SELECT c.category_id,d.name FROM " . DB_PREFIX . "category c
			JOIN " . DB_PREFIX . "category_to_store s ON s.category_id=c.category_id AND s.store_id=$storeId
			JOIN " . DB_PREFIX . "category_description d ON d.category_id=c.category_id AND d.language_id=$language
			WHERE c.parent_id=0 AND c.status=1 ORDER BY c.sort_order, LOWER(d.name),c.category_id")->rows;
		return array_map(static fn(array $row): array => [
			'category_id' => (int)$row['category_id'], 'name' => html_entity_decode($row['name'], ENT_QUOTES, 'UTF-8'), 'top' => true
		], $rows);
	}

	private function validImage(string $path): bool {
		if (!str_starts_with($path, 'catalog/') || mb_strlen($path, 'UTF-8') > 255
			|| preg_match('~(?:^|/)\.{1,2}(?:/|$)|//|[\x00-\x1f\x7f\\\\:?#<>"]~', $path)
			|| !preg_match('/\.(?:png|jpe?g|gif|webp)$/iD', $path)
			|| html_entity_decode($path, ENT_QUOTES, 'UTF-8') !== $path) return false;
		$base = realpath(DIR_IMAGE . 'catalog');
		$file = realpath(DIR_IMAGE . $path);
		if (!$base || !$file || !str_starts_with($file, $base . DIRECTORY_SEPARATOR) || !is_file($file)) return false;
		return in_array(@getimagesize($file)[2] ?? null, [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_GIF, IMAGETYPE_WEBP], true);
	}

	public function getThumb(string $path): string {
		if (!$this->validImage($path)) return '';
		try {
			$this->load->model('tool/image');
			return (string)$this->model_tool_image->resize($path, 100, 64);
		} catch (\Throwable) {
			return '';
		}
	}

	private function id(mixed $value): int {
		if ((!is_int($value) && !is_string($value)) || !filter_var($value, FILTER_VALIDATE_INT,
			['options' => ['min_range' => 1, 'max_range' => 2147483647]])) throw new InvalidArgumentException('error_menu_builder_category');
		return (int)$value;
	}

	private function labels(mixed $input, array $languages, bool $required): array {
		$error = $required ? 'error_menu_builder_link' : 'error_menu_builder';
		if (!is_array($input)) throw new InvalidArgumentException($error);
		$labels = [];
		foreach ($input as $id => $label) {
			if (!is_int($id) || !isset($languages[$id]) || !is_string($label) || mb_strlen($label, 'UTF-8') > 100
				|| strip_tags($label) !== $label || preg_match('/[\x00-\x1f\x7f]/', $label)) throw new InvalidArgumentException($error);
			$label = trim($label);
			if ($label !== '') $labels[$id] = $label;
		}
		if ($required && !$labels) throw new InvalidArgumentException($error);
		return $labels;
	}

	// The controller passes decoded JSON. Store plain strings for Twig |e.
	public function normalize(mixed $input, int $storeId, array $languageIds): array {
		if (!is_array($input) || !array_is_list($input) || count($input) > 24) throw new InvalidArgumentException('error_menu_builder');
		$languages = array_fill_keys(array_map('intval', $languageIds), true);
		$menus = $targets = [];
		foreach ($input as $entry) {
			if (!is_array($entry) || !in_array($entry['status'] ?? null, [0,1,'0','1'], true)
				|| empty($entry['groups']) || !is_array($entry['groups']) || !array_is_list($entry['groups']) || count($entry['groups']) > 8) {
				throw new InvalidArgumentException('error_menu_builder');
			}
			$id = $this->id($entry['category_id'] ?? null);
			if (isset($menus[$id])) throw new InvalidArgumentException('error_menu_builder_category');
			$groups = [];
			foreach ($entry['groups'] as $group) {
				if (!is_array($group)) throw new InvalidArgumentException('error_menu_builder');
				$title = $this->labels($group['title'] ?? [], $languages, false);
				$image = $group['image'] ?? '';
				if (!is_string($image) || ($image !== '' && !$this->validImage($image))) throw new InvalidArgumentException('error_menu_builder_image');
				$ids = $group['categories'] ?? [];
				$rows = $group['links'] ?? [];
				if (!is_array($ids) || !array_is_list($ids) || count($ids) > 20) throw new InvalidArgumentException('error_menu_builder_category');
				if (!is_array($rows) || !array_is_list($rows) || count($rows) > 10) throw new InvalidArgumentException('error_menu_builder_link');
				$categories = [];
				foreach ($ids as $value) {
					$category = $this->id($value);
					$categories[$category] = $category;
					$targets[$category] = $category;
				}
				$categories = array_values($categories);
				$links = [];
				foreach ($rows as $row) {
					$href = $row['href'] ?? '';
					if (!is_string($href) || $href === '' || !Notice::validLink($href)
						|| (str_starts_with($href, 'index.php?') && !preg_match('~^index\.php\?route=[^&#]+~D', $href))) {
						throw new InvalidArgumentException('error_menu_builder_link');
					}
					$name = $this->labels($row['name'] ?? [], $languages, true);
					$links[] = compact('name', 'href');
				}
				if (!$categories && !$links) throw new InvalidArgumentException('error_menu_builder');
				$groups[] = compact('title', 'image', 'categories', 'links');
			}
			$menus[$id] = ['category_id' => $id, 'status' => (int)$entry['status'], 'groups' => $groups];
			$targets[$id] = $id;
		}
		if (!$menus) return [];

		// Validate only referenced categories. A disabled or unassigned
		// ancestor also makes a category unavailable for this store.
		$ids = implode(',', $targets);
		$rows = $this->db->query("SELECT c.category_id,c.parent_id FROM " . DB_PREFIX . "category c
			JOIN " . DB_PREFIX . "category_to_store s ON s.category_id=c.category_id AND s.store_id=$storeId
			WHERE c.category_id IN ($ids) AND c.status=1 AND NOT EXISTS (
				SELECT 1 FROM " . DB_PREFIX . "category_path cp
				LEFT JOIN " . DB_PREFIX . "category a ON a.category_id=cp.path_id AND a.status=1
				LEFT JOIN " . DB_PREFIX . "category_to_store ats ON ats.category_id=a.category_id AND ats.store_id=$storeId
				WHERE cp.category_id=c.category_id AND ats.category_id IS NULL)")->rows;
		foreach ($rows as $row) {
			$id = (int)$row['category_id'];
			if (isset($menus[$id]) && (int)$row['parent_id'] !== 0) throw new InvalidArgumentException('error_menu_builder_category');
			unset($targets[$id]);
		}
		if ($targets) throw new InvalidArgumentException('error_menu_builder_category');
		return array_values($menus);
	}
}
