<?php
namespace Opencart\Admin\Controller\Extension\OcnBenefits\Module;

use Opencart\System\Library\Extension\OcnThemeAiSimple\ThemeVersion;
use Opencart\System\Library\Extension\OcnBenefits\Benefits as BenefitRules;

require_once dirname(__DIR__, 3) . '/system/library/benefits.php';

require_once DIR_EXTENSION . 'ocn_theme_ai_simple/system/library/theme_version.php';

class Benefits extends \Opencart\System\Engine\Controller {
	private const ROUTE = 'extension/ocn_benefits/module/benefits';


	public function index(): void {
		$this->load->language(self::ROUTE);
		$this->load->language('extension/ocn_benefits/component/preview_panel');
		$this->document->setTitle($this->language->get('heading_title'));
		$view = dirname(__DIR__, 2) . '/view/';
		foreach (['benefits' => 'editor', 'preview-panel' => 'preview'] as $file => $key) {
			$this->document->addStyle('../extension/ocn_benefits/admin/view/stylesheet/' . $file . '.css?v=' . filemtime($view . 'stylesheet/' . $file . '.css'));
			$data[$key . '_version'] = filemtime($view . 'javascript/' . $file . '.js');
		}

		$this->load->model('setting/module');
		$this->load->model('extension/ocn_benefits/benefits');
		$this->load->model('localisation/language');
		$id = (int)($this->request->get['module_id'] ?? 0);
		$setting = $id && $this->model_extension_ocn_benefits_benefits->isBenefits($id) ? $this->model_setting_module->getModule($id) : [];
		$token = 'user_token=' . $this->session->data['user_token'];
		$query = $token . ($id ? '&module_id=' . $id : '');
		$data['save'] = $this->url->link(self::ROUTE . '.save', $query);
		$data['back'] = $this->url->link('marketplace/extension', $token . '&type=module');
		$data['breadcrumbs'] = [
			['text' => $this->language->get('text_home'), 'href' => $this->url->link('common/dashboard', $token)],
			['text' => $this->language->get('text_extension'), 'href' => $data['back']],
			['text' => $this->language->get('heading_title'), 'href' => $this->url->link(self::ROUTE, $query)]
		];

		$data['module_id'] = $id;
		$data['status'] = $setting['status'] ?? 1;
		$data['name'] = $setting['name'] ?? '';
		$data['titles'] = $setting['title'] ?? [];
		$data['layout'] = $setting['layout'] ?? 'cards';
		$data['columns'] = BenefitRules::columns($setting);
		$data['column_limits'] = BenefitRules::COLUMNS;
		$data['items'] = $setting['items'] ?? [['icon' => 'truck', 'description' => []]];
		usort($data['items'], static fn($a, $b) => ($a['sort_order'] ?? 0) <=> ($b['sort_order'] ?? 0));
		$this->load->model('tool/image');
		$data['placeholder'] = $this->model_tool_image->resize('no_image.png', 96, 96);
		foreach ($data['items'] as &$item) {
			$item['thumb'] = $this->thumbnail($item['image'] ?? '');
			if (!$item['thumb']) {
				$item['image'] = '';
			}
		}
		unset($item);
		$data['lang'] = $this->language->get('code');
		$data['languages'] = [];
		foreach ($this->model_localisation_language->getLanguages() as $language) {
			$base = $language['extension'] ? 'extension/' . $language['extension'] . '/' : '';
			$language['image'] = HTTP_CATALOG . $base . 'catalog/language/' . $language['code'] . '/' . $language['code'] . '.png';
			$data['languages'][] = $language;
		}
		$this->load->language(self::ROUTE, 'alternate', $data['lang'] === 'ru-ru' ? 'en-gb' : 'ru-ru');
		foreach (BenefitRules::ICONS as $icon) {
			$data['aliases'][$icon] = $this->language->get('alternate_icon_' . str_replace('-', '_', $icon));
			$data['icons'][$icon] = $this->language->get('icon_' . str_replace('-', '_', $icon));
		}

		$data['theme_package_version'] = ThemeVersion::get();
		$history_view = DIR_EXTENSION . 'ocn_theme_ai_simple/admin/view/';
		$this->load->language('extension/ocn_theme_ai_simple/component/settings_history');
		$data['settings_history_url'] = $this->url->link('extension/ocn_benefits/module/benefits.settingsHistory', 'user_token=' . $this->session->data['user_token']);
		$data['settings_history_version'] = filemtime($history_view . 'javascript/settings-history.js');
		$this->document->addStyle('../extension/ocn_theme_ai_simple/admin/view/stylesheet/settings-history.css?v=' . filemtime($history_view . 'stylesheet/settings-history.css'));

		$data['header'] = $this->load->controller('common/header');
		$data['column_left'] = $this->load->controller('common/column_left');
		$data['footer'] = $this->load->controller('common/footer');
		$this->response->setOutput($this->load->view(self::ROUTE, $data));
	}

	public function settingsHistory(): void {
		$this->load->model('extension/ocn_theme_ai_simple/settings_history');
		$this->model_extension_ocn_theme_ai_simple_settings_history->handle('benefits');
	}

