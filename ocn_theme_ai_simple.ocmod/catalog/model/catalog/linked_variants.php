<?php
namespace Opencart\Catalog\Model\Extension\OcnThemeAiSimple\Catalog;

use Opencart\System\Library\Extension\OcnThemeAiSimple\LinkedVariants as Selector;
use Opencart\System\Library\Extension\OcnThemeAiSimple\VariantMarkup;
require_once DIR_EXTENSION . 'ocn_theme_ai_simple/system/library/linked_variants.php';

class LinkedVariants extends \Opencart\System\Engine\Model {
	public function getChoices(int $current): array {
		foreach ((array)$this->config->get('theme_ai_simple_variants') as $group) {
			$items = array_column($group['items'], null, 'product_id');
			if (isset($items[$current])) return $this->visibleChoices($items, $current);
		}
		return [];
	}

	private function visibleChoices(array $items, int $current): array {
		$store = (int)$this->config->get('config_store_id');
		$language = (int)$this->config->get('config_language_id');
		$ids = implode(',', array_map('intval', array_keys($items)));
		// Fetch only the displayed series. Keep the merchant's order and use
		// the same store, language and publication checks as getProduct().
		$rows = $this->db->query("SELECT p.product_id, p.image, p.quantity, p.minimum, pd.name
			FROM " . DB_PREFIX . "product p
			JOIN " . DB_PREFIX . "product_to_store ps ON ps.product_id=p.product_id AND ps.store_id=$store
			JOIN " . DB_PREFIX . "product_description pd ON pd.product_id=p.product_id AND pd.language_id=$language
			WHERE p.product_id IN ($ids) AND p.status=1 AND p.date_available<=NOW()")->rows;
		$products = array_column($rows, null, 'product_id');
		// A series has no database ID. Anchor it to the same member even if that
		// product is temporarily hidden or the merchant reorders the selector.
		$groupId = 'oc-' . $store . '-' . min(array_keys($items));
		$items = array_intersect_key($items, $products);
		if (count($items) < 2 || !isset($items[$current])) return [];
		foreach ($items as $id => $item) {
			$product = $products[$id];
			$items[$id]['available'] = (int)$product['quantity'] >= max(1, (int)$product['minimum']);
			$items[$id]['image'] = $product['image'] ?? '';
			$items[$id]['href'] = $this->url->link('product/product', [
				'language' => $this->config->get('config_language'), 'product_id' => $id
			]);
		}
		$choices = Selector::choices($items, $current, $language);
		if ((string)$this->config->get('theme_ai_simple_seo') !== '0') {
			require_once DIR_EXTENSION . 'ocn_theme_ai_simple/system/library/variant_markup.php';
			$choices['markup'] = VariantMarkup::build($groupId, $items, $products, $current, $language);
		}
		if ($choices['colors']) {
			$this->load->model('tool/image');
			foreach ($choices['colors'] as $index => $choice) {
				$image = $choice['image'];
				$choices['colors'][$index]['image'] = $image && is_file(DIR_IMAGE . html_entity_decode($image, ENT_QUOTES, 'UTF-8'))
					? $this->model_tool_image->resize($image, 72, 72) : '';
			}
		}
		return $choices;
	}
}
