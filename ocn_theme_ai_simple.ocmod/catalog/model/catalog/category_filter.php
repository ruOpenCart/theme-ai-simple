<?php
namespace Opencart\Catalog\Model\Extension\OcnThemeAiSimple\Catalog;

use Opencart\Catalog\Model\Catalog\Product;

class CategoryFilter extends Product {
	// The product list and count use the same model instance for this request.
	private array $conditions = [];

	private function filterCondition(int $category_id, string $filter): string {
		$ids = array_unique(array_filter(array_map('intval', explode(',', $filter)), static fn(int $id): bool => $id > 0));
		if (!$ids) {
			return ' AND 1 = 0';
		}

		sort($ids, SORT_NUMERIC);
		$key = $category_id . ':' . implode(',', $ids);
		if (isset($this->conditions[$key])) {
			return $this->conditions[$key];
		}

		// The stock filter module also requests an independent count for each option.
		// One option needs no group lookup.
		if (count($ids) === 1) {
			$groups = [$ids];
		} else {
			$groups = [];
			$query = $this->db->query("SELECT f.filter_group_id, f.filter_id
				FROM `" . DB_PREFIX . "category_filter` cf
				JOIN `" . DB_PREFIX . "filter` f ON f.filter_id = cf.filter_id
				WHERE cf.category_id = " . $category_id . " AND f.filter_id IN (" . implode(',', $ids) . ")");
			foreach ($query->rows as $row) {
				$groups[(int)$row['filter_group_id']][] = (int)$row['filter_id'];
			}
		}

		// Match any selected value per group. Each EXISTS uses the (product_id, filter_id)
		// key without multiplying rows when one product matches several values.
		$sql = '';
		foreach ($groups as $values) {
			$sql .= " AND EXISTS (SELECT 1 FROM `" . DB_PREFIX . "product_filter` pf
				WHERE pf.product_id = p.product_id AND pf.filter_id IN (" . implode(',', $values) . "))";
		}

		return $this->conditions[$key] = $sql ?: ' AND 1 = 0';
	}

	private function fromCategory(array $data): string {
		$store = (int)$this->config->get('config_store_id');
		$language = (int)$this->config->get('config_language_id');
		$category = (int)$data['filter_category_id'];

		return " FROM `" . DB_PREFIX . "product_to_category` p2c
			JOIN `" . DB_PREFIX . "category_to_store` c2s ON c2s.category_id = p2c.category_id AND c2s.store_id = " . $store . "
			JOIN `" . DB_PREFIX . "product_to_store` p2s ON p2s.product_id = p2c.product_id AND p2s.store_id = c2s.store_id
			JOIN `" . DB_PREFIX . "product` p ON p.product_id = p2c.product_id
			JOIN `" . DB_PREFIX . "product_description` pd ON pd.product_id = p.product_id AND pd.language_id = " . $language . "
			WHERE p2c.category_id = " . $category . " AND p.status = 1 AND p.date_available <= NOW()"
			. $this->filterCondition($category, (string)$data['filter_filter']);
	}

	public function getTotalProducts(array $data = []): int {
		$query = $this->db->query("SELECT COUNT(*) AS total" . $this->fromCategory($data));
		return (int)$query->row['total'];
	}

	public function getProducts(array $data = []): array {
		// Reuse OpenCart's customer-group price, reward and review expressions.
		$sql = "SELECT p.*, pd.*, p2c.category_id, p2s.store_id, "
			. $this->statement['discount'] . ", " . $this->statement['special'] . ", "
			. $this->statement['reward'] . ", " . $this->statement['review'] . $this->fromCategory($data);

		$sort = match ($data['sort'] ?? '') {
			'pd.name' => 'LCASE(pd.name)',
			'p.model' => 'LCASE(p.model)',
			'p.price' => 'COALESCE(special, discount, p.price)',
			'p.quantity' => 'p.quantity',
			'rating' => 'p.rating',
			'p.date_added' => 'p.date_added',
			default => 'p.sort_order'
		};
		$order = ($data['order'] ?? '') === 'DESC' ? ' DESC' : ' ASC';
		$sql .= " ORDER BY " . $sort . $order . ", LCASE(pd.name)" . $order . ", p.product_id" . $order;
		if (isset($data['start']) || isset($data['limit'])) {
			$limit = (int)($data['limit'] ?? 20);
			$sql .= " LIMIT " . max(0, (int)($data['start'] ?? 0)) . "," . ($limit > 0 ? $limit : 20);
		}

		$key = 'product.' . md5($sql);
		$products = $this->cache->get($key);
		// OpenCart's file cache returns [] on a miss.
		if (!$products || !is_array($products)) {
			$products = $this->db->query($sql)->rows;
			$this->cache->set($key, $products);
		}

		return $products;
	}
}
