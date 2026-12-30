<?php
namespace Opencart\Catalog\Controller\Extension\OcnThemeAiSimple\Startup;
use Opencart\System\Library\Extension\OcnThemeAiSimple\CheckoutFields;
use Opencart\System\Library\Extension\OcnThemeAiSimple\StyleSettings;
use Opencart\System\Library\Extension\OcnThemeAiSimple\Notice;

require_once DIR_EXTENSION . 'ocn_theme_ai_simple/system/library/checkout_fields.php';
require_once DIR_EXTENSION . 'ocn_theme_ai_simple/system/library/style_settings.php';
require_once DIR_EXTENSION . 'ocn_theme_ai_simple/system/library/notice.php';
class Plain extends \Opencart\System\Engine\Controller {
	// Packages whose templates the theme replaces at <path>.twig instead of extension/<package>/<path>.twig.
	private const SHORT_OVERRIDES = ['opencart'];
	// The model and view events share the same controller for the current request.
	private array $subscriptionStatuses = [];
	private ?array $categoryFilters = null;
	private int $sidebarDepth = 0;
	private array $unavailableValues = [];
	private ?array $landingItems = null;
	private int $productTaxClass = 0;
	private array $optionPrices = [];
	private bool $listingProcessed = false;
	private array $badgeData = [];
	private ?array $badgeSettings = null;
	private ?string $shippingHint = null;

	public function index(): void {
		// These modules moved to standalone packages. Layout placements that still name the theme render nothing
		// instead of the core's error text until the package moves them to its own code.
		foreach (['wall', 'popular', 'benefits', 'collections', 'footer', 'menu_builder', 'feedback', 'quick_order'] as $code) {
			$this->event->register('controller/extension/ocn_theme_ai_simple/module/' . $code . '/before', new \Opencart\System\Engine\Action('extension/ocn_theme_ai_simple/startup/plain.extractedModule'));
		}

		if ($this->config->get('config_theme') == 'ai_simple' && $this->config->get('theme_ai_simple_status')) {
			if (!empty($this->config->get('theme_ai_simple_home')['enabled'])) {
				foreach (['content_top', 'content_bottom'] as $slot) {
					$this->event->register('controller/common/' . $slot . '/before', new \Opencart\System\Engine\Action('extension/ocn_theme_ai_simple/startup/home_builder.replace'));
				}
			}
			if ((string)$this->config->get('theme_ai_simple_seo') !== '0') {
				// Run after page extensions, including OCN SEO's body JSON-LD.
				$this->event->register('view/common/header/after', new \Opencart\System\Engine\Action('extension/ocn_theme_ai_simple/startup/seo.header'), 999);
				if ($this->config->get('config_seo_url') && !($this->config->get('other_seo_status') && $this->config->get('other_seo_router'))) {
					$this->event->register('model/localisation/language.getLanguageByCode/after', new \Opencart\System\Engine\Action('extension/ocn_theme_ai_simple/startup/seo.switchLanguage'));
				}
				foreach (['common/home', 'product/product', 'product/category', 'product/manufacturer_info', 'product/manufacturer_list', 'product/special', 'information/information', 'cms/blog', 'cms/blog_info'] as $view) {
					$this->event->register('view/' . $view . '/after', new \Opencart\System\Engine\Action('extension/ocn_theme_ai_simple/startup/seo.page'), 999);
				}
			}
			$ocn_loader_file = DIR_EXTENSION . 'ocmod/system/engine/loader.php';

			if (is_file($ocn_loader_file)) {
				require_once($ocn_loader_file);

				$ocn_loader_class = 'Opencart\System\Library\Extension\Ocmod\OcnLoader';

				if (class_exists($ocn_loader_class, false)) {
					$this->registry->set('load', new $ocn_loader_class($this->registry));
				}
			}


			$route = $this->request->get['route'] ?? '';
			if ($this->config->get('theme_ai_simple_bundles')) {
				$this->event->register('model/extension/opencart/total/sub_total.getTotal/after', new \Opencart\System\Engine\Action('extension/ocn_theme_ai_simple/startup/plain.bundleTotal'));
			}
			if ($route === 'extension/opencart/checkout/shipping.quote' && $this->config->get('shipping_free_status') && $this->config->get('shipping_free_geo_zone_id')) {
				$this->event->register('controller/' . $route . '/after', new \Opencart\System\Engine\Action('extension/ocn_theme_ai_simple/startup/plain.shippingQuoteAfter'));
			}

			if ($route === 'common/cart.remove' && !empty($this->request->post['ocn_checkout'])) {
				$this->event->register('controller/common/cart.remove/after', new \Opencart\System\Engine\Action('extension/ocn_theme_ai_simple/startup/plain.checkoutRemoveAfter'));
			}

			// The sidebar can run before common/menu. Share OCN Admin's per-request
			// totals when its batch counters are enabled, regardless of render order.
			if ($this->config->get('config_product_count') && $this->config->get('other_admin_status')
				&& $this->config->get('other_admin_counts') && is_file(DIR_EXTENSION . 'ocn_admin/catalog/model/catalog/counts.php')) {
				$prefix = 'extension/ocn_theme_ai_simple/startup/plain.';
				$this->event->register('controller/extension/opencart/module/category/before', new \Opencart\System\Engine\Action($prefix . 'sidebarStart'));
				$this->event->register('controller/extension/opencart/module/category/after', new \Opencart\System\Engine\Action($prefix . 'sidebarEnd'));
				$this->event->register('model/catalog/product.getTotalProducts/before', new \Opencart\System\Engine\Action($prefix . 'sidebarCount'), 998);
			}

			if ($route === 'account/subscription.info') {
				$this->event->register('model/account/subscription.getSubscription/after', new \Opencart\System\Engine\Action('extension/ocn_theme_ai_simple/startup/plain.subscriptionAfter'));
			}

			// SEO routing can finish after startup. Check the resolved route at model call time.
			if ($this->config->get('theme_ai_simple_catalog_filter_mode') !== 'standard') {
				foreach (['getProducts', 'getTotalProducts'] as $method) {
					$this->event->register('model/catalog/product.' . $method . '/before', new \Opencart\System\Engine\Action('extension/ocn_theme_ai_simple/startup/plain.categoryProductsBefore'));
				}
			}

			if (in_array($route, ['account/wishlist.add', 'account/wishlist.remove', 'product/compare.add'], true)) {
				$this->event->register('controller/' . $route . '/after', new \Opencart\System\Engine\Action('extension/ocn_theme_ai_simple/startup/plain.listsAfter'));
			}

			$this->event->register('model/catalog/product.getProduct/after', new \Opencart\System\Engine\Action('extension/ocn_theme_ai_simple/startup/plain.productTaxAfter'));
			$this->event->register('model/catalog/product.getOptions/after', new \Opencart\System\Engine\Action('extension/ocn_theme_ai_simple/startup/plain.optionsAfter'));
			foreach (['getProducts', 'getSpecials', 'getRelated'] as $method) {
				// Decorate the final page after OCN Filters replaces the original rows (priority 999).
				$this->event->register('model/catalog/product.' . $method . '/after', new \Opencart\System\Engine\Action('extension/ocn_theme_ai_simple/startup/plain.productListAfter'), $method === 'getProducts' ? 1000 : 0);
			}
			$this->event->register('view/*/before', new \Opencart\System\Engine\Action('extension/ocn_theme_ai_simple/startup/plain.event'));
			$this->event->register('controller/common/currency/save/before', new \Opencart\System\Engine\Action('extension/ocn_theme_ai_simple/startup/plain.currencySaveBefore'));
			$this->event->register('controller/common/currency/save/after', new \Opencart\System\Engine\Action('extension/ocn_theme_ai_simple/startup/plain.currencySaveAfter'));
			$this->event->register('controller/common/language/save/before', new \Opencart\System\Engine\Action('extension/ocn_theme_ai_simple/startup/plain.currencySaveBefore'));
			$this->event->register('controller/common/language/save/after', new \Opencart\System\Engine\Action('extension/ocn_theme_ai_simple/startup/plain.currencySaveAfter'));
		}
	}

	public function extractedModule(string &$route): void {
		$route = 'extension/ocn_theme_ai_simple/startup/plain.extractedOutput';
	}

	public function extractedOutput(): string {
		return '';
	}

	public function bundleTotal(string &$route, array &$args, mixed &$output): void {
		$this->load->model('extension/ocn_theme_ai_simple/total/ocn_bundle');
		($this->model_extension_ocn_theme_ai_simple_total_ocn_bundle->getTotal)($args[0], $args[1], $args[2]);
	}

	public function sidebarStart(): void {
		$this->sidebarDepth++;
	}

	public function sidebarEnd(): void {
		$this->sidebarDepth = max(0, $this->sidebarDepth - 1);
	}

	public function sidebarCount(string &$route, array &$args): void {
		$data = $args[0] ?? null;

		if ($this->sidebarDepth && $route === 'catalog/product.getTotalProducts' && count($args) === 1
			&& is_array($data) && count($data) === 2 && ($data['filter_sub_category'] ?? false) === true
			&& isset($data['filter_category_id']) && is_scalar($data['filter_category_id'])
			&& ctype_digit((string)$data['filter_category_id']) && (int)$data['filter_category_id'] > 0) {
			$route = 'extension/ocn_admin/catalog/counts.getTotalProducts';
		}
	}

	public function categoryProductsBefore(string &$route, array &$args): void {
		$data = $args[0] ?? [];
		if (empty($data['filter_filter']) || empty($data['filter_category_id']) || !empty($data['filter_sub_category'])
			|| ($this->request->get['route'] ?? '') !== 'product/category'
			|| !in_array($route, ['catalog/product.getProducts', 'catalog/product.getTotalProducts'], true)) {
			return;
		}

		// Leave searches, other categories and third-party filter arguments to their own models.
		$path = explode('_', (string)($this->request->get['path'] ?? ''));
		if ((int)end($path) !== (int)$data['filter_category_id']
			|| array_diff_key($data, array_flip(['filter_category_id', 'filter_sub_category', 'filter_filter', 'sort', 'order', 'start', 'limit']))) {
			return;
		}

		$route = 'extension/ocn_theme_ai_simple/catalog/category_filter.' . substr($route, strlen('catalog/product.'));
	}

	private function productLists(): array {
		$wishlist = [];

		if ($this->customer->isLogged()) {
			$this->load->model('account/wishlist');
			$wishlist = array_column($this->model_account_wishlist->getWishlist($this->customer->getId()), 'product_id');
		}

		// Compare keeps the four most recent products and can have gaps after removal.
		$compare = array_slice($this->session->data['compare'] ?? [], -4);

		return [
			'wishlist' => array_map('intval', $wishlist),
			'compare'  => array_map('intval', $compare)
		];
	}

