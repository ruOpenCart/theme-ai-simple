<?php
namespace Opencart\Catalog\Model\Extension\OcnQuickOrder\Module;

use DomainException;
use RuntimeException;
use Throwable;

class QuickOrder extends \Opencart\System\Engine\Model {
	private const TABLE = DB_PREFIX . 'ocn_quick_order';

	private function context(int $id): array {
		if ($id < 1 || $this->config->get('config_theme') !== 'ai_simple' || !$this->config->get('theme_ai_simple_status')
			|| !$this->config->get('module_quick_order_status')
			|| (!$this->customer->isLogged() && (!$this->config->get('config_checkout_guest') || $this->config->get('config_customer_price')))) {
			throw new DomainException('checkout');
		}
		$this->load->model('setting/extension');
		$extension = $this->model_setting_extension->getExtensionByCode('module', 'quick_order');
		if (($extension['extension'] ?? '') !== explode('/', 'extension/ocn_quick_order/module/quick_order')[1]) throw new DomainException('checkout');

		// Store 0 settings are inherited by default; consent and status must
		// belong to the store actually placing this order.
		$store = (int)$this->config->get('config_store_id');
		$this->load->model('setting/setting');
		$settings = $this->model_setting_setting->getSetting('module_quick_order', $store);
		$status = (int)($settings['module_quick_order_order_status_id'] ?? 0);
		$info = (int)($settings['module_quick_order_information_id'] ?? 0);
		$paid = array_merge((array)$this->config->get('config_processing_status'), (array)$this->config->get('config_complete_status'));
		if (empty($settings['module_quick_order_status']) || !$info || $status < 1 || in_array($status, $paid)) throw new DomainException('checkout');
		$this->load->model('localisation/order_status');
		$this->load->model('catalog/information');
		$policy = $this->model_catalog_information->getInformation($info);
		if (empty($policy['title']) || trim($policy['description'] ?? '') === ''
			|| !$this->model_localisation_order_status->getOrderStatus($status)) throw new DomainException('checkout');

		$code = (string)$this->config->get('config_language');
		$this->load->model('localisation/language');
		$language = $this->model_localisation_language->getLanguage((int)$this->config->get('config_language_id'));
		if (empty($language['status']) || $language['code'] !== $code || ($this->request->get['language'] ?? $code) !== $code) throw new DomainException('changed');
		$this->load->model('localisation/currency');
		$currency = $this->model_localisation_currency->getCurrencyByCode($this->session->data['currency'] ?? '');
		if (!$currency || $currency['value'] <= 0 || !$this->currency->has($currency['code'])) throw new DomainException('changed');

		// Do not silently skip an enabled third-party total, fee or surcharge.
		$totals = [];
		foreach ($this->model_setting_extension->getExtensionsByType('total') as $row) {
			$key = $row['code'];
			if (!$this->config->get('total_' . $key . '_status')) continue;
			if ($row['extension'] !== 'opencart' || !in_array($key, ['sub_total','tax','total','shipping','coupon','reward','credit'], true)) {
				throw new DomainException('checkout');
			}
			$totals[$key] = true;
		}
		if (!isset($totals['sub_total'], $totals['total'])) throw new DomainException('checkout');

		$this->load->model('catalog/product');
		$product = $this->model_catalog_product->getProduct($id);
		if (!$product || $product['quantity'] < max(1, (int)$product['minimum'])) throw new DomainException('quantity');
		if ($this->model_catalog_product->getSubscriptions($id)
			|| $this->db->query("SELECT 1 FROM " . DB_PREFIX . "product_to_download WHERE product_id=$id LIMIT 1")->num_rows) {
			throw new DomainException('checkout');
		}
		$groups = $this->model_catalog_product->getOptions((int)($product['master_id'] ?: $id));
		foreach ($groups as $group) {
			if (!in_array($group['type'], ['select','radio','checkbox','date'], true)) throw new DomainException('checkout');
		}
		return compact('store', 'status', 'info', 'policy', 'code', 'currency', 'totals', 'product', 'groups');
	}

