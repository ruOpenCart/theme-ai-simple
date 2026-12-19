<?php
namespace Opencart\Admin\Model\Extension\OcnThemeAiSimple;

/**
 * Modules that AI Simple 4.1.6.0 shipped inside the theme and that now come as standalone OCN packages.
 *
 * The theme keeps their data: instances "ocn_theme_ai_simple.<code>", layout assignments, permissions and the store-wide
 * settings "module_<code>_*" stay until the package moves them to its own code during installation. The theme only
 * reports what is left and gives up the stale registration of the module code, so the package can be installed.
 */
class Extracted extends \Opencart\System\Engine\Model {
	private const THEME = 'ocn_theme_ai_simple';
	private const MODULES = [
		'wall'         => 'ocn_wall',
		'popular'      => 'ocn_popular',
		'benefits'     => 'ocn_benefits',
		'collections'  => 'ocn_collections',
		'footer'       => 'ocn_footer',
		'menu_builder' => 'ocn_menu_builder'
	];
	private const SECURITY = 'ocn_security';

	/**
	 * Extensions > Modules counts a code as installed while any extension holds its row. The row left by the theme
	 * would mark the package as installed without its permission, so the editor could not open and the package would
	 * never run its transfer. Without a controller for the code OpenCart deletes the row itself, but through
	 * setting/extension.uninstall, which also erases the settings "module_<code>_*": the header menu, the catalogue
	 * button and the category groups of Menu Builder. The theme deletes only its own row and does it as soon as its
	 * controller is gone, before that list is opened. Settings, instances and layouts are not touched.
	 */
	public function release(): void {
		$codes = [];

		foreach (array_keys(self::MODULES) as $code) {
			if (!is_file(DIR_EXTENSION . self::THEME . '/admin/controller/module/' . $code . '.php')) {
				$codes[] = "'" . $this->db->escape($code) . "'";
			}
		}

		if ($codes) {
			$this->db->query("DELETE FROM `" . DB_PREFIX . "extension` WHERE `type` = 'module' AND `extension` = '" . self::THEME . "' AND `code` IN (" . implode(',', $codes) . ")");
		}

		$this->menuIntegration();
	}

	/**
	 * "Use Menu Builder in the header" of 4.1.6.0 is gone: the package draws the header menu whenever it is enabled.
	 * A store that had it turned off keeps the standard menu through the status of the package in that store, which
	 * covers the same things (header tree, category groups, catalogue button) and leaves menus on layouts alone.
	 */
	private function menuIntegration(): void {
		$query = $this->db->query("SELECT `store_id`, `value` FROM `" . DB_PREFIX . "setting` WHERE `code` = 'theme_ai_simple' AND `key` = 'theme_ai_simple_menu_integration'");

		if (!$query->num_rows) {
			return;
		}

		foreach ($query->rows as $row) {
			if ((string)$row['value'] !== '0') {
				continue;
			}

			$store_id = (int)$row['store_id'];
			$this->db->query("DELETE FROM `" . DB_PREFIX . "setting` WHERE `store_id` = '" . $store_id . "' AND `key` = 'module_menu_builder_status'");
			$this->db->query("INSERT INTO `" . DB_PREFIX . "setting` SET `store_id` = '" . $store_id . "', `code` = 'module_menu_builder', `key` = 'module_menu_builder_status', `value` = '0', `serialized` = '0'");
		}

		$this->db->query("DELETE FROM `" . DB_PREFIX . "setting` WHERE `code` = 'theme_ai_simple' AND `key` = 'theme_ai_simple_menu_integration'");
	}

	/** @return array<int, array{code: string, package: string, instances: int, layouts: int, settings: bool, state: string}> */
	public function pending(): array {
		$result = [];

		foreach (self::MODULES as $code => $package) {
			$old = self::THEME . '.' . $code;
			$instances = (int)$this->db->query("SELECT COUNT(*) AS `total` FROM `" . DB_PREFIX . "module` WHERE `code` = '" . $this->db->escape($old) . "'")->row['total'];
			$layouts = (int)$this->db->query("SELECT COUNT(*) AS `total` FROM `" . DB_PREFIX . "layout_module` WHERE LEFT(`code`, " . (strlen($old) + 1) . ") = '" . $this->db->escape($old . '.') . "'")->row['total'];
			$installed = $this->owner('module', $code) === $package;
			// The header menu and the category groups live in store settings, not in instances.
			$settings = $code === 'menu_builder' && !$installed && $this->db->query("SELECT 1 FROM `" . DB_PREFIX . "setting` WHERE `key` = 'module_menu_builder_status' AND `value` = '1' LIMIT 1")->num_rows;

			if (!$instances && !$layouts && !$settings) {
				continue;
			}

			if (!is_file(DIR_EXTENSION . $package . '/admin/controller/module/' . $code . '.php')) {
				$state = 'missing';
			} elseif (!$installed) {
				$state = 'uploaded';
			} else {
				$state = 'installed';
			}

			$result[] = ['code' => $code, 'package' => $package, 'instances' => $instances, 'layouts' => $layouts, 'settings' => $settings, 'state' => $state];
		}

		return $result;
	}

	public function securityInstalled(): bool {
		return $this->owner('other', 'security') === self::SECURITY;
	}

	private function owner(string $type, string $code): string {
		$query = $this->db->query("SELECT `extension` FROM `" . DB_PREFIX . "extension` WHERE `type` = '" . $this->db->escape($type) . "' AND `code` = '" . $this->db->escape($code) . "'");

		return (string)($query->row['extension'] ?? '');
	}
}