	private function compareCategories(array $products): array {
		$ids = array_unique(array_map('intval', array_column($products, 'product_id')));

		if (!$ids) {
			return [];
		}

		$store_id = (int)$this->config->get('config_store_id');
		$language_id = (int)$this->config->get('config_language_id');

		// category_path includes both the assigned category and its ancestors.
		$query = $this->db->query("SELECT p2c.product_id, c.category_id, cd.name
			FROM `" . DB_PREFIX . "product_to_category` p2c
			JOIN `" . DB_PREFIX . "category` assigned ON assigned.category_id = p2c.category_id AND assigned.status = 1
			JOIN `" . DB_PREFIX . "category_to_store` source_store ON source_store.category_id = assigned.category_id AND source_store.store_id = " . $store_id . "
			JOIN `" . DB_PREFIX . "category_path` cp ON cp.category_id = assigned.category_id
			JOIN `" . DB_PREFIX . "category` c ON c.category_id = cp.path_id AND c.status = 1
			JOIN `" . DB_PREFIX . "category_to_store` c2s ON c2s.category_id = c.category_id AND c2s.store_id = " . $store_id . "
			JOIN `" . DB_PREFIX . "category_description` cd ON cd.category_id = c.category_id AND cd.language_id = " . $language_id . "
			WHERE p2c.product_id IN (" . implode(',', $ids) . ")
			ORDER BY cp.level, c.sort_order, cd.name, c.category_id");

		$categories = [];

		foreach ($query->rows as $row) {
			$id = (int)$row['category_id'];
			$categories[$id]['category_id'] = $id;
			$categories[$id]['name'] = $row['name'];
			$categories[$id]['product_ids'][] = (int)$row['product_id'];
		}

		// Preserve the order of the comparison and count each product only once per tab.
		foreach ($categories as $id => $category) {
			$categories[$id]['product_ids'] = array_values(array_intersect($ids, $category['product_ids']));
		}

		return array_values($categories);
	}

	private function shippingHint(): string {
		if ($this->shippingHint !== null) return $this->shippingHint;
		$this->shippingHint = '';
		// The shipping model loads heading_title and text_description into
		// the global language. Isolate those strings from the calling page.
		$language = $this->language;
		$this->language = clone $language;
		try {
			$this->load->model('extension/ocn_theme_ai_simple/catalog/free_shipping');
			$hint = $this->model_extension_ocn_theme_ai_simple_catalog_free_shipping->getIndicator();
			if ($hint) {
				$this->load->language('extension/ocn_theme_ai_simple/theme/phone');
				$this->shippingHint = $this->load->view('extension/ocn_theme_ai_simple/component/free_shipping', $hint);
			}
		} finally {
			$this->language = $language;
		}
		return $this->shippingHint;
	}

	// The cart calculator saves its address even if the buyer closes
	// the method picker without selecting a quote.
	public function shippingQuoteAfter(string &$route, array &$args, mixed &$output): void {
		$json = json_decode($this->response->getOutput(), true);
		if (is_array($json) && (isset($json['shipping_methods']) || isset($json['error']['warning']))) {
			$json['ocn_shipping_hint'] = $this->shippingHint();
			$this->response->setOutput(json_encode($json));
		}
	}

	public function checkoutRemoveAfter(string &$route, array &$args, mixed &$output): void {
		$json = json_decode($this->response->getOutput(), true);

		// Match checkout/confirm before the next cart and totals requests initialise taxes.
		if (isset($json['success']) && !$this->cart->hasShipping()) {
			unset($this->session->data['shipping_address']);
		}
	}

	public function listsAfter(string &$route, array &$args, mixed &$output): void {
		$json = json_decode($this->response->getOutput(), true);

		if (!is_array($json) || isset($json['redirect'])) {
			return;
		}

		// Core also saves logged-in additions in the session and replays them on login.
		if ($route === 'account/wishlist.remove' && isset($json['success']) && $this->customer->isLogged() && !empty($this->session->data['wishlist'])) {
			$product_id = (int)($this->request->get['product_id'] ?? 0);
			$this->session->data['wishlist'] = $product_id
				? array_values(array_diff($this->session->data['wishlist'], [$product_id]))
				: [];
		}

		$json['ocn_lists'] = $this->productLists();
		$this->response->setOutput(json_encode($json));
	}

	public function currencySaveBefore(string &$route, array &$args): void {
		$redirect = $this->request->post['redirect'] ?? '';

		if (!is_string($redirect) || $redirect === '') {
			return;
		}

		$this->request->post['redirect'] = $this->storeUrl(html_entity_decode($redirect, ENT_QUOTES, 'UTF-8'));
	}

	public function currencySaveAfter(string &$route, array &$args, mixed &$output): void {
		$requestedWith = $this->request->server['HTTP_X_REQUESTED_WITH'] ?? '';

		if (is_string($requestedWith) && strcasecmp($requestedWith, 'XMLHttpRequest') === 0) {
			return;
		}

		$json = json_decode($this->response->getOutput(), true);

		if (!is_array($json) || empty($json['redirect']) || !is_string($json['redirect'])) {
			return;
		}

		$this->response->redirect($json['redirect']);
	}

	public function subscriptionAfter(string &$route, array &$args, mixed &$output): void {
		if ($output && $this->customer->isLogged() && (int)$output['customer_id'] === (int)$this->customer->getId() && (int)$output['store_id'] === (int)$this->config->get('config_store_id')) {
			$this->subscriptionStatuses[(int)$output['subscription_id']] = (int)$output['subscription_status_id'];
		}
	}

	// The core sidebar loads children only for the active branch. Fetch the
	// remaining branches together, including counts only when enabled.
	private function categoryBranches(array &$args): void {
		$parents = [];
		foreach ($args['categories'] as $index => $category) {
			if (empty($category['children']) && $category['category_id'] != $args['category_id']) {
				$parents[(int)$category['category_id']] = $index;
			}
		}
		if (!$parents) {
			return;
		}

		$store = (int)$this->config->get('config_store_id');
		$lang = (int)$this->config->get('config_language_id');
		$count = $this->config->get('config_product_count');
		$sql = "SELECT c.parent_id, c.category_id, cd.name";
		if ($count) {
			// Start with the current branch. MySQL can otherwise scan every product
			// for each child, even when no product belongs to that category.
			$sql .= ", (SELECT STRAIGHT_JOIN COUNT(DISTINCT p.product_id)
				FROM `" . DB_PREFIX . "category_path` cp
				JOIN `" . DB_PREFIX . "category_to_store` cs ON cs.category_id = cp.category_id AND cs.store_id = " . $store . "
				JOIN `" . DB_PREFIX . "product_to_category` pc ON pc.category_id = cp.category_id
				JOIN `" . DB_PREFIX . "product_to_store` ps ON ps.product_id = pc.product_id AND ps.store_id = " . $store . "
				JOIN `" . DB_PREFIX . "product` p ON p.product_id = ps.product_id AND p.status = 1 AND p.date_available <= NOW()
				JOIN `" . DB_PREFIX . "product_description` pd ON pd.product_id = p.product_id AND pd.language_id = " . $lang . "
				WHERE cp.path_id = c.category_id) AS total";
		}
		$sql .= " FROM `" . DB_PREFIX . "category` c
			JOIN `" . DB_PREFIX . "category_description` cd ON cd.category_id = c.category_id AND cd.language_id = " . $lang . "
			JOIN `" . DB_PREFIX . "category_to_store` s ON s.category_id = c.category_id AND s.store_id = " . $store . "
			WHERE c.status = 1 AND c.parent_id IN (" . implode(',', array_keys($parents)) . ")
			ORDER BY c.sort_order, LCASE(cd.name)";

		foreach ($this->db->query($sql)->rows as $child) {
			$path = $child['parent_id'] . '_' . $child['category_id'];
			$args['categories'][$parents[$child['parent_id']]]['children'][] = [
				'category_id' => $child['category_id'],
				'name' => $child['name'] . ($count ? ' (' . $child['total'] . ')' : ''),
				'href' => $this->url->link('product/category', 'language=' . $this->config->get('config_language') . '&path=' . $path)
			];
		}
	}

	private function categoryFilterLinks(array $params, string $filter): array {
		$ids = array_unique(array_filter(array_map('intval', explode(',', $filter)), static fn(int $id): bool => $id > 0));
		if (!$ids) {
			return [];
		}

		// Reuse the stock module's translated labels when the layout includes it.
		$groups = $this->categoryFilters;
		$counts = $groups !== null && $this->config->get('config_product_count');
		if ($groups === null) {
			$path = explode('_', (string)($params['path'] ?? ''));
			$this->load->model('catalog/category');
			$groups = $this->model_catalog_category->getFilters((int)end($path));
		}

		$links = [];
		foreach ($groups as $group) {
			foreach ($group['filter'] as $item) {
				$id = (int)$item['filter_id'];
				if (!in_array($id, $ids, true)) {
					continue;
				}

				$rest = array_diff($ids, [$id]);
				$links[] = [
					'id'    => $id,
					'group' => $group['name'],
					'name'  => $counts ? preg_replace('/ \(\d+\)$/D', '', $item['name']) : $item['name'],
					'href'  => $this->url->link('product/category', $params + ($rest ? ['filter' => implode(',', $rest)] : []))
				];
			}
		}

		return $links;
	}

	// Remember the numeric prices before product/thumb replaces them with formatted strings.
	private function rememberBadges(array $row): void {
		if (empty($row['product_id'])) return;
		$id = (int)$row['product_id'];
		$settings = $this->badgeSettings ??= StyleSettings::product($this->config->get('theme_ai_simple_product'));
		$badges = [];
		$price = (float)($row['price'] ?? 0);
		$special = (float)($row['special'] ?? 0);
		if ($settings['sale'] && $special > 0 && $special < $price
			&& (!$this->config->get('config_customer_price') || $this->customer->isLogged())) {
			$class = (int)($row['tax_class_id'] ?? 0);
			$tax = (bool)$this->config->get('config_tax');
			$base = $this->tax->calculate($price, $class, $tax);
			$offer = $this->tax->calculate($special, $class, $tax);
			$percent = $base > 0 ? round(100 * ($base - $offer) / $base) : 0;
			if ($percent > 0 && $percent < 100) $badges['sale'] = '−' . $percent . '%';
		}

		$added = strtotime($row['date_added'] ?? '');
		if ($settings['new'] && $added && $added <= time() && $added > strtotime('-' . $settings['days'] . ' days')) {
			$badges['new'] = true;
		}
		if ($settings['rated'] && $this->config->get('config_review_status') && ($row['rating'] ?? 0) >= 4 && ($row['reviews'] ?? 0) > 0) {
			$badges['rated'] = true;
		}
		$this->badgeData[$id] = $badges;
	}

