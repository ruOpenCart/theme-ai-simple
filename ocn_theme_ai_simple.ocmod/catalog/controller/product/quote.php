<?php
namespace Opencart\Catalog\Controller\Extension\OcnThemeAiSimple\Product;

class Quote extends \Opencart\System\Engine\Controller {
	public function index(): void {
		$this->response->addHeader('Content-Type: application/json');
		$this->response->addHeader('Cache-Control: private, no-store');
		$this->response->setOutput(json_encode((object)$this->quote()));
	}

	private function quote(): array {
		if (($this->request->server['REQUEST_METHOD'] ?? '') !== 'POST'
			|| $this->config->get('config_theme') !== 'ai_simple' || !$this->config->get('theme_ai_simple_status')
			|| ($this->config->get('config_customer_price') && !$this->customer->isLogged())) {
			return [];
		}

		$post = $this->request->post;
		$id = filter_var($this->request->get['product_id'] ?? null, FILTER_VALIDATE_INT);
		$quantity = filter_var($post['quantity'] ?? 1, FILTER_VALIDATE_INT);
		$plan = ($post['subscription_plan_id'] ?? '') === '' ? 0 : filter_var($post['subscription_plan_id'], FILTER_VALIDATE_INT);
		$options = $post['option'] ?? [];
		if ($id < 1 || $quantity < 1 || $quantity > 2147483647 || $plan === false || $plan < 0 || !is_array($options)) return [];

		$this->load->model('catalog/product');
		$product = $this->model_catalog_product->getProduct($id);
		if (!$product) return [];

		foreach ($product['variant'] ?? [] as $key => $value) {
			if (isset($product['override']['variant'][$key]) || !empty($product['override'][$key])) {
				$options[$key] = $value;
			}
		}

		$this->load->model('extension/ocn_theme_ai_simple/catalog/quote');
		$model = $this->model_extension_ocn_theme_ai_simple_catalog_quote;
		$extra = $model->getOptionPrice((int)($product['master_id'] ?: $id), $options);
		if ($extra === null) return [];

		$subscription = null;
		if ($plan) {
			foreach ($this->model_catalog_product->getSubscriptions($id) as $row) {
				if ((int)$row['subscription_plan_id'] === $plan) {
					$subscription = (float)($row['trial_status'] ? $row['trial_price'] : $row['price']);
					break;
				}
			}
			if ($subscription === null) return [];
		}

		$prices = $model->getPrices($id, $quantity, $extra, $subscription);
		if (!$prices) return [];
		$currency = $this->session->data['currency'];
		$tax = (bool)$this->config->get('config_tax');
		$format = fn(float $amount): string => $this->currency->format($this->tax->calculate($amount, $product['tax_class_id'], $tax), $currency);

		return [
			'price' => $format($prices['price']),
			'tax' => $tax ? $this->currency->format($prices['price'], $currency) : '',
			'original' => $prices['original'] > $prices['price'] ? $format($prices['original']) : ''
		];
	}
}
