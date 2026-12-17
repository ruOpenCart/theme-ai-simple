<?php
namespace Opencart\Admin\Controller\Extension\OcnFooter\Module;

use Opencart\System\Library\Extension\OcnFooter\FooterLink;
use Opencart\System\Library\Extension\OcnThemeAiSimple\ThemeVersion;

require_once dirname(__DIR__, 3) . '/system/library/footer_link.php';
require_once DIR_EXTENSION . 'ocn_theme_ai_simple/system/library/theme_version.php';

class Footer extends \Opencart\System\Engine\Controller {
	private const ROUTE = 'extension/ocn_footer/module/footer';
	private const SECTIONS = ['about', 'information', 'service', 'extra', 'account', 'contacts'];
	private const FIELDS = ['about_title' => 100, 'about' => 1000, 'link_title' => 100, 'link' => 1024, 'contacts_title' => 100, 'copyright' => 250];

	public function index(): void {
		$this->load->language(self::ROUTE);
		$this->load->language('extension/ocn_footer/component/preview_panel');
		$this->document->setTitle($this->language->get('heading_title'));
		$view = dirname(__DIR__, 2) . '/view/';
		foreach (['footer' => 'editor', 'preview-panel' => 'preview'] as $file => $key) {
			$this->document->addStyle('../extension/ocn_footer/admin/view/stylesheet/' . $file . '.css?v=' . filemtime($view . 'stylesheet/' . $file . '.css'));
			$data[$key . '_version'] = filemtime($view . 'javascript/' . $file . '.js');
		}

		$this->load->model('setting/module');
		$this->load->model('extension/ocn_footer/footer');
		$this->load->model('localisation/language');
		$id = (int)($this->request->get['module_id'] ?? 0);
		$setting = $id && $this->model_extension_ocn_footer_footer->isFooter($id) ? $this->model_setting_module->getModule($id) : [];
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
		$data['sections'] = $setting['sections'] ?? ['information', 'service', 'extra', 'account'];
		$data['section_order'] = array_unique(array_merge($data['sections'], self::SECTIONS));
		$data['fields'] = self::FIELDS;
		$data['description'] = $setting['description'] ?? [];
		$data['logo'] = $setting['logo'] ?? 0;
		$data['store_name'] = $this->config->get('config_name');
		$data['store_logo'] = HTTP_CATALOG . 'image/' . $this->config->get('config_logo');
		$data['lang'] = $this->language->get('code');
		$data['languages'] = [];
		foreach ($this->model_localisation_language->getLanguages() as $language) {
			$base = $language['extension'] ? 'extension/' . $language['extension'] . '/' : '';
			$language['image'] = HTTP_CATALOG . $base . 'catalog/language/' . $language['code'] . '/' . $language['code'] . '.png';
			$data['languages'][] = $language;
		}
		$data['theme_package_version'] = ThemeVersion::get();
		$history_view = DIR_EXTENSION . 'ocn_theme_ai_simple/admin/view/';
		$this->load->language('extension/ocn_theme_ai_simple/component/settings_history');
		$data['settings_history_url'] = $this->url->link('extension/ocn_footer/module/footer.settingsHistory', 'user_token=' . $this->session->data['user_token']);
		$data['settings_history_version'] = filemtime($history_view . 'javascript/settings-history.js');
		$this->document->addStyle('../extension/ocn_theme_ai_simple/admin/view/stylesheet/settings-history.css?v=' . filemtime($history_view . 'stylesheet/settings-history.css'));

		$data['header'] = $this->load->controller('common/header');
		$data['column_left'] = $this->load->controller('common/column_left');
		$data['footer'] = $this->load->controller('common/footer');
		$this->response->setOutput($this->load->view(self::ROUTE, $data));
	}

	public function settingsHistory(): void {
		$this->load->model('extension/ocn_theme_ai_simple/settings_history');
		$this->model_extension_ocn_theme_ai_simple_settings_history->handle('footer');
	}

	public function save(): void {
		$this->load->language(self::ROUTE);
		$this->load->model('extension/ocn_footer/footer');
		$this->response->addHeader('Content-Type: application/json');
		$post = $this->request->post;
		$id = (int)($this->request->get['module_id'] ?? $post['module_id'] ?? 0);
		if (!$this->user->hasPermission('modify', self::ROUTE) || ($id && !$this->model_extension_ocn_footer_footer->isFooter($id))) {
			$this->response->setOutput(json_encode(['error' => ['warning' => $this->language->get('error_permission')]]));
			return;
		}

		$errors = [];
		$setting = [
			'name' => $this->value($post['name'] ?? ''),
			'status' => (int)!empty($post['status']),
			'sections' => [],
			'logo' => (int)!empty($post['logo']),
			'description' => []
		];

		if (!oc_validate_length($this->decode($setting['name']), 3, 64)) {
			$errors['name'] = $this->language->get('error_name');
		}

		foreach (is_array($post['sections'] ?? null) ? $post['sections'] : [] as $section) {
			if (in_array($section, self::SECTIONS, true) && !in_array($section, $setting['sections'], true)) {
				$setting['sections'][] = $section;
			}
		}

		$this->load->model('localisation/language');
		foreach ($this->model_localisation_language->getLanguages() as $language) {
			$id_language = (int)$language['language_id'];
			foreach (self::FIELDS as $field => $limit) {
				$value = $this->value($post['description'][$id_language][$field] ?? '');
				$plain = $this->decode($value);
				$key = 'description[' . $id_language . '][' . $field . ']';
				if (oc_strlen($plain) > $limit) {
					$errors[$key] = sprintf($this->language->get('error_length'), $limit);
				} elseif ($field === 'link' && !FooterLink::valid($plain)) {
					$errors[$key] = $this->language->get('error_link');
				}
				$setting['description'][$id_language][$field] = $value;
			}
		}

		if ($errors) {
			$this->response->setOutput(json_encode(['error' => $errors]));
			return;
		}

		$this->load->model('setting/module');
		$this->load->model('extension/ocn_theme_ai_simple/settings_history');
		$before = $this->model_extension_ocn_theme_ai_simple_settings_history->read('footer', $id);
		if ($id) {
			$this->model_setting_module->editModule($id, $setting);
		} else {
			$id = $this->model_setting_module->addModule('ocn_footer.footer', $setting);
		}
		$this->model_extension_ocn_theme_ai_simple_settings_history->record('footer', $id, $before);
		$json = ['module_id' => $id, 'success' => $this->language->get('text_success')];
		if (!empty($post['close'])) {
			$json['redirect'] = $this->url->link('marketplace/extension', 'user_token=' . $this->session->data['user_token'] . '&type=module', true);
		}
		$this->response->setOutput(json_encode($json));
	}

	private function value(mixed $value): string {
		return is_string($value) ? trim($value) : '';
	}

	private function decode(string $value): string {
		return html_entity_decode($value, ENT_QUOTES, 'UTF-8');
	}
}
