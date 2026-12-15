<?php
namespace Opencart\System\Library\Extension\OcnThemeAiSimple;

final class StyleSettings {
	private const TOP_NAV = ['currency', 'language', 'mode', 'settings', 'contact', 'account', 'wishlist', 'compare', 'checkout'];
	private const MOBILE_NAV = ['currency', 'language', 'mode', 'settings', 'contact'];

	public static function topNav(mixed $settings): array {
		$result = [];
		foreach (self::TOP_NAV as $item) {
			$result[$item]['desktop'] = ($settings[$item]['desktop'] ?? '') === 'icon' ? 'icon' : 'full';
			if (in_array($item, self::MOBILE_NAV, true)) {
				$result[$item]['mobile'] = ($settings[$item]['mobile'] ?? '') === 'full' ? 'full' : 'icon';
			}
		}
		return $result;
	}

	public const PRESETS = [
		'classic'  => ['width' => 'normal', 'radius' => 'normal', 'shadow' => 'light', 'density' => 'normal'],
		'compact'  => ['width' => 'wide', 'radius' => 'normal', 'shadow' => 'none', 'density' => 'compact'],
		'minimal'  => ['width' => 'normal', 'radius' => 'square', 'shadow' => 'none', 'density' => 'normal'],
		'soft'     => ['width' => 'normal', 'radius' => 'round', 'shadow' => 'deep', 'density' => 'normal'],
		'showcase' => ['width' => 'normal', 'radius' => 'normal', 'shadow' => 'light', 'density' => 'airy']
	];

	private const VALUES = [
		'width'   => ['auto', 'narrow', 'normal', 'wide'],
		'radius'  => ['auto', 'square', 'normal', 'round'],
		'shadow'  => ['auto', 'none', 'light', 'deep'],
		'density' => ['auto', 'compact', 'normal', 'airy'],
		'font'    => ['normal', 'small', 'large'],
		'mode'    => ['auto', 'light', 'dark']
	];

	public static function read(array $settings): array {
		$style = $settings['theme_ai_simple_style'] ?? 'classic';
		$options = $settings['theme_ai_simple_style_allowed'] ?? array_keys(self::PRESETS);
		$values = (array)($settings['theme_ai_simple_style_values'] ?? []);
		$permissions = (array)($settings['theme_ai_simple_user_settings'] ?? ['menu_sticky']);
		// Older themes always exposed the light/dark switch.
		if (!isset($settings['theme_ai_simple_style_values'])) {
			$permissions[] = 'mode';
		}

		$data = [
			'ocn_styles'        => self::PRESETS,
			'ocn_style'         => is_string($style) && isset(self::PRESETS[$style]) ? $style : 'classic',
			'ocn_style_options' => self::select(array_keys(self::PRESETS), $options),
			'ocn_user_settings' => self::select(['menu_sticky', 'menu_full_width', 'palette', 'style', 'density', 'font', 'mode'], $permissions)
		];

		foreach (self::VALUES as $key => $choices) {
			$value = $values[$key] ?? null;
			$data['ocn_style_values'][$key] = in_array($value, $choices, true) ? $value : $choices[0];
		}

		return $data;
	}

	private static function select(array $choices, mixed $input): array {
		return array_values(array_filter($choices, static fn($key) => in_array($key, (array)$input, true)));
	}
}