	private function sign(array $fields): string {
		$this->session->data['ocn_quick_secret'] ??= bin2hex(random_bytes(32));
		return hash_hmac('sha256', json_encode($fields, JSON_THROW_ON_ERROR), $this->session->data['ocn_quick_secret']);
	}

	private function formMac(int $id, string $nonce, array $context): string {
		return $this->sign([$id, $nonce, $context['store'], $this->customer->getId(), $context['info'],
			$context['policy']['title'], $context['policy']['description'] ?? '']);
	}

	public function form(int $id): array {
		$context = $this->context($id);
		$this->options($context, [], max(1, (int)$context['product']['minimum']), true);
		$nonce = time() . '-' . bin2hex(random_bytes(16));
		$logged = $this->customer->isLogged();
		return [
			'product_id' => $id,
			'token' => $nonce . '.' . $this->formMac($id, $nonce, $context),
			'minimum' => max(1, (int)$context['product']['minimum']),
			'maximum' => (int)$context['product']['quantity'],
			'information_id' => $context['info'],
			'policy_title' => html_entity_decode($context['policy']['title'], ENT_QUOTES, 'UTF-8'),
			'name' => $logged ? html_entity_decode($this->customer->getFirstName(), ENT_QUOTES, 'UTF-8') : '',
			'telephone' => $logged ? $this->customer->getTelephone() : ''
		];
	}

