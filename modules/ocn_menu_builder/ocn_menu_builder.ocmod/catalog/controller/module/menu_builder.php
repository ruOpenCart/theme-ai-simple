<?php
namespace Opencart\Catalog\Controller\Extension\OcnMenuBuilder\Module;

class MenuBuilder extends \Opencart\System\Engine\Controller {
	public function index(array $setting = []): string {
		// OpenCart also invokes the global module without an instance.
		if (empty($setting['nodes'])) return '';
		$this->load->model('extension/ocn_menu_builder/catalog/menu_builder');
		$data = $this->model_extension_ocn_menu_builder_catalog_menu_builder->tree($setting);
		if (!$data) return '';
		$this->load->language('extension/ocn_menu_builder/module/menu_builder');
		return $this->load->view('extension/ocn_menu_builder/module/menu_builder', $data);
	}
}
