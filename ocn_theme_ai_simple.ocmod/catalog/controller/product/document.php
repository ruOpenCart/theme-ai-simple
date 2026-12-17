<?php
namespace Opencart\Catalog\Controller\Extension\OcnThemeAiSimple\Product;

use Opencart\System\Library\Extension\OcnThemeAiSimple\ProductDocuments;
require_once DIR_EXTENSION . 'ocn_theme_ai_simple/system/library/product_documents.php';

class Document extends \Opencart\System\Engine\Controller {
	public function index(): void {
		$get = $this->request->get;
		$product = filter_var($get['product_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
		$index = filter_var($get['document'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);
		if ($this->config->get('config_theme') === 'ai_simple' && $this->config->get('theme_ai_simple_status')
			&& in_array($this->request->server['REQUEST_METHOD'] ?? '', ['GET', 'HEAD'], true)
			&& $product && $index !== false && is_string($get['tab_id'] ?? null) && is_string($get['revision'] ?? null)) {
			$this->load->model('extension/ocn_theme_ai_simple/catalog/product_tabs');
			foreach ($this->model_extension_ocn_theme_ai_simple_catalog_product_tabs->getTabs($product) as $tab) {
				if ($tab['id'] !== $get['tab_id']) continue;
				$document = $tab['documents'][$index] ?? [];
				$file = $document['file'] ?? '';
				if ($file && hash_equals(substr(hash('sha256', $file), 0, 16), $get['revision'])) {
					ProductDocuments::serve($file, $document['label']);
					return;
				}
			}
		}
		http_response_code(404);
		header('Cache-Control: private, no-store');
	}
}
