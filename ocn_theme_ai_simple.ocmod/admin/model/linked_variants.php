<?php
namespace Opencart\Admin\Model\Extension\OcnThemeAiSimple;

class LinkedVariants extends \Opencart\System\Engine\Model {
	public function getNames(array $ids): array {
		$names = [];
		$language_id = (int)$this->config->get('config_language_id');
		$products = $this->db->query("SELECT p.product_id, pd.name FROM " . DB_PREFIX . "product p LEFT JOIN " . DB_PREFIX . "product_description pd ON p.product_id = pd.product_id AND pd.language_id = " . $language_id . " WHERE p.product_id IN (" . implode(',', array_map('intval', $ids)) . ")");
		foreach ($products->rows as $product) {
			$names[$product['product_id']] = html_entity_decode($product['name'] ?? '', ENT_QUOTES, 'UTF-8');
		}
		return $names;
	}
}
