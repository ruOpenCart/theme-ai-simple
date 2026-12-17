<?php
namespace Opencart\System\Library\Extension\OcnThemeAiSimple;

use Opencart\System\Library\DB;

require_once __DIR__ . '/review_media.php';

// OpenCart owns the public text and rating. Keep at most one proposal and one
// approved media list per review. File keys never leave the server.
final class ReviewChanges {
	private const TABLE = DB_PREFIX . 'ocn_review_change';
	private const REVIEWS = DB_PREFIX . 'review';

	public function __construct(private DB $db) {}

	public function install(): void {
		$this->db->query("CREATE TABLE IF NOT EXISTS " . self::TABLE . " (
			id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
			review_id INT UNSIGNED NOT NULL,
			product_id INT UNSIGNED NOT NULL,
			customer_id INT UNSIGNED NOT NULL,
			store_id INT UNSIGNED NOT NULL,
			approved TINYINT UNSIGNED NOT NULL DEFAULT 0,
			is_new TINYINT UNSIGNED NOT NULL,
			base_hash CHAR(64) NOT NULL,
			proposed_text TEXT NOT NULL,
			proposed_rating TINYINT UNSIGNED NOT NULL,
			media TEXT NOT NULL,
			date_added DATETIME NOT NULL,
			UNIQUE KEY review_state (review_id,approved),
			KEY moderation (approved,id)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
		$this->db->query("CREATE TABLE IF NOT EXISTS " . DB_PREFIX . "ocn_review_vote (
			review_id INT UNSIGNED NOT NULL,
			customer_id INT UNSIGNED NOT NULL,
			vote TINYINT UNSIGNED NOT NULL,
			PRIMARY KEY (review_id,customer_id)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
	}

	private function fingerprint(array $row): string {
		return hash('sha256', serialize([(string)$row['text'], (int)$row['rating'], (string)$row['author']]));
	}

	private function files(string $json): array {
		return json_decode($json, true, 16, JSON_THROW_ON_ERROR);
	}

	private function getFile(array $row, string $fileId): array {
		if ($row && preg_match('/^[a-f0-9]{32}$/D', $fileId)) {
			foreach ($this->files($row['media']) as $item) {
				if ($item['id'] === $fileId) return $item;
			}
		}
		return [];
	}

	public function pendingFile(int $id, string $fileId): array {
		return $this->getFile($this->db->query("SELECT media FROM " . self::TABLE . " WHERE id=$id AND approved=0")->row, $fileId);
	}

	public function publishedFile(int $review, int $product, int $store, string $fileId): array {
		$row = $this->db->query("SELECT c.media FROM " . self::TABLE . " c
			JOIN " . self::REVIEWS . " r ON r.review_id=c.review_id AND r.product_id=c.product_id AND r.customer_id=c.customer_id
			WHERE c.review_id=$review AND c.product_id=$product AND c.store_id=$store AND c.approved=1 AND r.status=1")->row;
		return $this->getFile($row, $fileId);
	}

	public function total(): int {
		return (int)$this->db->query("SELECT COUNT(*) AS total FROM " . self::TABLE . " WHERE approved=0")->row['total'];
	}

	public function pending(int $start, int $limit, int $languageId): array {
		$rows = $this->db->query("SELECT c.id,c.review_id,c.product_id,c.is_new,c.date_added,c.proposed_text AS text,
			c.proposed_rating AS rating,c.media,r.author,r.text AS original_text,r.rating AS original_rating,pd.name AS product
			FROM " . self::TABLE . " c
			LEFT JOIN " . self::REVIEWS . " r ON r.review_id=c.review_id AND r.product_id=c.product_id AND r.customer_id=c.customer_id
			LEFT JOIN " . DB_PREFIX . "product_description pd ON pd.product_id=c.product_id AND pd.language_id=$languageId
			WHERE c.approved=0 ORDER BY c.id DESC LIMIT " . max(0,$start) . "," . max(1,$limit))->rows;
		foreach ($rows as &$row) {
			$row['is_new'] = (bool)$row['is_new'];
			$row['original_text'] = html_entity_decode((string)$row['original_text'], ENT_QUOTES, 'UTF-8');
			$row['text'] = html_entity_decode($row['text'], ENT_QUOTES, 'UTF-8');
			$row['media'] = array_map(static fn($item) => ['id' => $item['id'], 'type' => $item['type']], $this->files($row['media']));
		}
		return $rows;
	}

	public function editor(int $product, int $customer, int $store): array {
		return $this->db->query("SELECT r.review_id AS id, r.text, r.rating, c.media, d.id AS pending
			FROM " . self::REVIEWS . " r
			LEFT JOIN " . self::TABLE . " c ON c.review_id=r.review_id AND c.approved=1 AND c.store_id=$store
				AND c.product_id=r.product_id AND c.customer_id=r.customer_id
			LEFT JOIN " . self::TABLE . " d ON d.review_id=r.review_id AND d.approved=0
			WHERE r.customer_id=$customer AND r.product_id=$product AND r.status=1 AND r.customer_id>0
			ORDER BY r.review_id DESC LIMIT 1")->row;
	}

	public function published(array $ids, int $store): array {
		if (!$ids) return [];
		$rows = $this->db->query("SELECT c.review_id,c.media FROM " . self::TABLE . " c
			JOIN " . self::REVIEWS . " r ON r.review_id=c.review_id AND r.product_id=c.product_id AND r.customer_id=c.customer_id
			WHERE r.status=1 AND c.approved=1 AND c.store_id=$store AND c.review_id IN (" . implode(',',array_map('intval',$ids)) . ")")->rows;
		return array_column($rows, 'media', 'review_id');
	}

	private function approved(int $id): array {
		$row = $this->db->query("SELECT * FROM " . self::TABLE . " WHERE review_id=$id AND approved=1 FOR UPDATE")->row;
		if ($row) $row['media'] = $this->files($row['media']);
		return $row;
	}

	// Called only after the standard review controller has validated the form.
	public function submit(int $product, int $customer, int $store, array $data, array $uploads, callable $create): int {
		$edit = isset($data['ocn_edit_id']);
		$id = $edit ? (int)$data['ocn_edit_id'] : 0;
		$new = [];
		$this->db->query('START TRANSACTION');
		try {
			if (!$customer || !$product || ($edit && $id < 1)) throw new \DomainException();
			if (!$edit) $id = $create();
			$row = $this->db->query("SELECT * FROM " . self::REVIEWS . " WHERE review_id=$id AND customer_id=$customer
				AND product_id=$product FOR UPDATE")->row;
			if (!$row || (bool)$row['status'] !== $edit || $this->db->query("SELECT id FROM " . self::TABLE . "
				WHERE review_id=$id AND approved=0 FOR UPDATE")->num_rows) throw new \DomainException();

			$current = $this->approved($id);
			if ($current && ((int)$current['store_id'] !== $store || (int)$current['customer_id'] !== $customer
				|| (int)$current['product_id'] !== $product)) throw new \DomainException();
			$keep = $data['ocn_keep'] ?? [];
			if (!is_array($keep)) throw new \DomainException();
			$kept = array_values(array_filter($current['media'] ?? [], static fn($item) => in_array($item['id'], $keep, true)));
			if (count($kept) !== count($keep)) throw new \DomainException();

			try {
				$new = ReviewMedia::receive($uploads, $kept);
			} catch (\RuntimeException $e) {
				throw new \InvalidArgumentException('media', 0, $e);
			}
			$media = $this->db->escape(json_encode(array_merge($kept,$new), JSON_THROW_ON_ERROR));
			$this->db->query("INSERT INTO " . self::TABLE . " SET review_id=$id, product_id=$product, customer_id=$customer,
				store_id=$store, is_new=" . (int)!$edit . ", base_hash='" . $this->fingerprint($row) . "',
				proposed_text='" . $this->db->escape($data['text']) . "', proposed_rating=" . (int)$data['rating'] . ",
				media='$media', date_added=NOW()");
			$this->db->query('COMMIT');
			return $id;
		} catch (\Throwable $e) {
			$this->db->query('ROLLBACK');
			ReviewMedia::remove($new);
			throw $e;
		}
	}

	public function moderate(int $id, bool $approve): bool {
		$this->db->query('START TRANSACTION');
		try {
			$change = $this->db->query("SELECT * FROM " . self::TABLE . " WHERE id=$id AND approved=0 FOR UPDATE")->row;
			if (!$change) throw new \DomainException();
			$review = (int)$change['review_id'];
			$product = (int)$change['product_id'];
			$row = $this->db->query("SELECT * FROM " . self::REVIEWS . " WHERE review_id=$review AND product_id=$product
				AND customer_id=" . (int)$change['customer_id'] . " FOR UPDATE")->row;
			$old = $this->approved($review)['media'] ?? [];
			$next = $this->files($change['media']);
			$matches = $row && $change['base_hash'] === $this->fingerprint($row);
			if ($approve) {
				// A separate catalogue edit must not be overwritten by an older proposal.
				if (!$matches || (!$change['is_new'] && !$row['status'])) throw new \DomainException();
				$this->db->query("UPDATE " . self::REVIEWS . " SET status=1,text='" . $this->db->escape($change['proposed_text']) . "',
					rating=" . (int)$change['proposed_rating'] . ",date_modified=NOW() WHERE review_id=$review");
				$this->db->query("DELETE FROM " . self::TABLE . " WHERE review_id=$review AND approved=1");
				$this->db->query("UPDATE " . self::TABLE . " SET approved=1,proposed_text='' WHERE id=$id");
				$this->db->query("UPDATE " . DB_PREFIX . "product SET rating=(SELECT AVG(rating) FROM " . self::REVIEWS . "
					WHERE product_id=$product AND status=1), date_modified=NOW() WHERE product_id=$product");
			} else {
				if ($change['is_new'] && $matches && !$row['status']) {
					$this->db->query("DELETE FROM " . self::REVIEWS . " WHERE review_id=$review AND status=0");
				}
				$this->db->query("DELETE FROM " . self::TABLE . " WHERE id=$id");
			}
			$this->db->query('COMMIT');
		} catch (\Throwable $e) {
			$this->db->query('ROLLBACK');
			if ($e instanceof \DomainException) return false;
			throw $e;
		}
		$keep = array_column($approve ? $next : $old, 'id');
		ReviewMedia::remove(array_filter($approve ? $old : $next, static fn($item) => !in_array($item['id'], $keep, true)));
		return true;
	}
}
