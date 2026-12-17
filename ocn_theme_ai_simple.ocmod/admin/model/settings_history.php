<?php
namespace Opencart\Admin\Model\Extension\OcnThemeAiSimple;

class SettingsHistory extends \Opencart\System\Engine\Model {
	private const TABLE = DB_PREFIX . 'ocn_settings_history';
	private const GROUPS = [
		'ai_simple' => 'theme_ai_simple',
		'privacy' => 'other_privacy',
		'feedback' => 'module_feedback',
		'menu_builder' => 'module_menu_builder',
		'quick_order' => 'module_quick_order'
	];

	private function setup(): void {
		$this->db->query("CREATE TABLE IF NOT EXISTS " . self::TABLE . " (
			record_id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
			scope VARCHAR(64) NOT NULL, category VARCHAR(12) NOT NULL,
			author VARCHAR(128) NOT NULL, created DATETIME NOT NULL, payload MEDIUMTEXT NOT NULL,
			INDEX lookup_scope (scope, category, record_id)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
	}

	public function read(string $kind, int $id): array {
		if (isset(self::GROUPS[$kind])) {
			$this->load->model('setting/setting');
			$data = $this->model_setting_setting->getSetting(self::GROUPS[$kind], $id);
			if ($kind === 'ai_simple') {
				$data['theme_default'] = (int)($this->model_setting_setting->getValue('config_theme', $id) === 'ai_simple');
			}
			return $this->withoutSwitches($kind, $data);
		}
		$this->load->model('setting/module');
		return $id ? $this->withoutSwitches($kind, $this->model_setting_module->getModule($id)) : [];
	}

	private function changes(array $before, array $after, string $prefix = ''): array {
		$diff = [];
		foreach (array_keys($before + $after) as $key) {
			$a = $before[$key] ?? null;
			$b = $after[$key] ?? null;
			if ($a === $b || $key === 'module_id') continue;
			$field = $prefix . $key;
			if (is_array($a) || is_array($b)) {
				array_push($diff, ...$this->changes((array)$a, (array)$b, $field . '.'));
			} else {
				$diff[] = ['field' => $field, 'before' => $a, 'after' => $b];
			}
		}
		return $diff;
	}

	private function insert(string $scope, string $category, array $payload): void {
		$user = $this->db->escape($this->user->getUserName());
		$json = $this->db->escape(json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
		$this->db->query("INSERT INTO " . self::TABLE . " SET scope='$scope',category='$category',author='$user',created=NOW(),payload='$json'");
	}

	private function withoutSwitches(string $kind, array $data): array {
		$prefix = self::GROUPS[$kind] ?? 'ocn';
		unset($data[$prefix . '_history_enabled'], $data[$prefix . '_backups_enabled']);
		return $data;
	}

	public function record(string $kind, int $id, array $before): void {
		$after = $this->read($kind, $id);
		$changes = $this->changes($before, $after);
		if ($changes) {
			$this->setup();
			$this->insert("$kind:$id", 'history', $changes);
		}
	}

	private function sign(string $scope, array $data): string {
		// One private key per installation. It is never exported with the settings.
		$this->db->query("CREATE TABLE IF NOT EXISTS " . DB_PREFIX . "ocn_backup_key (id TINYINT PRIMARY KEY, secret CHAR(64) NOT NULL) ENGINE=InnoDB");
		$key = bin2hex(random_bytes(32));
		$this->db->query("INSERT IGNORE INTO " . DB_PREFIX . "ocn_backup_key VALUES(1,'$key')");
		$secret = $this->db->query("SELECT secret FROM " . DB_PREFIX . "ocn_backup_key WHERE id=1")->row['secret'];
		if (!$secret) throw new \RuntimeException();
		return hash_hmac('sha256', $scope . "\n" . json_encode($data, JSON_THROW_ON_ERROR), $secret);
	}

	private function label(string $path): string {
		if (preg_match('/^(?:theme_ai_simple|other_privacy|ocn)_(history|backups)_enabled$/', $path, $match)) {
			return $this->language->get('tab_settings_' . $match[1]);
		}
		$path = preg_replace('/^(theme_ai_simple_|other_privacy_|module_feedback_|module_menu_builder_|module_quick_order_)/', '', $path);
		$parts = explode('.', $path);
		foreach ($parts as &$part) {
			if (is_numeric($part)) continue;
			if (in_array($part, ['columns_mobile', 'columns_tablet', 'columns_desktop'], true)) {
				$part = $this->language->get('entry_columns') . ' · ' . $this->language->get('entry_' . substr($part, 8));
				continue;
			}
			$key = 'entry_' . $part;
			$value = $this->language->get($key);
			if ($value !== $key) $part = strip_tags($value);
		}
		return implode(' › ', $parts);
	}

	private function listing(string $scope): array {
		$result = ['history' => [], 'backups' => []];
		foreach (['history' => 'history', 'backup' => 'backups'] as $type => $key) {
			$fields = $type === 'history' ? ',payload' : '';
			$limit = $type === 'history' ? ' LIMIT 100' : '';
			$query = $this->db->query("SELECT record_id,author,created$fields FROM " . self::TABLE . " WHERE scope='$scope' AND category='$type' ORDER BY record_id DESC$limit");
			foreach ($query->rows as $row) {
				$item = ['id' => (int)$row['record_id'], 'user' => $row['author'], 'date' => $row['created']];
				if (isset($row['payload'])) {
					$item['changes'] = json_decode($row['payload'], true);
					foreach ($item['changes'] as &$change) {
						$change['field'] = $this->label($change['field']);
					}
					unset($change);
				}
				$result[$key][] = $item;
			}
		}
		return $result;
	}

	private function valid(string $kind, int $id): bool {
		if ($kind === 'privacy' || $kind === 'feedback') return !$id;
		if (isset(self::GROUPS[$kind])) return !$id || $this->db->query("SELECT store_id FROM " . DB_PREFIX . "store WHERE store_id=$id")->num_rows;
		$code = match ($kind) {
			'slider' => 'ocn_slider.slider',
			'menu_tree' => 'ocn_theme_ai_simple.menu_builder',
			default => 'ocn_theme_ai_simple.' . $kind
		};
		return $id && $this->db->query("SELECT module_id FROM " . DB_PREFIX . "module WHERE module_id=$id AND code='$code'")->num_rows;
	}

	private function import(string $scope): array {
		$file = $this->request->files['file'] ?? [];
		if ((int)($file['error'] ?? 1) !== UPLOAD_ERR_OK || $file['size'] > 1048576 || !is_uploaded_file($file['tmp_name'])) {
			throw new \InvalidArgumentException();
		}
		$export = json_decode(file_get_contents($file['tmp_name']), true, 64, JSON_THROW_ON_ERROR);
		$data = $export['settings'] ?? null;
		if (($export['scope'] ?? '') !== $scope || !is_array($data) || !hash_equals($this->sign($scope, $data), $export['signature'] ?? '')) {
			throw new \InvalidArgumentException();
		}
		return $data;
	}

	public function handle(string $kind, ?callable $setDefault = null): void {
		$this->response->addHeader('Content-Type: application/json; charset=utf-8');
		$this->response->addHeader('Cache-Control: no-store');
		$ru = $this->config->get('config_language_admin') === 'ru-ru';
		try {
			$post = $this->request->post;
			$action = $post['action'] ?? '';
			$id = filter_var($post['id'] ?? '', FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => 2147483647]]);
			$route = explode('.', $this->request->get['route'])[0];
			if (!$this->user->hasPermission('modify', $route) || $id === false || ($post['kind'] ?? '') !== $kind || !$this->valid($kind, $id)) {
				throw new \InvalidArgumentException();
			}

			$this->load->language($route);
			$this->load->language('extension/ocn_theme_ai_simple/component/settings_history');
			$current = $this->read($kind, $id);
			$this->setup();
			$scope = "$kind:$id";
			$record = max(0, (int)($post['record'] ?? 0));
			$where = "scope='$scope' AND category='backup' AND record_id=$record";
			if (in_array($action, ['restore', 'delete', 'download'], true)) {
				$payload = $this->db->query("SELECT payload FROM " . self::TABLE . " WHERE $where")->row['payload'] ?? '';
				$data = json_decode($payload, true, 64, JSON_THROW_ON_ERROR);
			}
			switch ($action) {
				case 'list':
					break;
				case 'clear':
					$this->db->query("DELETE FROM " . self::TABLE . " WHERE scope='$scope' AND category='history'");
					break;
				case 'backup':
					$this->insert($scope, 'backup', $current);
					break;
				case 'deleteAll':
					$this->db->query("DELETE FROM " . self::TABLE . " WHERE scope='$scope' AND category='backup'");
					break;
				case 'delete':
					$this->db->query("DELETE FROM " . self::TABLE . " WHERE $where");
					break;
				case 'download':
					$export = ['scope' => $scope, 'settings' => $data, 'signature' => $this->sign($scope, $data)];
					$this->response->addHeader('Content-Disposition: attachment; filename="ocn-' . $kind . '-' . $id . '-' . $record . '.json"');
					$this->response->setOutput(json_encode($export, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
					return;
				case 'import':
				case 'restore':
					if ($action === 'import') $data = $this->import($scope);
					$data = $this->withoutSwitches($kind, $data);
					if ($data !== $current) {
						if ($kind === 'quick_order') {
							// Order statuses and consent pages can change after a backup.
							$this->load->model('extension/ocn_theme_ai_simple/quick_order');
							$errors = $this->model_extension_ocn_theme_ai_simple_quick_order->validate($data, $id);
							if ($errors) {
								$this->response->setOutput(json_encode(['error' => implode(' ', $errors)]));
								return;
							}
						}
						$this->insert($scope, 'backup', $current);
						if (isset(self::GROUPS[$kind])) {
							if ($setDefault) $setDefault(!empty($data['theme_default']), $id);
							$this->model_setting_setting->editSetting(self::GROUPS[$kind], $data, $id);
							if ($kind === 'privacy') $this->cache->delete('promotion');
						} else {
							$this->model_setting_module->editModule($id, $data);
						}
						$this->record($kind, $id, $current);
					}
					break;
				default:
					throw new \InvalidArgumentException();
			}
			$result = $this->listing($scope);
			if ($action !== 'list') $result['success'] = $ru ? 'Готово.' : 'Done.';
		} catch (\Throwable $e) {
			$result = ['error' => $ru ? 'Не удалось выполнить действие. Проверьте права и соответствие копии этому экземпляру.' : 'Action failed. Check permissions and that the backup belongs to this instance.'];
		}
		$this->response->setOutput(json_encode($result));
	}
}
