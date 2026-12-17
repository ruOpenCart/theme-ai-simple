<?php
namespace Opencart\Catalog\Controller\Extension\OcnSearch\Module;

class OcnSearch extends \Opencart\System\Engine\Controller {
	public function index(): void {
		$data = ['products' => [], 'categories' => [], 'manufacturers' => [], 'correction' => ''];
		$input = $this->request->get['search'] ?? '';
		$search = is_string($input) ? trim((string)preg_replace('/\s+/u', ' ', $input)) : '';
		$length = oc_strlen($this->text($search));
		$enabled = !$this->config->has('theme_ai_simple_search_status') || $this->config->get('theme_ai_simple_search_status');

		$category = filter_var($this->request->get['category_id'] ?? 0, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);
		if ($enabled && $category !== false && $length >= 2 && $length <= 128) {
			$this->load->model('extension/ocn_search/module/ocn_search');
			$this->load->model('tool/image');
			$model = $this->model_extension_ocn_search_module_ocn_search;
			$limit = $this->config->has('theme_ai_simple_search_limit') ? (int)$this->config->get('theme_ai_simple_search_limit') : 6;
			$prices = $this->customer->isLogged() || !$this->config->get('config_customer_price');

			$filters = [
				'filter_search' => $search,
				'filter_category_id' => $category,
				'filter_sub_category' => !empty($this->request->get['sub_category']),
				'filter_description' => !empty($this->request->get['description'])
			];
			foreach ($model->suggestProducts($search, max(1, min(10, $limit)), $prices, $filters) as $product) {
				$image = $this->text($product['image'] ?? '');
				if (!$image || !is_file(DIR_IMAGE . $image)) {
					$image = 'placeholder.png';
				}

				$data['products'][] = [
					'product_id' => (int)$product['product_id'],
					'name'    => $this->text($product['name']),
					'model'   => $this->text($product['model']),
					'sku'     => $this->text($product['matched_sku'] ?? ''),
					'thumb'   => $this->model_tool_image->resize($image, 96, 96),
					'price'   => $prices ? $this->price((float)($product['discount'] ?: $product['price']), (int)$product['tax_class_id']) : '',
					'special' => $prices && (float)$product['special'] ? $this->price((float)$product['special'], (int)$product['tax_class_id']) : '',
					'stock'   => $this->text($product['stock']),
					'href'    => $this->link('product/product', 'product_id', $product['product_id'])
				];
			}

			$data['correction'] = $model->correction($filters);
			$term = $data['correction'] !== '' ? htmlspecialchars($data['correction'], ENT_COMPAT, 'UTF-8') : $search;
			foreach ($category ? [] : $model->suggestCategories($term) as $item) {
				$data['categories'][] = [
					'name' => $this->text($item['name']),
					'href' => $this->link('product/category', 'path', $item['path'])
				];
			}

			foreach ($category ? [] : $model->suggestManufacturers($term) as $manufacturer) {
				$data['manufacturers'][] = [
					'name' => $this->text($manufacturer['name']),
					'href' => $this->link('product/manufacturer.info', 'manufacturer_id', $manufacturer['manufacturer_id'])
				];
			}
		}

		$this->response->addHeader('Content-Type: application/json; charset=utf-8');
		$this->response->addHeader('Cache-Control: private, no-store');
		$this->response->setOutput(json_encode($data, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE));
	}

	private function text(string $value): string {
		return html_entity_decode($value, ENT_QUOTES, 'UTF-8');
	}

	private function link(string $route, string $key, string $id): string {
		return $this->url->link($route, ['language' => $this->config->get('config_language'), $key => $id], true);
	}

	private function price(float $amount, int $tax_class_id): string {
		$amount = $this->tax->calculate($amount, $tax_class_id, $this->config->get('config_tax'));
		return $this->text($this->currency->format($amount, $this->session->data['currency']));
	}
}
