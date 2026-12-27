<?php
namespace Opencart\Catalog\Model\Extension\OcnThemeAiSimple\Catalog;

class AccountTools extends \Opencart\System\Engine\Model {
	public function prepare(string $view, array $args): array {
		$data = ['ru' => str_starts_with((string)$this->config->get('config_language'), 'ru')];

		if ($view === 'common/cart' && !empty($args['products'])) {
			$this->load->model('setting/extension');
			if ($this->config->get('total_coupon_status') && !empty($args['totals'])) {
				$coupon = $this->model_setting_extension->getExtensionByCode('total', 'coupon');
				if (($coupon['extension'] ?? '') === 'opencart') {
					$data['coupon'] = (string)($this->session->data['coupon'] ?? '');
				}
			}
			if ($this->config->get('module_ocn_related_status')) {
				$related = $this->model_setting_extension->getExtensionByCode('module', 'ocn_related');
				if (($related['extension'] ?? '') === 'ocn_related') {
					$data['related'] = $this->load->controller('extension/ocn_related/module/ocn_related', ['context' => 'cart']);
				}
			}
			return $data;
		}

		if (!$this->customer->isLogged()) {
			return $data;
		}

		if ($view === 'account/order_list') {
			$data['complete'] = array_map('intval', (array)$this->config->get('config_complete_status'));
			$data['statuses'] = array_unique(array_filter(array_column($args['orders'] ?? [], 'status')));
		}

		if ($view === 'account/account') {
			$id = (int)$this->customer->getId();
			$this->load->model('account/order');
			$this->load->model('account/address');
			$this->load->model('account/wishlist');
			$data['orders'] = $this->model_account_order->getTotalOrders();
			$data['addresses'] = $this->model_account_address->getTotalAddresses($id);
			$data['saved'] = $this->model_account_wishlist->getTotalWishlist($id);

			// Core restricts this query to the current store and signed-in customer.
			$order = $this->model_account_order->getOrders(0, 1)[0] ?? [];
			if ($order && isset($this->session->data['customer_token'])) {
				$this->load->model('localisation/order_status');
				$status = $this->model_localisation_order_status->getOrderStatus((int)$order['order_status_id']);
				$data['latest'] = [
					'id'     => (int)$order['order_id'],
					'date'   => date($this->language->get('date_format_short'), strtotime($order['date_added'])),
					'status' => $status['name'] ?? '',
					'total'  => $this->currency->format($order['total'], $order['currency_code'], $order['currency_value']),
					'href'   => $this->url->link('account/order.info', [
						'language'       => $this->config->get('config_language'),
						'customer_token' => $this->session->data['customer_token'],
						'order_id'       => (int)$order['order_id']
					])
				];
			}
		}

		return $data;
	}
}
