<?php
namespace Opencart\Admin\Model\Extension\OcnThemeAiSimple;

class RestockSetup extends \Opencart\System\Engine\Model {
	private const CODE = 'ocn_restock';

	public function install(): void {
		$this->db->query("CREATE TABLE IF NOT EXISTS " . DB_PREFIX . "ocn_restock (
			restock_id INT UNSIGNED NOT NULL AUTO_INCREMENT,
			store_id INT UNSIGNED NOT NULL,
			product_id INT UNSIGNED NOT NULL,
			language VARCHAR(32) NOT NULL,
			email VARCHAR(254) NOT NULL,
			options TEXT NOT NULL,
			request_key CHAR(64) CHARACTER SET ascii NULL,
			token_hash CHAR(64) CHARACTER SET ascii NOT NULL,
			ip_hash CHAR(64) CHARACTER SET ascii NOT NULL,
			status VARCHAR(16) NOT NULL,
			date_added DATETIME NOT NULL,
			date_modified DATETIME NOT NULL,
			PRIMARY KEY (restock_id),
			UNIQUE KEY subscription (request_key),
			UNIQUE KEY token (token_hash),
			KEY queue (store_id, status, date_modified, restock_id),
			KEY ip_date (ip_hash, date_added),
			KEY email_date (email(150), date_added),
			KEY expiry (status, date_added)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

		$this->load->model('setting/cron');
		if (!$this->model_setting_cron->getCronByCode(self::CODE)) {
			$this->model_setting_cron->addCron(self::CODE, $this->language->get('text_restock_cron'), 'hour',
				'extension/ocn_theme_ai_simple/cron/restock', true);
		}
	}

	public function uninstall(): void {
		$this->load->model('setting/cron');
		$this->model_setting_cron->deleteCronByCode(self::CODE);
		$this->db->query("DROP TABLE IF EXISTS " . DB_PREFIX . "ocn_restock");
	}
}
