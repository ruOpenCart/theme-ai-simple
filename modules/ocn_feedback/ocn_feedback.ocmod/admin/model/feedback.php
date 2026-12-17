<?php
namespace Opencart\Admin\Model\Extension\OcnFeedback;

class Feedback extends \Opencart\System\Engine\Model {
	private const TABLE = DB_PREFIX . 'ocn_question';

	public function install(): void {
		$this->db->query("CREATE TABLE IF NOT EXISTS " . self::TABLE . " (
			question_id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
			store_id INT UNSIGNED NOT NULL,
			product_id INT UNSIGNED NOT NULL,
			language_id INT UNSIGNED NOT NULL,
			customer_id INT UNSIGNED NOT NULL,
			question TEXT NOT NULL,
			answer TEXT NOT NULL,
			status TINYINT UNSIGNED NOT NULL DEFAULT 0,
			date_added DATETIME NOT NULL,
			date_modified DATETIME NOT NULL,
			pending TINYINT UNSIGNED NULL DEFAULT 1,
			fingerprint CHAR(64) NOT NULL,
			UNIQUE KEY pending_question (store_id, product_id, language_id, customer_id, pending),
			UNIQUE KEY duplicate_question (store_id, product_id, language_id, customer_id, fingerprint),
			KEY product_questions (store_id, product_id, language_id, status, question_id),
			KEY moderation (status, question_id),
			KEY flood (store_id, customer_id, date_added)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
	}

	public function questions(int $start, int $limit): array {
		return $this->db->query("SELECT q.question_id, q.question, q.answer, q.status, q.date_added, q.store_id,
				q.product_id, pd.name AS product, l.code AS language
			FROM " . self::TABLE . " q
			LEFT JOIN " . DB_PREFIX . "product_description pd ON pd.product_id=q.product_id AND pd.language_id=q.language_id
			LEFT JOIN " . DB_PREFIX . "language l ON l.language_id=q.language_id
			ORDER BY q.status ASC, q.question_id DESC LIMIT " . (int)$start . "," . (int)$limit)->rows;
	}

	public function total(): int {
		return (int)$this->db->query("SELECT COUNT(*) AS total FROM " . self::TABLE)->row['total'];
	}

	public function moderate(int $id, int $status, string $answer): bool {
		if (!$this->db->query("SELECT question_id FROM " . self::TABLE . " WHERE question_id=$id")->num_rows) {
			return false;
		}
		// NULL unlocks the slot for another question after moderation.
		$this->db->query("UPDATE " . self::TABLE . " SET answer='" . $this->db->escape($answer) . "',
			status=$status, pending=NULL, date_modified=NOW() WHERE question_id=$id");
		return true;
	}
}
