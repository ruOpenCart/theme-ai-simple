<?php
namespace Opencart\Catalog\Model\Extension\OcnThemeAiSimple\Account;

class Desk extends \Opencart\System\Engine\Model {
	public function overview(): array {
		if (!$this->customer->isLogged() || empty($this->session->data['customer_token'])) return [];

		$id = (int)$this->customer->getId();
		$store = (int)$this->config->get('config_store_id');
		$language = $this->config->get('config_language');
		$currency = $this->session->data['currency'];
		$this->load->model('account/wishlist');
		$this->load->model('catalog/product');
		$this->load->model('tool/image');
		$items = [];
		$wishlist = $this->model_account_wishlist->getWishlist($id);
		usort($wishlist, static fn($a, $b) => [$b['date_added'], $b['product_id']] <=> [$a['date_added'], $a['product_id']]);
		foreach (array_slice($wishlist, 0, 30) as $row) {
			$pid = (int)$row['product_id'];
			$product = $this->model_catalog_product->getProduct($pid);
			if (!$product) continue;
			$price = $this->tax->calculate((float)$product['special'] ?: (float)$product['price'], (int)$product['tax_class_id'], (bool)$this->config->get('config_tax'));
			$image = html_entity_decode($product['image'] ?? '', ENT_QUOTES, 'UTF-8');
			$items[] = [
				'id' => $pid, 'minimum' => max(1, (int)$product['minimum']),
				'name' => $product['name'],
				'thumb' => $this->model_tool_image->resize($image && is_file(DIR_IMAGE . $image) ? $image : 'placeholder.png', 80, 80),
				'available' => $product['quantity'] > 0,
				'amount' => $this->currency->format($price, $currency, 0, false),
				'price' => $this->currency->format($price, $currency),
				'href' => $this->url->link('product/product', ['language' => $language, 'product_id' => $pid])
			];
		}

		$this->load->model('account/order');
		$this->load->model('localisation/order_status');
		$orders = [];
		foreach ($this->model_account_order->getOrders(0, 5) as $order) {
			$oid = (int)$order['order_id'];
			$status = $this->model_localisation_order_status->getOrderStatus((int)$order['order_status_id']);
			$steps = [];
			foreach ($this->model_account_order->getHistories($oid) as $event) {
				$steps[] = ['status' => $event['status'], 'date' => $this->date($event['date_added'])];
			}
			$orders[] = [
				'id' => $oid, 'status' => $status['name'] ?? '', 'steps' => $steps,
				'date' => $this->date($order['date_modified'] ?: $order['date_added']),
				'key' => $oid . '-' . $order['order_status_id'] . '-' . count($steps),
				'href' => $this->url->link('account/order.info', [
					'customer_token' => $this->session->data['customer_token'], 'language' => $language, 'order_id' => $oid
				])
			];
		}
		return [
			'scope' => hash_hmac('sha256', "desk:$store:$id", (string)$this->config->get('config_encryption')),
			'currency' => $currency, 'items' => $items, 'orders' => $orders, 'limited' => count($wishlist) > 30
		];
	}

	private function date(string $date): string {
		return date($this->language->get('date_format_short'), strtotime($date));
	}
}
