<?php
namespace Opencart\Admin\Model\Extension\OcnThemeAiSimple;

/**
 * Modules that AI Simple 4.1.6.0 shipped inside the theme and that now come as standalone OCN packages.
 *
 * The theme keeps their data: instances "ocn_theme_ai_simple.<code>", layout assignments and permissions stay
 * until the package moves them to its own code during installation. The theme only reports what is left and
 * gives up the stale registration of the module code once the package files are present.
 */
class Extracted extends \Opencart\System\Engine\Model {
	private const THEME = 'ocn_theme_ai_simple';
	private const MODULES = ['wall' => 'ocn_wall', 'popular' => 'ocn_popular'];
	private const SECURITY = 'ocn_security';

	/**
	 * Extensions > Modules counts a code as installed while any extension holds its row. The row left by the theme
	 * would mark the package as installed without its permission, so the editor could not open and the package
	 * would never run its transfer. OpenCart deletes such a row itself when no controller provides the code.
	 * Settings, instances and layouts are not touched.
	 */
	public function release(): void {
		$codes = [];

		foreach (self::MODULES as $code => $package) {
			if (is_file(DIR_EXTENSION . $package . '/admin/controller/module/' . $code . '.php') && !is_file(DIR_EXTENSION . self::THEME . '/admin/controller/module/' . $code . '.php')) {
				$codes[] = "'" . $this->db->escape($code) . "'";
			}
		}

		if ($codes) {
			$this->db->query("DELETE FROM `" . DB_PREFIX . "extension` WHERE `type` = 'module' AND `extension` = '" . self::THEME . "' AND `code` IN (" . implode(',', $codes) . ")");
		}
	}

	/** @return array<int, array{code: string, package: string, instances: int, layouts: int, state: string}> */
	public function pending(): array {
		$result = [];

		foreach (self::MODULES as $code => $package) {
			$old = self::THEME . '.' . $code;
			$instances = (int)$this->db->query("SELECT COUNT(*) AS `total` FROM `" . DB_PREFIX . "module` WHERE `code` = '" . $this->db->escape($old) . "'")->row['total'];
			$layouts = (int)$this->db->query("SELECT COUNT(*) AS `total` FROM `" . DB_PREFIX . "layout_module` WHERE LEFT(`code`, " . (strlen($old) + 1) . ") = '" . $this->db->escape($old . '.') . "'")->row['total'];

			if (!$instances && !$layouts) {
				continue;
			}

			if (!is_file(DIR_EXTENSION . $package . '/admin/controller/module/' . $code . '.php')) {
				$state = 'missing';
			} elseif ($this->owner('module', $code) !== $package) {
				$state = 'uploaded';
			} else {
				$state = 'installed';
			}

			$result[] = ['code' => $code, 'package' => $package, 'instances' => $instances, 'layouts' => $layouts, 'state' => $state];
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
