<?php
// Exercise the packaged installer without OpenCart, a live store or a database.
namespace Opencart\System\Engine;

define('DB_PREFIX', 'oc_');

function check(bool $ok, string $message): void {
	if (!$ok) {
		throw new \RuntimeException($message);
	}
}

class Model {
	public array $events = [];
	public array $settings = [];
	public array $permissions = [];
	public object $model_extension_ocn_theme_ai_simple_privacy_privacy;

	public function __get(string $key): self {
		check(in_array($key, ['db', 'load', 'user', 'model_user_user_group', 'model_setting_event', 'model_setting_setting'], true), $key);
		return $this;
	}

	public function model(string $route): void {}
	public function query(string $sql): object {
		check(str_starts_with($sql, 'SELECT '), $sql);
		return (object)['rows' => $this->events];
	}
	public function getSetting(string $group): array { return $this->settings; }
	public function editSetting(string $group, array $data): void {
		check($group === 'other_privacy' && !$this->settings, 'Existing settings must be preserved');
		$this->settings = $data;
	}
	public function getGroupId(): int { return 1; }
	public function getUserGroup(int $id): array { return ['permission' => $this->permissions]; }
	public function addPermission(int $id, string $type, string $route): void {
		check($route === 'extension/ocn_theme_ai_simple/privacy/privacy', $route);
		$this->permissions[$type][] = $route;
	}
	public function addEvent(array $event): void {
		$id = count($this->events) + 1;
		$this->events[$id] = $event + ['event_id' => $id];
	}
	public function deleteEvent(int $id): void { unset($this->events[$id]); }
}

$root = dirname(__DIR__) . '/build/staging';
require $root . '/admin/model/privacy/setup.php';
$setup = new \Opencart\Admin\Model\Extension\OcnThemeAiSimple\Privacy\Setup();
// The consent model is a separate service and only creates missing tables.
$setup->model_extension_ocn_theme_ai_simple_privacy_privacy = new class {
	public function install(): void {}
};
$setup->install();
$defaults = $setup->settings;
check($defaults['other_privacy_opencart'] === '1' && $defaults['other_privacy_status'] === '0', 'Unexpected marketplace settings');
check(!$defaults['other_privacy_consent_status'] && !$defaults['other_privacy_consent_information_id'] && !$defaults['other_privacy_policy_information_id'], 'Unexpected default documents');
$setup->settings['other_privacy_consent_information_id'] = '32';
$setup->install();
check(count(array_unique(array_column($setup->events, 'code'))) === 21 && count($setup->events) === 21, 'Missing or duplicate events');
foreach ($setup->events as $event) {
	check(strlen($event['code']) <= 128, $event['code']);
	check(str_starts_with($event['action'], 'extension/ocn_theme_ai_simple/'), $event['action']);
	[$route, $method] = explode('.', $event['action']);
	$file = $root . '/' . explode('/', $event['trigger'])[0] . '/controller/' . substr($route, strlen('extension/ocn_theme_ai_simple/')) . '.php';
	check(is_file($file) && str_contains(file_get_contents($file), 'function ' . $method . '('), $event['action']);
}
$standalone = $setup->events;
foreach ($standalone as $id => $event) {
	$standalone[$id]['action'] = str_replace(['ocn_theme_ai_simple/privacy/', 'ocn_theme_ai_simple/other/'], 'ocn_privacy/other/', $event['action']);
}
$setup->uninstall();
check(!$setup->events && $setup->settings['other_privacy_consent_information_id'] === '32', 'Theme uninstall');
$setup->events = $standalone;
$setup->install();
$setup->uninstall();
check($setup->events === $standalone, 'Standalone events must be preserved');
echo "Privacy installer checks passed.\n";
