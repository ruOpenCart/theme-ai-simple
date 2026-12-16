<?php
namespace Opencart\Admin\Controller\Extension\OcnWall\Module;

use Opencart\System\Library\Extension\OcnThemeAiSimple\ThemeVersion;

require_once DIR_EXTENSION . 'ocn_theme_ai_simple/system/library/theme_version.php';

class Wall extends \Opencart\System\Engine\Controller {
	private const ROUTE = 'extension/ocn_wall/module/wall';
	private const OPTIONS = [
		'source'     => ['root', 'manual', 'children'],
		'sort'       => ['default', 'name_asc', 'name_desc', 'count_desc'],
		'layout'     => ['tiles', 'list', 'carousel', 'circles', 'chips'],
		'image_mode' => ['category', 'custom', 'icon']
	];

	public function index(): void {
		$this->load->language(self::ROUTE);
		$this->document->setTitle($this->language->get('heading_title'));
		$this->load->language('extension/ocn_wall/component/preview_panel');
		$preview = dirname(__DIR__, 2) . '/view/';
		$this->document->addStyle('../extension/ocn_wall/admin/view/stylesheet/wall.css?v=' . filemtime($preview . 'stylesheet/wall.css'));
		$data['editor_version'] = filemtime($preview . 'javascript/wall.js');
		$this->document->addStyle('../extension/ocn_wall/admin/view/stylesheet/preview-panel.css?v=' . filemtime($preview . 'stylesheet/preview-panel.css'));
		$data['preview_version'] = filemtime($preview . 'javascript/preview-panel.js');

		$this->load->model('setting/module');
		$this->load->model('extension/ocn_wall/wall');
		$this->load->model('localisation/language');
		$this->load->model('tool/image');

		$id = (int)($this->request->get['module_id'] ?? 0);
		$setting = $id && $this->model_extension_ocn_wall_wall->isWall($id) ? $this->model_setting_module->getModule($id) : [];
		$token = 'user_token=' . $this->session->data['user_token'];
		$query = $token . ($id ? '&module_id=' . $id : '');
		$data['back'] = $this->url->link('marketplace/extension', $token . '&type=module');
		$data['save'] = $this->url->link(self::ROUTE . '.save', $query);
		$data['breadcrumbs'] = [
			['text' => $this->language->get('text_home'), 'href' => $this->url->link('common/dashboard', $token)],
			['text' => $this->language->get('text_extension'), 'href' => $data['back']],
			['text' => $this->language->get('heading_title'), 'href' => $this->url->link(self::ROUTE, $query)]
		];

		$data['module_id'] = $id;
		$data['lang'] = $this->language->get('code');
		$data['languages'] = [];
		$data['titles'] = [];
		$title = $setting['title'] ?? '';

		foreach ($this->model_localisation_language->getLanguages() as $language) {
			$base = $language['extension'] ? 'extension/' . $language['extension'] . '/' : '';
			$language['image'] = HTTP_CATALOG . $base . 'catalog/language/' . $language['code'] . '/' . $language['code'] . '.png';
			$data['languages'][] = $language;
			$language_id = (int)$language['language_id'];
			$data['titles'][$language_id] = is_array($title) ? ($title[$language_id] ?? '') : $title;
		}

		$defaults = ['name' => '', 'parent_id' => 0, 'category_ids' => [], 'limit' => 0, 'width' => 300, 'height' => 200, 'status' => 1, 'show_count' => 0, 'hide_empty' => 0];
		foreach ($defaults as $key => $default) {
			$data[$key] = $setting[$key] ?? $default;
		}

		foreach (self::OPTIONS as $key => $options) {
			$data[$key] = $setting[$key] ?? $options[0];
		}

		foreach ($this->columns($setting) as $size => $count) {
			$data['columns_' . $size] = $count;
		}

		$data['placeholder'] = $this->model_tool_image->resize('no_image.png', 120, 120);
		$categories = $this->model_extension_ocn_wall_wall->getCategories(true);
		$data['categories'] = [];

		foreach ($categories as $category_id => $category) {
			$names = [$category_id => $category['name']];
			$parent_id = (int)$category['parent_id'];
			while (isset($categories[$parent_id]) && !isset($names[$parent_id])) {
				$names[$parent_id] = $categories[$parent_id]['name'];
				$parent_id = (int)$categories[$parent_id]['parent_id'];
			}

			$category['path'] = implode(' › ', array_reverse($names));
			$category['thumb'] = $category['image'] && $category['image'] !== 'no_image.png' ? HTTP_CATALOG . 'image/' . $category['image'] : '';
			$category['custom'] = $setting['images'][$category_id] ?? '';
			$category['custom_thumb'] = $category['custom'] ? $this->model_tool_image->resize($category['custom'], 120, 120) : '';
			$category['icon'] = $setting['icons'][$category_id] ?? '';
			$data['categories'][] = $category;
		}

		$data['theme_package_version'] = ThemeVersion::get();

		$history_view = DIR_EXTENSION . 'ocn_theme_ai_simple/admin/view/';
		$this->load->language('extension/ocn_theme_ai_simple/component/settings_history');
		$data['settings_history_url'] = $this->url->link('extension/ocn_wall/module/wall.settingsHistory', 'user_token=' . $this->session->data['user_token']);
		$data['settings_history_version'] = filemtime($history_view . 'javascript/settings-history.js');
		$this->document->addStyle('../extension/ocn_theme_ai_simple/admin/view/stylesheet/settings-history.css?v=' . filemtime($history_view . 'stylesheet/settings-history.css'));

		$data['header'] = $this->load->controller('common/header');
		$data['column_left'] = $this->load->controller('common/column_left');
		$data['footer'] = $this->load->controller('common/footer');
		$this->response->setOutput($this->load->view(self::ROUTE, $data));
	}

