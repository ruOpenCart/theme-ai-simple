<?php
namespace Opencart\Catalog\Model\Extension\OcnThemeAiSimple\Catalog;

use Opencart\System\Library\Extension\OcnThemeAiSimple\ProductTabs as TabSettings;
use Opencart\System\Library\Extension\OcnThemeAiSimple\StyleSettings;

require_once dirname(__DIR__, 3) . '/system/library/style_settings.php';
require_once dirname(__DIR__, 3) . '/system/library/product_tabs.php';

class ProductTabs extends \Opencart\System\Engine\Model {
	// The product page and download endpoint must agree on the visible translation
	// and on the document indexes within it. Never accept scope IDs from the URL.
	public function getTabs(int $productId): array {
		if ($productId < 1) return [];
		$language = (int)$this->config->get('config_language_id');
		$store = (int)$this->config->get('config_store_id');
		$productSettings = StyleSettings::product($this->config->get('theme_ai_simple_product'));
		$tabs = TabSettings::read($this->config->get('theme_ai_simple_tabs'), $productSettings);
		$result = [];
		$categories = null;
		foreach ($tabs as $tab) {
			$row = $tab['description'][$language] ?? [];
			if (empty($tab['status']) || trim($row['title'] ?? '') === '' || (trim($row['text'] ?? '') === '' && empty($row['documents']))) continue;
			if (!preg_match('/^(?:custom[1-3]|extra[a-zA-Z0-9_-]{1,48})$/D', $tab['id'] ?? '')) continue;
			if ($categories === null) {
				$rows = $this->db->query("SELECT p.manufacturer_id, pc.category_id
					FROM " . DB_PREFIX . "product p
					JOIN " . DB_PREFIX . "product_to_store ps ON ps.product_id=p.product_id AND ps.store_id=$store
					JOIN " . DB_PREFIX . "product_description pd ON pd.product_id=p.product_id AND pd.language_id=$language
					LEFT JOIN " . DB_PREFIX . "product_to_category pc ON pc.product_id=p.product_id
					WHERE p.product_id=$productId AND p.status=1 AND p.date_available<=NOW()")->rows;
				if (!$rows) return [];
				$manufacturer = (int)$rows[0]['manufacturer_id'];
				$categories = array_filter(array_map('intval', array_column($rows, 'category_id')));
			}
			$matches = match ($tab['scope']) {
				'all' => true,
				'product' => in_array($productId, $tab['ids'], true),
				'manufacturer' => $manufacturer > 0 && in_array($manufacturer, $tab['ids'], true),
				'category' => (bool)array_intersect($categories, $tab['ids']),
				default => false
			};
			if ($matches) {
				$result[] = [
					'id' => $tab['id'], 'title' => $row['title'], 'text' => $row['text'] ?? '',
					'shortcut' => !empty($tab['shortcut']), 'chart' => !empty($tab['size_chart']) ? TabSettings::chart($row['text'] ?? '') : [],
					'documents' => $row['documents'] ?? [], 'sort_order' => $tab['sort_order']
				];
			}
		}
		usort($result, static fn(array $a, array $b): int => $a['sort_order'] <=> $b['sort_order']);
		return $result;
	}
}
