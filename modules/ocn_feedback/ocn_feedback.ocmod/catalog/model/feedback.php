<?php
namespace Opencart\Catalog\Model\Extension\OcnFeedback;

class Feedback extends \Opencart\System\Engine\Model {
	private const TABLE = DB_PREFIX . 'ocn_question';

	private function scope(int $product_id): string {
		return 'store_id=' . (int)$this->config->get('config_store_id') . ' AND language_id=' . (int)$this->config->get('config_language_id') . ' AND product_id=' . $product_id;
	}

	public function published(int $product_id): array {
		return $this->db->query("SELECT question, answer, date_added FROM " . self::TABLE . " WHERE " . $this->scope($product_id) . " AND status=1 ORDER BY question_id DESC")->rows;
	}

	public function pending(int $product_id, int $customer_id): bool {
		return (bool)$this->db->query("SELECT question_id FROM " . self::TABLE . " WHERE " . $this->scope($product_id) . " AND customer_id=$customer_id AND pending=1")->num_rows;
	}

	public function submit(int $product_id, int $customer_id, string $question): bool {
		$store_id = (int)$this->config->get('config_store_id');
		$language_id = (int)$this->config->get('config_language_id');
		if ($this->db->query("SELECT question_id FROM " . self::TABLE . " WHERE store_id=$store_id AND customer_id=$customer_id AND date_added > DATE_SUB(NOW(), INTERVAL 30 SECOND) LIMIT 1")->num_rows) {
			return false;
		}

		$fingerprint = hash('sha256', mb_strtolower(preg_replace('/\s+/u', ' ', $question), 'UTF-8'));
		// Unique indexes handle duplicate submissions from concurrent tabs.
		$this->db->query("INSERT IGNORE INTO " . self::TABLE . " SET store_id=$store_id, language_id=$language_id,
			product_id=$product_id, customer_id=$customer_id, question='" . $this->db->escape($question) . "',
			answer='', fingerprint='$fingerprint', date_added=NOW(), date_modified=NOW()");
		return $this->db->countAffected() === 1;
	}
}
