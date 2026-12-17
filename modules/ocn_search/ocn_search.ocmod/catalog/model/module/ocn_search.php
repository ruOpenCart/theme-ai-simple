<?php
namespace Opencart\Catalog\Model\Extension\OcnSearch\Module;

// Reuse the catalog's discount and special expressions for the current customer group.
class OcnSearch extends \Opencart\Catalog\Model\Catalog\Product {
	private array $resolved = [];

	private function pattern(string $search): string {
		return $this->db->escape(strtr($search, ['!' => '!!', '%' => '!%', '_' => '!_']));
	}

	// A category is an additional restriction, never a replacement for the
	// store and language checks. EXISTS keeps multi-category products unique.
	private function scope(array $data): string {
		$store = (int)$this->config->get('config_store_id');
		$language = (int)$this->config->get('config_language_id');
		$category = (int)($data['filter_category_id'] ?? 0);
		$from = " FROM " . DB_PREFIX . "product p
			JOIN " . DB_PREFIX . "product_to_store ps ON ps.product_id=p.product_id AND ps.store_id=$store
			JOIN " . DB_PREFIX . "product_description pd ON pd.product_id=p.product_id AND pd.language_id=$language
			WHERE p.status=1 AND p.date_available<=NOW()";
		if ($category) {
			$descendants = !empty($data['filter_sub_category']);
			$from .= " AND EXISTS (SELECT 1 FROM " . DB_PREFIX . "product_to_category pc
				JOIN " . DB_PREFIX . "category c ON c.category_id=pc.category_id AND c.status=1
				JOIN " . DB_PREFIX . "category_to_store cs ON cs.category_id=c.category_id AND cs.store_id=$store
				JOIN " . DB_PREFIX . "category_description cd ON cd.category_id=c.category_id AND cd.language_id=$language";
			if ($descendants) {
				$from .= " JOIN " . DB_PREFIX . "category_path cp ON cp.category_id=c.category_id AND cp.path_id=$category
					JOIN " . DB_PREFIX . "category parent ON parent.category_id=cp.path_id AND parent.status=1
					JOIN " . DB_PREFIX . "category_to_store pst ON pst.category_id=parent.category_id AND pst.store_id=$store
					JOIN " . DB_PREFIX . "category_description pcd ON pcd.category_id=parent.category_id AND pcd.language_id=$language";
			}
			$from .= " WHERE pc.product_id=p.product_id" . ($descendants ? '' : " AND pc.category_id=$category") . ")";
		}
		return $from;
	}

	private function words(string $field, string $term): string {
		$words = array_unique(explode(' ', $term));
		$operator = $this->config->get('config_product_search') === 'or' ? ' OR ' : ' AND ';
		return '(' . implode($operator, array_map(fn($word) => "$field LIKE '%" . $this->pattern($word) . "%' ESCAPE '!'", $words)) . ')';
	}

