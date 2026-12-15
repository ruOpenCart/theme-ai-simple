<?php
namespace Opencart\Admin\Model\Extension\OcnWall;

class Wall extends \Opencart\System\Engine\Model {
	// A single tree for the category selector and the default store preview.
	public function getCategories(bool $with_counts = false): array {
		$language_id = (int)$this->config->get('config_language_id');
		$query = $this->db->query("SELECT c.category_id, c.parent_id, c.status, c.image, cd.name, (cs.category_id IS NOT NULL) AS in_store
			FROM `" . DB_PREFIX . "category` c
			JOIN `" . DB_PREFIX . "category_description` cd ON cd.category_id = c.category_id AND cd.language_id = " . $language_id . "
			LEFT JOIN `" . DB_PREFIX . "category_to_store` cs ON cs.category_id = c.category_id AND cs.store_id = 0
			ORDER BY c.sort_order, LOWER(cd.name), c.category_id");

		$categories = array_column($query->rows, null, 'category_id');

		if ($with_counts && $categories) {
			$counts = $this->db->query("SELECT cp.path_id, COUNT(DISTINCT p.product_id) AS total
				FROM `" . DB_PREFIX . "product` p
				JOIN `" . DB_PREFIX . "product_to_store` ps ON ps.product_id = p.product_id AND ps.store_id = 0
				JOIN `" . DB_PREFIX . "product_description` pd ON pd.product_id = p.product_id AND pd.language_id = " . $language_id . "
				JOIN `" . DB_PREFIX . "product_to_category` pc ON pc.product_id = p.product_id
				JOIN `" . DB_PREFIX . "category_to_store` cs ON cs.category_id = pc.category_id AND cs.store_id = 0
				JOIN `" . DB_PREFIX . "category_path` cp ON cp.category_id = pc.category_id
				WHERE p.status = 1 AND p.date_available <= NOW()
				GROUP BY cp.path_id");

			foreach ($counts->rows as $row) {
				if (isset($categories[$row['path_id']])) {
					$categories[$row['path_id']]['total'] = (int)$row['total'];
				}
			}
		}

		return $categories;
	}

	public function isWall(int $module_id): bool {
		return (bool)$this->db->query("SELECT module_id FROM `" . DB_PREFIX . "module` WHERE module_id = " . $module_id . " AND code = 'ocn_wall.wall'")->num_rows;
	}
}
