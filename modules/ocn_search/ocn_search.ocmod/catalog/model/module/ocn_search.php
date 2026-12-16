<?php
namespace Opencart\Catalog\Model\Extension\OcnSearch\Module;

// Reuse the catalog's discount and special expressions for the current customer group.
class OcnSearch extends \Opencart\Catalog\Model\Catalog\Product {
	private function pattern(string $search): string {
		return $this->db->escape(strtr($search, ['!' => '!!', '%' => '!%', '_' => '!_']));
	}

	public function suggestProducts(string $search, int $limit, bool $prices): array {
		$store = (int)$this->config->get('config_store_id');
		$language = (int)$this->config->get('config_language_id');
		$in_stock = (int)$this->config->get('config_stock_status_id');
		$pattern = $this->pattern($search);
		$exact = $this->db->escape($search);
		$words = array_map(fn(string $word): string => "pd.name LIKE '%" . $this->pattern($word) . "%' ESCAPE '!'", explode(' ', $search));
		$name = implode($this->config->get('config_product_search') === 'or' ? ' OR ' : ' AND ', $words);

		$sql = "SELECT p.product_id, p.master_id, p.model, p.image, p.quantity, p.variant, p.override, pd.name,
				ss.name AS unavailable, available.name AS available";
		if ($prices) {
			$sql .= ", p.price, p.tax_class_id, " . $this->statement['discount'] . ", " . $this->statement['special'];
		}
		$sql .= " FROM `" . DB_PREFIX . "product` p
			JOIN `" . DB_PREFIX . "product_to_store` ps ON ps.product_id = p.product_id AND ps.store_id = " . $store . "
			JOIN `" . DB_PREFIX . "product_description` pd ON pd.product_id = p.product_id AND pd.language_id = " . $language . "
			LEFT JOIN `" . DB_PREFIX . "stock_status` ss ON ss.stock_status_id = p.stock_status_id AND ss.language_id = " . $language . "
			LEFT JOIN `" . DB_PREFIX . "stock_status` available ON available.stock_status_id = " . $in_stock . " AND available.language_id = " . $language . "
			LEFT JOIN (
				SELECT product_id, MAX(value = '" . $exact . "') AS exact_sku FROM `" . DB_PREFIX . "product_code`
				WHERE code = 'SKU' AND value LIKE '%" . $pattern . "%' ESCAPE '!' GROUP BY product_id
			) sku ON sku.product_id = p.product_id
			WHERE p.status = 1 AND p.date_available <= NOW()
				AND ((" . $name . ") OR p.model LIKE '%" . $pattern . "%' ESCAPE '!' OR sku.product_id IS NOT NULL)
			ORDER BY (p.model = '" . $exact . "' OR COALESCE(sku.exact_sku, 0)) DESC,
				(pd.name LIKE '" . $pattern . "%' ESCAPE '!') DESC, p.sort_order, pd.name, p.product_id
			LIMIT " . $limit;

		$products = $this->db->query($sql)->rows;
		if (!$products) {
			return [];
		}

		$options = $this->requiredOptions($products, $language);
		foreach ($products as &$product) {
			$id = $product['master_id'] ?: $product['product_id'];
			if ($product['quantity'] <= 0 || !$this->hasStock($product, $options[$id] ?? [])) {
				$product['stock'] = $product['unavailable'] ?? '0';
			} elseif ($this->config->get('config_stock_display')) {
				$product['stock'] = (string)$product['quantity'];
			} else {
				$product['stock'] = $product['available'] ?? '';
			}
		}

		return $products;
	}

	// Fetch all required option groups for this page in one query, including empty groups.
	private function requiredOptions(array $products, int $language): array {
		$ids = array_unique(array_map(static fn(array $row): int => (int)($row['master_id'] ?: $row['product_id']), $products));
		$rows = $this->db->query("SELECT po.product_id, po.product_option_id, pov.product_option_value_id, pov.subtract, pov.quantity, vd.option_value_id
			FROM `" . DB_PREFIX . "product_option` po
			JOIN `" . DB_PREFIX . "option` o ON o.option_id = po.option_id AND o.type IN ('select','radio','checkbox')
			JOIN `" . DB_PREFIX . "option_description` od ON od.option_id = po.option_id AND od.language_id = " . $language . "
			LEFT JOIN `" . DB_PREFIX . "product_option_value` pov ON pov.product_option_id = po.product_option_id
			LEFT JOIN `" . DB_PREFIX . "option_value_description` vd ON vd.option_value_id = pov.option_value_id AND vd.language_id = " . $language . "
			WHERE po.required = 1 AND po.product_id IN (" . implode(',', $ids) . ")")->rows;

		$options = [];
		foreach ($rows as $row) {
			$id = $row['product_id'];
			$option = $row['product_option_id'];
			$options[$id][$option] ??= [];
			if ($row['option_value_id'] && (!$row['subtract'] || $row['quantity'] > 0)) {
				$options[$id][$option][] = $row['product_option_value_id'];
			}
		}

		return $options;
	}

	private function hasStock(array $product, array $options): bool {
		$override = json_decode((string)$product['override'], true);
		$variant = json_decode((string)$product['variant'], true);
		foreach ($options as $id => $values) {
			if (!$values || (!empty($override['variant'][$id]) && !array_intersect($values, (array)($variant[$id] ?? [])))) {
				return false;
			}
		}

		return true;
	}

	public function suggestCategories(string $search): array {
		$store = (int)$this->config->get('config_store_id');
		$language = (int)$this->config->get('config_language_id');
		$pattern = $this->pattern($search);
		return $this->db->query("SELECT cd.name, GROUP_CONCAT(cp.path_id ORDER BY cp.level SEPARATOR '_') AS path
			FROM `" . DB_PREFIX . "category_description` cd
			JOIN `" . DB_PREFIX . "category_path` cp ON cp.category_id = cd.category_id
			LEFT JOIN `" . DB_PREFIX . "category` c ON c.category_id = cp.path_id AND c.status = 1
			LEFT JOIN `" . DB_PREFIX . "category_to_store` cs ON cs.category_id = c.category_id AND cs.store_id = " . $store . "
			WHERE cd.language_id = " . $language . " AND cd.name LIKE '%" . $pattern . "%' ESCAPE '!'
			GROUP BY cd.category_id, cd.name HAVING COUNT(cs.category_id) = COUNT(*)
			ORDER BY (cd.name LIKE '" . $pattern . "%' ESCAPE '!') DESC, cd.name, cd.category_id LIMIT 3")->rows;
	}

	public function suggestManufacturers(string $search): array {
		$pattern = $this->pattern($search);
		return $this->db->query("SELECT m.manufacturer_id, m.name FROM `" . DB_PREFIX . "manufacturer` m
			JOIN `" . DB_PREFIX . "manufacturer_to_store` ms ON ms.manufacturer_id = m.manufacturer_id
			WHERE ms.store_id = " . (int)$this->config->get('config_store_id') . " AND m.name LIKE '%" . $pattern . "%' ESCAPE '!'
			ORDER BY (m.name LIKE '" . $pattern . "%' ESCAPE '!') DESC, m.name, m.manufacturer_id LIMIT 3")->rows;
	}
}