	public function productListAfter(string &$route, array &$args, mixed &$output): void {
		// An empty state marks the module's internal batches, not visible cards.
		if ($route === 'catalog/product.getProducts' && $this->config->get('ocf_listing') === []) return;
		if (!is_array($output) || !$output) return;
		if ($route === 'catalog/product.getSpecials') {
			$this->load->model('extension/ocn_theme_ai_simple/catalog/quote');
			foreach ($this->model_extension_ocn_theme_ai_simple_catalog_quote->getSpecialPrices($output) as $index => $price) {
				$output[$index]['special'] = $price;
			}
		}
		foreach ($output as $row) $this->rememberBadges($row);
		if ($this->listingProcessed || !isset($args[0]['start'], $args[0]['limit'])) return;
		$listing = match ($this->request->get['route'] ?? '') {
			'product/category' => isset($args[0]['filter_filter']),
			'product/search' => isset($args[0]['filter_description']),
			'product/manufacturer.info' => isset($args[0]['filter_manufacturer_id']),
			'product/special' => $route === 'catalog/product.getSpecials',
			default => false
		};
		if (!$listing) return;
		// Core renders the listing before layout modules and passes each row to product/thumb.
		$this->listingProcessed = true;
		$this->cardDetails($output);
		$this->load->model('extension/ocn_theme_ai_simple/catalog/quote');
		$ids = $this->model_extension_ocn_theme_ai_simple_catalog_quote->getConfigurableIds(array_column($output, 'product_id'));
		$flags = array_fill_keys($ids, true);
		$this->load->language('extension/ocn_theme_ai_simple/theme/phone');
		foreach ($output as &$product) {
			$product['ocn_quick_enabled'] = true;
			$product['ocn_has_options'] = isset($flags[$product['product_id']]);
			$product['text_ocn_quick'] = $this->language->get('text_ocn_quick');
			$product['text_ocn_choose'] = $this->language->get('text_ocn_choose');
		}
		unset($product);
	}


	// Enrich just the visible page. Never query options or attributes per thumbnail.
	private function cardDetails(array &$products): void {
		$view = $this->config->get('theme_ai_simple_card_view');
		if (!in_array($view, ['gallery','specs','compact','showcase'], true)) return;
		$ids = implode(',', array_unique(array_map('intval', array_column($products, 'product_id'))));
		if (!$ids) return;
		$lang = (int)$this->config->get('config_language_id');
		$features = $samples = $gallery = [];
		if ($view === 'compact') {
			foreach ($products as &$item) $item['ocn_card_view'] = $view;
			unset($item);
			return;
		}
		if ($view === 'specs') {
			$stockGroup = (int)($this->config->get('theme_ai_simple_buy_info')['group'] ?? 0);
			$sql = "SELECT pa.product_id, ad.name, pa.text FROM " . DB_PREFIX . "product_attribute pa
				JOIN " . DB_PREFIX . "attribute_description ad ON ad.attribute_id=pa.attribute_id AND ad.language_id=pa.language_id
				JOIN " . DB_PREFIX . "attribute a ON a.attribute_id=pa.attribute_id
				WHERE pa.language_id=$lang AND pa.product_id IN ($ids) AND a.attribute_group_id<>$stockGroup AND pa.text<>'' ORDER BY a.sort_order, a.attribute_id";
			foreach ($this->db->query($sql)->rows as $row) {
				$id = $row['product_id'];
				if (count($features[$id] ?? []) >= 3) continue;
				$text = trim(strip_tags(html_entity_decode($row['text'], ENT_QUOTES, 'UTF-8')));
				if ($text !== '') $features[$id][] = ['name'=>html_entity_decode($row['name'], ENT_QUOTES, 'UTF-8'), 'value'=>mb_strimwidth($text, 0, 64, '…')];
			}
		}
		$sql = "SELECT pv.product_id, vd.name, ov.image FROM " . DB_PREFIX . "product_option_value pv
			JOIN " . DB_PREFIX . "option_description od ON od.option_id=pv.option_id AND od.language_id=$lang
			JOIN " . DB_PREFIX . "option_value ov ON ov.option_value_id=pv.option_value_id AND ov.option_id=pv.option_id
			JOIN " . DB_PREFIX . "option_value_description vd ON vd.option_value_id=ov.option_value_id AND vd.language_id=$lang
			WHERE pv.product_id IN ($ids) AND (pv.subtract=0 OR pv.quantity>0) AND ov.image<>''
			AND LOWER(TRIM(od.name)) IN ('цвет','цвет товара','расцветка','color','colour') ORDER BY ov.sort_order, ov.option_value_id";
		$this->load->model('tool/image');
		foreach ($this->db->query($sql)->rows as $row) {
			$id = $row['product_id'];
			if (count($samples[$id] ?? []) >= 5 || !is_file(DIR_IMAGE . $row['image'])) continue;
			$photo = $this->model_tool_image->resize($row['image'], 360, 360);
			if ($photo) $samples[$id][] = ['icon'=>$this->model_tool_image->resize($row['image'], 60, 60), 'name'=>html_entity_decode($row['name'], ENT_QUOTES, 'UTF-8'), 'photo'=>$photo];
		}
		if (in_array($view, ['gallery','showcase'], true)) {
			$sql = "SELECT product_id, image FROM " . DB_PREFIX . "product_image
				WHERE product_id IN ($ids) AND image<>'' ORDER BY sort_order, product_image_id";
			foreach ($this->db->query($sql)->rows as $row) {
				$id = $row['product_id'];
				// Dedicated colour photos take precedence over the secondary gallery.
				if (!empty($samples[$id]) || count($gallery[$id] ?? []) >= 3 || !is_file(DIR_IMAGE . $row['image'])) continue;
				$photo = $this->model_tool_image->resize($row['image'], 360, 360);
				if ($photo) $gallery[$id][] = ['icon'=>$this->model_tool_image->resize($row['image'], 60, 60), 'photo'=>$photo];
			}
			$samples += $gallery;
		}
		foreach ($products as &$item) {
			$item['ocn_card_view'] = $view;
			$item['ocn_photo_label'] = str_starts_with((string)$this->config->get('config_language'), 'ru') ? 'Фото' : 'Photo';
			$item['ocn_features'] = $features[$item['product_id']] ?? [];
			$item['ocn_samples'] = $samples[$item['product_id']] ?? [];
		}
		unset($item);
	}

	public function productTaxAfter(string &$route, array &$args, mixed &$output): void {
		if (!empty($output['product_id']) && (int)$output['product_id'] === (int)($this->request->get['product_id'] ?? 0)) {
			$this->config->set('ai_simple_seo_product', $output);
		}
		if (is_array($output)) $this->rememberBadges($output);
		if (($this->request->get['route'] ?? '') === 'product/product' && $this->config->get('config_tax')
			&& (int)($output['product_id'] ?? 0) === (int)($this->request->get['product_id'] ?? 0)) {
			$this->productTaxClass = (int)($output['tax_class_id'] ?? 0);
		}
	}

	// Capture the values before the stock product controller filters and formats them.
	public function optionsAfter(string &$route, array &$args, mixed &$output): void {
		if (($this->request->get['route'] ?? '') !== 'product/product' || !is_array($output)) return;

		// Fixed tax is already included in the product price, once per unit.
		$fixed = $this->productTaxClass ? $this->tax->calculate(0, $this->productTaxClass) : 0;
		foreach ($output as $group) {
			if (!in_array($group['type'], ['radio', 'select', 'checkbox'], true)) continue;
			$id = (int)$group['product_option_id'];
			$this->unavailableValues[$id] = [];
			foreach (array_values($group['product_option_value']) as $index => $value) {
				if ($value['subtract'] && $value['quantity'] <= 0) {
					$this->unavailableValues[$id][$index] = [
						'product_option_value_id' => (int)$value['product_option_value_id'],
						'name' => $value['name'],
						'image' => '',
						'price' => false,
						'disabled' => true
					];
				} elseif ($fixed && (float)$value['price']) {
					$amount = $this->tax->calculate((float)$value['price'], $this->productTaxClass) - $fixed;
					$this->optionPrices[$value['product_option_value_id']] = $this->currency->format($amount, $this->session->data['currency']);
				}
			}
		}
	}

