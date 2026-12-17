<?php
namespace Opencart\Catalog\Model\Extension\OcnThemeAiSimple\Catalog;

class Quote extends \Opencart\System\Engine\Model {
	// OpenCart 4.1.0.4 getSpecials() can return the raw discount as the price.
	// Check the original rules in one batch so an already calculated price stays intact.
	public function getSpecialPrices(array $products): array {
		$ids = array_column($products, 'product_discount_id');
		if (!$ids) return [];
		$rows = $this->db->query("SELECT product_discount_id, type, price FROM `" . DB_PREFIX . "product_discount`
			WHERE product_discount_id IN (" . implode(',', array_map('intval', $ids)) . ")
			AND special = 1 AND type IN ('P', 'S')
			AND customer_group_id = " . (int)$this->config->get('config_customer_group_id'))->rows;
		$rules = array_column($rows, null, 'product_discount_id');
		$prices = [];
		foreach ($products as $i => $product) {
			$rule = $rules[$product['product_discount_id'] ?? 0] ?? null;
			if (!$rule || (float)$product['special'] !== (float)$rule['price']) continue;
			$base = (float)$product['price'];
			$amount = (float)$rule['price'];
			$prices[$i] = $base - ($rule['type'] === 'P' ? $base * $amount / 100 : $amount);
		}
		return $prices;
	}

	public function getConfigurableIds(array $ids): array {
		if (!$ids) return [];
		$rows = $this->db->query("SELECT p.product_id FROM `" . DB_PREFIX . "product` p
			WHERE p.product_id IN (" . implode(',', array_map('intval', $ids)) . ")
			AND (p.master_id > 0 OR EXISTS (
				SELECT 1 FROM `" . DB_PREFIX . "product_option` po WHERE po.product_id = p.product_id
			) OR EXISTS (
				SELECT 1 FROM `" . DB_PREFIX . "product_subscription` ps
				JOIN `" . DB_PREFIX . "subscription_plan` sp ON sp.subscription_plan_id = ps.subscription_plan_id
				WHERE ps.product_id = p.product_id AND sp.status = 1
				AND ps.customer_group_id = " . (int)$this->config->get('config_customer_group_id') . "
			))")->rows;
		return array_column($rows, 'product_id');
	}

	// Partial selections are valid for a preview. Cart validation still runs on add.
	public function getOptionPrice(int $id, array $options): ?float {
		if (!$options) return 0.0;
		$this->load->model('catalog/product');
		$extra = 0.0;
		foreach ($this->model_catalog_product->getOptions($id) as $group) {
			$key = $group['product_option_id'];
			if (!isset($options[$key])) continue;
			$selected = $options[$key];
			unset($options[$key]);
			if (!in_array($group['type'], ['select', 'radio', 'checkbox'], true) || $selected === '') continue;
			if (($group['type'] === 'checkbox') !== is_array($selected)) return null;

			$values = array_column($group['product_option_value'], null, 'product_option_value_id');
			foreach ((array)$selected as $value_id) {
				if (!is_int($value_id) && !is_string($value_id)) return null;
				$value = $values[$value_id] ?? null;
				if (!$value || ($value['subtract'] && $value['quantity'] <= 0)) return null;
				unset($values[$value_id]);
				$extra += match ($value['price_prefix']) {
					'+' => (float)$value['price'],
					'-' => -(float)$value['price'],
					default => 0.0
				};
			}
		}
		return $options ? null : $extra;
	}

	public function getPrices(int $id, int $quantity, float $extra, ?float $subscription): array {
		// Count all cart lines of this product without rebuilding or modifying the cart.
		$quantity += (int)$this->db->query("SELECT SUM(quantity) AS total FROM `" . DB_PREFIX . "cart`
			WHERE store_id = " . (int)$this->config->get('config_store_id') . "
			AND customer_id = " . (int)$this->customer->getId() . "
			AND session_id = '" . $this->db->escape($this->session->getId()) . "'
			AND product_id = " . $id)->row['total'];

		// getProduct() already folds a quantity-one discount into price. Use the
		// unmodified base and the same winning discount as Cart::getProducts().
		$row = $this->db->query("SELECT p.price AS base, d.type, d.price FROM `" . DB_PREFIX . "product` p
			LEFT JOIN `" . DB_PREFIX . "product_discount` d ON d.product_id = p.product_id
				AND d.customer_group_id = " . (int)$this->config->get('config_customer_group_id') . "
				AND d.quantity <= " . $quantity . "
				AND (d.date_start = '0000-00-00' OR d.date_start < NOW())
				AND (d.date_end = '0000-00-00' OR d.date_end > NOW())
			WHERE p.product_id = " . $id . "
			ORDER BY d.quantity DESC, d.priority ASC, d.price ASC LIMIT 1")->row;
		if (!$row) return [];

		$original = $subscription ?? ((float)$row['base'] + $extra);
		$discount = (float)$row['price'];
		$price = match ($row['type']) {
			'F' => $discount + $extra,
			'P' => $original - $original * ($discount / 100),
			'S' => $original - $discount,
			default => $original
		};
		return ['price' => $price, 'original' => $original];
	}
}
