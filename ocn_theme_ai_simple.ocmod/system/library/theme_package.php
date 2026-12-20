<?php
namespace Opencart\System\Library\Extension\OcnThemeAiSimple;

final class ThemePackage {
	public static function compatibility(array $manifest, string $core, string $php): array {
		$requirements = $manifest['compatibility'] ?? [];
		$minimum = $requirements['opencart_min'] ?? null;
		$tested = $requirements['opencart_tested'] ?? null;
		$phpMin = $requirements['php_min'] ?? null;
		$invalid = ['status' => 'invalid', 'opencart_min' => '', 'opencart_tested' => [], 'php_min' => ''];
		$corePattern = '/^\d+\.\d+\.\d+\.\d+$/D';

		if (!is_string($minimum) || !preg_match($corePattern, $minimum)
			|| !is_string($phpMin) || !preg_match('/^\d+\.\d+(?:\.\d+)?$/D', $phpMin)
			|| !is_array($tested) || !array_is_list($tested) || !$tested) {
			return $invalid;
		}

		foreach ($tested as $version) {
			if (!is_string($version) || !preg_match($corePattern, $version) || version_compare($version, $minimum, '<')) {
				return $invalid;
			}
		}

		$phpFloor = substr_count($phpMin, '.') === 1 ? $phpMin . '.0' : $phpMin;
		$status = match (true) {
			version_compare($php, $phpFloor, '<') => 'unsupported',
			!preg_match($corePattern, $core) => 'untested',
			version_compare($core, $minimum, '<') => 'unsupported',
			in_array($core, $tested, true) => 'tested',
			default => 'untested'
		};

		return ['status' => $status, 'opencart_min' => $minimum, 'opencart_tested' => $tested, 'php_min' => $phpMin];
	}

	public static function extractedFile(string $name): bool {
		$modules = 'wall|popular|slider|benefits|collections|footer|menu_builder|feedback|quick_order|ocn_search|restock';

		return (bool)preg_match('~^(?:admin|catalog)/(?:controller|model|language/[a-z-]+|view/template)/module/(?:' . $modules . ')\.(?:php|twig)$'
			. '|^(?:admin|catalog)/view/(?:stylesheet|javascript)/(?:' . $modules . '|menu_tree)\.(?:css|js)$'
			. '|^admin/model/(?:benefits|collections|footer|menu_builder|menu_tree|feedback|quick_order|restock_setup)\.php$'
			. '|^admin/view/template/module/(?:editor|tree)\.twig$'
			. '|^catalog/model/catalog/(?:menu_builder|product_review|restock)\.php$'
			. '|^catalog/model/module/(?:quick_order|ocn_search)\.php$'
			. '|^catalog/model/(?:feedback|review|search)\.php$'
			. '|^catalog/controller/(?:search|product/review_media|product/restock|cron/restock)\.php$'
			. '|^catalog/controller/event/(?:security|viewed|footer|menu_builder|review|button|search)\.php$'
			. '|^catalog/language/[a-z-]+/product/restock\.php$'
			. '|^catalog/view/template/product/restock(?:_manage)?\.twig$'
			. '|^catalog/language/[a-z-]+/event/security\.php$'
			. '|^system/library/(?:benefits|footer_link|review_changes|review_media|search)\.php$'
			. '|^admin/(?:model|language/[a-z-]+|view/template)/privacy/[a-z_]+\.(?:php|twig)$'
			. '|^admin/view/(?:stylesheet|javascript)/privacy(?:-preview)?\.(?:css|js)$'
			. '|^catalog/(?:controller|model|language/[a-z-]+)/other/(?:consent|cookie)\.php$'
			. '|^catalog/view/template/other/consent\.twig$'
			. '|^system/config/privacy\.php$~', $name);
	}
}
