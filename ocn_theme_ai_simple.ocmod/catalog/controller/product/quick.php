<?php
namespace Opencart\Catalog\Controller\Extension\OcnThemeAiSimple\Product;

class Quick extends \Opencart\System\Engine\Controller {
	// Fetch previews only on demand, never during the category request.
	public function photo(): void {
		$this->response->addHeader('Content-Type: application/json');
		$id = filter_var($this->request->get['product_id'] ?? null, FILTER_VALIDATE_INT);
		$this->load->model('catalog/product');
		$product = $id > 0 && $this->config->get('config_theme') === 'ai_simple' && $this->config->get('theme_ai_simple_status')
			? $this->model_catalog_product->getProduct($id) : [];
		$photo = '';
		if ($product) {
			$this->load->model('tool/image');
			if (($this->request->get['primary'] ?? '') === '1') {
				$photo = $this->image($product['image'] ?? '', 500);
			} else {
				foreach ($this->model_catalog_product->getImages($id) as $row) {
					if ($row['image'] === $product['image']) continue;
					$photo = $this->image($row['image'], 320);
					if ($photo) break;
				}
			}
		}
		$this->response->setOutput(json_encode(['photo' => $photo]));
	}

	public function index(): void {
		$this->response->addHeader('Cache-Control: private, no-store');
		$id = filter_var($this->request->get['product_id'] ?? null, FILTER_VALIDATE_INT);
		$this->load->model('catalog/product');
		$product = $id > 0 && $this->config->get('config_theme') === 'ai_simple' && $this->config->get('theme_ai_simple_status')
			? $this->model_catalog_product->getProduct($id) : [];
		if (!$product) {
			$this->response->addHeader($this->request->server['SERVER_PROTOCOL'] . ' 404 Not Found');
			// OpenCart sends response headers only when the response body is nonempty.
			$this->response->setOutput('Not Found');
			return;
		}

		$this->load->language('product/product');
		$this->load->language('extension/ocn_theme_ai_simple/theme/phone');
		$this->load->model('tool/image');
		$language = $this->config->get('config_language');
		$params = ['language' => $language, 'product_id' => $id];
		$visible = !$this->config->get('config_customer_price') || $this->customer->isLogged();
		$currency = $this->session->data['currency'];
		$tax = (bool)$this->config->get('config_tax');
		$class = (int)$product['tax_class_id'];
		$fixed = $this->tax->calculate(0, $class, $tax);
		$format = fn(float $amount, bool $option = false): string => $this->currency->format(
			$this->tax->calculate($amount, $class, $tax) - ($option ? $fixed : 0), $currency
		);

		// Keep the view payload to display fields, including when OCN Data is installed.
		$data = [
			'heading_title' => $product['name'],
			'product_id' => $id,
			'language' => $language,
			'href' => $this->url->link('product/product', $params),
			'cart_add' => $this->url->link('checkout/cart.add', ['language' => $language]),
			'model' => $product['model'],
			'thumb' => $this->image($product['image'] ?? '') ?: $this->image('placeholder.png'),
			'images' => [],
			'price' => $visible ? $format($product['price']) : false,
			'special' => $visible && (float)$product['special'] ? $format($product['special']) : false,
			'tax' => $visible && $tax ? $this->currency->format((float)$product['special'] ?: $product['price'], $currency) : false,
			'points' => $visible ? $product['points'] : 0,
			'discounts' => [],
			'minimum' => max(1, (int)$product['minimum']),
			'options' => [],
			'complex' => !empty($product['master_id']) || !empty($product['variant']) || $this->model_catalog_product->getSubscriptions($id) !== []
		];
		$data['text_minimum'] = sprintf($this->language->get('text_minimum'), $data['minimum']);
		foreach ($this->model_catalog_product->getImages($id) as $row) {
			$image = $this->image($row['image'] ?? '');
			if ($image && $image !== $data['thumb']) $data['images'][] = $image;
		}
		if ($visible) {
			foreach ($this->model_catalog_product->getDiscounts($id) as $row) {
				$data['discounts'][] = ['quantity' => (int)$row['quantity'], 'price' => $format($row['price'])];
			}
		}

		$available = $product['quantity'] > 0;
		foreach ($this->model_catalog_product->getOptions((int)($product['master_id'] ?: $id)) as $option) {
			if (!in_array($option['type'], ['radio', 'select', 'checkbox'], true)) {
				$data['complex'] = true;
				continue;
			}
			$key = $option['product_option_id'];
			$locked = isset($product['override']['variant'][$key]);
			$chosen = (array)($product['variant'][$key] ?? []);
			$values = [];
			$in_stock = false;
			foreach ($option['product_option_value'] as $value) {
				$value_id = (int)$value['product_option_value_id'];
				if ($locked && !in_array($value_id, $chosen)) continue;
				$disabled = $value['subtract'] && $value['quantity'] <= 0;
				if (!$disabled) $in_stock = true;
				if ($locked || $data['complex']) continue;
				$values[] = [
					'product_option_value_id' => $value_id,
					'name' => $value['name'],
					'image' => $this->image($value['image'] ?? '', 50),
					'disabled' => $disabled,
					'price_prefix' => $value['price_prefix'],
					'price' => $visible && !$disabled && (float)$value['price'] ? $format($value['price'], true) : false
				];
			}
			if ($option['required'] && !$in_stock) {
				$available = false;
				$data['complex'] = true;
			}
			if (!$locked) $data['options'][] = [
				'product_option_id' => (int)$key,
				'type' => $option['type'],
				'name' => $option['name'],
				'required' => (bool)$option['required'],
				'product_option_value' => $values
			];
		}
		if ($data['complex']) $data['options'] = [];
		$data['ocn_quote_url'] = $visible && !$data['complex'] ? $this->url->link('extension/ocn_theme_ai_simple/product/quote', $params) : '';
		$this->load->model('localisation/stock_status');
		$status = $available ? ($this->config->get('config_stock_display') ? 0 : $this->config->get('config_stock_status_id')) : $product['stock_status_id'];
		$stock = $this->model_localisation_stock_status->getStockStatus((int)$status);
		$data['stock'] = $stock['name'] ?? ($available ? $product['quantity'] : $this->language->get('text_ocn_unavailable'));

		$this->response->setOutput($this->load->view('extension/ocn_theme_ai_simple/product/quick', $data));
	}

	private function image(string $path, int $size = 500): string {
		if (!$path || !is_file(DIR_IMAGE . html_entity_decode($path, ENT_QUOTES, 'UTF-8'))) return '';
		return (string)$this->model_tool_image->resize($path, $size, $size);
	}
}