	public function event(string &$route, array &$args, mixed &$output): void {
		$page = match ($route) {
			'product/category', 'extension/ocn_theme_ai_simple/product/category' => 'category',
			'product/manufacturer_info', 'extension/ocn_theme_ai_simple/product/manufacturer_info' => 'manufacturer',
			'information/information', 'extension/ocn_theme_ai_simple/information/information' => 'information',
			default => null
		};
		$layout = null;
		if ($page) {
			$path = explode('_', (string)($this->request->get['path'] ?? ''));
			$id = match ($page) {
				'category' => (int)end($path),
				'manufacturer' => (int)($this->request->get['manufacturer_id'] ?? 0),
				default => 0
			};
			$layout = $this->config->get('theme_ai_simple_scopes')[$page][$id] ?? $this->config->get('theme_ai_simple_pages')[$page] ?? null;
		}
		if (!empty($layout['enabled'])) {
			require_once DIR_EXTENSION . 'ocn_theme_ai_simple/system/library/home_layout.php';
			$args['ocn_page'] = \Opencart\System\Library\Extension\OcnThemeAiSimple\HomeLayout::page($page, $layout);
		}

		$view = str_replace('extension/ocn_theme_ai_simple/', '', $route);
		if (in_array($view, ['account/account','account/order_info','account/order_list','account/address_list','common/cart'], true)) {
			$this->load->model('extension/ocn_theme_ai_simple/catalog/account_tools');
			$args['ocn_tools'] = $this->model_extension_ocn_theme_ai_simple_catalog_account_tools->prepare($view, $args);
		}
		if ($page === 'information') $this->landing($args);
		if ($view === 'product/thumb' && $this->landingItems !== null && !empty($args['href'])) {
			$this->landingItems[(int)$args['product_id']] = ['name' => $args['name'], 'href' => $args['href']];
		}
		if (in_array($view, ['product/product', 'account/account'], true)) {
			$args['ocn_sales'] = '';
		}
		if ($view === 'account/account' && $this->customer->isLogged()) {
			$this->load->model('extension/ocn_theme_ai_simple/account/desk');
			$args['desk'] = $this->model_extension_ocn_theme_ai_simple_account_desk->overview();
		}
		if ($view === 'account/account' && !empty($args['reward']) && $this->customer->isLogged()) {
			$this->load->model('account/reward');
			$args['ocn_points'] = $this->model_account_reward->getRewardTotal((int)$this->customer->getId());
		}
		if ($view === 'product/product') {
			$design = $this->config->get('theme_ai_simple_product_design');
			$args['ocn_product_design'] = in_array($design, ['studio','technical','showroom'], true) ? $design : 'classic';
			$args['ocn_gallery_layout'] = $this->config->get('theme_ai_simple_gallery_layout') ?: 'standard';
			require_once DIR_EXTENSION . 'ocn_theme_ai_simple/system/library/product_media.php';
			$video = $this->config->get('theme_ai_simple_product_video')[(int)($args['product_id'] ?? 0)] ?? [];
			$args['ocn_product_video'] = \Opencart\System\Library\Extension\OcnThemeAiSimple\ProductMedia::available($video['video'] ?? null);
			if ($args['ocn_product_video']) {
				$args['ocn_product_captions'] = \Opencart\System\Library\Extension\OcnThemeAiSimple\ProductMedia::available($video['captions'] ?? null, true);
			}
		}
		if ($view === 'product/thumb' || $view === 'product/product') {
			require_once DIR_EXTENSION . 'ocn_theme_ai_simple/system/library/product_images.php';
			\Opencart\System\Library\Extension\OcnThemeAiSimple\ProductImages::prepare($view, $args, $this->registry);
		}
		if ($view === 'product/review_list') {
			$this->config->set('ai_simple_seo_reviews', $args['reviews'] ?? []);
		}
		if (in_array($view, ['checkout/checkout', 'checkout/confirm', 'checkout/cart_list'], true)) {
			$args['ocn_checkout_fields'] = CheckoutFields::normalize($this->config->get('theme_ai_simple_checkout'));
			$args['ocn_checkout_ru'] = str_starts_with($this->config->get('config_language'), 'ru');
			$args['basket_layout'] = $args['ocn_checkout_fields']['layout'];
		}
		if ($view === 'checkout/cart_list') {
			$this->load->model('extension/ocn_theme_ai_simple/checkout/basket');
			$args['basket'] = $this->model_extension_ocn_theme_ai_simple_checkout_basket->snapshot();
			$args['basket_ru'] = str_starts_with($this->config->get('config_language'), 'ru');
			$args['basket_guest'] = !$this->customer->isLogged();
			$args['basket_store'] = (int)$this->config->get('config_store_id');
			$args['basket_token'] = $this->session->data['ai_basket'] ??= bin2hex(random_bytes(24));
			$args['basket_share'] = $this->url->link('checkout/cart', 'language=' . $this->config->get('config_language'));
			$args['basket_url'] = $this->url->link('extension/ocn_theme_ai_simple/checkout/basket', 'language=' . $this->config->get('config_language'));
			if ($this->cart->hasShipping()) {
				$this->load->model('localisation/country');
				$args['countries'] = $this->model_localisation_country->getCountries();
				$args['basket_country'] = $this->config->get('config_country_id');
			}
		}
		if (in_array($view, ['checkout/register', 'checkout/shipping_address', 'checkout/payment_address', 'checkout/payment_method'], true)) {
			$args['ocn_checkout_fields'] = CheckoutFields::normalize($this->config->get('theme_ai_simple_checkout'));
		}

		if (($view === 'common/cart' || $view === 'checkout/cart_list') && !empty($args['products']) && $this->config->get('shipping_free_status')) {
			$args['ocn_shipping_hint'] = $this->shippingHint();
		}
		if (($view === 'product/product' || $view === 'product/quick') && !empty($args['product_id'])
			&& $this->config->get('theme_ai_simple_variants')) {
			$this->load->model('extension/ocn_theme_ai_simple/catalog/linked_variants');
			$args['ocn_variants'] = $this->model_extension_ocn_theme_ai_simple_catalog_linked_variants->getChoices((int)$args['product_id']);
			if ($args['ocn_variants']) {
				$this->load->language('extension/ocn_theme_ai_simple/theme/phone');
				foreach ($this->language->all() as $key => $value) {
					if (str_starts_with($key, 'text_ocn_variant_')) $args[$key] = $value;
				}
			}
		}
		if (in_array($route, ['product/thumb', 'product/product', 'extension/ocn_theme_ai_simple/product/thumb',
			'extension/ocn_theme_ai_simple/product/product', 'extension/ocn_theme_ai_simple/product/quick'], true)) {
			$badges = $this->badgeData[(int)($args['product_id'] ?? 0)] ?? [];
			if (empty($args['price']) || empty($args['special'])) unset($badges['sale']);
			// Rank after price visibility checks so a hidden discount never takes a slot.
			if ($badges) {
				$badges = StyleSettings::orderedBadges($badges, $this->badgeSettings['badge_order'], str_ends_with($route, 'product/thumb'));
			}
			$args['ocn_badges'] = $badges;
			if ($badges || str_ends_with($route, 'product/product')) {
				$this->load->language('extension/ocn_theme_ai_simple/theme/phone');
				foreach (['text_ocn_badge_new', 'text_ocn_badge_rated', 'text_ocn_choose', 'text_ocn_spec_find', 'text_ocn_no_match', 'text_ocn_guide_close', 'text_ocn_specs_all', 'text_ocn_product_video', 'text_ocn_product_captions', 'text_ocn_review_photos', 'text_ocn_spec_group', 'text_ocn_spec_groups'] as $key) {
					$args[$key] = $this->language->get($key);
				}
			}
		}
		if (in_array($route, ['product/thumb', 'extension/ocn_theme_ai_simple/product/thumb'], true)) {
			$args['ocn_quick_enabled'] ??= false;
			$args['ocn_card'] = StyleSettings::cardParts($this->config->get('theme_ai_simple_card'));
			$args['ocn_has_options'] ??= false;
		}
		if (in_array($route, ['product/product', 'extension/ocn_theme_ai_simple/product/product'], true)) {
			// Only rendered product pages enter the current store's session history.
			$id = (int)($args['product_id'] ?? 0);
			$args['ocn_quote_url'] = '';
			if ($id && !empty($args['price']) && (!$this->config->get('config_customer_price') || $this->customer->isLogged())) {
				$args['ocn_quote_url'] = $this->url->link('extension/ocn_theme_ai_simple/product/quote', [
					'language' => $this->config->get('config_language'),
					'product_id' => $id
				]);
			}
			$delivery = $args['ocn_delivery_time'] ?? $args['delivery_time'] ?? '';
			$args['ocn_delivery_time'] = is_string($delivery) ? trim($delivery) : '';
			$productSettings = StyleSettings::product($this->config->get('theme_ai_simple_product'));
			$args['ocn_sticky_purchase'] = (bool)$productSettings['sticky'];
			$args['ocn_sticky_purchase_desktop'] = (bool)$productSettings['sticky_desktop'];
			$args['ocn_product_layout'] = $productSettings['layout'];
			$args['ocn_product_nav_sticky'] = (bool)$productSettings['nav_sticky'];
			$args['ocn_product_progress'] = (bool)$productSettings['progress'];
			$args['ocn_product_progress_color'] = $productSettings['progress_color'];
			$info = $this->config->get('theme_ai_simple_buy_info') ?? [];
			$args['ocn_terms'] = $info['description'][(int)$this->config->get('config_language_id')] ?? [];
			$stockGroup = (int)($info['group'] ?? 0);
			if ($stockGroup && !empty($args['attribute_groups'])) {
				require_once DIR_EXTENSION . 'ocn_theme_ai_simple/system/library/warehouse_stock.php';
				$current = $this->config->get('ai_simple_seo_product');
				$stock = (int)($current['product_id'] ?? 0) === $id ? (int)($current['quantity'] ?? -1) : -1;
				$args['ocn_warehouses'] = \Opencart\System\Library\Extension\OcnThemeAiSimple\WarehouseStock::extract(
					$args['attribute_groups'], $stockGroup, $stock, (bool)$this->config->get('config_stock_display')
				);
			}
			if (!empty($info['offers']) && !empty($args['price']) && (int)($this->config->get('ai_simple_seo_product')['quantity'] ?? 0) > 0) {
				$this->load->model('extension/ocn_theme_ai_simple/catalog/buy_info');
				$args['ocn_deals'] = $this->model_extension_ocn_theme_ai_simple_catalog_buy_info->offers($id);
			}
			$args['ocn_product_tabs'] = [];
			$standard = [
				'description' => trim((string)($args['description'] ?? '')) !== '' || !empty($args['tags']) ? 'tab_description' : '',
				'specification' => !empty($args['attribute_groups']) ? 'tab_attribute' : '',
				'review' => !empty($args['review_status']) ? 'tab_review' : ''
			];
			foreach ($standard as $tab_id => $label) {
				$tab = $productSettings['tabs'][$tab_id];
				if (!$label || !$tab['status']) continue;
				$title = $args[$label] ?? $this->language->get($label);
				$args['ocn_product_tabs'][] = [
					'id' => $tab_id,
					'title' => html_entity_decode($title, ENT_QUOTES, 'UTF-8'),
					'sort_order' => $tab['sort_order']
				];
			}
			$this->load->model('extension/ocn_theme_ai_simple/catalog/product_tabs');
			foreach ($this->model_extension_ocn_theme_ai_simple_catalog_product_tabs->getTabs($id) as $tab) {
				$documents = [];
				foreach ($tab['documents'] as $index => $document) {
					$file = $document['file'];
					if ($file !== '') {
						$href = html_entity_decode($this->url->link('extension/ocn_theme_ai_simple/product/document', [
							'language' => $this->config->get('config_language'), 'product_id' => $id,
							'tab_id' => $tab['id'], 'document' => $index,
							'revision' => substr(hash('sha256', $file), 0, 16)
						]), ENT_QUOTES, 'UTF-8');
					} else {
						$href = $document['url'];
						if (!preg_match('~^https?://~i', $href) || !filter_var($href, FILTER_VALIDATE_URL)) continue;
					}
					$documents[] = ['label' => $document['label'], 'href' => $href, 'external' => $file === ''];
				}
				$tab['documents'] = $documents;
				$args['ocn_product_tabs'][] = $tab;
			}
			usort($args['ocn_product_tabs'], static fn(array $a, array $b): int => $a['sort_order'] <=> $b['sort_order']);
			$args['text_ocn_document_download'] = $this->language->get('text_ocn_document_download');
			$args['text_ocn_document_external'] = $this->language->get('text_ocn_document_external');
			foreach ($args['options'] ?? [] as $key => $group) {
				$values = $group['product_option_value'] ?? [];
				foreach ($values as $index => $value) {
					$value_id = $value['product_option_value_id'];
					if (!empty($value['price']) && isset($this->optionPrices[$value_id])) {
						$values[$index]['price'] = $this->optionPrices[$value_id];
					}
				}
				$present = array_column($values, 'product_option_value_id');
				foreach ($this->unavailableValues[$group['product_option_id']] ?? [] as $index => $missing) {
					if (!in_array($missing['product_option_value_id'], $present)) {
						array_splice($values, $index, 0, [$missing]);
					}
				}
				$args['options'][$key]['product_option_value'] = $values;
			}
			if ($id && $this->config->get('theme_ai_simple_bundles')) {
				$this->load->model('extension/ocn_theme_ai_simple/catalog/bundle');
				$args['ocn_bundle'] = $this->model_extension_ocn_theme_ai_simple_catalog_bundle->getBundle($id);
				if ($args['ocn_bundle']) {
					$args['ocn_bundle']['href'] = $this->url->link('product/product', ['product_id' => $id, 'language' => $this->config->get('config_language')]) . '#bundle';
					$this->load->language('extension/ocn_theme_ai_simple/theme/phone');
					foreach ($this->language->all() as $key => $value) {
						if (str_contains($key, '_ocn_bundle_')) $args[$key] = $value;
					}
				}
			}
		}
		// OpenCart's default text_home is just a Font Awesome icon.
		$home = $args['breadcrumbs'][0]['text'] ?? '';
		if (is_string($home) && preg_match('/\bfa-(?:home|house)\b/', $home) && trim(strip_tags($home)) === '') {
			$this->load->language('extension/ocn_theme_ai_simple/theme/phone');
			$label = htmlspecialchars($this->language->get('text_ocn_home'), ENT_QUOTES, 'UTF-8');
			$args['breadcrumbs'][0]['text'] = '<span aria-hidden="true">' . $home . '</span><span class="visually-hidden">' . $label . '</span>';
		}

		if (in_array($route, ['checkout/confirm', 'extension/ocn_theme_ai_simple/checkout/confirm'], true)) {
			$args['ocn_shipping_required'] = $this->cart->hasShipping();
		}
		if ($route === 'extension/ocn_privacy/other/consent') {
			$route = 'extension/ocn_theme_ai_simple/component/consent';
			return;
		}
		if (in_array($route, ['extension/opencart/module/category', 'extension/ocn_theme_ai_simple/module/category'], true)) {
			$this->categoryBranches($args);
		}
		if (in_array($route, ['common/search', 'extension/ocn_theme_ai_simple/common/search'], true)
			&& $this->config->get('theme_ai_simple_header_layout') === 'wide') {
			$this->load->model('catalog/category');
			$categories = array_column($this->model_catalog_category->getCategories(0), 'name', 'category_id');

			if ($categories) {
				$this->load->language('extension/ocn_theme_ai_simple/theme/phone');
				$selected = (int)($this->request->get['category_id'] ?? 0);
				$args['search_scope'] = [
					'language' => $this->config->get('config_language'),
					'categories' => array_map(static fn(string $name): string => html_entity_decode($name, ENT_QUOTES, 'UTF-8'), $categories),
					'selected' => isset($categories[$selected]) ? $selected : 0,
					'label' => $this->language->get('text_ocn_search_scope'),
					'all' => $this->language->get('text_ocn_search_all'),
					'clear' => $this->language->get('text_ocn_search_clear')
				];
			}
		}

		if (in_array($route, ['common/search', 'extension/ocn_theme_ai_simple/common/search'], true)) {
			$args['mobile_search_view'] = StyleSettings::mobileNav($this->config->get('theme_ai_simple_mobile'))['search_view'];
			$this->load->language('extension/ocn_theme_ai_simple/theme/phone', 'mobile');
			$args['mobile_search_clear'] = $this->language->get('mobile_text_ocn_mobile_search_clear');
		}

		if (in_array($route, ['common/header', 'common/currency', 'common/language', 'extension/ocn_theme_ai_simple/common/header', 'extension/ocn_theme_ai_simple/common/currency', 'extension/ocn_theme_ai_simple/common/language'], true)) {
			$pin = $this->config->get('theme_ai_simple_header_pin');
			$args['pin_desktop'] = in_array($pin, ['desktop','both'], true);
			$args['pin_phone'] = in_array($pin, ['phone','both'], true);
			$args['ocn_header_layout'] = StyleSettings::headerLayout($this->config->get('theme_ai_simple_header_layout'));
			$args['ocn_mobile'] = StyleSettings::mobileNav($this->config->get('theme_ai_simple_mobile'));
			if (str_ends_with($route, '/header')) {
				$this->load->language('extension/ocn_theme_ai_simple/theme/phone', 'mobile');
				foreach (['find','empty','gestures','found','filters'] as $key) {
					$args['ocn_phone_' . $key] = $this->language->get('mobile_text_ocn_mobile_' . $key);
				}
			}
			$args['ocn_top_nav'] = StyleSettings::topNav($this->config->get('theme_ai_simple_top_nav'));
			if (str_ends_with($route, '/header')) {
				$language_id = (int)$this->config->get('config_language_id');
				$topLinks = StyleSettings::topLinks($this->config->get('theme_ai_simple_top_links') ?? []);
				usort($topLinks, static fn(array $a, array $b): int => $a['sort_order'] <=> $b['sort_order']);
				$args['ocn_top_links'] = [];
				foreach ($topLinks as $link) {
					if (isset($link['title'][$language_id])) {
						$args['ocn_top_links'][] = ['title' => $link['title'][$language_id], 'href' => $link['href']];
					}
				}
			}
		}

		if (in_array($route, ['common/cookie', 'extension/ocn_theme_ai_simple/common/cookie'], true) && (!$this->config->get('other_privacy_status') || !is_file(DIR_EXTENSION . 'ocn_privacy/catalog/controller/other/cookie.php'))) {
			$this->load->language('extension/ocn_theme_ai_simple/theme/phone');
			$policy = $this->url->link('information/information.info', 'language=' . $this->config->get('config_language') . '&information_id=' . (int)$this->config->get('config_cookie_id'));
			$args['text_cookie'] = sprintf($this->language->get('text_ocn_cookie_notice'), $policy);
			$args['button_agree'] = $this->language->get('button_ocn_cookie_all');
			$args['button_disagree'] = $this->language->get('button_ocn_cookie_required');
		}

		$is_footer = in_array($route, ['common/footer', 'extension/ocn_theme_ai_simple/common/footer'], true);
		if ($is_footer) {
			$args['ocn_footer_layout'] = StyleSettings::footerLayout($this->config->get('theme_ai_simple_footer_layout'));
			$args['ocn_footer'] = $this->config->get('ocn_footer');
			$top = StyleSettings::backTop($this->config->get('theme_ai_simple_back_top'));
			if ($top['status']) {
				$this->load->language('extension/ocn_theme_ai_simple/theme/phone');
				$args['text_ocn_back_top'] = $this->language->get('text_ocn_back_top');
				$top['thumb'] = '';
				if ($top['type'] === 'image' && $top['image']) {
					$this->load->model('tool/image');
					$top['thumb'] = $this->model_tool_image->resize($top['image'], 2 * $top['size'], 2 * $top['size']);
				}
				$args['ocn_back_top'] = $top;
			}
		}
		if ($is_footer && $this->config->get('config_cookie_id')) {
			$this->load->language('extension/ocn_theme_ai_simple/theme/phone');
			$args['text_ocn_cookie_reset'] = $this->language->get('text_ocn_cookie_reset');
			$args['ocn_cookie_reset'] = $this->url->link('extension/ocn_theme_ai_simple/common/cookie.reset', 'language=' . $this->config->get('config_language'));
			$args['ocn_cookie_chosen'] = isset($this->request->cookie['policy']);
		}

		if (in_array($route, ['information/sitemap', 'extension/ocn_theme_ai_simple/information/sitemap'], true)) {
			$args['ocn_logged'] = $this->customer->isLogged();
			$this->load->model('cms/article');
			if ($this->model_cms_article->getTotalArticles()) {
				$args['ocn_blog'] = $this->url->link('cms/blog', 'language=' . $this->config->get('config_language'));
				$args['ocn_blog_title'] = $this->load->language('cms/blog', 'ocn_blog')['ocn_blog_heading_title'] ?? '';
			}
		}

		if (in_array($route, ['extension/opencart/module/information', 'extension/ocn_theme_ai_simple/module/information'], true) && isset($this->request->get['information_id'])) {
			$args['ocn_current_information'] = $this->url->link('information/information', 'language=' . $this->config->get('config_language') . '&information_id=' . (int)$this->request->get['information_id']);
		}

		if ($route === 'account/subscription_info' || $route === 'extension/ocn_theme_ai_simple/account/subscription_info') {
			$status_id = $this->subscriptionStatuses[(int)($args['subscription_id'] ?? 0)] ?? 0;

			if ($status_id) {
				$this->load->model('localisation/subscription_status');
				$status = $this->model_localisation_subscription_status->getSubscriptionStatus($status_id);
				$args['ocn_subscription_status'] = $status['name'] ?? '';
			}

			$active = $status_id && $status_id === (int)$this->config->get('config_subscription_active_status_id');
			$args['ocn_subscription_next'] = $active && (empty($args['duration']) || !empty($args['remaining']));
			$args['ocn_subscription_cancel'] = $args['ocn_subscription_next'] && empty($args['remaining']);
		}

		if ($route === 'extension/opencart/module/account' || $route === 'extension/ocn_theme_ai_simple/module/account') {
			$this->applyThemeText($args);
			$args['ocn_show_reward'] = (bool)$this->config->get('total_reward_status');
		}

		if (in_array($route, [
			'common/header', 'extension/ocn_theme_ai_simple/common/header',
			'information/information', 'extension/ocn_theme_ai_simple/information/information',
			'information/information_info', 'extension/ocn_theme_ai_simple/information/information_info',
			'information/sitemap', 'extension/ocn_theme_ai_simple/information/sitemap',
			'product/review', 'extension/ocn_theme_ai_simple/product/review',
			'product/product', 'extension/ocn_theme_ai_simple/product/product',
			'common/menu', 'extension/ocn_theme_ai_simple/common/menu',
			'common/search', 'extension/ocn_theme_ai_simple/common/search',
			'extension/opencart/module/banner', 'extension/ocn_theme_ai_simple/module/banner',
			'extension/opencart/module/filter', 'extension/ocn_theme_ai_simple/module/filter',
			'product/category', 'extension/ocn_theme_ai_simple/product/category',
			'product/compare', 'extension/ocn_theme_ai_simple/product/compare',
			'product/search', 'extension/ocn_theme_ai_simple/product/search',
			'product/special', 'extension/ocn_theme_ai_simple/product/special',
			'product/manufacturer_info', 'extension/ocn_theme_ai_simple/product/manufacturer_info'
		], true)) {
			$this->applyThemeText($args);
		}

		if (str_ends_with($route, 'product/search')) {
			$args['ocn_recent'] = $this->config->get('theme_ai_simple_search_recent') && !$this->config->get('other_search_status');
			$args['ocn_history_store'] = (int)$this->config->get('config_store_id');
			$args['ocn_retry'] = $this->url->link('product/search', ['language'=>$this->config->get('config_language')]);
			$args['ocn_offers'] = $this->url->link('product/special', ['language'=>$this->config->get('config_language')]);
		}
		$listing = str_replace('extension/ocn_theme_ai_simple/', '', $route);
		if (in_array($listing, ['product/category', 'product/search', 'product/special', 'product/manufacturer_info'], true)) {
			$design = $this->config->get('theme_ai_simple_catalog_design');
			$args['ocn_style_catalog'] = in_array($design['style'] ?? '', ['showcase','business'], true) ? $design['style'] : 'classic';
			foreach (['desktop','phone'] as $device) {
				$args['ocn_default_view'][$device] = in_array($design[$device] ?? '', ['list','compact'], true) ? $design[$device] : 'grid';
			}
			$args['ocn_catalog_columns'] = StyleSettings::catalogColumns($this->config->get('theme_ai_simple_catalog_columns'));
			$args['ocn_load_more'] = in_array($this->config->get('theme_ai_simple_catalog_pagination'), ['more', 'auto'], true);
			$args['ocn_auto_more'] = $this->config->get('theme_ai_simple_catalog_pagination') === 'auto';
			$args['ocn_page_number'] = max(1, (int)($this->request->get['page'] ?? 1));
		}

		if ($route === 'product/compare' || $route === 'extension/ocn_theme_ai_simple/product/compare') {
			$args['ocn_compare_categories'] = $this->compareCategories($args['products'] ?? []);
		}

		if (in_array($route, ['extension/opencart/module/filter', 'extension/ocn_theme_ai_simple/module/filter'], true)) {
			$this->categoryFilters = $args['filter_groups'] ?? [];
		}

		if ($route === 'product/category' || $route === 'extension/ocn_theme_ai_simple/product/category') {
			$query = $this->request->get;
			$args['ocn_filtered'] = !empty($query['filter']);

			if ($args['ocn_filtered'] || (int)($query['page'] ?? 1) > 1) {
				$params = ['language' => $this->config->get('config_language')];
				$params += array_intersect_key($query, array_flip(['path', 'sort', 'order', 'limit']));
				$args['ocn_category_url'] = $this->url->link('product/category', http_build_query($params));
				$args['ocn_active_filters'] = $this->categoryFilterLinks($params, (string)($query['filter'] ?? ''));
			}
		}

		if ($route === 'common/menu' || $route === 'extension/ocn_theme_ai_simple/common/menu') {
			$this->applyMenuBar($args);
		}

		if ($route === 'extension/opencart/module/banner' || $route === 'extension/ocn_theme_ai_simple/module/banner') {
			require_once DIR_EXTENSION . 'ocn_theme_ai_simple/system/library/product_images.php';
			foreach ($args['banners'] ?? [] as $index => $banner) {
				$args['banners'][$index]['fast_image'] = \Opencart\System\Library\Extension\OcnThemeAiSimple\ProductImages::webp($banner['image'], $this->registry);
			}
			$args['ocn_home'] = ($this->request->get['route'] ?? 'common/home') === 'common/home';
		}

		if ($this->isStoreFrame($route)) {
			if ($route === 'common/header' || $route === 'extension/ocn_theme_ai_simple/common/header') {
				$lists = $this->productLists();
				$params = ['language' => $this->config->get('config_language')];
				$args['ocn_wishlist_ids'] = $lists['wishlist'];
				$args['ocn_compare_ids'] = $lists['compare'];
				$args['ocn_compare_href'] = $this->url->link('product/compare', $params);
				$args['ocn_wishlist_remove'] = '';

				if ($this->customer->isLogged() && isset($this->session->data['customer_token'])) {
					$params['customer_token'] = $this->session->data['customer_token'];
					$args['ocn_wishlist_remove'] = $this->url->link('account/wishlist.remove', $params);
				}

				$this->applyStyle($args);
				$args['ocn_show_preferences'] = $this->menuFlag('theme_ai_simple_show_preferences', true);
				$allowed = $args['ocn_user_settings'];
				$this->applyPalette($args, in_array('palette', $allowed, true));
				$args['ocn_store_id'] = (int)$this->config->get('config_store_id');
				$args['ocn_notice'] = $this->storeNotice();
				$loading = StyleSettings::loading($this->config->get('theme_ai_simple_loading') ?? []);
				$effects = array_filter(StyleSettings::LOADING_EFFECTS, static fn($key) => $loading[$key]);
				$args['ocn_loading'] = $loading + ['mode' => implode(' ', $effects) ?: 'none'];
				if (!empty($args['menu']) && in_array('menu_full_width', $allowed, true)) {
					$args['ocn_preferences']['menu_full_width'] = [
						'label' => $this->language->get('text_ocn_menu_full_width'),
						'default' => $this->menuFlag('theme_ai_simple_menu_full_width', false)
					];
				}
				if (!empty($args['menu']) && in_array('menu_sticky', $allowed, true)) {
					$args['ocn_preferences']['menu_sticky'] = [
						'label' => $args['text_ocn_sticky'],
						'default' => $this->menuFlag('theme_ai_simple_menu_sticky', true)
					];
				}

				if (isset($args['home']) && is_string($args['home'])) {
					$args['home'] = $this->languageHome($args['home']);
				}

				$lang = isset($args['lang']) && is_string($args['lang']) ? $args['lang'] : '';

				if (!isset($args['text_theme_light'])) {
					$args['text_theme_light'] = $lang === 'ru' ? 'Светлая' : 'Light';
					$args['text_theme_dark'] = $lang === 'ru' ? 'Тёмная' : 'Dark';
				}
			}

			$origin = $this->viteOrigin();
			$dev = $origin !== '';
			$versions = $this->libraryVersions();
			$combineValue = $this->config->get('theme_ai_simple_combine');
			$combine = (int)(is_scalar($combineValue) ? $combineValue : 0) === 1;
			$base = 'extension/ocn_theme_ai_simple/catalog/view/';

			$args['vite_dev'] = $dev;
			$args['vite_origin'] = $origin;
			$args['combine'] = !$dev && $combine;
			$args['ocn_store_js'] = !$dev && !$combine && (string)$this->config->get('theme_ai_simple_light_js') !== '0'
				&& in_array($this->request->get['route'] ?? 'common/home', ['common/home','product/category','product/product','product/manufacturer.info','product/special','product/search','information/information'], true);
			$args['ocn_gallery_assets'] = in_array($this->request->get['route'] ?? '', ['product/product', 'product/compare'], true);
			$args['ocn_solid_version'] = $this->fileVersion('catalog/view/webfonts/ocn-solid.woff2');
			$args['ocn_regular_version'] = $this->fileVersion('catalog/view/webfonts/ocn-regular.woff2');

			if ($dev) {
				$args['css_bootstrap'] = $this->versioned($origin . '/node_modules/bootstrap/dist/css/bootstrap.min.css', $versions['bootstrap']);
				$args['css_icons'] = $this->versioned($origin . '/node_modules/@fortawesome/fontawesome-free/css/all.min.css', $versions['fontawesome']);
				$args['css_theme'] = $this->versioned($origin . '/src/main.css', $this->devVersion('css', 'catalog/view/stylesheet/theme.css'));
				$args['js_theme'] = $this->versioned($origin . '/src/main.js', $this->devVersion('js', 'catalog/view/javascript/theme.js'));
				$args['css_photoswipe'] = $this->versioned($origin . '/node_modules/photoswipe/dist/photoswipe.css', $versions['photoswipe']);
				$args['js_photoswipe'] = $this->versioned($origin . '/node_modules/photoswipe/dist/umd/photoswipe.umd.min.js', $versions['photoswipe']);
				$args['js_photoswipe_lightbox'] = $this->versioned($origin . '/node_modules/photoswipe/dist/umd/photoswipe-lightbox.umd.min.js', $versions['photoswipe']);
			} else {
				$args['css_bootstrap'] = $this->versioned($base . 'stylesheet/bootstrap.min.css', $versions['bootstrap']);
				$args['css_icons'] = $this->versioned($base . 'stylesheet/fontawesome.min.css', $versions['fontawesome']);
				$args['css_theme'] = $this->versioned($base . 'stylesheet/theme.css', $this->fileVersion('catalog/view/stylesheet/theme.css'));
				$args['js_bootstrap'] = $this->versioned($base . 'javascript/bootstrap.bundle.min.js', $versions['bootstrap']);
				$args['js_store'] = $this->versioned($base . 'javascript/store.js', $this->fileVersion('catalog/view/javascript/store.js'));
				$args['js_theme'] = $this->versioned($base . 'javascript/theme.js', $this->fileVersion('catalog/view/javascript/theme.js'));
				$args['css_photoswipe'] = $this->versioned($base . 'stylesheet/photoswipe.css', $versions['photoswipe']);
				$args['js_photoswipe'] = $this->versioned($base . 'javascript/photoswipe.umd.min.js', $versions['photoswipe']);
				$args['js_photoswipe_lightbox'] = $this->versioned($base . 'javascript/photoswipe-lightbox.umd.min.js', $versions['photoswipe']);
			}

			$args['css_combined'] = $this->versioned($base . 'stylesheet/combined.css', $this->fileVersion('catalog/view/stylesheet/combined.css'));
			$args['js_combined'] = $this->versioned($base . 'javascript/combined.js', $this->fileVersion('catalog/view/javascript/combined.js'));
			$this->dropDocumentLibraries($args);
		}

		if (str_starts_with($route, 'extension/')) {
			$parts = explode('/', $route, 3);

			if (count($parts) === 3 && $parts[1] !== 'ocn_theme_ai_simple') {
				$templates = DIR_EXTENSION . 'ocn_theme_ai_simple/catalog/view/template/';

				// An override of extension/<package>/<path> lives in extension/<package>/<path>.twig, so packages with the same
				// path never pick up each other's template. The path without the package name stays for SHORT_OVERRIDES.
				if (is_file($templates . $route . '.twig')) {
					$route = 'extension/ocn_theme_ai_simple/' . $route;
				} elseif (in_array($parts[1], self::SHORT_OVERRIDES, true) && is_file($templates . $parts[2] . '.twig')) {
					$route = 'extension/ocn_theme_ai_simple/' . $parts[2];
				}
			}

			return;
		}

		$file = DIR_EXTENSION . 'ocn_theme_ai_simple/catalog/view/template/' . $route . '.twig';

		if (is_file($file)) {
			$route = 'extension/ocn_theme_ai_simple/' . $route;
		}
	}

