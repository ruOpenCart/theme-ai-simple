<?php
namespace Opencart\Catalog\Model\Extension\OcnThemeAiSimple\Catalog;

use DomainException;
use RuntimeException;
use Throwable;

class Bundle extends \Opencart\System\Engine\Model {
	private function rule(int $id): array {
		if ($id < 1 || !$this->config->get('total_sub_total_status') || $this->config->get('config_theme') !== 'ai_simple' || !$this->config->get('theme_ai_simple_status')
			|| ($this->config->get('config_customer_price') && !$this->customer->isLogged())) return [];
		foreach ((array)$this->config->get('theme_ai_simple_bundles') as $rule) {
			if (empty($rule['status']) || (int)($rule['product_id'] ?? 0) !== $id) continue;
			$items = array_map('intval', (array)($rule['items'] ?? []));
			$discount = filter_var($rule['discount'] ?? null, FILTER_VALIDATE_INT);
			if (!$items || count($items) > 5 || min($items) < 1 || in_array($id, $items, true)
				|| count(array_unique($items)) !== count($items) || $discount < 1 || $discount > 90) return [];
			$this->load->model('setting/extension');
			$subtotal = $this->model_setting_extension->getExtensionByCode('total', 'sub_total');
			if (($subtotal['extension'] ?? '') !== 'opencart') return [];
			return ['product_id' => $id, 'items' => array_values($items), 'discount' => $discount];
		}
		return [];
	}

	private function token(array $rule): string {
		$this->session->data['ocn_bundle_secret'] ??= bin2hex(random_bytes(32));
		$context = [$this->config->get('config_store_id'), $this->customer->getId(), $rule];
		return hash_hmac('sha256', json_encode($context), $this->session->data['ocn_bundle_secret']);
	}

	private function format(float $value): string {
		return $this->currency->format($value, $this->session->data['currency']);
	}