	private function options(array $context, array $input, int $quantity, bool $preview = false): array {
		$extra = 0.0;
		$options = [];
		$product = $context['product'];
		foreach ($context['groups'] as $group) {
			$key = (int)$group['product_option_id'];
			$type = $group['type'];
			$locked = isset($product['override']['variant'][$key]) || !empty($product['override'][$key]);
			$choice = $locked ? ($product['variant'][$key] ?? '') : ($input[$key] ?? '');
			unset($input[$key]);
			$base = ['product_option_id' => $key, 'name' => $group['name'], 'type' => $type];
			if ($choice === '' || $choice === []) {
				if ($locked || (!$preview && $group['required'])) throw new DomainException('option');
				if ($preview && $group['required'] && $type !== 'date') {
					$available = array_filter($group['product_option_value'], static fn($value) => !$value['subtract'] || $value['quantity'] >= $quantity);
					if (!$available) throw new DomainException('option');
				}
				continue;
			}
			if ($type === 'date') {
				if (!is_string($choice) || !preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $choice, $m)
					|| !checkdate((int)$m[2], (int)$m[3], (int)$m[1])) throw new DomainException('option');
				$options[] = ['product_option_value_id' => 0, 'value' => $choice] + $base;
				continue;
			}
			if (($type === 'checkbox') !== is_array($choice)) throw new DomainException('option');
			$values = array_column($group['product_option_value'], null, 'product_option_value_id');
			foreach ((array)$choice as $valueId) {
				if ((!is_int($valueId) && !is_string($valueId)) || !isset($values[$valueId])) throw new DomainException('option');
				$value = $values[$valueId];
				unset($values[$valueId]);
				if ($value['subtract'] && $value['quantity'] < $quantity) throw new DomainException('option');
				$options[] = ['product_option_value_id' => (int)$valueId, 'value' => $value['name']] + $base;
				$extra += match ($value['price_prefix']) {
					'+' => (float)$value['price'],
					'-' => -(float)$value['price'],
					default => 0.0
				};
			}
		}
		if ($input) throw new DomainException('option');
		return [$options, $extra];
	}

	private function calculate(array $context, array $post, string $token): array {
		$product = $context['product'];
		$id = (int)$product['product_id'];
		$quantity = filter_var($post['quantity'] ?? null, FILTER_VALIDATE_INT);
		if ($quantity < max(1, (int)$product['minimum']) || $quantity > (int)$product['quantity']) throw new DomainException('quantity');
		if (!is_array($post['option'] ?? []) || !empty($post['subscription_plan_id'])) throw new DomainException('option');
		[$options, $extra] = $this->options($context, $post['option'] ?? [], $quantity);

		// Cart::getProducts applies the winning quantity tier to the original
		// price. No quantities, coupons or rewards from the shopping cart apply.
		$group = (int)$this->config->get('config_customer_group_id');
		$row = $this->db->query("SELECT p.price AS base,d.type,d.price FROM " . DB_PREFIX . "product p
			LEFT JOIN " . DB_PREFIX . "product_discount d ON d.product_id=p.product_id AND d.customer_group_id=$group
				AND d.quantity<=$quantity AND (d.date_start='0000-00-00' OR d.date_start<NOW())
				AND (d.date_end='0000-00-00' OR d.date_end>NOW())
			WHERE p.product_id=$id ORDER BY d.quantity DESC,d.priority ASC,d.price ASC LIMIT 1")->row;
		if (!$row) throw new DomainException('changed');
		$base = (float)$row['base'] + $extra;
		$amount = (float)$row['price'];
		$price = match ($row['type']) {
			'P' => $base - $base * $amount / 100,
			'F' => $amount + $extra,
			'S' => $base - $amount,
			default => $base
		};
		if (!is_finite($price) || $price < 0) throw new DomainException('checkout');
		$taxId = (int)$product['tax_class_id'];
		$subtotal = $price * $quantity;
		$total = $subtotal;
		$totals = [$this->totalRow('sub_total', $this->language->get('text_quick_subtotal'), $subtotal)];
		if (isset($context['totals']['tax'])) {
			foreach ($this->tax->getRates($price, $taxId) as $rate) {
				$tax = $rate['amount'] * ($rate['type'] === 'P' ? $quantity : 1);
				if ($tax <= 0) continue;
				$totals[] = $this->totalRow('tax', $rate['name'], $tax);
				$total += $tax;
			}
		}
		if ($total <= 0 || $total >= 100000000000) throw new DomainException('checkout');
		$totals[] = $this->totalRow('total', $this->language->get('text_quick_total'), $total);
		$line = [
			'product_id' => $id, 'master_id' => (int)$product['master_id'], 'name' => $product['name'], 'model' => $product['model'],
			'quantity' => $quantity, 'option' => $options, 'price' => $price, 'total' => $subtotal,
			'tax' => $this->tax->getTax($price, $taxId), 'reward' => (int)$product['reward'] * $quantity
		];
		$currency = $context['currency'];
		$signature = $this->sign([$token, $context['status'], $group, $line, $totals, $context['code'], $currency['code'], $currency['value']]);
		$unit = $this->tax->calculate($price, $taxId, (bool)$this->config->get('config_tax') && isset($context['totals']['tax']));
		// A fixed tax applies once per line. Only show a unit price if it
		// reproduces the total after conversion and currency rounding.
		$precision = (int)$currency['decimal_place'];
		$roundedUnit = round($unit * $currency['value'], $precision);
		$showUnit = round($roundedUnit * $quantity, $precision) === round($total * $currency['value'], $precision);
		$preview = [
			'name' => html_entity_decode($line['name'], ENT_QUOTES, 'UTF-8'), 'quantity' => $quantity,
			'options' => array_map(static fn($item) => [
				'name' => html_entity_decode($item['name'], ENT_QUOTES, 'UTF-8'),
				'value' => html_entity_decode($item['value'], ENT_QUOTES, 'UTF-8')
			], $options),
			'price' => $showUnit ? html_entity_decode($this->currency->format($unit, $currency['code']), ENT_QUOTES, 'UTF-8') : '',
			'total' => html_entity_decode($this->currency->format($total, $currency['code']), ENT_QUOTES, 'UTF-8'),
			'signature' => $signature
		];
		return compact('line', 'totals', 'total', 'preview');
	}

	private function totalRow(string $code, string $title, float $value): array {
		return ['extension' => 'opencart', 'code' => $code, 'title' => $title, 'value' => $value,
			'sort_order' => (int)$this->config->get('total_' . $code . '_sort_order')];
	}

	public function process(array $post, bool $submit): array {
		$id = filter_var($post['product_id'] ?? null, FILTER_VALIDATE_INT);
		$token = $post['quick_order_token'] ?? null;
		if ($id < 1 || !is_string($token) || !preg_match('/^((\d{10})-[a-f0-9]{32})\.([a-f0-9]{64})$/D', $token, $parts)
			|| (int)$parts[2] < time() - 3600 || (int)$parts[2] > time()) throw new DomainException('warning');

		if ($submit) {
			$name = is_string($post['name'] ?? null) ? trim(html_entity_decode($post['name'], ENT_QUOTES, 'UTF-8')) : '';
			$telephone = is_string($post['telephone'] ?? null) ? trim($post['telephone']) : '';
			$digits = preg_replace('/\D/', '', $telephone);
			$errors = [];
			if (!preg_match('/\p{L}/u', $name) || preg_match('/[<>\x00-\x1f\x7f]/', $name)
				|| mb_strlen(htmlspecialchars($name, ENT_COMPAT, 'UTF-8'), 'UTF-8') > 32) $errors['name'] = $this->language->get('error_name');
			if (!preg_match('/^\+?[0-9 ()-]{1,32}$/D', $telephone) || strlen($telephone) > 32
				|| strlen($digits) < 7 || strlen($digits) > 15) $errors['telephone'] = $this->language->get('error_telephone');
			if (($post['agree'] ?? '') !== '1') $errors['agree'] = $this->language->get('error_agree');
			if ($errors) return ['error' => $errors];
		}
		$context = $this->context($id);
		if (!hash_equals($this->formMac($id, $parts[1], $context), $parts[3])) throw new DomainException('changed');
		if (!$submit) return $this->calculate($context, $post, $token)['preview'];

		$store = $context['store'];
		$table = self::TABLE;
		$key = hash('sha256', $token);
		$secret = (string)$this->config->get('config_encryption');
		$phone = hash_hmac('sha256', $digits, $secret);
		$ip = hash_hmac('sha256', $this->request->server['REMOTE_ADDR'] ?? '', $secret);
		$lock = hash('sha256', DB_DATABASE . ':' . $table . ':' . $store);
		if (!$this->db->query("SELECT GET_LOCK('$lock', 3) AS acquired")->row['acquired']) throw new DomainException('limit');
		try {
			$old = $this->db->query("SELECT order_id,phone_hash FROM $table WHERE request_key='$key' AND store_id=$store")->row;
			if ($old) {
				if (!$old['order_id'] || !hash_equals($old['phone_hash'], $phone)) throw new DomainException('limit');
				return ['order_id' => (int)$old['order_id']];
			}
			if ($this->db->query("SELECT 1 FROM $table WHERE store_id=$store AND ip_hash='$ip'
					AND date_added>DATE_SUB(NOW(), INTERVAL 10 MINUTE) LIMIT 4,1")->num_rows
				|| $this->db->query("SELECT 1 FROM $table WHERE store_id=$store AND phone_hash='$phone'
					AND date_added>DATE_SUB(NOW(), INTERVAL 1 HOUR) LIMIT 2,1")->num_rows
				|| $this->db->query("SELECT 1 FROM $table WHERE store_id=$store AND phone_hash='$phone'
					AND product_id=$id AND date_added>DATE_SUB(NOW(), INTERVAL 2 MINUTE) LIMIT 1")->num_rows) {
				throw new DomainException('limit');
			}
			$this->db->query('START TRANSACTION');
			try {
				// Validate again under the lock, including variant stock and the
				// quote signed for the current currency and consent document.
				$this->db->query("SELECT product_id FROM " . DB_PREFIX . "product WHERE product_id=$id FOR UPDATE");
				$master = (int)($context['product']['master_id'] ?: $id);
				$this->db->query("SELECT product_option_value_id FROM " . DB_PREFIX . "product_option_value WHERE product_id=$master FOR UPDATE");
				$context = $this->context($id);
				$quote = $this->calculate($context, $post, $token);
				if (!is_string($post['signature'] ?? null) || !hash_equals($quote['preview']['signature'], $post['signature'])
					|| !hash_equals($this->formMac($id, $parts[1], $context), $parts[3])) throw new DomainException('changed');

				$info = $context['info'];
				$this->db->query("INSERT INTO $table (request_key,store_id,product_id,information_id,ip_hash,phone_hash,date_added)
					VALUES ('$key',$store,$id,$info,'$ip','$phone',NOW())");
				$orderId = $this->createOrder($context, $quote, htmlspecialchars($name, ENT_COMPAT, 'UTF-8'), $telephone);
				$this->db->query("UPDATE $table SET order_id=$orderId WHERE request_key='$key' AND store_id=$store");
				if ($this->db->countAffected() !== 1) throw new RuntimeException('Quick order receipt unavailable');
				$this->db->query('COMMIT');
				return ['order_id' => $orderId];
			} catch (Throwable $error) {
				$this->db->query('ROLLBACK');
				throw $error;
			}
		} finally {
			$this->db->query("SELECT RELEASE_LOCK('$lock')");
		}
	}

	private function createOrder(array $context, array $quote, string $name, string $telephone): int {
		$currency = $context['currency'];
		$comment = $this->language->get('text_order_comment');
		$order = [
			'subscription_id' => 0, 'invoice_prefix' => $this->config->get('config_invoice_prefix'),
			'store_id' => $context['store'], 'store_name' => $this->config->get('config_name'), 'store_url' => $this->config->get('config_url'),
			'customer_id' => (int)$this->customer->getId(), 'customer_group_id' => (int)$this->config->get('config_customer_group_id'),
			'firstname' => $name, 'lastname' => '', 'telephone' => $telephone, 'custom_field' => [],
			'email' => $this->customer->isLogged() ? $this->customer->getEmail() : '',
			'comment' => $comment, 'products' => [$quote['line']], 'totals' => $quote['totals'], 'total' => $quote['total'],
			'affiliate_id' => 0, 'commission' => 0, 'marketing_id' => 0, 'tracking' => '',
			'language_id' => (int)$this->config->get('config_language_id'), 'language_code' => $context['code'],
			'currency_id' => (int)$currency['currency_id'], 'currency_code' => $currency['code'], 'currency_value' => (float)$currency['value'],
			'ip' => substr($this->request->server['REMOTE_ADDR'] ?? '', 0, 40), 'forwarded_ip' => '',
			'user_agent' => mb_substr($this->request->server['HTTP_USER_AGENT'] ?? '', 0, 255),
			'accept_language' => mb_substr($this->request->server['HTTP_ACCEPT_LANGUAGE'] ?? '', 0, 255)
		];
		foreach (['shipping', 'payment'] as $type) {
			foreach (['firstname','lastname','company','address_1','address_2','city','postcode','country','zone','address_format'] as $field) {
				$order[$type . '_' . $field] = '';
			}
			foreach (['address_id','country_id','zone_id'] as $field) $order[$type . '_' . $field] = 0;
			$order[$type . '_custom_field'] = [];
			$order[$type . '_method'] = [];
		}

		$this->load->model('checkout/order');
		$orderId = $this->model_checkout_order->addOrder($order);
		// OC 4.1's first-history mail listener ignores notify=false. Call the
		// native method directly for this pending, unpaid status only. Later
		// transitions to processing/complete use the normal checkout events.
		if (!$orderId || !$this->factory->model('checkout/order')->addHistory($orderId, $context['status'], $comment, false)) {
			throw new RuntimeException('Order history creation failed');
		}
		return $orderId;
	}
}