	private function dropDocumentLibraries(array &$args): void {
		foreach (['styles', 'scripts'] as $key) {
			if (!isset($args[$key]) || !is_array($args[$key])) {
				continue;
			}

			$kept = [];

			foreach ($args[$key] as $item) {
				$href = '';

				if (is_array($item)) {
					$href = (string)($item['href'] ?? '');
				} elseif (is_string($item)) {
					$href = $item;
				}

				$href = strtolower($href);

				if (str_contains($href, 'magnific') || str_contains($href, 'jquery') || str_contains($href, 'common.js')) {
					continue;
				}

				$kept[] = $item;
			}

			$args[$key] = $kept;
		}
	}

	// Reuse the core Featured controller so permissions, taxes and prices follow the current visitor.
	private function landing(array &$args): void {
		$id = (int)($this->request->get['information_id'] ?? 0);
		$module = (int)($this->config->get('theme_ai_simple_landings')[$id] ?? 0);
		if (!$module || (!empty($args['ocn_page']['enabled']) && ($args['ocn_page']['blocks']['article']['device'] ?? '') === 'hidden')) return;
		$row = $this->db->query("SELECT setting FROM " . DB_PREFIX . "module WHERE module_id=" . $module . " AND code='opencart.featured'")->row;
		$settings = json_decode($row['setting'] ?? '', true);
		if (empty($settings['status']) || empty($settings['product']) || !is_array($settings['product'])) return;

		$settings['axis'] = 'horizontal';
		$settings['product'] = array_slice(array_unique(array_map('intval', $settings['product'])), 0, max(1, min(48, (int)($settings['limit'] ?? 4))));
		$this->landingItems = [];
		try {
			$args['ocn_landing'] = $this->load->controller('extension/opencart/module/featured', $settings);
			if ($args['ocn_landing']) $args['ocn_landing_items'] = array_values($this->landingItems);
		} finally {
			$this->landingItems = null;
		}
	}

