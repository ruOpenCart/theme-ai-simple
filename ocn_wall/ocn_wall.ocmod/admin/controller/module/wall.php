<?php
namespace Opencart\Admin\Controller\Extension\OcnWall\Module;
/**
 * Class Wall
 *
 * @package Opencart\Admin\Controller\Extension\OcnWall\Module
 */
class Wall extends \Opencart\System\Engine\Controller {
	/**
	 * Index
	 *
	 * @return void
	 */
	public function index(): void {
		$this->load->language('extension/ocn_wall/module/wall');

		$this->document->setTitle($this->language->get('heading_title'));

		$data['breadcrumbs'] = [];

		$data['breadcrumbs'][] = [
			'text' => $this->language->get('text_home'),
			'href' => $this->url->link('common/dashboard', 'user_token=' . $this->session->data['user_token'])
		];

		$data['breadcrumbs'][] = [
			'text' => $this->language->get('text_extension'),
			'href' => $this->url->link('marketplace/extension', 'user_token=' . $this->session->data['user_token'] . '&type=module')
		];

		if (!isset($this->request->get['module_id'])) {
			$data['breadcrumbs'][] = [
				'text' => $this->language->get('heading_title'),
				'href' => $this->url->link('extension/ocn_wall/module/wall', 'user_token=' . $this->session->data['user_token'])
			];
		} else {
			$data['breadcrumbs'][] = [
				'text' => $this->language->get('heading_title'),
				'href' => $this->url->link('extension/ocn_wall/module/wall', 'user_token=' . $this->session->data['user_token'] . '&module_id=' . $this->request->get['module_id'])
			];
		}

		if (!isset($this->request->get['module_id'])) {
			$data['save'] = $this->url->link('extension/ocn_wall/module/wall.save', 'user_token=' . $this->session->data['user_token']);
		} else {
			$data['save'] = $this->url->link('extension/ocn_wall/module/wall.save', 'user_token=' . $this->session->data['user_token'] . '&module_id=' . $this->request->get['module_id']);
		}

		$data['back'] = $this->url->link('marketplace/extension', 'user_token=' . $this->session->data['user_token'] . '&type=module');

		$module_info = [];

		if (isset($this->request->get['module_id'])) {
			$this->load->model('setting/module');

			$module_info = $this->model_setting_module->getModule((int)$this->request->get['module_id']);

			if (!is_array($module_info)) {
				$module_info = [];
			}
		}

		$data['name'] = $module_info['name'] ?? '';
		$data['title'] = (string)($module_info['title'] ?? '');
		$data['limit'] = (int)($module_info['limit'] ?? 0);

		$columns = (int)($module_info['columns'] ?? 4);
		$data['columns'] = in_array($columns, [1, 2, 3, 4, 5, 6], true) ? $columns : 4;

		$data['width'] = (int)($module_info['width'] ?? 300);
		$data['height'] = (int)($module_info['height'] ?? 200);
		$data['status'] = (int)($module_info['status'] ?? 1);

		if (isset($this->request->get['module_id'])) {
			$data['module_id'] = (int)$this->request->get['module_id'];
		} else {
			$data['module_id'] = 0;
		}

		$data['header'] = $this->load->controller('common/header');
		$data['column_left'] = $this->load->controller('common/column_left');
		$data['footer'] = $this->load->controller('common/footer');

		$this->response->setOutput($this->load->view('extension/ocn_wall/module/wall', $data));
	}

	/**
	 * Save
	 *
	 * @return void
	 */
	public function save(): void {
		$this->load->language('extension/ocn_wall/module/wall');

		$json = [];

		if (!$this->user->hasPermission('modify', 'extension/ocn_wall/module/wall')) {
			$json['error']['warning'] = $this->language->get('error_permission');
		}

		$post_info = $this->request->post + [
			'module_id' => 0,
			'name'      => '',
			'title'     => '',
			'limit'     => 0,
			'columns'   => 4,
			'width'     => 0,
			'height'    => 0
		];

		if (!oc_validate_length((string)$post_info['name'], 3, 64)) {
			$json['error']['name'] = $this->language->get('error_name');
		}

		if (oc_strlen(trim((string)$post_info['title'])) > 255) {
			$json['error']['title'] = $this->language->get('error_title');
		}

		$limit = (int)$post_info['limit'];
		$columns = (int)$post_info['columns'];
		$width = (int)$post_info['width'];
		$height = (int)$post_info['height'];

		if ($limit < 0 || $limit > 100) {
			$json['error']['limit'] = $this->language->get('error_limit');
		}

		if (!in_array($columns, [1, 2, 3, 4, 5, 6], true)) {
			$json['error']['columns'] = $this->language->get('error_columns');
		}

		if ($width < 1 || $width > 4000) {
			$json['error']['width'] = $this->language->get('error_width');
		}

		if ($height < 1 || $height > 4000) {
			$json['error']['height'] = $this->language->get('error_height');
		}

		if (!$json) {
			$post_info['name'] = (string)$post_info['name'];
			$post_info['title'] = trim((string)$post_info['title']);
			$post_info['limit'] = $limit;
			$post_info['columns'] = $columns;
			$post_info['width'] = $width;
			$post_info['height'] = $height;
			$post_info['status'] = empty($post_info['status']) ? 0 : 1;
			$post_info['module_id'] = (int)$post_info['module_id'];

			$this->load->model('setting/module');

			if (!$post_info['module_id']) {
				$json['module_id'] = $this->model_setting_module->addModule('ocn_wall.wall', $post_info);
			} else {
				$this->model_setting_module->editModule($post_info['module_id'], $post_info);
			}

			$json['success'] = $this->language->get('text_success');
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}
}
