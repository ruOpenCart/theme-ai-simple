<?php
namespace Opencart\System\Library\Extension\OcnThemeAiSimple;

final class ThemeVersion {
	public static function get(): string {
		$manifest = DIR_EXTENSION . 'ocn_theme_ai_simple/install.json';
		$json = @file_get_contents($manifest);
		if ($json === false) {
			return '';
		}

		$package = json_decode($json, true);
		$version = $package['version'] ?? '';

		if (($package['code'] ?? '') !== 'ocn_theme_ai_simple' || !is_string($version)) {
			return '';
		}

		return preg_match('/^\d+\.\d+\.\d+\.\d+$/D', $version) ? $version : '';
	}
}