	public function settingsHistory(): void {
		$this->load->model('extension/ocn_theme_ai_simple/settings_history');
		$this->model_extension_ocn_theme_ai_simple_settings_history->handle('wall');
	}

	public function save(): void {
		$this->load->language(self::ROUTE);
		$this->load->model('extension/ocn_wall/wall');
		$post = $this->request->post;
		$id = (int)($this->request->get['module_id'] ?? $post['module_id'] ?? 0);
		$this->response->addHeader('Content-Type: application/json');

		if (!$this->user->hasPermission('modify', self::ROUTE) || ($id && !$this->model_extension_ocn_wall_wall->isWall($id))) {
			$this->response->setOutput(json_encode(['error' => ['warning' => $this->language->get('error_permission')]]));
			return;
		}

		$errors = [];
		$setting = ['module_id' => $id, 'name' => trim((string)($post['name'] ?? '')), 'title' => [], 'images' => [], 'icons' => []];
		if (!oc_validate_length($setting['name'], 3, 64)) {
			$errors['name'] = $this->language->get('error_name');
		}

		$this->load->model('localisation/language');
		$title = $post['title'] ?? '';
		foreach ($this->model_localisation_language->getLanguages() as $language) {
			$language_id = (int)$language['language_id'];
			$value = trim((string)(is_array($title) ? ($title[$language_id] ?? '') : $title));
			if (oc_strlen($value) > 255) {
				$errors['title[' . $language_id . ']'] = $this->language->get('error_title');
			} elseif ($value !== '') {
				$setting['title'][$language_id] = $value;
			}
		}

		foreach (self::OPTIONS as $key => $options) {
			$value = $post[$key] ?? $options[0];
			if (!in_array($value, $options, true)) {
				$errors[$key] = $this->language->get('error_option');
			}
			$setting[$key] = $value;
		}

		foreach (['status', 'show_count', 'hide_empty'] as $key) {
			$setting[$key] = (int)!empty($post[$key]);
		}

		$ranges = ['width' => [1, 4000], 'height' => [1, 4000], 'limit' => [0, 100]];
		foreach ($this->columns($post) as $size => $default) {
			$key = 'columns_' . $size;
			$ranges[$key] = [1, 6];
			$post[$key] ??= $default;
		}

		foreach ($ranges as $key => [$min, $max]) {
			$value = filter_var($post[$key] ?? 0, FILTER_VALIDATE_INT);
			if ($value === false || $value < $min || $value > $max) {
				$errors[$key] = $this->language->get('error_range') . ' (' . $min . '–' . $max . ')';
			}
			$setting[$key] = $value;
		}

		$categories = $this->model_extension_ocn_wall_wall->getCategories();
		$setting['parent_id'] = (int)($post['parent_id'] ?? 0);
		if ($setting['source'] === 'children' && empty($categories[$setting['parent_id']]['status'])) {
			$errors['parent_id'] = $this->language->get('error_parent');
		}

		$ids = array_unique(array_map('intval', (array)($post['category_ids'] ?? [])));
		$setting['category_ids'] = array_values(array_intersect($ids, array_keys($categories)));
		if ($setting['source'] === 'manual' && !$setting['category_ids']) {
			$errors['category_ids'] = $this->language->get('error_categories');
		}

		$this->load->model('tool/image');
		foreach ((array)($post['images'] ?? []) as $category_id => $image) {
			if (!isset($categories[$category_id]) || !$image) {
				continue;
			}
			if (!is_string($image) || !str_starts_with($image, 'catalog/') || str_contains($image, '..') || !$this->model_tool_image->resize($image, 120, 120)) {
				$errors['images'] = $this->language->get('error_image');
				break;
			}
			$setting['images'][$category_id] = $image;
		}

		foreach ((array)($post['icons'] ?? []) as $category_id => $icon) {
			if (isset($categories[$category_id]) && is_string($icon) && preg_match('/^[a-z0-9-]{1,64}$/D', $icon)) {
				$setting['icons'][$category_id] = $icon;
			}
		}

		if ($errors) {
			$this->response->setOutput(json_encode(['error' => $errors]));
			return;
		}

		$this->load->model('setting/module');
		$this->load->model('extension/ocn_theme_ai_simple/settings_history');
		$before = $this->model_extension_ocn_theme_ai_simple_settings_history->read('wall', $id);
		if ($id) {
			$this->model_setting_module->editModule($id, $setting);
		} else {
			$id = $this->model_setting_module->addModule('ocn_wall.wall', $setting);
		}

		$this->model_extension_ocn_theme_ai_simple_settings_history->record('wall', $id, $before);
		$json = ['module_id' => $id, 'success' => $this->language->get('text_success')];
		if (!empty($post['close'])) {
			$json['redirect'] = $this->url->link('marketplace/extension', 'user_token=' . $this->session->data['user_token'] . '&type=module', true);
		}

		$this->response->setOutput(json_encode($json));
	}

	private function columns(array $setting): array {
		// Legacy "columns" used fewer tiles on phones and tablets.
		$n = max(1, min(6, (int)($setting['columns'] ?? 4)));
		$columns = [
			'sm' => $n <= 2 ? 1 : 2,
			'md' => $n > 4 ? 3 : $n,
			'lg' => $n,
			'xl' => $n,
			'xxl' => $n
		];

		foreach ($columns as $size => $default) {
			$columns[$size] = max(1, min(6, (int)($setting['columns_' . $size] ?? $default)));
		}

		return $columns;
	}
}
