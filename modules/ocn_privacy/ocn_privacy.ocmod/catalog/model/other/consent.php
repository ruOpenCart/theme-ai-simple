<?php
namespace Opencart\Catalog\Model\Extension\OcnPrivacy\Other;
/**
 * Class Consent
 *
 * Consent log: who gave the consent to the processing of personal data, when, in which form
 * and to which text. Each text is stored once, so the log shows exactly what was agreed to.
 *
 * @package Opencart\Catalog\Model\Extension\OcnPrivacy\Other
 */
class Consent extends \Opencart\System\Engine\Model {
	/**
	 * Add Consent
	 *
	 * @param array<string, mixed> $data
	 *
	 * @return int
	 */
	public function addConsent(array $data): int {
		$this->createTables();

		$this->db->query("INSERT INTO `" . DB_PREFIX . "ocn_consent` SET `consent_text_id` = '" . (int)$data['consent_text_id'] . "', `form` = '" . $this->db->escape($data['form']) . "', `store_id` = '" . (int)$this->config->get('config_store_id') . "', `language_id` = '" . (int)$this->config->get('config_language_id') . "', `customer_id` = '" . (int)$data['customer_id'] . "', `name` = '" . $this->db->escape(oc_substr($data['name'], 0, 128)) . "', `email` = '" . $this->db->escape(oc_substr($data['email'], 0, 96)) . "', `telephone` = '" . $this->db->escape(oc_substr($data['telephone'], 0, 32)) . "', `ip` = '" . $this->db->escape(oc_substr($data['ip'], 0, 40)) . "', `user_agent` = '" . $this->db->escape(oc_substr($data['user_agent'], 0, 255)) . "', `date_added` = NOW()");

		return $this->db->getLastId();
	}

	/**
	 * Get Consent Text Id
	 *
	 * Returns the id of the stored text, storing it first if it is new.
	 *
	 * @param array<string, mixed> $data
	 *
	 * @return int
	 */
	public function getConsentTextId(array $data): int {
		$this->createTables();

		$hash = hash('sha256', implode("\n", [(int)$data['information_id'], (int)$this->config->get('config_language_id'), $data['label'], $data['title'], $data['description']]));

		$query = $this->db->query("SELECT `consent_text_id` FROM `" . DB_PREFIX . "ocn_consent_text` WHERE `hash` = '" . $this->db->escape($hash) . "'");

		if ($query->num_rows) {
			return (int)$query->row['consent_text_id'];
		}

		$this->db->query("INSERT INTO `" . DB_PREFIX . "ocn_consent_text` SET `information_id` = '" . (int)$data['information_id'] . "', `language_id` = '" . (int)$this->config->get('config_language_id') . "', `label` = '" . $this->db->escape($data['label']) . "', `title` = '" . $this->db->escape($data['title']) . "', `description` = '" . $this->db->escape($data['description']) . "', `hash` = '" . $this->db->escape($hash) . "', `date_added` = NOW()");

		return $this->db->getLastId();
	}

	/**
	 * Create Tables
	 *
	 * The tables are created on first use: the install SQL of OpenCart only inserts rows.
	 * The admin model has the same definition.
	 *
	 * @return void
	 */
	private function createTables(): void {
		static $done = false;

		if ($done) {
			return;
		}

		$this->db->query("CREATE TABLE IF NOT EXISTS `" . DB_PREFIX . "ocn_consent_text` (`consent_text_id` int(11) NOT NULL AUTO_INCREMENT, `information_id` int(11) NOT NULL, `language_id` int(11) NOT NULL, `label` text NOT NULL, `title` varchar(255) NOT NULL, `description` mediumtext NOT NULL, `hash` char(64) NOT NULL, `date_added` datetime NOT NULL, PRIMARY KEY (`consent_text_id`), UNIQUE KEY `hash` (`hash`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");
		$this->db->query("CREATE TABLE IF NOT EXISTS `" . DB_PREFIX . "ocn_consent` (`consent_id` int(11) NOT NULL AUTO_INCREMENT, `consent_text_id` int(11) NOT NULL, `form` varchar(32) NOT NULL, `store_id` int(11) NOT NULL DEFAULT '0', `language_id` int(11) NOT NULL, `customer_id` int(11) NOT NULL DEFAULT '0', `name` varchar(128) NOT NULL, `email` varchar(96) NOT NULL, `telephone` varchar(32) NOT NULL, `ip` varchar(40) NOT NULL, `user_agent` varchar(255) NOT NULL, `date_added` datetime NOT NULL, PRIMARY KEY (`consent_id`), KEY `email` (`email`), KEY `date_added` (`date_added`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");

		$done = true;
	}
}
