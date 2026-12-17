<?php
namespace Opencart\Catalog\Controller\Extension\OcnThemeAiSimple\Product;

use Opencart\System\Library\Extension\OcnThemeAiSimple\ReviewChanges;
use Opencart\System\Library\Extension\OcnThemeAiSimple\ReviewMedia as Storage;
use Opencart\System\Library\Extension\OcnThemeAiSimple\StyleSettings;

require_once DIR_EXTENSION . 'ocn_theme_ai_simple/system/library/review_changes.php';
require_once DIR_EXTENSION . 'ocn_theme_ai_simple/system/library/style_settings.php';

class ReviewMedia extends \Opencart\System\Engine\Controller {
	public function index(): void {
		$get = $this->request->get;
		$product = (int)($get['product_id'] ?? 0);
		$review = (int)($get['review_id'] ?? 0);
		$settings = StyleSettings::product($this->config->get('theme_ai_simple_product'));
		if (in_array($this->request->server['REQUEST_METHOD'], ['GET', 'HEAD'], true)
			&& $this->config->get('theme_ai_simple_status') && $this->config->get('module_feedback_status')
			&& $this->config->get('config_review_status') && $settings['tabs']['review']['status']
			&& $product && $review && is_string($get['file_id'] ?? null)) {
			$this->load->model('catalog/product');
			if ($this->model_catalog_product->getProduct($product)) {
				$file = (new ReviewChanges($this->db))->publishedFile($review, $product, (int)$this->config->get('config_store_id'), $get['file_id']);
				if ($file) {
					Storage::serve($file);
					return;
				}
			}
		}
		http_response_code(404);
	}
}
