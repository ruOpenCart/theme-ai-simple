<?php
namespace Opencart\Admin\Controller\Extension\OcnMenuBuilder\Module;

use Opencart\System\Library\Extension\OcnThemeAiSimple\ThemeVersion;

require_once DIR_EXTENSION . 'ocn_theme_ai_simple/system/library/theme_version.php';

class MenuBuilder extends \Opencart\System\Engine\Controller {
	private const ROUTE = 'extension/ocn_menu_builder/module/menu_builder';

	private function storeId(): int {
		$id = filter_var($this->request->get['store_id'] ?? 0, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => 2147483647]]);
		if ($id === false) return -1;
		if ($id === 0) return 0;
		$this->load->model('setting/store');
		return $this->model_setting_store->getStore($id) ? $id : -1;
	}

	public function index(): void {
		$this->load->language(self::ROUTE);
		$this->load->language('extension/ocn_theme_ai_simple/component/preview_panel');
		$this->load->language('extension/ocn_theme_ai_simple/component/settings_history');
		$this->document->setTitle($this->language->get('heading_title'));
		$id = $this->storeId();
		$this->load->model('extension/ocn_menu_builder/menu_tree');
		$trees = $this->model_extension_ocn_menu_builder_menu_tree;
		$module = (int)($this->request->get['module_id'] ?? 0);
		$copy = (int)($this->request->get['copy_id'] ?? 0);
		$tree = $module || $copy || !empty($this->request->get['tree']);
		$item = $module || $copy ? $trees->instance($module ?: $copy) : [];
		if ($module || $copy) {
			$id = (int)($item['store_id'] ?? -1);
			if ($id > 0) {
				$this->load->model('setting/store');
				if (!$this->model_setting_store->getStore($id)) $id = -1;
			}
		}
		$token = 'user_token=' . $this->session->data['user_token'];
		$query = $token . '&store_id=' . $id;
		$data['legacy_link'] = $this->url->link(self::ROUTE, $query);
		$data['new_link'] = $this->url->link(self::ROUTE, $query . '&tree=1');
		$data['tree_mode'] = $tree;
		$data['module_id'] = $module;
		if ($tree) $query .= '&tree=1&module_id=' . $module;
		$data['back'] = $this->url->link('marketplace/extension', $token . '&type=module');
		if ($id < 0) {
			$this->session->data['error'] = $this->language->get('error_store');
			$this->response->redirect($data['back']);
			return;
		}

		$view = DIR_EXTENSION . 'ocn_theme_ai_simple/admin/view/';
		$data['menus'] = $trees->menus($id);
		foreach ($data['menus'] as $key => &$menu) {
			$menu['href'] = $this->url->link(self::ROUTE, $token . '&module_id=' . $key);
		}
		unset($menu);
		if ($module) $data['copy_link'] = $this->url->link(self::ROUTE, $token . '&copy_id=' . $module);
		if ($tree) {
			$data['back'] = $data['legacy_link'];
			$data['tree_version'] = filemtime($view . 'javascript/menu_tree.js');
			$this->document->addStyle('../extension/ocn_theme_ai_simple/admin/view/stylesheet/menu_tree.css?v=' . filemtime($view . 'stylesheet/menu_tree.css'));
		}
		foreach (['menu_builder' => 'editor', 'preview-panel' => 'preview', 'settings-history' => 'settings_history'] as $file => $key) {
			$this->document->addStyle('../extension/ocn_theme_ai_simple/admin/view/stylesheet/' . $file . '.css?v=' . filemtime($view . 'stylesheet/' . $file . '.css'));
			$data[$key . '_version'] = filemtime($view . 'javascript/' . $file . '.js');
		}
		$data['breadcrumbs'] = [
			['text' => $this->language->get('text_home'), 'href' => $this->url->link('common/dashboard', $token)],
			['text' => $this->language->get('text_extension'), 'href' => $data['back']],
			['text' => $this->language->get('heading_title'), 'href' => $this->url->link(self::ROUTE, $query)]
		];
		$data['save'] = $this->url->link(self::ROUTE . '.save', $query);
		$data['settings_history_url'] = $this->url->link(self::ROUTE . '.settingsHistory', $query);
		$data['product_tabs_search'] = $this->url->link(self::ROUTE . '.search', $query);
		$data['theme_package_version'] = ThemeVersion::get();
		$data['language_id'] = (int)$this->config->get('config_language_id');
		$data['lang'] = $this->language->get('code');
		$this->load->model('localisation/language');
		$data['notice_languages'] = $this->model_localisation_language->getLanguages();
		$this->load->model('setting/store');
		$data['store_id'] = $id;
		$stores = array_merge([['store_id' => 0, 'name' => $this->language->get('text_default')]], $this->model_setting_store->getStores());
		foreach ($stores as $store) {
			$data['stores'][] = [
				'store_id' => (int)$store['store_id'],
				'name' => html_entity_decode($store['name'], ENT_QUOTES, 'UTF-8'),
				'href' => $this->url->link(self::ROUTE, $token . '&store_id=' . (int)$store['store_id'] . ($tree && !$module && !$copy ? '&tree=1' : ''))
			];
		}

		$this->load->model('setting/setting');
		$settings = $this->model_setting_setting->getSetting('module_menu_builder', $id);
		$data['header_tree_id'] = (int)($settings['module_menu_builder_header_id'] ?? 0);
		$data['catalog_tree_id'] = (int)($settings['module_menu_builder_catalog_id'] ?? 0);
		if ($tree) {
			$data['status'] = $copy ? false : ($item['status'] ?? true);
			$data['tree_name'] = mb_substr(($copy ? $this->language->get('text_copy_prefix') : '') . ($item['name'] ?? ''), 0, 64);
			$data['tree_title'] = $item['title'] ?? [];
			$data['tree_options'] = $trees->options($item);
			$data['tree_icons'] = $trees->icons();
			$this->load->model('tool/image');
			$data['tree_placeholder'] = $this->model_tool_image->resize('no_image.png', 100, 64);
			foreach ($this->language->all() as $key => $label) {
				if (str_starts_with($key, 'tree_ui_')) $data['tree_labels'][substr($key, 8)] = $label;
			}
			$data['tree_data'] = json_encode($trees->editorNodes($item['nodes'] ?? [], $id), JSON_UNESCAPED_UNICODE);
			$data['can_place'] = $this->canPlace();
			if ($data['can_place']) {
				$this->load->model('design/layout');
				$data['layouts'] = $this->model_design_layout->getLayouts();
				$data['placements'] = json_encode($trees->placements($module));
			}
		} else {
			$sections = $settings['module_menu_builder_sections'] ?? [];
			$data['status'] = !empty($settings['module_menu_builder_status']);
			$this->load->model('tool/image');
			$data['back_top_placeholder'] = $this->model_tool_image->resize('no_image.png', 100, 64);
			$this->load->model('extension/ocn_menu_builder/menu_builder');
			$builder = $this->model_extension_ocn_menu_builder_menu_builder;
			$data['menu_builder_roots'] = $builder->getCategories($id);
			$data['menu_builder_json'] = json_encode($sections, JSON_UNESCAPED_UNICODE);
			$ids = $thumbs = $names = [];
			foreach ($sections as $section) {
				foreach ($section['groups'] as $group) {
					foreach ($group['categories'] as $target) $ids[$target] = $target;
					if ($group['image'] !== '') $thumbs[$group['image']] ??= $builder->getThumb($group['image']);
				}
			}
			if ($ids) {
				$this->load->model('extension/ocn_theme_ai_simple/product_tabs');
				$names = array_column($this->model_extension_ocn_theme_ai_simple_product_tabs->targets($id, 'category', '', $ids), 'name', 'id');
			}
			$data['menu_builder_names'] = json_encode($names, JSON_UNESCAPED_UNICODE);
			$data['menu_builder_thumbs'] = json_encode($thumbs);
		}
		$data['header'] = $this->load->controller('common/header');
		$data['column_left'] = $this->load->controller('common/column_left');
		$data['footer'] = $this->load->controller('common/footer');
		$this->response->setOutput($this->load->view(self::ROUTE, $data));
	}

	private function allowed(string $method): bool {
		$this->load->language(self::ROUTE);
		$this->response->addHeader('Content-Type: application/json');
		$this->response->addHeader('Cache-Control: no-store');
		$token = $this->request->get['user_token'] ?? '';
		if (($this->request->server['REQUEST_METHOD'] ?? '') !== $method || !is_string($token) || !$token
			|| !hash_equals($this->session->data['user_token'] ?? '', $token)
			|| !$this->user->hasPermission('access', self::ROUTE) || !$this->user->hasPermission('modify', self::ROUTE)) {
			$this->response->setOutput(json_encode(['error' => ['warning' => $this->language->get('error_permission')]]));
			return false;
		}
		return true;
	}

	public function search(): void {
		if (!$this->allowed('GET')) return;
		$id = $this->storeId();
		$query = $this->request->get['q'] ?? '';
		if (!empty($this->request->get['tree']) && $id >= 0 && is_string($query)) {
			$this->load->model('extension/ocn_menu_builder/menu_tree');
			$scope = $this->request->get['scope'] ?? '';
			$parent = filter_var($this->request->get['parent'] ?? null, FILTER_VALIDATE_INT);
			$items = $this->model_extension_ocn_menu_builder_menu_tree->targets($id, is_string($scope) ? $scope : '', mb_substr(trim($query), 0, 100), [], $parent > 0 ? $parent : null);
			$this->response->setOutput(json_encode(['items' => $items]));
			return;
		}
		$items = [];
		if ($id >= 0 && is_string($query) && trim($query) !== '') {
			$this->load->model('extension/ocn_theme_ai_simple/product_tabs');
			$items = $this->model_extension_ocn_theme_ai_simple_product_tabs->targets($id, 'category', mb_substr(trim($query), 0, 150));
		}
		$this->response->setOutput(json_encode(['items' => $items]));
	}

	public function settingsHistory(): void {
		if (!$this->allowed('POST')) return;
		$id = $this->storeId();
		$module = (int)($this->request->get['module_id'] ?? 0);
		if ($module) {
			$this->load->model('extension/ocn_menu_builder/menu_tree');
			$instance = $this->model_extension_ocn_menu_builder_menu_tree->instance($module);
			if (($instance['store_id'] ?? null) !== $id) $id = -1;
		}
		if ($id < 0 || (string)($module ?: $id) !== ($this->request->post['id'] ?? null)) {
			$this->response->setOutput(json_encode(['error' => $this->language->get('error_store')]));
			return;
		}
		$this->load->model('extension/ocn_theme_ai_simple/settings_history');
		$this->model_extension_ocn_theme_ai_simple_settings_history->handle($module ? 'menu_tree' : 'menu_builder');
	}

	private function canPlace(): bool {
		return $this->user->hasPermission('access', 'design/layout') && $this->user->hasPermission('modify', 'design/layout');
	}

	private function saveTree(array $post, int $store): array {
		$this->load->model('extension/ocn_menu_builder/menu_tree');
		$trees = $this->model_extension_ocn_menu_builder_menu_tree;
		$module = (int)($this->request->get['module_id'] ?? 0);
		if ($module && ($trees->instance($module)['store_id'] ?? null) !== $store) {
			throw new \InvalidArgumentException('error_store');
		}
		$this->load->model('localisation/language');
		$input = json_decode(htmlspecialchars_decode((string)($post['tree'] ?? ''), ENT_COMPAT), true);
		if (!is_array($input)) throw new \InvalidArgumentException('error_tree');
		$input['status'] = $post['module_menu_builder_status'];
		$settings = $trees->normalize($input, $store, array_column($this->model_localisation_language->getLanguages(), 'language_id'));
		$placements = null;
		if (isset($post['placements'])) {
			if (!$this->canPlace()) throw new \InvalidArgumentException('error_permission');
			$placements = $trees->checkPlacements(json_decode(htmlspecialchars_decode((string)$post['placements'], ENT_COMPAT), true));
		}
		$this->load->model('setting/module');
		$history = $this->model_extension_ocn_theme_ai_simple_settings_history;
		$before = $history->read('menu_tree', $module);
		$this->db->query('START TRANSACTION');
		try {
			if ($module) {
				$this->model_setting_module->editModule($module, $settings);
			} else {
				$module = $this->model_setting_module->addModule('ocn_menu_builder.menu_builder', $settings);
			}
			if ($placements !== null) $trees->assign($module, $placements);
			$this->db->query('COMMIT');
		} catch (\Throwable $exception) {
			$this->db->query('ROLLBACK');
			throw $exception;
		}
		$history->record('menu_tree', $module, $before);
		$query = 'user_token=' . $this->session->data['user_token'] . '&store_id=' . $store;
		$url = $this->url->link(self::ROUTE, $query . (empty($post['close']) ? '&module_id=' . $module : ''), true);
		return ['success' => $this->language->get('text_success'), 'module_id' => $module, 'redirect' => $url];
	}

	public function save(): void {
		if (!$this->allowed('POST')) return;
		$id = $this->storeId();
		$post = $this->request->post;
		if ($id < 0 || !in_array($post['module_menu_builder_status'] ?? null, ['0', '1'], true)) {
			$this->response->setOutput(json_encode(['error' => ['warning' => $this->language->get($id < 0 ? 'error_store' : 'error_menu_builder')]]));
			return;
		}
		$this->load->model('extension/ocn_theme_ai_simple/settings_history');
		$history = $this->model_extension_ocn_theme_ai_simple_settings_history;
		if (!empty($this->request->get['tree'])) {
			try {
				$result = $this->saveTree($post, $id);
			} catch (\InvalidArgumentException $exception) {
				$result = ['error' => ['warning' => $this->language->get($exception->getMessage())]];
			}
			$this->response->setOutput(json_encode($result));
			return;
		}
		$before = $history->read('menu_builder', $id);
		$settings = $before;
		foreach (['module_menu_builder_header_id', 'module_menu_builder_catalog_id'] as $key) {
			if (!isset($post[$key])) continue;
			$this->load->model('extension/ocn_menu_builder/menu_tree');
			$selected = (int)$post[$key];
			if ($selected && !isset($this->model_extension_ocn_menu_builder_menu_tree->menus($id)[$selected])) {
				$this->response->setOutput(json_encode(['error' => ['warning' => $this->language->get('error_store')]]));
				return;
			}
			$settings[$key] = $selected;
		}
		$settings['module_menu_builder_status'] = (int)$post['module_menu_builder_status'];
		if (array_key_exists('module_menu_builder_sections', $post)) {
			$this->load->model('extension/ocn_menu_builder/menu_builder');
			$this->load->model('localisation/language');
			try {
				$value = $post['module_menu_builder_sections'];
				if (!is_string($value) || !str_starts_with(ltrim($value), '[')) throw new \InvalidArgumentException('error_menu_builder');
				$settings['module_menu_builder_sections'] = $this->model_extension_ocn_menu_builder_menu_builder->normalize(
					json_decode(htmlspecialchars_decode($value, ENT_COMPAT), true), $id,
					array_column($this->model_localisation_language->getLanguages(), 'language_id')
				);
			} catch (\InvalidArgumentException $e) {
				$this->response->setOutput(json_encode(['error' => ['menu_builder' => $this->language->get($e->getMessage())]]));
				return;
			}
		}
		$this->load->model('setting/setting');
		$this->model_setting_setting->editSetting('module_menu_builder', $settings, $id);
		$history->record('menu_builder', $id, $before);
		$json = ['success' => $this->language->get('text_success')];
		if (!empty($post['close'])) {
			$json['redirect'] = $this->url->link('marketplace/extension', 'user_token=' . $this->session->data['user_token'] . '&type=module', true);
		}
		$this->response->setOutput(json_encode($json));
	}
}
