<?php
namespace Opencart\Catalog\Model\Extension\OcnThemeAiSimple\Catalog;

use Opencart\System\Library\Extension\OcnThemeAiSimple\ReviewChanges;
require_once DIR_EXTENSION . 'ocn_theme_ai_simple/system/library/review_changes.php';

class ProductReview extends \Opencart\System\Engine\Model {
	private array $states = [];
	private ?bool $ready = null;
	private bool $votesReady = false;

	public function extras(): bool {
		if (!$this->config->get('module_feedback_status') || !$this->config->get('config_review_status')) return false;
		// A site upgrading an older module can still use ordinary reviews before setup.
		if ($this->ready === null) {
			$tables = array_column($this->db->query("SELECT TABLE_NAME AS name FROM information_schema.tables
				WHERE table_schema=DATABASE() AND table_name IN ('" . DB_PREFIX . "ocn_review_change','" . DB_PREFIX . "ocn_review_vote')")->rows, 'name');
			$this->ready = in_array(DB_PREFIX . 'ocn_review_change', $tables, true);
			$this->votesReady = in_array(DB_PREFIX . 'ocn_review_vote', $tables, true);
		}
		return $this->ready;
	}

	private function voteToken(int $review): string {
		$this->session->data['ocn_vote_secret'] ??= bin2hex(random_bytes(32));
		$context = [$this->config->get('config_store_id'), $this->customer->getId(), $review];
		return hash_hmac('sha256', implode(':', $context), $this->session->data['ocn_vote_secret']);
	}

	private function votes(array $ids, int $customer): array {
		if (!$ids) return [];
		$rows = $this->db->query("SELECT review_id, SUM(vote=1) AS positive, SUM(vote=0) AS negative,
				MAX(CASE WHEN customer_id=$customer THEN vote END) AS mine
			FROM " . DB_PREFIX . "ocn_review_vote WHERE review_id IN (" . implode(',', array_map('intval', $ids)) . ")
			GROUP BY review_id")->rows;
		$result = [];
		foreach ($rows as $row) {
			$result[$row['review_id']] = [
				'yes' => (int)$row['positive'], 'no' => (int)$row['negative'],
				'vote' => isset($row['mine']) ? (int)$row['mine'] : -1
			];
		}
		return $result;
	}

	public function vote(int $review, int $vote, string $token): array {
		$customer = (int)$this->customer->getId();
		if (!$customer || !$this->customer->isLogged() || $review < 1 || !in_array($vote, [0, 1], true)
			|| !$this->extras() || !$this->votesReady || !hash_equals($this->voteToken($review), $token)) return [];

		// Check publication and store access in the write, including on duplicate votes.
		$available = "FROM " . DB_PREFIX . "review r
			JOIN " . DB_PREFIX . "product p ON p.product_id=r.product_id
			JOIN " . DB_PREFIX . "product_to_store ps ON ps.product_id=p.product_id AND ps.store_id=" . (int)$this->config->get('config_store_id') . "
			JOIN " . DB_PREFIX . "product_description pd ON pd.product_id=p.product_id AND pd.language_id=" . (int)$this->config->get('config_language_id') . "
			WHERE r.review_id=$review AND r.customer_id<>$customer AND r.status=1 AND p.status=1 AND p.date_available<=NOW()";
		$this->db->query("INSERT INTO " . DB_PREFIX . "ocn_review_vote (review_id,customer_id,vote)
			SELECT r.review_id,$customer,$vote $available ON DUPLICATE KEY UPDATE vote=$vote");
		// An identical vote and a rejected write both affect zero rows.
		if (!$this->db->countAffected() && !$this->db->query("SELECT 1 $available")->num_rows) return [];
		return $this->votes([$review], $customer)[$review] ?? [];
	}

	private function media(int $product, int $review, string $manifest): array {
		$result = [];
		foreach (json_decode($manifest, true, 16, JSON_THROW_ON_ERROR) as $file) {
			$result[] = [
				'id' => $file['id'], 'type' => $file['type'], 'size' => $file['size'],
				'url' => html_entity_decode($this->url->link('extension/ocn_theme_ai_simple/product/review_media', [
					'language' => $this->config->get('config_language'), 'product_id' => $product,
					'review_id' => $review, 'file_id' => $file['id']
				]), ENT_QUOTES, 'UTF-8')
			];
		}
		return $result;
	}

	public function editor(int $product): array {
		$row = (new ReviewChanges($this->db))->editor($product, (int)$this->customer->getId(), (int)$this->config->get('config_store_id'));
		if (!$row) return [];
		if ($row['pending']) return ['pending' => true];
		$row['text'] = html_entity_decode($row['text'], ENT_QUOTES, 'UTF-8');
		$row['media'] = $this->media($product, (int)$row['id'], $row['media'] ?? '[]');
		return $row;
	}

	public function submit(int $product, array $data): int {
		$customer = (int)$this->customer->getId();
		if (!$customer || !$this->extras()) throw new \DomainException();
		return (new ReviewChanges($this->db))->submit($product, $customer, (int)$this->config->get('config_store_id'),
			$data, $this->request->files['ocn_media'] ?? [],
			fn() => $this->factory->model('catalog/review')->addReview($product, $data));
	}

	public function state(int $productId): string {
		$customerId = (int)$this->customer->getId();
		if (!$customerId || !$productId) return '';
		if (!isset($this->states[$customerId][$productId])) {
			$row = $this->db->query("SELECT status FROM `" . DB_PREFIX . "review`
				WHERE product_id = " . $productId . " AND customer_id = " . $customerId . "
				ORDER BY status DESC LIMIT 1")->row;
			$this->states[$customerId][$productId] = $row ? ($row['status'] ? 'published' : 'pending') : '';
		}
		return $this->states[$customerId][$productId];
	}

	// Only expose flags, never customer or order IDs.
	public function getReviewsByProductId(int $product_id, int $start = 0, int $limit = 20): array {
		$customerId = (int)$this->customer->getId();
		$storeId = (int)$this->config->get('config_store_id');
		$statuses = array_filter(array_map('intval', (array)$this->config->get('config_complete_status')));
		$verified = $statuses ? "r.customer_id > 0 AND EXISTS (
			SELECT 1 FROM `" . DB_PREFIX . "order` o
			JOIN `" . DB_PREFIX . "order_product` op ON op.order_id = o.order_id
			WHERE o.customer_id = r.customer_id AND o.store_id = " . $storeId . "
				AND op.product_id = r.product_id AND o.date_added <= r.date_added
				AND o.order_status_id IN (" . implode(',', $statuses) . ")
		)" : "0";
		$rows = $this->db->query("SELECT r.review_id, r.author, r.rating, r.text, r.date_added,
				(" . $verified . ") AS ocn_verified,
				(r.customer_id > 0 AND r.customer_id = " . $customerId . ") AS ocn_mine
			FROM `" . DB_PREFIX . "review` r
			JOIN `" . DB_PREFIX . "product` p ON p.product_id = r.product_id
			JOIN `" . DB_PREFIX . "product_to_store` ps ON ps.product_id=p.product_id AND ps.store_id=$storeId
			JOIN `" . DB_PREFIX . "product_description` pd ON pd.product_id = p.product_id
			WHERE r.product_id = " . $product_id . " AND p.date_available <= NOW() AND p.status = 1
				AND r.status = 1 AND pd.language_id = " . (int)$this->config->get('config_language_id') . "
			ORDER BY r.date_added DESC, r.review_id DESC LIMIT " . max(0, $start) . "," . ($limit > 0 ? $limit : 20))->rows;
		if ($rows && $this->extras()) {
			$ids = array_column($rows, 'review_id');
			$media = (new ReviewChanges($this->db))->published($ids, $storeId);
			$votes = $this->votesReady ? $this->votes($ids, $customerId) : [];
			foreach ($rows as &$row) {
				$id = (int)$row['review_id'];
				if (isset($media[$id])) $row['ocn_media'] = $this->media($product_id, $id, $media[$id]);
				if ($this->votesReady) {
					$row['ocn_votes'] = $votes[$id] ?? ['yes' => 0, 'no' => 0, 'vote' => -1];
					if ($customerId && !$row['ocn_mine']) $row['ocn_vote_token'] = $this->voteToken($id);
				}
			}
		}
		return $rows;
	}

	public function unreviewed(): array {
		$customerId = (int)$this->customer->getId();
		$storeId = (int)$this->config->get('config_store_id');
		$statuses = array_filter(array_map('intval', (array)$this->config->get('config_complete_status')));
		if (!$customerId || !$statuses) return [];
		return $this->db->query("SELECT p.product_id, pd.name
			FROM `" . DB_PREFIX . "order` o
			JOIN `" . DB_PREFIX . "order_product` op ON op.order_id = o.order_id
			JOIN `" . DB_PREFIX . "product` p ON p.product_id = op.product_id
			JOIN `" . DB_PREFIX . "product_to_store` ps ON ps.product_id = p.product_id AND ps.store_id = " . $storeId . "
			JOIN `" . DB_PREFIX . "product_description` pd ON pd.product_id = p.product_id AND pd.language_id = " . (int)$this->config->get('config_language_id') . "
			WHERE o.customer_id = " . $customerId . " AND o.store_id = " . $storeId . "
				AND o.order_status_id IN (" . implode(',', $statuses) . ") AND p.status = 1 AND p.date_available <= NOW()
				AND NOT EXISTS (SELECT 1 FROM `" . DB_PREFIX . "review` r WHERE r.customer_id = o.customer_id AND r.product_id = p.product_id)
			GROUP BY p.product_id, pd.name ORDER BY MAX(o.order_id) DESC, p.product_id DESC")->rows;
	}
}