	private function isStoreFrame(string $route): bool {
		return $route === 'common/header'
			|| $route === 'common/footer'
			|| $route === 'extension/ocn_theme_ai_simple/common/header'
			|| $route === 'extension/ocn_theme_ai_simple/common/footer';
	}

	private function viteOrigin(): string {
		$file = DIR_EXTENSION . 'ocn_theme_ai_simple/hot';

		if (!is_file($file)) {
			return '';
		}

		$raw = file_get_contents($file);

		if (!is_string($raw)) {
			return '';
		}

		$origin = trim($raw);

		if (preg_match('#\Ahttps?://[A-Za-z0-9.\-]+:[0-9]{2,5}\z#', $origin) !== 1) {
			return '';
		}

		return $origin;
	}

	private function languageHome(string $home): string {
		$language = (string)$this->config->get('config_language');

		if (preg_match('/\A[a-z]{2}-[a-z]{2}\z/', $language) !== 1) {
			return $home;
		}

		$decoded = html_entity_decode($home, ENT_QUOTES, 'UTF-8');
		$parts = parse_url($decoded);

		if (!is_array($parts)) {
			return $home;
		}

		$query = [];

		if (!empty($parts['query'])) {
			parse_str($parts['query'], $query);
		}

		if (($query['route'] ?? '') !== 'common/home') {
			return $home;
		}

		$path = (string)($parts['path'] ?? '');
		$path = (string)preg_replace('#/index\.php\z#', '', $path);
		$bare = rtrim($path, '/');

		if (!str_ends_with($bare, '/' . $language)) {
			return $home;
		}

		unset($query['route']);

		$url = '';

		if (!empty($parts['scheme'])) {
			$url .= $parts['scheme'] . '://';
		}

		if (!empty($parts['host'])) {
			$url .= $parts['host'];
		}

		if (isset($parts['port'])) {
			$url .= ':' . $parts['port'];
		}

		$url .= $bare;

		if ($query) {
			$url .= '?' . str_replace(['%2F'], ['/'], http_build_query($query));
		}

		if (!empty($parts['fragment'])) {
			$url .= '#' . $parts['fragment'];
		}

		return str_replace('&', '&amp;', $url);
	}