	private function matchSql(string $term, string $tag, bool $description): string {
		$like = $this->pattern($term);
		$match = [
			$this->words('pd.name', $term),
			$this->words('pd.tag', $tag ?: $term),
			"p.model LIKE '%$like%' ESCAPE '!'",
			"EXISTS (SELECT 1 FROM " . DB_PREFIX . "product_code code WHERE code.product_id=p.product_id
				AND (code.value LIKE '$like%' ESCAPE '!' OR (code.code='SKU' AND code.value LIKE '%$like%' ESCAPE '!')))"
		];
		if ($description) $match[] = $this->words('pd.description', $term);
		return ' AND (' . implode(' OR ', $match) . ')';
	}

	private function layout(string $query): string {
		$plain = mb_strtolower(html_entity_decode($query, ENT_QUOTES, 'UTF-8'), 'UTF-8');
		if (!preg_match('/[a-zа-яё]/u', $plain) || (preg_match('/[a-z]/', $plain) && preg_match('/[а-яё]/u', $plain))) return '';
		$keys = array_combine(str_split("\x60qwertyuiop[]asdfghjkl;'zxcvbnm,."), mb_str_split('ёйцукенгшщзхъфывапролджэячсмитьбю'));
		$alternate = strtr($plain, preg_match('/[а-яё]/u', $plain) ? array_flip($keys) : $keys);
		return htmlspecialchars($alternate, ENT_COMPAT, 'UTF-8');
	}

	// Levenshtein on raw UTF-8 counts bytes, so compare Unicode characters.
	// Limit correction to one insertion, deletion, replacement or adjacent swap.
	private function oneEdit(string $a, string $b): bool {
		$delta = mb_strlen($a) - mb_strlen($b);
		if (abs($delta) > 1) return false;
		if ($delta < 0) [$a, $b] = [$b, $a];
		$left = mb_str_split($a);
		$right = mb_str_split($b);
		foreach ($left as $i => $char) {
			if ($char === ($right[$i] ?? null)) continue;
			if ($delta) return array_slice($left, $i + 1) === array_slice($right, $i);
			if (($left[$i + 1] ?? null) === $right[$i] && $char === ($right[$i + 1] ?? null)) {
				return array_slice($left, $i + 2) === array_slice($right, $i + 2);
			}
			return array_slice($left, $i + 1) === array_slice($right, $i + 1);
		}
		return false;
	}

	private function typo(string $term, string $scope): string {
		if (!preg_match('/^[\p{L}\p{N} ]{4,64}$/uD', $term)) return '';
		$words = explode(' ', mb_strtolower($term, 'UTF-8'));
		if (count($words) > 5) return '';
		// With one edit, at least one end of the longest word survives.
		// Leave a gap so a transposition cannot touch both ends. For four
		// letters also try the exact middle swap (iapd -> ipad).
		$longest = '';
		foreach ($words as $word) {
			if (!ctype_digit($word) && mb_strlen($word) > mb_strlen($longest)) $longest = $word;
		}
		$length = mb_strlen($longest);
		if ($length < 4) return '';
		$n = max(2, intdiv($length - 1, 2));
		$parts = [mb_substr($longest, 0, $n), mb_substr($longest, -$n)];
		if ($length === 4) {
			[$a, $b, $c, $d] = mb_str_split($longest);
			$parts[] = $a . $c . $b . $d;
		}
		$anchors = [];
		foreach (array_unique($parts) as $anchor) {
			$part = $this->pattern($anchor);
			$anchors[] = "(pd.name LIKE '%$part%' ESCAPE '!' OR p.model LIKE '%$part%' ESCAPE '!')";
		}

		// No catalog dump: restrict candidates in SQL, then inspect a fixed
		// number of short names and models. Never mine descriptions for words.
		$rows = $this->db->query("SELECT pd.name, p.model $scope AND (" . implode(' OR ', $anchors) . ")
			ORDER BY p.product_id LIMIT 64")->rows;
		foreach ($rows as $row) {
			foreach ([$row['name'], $row['model']] as $source) {
				$tokens = preg_split('/[^\p{L}\p{N}]+/u', $source, -1, PREG_SPLIT_NO_EMPTY);
				$lower = array_map('mb_strtolower', $tokens);
				$changed = false;
				$result = [];
				foreach ($words as $word) {
					$index = array_search($word, $lower, true);
					if ($index === false && !$changed && mb_strlen($word) >= 4 && !ctype_digit($word)) {
						foreach ($lower as $i => $token) {
							if ($this->oneEdit($word, $token)) {
								$index = $i;
								$changed = true;
								break;
							}
						}
					}
					if ($index === false) continue 2;
					$result[] = $tokens[$index];
				}
				if ($changed) return implode(' ', $result);
			}
		}
		return '';
	}

	// The original query wins over both corrections. Cache only within the
	// model instance so count, listing and correction always use the same SQL.
	private function resolve(array $data): array {
		$term = trim((string)preg_replace('/\s+/u', ' ', (string)($data['filter_search'] ?? '')));
		$tag = trim((string)preg_replace('/\s+/u', ' ', (string)($data['filter_tag'] ?? '')));
		if ($tag === $term) $tag = '';
		$description = !empty($data['filter_description']);
		$scope = $this->scope($data);
		$key = serialize([$scope, $term, $tag, $description, $this->config->get('config_product_search')]);
		if (isset($this->resolved[$key])) return $this->resolved[$key];
		$empty = ['sql' => '', 'term' => '', 'correction' => ''];
		if ($term === '' || mb_strlen(html_entity_decode($term, ENT_QUOTES, 'UTF-8')) > 128 || mb_strlen($tag) > 128) return $empty;
		foreach (['original', 'layout', 'typo'] as $mode) {
			$query = match ($mode) {
				'original' => $term,
				'layout' => $this->layout($term),
				'typo' => $this->typo($term, $scope)
			};
			if ($query === '' || ($mode !== 'original' && $query === $term)) continue;
			$sql = $scope . $this->matchSql($query, $tag, $description);
			$row = $this->db->query("SELECT pd.name, p.model $sql LIMIT 1")->row;
			if ($row) {
				$correction = $mode === 'original' ? '' : html_entity_decode($query, ENT_QUOTES, 'UTF-8');
				if ($mode === 'layout') {
					$pattern = '~(?<![\p{L}\p{N}])' . preg_quote($query, '~') . '(?![\p{L}\p{N}])~iu';
					if (preg_match($pattern, $row['name'], $found) || preg_match($pattern, $row['model'], $found)) {
						$correction = html_entity_decode($found[0], ENT_QUOTES, 'UTF-8');
					}
				}
				return $this->resolved[$key] = ['sql' => $sql, 'term' => $query, 'correction' => $correction];
			}
		}
		return $this->resolved[$key] = $empty;
	}

	public function correction(array $data): string {
		return $this->resolve($data)['correction'];
	}

	public function smartTotal(array $data): int {
		$sql = $this->resolve($data)['sql'];
		return $sql ? (int)$this->db->query("SELECT COUNT(*) AS total $sql")->row['total'] : 0;
	}

	private function orderSql(string $term, array $data): string {
		$direction = ($data['order'] ?? 'ASC') === 'DESC' ? 'DESC' : 'ASC';
		$sort = $data['sort'] ?? 'p.sort_order';
		$field = match ($sort) {
			'pd.name', 'p.model' => "LOWER($sort)",
			'p.price' => 'COALESCE(special, discount, p.price)',
			'p.quantity', 'rating', 'p.date_added' => $sort,
			default => 'p.sort_order'
		};
		$order = " ORDER BY ";
		if ($field === 'p.sort_order') {
			$exact = $this->db->escape($term);
			$prefix = $this->pattern($term);
			$order .= "EXISTS (SELECT 1 FROM " . DB_PREFIX . "product_code sku WHERE sku.product_id=p.product_id
				AND sku.code='SKU' AND sku.value='$exact') DESC, (p.model='$exact') DESC,
				(pd.name='$exact') DESC, (pd.name LIKE '$prefix%' ESCAPE '!') DESC, ";
		}
		return $order . "$field $direction, LOWER(pd.name) $direction, p.product_id";
	}

	public function smartProducts(array $data): array {
		$match = $this->resolve($data);
		if (!$match['sql']) return [];
		$start = max(0, (int)($data['start'] ?? 0));
		$limit = max(1, (int)($data['limit'] ?? 20));
		$columns = implode(', ', $this->statement);
		return $this->db->query("SELECT p.*, pd.*, $columns " . $match['sql'] . $this->orderSql($match['term'], $data) . " LIMIT $start,$limit")->rows;
	}

	public function suggestProducts(string $search, int $limit, bool $prices, array $data = []): array {
		$data['filter_search'] = $search;
		$match = $this->resolve($data);
		if (!$match['sql']) return [];
		$language = (int)$this->config->get('config_language_id');
		$in_stock = (int)$this->config->get('config_stock_status_id');
		$part = $this->pattern($match['term']);
		$exact = $this->db->escape($match['term']);
		$sql = "SELECT p.product_id, p.master_id, p.model, p.image, p.quantity, p.variant, p.override, pd.name,
			(SELECT sku.value FROM " . DB_PREFIX . "product_code sku WHERE sku.product_id=p.product_id
				AND sku.code='SKU' AND sku.value LIKE '%$part%' ESCAPE '!'
				ORDER BY (sku.value='$exact') DESC, sku.value LIMIT 1) AS matched_sku,
			(SELECT name FROM " . DB_PREFIX . "stock_status WHERE stock_status_id=p.stock_status_id AND language_id=$language) AS unavailable,
			(SELECT name FROM " . DB_PREFIX . "stock_status WHERE stock_status_id=$in_stock AND language_id=$language) AS available";
		if ($prices) {
			$sql .= ", p.price, p.tax_class_id, " . $this->statement['discount'] . ", " . $this->statement['special'];
		}
		$sql .= $match['sql'] . $this->orderSql($match['term'], []) . ' LIMIT ' . max(1, min(10, $limit));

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
