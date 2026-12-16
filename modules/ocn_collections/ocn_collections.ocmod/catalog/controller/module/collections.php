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
			if (!in_array($source, ['featured', 'latest', 'special', 'bestseller', 'viewed'], true)) {
				continue;
			}

			$limit = max(1, min(12, (int)($tab['limit'] ?? 4)));
			$options = ['axis' => 'horizontal', 'width' => 400, 'height' => 400, 'limit' => $limit];
			$module = $source;
			if ($source === 'featured' || $source === 'viewed') {
				$module = 'featured';
				$ids = $tab['products'] ?? [];
				if ($source === 'viewed') {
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
}