	private function storeUrl(string $url): string {
		$origin = $this->viteOrigin();
		$store = (string)$this->config->get('config_url');

		if ($origin === '' || $store === '' || !str_starts_with($url, $origin)) {
			return $url;
		}

		$rest = substr($url, strlen($origin));

		if ($rest !== '' && !str_starts_with($rest, '/') && !str_starts_with($rest, '?') && !str_starts_with($rest, '#')) {
			return $url;
		}

		$store = rtrim($store, '/');

		if ($rest === '' || str_starts_with($rest, '?') || str_starts_with($rest, '#')) {
			return $store . '/' . $rest;
		}

		return $store . $rest;
	}

	private function libraryVersions(): array {
		$data = $this->readJson('assets.json');

		return [
			'bootstrap' => $this->versionText($data['bootstrap'] ?? ''),
			'fontawesome' => $this->versionText($data['fontawesome'] ?? ''),
			'photoswipe' => $this->versionText($data['photoswipe'] ?? ''),
		];
	}

	private function devVersion(string $key, string $relative): string {
		$data = $this->readJson('dev.json');
		$version = $this->versionText($data[$key] ?? '');

		if ($version !== '0') {
			return $version;
		}

		return $this->fileVersion($relative);
	}

	private function fileVersion(string $relative): string {
		$path = DIR_EXTENSION . 'ocn_theme_ai_simple/' . $relative;

		if (!is_file($path)) {
			return '0';
		}

		$mtime = filemtime($path);

		return $mtime === false ? '0' : (string)$mtime;
	}

	private function versioned(string $url, string $version): string {
		return $url . '?v=' . rawurlencode($version);
	}

	private function versionText(mixed $value): string {
		$text = is_scalar($value) ? trim((string)$value) : '';

		if ($text === '' || preg_match('/\A[A-Za-z0-9._-]+\z/', $text) !== 1) {
			return '0';
		}

		return $text;
	}

	// The header tree, the category groups and the catalogue button come from the ocn_menu_builder package. Its events
	// run after the theme and fill ocn_header_tree, categories[].menu_groups and ocn_catalog_tree.
	private function applyMenuBar(array &$args): void {
		$this->load->language('extension/ocn_theme_ai_simple/theme/phone');

		foreach (['text_ocn_menu_more', 'text_ocn_menu_expand', 'text_ocn_menu_collapse'] as $key) {
			$args[$key] = $this->language->get($key);
		}

		$args['showcase'] = $this->config->get('theme_ai_simple_mega_style') === 'showcase';
		$layout = $this->config->get('theme_ai_simple_phone_layout');
		$args['phone_layout'] = in_array($layout, ['levels','accordion','tiles'], true) ? $layout : 'inherit';
		$id = (int)$this->config->get('theme_ai_simple_phone_tree');
		if ($id && $this->config->get('module_menu_builder_status') && is_file(DIR_EXTENSION . 'ocn_menu_builder/catalog/model/catalog/menu_builder.php')) {
			$this->load->model('extension/ocn_menu_builder/catalog/menu_builder');
			$tree = $this->model_extension_ocn_menu_builder_catalog_menu_builder->navigation($id);
			if (array_filter($tree['nodes'] ?? [], static fn($node) => $node['device'] !== 'desktop')) {
				$args['phone_tree'] = $tree;
			}
		}
		$args['menu_sticky'] = $this->menuFlag('theme_ai_simple_menu_sticky', true);
		$args['menu_full_width'] = $this->menuFlag('theme_ai_simple_menu_full_width', false);
	}

	private function storeNotice(): array {
		$notice = $this->config->get('theme_ai_simple_notice');
		if (empty($notice['status'])) return [];

		$notice += Notice::DEFAULTS;
		$now = date('Y-m-d\TH:i');
		if (($notice['start'] && $now < $notice['start']) || ($notice['end'] && $now > $notice['end'])) return [];

		$translation = $notice['description'][(int)$this->config->get('config_language_id')] ?? [];
		$text = trim(html_entity_decode($translation['text'] ?? '', ENT_QUOTES, 'UTF-8'));
		if ($text === '') return [];
		$link = html_entity_decode($translation['link'] ?? '', ENT_QUOTES, 'UTF-8');
		$this->load->language('extension/ocn_theme_ai_simple/theme/phone');

		return [
			'text' => $text,
			'link' => Notice::validLink($link) ? $link : '',
			'background' => $notice['background'],
			'color' => $notice['color'],
			'close' => $this->language->get('text_close'),
			// Share dismissal across translations, but display the next campaign.
			'key' => !empty($notice['dismissible']) ? substr(hash('sha256', json_encode([$notice['description'], $notice['start'], $notice['end']])), 0, 20) : ''
		];
	}

	private function menuFlag(string $key, bool $default): bool {
		$value = $this->config->get($key);

		if (!is_scalar($value) || (string)$value === '') {
			return $default;
		}

		return (string)$value === '1';
	}

