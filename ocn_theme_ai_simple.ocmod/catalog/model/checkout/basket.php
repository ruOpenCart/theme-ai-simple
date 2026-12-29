<?php
namespace Opencart\Catalog\Model\Extension\OcnThemeAiSimple\Checkout;

class Basket extends \Opencart\System\Engine\Model {
	// Never export custom prices, overrides, free input, files or subscription plans.
	public function snapshot(): array {
		$rows = $this->db->query("SELECT * FROM " . DB_PREFIX . "cart WHERE store_id=" . (int)$this->config->get('config_store_id') . " AND customer_id=" . (int)$this->customer->getId() . " AND session_id='" . $this->db->escape($this->session->getId()) . "'")->rows;
		$items = $fields = [];
		foreach ($rows as $row) {
			$key = (int)$row['cart_id'];
			if (!$this->cart->has($key) || $row['price'] !== null || $row['subscription_plan_id'] || json_decode($row['override'] ?: '[]', true)) continue;
			$item = [(int)$row['product_id'], (int)$row['quantity'], json_decode($row['option'] ?: '[]', true)];
			$checked = $this->check($item);
			if (!$checked) continue;
			$items[$key] = $item;
			$fields[$key] = $checked['fields'];
		}
		return ['items' => $items, 'fields' => $fields, 'complete' => count($items) === count($rows) && count($items) <= 30 && strlen(json_encode(array_values($items))) <= 6000];
	}

	public function check(array $item): array {
		if (!array_is_list($item) || count($item) !== 3) return [];
		[$id, $qty, $options] = $item;
		if (!is_int($id) || $id < 1 || !is_int($qty) || $qty < 1 || $qty > 999 || !is_array($options)) return [];
		$this->load->model('catalog/product');
		$product = $this->model_catalog_product->getProduct($id);
		if (!$product || !empty($product['master_id']) || $qty < $product['minimum'] || ($product['subtract'] && $qty > $product['quantity']) || $this->model_catalog_product->getSubscriptions($id)) return [];
		$fields = $selected = [];
		foreach ($this->model_catalog_product->getOptions($id) as $option) {
			$key = $option['product_option_id'];
			$multiple = $option['type'] === 'checkbox';
			if (!$multiple && !in_array($option['type'], ['radio', 'select'], true)) {
				if ($option['required'] || isset($options[$key])) return [];
				continue;
			}
			$choices = [];
			foreach ($option['product_option_value'] as $value) {
				if (!$value['subtract'] || $value['quantity'] >= $qty) $choices[$value['product_option_value_id']] = $value['name'];
			}
			$values = [];
			if (isset($options[$key])) {
				$input = $options[$key];
				if ($multiple !== is_array($input)) return [];
				foreach ((array)$input as $value) {
					if (!is_scalar($value) || !ctype_digit((string)$value) || !isset($choices[(string)$value])) return [];
					$values[(int)$value] = (string)$value;
				}
				unset($options[$key]);
			}
			if (!$values && $option['required']) return [];
			if ($values) $selected[$key] = $multiple ? array_values($values) : reset($values);
			$fields[$key] = ['name' => $option['name'], 'required' => $option['required'], 'choices' => $choices, 'multiple' => $multiple, 'values' => $values];
		}
		return $options ? [] : ['name' => $product['name'], 'fields' => $fields, 'selected' => $selected];
	}

	public function apply(array $items, int $key, bool $preview): array {
		if (!$items || !array_is_list($items) || count($items) > 30) return [];
		if ($key) {
			$old = $this->snapshot()['items'][$key] ?? null;
			if (!$old || count($items) !== 1 || !is_array($items[0]) || array_slice($items[0], 0, 2) !== array_slice($old, 0, 2)) return [];
		} elseif ($this->cart->hasProducts()) return [];

		$lines = $names = $counts = [];
		foreach ($items as $item) {
			$valid = is_array($item) ? $this->check($item) : [];
			if (!$valid) return [];
			[$id, $qty] = $item;
			$counts[$id] = ($counts[$id] ?? 0) + $qty;
			if ($counts[$id] > $qty && !$this->check([$id, $counts[$id], $item[2]])) return [];
			$labels = [$valid['name']];
			foreach ($valid['fields'] as $field) {
				foreach ($field['values'] as $value) $labels[] = $field['choices'][$value];
			}
			$names[] = implode(' · ', $labels) . ' × ' . $qty;
			$lines[] = [$id, $qty, $valid['selected']];
		}
		if (!$preview) {
			if ($key) {
				// Keep the row, its quantity and references intact if the update fails.
				$this->db->query("UPDATE " . DB_PREFIX . "cart SET `option`='" . $this->db->escape(json_encode($lines[0][2])) . "' WHERE cart_id=" . $key
					. " AND store_id=" . (int)$this->config->get('config_store_id') . " AND customer_id=" . (int)$this->customer->getId()
					. " AND session_id='" . $this->db->escape($this->session->getId()) . "' AND quantity=" . $old[1] . " AND price IS NULL");
				if (!$this->db->countAffected() && $old[2] != $lines[0][2]) return [];
			} else {
				foreach ($lines as $line) $this->cart->add(...$line);
			}
			foreach (['order_id','reward','shipping_method','shipping_methods','payment_method','payment_methods'] as $field) unset($this->session->data[$field]);
		}
		return $names;
	}
}