	private function cartRows(bool $lock): array {
		return $this->db->query("SELECT product_id, quantity, `option`, `override` FROM `" . DB_PREFIX . "cart`
			WHERE customer_id=" . (int)$this->customer->getId() . " AND store_id=" . (int)$this->config->get('config_store_id') . "
			AND session_id='" . $this->db->escape($this->session->getId()) . "'" . ($lock ? ' FOR UPDATE' : ''))->rows;
	}

	// Count stock already used across cart lines, including shared options
	// of sibling variants. Lock this cart during the final validation.
	private function reserved(bool $lock): array {
		$stock = [];
		foreach ($this->cartRows($lock) as $row) {
			$quantity = (int)$row['quantity'];
			$id = $row['product_id'];
			$stock['products'][$id] = ($stock['products'][$id] ?? 0) + $quantity;
			foreach ((array)json_decode($row['option'], true) as $group => $values) {
				if (!is_int($group)) continue;
				foreach ((array)$values as $value) {
					if (!is_scalar($value)) continue;
					$stock['options'][$group][$value] = ($stock['options'][$group][$value] ?? 0) + $quantity;
				}
			}
		}
		return $stock;
	}

	// Preview accepts missing selections. Adding requires all required
	// options, and the product's fixed variant is always applied server-side.
	private function line(int $id, array $choices, array &$stock, bool $display): array {
		$catalog = $this->model_catalog_product;
		$product = $catalog->getProduct($id);
		if (!$product || $catalog->getSubscriptions($id)) return [];
		$minimum = max(1, (int)$product['minimum']);
		$available = (int)$product['quantity'] >= $minimum + ($stock['products'][$id] ?? 0);
		$taxId = (int)$product['tax_class_id'];
		$tax = (bool)$this->config->get('config_tax');
		$fixed = $this->tax->calculate(0, $taxId, $tax);
		$selected = $options = [];
		$ready = true;
		$extra = 0.0;
		$master = (int)($product['master_id'] ?: $id);
		foreach ($catalog->getOptions($master) as $group) {
			$key = (int)$group['product_option_id'];
			$type = $group['type'];
			$locked = isset($product['override']['variant'][$key]) || !empty($product['override'][$key]);
			if (!in_array($type, ['checkbox', 'select', 'radio'], true)) {
				if ($group['required'] || $locked) return [];
				continue;
			}
			$choice = $locked ? ($product['variant'][$key] ?? '') : ($choices[$key] ?? '');
			unset($choices[$key]);
			$values = $visible = [];
			$hasStock = false;
			foreach ($group['product_option_value'] as $value) {
				$valueId = (int)$value['product_option_value_id'];
				$disabled = $value['subtract'] && (int)$value['quantity'] < $minimum + ($stock['options'][$key][$valueId] ?? 0);
				$values[$valueId] = ['disabled' => $disabled] + $value;
				if (!$disabled) $hasStock = true;
				if ($display && !$locked) {
					$amount = (float)$value['price'];
					$visible[] = [
						'product_option_value_id' => $valueId, 'name' => $value['name'], 'disabled' => $disabled,
						'price_prefix' => $value['price_prefix'],
						'price' => $amount && !$disabled ? $this->format($this->tax->calculate($amount, $taxId, $tax) - $fixed) : false
					];
				}
			}
			if ($display && !$locked) {
				$options[] = [
					'product_option_id' => $key, 'name' => $group['name'], 'type' => $type,
					'required' => (bool)$group['required'], 'product_option_value' => $visible
				];
			}
			if ($choice === '' || $choice === []) {
				if ($locked || ($group['required'] && !$hasStock)) $available = false;
				if ($group['required']) $ready = false;
				continue;
			}
			if (($type === 'checkbox') !== is_array($choice)) throw new DomainException('option');
			foreach ((array)$choice as $valueId) {
				if ((!is_int($valueId) && !is_string($valueId)) || !isset($values[$valueId])) throw new DomainException('option');
				$value = $values[$valueId];
				unset($values[$valueId]);
				if ($value['disabled']) $available = false;
				$extra += match ($value['price_prefix']) {
					'+' => (float)$value['price'],
					'-' => -(float)$value['price'],
					default => 0.0
				};
				if ($type === 'checkbox') $selected[$key][] = (string)$valueId;
				else $selected[$key] = (string)$valueId;
				$stock['options'][$key][$valueId] = ($stock['options'][$key][$valueId] ?? 0) + $minimum;
			}
		}
		if ($choices) throw new DomainException('option');
		$prices = $this->model_extension_ocn_theme_ai_simple_catalog_quote->getPrices($id, $minimum, $extra, null);
		if (!$prices || $prices['price'] < 0) return [];
		// Cart::getTaxes() charges a fixed tax once per cart row. Only
		// percentage taxes change with quantity and the bundle discount.
		$variable = ($this->tax->calculate($prices['price'], $taxId, $tax) - $fixed) * $minimum;
		$amount = $variable + $fixed;
		$public = [
			'product_id' => $id, 'name' => $product['name'], 'minimum' => $minimum, 'available' => $available,
			'price' => $this->format($amount), 'options' => $options
		];
		if ($display) {
			$public['href'] = $this->url->link('product/product', ['language' => $this->config->get('config_language'), 'product_id' => $id]);
			$image = $product['image'] ?? '';
			if (!$image || !is_file(DIR_IMAGE . html_entity_decode($image, ENT_QUOTES, 'UTF-8'))) $image = 'placeholder.png';
			$public['thumb'] = $this->model_tool_image->resize($image, 100, 100);
		}
		return compact('public', 'ready', 'variable', 'amount', 'selected');
	}

	private function totals(array $lines, int $percent): array {
		$subtotal = array_sum(array_column($lines, 'amount'));
		$base = array_sum(array_column($lines, 'variable'));
		$saving = count($lines) > 1 ? $base * $percent / 100 : 0;
		return [
			'fixed_tax' => $saving > 0 && $subtotal > $base,
			'prices' => array_column(array_column($lines, 'public'), 'price', 'product_id'),
			'subtotal' => $this->format($subtotal), 'total' => $this->format($subtotal - $saving),
			'discount' => $this->format($saving),
			'ready' => count($lines) > 1 && !in_array(false, array_column($lines, 'ready'), true)
		];
	}

	public function getBundle(int $productId): array {
		$rule = $this->rule($productId);
		if (!$rule) return [];
		$this->load->model('catalog/product');
		$this->load->model('extension/ocn_theme_ai_simple/catalog/quote');
		$this->load->model('tool/image');
		$stock = $this->reserved(false);
		$products = $lines = [];
		foreach ([$productId, ...$rule['items']] as $id) {
			$usage = $stock;
			try {
				$line = $this->line($id, [], $usage, true);
			} catch (DomainException) {
				$line = [];
			}
			if (!$line || !$line['public']['available']) {
				if ($id === $productId) return [];
				if ($line) $products[] = $line['public'];
				continue;
			}
			$stock = $usage;
			$products[] = $line['public'];
			$lines[] = $line;
		}
		if (count($lines) < 2) return [];
		$totals = $this->totals($lines, $rule['discount']);
		$params = ['language' => $this->config->get('config_language')];
		return [
			'product_id' => $productId, 'products' => $products, 'discount' => $rule['discount'],
			'saving' => $totals['discount'], 'token' => $this->token($rule),
			'quote' => $this->url->link('extension/ocn_theme_ai_simple/product/bundle.quote', $params),
			'add' => $this->url->link('extension/ocn_theme_ai_simple/product/bundle.add', $params)
		] + $totals;
	}

	public function submit(array $post, bool $add): array {
		$id = filter_var($post['product_id'] ?? null, FILTER_VALIDATE_INT);
		$rule = $this->rule((int)$id);
		if (!$rule || !is_string($post['bundle_token'] ?? null) || !hash_equals($this->token($rule), $post['bundle_token'])) {
			throw new DomainException('invalid');
		}
		$items = $post['items'] ?? [];
		$options = $post['option'] ?? [];
		if (!is_array($items) || !is_array($options) || count($items) > count($rule['items'])) throw new DomainException('invalid');
		$ids = [$id => $id];
		foreach ($items as $item) {
			$item = filter_var($item, FILTER_VALIDATE_INT);
			if (!$item || isset($ids[$item]) || !in_array($item, $rule['items'], true)) throw new DomainException('invalid');
			$ids[$item] = $item;
		}
		if ($add && !$items) throw new DomainException('choose');
		$this->load->model('catalog/product');
		$this->load->model('extension/ocn_theme_ai_simple/catalog/quote');
		if ($add) $this->db->query('START TRANSACTION');
		try {
			$stock = $this->reserved($add);
			$lines = [];
			foreach ($ids as $productId) {
				$choices = $options[$productId] ?? [];
				if (!is_array($choices)) throw new DomainException('option');
				$line = $this->line($productId, $choices, $stock, false);
				if (!$line || !$line['public']['available']) throw new DomainException('stock');
				if ($add && !$line['ready']) throw new DomainException('option');
				$lines[] = $line;
			}
			$totals = $this->totals($lines, $rule['discount']);
			if ($add) {
				$key = bin2hex(random_bytes(16));
				$expected = [];
				foreach ($lines as $line) {
					// Cart::add merges identical options regardless of override. A
					// nonnumeric key keeps these rows distinct without a visible option.
					$choices = $line['selected'] + ['_ocn_bundle' => $key];
					$this->cart->add($line['public']['product_id'], $line['public']['minimum'], $choices, 0,
						['ocn_bundle' => $key, 'ocn_bundle_main' => $id]);
					$expected[$line['public']['product_id']] = [$line['public']['minimum'], $choices];
				}
				// Cart::add returns void. Verify the persisted rows as a set,
				// independently of any intermediate SELECTs or insert IDs.
				foreach ($this->cartRows(false) as $row) {
					$marker = json_decode($row['override'], true);
					if (($marker['ocn_bundle'] ?? '') !== $key) continue;
					$actual = [(int)$row['quantity'], json_decode($row['option'], true)];
					if (($marker['ocn_bundle_main'] ?? null) !== $id || $actual !== ($expected[$row['product_id']] ?? null)) {
						throw new RuntimeException('Cart row mismatch');
					}
					unset($expected[$row['product_id']]);
				}
				if ($expected) throw new RuntimeException('Incomplete bundle');
				$this->db->query('COMMIT');
			}
		} catch (Throwable $error) {
			if ($add) $this->db->query('ROLLBACK');
			throw $error;
		}
		if ($add) {
			unset($this->session->data['order_id'], $this->session->data['shipping_method'], $this->session->data['shipping_methods'],
				$this->session->data['payment_method'], $this->session->data['payment_methods'], $this->session->data['reward']);
		}
		return $totals;
	}
}
