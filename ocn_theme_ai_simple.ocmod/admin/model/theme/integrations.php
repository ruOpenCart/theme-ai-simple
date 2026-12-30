<?php
namespace Opencart\Admin\Model\Extension\OcnThemeAiSimple\Theme;

class Integrations extends \Opencart\System\Engine\Model {
	private const SALES = [
		'ocn_promotions' => 'promotions', 'ocn_quick_order' => 'quick-order', 'ocn_bundles' => 'bundles',
		'ocn_gifts' => 'gifts', 'ocn_price_offer' => 'price-offer', 'ocn_price_drop' => 'price-drop',
		'ocn_cart_reminder' => 'cart-reminder', 'ocn_certificates' => 'certificates', 'ocn_popup' => 'popup',
		'ocn_product_faq' => 'product-faq', 'ocn_feedback' => 'feedback', 'ocn_restock' => 'restock',
		'ocn_notifications' => 'notifications'
	];
	private const CORE = ['ocn_filters' => 'filters', 'ocn_search' => 'search', 'ocn_privacy' => 'privacy', 'ocn_seo' => 'seo'];

	private const SURFACES = [
		'ocn_promotions' => 'catalogue', 'ocn_quick_order' => 'catalogue_product',
		'ocn_bundles' => 'product_cart', 'ocn_gifts' => 'cart',
		'ocn_price_offer' => 'product_account', 'ocn_price_drop' => 'product_account',
		'ocn_cart_reminder' => 'cart_account', 'ocn_certificates' => 'account_checkout',
		'ocn_popup' => 'storefront', 'ocn_product_faq' => 'product', 'ocn_feedback' => 'product',
		'ocn_restock' => 'product', 'ocn_notifications' => 'storefront',
		'ocn_filters' => 'catalogue', 'ocn_search' => 'catalogue', 'ocn_privacy' => 'storefront'
	];

	private function placements(int $store): array {
		$sql = "SELECT p.code, p.position, l.name, m.module_id, m.name AS instance, m.setting
			FROM " . DB_PREFIX . "layout_module p
			JOIN " . DB_PREFIX . "layout l ON l.layout_id=p.layout_id
			LEFT JOIN " . DB_PREFIX . "module m ON m.module_id=IF(p.code LIKE '%.%.%', SUBSTRING_INDEX(p.code,'.',-1),0)
			WHERE p.code LIKE 'ocn_%' AND EXISTS (SELECT 1 FROM " . DB_PREFIX . "layout_route r
				WHERE r.layout_id=l.layout_id AND r.store_id=" . $store . ")
			ORDER BY l.name, p.position, p.sort_order, p.layout_module_id";
		$result = [];
		foreach ($this->db->query($sql)->rows as $row) {
			$parts = explode('.', $row['code']);
			$key = implode('.', array_slice($parts, 0, 2));
			$settings = json_decode((string)$row['setting'], true);
			$result[$key][] = [
				'layout' => $row['name'], 'position' => $row['position'], 'instance' => $row['instance'],
				'id' => (int)$row['module_id'],
				'status' => isset($settings['status']) ? (bool)$settings['status'] : null
			];
		}
		return $result;
	}

	public function inventory(int $store, string $token): array {
		$settings = [];
		foreach ($this->db->query("SELECT s.key,s.value FROM " . DB_PREFIX . "setting s
			WHERE store_id IN (0," . $store . ") AND s.key LIKE '%_status' ORDER BY store_id, setting_id")->rows as $row) {
			$settings[$row['key']] = $row['value'];
		}
		$versions = [];
		foreach ($this->db->query("SELECT code,version FROM " . DB_PREFIX . "extension_install
			WHERE code LIKE 'ocn_%' AND status=1 ORDER BY extension_install_id")->rows as $row) {
			$versions[$row['code']] = $row['version'];
		}
		$placements = $this->placements($store);
		$base = 'https://opencart.name/projects/ai-simple/modules/';
		$result = [];
		foreach ($this->db->query("SELECT extension,type,code FROM " . DB_PREFIX . "extension
			WHERE extension LIKE 'ocn_%' AND type NOT IN ('theme','language') ORDER BY extension,type,code")->rows as $row) {
			$package = $row['extension'];
			if (!preg_match('/^ocn_[a-z0-9_]+$/D', $package) ||
				!preg_match('/^[a-z0-9_]+$/D', $row['type']) || !preg_match('/^[a-z0-9_]+$/D', $row['code'])) continue;
			$route = 'extension/' . $package . '/' . $row['type'] . '/' . $row['code'];
			$key = $row['type'] . '_' . $row['code'] . '_status';
			$assigned = $placements[$package . '.' . $row['code']] ?? [];
			$enabled = in_array(true, array_column($assigned, 'status'), true);
			$slug = self::SALES[$package] ?? self::CORE[$package] ?? '';
			$manifestPath = DIR_EXTENSION . $package . '/install.json';
			$manifest = is_file($manifestPath) ? json_decode((string)file_get_contents($manifestPath), true) : null;
			$installed = is_file(DIR_EXTENSION . $package . '/admin/controller/' . $row['type'] . '/' . $row['code'] . '.php');
			$row['version'] = $versions[$package] ?? ($manifest['version'] ?? '');
			$row['name'] = $manifest['name'] ?? $package;
			$row['sales'] = isset(self::SALES[$package]);
			$row['surface'] = self::SURFACES[$package] ?? '';
			$row['guide'] = $slug ? $base . $slug : '';
			if (in_array($package, ['ocn_popup', 'ocn_product_faq'], true)) {
				$row['guide'] = 'https://opencart.name/projects/ai-simple/storefront#sales-150';
			}
			$minimum = $manifest['compatibility']['opencart_min'] ?? '';
			$row['minimum'] = is_string($minimum) ? $minimum : '';
			$row['compatible'] = $row['minimum'] !== '' ? version_compare(VERSION, $row['minimum'], '>=') : null;
			$row['state'] = !$installed ? 'missing'
				: (isset($settings[$key]) ? ($settings[$key] ? 'enabled' : 'disabled')
				: ($enabled ? 'enabled' : ($assigned ? 'assigned' : 'unknown')));
			$row['link'] = '';
			$row['placements'] = $assigned;
			if ($installed && $this->user->hasPermission('access', $route)) {
				$args = 'user_token=' . $token;
				if ($row['type'] === 'module' && !isset($settings[$key])) {
					foreach ($row['placements'] as &$placement) {
						$placement['link'] = $placement['id']
							? $this->url->link($route, $args . '&module_id=' . $placement['id']) : '';
					}
					unset($placement);
					if ($store === 0 && $this->user->hasPermission('access', 'marketplace/extension')) {
						$row['link'] = $this->url->link('marketplace/extension', $args . '&type=module');
					}
				} elseif ($store === 0) {
					$row['link'] = $this->url->link($route, $args);
				}
			}
			$result[] = $row;
		}
		return $result;
	}
}
