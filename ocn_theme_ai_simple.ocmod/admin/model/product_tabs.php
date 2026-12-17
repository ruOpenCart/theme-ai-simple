<?php
namespace Opencart\Admin\Model\Extension\OcnThemeAiSimple;

class ProductTabs extends \Opencart\System\Engine\Model {
	private function items(string $sql): array {
		$items = [];
		foreach ($this->db->query($sql)->rows as $row) {
			$items[] = ['id' => (int)$row['id'], 'name' => html_entity_decode($row['name'] ?? '', ENT_QUOTES, 'UTF-8')];
		}
		return $items;
	}

	public function targets(int $store, string $scope, string $term = '', array $ids = []): array {
		if (!in_array($scope, ['product', 'category', 'manufacturer'], true)) return [];
		$language = (int)$this->config->get('config_language_id');
		$key = $scope . '_id';
		$name = $scope === 'manufacturer' ? 't.name' : 'd.name';
		$sql = "SELECT t.$key AS id, $name AS name FROM " . DB_PREFIX . "$scope t
			JOIN " . DB_PREFIX . "{$scope}_to_store s ON s.$key=t.$key AND s.store_id=$store";
		if ($scope !== 'manufacturer') {
			$sql .= " LEFT JOIN " . DB_PREFIX . "{$scope}_description d ON d.$key=t.$key AND d.language_id=$language";
		}
		if ($ids) return $this->items($sql . " WHERE t.$key IN (" . implode(',', array_map('intval', $ids)) . ")");
		$term = $this->db->escape($term);
		$sql .= " WHERE ($name LIKE '%$term%' OR t.$key=" . (int)$term;
		if ($scope === 'product') $sql .= " OR t.model LIKE '%$term%'";
		return $this->items($sql . ") ORDER BY name, id LIMIT 15");
	}

	public function matches(int $store, string $scope, array $ids): array {
		$language = (int)$this->config->get('config_language_id');
		$values = implode(',', array_map('intval', $ids));
		$filter = match ($scope) {
			'all' => '',
			'product' => " AND p.product_id IN ($values)",
			'manufacturer' => " AND p.manufacturer_id IN ($values)",
			'category' => " AND EXISTS (SELECT 1 FROM " . DB_PREFIX . "product_to_category pc
				WHERE pc.product_id=p.product_id AND pc.category_id IN ($values))",
			default => null
		};
		if ($filter === null || ($scope !== 'all' && !$ids)) return ['total' => 0, 'items' => []];
		$sql = " FROM " . DB_PREFIX . "product p
			JOIN " . DB_PREFIX . "product_to_store s ON s.product_id=p.product_id AND s.store_id=$store
			JOIN " . DB_PREFIX . "product_description d ON d.product_id=p.product_id AND d.language_id=$language
			WHERE p.status=1 AND p.date_available<=NOW()" . $filter;
		return [
			'total' => (int)$this->db->query("SELECT COUNT(*) AS total" . $sql)->row['total'],
			'items' => $this->items("SELECT p.product_id AS id, d.name" . $sql . " ORDER BY d.name,p.product_id LIMIT 3")
		];
	}
}
