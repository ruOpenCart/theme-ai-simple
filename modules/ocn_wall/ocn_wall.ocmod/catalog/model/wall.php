<?php
namespace Opencart\Catalog\Model\Extension\OcnWall;

class Wall extends \Opencart\System\Engine\Model {
	// Load only the requested categories and their full breadcrumb paths.
	public function getCategories(?int $parent_id, array $ids): array {
		$store_id = (int)$this->config->get('config_store_id');
		$language_id = (int)$this->config->get('config_language_id');

		if ($parent_id === null && !$ids) {
			return [];
		}

		$where = $parent_id === null
			? 'c.category_id IN (' . implode(',', array_map('intval', $ids)) . ')'
			: 'c.parent_id = ' . $parent_id;

		$query = $this->db->query("SELECT c.category_id, cd.name, c.image, cp.path_id
			FROM `" . DB_PREFIX . "category` c
			JOIN `" . DB_PREFIX . "category_description` cd ON cd.category_id = c.category_id AND cd.language_id = " . $language_id . "
			JOIN `" . DB_PREFIX . "category_to_store` cs ON cs.category_id = c.category_id AND cs.store_id = " . $store_id . "
			LEFT JOIN `" . DB_PREFIX . "category_path` cp ON cp.category_id = c.category_id
			WHERE c.status = 1 AND " . $where . "
			ORDER BY c.sort_order, LOWER(cd.name), c.category_id, cp.level");

		$categories = [];

		foreach ($query->rows as $row) {
			$id = (int)$row['category_id'];
			$categories[$id] ??= ['name' => $row['name'], 'image' => $row['image'], 'path' => []];
			$categories[$id]['path'][] = (int)($row['path_id'] ?? $id);
		}

		if ($parent_id === null) {
			$ordered = [];

			foreach ($ids as $id) {
				if (isset($categories[$id])) {
					$ordered[$id] = $categories[$id];
				}
			}

			return $ordered;
		}

		return $categories;
	}

	// Count a product once even if assigned to both a child and its parent.
	public function getCounts(array $ids): array {
		if (!$ids) {
			return [];
		}

		$store_id = (int)$this->config->get('config_store_id');
		$language_id = (int)$this->config->get('config_language_id');
		$query = $this->db->query("SELECT cp.path_id, COUNT(DISTINCT p.product_id) AS total
			FROM `" . DB_PREFIX . "category_path` cp
			JOIN `" . DB_PREFIX . "category_to_store` cs ON cs.category_id = cp.category_id AND cs.store_id = " . $store_id . "
			JOIN `" . DB_PREFIX . "product_to_category` pc ON pc.category_id = cp.category_id
			JOIN `" . DB_PREFIX . "product` p ON p.product_id = pc.product_id AND p.status = 1 AND p.date_available <= NOW()
			JOIN `" . DB_PREFIX . "product_to_store` ps ON ps.product_id = p.product_id AND ps.store_id = " . $store_id . "
			JOIN `" . DB_PREFIX . "product_description` pd ON pd.product_id = p.product_id AND pd.language_id = " . $language_id . "
			WHERE cp.path_id IN (" . implode(',', array_map('intval', $ids)) . ")
			GROUP BY cp.path_id");

		return array_column($query->rows, 'total', 'path_id');
	}
}
