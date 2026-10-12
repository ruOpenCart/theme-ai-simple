<?php
namespace Opencart\Catalog\Controller\Extension\OcnThemeAiSimple\Theme;

class Menu extends \Opencart\System\Engine\Controller {
	public function save(): void {
		$json = [];
		$key = isset($this->request->post['key']) ? (string)$this->request->post['key'] : '';
		$value = isset($this->request->post['value']) ? (string)$this->request->post['value'] : '';
		$allowed = [
			'theme_ai_simple_menu_sticky'     => true,
			'theme_ai_simple_menu_full_width' => true
		];

		if (!isset($allowed[$key]) || ($value !== '0' && $value !== '1')) {
			$json['error'] = 'Invalid menu setting.';
		} elseif ($this->config->get('config_theme') != 'ai_simple' || !$this->config->get('theme_ai_simple_status')) {
			$json['error'] = 'Theme is not active.';
		}

		if (!$json) {
			$store_id = (int)$this->config->get('config_store_id');
			$this->writeSetting($store_id, $key, $value);
			$this->config->set($key, $value);
			$json['success'] = '1';
			$json['key'] = $key;
			$json['value'] = $value;
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	private function writeSetting(int $store_id, string $key, string $value): void {
		$query = $this->db->query("SELECT `setting_id` FROM `" . DB_PREFIX . "setting` WHERE `store_id` = '" . (int)$store_id . "' AND `key` = '" . $this->db->escape($key) . "'");

		if ($query->num_rows) {
			$this->db->query("UPDATE `" . DB_PREFIX . "setting` SET `code` = 'theme_ai_simple', `value` = '" . $this->db->escape($value) . "', `serialized` = '0' WHERE `store_id` = '" . (int)$store_id . "' AND `key` = '" . $this->db->escape($key) . "'");

			return;
		}

		$this->db->query("INSERT INTO `" . DB_PREFIX . "setting` SET `store_id` = '" . (int)$store_id . "', `code` = 'theme_ai_simple', `key` = '" . $this->db->escape($key) . "', `value` = '" . $this->db->escape($value) . "', `serialized` = '0'");
	}
}
