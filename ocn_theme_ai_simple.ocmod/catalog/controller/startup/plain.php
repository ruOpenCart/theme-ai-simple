<?php
namespace Opencart\Catalog\Controller\Extension\OcnThemeAiSimple\Startup;
use Opencart\System\Library\Extension\OcnThemeAiSimple\StyleSettings;
use Opencart\System\Library\Extension\OcnThemeAiSimple\Notice;

require_once DIR_EXTENSION . 'ocn_theme_ai_simple/system/library/style_settings.php';
require_once DIR_EXTENSION . 'ocn_theme_ai_simple/system/library/notice.php';
class Plain extends \Opencart\System\Engine\Controller {
	// The model and view events share the same controller for the current request.
	private array $subscriptionStatuses = [];
	private ?array $categoryFilters = null;

	public function index(): void {
		if ($this->config->get('config_theme') == 'ai_simple' && $this->config->get('theme_ai_simple_status')) {
			$ocn_loader_file = DIR_EXTENSION . 'ocmod/system/engine/loader.php';

			if (is_file($ocn_loader_file)) {
				require_once($ocn_loader_file);

				$ocn_loader_class = 'Opencart\System\Library\Extension\Ocmod\OcnLoader';

				if (class_exists($ocn_loader_class, false)) {
					$this->registry->set('load', new $ocn_loader_class($this->registry));
				}
			}


			$route = $this->request->get['route'] ?? '';
			if (is_string($route) && strcasecmp($route, 'account/forgotten.confirm') === 0) {
				$this->event->register('controller/' . $route . '/before', new \Opencart\System\Engine\Action('extension/ocn_theme_ai_simple/event/security.before'));
			}

			if ($route === 'common/cart.remove' && !empty($this->request->post['ocn_checkout'])) {
				$this->event->register('controller/common/cart.remove/after', new \Opencart\System\Engine\Action('extension/ocn_theme_ai_simple/startup/plain.checkoutRemoveAfter'));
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

			$this->event->register('view/*/before', new \Opencart\System\Engine\Action('extension/ocn_theme_ai_simple/startup/plain.event'));
			$this->event->register('controller/common/currency/save/before', new \Opencart\System\Engine\Action('extension/ocn_theme_ai_simple/startup/plain.currencySaveBefore'));
			$this->event->register('controller/common/currency/save/after', new \Opencart\System\Engine\Action('extension/ocn_theme_ai_simple/startup/plain.currencySaveAfter'));
			$this->event->register('controller/common/language/save/before', new \Opencart\System\Engine\Action('extension/ocn_theme_ai_simple/startup/plain.currencySaveBefore'));
			$this->event->register('controller/common/language/save/after', new \Opencart\System\Engine\Action('extension/ocn_theme_ai_simple/startup/plain.currencySaveAfter'));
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
			$sql .= ", (SELECT COUNT(DISTINCT p.product_id)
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

	public function event(string &$route, array &$args, mixed &$output): void {
		if (in_array($route, ['product/product', 'extension/ocn_theme_ai_simple/product/product'], true)) {
			$args['ocn_product_benefits'] = $this->config->get('ocn_product_benefits');
			// Only rendered product pages enter the current store's session history.
			$id = (int)($args['product_id'] ?? 0);
			if ($id && ($this->request->get['route'] ?? '') === 'product/product') {
				$store = (int)$this->config->get('config_store_id');
				$recent = $this->session->data['ocn_viewed'][$store] ?? [];
				$this->session->data['ocn_viewed'][$store] = array_slice(array_unique([$id, ...array_values($recent)]), 0, 12);
			}
		}
		if (in_array($route, ['common/search', 'extension/ocn_theme_ai_simple/common/search'], true)) {
			$args['quick'] = !$this->config->has('theme_ai_simple_search_status') || $this->config->get('theme_ai_simple_search_status');
			$args['history'] = (bool)$this->config->get('theme_ai_simple_search_history');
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
		if (in_array($route, ['extension/ocn_privacy/other/consent', 'extension/ocn_theme_ai_simple/other/consent'], true)) {
			$route = 'extension/ocn_theme_ai_simple/component/consent';
			return;
		}
		if (in_array($route, ['extension/opencart/module/category', 'extension/ocn_theme_ai_simple/module/category'], true)) {
			$this->categoryBranches($args);
		}
		if (in_array($route, ['common/header', 'common/currency', 'common/language', 'extension/ocn_theme_ai_simple/common/header', 'extension/ocn_theme_ai_simple/common/currency', 'extension/ocn_theme_ai_simple/common/language'], true)) {
			$args['ocn_top_nav'] = StyleSettings::topNav($this->config->get('theme_ai_simple_top_nav'));
		}

		if (in_array($route, ['common/cookie', 'extension/ocn_theme_ai_simple/common/cookie'], true) && !$this->config->get('other_privacy_status')) {
			$this->load->language('extension/ocn_theme_ai_simple/theme/phone');
			$policy = $this->url->link('information/information.info', 'language=' . $this->config->get('config_language') . '&information_id=' . (int)$this->config->get('config_cookie_id'));
			$args['text_cookie'] = sprintf($this->language->get('text_ocn_cookie_notice'), $policy);
			$args['button_agree'] = $this->language->get('button_ocn_cookie_all');
			$args['button_disagree'] = $this->language->get('button_ocn_cookie_required');
		}

		if (in_array($route, ['common/footer', 'extension/ocn_theme_ai_simple/common/footer'], true) && $this->config->get('config_cookie_id')) {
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
			'common/menu', 'extension/ocn_theme_ai_simple/common/menu',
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

		$listing = str_replace('extension/ocn_theme_ai_simple/', '', $route);
		if (in_array($listing, ['product/category', 'product/search', 'product/special', 'product/manufacturer_info'], true)) {
			$args['ocn_catalog_columns'] = StyleSettings::catalogColumns($this->config->get('theme_ai_simple_catalog_columns'));
			$args['ocn_load_more'] = $this->config->get('theme_ai_simple_catalog_pagination') === 'more';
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
			if (!str_starts_with($route, 'extension/ocn_theme_ai_simple/')) {
				$parts = explode('/', $route);

				if (count($parts) >= 3) {
					$relative = implode('/', array_slice($parts, 2));
					$override = DIR_EXTENSION . 'ocn_theme_ai_simple/catalog/view/template/' . $relative . '.twig';

					if (is_file($override)) {
						$route = 'extension/ocn_theme_ai_simple/' . $relative;
					}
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

	private function applyMenuBar(array &$args): void {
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
			'text_ocn_compare_categories' => $ru ? 'Категории товаров' : 'Product categories',
			'text_ocn_remove_compare' => $ru ? 'Убрать из сравнения' : 'Remove from comparison',
			'text_ocn_move_left' => $ru ? 'Переместить влево' : 'Move left',
			'text_ocn_move_right' => $ru ? 'Переместить вправо' : 'Move right',
			'text_ocn_profile'  => $ru ? 'Профиль' : 'Profile',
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