	private function applyThemeText(array &$args): void {
		$this->load->language('extension/ocn_theme_ai_simple/theme/phone');

		$lang = isset($args['lang']) && is_string($args['lang']) ? $args['lang'] : '';

		if ($lang === '') {
			$code = (string)$this->config->get('config_language');
			$lang = str_starts_with($code, 'ru') ? 'ru' : $code;
		}

		$ru = str_starts_with($lang, 'ru');

		$fallback = [
			'text_bar_catalog'  => $ru ? 'Каталог' : 'Catalog',
			'text_bar_home'     => $ru ? 'Главная' : 'Home',
			'text_ocn_home' => $ru ? 'На главную' : 'Home',
			'text_ocn_review_send' => $ru ? 'Отправить отзыв' : 'Submit review',
			'text_ocn_review_hint' => $ru ? 'От 25 до 1000 символов, без HTML.' : 'Use 25 to 1,000 characters, without HTML.',
			'text_bar_search'   => $ru ? 'Поиск' : 'Search',
			'text_bar_wishlist' => $ru ? 'Избранное' : 'Wishlist',
			'text_bar_cart'     => $ru ? 'Корзина' : 'Cart',
			'text_bar_account'  => $ru ? 'Кабинет' : 'Account',
			'text_bar_nav'      => $ru ? 'Навигация' : 'Navigation',
			'text_banner_view'  => $ru ? 'Подробнее' : 'View details',
			'text_banner_prev'  => $ru ? 'Предыдущий слайд' : 'Previous slide',
			'text_banner_next'  => $ru ? 'Следующий слайд' : 'Next slide',
			'text_banner_group' => $ru ? 'Баннер' : 'Banner',
			'text_banner_slide' => $ru ? 'Слайд' : 'Slide',
			'text_banner_pause' => $ru ? 'Остановить автопрокрутку' : 'Pause autoplay',
			'text_banner_play'  => $ru ? 'Включить автопрокрутку' : 'Start autoplay',
			'text_ocn_category' => $ru ? 'Категория' : 'Category',
			'text_ocn_compare'  => $ru ? 'Сравнение' : 'Compare',
			'text_ocn_compare_all' => $ru ? 'Все' : 'All',
			'text_ocn_unavailable' => $ru ? 'Нет в наличии' : 'Out of stock',
			'text_ocn_delivery_time' => $ru ? 'Срок доставки' : 'Delivery time',
			'text_ocn_unit_price' => $ru ? 'Цена за штуку' : 'Unit price',
			'text_ocn_quote_error' => $ru ? 'Не удалось обновить цену. Проверьте сумму в корзине.' : 'Could not update the price. Check the amount in your cart.',
			'text_ocn_compare_categories' => $ru ? 'Категории товаров' : 'Product categories',
			'text_ocn_remove_compare' => $ru ? 'Убрать из сравнения' : 'Remove from comparison',
			'text_ocn_move_left' => $ru ? 'Переместить влево' : 'Move left',
			'text_ocn_move_right' => $ru ? 'Переместить вправо' : 'Move right',
			'text_ocn_profile'  => $ru ? 'Профиль' : 'Profile',
			'text_ocn_compare_find' => $ru ? 'Найти характеристику или значение' : 'Find a specification or value',
			'text_ocn_compare_none' => $ru ? 'Ничего не найдено. Измените запрос или условия сравнения.' : 'No matches. Change the search or comparison settings.',
			'text_ocn_compare_rows' => $ru ? 'Показано строк' : 'Rows shown',
			'text_ocn_key_specs' => $ru ? 'Ключевые характеристики' : 'Key specifications',
			'text_ocn_differences' => $ru ? 'Только различия' : 'Differences only',
			'text_ocn_diff_count' => $ru ? 'Различий' : 'Differences',
			'text_ocn_no_differences' => $ru ? 'Все характеристики совпадают.' : 'All specifications match.',
			'text_ocn_prev' => $ru ? 'Предыдущий товар' : 'Previous product',
			'text_ocn_next' => $ru ? 'Следующий товар' : 'Next product',
			'text_ocn_loading_label' => $ru ? 'Загрузка…' : 'Loading…',
			'text_ocn_preferences' => $ru ? 'Настройки' : 'Settings',
			'text_ocn_sticky' => $ru ? 'Закреплять меню при прокрутке' : 'Keep the menu visible when scrolling',
			'text_ocn_restore' => $ru ? 'Сбросить настройки' : 'Reset settings',
			'ocn_text_palette' => $ru ? 'Цвет оформления' : 'Accent color',
			'text_ocn_purchases' => $ru ? 'Покупки' : 'Purchases',
			'text_ocn_extras'   => $ru ? 'Дополнительно' : 'More',
			'text_ocn_children' => $ru ? 'Подкатегории' : 'Subcategories',
			'text_ocn_filters'  => $ru ? 'Фильтры' : 'Filters',
			'text_ocn_active_filters' => $ru ? 'Выбранные фильтры' : 'Active filters',
			'text_ocn_filter_remove' => $ru ? 'Убрать фильтр' : 'Remove filter',
			'text_ocn_filter_hint' => $ru ? 'Уберите один из фильтров или сбросьте их, чтобы увидеть все товары категории.' : 'Remove a filter or clear them all to see every product in this category.',
			'text_ocn_reset'    => $ru ? 'Сбросить фильтры' : 'Clear filters',
			'text_ocn_all'      => $ru ? 'Все товары категории' : 'All products in this category',
			'text_ocn_empty'    => $ru ? 'По выбранным фильтрам товаров нет.' : 'No products match the selected filters.',
			'text_ocn_pages'    => $ru ? 'Страницы товаров' : 'Product pages',
			'info_delivery' => $ru ? 'Доставка' : 'Delivery',
			'info_payment' => $ru ? 'Оплата' : 'Payment',
			'info_stock' => $ru ? 'Наличие по складам' : 'Stock by warehouse',
			'info_yes' => $ru ? 'В наличии' : 'In stock',
			'info_no' => $ru ? 'Нет в наличии' : 'Out of stock',
			'info_units' => $ru ? 'шт.' : 'pcs',
			'info_bundle' => $ru ? 'Скидка %s на пару' : 'Save %s on the pair',
			'info_gift' => $ru ? 'Подарок от %s' : 'Gift from %s',
			'info_check' => $ru ? 'Добавьте товары отдельно. Порог подарка считается по другим товарам до налогов и доставки. Скидки не суммируются. Проверьте итог в корзине.' : 'Add items separately. The gift threshold applies to other items before tax and delivery. Discounts cannot be combined. Check your cart total.',
			'info_pair_check' => $ru ? 'Добавьте оба товара отдельно. Скидки не суммируются. Проверьте итог в корзине.' : 'Add both items separately. Discounts cannot be combined. Check your cart total.',
			'text_recent_queries' => $ru ? 'Недавние запросы' : 'Recent searches',
			'text_forget_queries' => $ru ? 'Очистить историю' : 'Clear history',
			'text_retry_search' => $ru ? 'Попробуйте часть названия или выберите все категории.' : 'Try part of the name or search all categories.',
			'text_restart_search' => $ru ? 'Сбросить поиск' : 'Reset search',
			'text_show_offers' => $ru ? 'Посмотреть акции' : 'Browse specials',
			'text_ocn_listing_view' => $ru ? 'Вид каталога' : 'Product layout',
			'text_ocn_compact_list' => $ru ? 'Компактный список' : 'Compact list',
			'text_ocn_load_more' => $ru ? 'Показать ещё' : 'Show more',
			'text_ocn_loading_products' => $ru ? 'Загружаем товары…' : 'Loading products…',
			'text_ocn_shown_products' => $ru ? 'Показано товаров — %s' : 'Products shown — %s',
			'text_ocn_load_error' => $ru ? 'Не удалось загрузить товары. Попробуйте ещё раз или перейдите по номеру страницы.' : 'Could not load products. Try again or use the page links.',
			'text_close'        => $ru ? 'Закрыть' : 'Close'
		];

		foreach ($fallback as $key => $value) {
			if (isset($args[$key]) && is_string($args[$key]) && $args[$key] !== '') {
				continue;
			}

			$loaded = $this->language->get($key);
			$args[$key] = ($loaded !== '' && $loaded !== $key) ? $loaded : $value;
		}
	}

	private function applyStyle(array &$args): void {
		$settings = [];
		foreach (['style', 'style_allowed', 'style_values', 'user_settings'] as $key) {
			$name = 'theme_ai_simple_' . $key;
			$value = $this->config->get($name);
			if ($value !== null && $value !== '') {
				$settings[$name] = $value;
			}
		}

		$args += StyleSettings::read($settings);
		$args['ocn_appearance_version'] = filemtime(DIR_EXTENSION . 'ocn_theme_ai_simple/catalog/view/javascript/appearance.js');
		$args['ocn_preferences'] = [];
		if (!in_array('style', $args['ocn_user_settings'], true)) {
			$args['ocn_style_options'] = [];
		}
		if ($args['ocn_style_options']) {
			$args['ocn_preferences']['style'] = ['default' => $args['ocn_style']];
		}
		foreach (['mode', 'density', 'font'] as $key) {
			if (in_array($key, $args['ocn_user_settings'], true)) {
				$args['ocn_preferences'][$key] = ['default' => $args['ocn_style_values'][$key]];
			}
		}
		foreach (StyleSettings::PRESETS as $id => $preset) {
			$args['text_ocn_style_labels'][$id] = $this->language->get('text_ocn_style_' . $id);
		}
		foreach (['style', 'density', 'font', 'mode', 'auto', 'default', 'compact', 'normal', 'airy', 'small', 'large'] as $label) {
			$key = 'text_ocn_' . $label;
			$args[$key] = $this->language->get($key);
		}
	}

	private function applyPalette(array &$args, bool $enabled): void {
		$settings = (array)$this->config->get('theme_ai_simple_palette');
		$custom = [];

		// The storefront can read settings from imports as well as the admin form.
		foreach (['accent', 'light_bg', 'light_surface', 'light_text', 'dark_bg', 'dark_surface', 'dark_text'] as $key) {
			$value = $settings[$key] ?? null;

			if (is_string($value) && preg_match('/\A#[0-9a-fA-F]{6}\z/', $value)) {
				$custom[$key] = strtolower($value);
			}
		}

		$default = $this->config->get('theme_ai_simple_palette_default');
		$allowed = $enabled ? $this->config->get('theme_ai_simple_palette_allowed') : [];
		$presets = [];

		if ($allowed || ($default && $default !== 'custom')) {
			$colors = $this->readJson('palettes.json');

			foreach (['blue', 'indigo', 'violet', 'pink', 'red', 'orange', 'amber', 'green', 'teal', 'cyan'] as $id) {
				$value = $colors[$id] ?? null;

				if (is_string($value) && preg_match('/\A#[0-9a-fA-F]{6}\z/', $value)) {
					$presets[$id] = strtolower($value);
				}
			}
		}

		// A store may use a default that it does not offer in the visitor's picker.
		$default = is_string($default) && isset($presets[$default]) ? $default : 'custom';
		$args['ocn_palette_id'] = $default;
		$args['ocn_palette'] = $this->palette($default === 'custom' ? $custom : ['accent' => $presets[$default]] + $custom);
		$args['ocn_palette_options'] = [];

		if (!is_array($allowed) || !$allowed) {
			return;
		}

		$presets['custom'] = $custom['accent'] ?? '#1059c9';

		foreach ($presets as $id => $accent) {
			if (!in_array($id, $allowed, true)) {
				continue;
			}

			$key = 'text_ocn_palette_' . $id;
			$name = $this->language->get($key);
			$option = $this->palette(['accent' => $accent] + $custom);
			$option['name'] = ($name !== $key && $name !== '') ? $name : ucfirst($id);
			$args['ocn_palette_options'][$id] = $option;
		}
	}

	private function palette(array $palette): array {
		if (isset($palette['accent'])) {
			$accent_luminance = $this->luminance($palette['accent']);
			$palette['contrast'] = $accent_luminance > 0.179 ? '#000000' : '#ffffff';
			// Avoid a hover color identical to the fill at either end of the scale.
			$palette['hover_mix'] = ($accent_luminance < 0.04 || ($accent_luminance > 0.179 && $accent_luminance < 0.65)) ? '#ffffff' : '#000000';

			foreach (['light' => ['#ffffff', '#ffffff'], 'dark' => ['#080a0c', '#1e2a3c']] as $mode => [$bg, $surface]) {
				$palette[$mode . '_link'] = $this->linkColor(
					$palette['accent'],
					$palette[$mode . '_bg'] ?? $bg,
					$palette[$mode . '_surface'] ?? $surface
				);
			}
		}

		return $palette;
	}

	private function luminance(string $hex): float {
		$channels = array_map(static function (string $channel): float {
			$v = hexdec($channel) / 255;

			return $v <= 0.04045 ? $v / 12.92 : (($v + 0.055) / 1.055) ** 2.4;
		}, str_split(substr($hex, 1), 2));

		return 0.2126 * $channels[0] + 0.7152 * $channels[1] + 0.0722 * $channels[2];
	}

	// Tint only the link color. Leave the selected button and menu fill unchanged.
	private function linkColor(string $accent, string $bg, string $surface): string {
		$backgrounds = [$this->luminance($bg), $this->luminance($surface)];
		$channels = array_map('hexdec', str_split(substr($accent, 1), 2));
		$best = $accent;
		$best_ratio = 0;

		for ($step = 0; $step <= 20; $step++) {
			foreach ([0, 255] as $target) {
				$rgb = array_map(static fn(int $v): int => (int)round($v + ($target - $v) * $step / 20), $channels);
				$candidate = sprintf('#%02x%02x%02x', ...$rgb);
				$lum = $this->luminance($candidate);
				$ratio = min(array_map(static fn(float $base): float => (max($lum, $base) + 0.05) / (min($lum, $base) + 0.05), $backgrounds));

				if ($ratio >= 4.5) {
					return $candidate;
				}

				if ($ratio > $best_ratio) {
					$best = $candidate;
					$best_ratio = $ratio;
				}
			}
		}

		return $best;
	}

	private function readJson(string $name): array {
		$path = DIR_EXTENSION . 'ocn_theme_ai_simple/' . $name;

		if (!is_file($path)) {
			return [];
		}

		$raw = file_get_contents($path);

		if (!is_string($raw)) {
			return [];
		}

		$data = json_decode($raw, true);

		return is_array($data) ? $data : [];
	}
}
