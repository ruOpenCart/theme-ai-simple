<?php
namespace Opencart\System\Library\Extension\OcnThemeAiSimple;

final class StyleSettings {
	public const LOADING_EFFECTS = ['bar', 'dim', 'spinner', 'text', 'section'];
	public const SPINNER_SIZES = ['small' => 28, 'normal' => 44, 'large' => 60];
	public const LOADING_STYLES = ['spinner_style' => ['border', 'grow'], 'bar_style' => ['moving', 'striped', 'animated']];
	public const LOADING_RANGES = ['thickness' => [2, 6], 'opacity' => [10, 80]];

	public static function loading(mixed $settings, array &$invalid = []): array {
		$values = ['bar' => 1, 'dim' => 0, 'spinner' => 0, 'text' => 0, 'spinner_size' => 'normal', 'spinner_color' => '', 'section' => 1, 'color' => '', 'thickness' => 3, 'opacity' => 35];
		foreach (self::LOADING_STYLES as $key => $choices) {
			$values[$key] = $choices[0];
		}

		if (!is_array($settings)) {
			$invalid[] = 'mode';
			return $values;
		}

		// Older settings and backups used one preset for several effects.
		if (isset($settings['mode'])) {
			$effects = match ($settings['mode']) {
				'block' => ['bar', 'section'],
				'bar' => ['bar'],
				'overlay' => ['dim', 'spinner'],
				'none' => [],
				default => null
			};

			if ($effects === null) {
				$invalid[] = 'mode';
			} else {
				foreach (self::LOADING_EFFECTS as $effect) {
					$values[$effect] = (int)in_array($effect, $effects, true);
				}
			}
		}

		foreach (array_intersect_key($settings, $values) as $key => $value) {
			if (in_array($key, self::LOADING_EFFECTS, true) && in_array($value, [0, 1, '0', '1'], true)) {
				$values[$key] = (int)$value;
			} elseif (isset(self::LOADING_STYLES[$key]) && in_array($value, self::LOADING_STYLES[$key], true)) {
				$values[$key] = $value;
			} elseif ($key === 'spinner_size' && is_string($value) && isset(self::SPINNER_SIZES[$value])) {
				$values[$key] = $value;
			} elseif (in_array($key, ['color', 'spinner_color'], true) && is_string($value) && ($value === '' || preg_match('/^#[a-fA-F0-9]{6}$/D', $value))) {
				$values[$key] = $value;
			} elseif (isset(self::LOADING_RANGES[$key]) && (is_int($value) || is_string($value)) && ctype_digit((string)$value)
				&& (int)$value >= self::LOADING_RANGES[$key][0] && (int)$value <= self::LOADING_RANGES[$key][1]) {
				$values[$key] = (int)$value;
			} else {
				$invalid[] = in_array($key, self::LOADING_EFFECTS, true) ? 'mode' : $key;
			}
		}

		return $values;
	}

	public const CATALOG_COLUMNS = ['sm' => 2, 'md' => 3, 'lg' => 4, 'xl' => 5, 'xxl' => 6];

	public static function catalogColumns(mixed $columns): array {
		$result = [];
		foreach (self::CATALOG_COLUMNS as $size => $max) {
			$value = $columns[$size] ?? 0;
			$result[$size] = (is_string($value) || is_int($value)) && in_array((string)$value, array_map('strval', range(1, $max)), true) ? (int)$value : 0;
		}

		return $result;
	}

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
