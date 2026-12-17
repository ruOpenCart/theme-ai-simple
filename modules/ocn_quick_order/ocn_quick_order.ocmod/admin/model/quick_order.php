<?php
namespace Opencart\Admin\Model\Extension\OcnQuickOrder;

class QuickOrder extends \Opencart\System\Engine\Model {
	private const CALLBACK_EN = 'Awaiting callback';
	private const CALLBACK_RU = 'Ожидает звонка';

	// Store this global ID separately from per-store module backups. A merchant may rename the status.
	public function ensureCallbackStatus(): void {
		$this->load->model('setting/setting');
		$known = (int)$this->model_setting_setting->getValue('ocn_quick_order_callback_status_id');
		if ($known && $this->db->query("SELECT order_status_id FROM " . DB_PREFIX . "order_status WHERE order_status_id=$known LIMIT 1")->num_rows) return;

		$id = (int)($this->db->query("SELECT order_status_id FROM " . DB_PREFIX . "order_status
			WHERE name IN ('" . self::CALLBACK_EN . "', '" . self::CALLBACK_RU . "') ORDER BY order_status_id LIMIT 1")->row['order_status_id'] ?? 0);
		if (!$id) {
			$this->load->model('localisation/language');
			$this->load->model('localisation/order_status');
			$descriptions = [];
			foreach ($this->model_localisation_language->getLanguages() as $language) {
				$descriptions[(int)$language['language_id']] = ['name' => str_starts_with($language['code'], 'ru') ? self::CALLBACK_RU : self::CALLBACK_EN];
			}
			$id = (int)$this->model_localisation_order_status->addOrderStatus(['order_status' => $descriptions]);
		}
		if ($id) $this->model_setting_setting->editSetting('ocn_quick_order_callback', ['ocn_quick_order_callback_status_id' => $id]);
	}

	public function ensureTable(): void {
		$this->db->query("CREATE TABLE IF NOT EXISTS " . DB_PREFIX . "ocn_quick_order (
			request_key CHAR(64) NOT NULL PRIMARY KEY,
			store_id INT UNSIGNED NOT NULL,
			product_id INT UNSIGNED NOT NULL,
			order_id INT UNSIGNED NOT NULL DEFAULT 0,
			information_id INT UNSIGNED NOT NULL,
			ip_hash CHAR(64) NOT NULL,
			phone_hash CHAR(64) NOT NULL,
			date_added DATETIME NOT NULL,
			KEY by_ip (store_id,ip_hash,date_added),
			KEY by_phone (store_id,phone_hash,date_added),
			KEY by_date (date_added)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
	}

	public function choices(int $storeId): array {
		$this->load->model('setting/setting');
		$this->load->model('localisation/order_status');
		$config = $storeId ? $this->model_setting_setting->getSetting('config', $storeId) : [];
		// Match the effective processing and completion settings of the selected storefront.
		$excluded = array_map('intval', array_merge(
			(array)($config['config_processing_status'] ?? $this->config->get('config_processing_status')),
			(array)($config['config_complete_status'] ?? $this->config->get('config_complete_status'))
		));
		$statuses = [];
		foreach ($this->model_localisation_order_status->getOrderStatuses() as $row) {
			$id = (int)$row['order_status_id'];
			if ($id > 0 && !in_array($id, $excluded, true)) {
				$statuses[$id] = html_entity_decode($row['name'], ENT_QUOTES, 'UTF-8');
			}
		}
		$default = (int)$this->model_setting_setting->getValue('ocn_quick_order_callback_status_id');
		if (!isset($statuses[$default])) $default = (int)($config['config_order_status_id'] ?? $this->config->get('config_order_status_id'));
		$language = (int)$this->config->get('config_language_id');
		$rows = $this->db->query("SELECT i.information_id, d.title FROM " . DB_PREFIX . "information i
			JOIN " . DB_PREFIX . "information_to_store s ON s.information_id=i.information_id AND s.store_id=$storeId
			JOIN " . DB_PREFIX . "information_description d ON d.information_id=i.information_id AND d.language_id=$language
			WHERE i.status=1 AND TRIM(d.title)<>'' AND TRIM(d.description)<>'' ORDER BY d.title")->rows;
		$articles = [];
		foreach ($rows as $row) $articles[(int)$row['information_id']] = html_entity_decode($row['title'], ENT_QUOTES, 'UTF-8');

		return [
			'order_status_id' => $statuses,
			'information_id' => $articles,
			'default_status' => isset($statuses[$default]) ? $default : 0
		];
	}

	// Shared by the editor and the settings history when restoring a backup.
	public function validate(array $settings, int $storeId): array {
		if (!$settings) return [];
		$status = $settings['module_quick_order_status'] ?? null;
		if (!in_array($status, [0, 1, '0', '1'], true)) {
			return ['warning' => $this->language->get('error_save')];
		}
		$errors = [];
		$choices = $this->choices($storeId);
		foreach (['order_status_id', 'information_id'] as $key) {
			$value = $settings['module_quick_order_' . $key] ?? 0;
			if (!$status && in_array($value, [0, '0'], true)) continue;
			if ((!is_int($value) && !is_string($value)) || !isset($choices[$key][$value])) {
				$errors[$key] = $this->language->get('error_' . $key);
			}
		}
		return $errors;
	}
}