	public function save(): void {
		$this->load->language(self::ROUTE);
		$this->load->model('extension/ocn_benefits/benefits');
		$this->response->addHeader('Content-Type: application/json');
		$post = $this->request->post;
		$id = (int)($this->request->get['module_id'] ?? $post['module_id'] ?? 0);
		if (!$this->user->hasPermission('modify', self::ROUTE) || ($id && !$this->model_extension_ocn_benefits_benefits->isBenefits($id))) {
			$this->response->setOutput(json_encode(['error' => ['warning' => $this->language->get('error_permission')]]));
			return;
		}

		$errors = [];
		$setting = [
			'name' => $this->value($post['name'] ?? ''),
			'status' => (int)!empty($post['status']),
			'layout' => $post['layout'] ?? 'cards',
			'title' => [],
			'items' => []
		];

		if (!oc_validate_length($this->decode($setting['name']), 3, 64)) {
			$errors['name'] = $this->language->get('error_name');
		}
		if (!in_array($setting['layout'], ['cards', 'product'], true)) {
			$errors['layout'] = $this->language->get('error_layout');
		}
		foreach (BenefitRules::COLUMNS as $size => $max) {
			$key = 'columns_' . $size;
			$value = filter_var($post[$key] ?? 0, FILTER_VALIDATE_INT);
			if ($value === false || $value < 0 || $value > $max) {
				$errors[$key] = $this->language->get('error_columns');
			}
			$setting[$key] = $value;
		}

		$this->load->model('localisation/language');
		$languages = array_column($this->model_localisation_language->getLanguages(), 'language_id');
		foreach ($languages as $language) {
			$title = $this->value($post['title'][$language] ?? '');
			if (oc_strlen($this->decode($title)) > 120) {
				$errors['title[' . $language . ']'] = $this->language->get('error_title');
			}
			$setting['title'][$language] = $title;
		}

		$items = is_array($post['items'] ?? null) ? array_values($post['items']) : [];
		if (!$items || (isset($post['item_count']) && count($items) !== (int)$post['item_count'])) {
			$errors['items'] = $this->language->get('error_items');
		}
		$this->load->model('tool/image');
		foreach ($items as $index => $item) {
			$key = 'items[' . $index . ']';
			$icon = $item['icon'] ?? '';
			if (!in_array($icon, BenefitRules::ICONS, true)) {
				$errors[$key . '[icon]'] = $this->language->get('error_icon');
			}
			$image = $this->value($item['image'] ?? '');
			if ($image !== '' && !$this->thumbnail($image)) {
				$errors[$key . '[image]'] = $this->language->get('error_image');
			}

			$description = [];
			foreach ($languages as $language) {
				$prefix = $key . '[description][' . $language . ']';
				$values = $item['description'][$language] ?? [];
				$title = $this->value($values['title'] ?? '');
				$text = $this->value($values['text'] ?? '');
				$link = $this->value($values['link'] ?? '');
				if ($title === '' && $text === '' && $link === '') {
					continue;
				}
				if ($title === '' || oc_strlen($this->decode($title)) > 120) {
					$errors[$prefix . '[title]'] = $this->language->get('error_item_title');
				}
				if (oc_strlen($this->decode($text)) > 500) {
					$errors[$prefix . '[text]'] = $this->language->get('error_text');
				}
				if ($link !== '' && !BenefitRules::validLink($link)) {
					$errors[$prefix . '[link]'] = $this->language->get('error_link');
				}
				$description[$language] = compact('title', 'text', 'link');
			}

			if (!$description) {
				$errors[$key . '[description][' . $languages[0] . '][title]'] = $this->language->get('error_item_title');
			}
			$setting['items'][] = ['icon' => $icon, 'image' => $image, 'sort_order' => $index, 'description' => $description];
		}

		if ($errors) {
			$this->response->setOutput(json_encode(['error' => $errors]));
			return;
		}

		$this->load->model('setting/module');
		$this->load->model('extension/ocn_theme_ai_simple/settings_history');
		$before = $this->model_extension_ocn_theme_ai_simple_settings_history->read('benefits', $id);
		if ($id) {
			$this->model_setting_module->editModule($id, $setting);
		} else {
			$id = $this->model_setting_module->addModule('ocn_benefits.benefits', $setting);
		}
		$this->model_extension_ocn_theme_ai_simple_settings_history->record('benefits', $id, $before);
		$json = ['module_id' => $id, 'success' => $this->language->get('text_success')];
		if (!empty($post['close'])) {
			$json['redirect'] = $this->url->link('marketplace/extension', 'user_token=' . $this->session->data['user_token'] . '&type=module', true);
		}
		$this->response->setOutput(json_encode($json));
	}

	private function thumbnail(string $image): string {
		return BenefitRules::validImage($image) ? $this->model_tool_image->resize($image, 96, 96) : '';
	}

	private function value(mixed $value): string {
		return is_string($value) ? trim($value) : '';
	}

	private function decode(string $value): string {
		return html_entity_decode($value, ENT_QUOTES, 'UTF-8');
	}
}
