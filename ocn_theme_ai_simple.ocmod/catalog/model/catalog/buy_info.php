<?php
namespace Opencart\Catalog\Model\Extension\OcnThemeAiSimple\Catalog;

class BuyInfo extends \Opencart\System\Engine\Model {
	// Display the modules' conditions. Only the order totals grant discounts.
	public function offers(int $id): array {
		if (!$id || ($this->config->get('config_customer_price') && !$this->customer->isLogged())) return [];
		$offers = [];
		$first = (int)$this->config->get('total_ocn_bundles_first_id');
		$second = (int)$this->config->get('total_ocn_bundles_second_id');
		$percent = (int)$this->config->get('total_ocn_bundles_percent');
		if ($first !== $second && in_array($id, [$first, $second], true) && $percent > 0 && $percent <= 90) {
			$offers['bundles'] = ['id'=>$first === $id ? $second : $first, 'amount'=>$percent . '%'];
		}
		$gift = (int)$this->config->get('total_ocn_gifts_gift_id');
		$threshold = (float)$this->config->get('total_ocn_gifts_threshold');
		if ($gift && $gift !== $id && is_finite($threshold) && $threshold >= 0.01) {
			$offers['gifts'] = ['id'=>$gift, 'amount'=>$this->currency->format($threshold, $this->session->data['currency'])];
		}

		$result = [];
		foreach ($offers as $key => $offer) {
			$code = 'ocn_' . $key;
			$route = 'extension/' . $code . '/total/' . $code;
			if (!$this->config->get('total_' . $code . '_status') || !is_file(DIR_EXTENSION . $code . '/catalog/model/total/' . $code . '.php')) continue;
			$order = (int)$this->config->get('total_' . $code . '_sort_order');
			// Both modules skip a discount when a tax or final total has already been calculated.
			if (!$this->config->get('total_sub_total_status') || $order <= (int)$this->config->get('total_sub_total_sort_order')) continue;
			if ($this->config->get('total_tax_status') && $order >= (int)$this->config->get('total_tax_sort_order')) continue;
			if ($this->config->get('total_total_status') && $order >= (int)$this->config->get('total_total_sort_order')) continue;
			$this->load->model('setting/extension');
			if (($this->model_setting_extension->getExtensionByCode('total', $code)['extension'] ?? '') !== $code) continue;
			$this->load->model($route);
			$model = $this->{'model_extension_' . $code . '_total_' . $code};
			if (!$model->available()) continue;
			$this->load->model('catalog/product');
			$product = $this->model_catalog_product->getProduct($offer['id']);
			if (!$product || (int)$product['quantity'] < max(1, (int)$product['minimum'])) continue;
			$this->load->model('tool/image');
			$result[$key] = $offer + [
				'name'=>trim(html_entity_decode($product['name'], ENT_QUOTES, 'UTF-8')),
				'href'=>$this->url->link('product/product', ['language'=>$this->config->get('config_language'), 'product_id'=>$offer['id']]),
				'image'=>$this->model_tool_image->resize($product['image'] ?: 'placeholder.png', 120, 120)
			];
		}
		return $result;
	}
}
