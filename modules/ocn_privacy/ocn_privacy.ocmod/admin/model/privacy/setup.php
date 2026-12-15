<?php
namespace Opencart\Admin\Model\Extension\OcnPrivacy\Privacy;

/**
 * The theme invokes this model only when no separate "other/privacy" is installed.
 * Existing installations share the same settings and consent tables.
 */
class Setup extends \Opencart\System\Engine\Model {
	private const ROUTE = 'extension/ocn_privacy/privacy/privacy';

	private function definitions(): array {
		$_ = [];
		require dirname(__DIR__, 3) . '/system/config/privacy.php';

		return $_;
	}

	private function registered(): array {
		return $this->db->query("SELECT `event_id`, `code`, `action` FROM `" . DB_PREFIX . "event` WHERE LEFT(`code`, 12) = 'ocn_privacy_'")->rows;
	}

	public function install(): void {
		$config = $this->definitions();
		$pending = array_column($config['ocn_privacy_events'], null, 'code');
		$first = true;

		foreach ($this->registered() as $event) {
			if (!isset($pending[$event['code']])) {
				continue;
			}

			if ($pending[$event['code']]['action'] !== $event['action']) {
				// A partial standalone installation also owns its events.
				return;
			}

			$first = false;
			unset($pending[$event['code']]);
		}

		if (!$pending) {
			return;
		}

		$this->load->model('setting/setting');
		if (!$this->model_setting_setting->getSetting('other_privacy')) {
			$this->model_setting_setting->editSetting('other_privacy', $config['ocn_privacy_settings']);
		}

		$this->load->model(self::ROUTE);
		$this->model_extension_ocn_privacy_privacy_privacy->install();

		if ($first) {
			$this->load->model('user/user_group');
			$group = $this->user->getGroupId();
			$permissions = $this->model_user_user_group->getUserGroup($group)['permission'];

			foreach (['access', 'modify'] as $type) {
				if (!in_array(self::ROUTE, $permissions[$type] ?? [], true)) {
					$this->model_user_user_group->addPermission($group, $type, self::ROUTE);
				}
			}
		}

		$this->load->model('setting/event');
		foreach ($pending as $event) {
			$this->model_setting_event->addEvent($event);
		}
	}

	public function uninstall(): void {
		$actions = array_column($this->definitions()['ocn_privacy_events'], 'action', 'code');
		$this->load->model('setting/event');

		foreach ($this->registered() as $event) {
			// Never delete by code alone: a standalone installation can take over.
			if (($actions[$event['code']] ?? null) === $event['action']) {
				$this->model_setting_event->deleteEvent((int)$event['event_id']);
			}
		}
	}
}
