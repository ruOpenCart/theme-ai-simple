<?php
namespace Opencart\Catalog\Model\Extension\OcnThemeAiSimple\Catalog;

use Opencart\System\Library\Language;
use Opencart\System\Library\Mail;
use Throwable;

class Restock extends \Opencart\System\Engine\Model {
	private const TABLE = DB_PREFIX . 'ocn_restock';
	private const ROUTE = 'extension/ocn_theme_ai_simple/product/restock';

	private function enabled(): bool {
		return $this->config->get('config_theme') === 'ai_simple' && $this->config->get('theme_ai_simple_status')
			&& $this->config->get('theme_ai_simple_restock_status') && $this->config->get('config_mail_engine');
	}

	private function store(): int {
		return (int)$this->config->get('config_store_id');
	}

	private function token(int $id): string {
		$this->session->data['ocn_restock_secret'] ??= bin2hex(random_bytes(32));
		return hash_hmac('sha256', $this->store() . ':' . $id, $this->session->data['ocn_restock_secret']);
	}

	// Check the exact product, including its own availability date and stock.
	// The master provides option definitions, not a substitute inventory count.
	private function snapshot(int $id, string $language): array {
		$product = $this->db->query("SELECT p.master_id,p.quantity,p.minimum,p.variant,p.override,pd.name,pd.language_id
			FROM " . DB_PREFIX . "product p
			JOIN " . DB_PREFIX . "product_to_store ps ON ps.product_id=p.product_id AND ps.store_id=" . $this->store() . "
			JOIN " . DB_PREFIX . "product_description pd ON pd.product_id=p.product_id
			JOIN " . DB_PREFIX . "language l ON l.language_id=pd.language_id AND l.status=1 AND l.code='" . $this->db->escape($language) . "'
			WHERE p.product_id=$id AND p.status=1 AND p.date_available<=NOW()")->row;
		if (!$product) return [];

		$minimum = max(1, (int)$product['minimum']);
		$languageId = (int)$product['language_id'];
		$master = (int)($product['master_id'] ?: $id);
		$variant = json_decode((string)$product['variant'], true);
		$override = json_decode((string)$product['override'], true);
		$rows = $this->db->query("SELECT po.product_option_id,po.required,o.type,od.name AS group_name,
				pov.product_option_value_id,pov.subtract,pov.quantity,vd.name AS value_name
			FROM " . DB_PREFIX . "product_option po
			JOIN `" . DB_PREFIX . "option` o ON o.option_id=po.option_id AND o.type IN ('select','radio','checkbox')
			JOIN " . DB_PREFIX . "option_description od ON od.option_id=o.option_id AND od.language_id=$languageId
			LEFT JOIN " . DB_PREFIX . "product_option_value pov ON pov.product_option_id=po.product_option_id AND pov.product_id=po.product_id
			LEFT JOIN " . DB_PREFIX . "option_value ov ON ov.option_value_id=pov.option_value_id AND ov.option_id=o.option_id
			LEFT JOIN " . DB_PREFIX . "option_value_description vd ON vd.option_value_id=ov.option_value_id AND vd.language_id=$languageId
			WHERE po.product_id=$master ORDER BY o.sort_order, po.product_option_id, ov.sort_order, pov.product_option_value_id")->rows;

		$groups = $fixed = [];
		foreach ($rows as $row) {
			$key = (int)$row['product_option_id'];
			$groups[$key] ??= [
				'product_option_id' => $key, 'name' => $row['group_name'], 'type' => $row['type'],
				'required' => (bool)$row['required'], 'product_option_value' => []
			];
			if (isset($override['variant'][$key]) || !empty($override[$key])) {
				if (empty($variant[$key])) return [];
				$fixed[$key] = $variant[$key];
			}
			if ($row['value_name'] === null) continue;
			$value = (int)$row['product_option_value_id'];
			$groups[$key]['product_option_value'][$value] = [
				'product_option_value_id' => $value, 'name' => $row['value_name'],
				'disabled' => $row['subtract'] && (int)$row['quantity'] < $minimum
			];
		}
		return ['name' => $product['name'], 'sold_out' => (int)$product['quantity'] < $minimum, 'groups' => $groups, 'fixed' => $fixed];
	}

	// Canonical shape: option group ID => sorted list of product option value IDs.
	// Never store free-form fields, filenames or the client's availability flags.
	private function selection(array $product, array $input, bool $stored = false, bool $preview = false): array {
		$options = $labels = [];
		$sold = $product['sold_out'];
		foreach ($product['groups'] as $key => $group) {
			$locked = isset($product['fixed'][$key]);
			$choice = $locked ? $product['fixed'][$key] : ($input[$key] ?? '');
			unset($input[$key]);
			if ($choice === '' || $choice === []) {
				if ($group['required'] && (!$preview || !$group['product_option_value'])) return [];
				continue;
			}
			if (!$stored && !$locked && (($group['type'] === 'checkbox') !== is_array($choice))) return [];
			if ($group['type'] !== 'checkbox' && count((array)$choice) !== 1) return [];
			$values = [];
			foreach ((array)$choice as $value) {
				if ((!is_int($value) && !is_string($value)) || !isset($group['product_option_value'][$value]) || isset($values[$value])) return [];
				$item = $group['product_option_value'][$value];
				if ($item['disabled']) $sold = true;
				$values[$value] = (int)$value;
				$labels[] = $group['name'] . ': ' . $item['name'];
			}
			sort($values, SORT_NUMERIC);
			$options[$key] = $values;
		}
		if ($input) return [];
		ksort($options, SORT_NUMERIC);
		return ['options' => $options, 'labels' => $labels, 'sold_out' => $sold];
	}

	public function getForm(int $productId): array {
		if (!$this->enabled() || $productId < 1) return [];
		$language = (string)$this->config->get('config_language');
		$product = $this->snapshot($productId, $language);
		if (!$product) return [];
		$initial = $this->selection($product, [], false, true);
		if (!$initial) return [];
		$show = $initial['sold_out'];
		$options = [];
		foreach (array_diff_key($product['groups'], $product['fixed']) as $group) {
			if (!$group['product_option_value']) continue;
			$group['product_option_value'] = array_values($group['product_option_value']);
			if (in_array(true, array_column($group['product_option_value'], 'disabled'), true)) $show = true;
			$options[] = $group;
		}
		if (!$show) return [];
		return [
			'action' => $this->url->link(self::ROUTE . '.subscribe', ['language' => $language]),
			'token' => $this->token($productId), 'options' => $options, 'sold_out' => $initial['sold_out']
		];
	}

	public function subscribe(array $post): array {
		$id = filter_var($post['product_id'] ?? null, FILTER_VALIDATE_INT);
		$token = $post['restock_token'] ?? null;
		if (!$this->enabled() || $id < 1 || !is_string($token) || !hash_equals($this->token($id), $token)) return ['warning' => 'invalid'];
		$email = is_string($post['email'] ?? null) ? trim(html_entity_decode($post['email'], ENT_QUOTES, 'UTF-8')) : '';
		$errors = [];
		if (!oc_validate_email($email) || preg_match('/[\x00-\x1f\x7f]/', $email)) $errors['email'] = 'email';
		if (($post['agree'] ?? '') !== '1') $errors['agree'] = 'agree';
		$language = (string)$this->config->get('config_language');
		$product = $this->snapshot($id, $language);
		if (!$product) return ['warning' => 'invalid'];
		$input = $post['option'] ?? [];
		$choice = is_array($input) ? $this->selection($product, $input) : [];
		if (!$choice) $errors['option'] = 'option';
		elseif (!$choice['sold_out']) $errors['option'] = 'available';
		if ($errors) return $errors;

		$store = $this->store();
		$options = json_encode($choice['options'], JSON_THROW_ON_ERROR);
		$key = hash('sha256', $store . ':' . $id . ':' . strtolower($email) . ':' . $options);
		$secret = bin2hex(random_bytes(32));
		$hash = hash('sha256', $secret);
		$ip = hash_hmac('sha256', $this->request->server['REMOTE_ADDR'] ?? '', (string)$this->config->get('config_encryption'));
		$table = self::TABLE;
		$address = $this->db->escape($email);

		// Keep the quota check and reservation together, without holding the
		// lock across a mail transport call. Never disclose existing requests.
		$lock = hash('sha256', DB_DATABASE . ':' . $table . ':' . $store);
		if (!$this->db->query("SELECT GET_LOCK('$lock',2) AS acquired")->row['acquired']) return ['warning' => 'invalid'];
		try {
			$this->db->query("DELETE FROM $table WHERE request_key='$key' AND status='pending' AND date_added<=DATE_SUB(NOW(), INTERVAL 48 HOUR)");
			$recent = "store_id=$store AND date_added>DATE_SUB(NOW(), INTERVAL 1 HOUR)";
			if ($this->db->query("SELECT 1 FROM $table WHERE request_key='$key' LIMIT 1")->num_rows
				|| $this->db->query("SELECT 1 FROM $table WHERE ip_hash='$ip' AND $recent LIMIT 14,1")->num_rows
				|| $this->db->query("SELECT 1 FROM $table WHERE email='$address' AND $recent LIMIT 4,1")->num_rows) return [];
			$this->db->query("INSERT INTO $table (store_id,product_id,language,email,`options`,request_key,token_hash,ip_hash,status,date_added,date_modified)
				VALUES ($store,$id,'" . $this->db->escape($language) . "','$address','" . $this->db->escape($options) . "',
					'$key','$hash','$ip','pending',NOW(),NOW())");
		} finally {
			$this->db->query("SELECT RELEASE_LOCK('$lock')");
		}
		if (!$this->send($email, $language, $id, $product['name'], $choice['labels'], $secret)) {
			$this->db->query("DELETE FROM $table WHERE token_hash='$hash' AND status='pending'");
			return ['warning' => 'mail'];
		}
		return [];
	}

	public function manage(string $token, bool $confirm): bool {
		if (!preg_match('/^[a-f0-9]{64}$/D', $token)) return false;
		$where = "store_id=" . $this->store() . " AND token_hash='" . hash('sha256', $token) . "'";
		if ($confirm) {
			if (!$this->enabled()) return false;
			$this->db->query("UPDATE " . self::TABLE . " SET status='active', date_modified=NOW()
				WHERE $where AND status='pending' AND date_added>DATE_SUB(NOW(), INTERVAL 48 HOUR)");
		} else {
			$this->db->query("DELETE FROM " . self::TABLE . " WHERE $where AND status IN ('pending','active')");
		}
		return $this->db->countAffected() === 1;
	}

	// Called only by the store-specific cron adapter. Rotate unavailable
	// rows so a long waitlist cannot starve later products.
	public function process(int $limit = 50): int {
		if (!$this->enabled()) return 0;
		$table = self::TABLE;
		$filter = 'store_id=' . $this->store() . " AND status='active' AND date_added>DATE_SUB(NOW(), INTERVAL 180 DAY)";
		$rows = $this->db->query("SELECT restock_id, product_id, email, language, `options` FROM $table WHERE $filter
			ORDER BY date_modified,restock_id LIMIT " . max(1, min(200, $limit)))->rows;
		$sent = 0;
		foreach ($rows as $row) {
			$id = (int)$row['product_id'];
			$product = $this->snapshot($id, $row['language']);
			$options = json_decode($row['options'], true);
			$choice = $product && is_array($options) ? $this->selection($product, $options, true) : [];
			$where = "restock_id=" . (int)$row['restock_id'] . " AND $filter";
			if (!$choice || $choice['options'] !== $options || $choice['sold_out']) {
				$this->db->query("UPDATE $table SET date_modified=NOW() WHERE $where");
				continue;
			}
			// Only one worker may cross this boundary. A crash after a mail
			// handoff must not cause automatic redelivery of an uncertain send.
			$this->db->query("UPDATE $table SET status='sending',date_modified=NOW() WHERE $where");
			if ($this->db->countAffected() !== 1) continue;
			$claimed = "restock_id=" . (int)$row['restock_id'] . " AND store_id=" . $this->store() . " AND status='sending'";
			if ($this->send($row['email'], $row['language'], $id, $product['name'], $choice['labels'])) {
				$this->db->query("DELETE FROM $table WHERE $claimed");
				$sent++;
			} else {
				$this->db->query("UPDATE $table SET status='active',date_modified=NOW() WHERE $claimed");
			}
		}
		return $sent;
	}

	private function send(string $email, string $language, int $productId, string $name, array $labels, string $secret = ''): bool {
		try {
			$locale = new Language(str_starts_with($language, 'ru') ? 'ru-ru' : 'en-gb');
			$locale->addPath(dirname(__DIR__, 2) . '/language/');
			$locale->load('product/restock');
			$store = html_entity_decode((string)$this->config->get('config_name'), ENT_QUOTES, 'UTF-8');
			$product = html_entity_decode(implode("\n", [$name, ...$labels]), ENT_QUOTES, 'UTF-8');
			$params = ['language' => $language];
			if ($secret !== '') {
				$params['token'] = $secret;
				$confirm = $this->url->link(self::ROUTE . '.confirm', $params, true);
				$cancel = $this->url->link(self::ROUTE . '.unsubscribe', $params, true);
				$text = sprintf($locale->get('mail_confirm'), $product, $confirm, $cancel);
			} else {
				$url = $this->url->link('product/product', $params + ['product_id' => $productId], true);
				$text = sprintf($locale->get('mail_available'), $product, $url);
			}
			$mail = new Mail($this->config->get('config_mail_engine'), [
				'parameter' => $this->config->get('config_mail_parameter'),
				'smtp_hostname' => $this->config->get('config_mail_smtp_hostname'),
				'smtp_username' => $this->config->get('config_mail_smtp_username'),
				'smtp_password' => html_entity_decode((string)$this->config->get('config_mail_smtp_password'), ENT_QUOTES, 'UTF-8'),
				'smtp_port' => $this->config->get('config_mail_smtp_port'),
				'smtp_timeout' => $this->config->get('config_mail_smtp_timeout')
			]);
			$mail->setTo($email);
			$mail->setFrom($this->config->get('config_email'));
			$mail->setSender($store);
			$mail->setSubject(sprintf($locale->get($secret ? 'mail_subject_confirm' : 'mail_subject_available'), $store));
			$mail->setText($text);
			return $mail->send();
		} catch (Throwable $error) {
			$this->log->write('Restock mail transport failed: ' . $error::class);
			return false;
		}
	}
}
