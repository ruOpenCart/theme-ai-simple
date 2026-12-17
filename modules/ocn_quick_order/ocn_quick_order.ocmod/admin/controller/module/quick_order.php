<?php
namespace Opencart\Admin\Controller\Extension\OcnQuickOrder\Module;

use Opencart\System\Library\Extension\OcnThemeAiSimple\ThemeVersion;

require_once DIR_EXTENSION . 'ocn_theme_ai_simple/system/library/theme_version.php';

class QuickOrder extends \Opencart\System\Engine\Controller {
	private const ROUTE = 'extension/ocn_quick_order/module/quick_order';

	private function storeId(): int {
		$id = filter_var($this->request->get['store_id'] ?? 0, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => 2147483647]]);
		if ($id === false) return -1;
		if ($id === 0) return 0;
		$this->load->model('setting/store');
		return $this->model_setting_store->getStore($id) ? $id : -1;
	}

	public function install(): void {
		if (!$this->user->hasPermission('modify', 'extension/module')) return;
		$this->load->model('extension/ocn_quick_order/quick_order');
		$this->model_extension_ocn_quick_order_quick_order->ensureTable();
		$this->model_extension_ocn_quick_order_quick_order->ensureCallbackStatus();
	}

	public function index(): void {
		$this->load->language(self::ROUTE);
		$this->load->language('extension/ocn_theme_ai_simple/component/preview_panel');
		$this->load->language('extension/ocn_theme_ai_simple/component/settings_history');
		$this->document->setTitle($this->language->get('heading_title'));
		$id = $this->storeId();
		$token = 'user_token=' . $this->session->data['user_token'];
		$query = $token . '&store_id=' . $id;
		$data['back'] = $this->url->link('marketplace/extension', $token . '&type=module');
		if ($id < 0) {
			$this->session->data['error'] = $this->language->get('error_store');
			$this->response->redirect($data['back']);
			return;
		}

		$view = DIR_EXTENSION . 'ocn_theme_ai_simple/admin/view/';
		foreach (['quick_order' => 'editor', 'preview-panel' => 'preview', 'settings-history' => 'settings_history'] as $file => $key) {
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
		$data['theme_package_version'] = ThemeVersion::get();
		$this->load->model('setting/store');
		$data['store_id'] = $id;
		$stores = array_merge([['store_id' => 0, 'name' => $this->language->get('text_default')]], $this->model_setting_store->getStores());
		foreach ($stores as $store) {
			$data['stores'][] = [
				'store_id' => (int)$store['store_id'],
				'name' => html_entity_decode($store['name'], ENT_QUOTES, 'UTF-8'),
				'href' => $this->url->link(self::ROUTE, $token . '&store_id=' . (int)$store['store_id'])
			];
		}

		$this->load->model('setting/setting');
		$settings = $this->model_setting_setting->getSetting('module_quick_order', $id);
		$this->load->model('extension/ocn_quick_order/quick_order');
		$data['choices'] = $this->model_extension_ocn_quick_order_quick_order->choices($id);
		$data['status'] = !empty($settings['module_quick_order_status']);
		$data['order_status_id'] = (int)($settings['module_quick_order_order_status_id'] ?? $data['choices']['default_status']);
		$data['information_id'] = (int)($settings['module_quick_order_information_id'] ?? 0);
		$data['header'] = $this->load->controller('common/header');
		$data['column_left'] = $this->load->controller('common/column_left');
		$data['footer'] = $this->load->controller('common/footer');
		$this->response->setOutput($this->load->view(self::ROUTE, $data));
	}

	private function allowed(): bool {
		$this->load->language(self::ROUTE);
		$this->response->addHeader('Content-Type: application/json');
		$this->response->addHeader('Cache-Control: no-store');
		$token = $this->request->get['user_token'] ?? '';
		if (($this->request->server['REQUEST_METHOD'] ?? '') !== 'POST' || !is_string($token) || !$token
			|| !hash_equals($this->session->data['user_token'] ?? '', $token)
			|| !$this->user->hasPermission('access', self::ROUTE) || !$this->user->hasPermission('modify', self::ROUTE)) {
			$this->response->setOutput(json_encode(['error' => ['warning' => $this->language->get('error_permission')]]));
			return false;
		}
		return true;
	}

	public function settingsHistory(): void {
		if (!$this->allowed()) return;
		$id = $this->storeId();
		if ($id < 0 || (string)$id !== ($this->request->post['id'] ?? null)) {
			$this->response->setOutput(json_encode(['error' => $this->language->get('error_store')]));
			return;
		}
		$this->load->model('extension/ocn_theme_ai_simple/settings_history');
		$this->model_extension_ocn_theme_ai_simple_settings_history->handle('quick_order');
	}

	public function save(): void {
		if (!$this->allowed()) return;
		$id = $this->storeId();
		$post = $this->request->post;
		if ($id < 0) {
			$this->response->setOutput(json_encode(['error' => ['warning' => $this->language->get('error_store')]]));
			return;
		}
		$settings = [
			'module_quick_order_status' => $post['module_quick_order_status'] ?? null,
			'module_quick_order_order_status_id' => $post['module_quick_order_order_status_id'] ?? 0,
			'module_quick_order_information_id' => $post['module_quick_order_information_id'] ?? 0
		];
		$this->load->model('extension/ocn_quick_order/quick_order');
		$model = $this->model_extension_ocn_quick_order_quick_order;
		$errors = $model->validate($settings, $id);
		if ($errors) {
			$this->response->setOutput(json_encode(['error' => $errors]));
			return;
		}
		$model->ensureTable();
		$this->load->model('extension/ocn_theme_ai_simple/settings_history');
		$history = $this->model_extension_ocn_theme_ai_simple_settings_history;
		$before = $history->read('quick_order', $id);
		$this->load->model('setting/setting');
		$this->model_setting_setting->editSetting('module_quick_order', $settings, $id);
		$history->record('quick_order', $id, $before);
		$json = ['success' => $this->language->get('text_success')];
		if (!empty($post['close'])) {
			$json['redirect'] = $this->url->link('marketplace/extension', 'user_token=' . $this->session->data['user_token'] . '&type=module', true);
		}
		$this->response->setOutput(json_encode($json));
	}
}
