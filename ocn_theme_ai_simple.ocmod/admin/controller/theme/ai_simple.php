<?php
namespace Opencart\Admin\Controller\Extension\OcnThemeAiSimple\Theme;
class AiSimple extends \Opencart\System\Engine\Controller {
	private const THEME_CODE = 'ai_simple';

	private const CORE_THEME = 'basic';

	public function index(): void {
		$this->load->language('extension/ocn_theme_ai_simple/theme/ai_simple');

		$this->document->setTitle($this->language->get('heading_title'));

		if (isset($this->request->get['store_id'])) {
			$store_id = (int)$this->request->get['store_id'];
		} else {
			$store_id = 0;
		}

		$data['breadcrumbs'] = [];

		$data['breadcrumbs'][] = [
			'text' => $this->language->get('text_home'),
			'href' => $this->url->link('common/dashboard', 'user_token=' . $this->session->data['user_token'])
		];

		$data['breadcrumbs'][] = [
			'text' => $this->language->get('text_extension'),
			'href' => $this->url->link('marketplace/extension', 'user_token=' . $this->session->data['user_token'] . '&type=theme')
		];

		$data['breadcrumbs'][] = [
			'text' => $this->language->get('heading_title'),
			'href' => $this->url->link('extension/ocn_theme_ai_simple/theme/ai_simple', 'user_token=' . $this->session->data['user_token'] . '&store_id=' . $store_id)
		];

		$data['save'] = $this->url->link('extension/ocn_theme_ai_simple/theme/ai_simple.save', 'user_token=' . $this->session->data['user_token'] . '&store_id=' . $store_id);
		$data['back'] = $this->url->link('marketplace/extension', 'user_token=' . $this->session->data['user_token'] . '&type=theme');

		$this->load->model('setting/setting');

		$setting_info = $this->model_setting_setting->getSetting('theme_ai_simple', $store_id);

		if (isset($setting_info['theme_ai_simple_status'])) {
			$data['theme_ai_simple_status'] = $setting_info['theme_ai_simple_status'];
		} else {
			$data['theme_ai_simple_status'] = '';
		}

		$data['theme_ai_simple_default'] = $this->model_setting_setting->getValue('config_theme', $store_id) === self::THEME_CODE;

		$sticky = $setting_info['theme_ai_simple_menu_sticky'] ?? null;
		$data['theme_ai_simple_menu_sticky'] = ($sticky === null || $sticky === '' || (string)$sticky === '1') ? '1' : '0';

		$full_width = $setting_info['theme_ai_simple_menu_full_width'] ?? null;
		$data['theme_ai_simple_menu_full_width'] = ((string)$full_width === '1') ? '1' : '0';

		$data['header'] = $this->load->controller('common/header');
		$data['column_left'] = $this->load->controller('common/column_left');
		$data['footer'] = $this->load->controller('common/footer');

		$this->response->setOutput($this->load->view('extension/ocn_theme_ai_simple/theme/ai_simple', $data));
	}

	public function save(): void {
		$this->load->language('extension/ocn_theme_ai_simple/theme/ai_simple');

		if (isset($this->request->get['store_id'])) {
			$store_id = (int)$this->request->get['store_id'];
		} else {
			$store_id = 0;
		}

		$json = [];

		if (!$this->user->hasPermission('modify', 'extension/ocn_theme_ai_simple/theme/ai_simple')) {
			$json['error'] = $this->language->get('error_permission');
		}

		if (!$json) {
			$this->load->model('setting/setting');

			$post = $this->request->post;
			// The form doesn't include combine, and editSetting replaces the whole group.
			$combine = $this->model_setting_setting->getValue('theme_ai_simple_combine', $store_id);
			$post['theme_ai_simple_combine'] = $combine === '1' ? '1' : '0';
			$default = (int)($post['theme_default'] ?? 0) === 1;

			if ($default) {
				$post['theme_ai_simple_status'] = '1';
				$this->writeConfigTheme($store_id, self::THEME_CODE);
			} else {
				$current = (string)$this->model_setting_setting->getValue('config_theme', $store_id);

				if ($current === '' || $current === self::THEME_CODE) {
					$this->writeConfigTheme($store_id, self::CORE_THEME);
				}
			}

			$this->model_setting_setting->editSetting('theme_ai_simple', $post, $store_id);

			$json['success'] = $this->language->get('text_success');
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	private function writeConfigTheme(int $store_id, string $theme): void {
		$query = $this->db->query("SELECT `setting_id` FROM `" . DB_PREFIX . "setting` WHERE `store_id` = '" . (int)$store_id . "' AND `key` = 'config_theme'");

		if ($query->num_rows) {
			$this->model_setting_setting->editValue('config', 'config_theme', $theme, $store_id);

			return;
		}

		$this->db->query("INSERT INTO `" . DB_PREFIX . "setting` SET `store_id` = '" . (int)$store_id . "', `code` = 'config', `key` = 'config_theme', `value` = '" . $this->db->escape($theme) . "', `serialized` = '0'");
	}

	public function install(): void {
		if ($this->user->hasPermission('modify', 'extension/theme')) {
			$startup_data = [
				'code'        => 'ocn_theme_ai_simple',
				'description' => 'AI Simple theme header override',
				'action'      => 'catalog/extension/ocn_theme_ai_simple/startup/plain',
				'status'      => 1,
				'sort_order'  => 2
			];

			$this->load->model('setting/startup');

			$this->model_setting_startup->addStartup($startup_data);
		}
	}

	public function uninstall(): void {
		if ($this->user->hasPermission('modify', 'extension/theme')) {
			$this->load->model('setting/startup');

			$this->model_setting_startup->deleteStartupByCode('ocn_theme_ai_simple');
		}
	}
}
