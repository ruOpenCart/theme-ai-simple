<?php
namespace Opencart\Catalog\Controller\Extension\OcnCollections\Module;

class Collections extends \Opencart\System\Engine\Controller {
	public function index(array $setting): string {
		static $instance = 0;
		$this->load->language('extension/ocn_collections/module/collections');
		$lang = (int)$this->config->get('config_language_id');
		$store = (int)$this->config->get('config_store_id');
		$tabs = [];

		foreach ($setting['tabs'] ?? [] as $index => $tab) {
			$source = $tab['source'] ?? '';
			if (!in_array($source, ['featured', 'latest', 'special', 'bestseller', 'viewed', 'same_category'], true)) {
				continue;
			}

			$limit = max(1, min(12, (int)($tab['limit'] ?? 4)));
			$options = ['axis' => 'horizontal', 'width' => 400, 'height' => 400, 'limit' => $limit];
			$module = $source;
			if (in_array($source, ['featured', 'viewed', 'same_category'], true)) {
				$module = 'featured';
				$ids = $tab['products'] ?? [];
				if ($source === 'same_category') {
					$ids = $this->sameCategory($limit);
				} elseif ($source === 'viewed') {
					$ids = $this->session->data['ocn_viewed'][$store] ?? [];
					if (($this->request->get['route'] ?? '') === 'product/product') {
						$ids = array_diff($ids, [(int)($this->request->get['product_id'] ?? 0)]);
					}
				}
				$options['product'] = array_slice(array_unique(array_filter(array_map('intval', $ids))), 0, $limit);
				if (!$options['product']) {
					continue;
				}
			}

			// Reuse OpenCart's product selection, customer pricing and theme cards.
			$html = $this->load->controller('extension/opencart/module/' . $module, $options);
			if (is_string($html) && trim($html) !== '') {
				$title = trim(html_entity_decode($tab['title'][$lang] ?? '', ENT_QUOTES, 'UTF-8'));
				$tabs[] = [
					'key' => (int)$index + 1,
					'title' => $title !== '' ? $title : $this->language->get('text_collection_' . $source),
					'html' => $html
				];
			}
		}

		if (!$tabs) {
			return '';
		}

		$this->document->addStyle('extension/ocn_collections/catalog/view/stylesheet/collections.css');
		return $this->load->view('extension/ocn_collections/module/collections', [
			'id' => 'ocn-collections-' . ++$instance,
			'title' => trim(html_entity_decode($setting['title'][$lang] ?? '', ENT_QUOTES, 'UTF-8')),
			'label' => $this->language->get('text_collection_label'),
			'tabs' => $tabs
		]);
	}

	private function sameCategory(int $limit): array {
		$request = $this->request->get;
		$id = filter_var($request['product_id'] ?? null, FILTER_VALIDATE_INT);
		if (($request['route'] ?? '') !== 'product/product' || $id < 1) return [];

		$this->load->model('catalog/product');
		if (!$this->model_catalog_product->getProduct($id)) return [];
		$categories = array_map('intval', array_column($this->model_catalog_product->getCategories($id), 'category_id'));
		sort($categories, SORT_NUMERIC);

		// The URL can point to a different category, especially after a direct visit.
		$path = $request['path'] ?? '';
		if (is_string($path) && preg_match('/^[1-9]\d*(?:_[1-9]\d*)*$/D', $path)) {
			$parts = explode('_', $path);
			$preferred = (int)end($parts);
			if (in_array($preferred, $categories, true)) array_unshift($categories, $preferred);
		}

		$this->load->model('catalog/category');
		foreach (array_unique($categories) as $category_id) {
			if (!$category_id || !$this->model_catalog_category->getCategory($category_id)) continue;
			$rows = $this->model_catalog_product->getProducts([
				'filter_category_id' => $category_id,
				'filter_sub_category' => false,
				'sort' => 'p.sort_order',
				'order' => 'ASC',
				'start' => 0,
				'limit' => $limit + 1
			]);
			return array_diff(array_column($rows, 'product_id'), [$id]);
		}
		return [];
	}
}
