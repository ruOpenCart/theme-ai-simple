<?php
namespace Opencart\System\Library\Extension\OcnThemeAiSimple;

final class StyleSettings {
	public const CARD_PARTS = ['badges', 'description', 'tax', 'rating', 'quick', 'wishlist', 'compare'];
	public const MOBILE_ITEMS = ['home', 'catalog', 'search', 'wishlist', 'compare', 'cart', 'account', 'filters'];

	public static function cardParts(mixed $settings): array {
		$result = [];
		foreach (self::CARD_PARTS as $key) {
			$result[$key] = !in_array($settings[$key] ?? 1, [0, '0', false], true);
		}
		return $result;
	}

	public static function mobileNav(mixed $settings): array {
		$result = [];
		$result['bar'] = in_array($settings['bar'] ?? '', ['island','compact','dock'], true) ? $settings['bar'] : 'classic';
		$result['search_view'] = ($settings['search_view'] ?? '') === 'sheet' ? 'sheet' : 'full';
		$result['menu'] = ($settings['menu'] ?? '') === 'tiles' ? 'tiles' : 'list';
		foreach (['labels', 'home', 'wishlist', 'compare', 'gestures', 'find', 'dense', 'filters'] as $key) {
			$value = $settings[$key] ?? null;
			$result[$key] = in_array($value, [0, 1, '0', '1', true, false], true) ? (bool)$value : $key === 'labels';
		}
		foreach (self::MOBILE_ITEMS as $index => $key) {
			$order = filter_var($settings['order'][$key] ?? null, FILTER_VALIDATE_INT);
			$result['order'][$key] = $order !== false && $order >= 0 && $order <= 999 ? $order : ($index + 1) * 10;
		}
		asort($result['order'], SORT_NUMERIC);
		return $result;
	}

	public static function footerLayout(mixed $value): string {
		return in_array($value, ['classic', 'dark', 'compact'], true) ? $value : 'classic';
	}

	public static function headerLayout(mixed $value): string {
		return in_array($value, ['classic', 'wide', 'compact'], true) ? $value : 'classic';
	}

	public const BADGE_ORDERS = [
		'sale,new,rated', 'sale,rated,new', 'new,sale,rated',
		'new,rated,sale', 'rated,sale,new', 'rated,new,sale'
	];

	public static function orderedBadges(array $badges, string $order, bool $tile): array {
		$result = [];
		foreach (explode(',', $order) as $key) {
			if (!empty($badges[$key])) $result[$key] = $badges[$key];
			if ($tile && count($result) === 2) break;
		}
		return $result;
	}

	public const PRODUCT_TABS = ['description', 'specification', 'review', 'custom1', 'custom2', 'custom3'];
	public const PRODUCT_LIMITS = ['title' => 80, 'text' => 4000];
	public const PRODUCT_PROGRESS_COLOR = '#ffad14';

	public static function product(mixed $settings, array &$invalid = []): array {
		if (!is_array($settings)) $settings = [];
		$result = ['sticky' => 1, 'sticky_desktop' => 0, 'nav_sticky' => 0, 'progress' => 0, 'sale' => 1, 'new' => 1, 'rated' => 1];
		foreach ($result as $key => $default) {
			$value = $settings[$key] ?? $default;
			if (in_array($value, [0, 1, '0', '1'], true)) $result[$key] = (int)$value;
			else $invalid['warning'] = 'settings';
		}
		$order = $settings['badge_order'] ?? self::BADGE_ORDERS[0];
		if (!in_array($order, self::BADGE_ORDERS, true)) {
			$invalid['badge_order'] = 'badge_order';
			$order = self::BADGE_ORDERS[0];
		}
		$result['badge_order'] = $order;
		$color = $settings['progress_color'] ?? self::PRODUCT_PROGRESS_COLOR;
		if (!is_string($color) || !preg_match('/^#[0-9a-fA-F]{6}$/D', $color)) {
			$invalid['progress_color'] = 'progress_color';
			$color = self::PRODUCT_PROGRESS_COLOR;
		}
		$result['progress_color'] = strtolower($color);
		$result['layout'] = $settings['layout'] ?? 'tabs';
		if (!in_array($result['layout'], ['tabs', 'sections', 'sidebar'], true)) {
			$invalid['layout'] = 'layout';
			$result['layout'] = 'tabs';
		}
		$days = filter_var($settings['days'] ?? 30, FILTER_VALIDATE_INT);
		if ($days < 1 || $days > 365) {
			$invalid['days'] = 'days';
			$days = 30;
		}
		$result['days'] = $days;
		foreach (self::PRODUCT_TABS as $index => $id) {
			$tab = $settings['tabs'][$id] ?? [];
			$custom = str_starts_with($id, 'custom');
			$status = $tab['status'] ?? (int)!$custom;
			if (!in_array($status, [0, 1, '0', '1'], true)) {
				$invalid['warning'] = 'settings';
				$status = (int)!$custom;
			}
			$order = filter_var($tab['sort_order'] ?? ($index + 1) * 10, FILTER_VALIDATE_INT);
			if ($order === false || $order < 0 || $order > 999) {
				$invalid[$id . '_sort'] = 'sort';
				$order = ($index + 1) * 10;
			}
			$result['tabs'][$id] = ['status' => (int)$status, 'sort_order' => $order];
			if (!$custom) continue;

			$result['tabs'][$id]['description'] = [];
			foreach ((array)($tab['description'] ?? []) as $language_id => $row) {
				if (!is_int($language_id) || $language_id < 1) continue;
				$values = [];
				foreach (self::PRODUCT_LIMITS as $key => $limit) {
					$value = $row[$key] ?? '';
					$plain = is_string($value) ? trim(html_entity_decode($value, ENT_QUOTES, 'UTF-8')) : '';
					if (!is_string($value) || mb_strlen($plain, 'UTF-8') > $limit || strip_tags($plain) !== $plain) {
						$invalid[$id . '_' . $key . '_' . $language_id] = $key;
						$plain = '';
					}
					$values[$key] = htmlspecialchars($plain, ENT_QUOTES, 'UTF-8');
				}
				$result['tabs'][$id]['description'][$language_id] = $values;
			}
		}
		return $result;
	}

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

	// Read only plain labels and safe URLs, including settings restored from a backup.
	public static function topLinks(mixed $settings, array &$invalid = []): array {
		if (!is_array($settings)) {
			$invalid['warning'] = 'settings';
			return [];
		}
		$links = [];
		foreach ($settings as $index => $row) {
			if (!is_int($index) || !is_array($row)) {
				$invalid['warning'] = 'settings';
				continue;
			}
			$title = [];
			foreach ((array)($row['title'] ?? []) as $id => $value) {
				if (!is_int($id) || $id < 1) continue;
				$label = is_string($value) ? trim(html_entity_decode($value, ENT_QUOTES, 'UTF-8')) : '';
				if (!is_string($value) || mb_strlen($label, 'UTF-8') > 80 || strip_tags($label) !== $label) {
					$invalid[$index . '_title_' . $id] = 'title';
				} elseif ($label !== '') {
					$title[$id] = $label;
				}
			}
			if (!$title) {
				$id = array_key_first((array)($row['title'] ?? []));
				if (is_int($id)) $invalid[$index . '_title_' . $id] ??= 'required';
				else $invalid['warning'] = 'required';
			}
			$href = is_string($row['href'] ?? null) ? trim(html_entity_decode($row['href'], ENT_QUOTES, 'UTF-8')) : '';
			if ($href === '' || !Notice::validLink($href)) {
				$invalid[$index . '_href'] = 'href';
				continue;
			}
			$order = filter_var($row['sort_order'] ?? 0, FILTER_VALIDATE_INT);
			if ($order === false || $order < 0 || $order > 999) {
				$invalid[$index . '_sort_order'] = 'sort';
				continue;
			}
			if ($title) $links[] = ['title' => $title, 'href' => $href, 'sort_order' => $order];
		}
		return $links;
	}

	public const BACK_TOP_ICONS = ['arrow-up', 'chevron-up', 'angles-up', 'circle-up', 'rocket'];
	public const BACK_TOP_SIZES = [44, 52, 60];

	public static function backTop(mixed $settings, array &$invalid = []): array {
		$values = ['status' => 0, 'mobile' => 1, 'type' => 'icon', 'icon' => 'arrow-up', 'image' => '', 'side' => 'right', 'threshold' => 400, 'size' => 44];
		if (!is_array($settings)) {
			$invalid[] = 'settings';
			return $values;
		}
		foreach (array_intersect_key($settings, $values) as $key => $value) {
			$valid = match ($key) {
				'status', 'mobile' => in_array($value, [0, 1, '0', '1'], true),
				'type' => in_array($value, ['icon', 'image'], true),
				'icon' => in_array($value, self::BACK_TOP_ICONS, true),
				'side' => in_array($value, ['left', 'right'], true),
				'size' => in_array(filter_var($value, FILTER_VALIDATE_INT), self::BACK_TOP_SIZES, true),
				'threshold' => filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => 5000]]) !== false,
				'image' => is_string($value) && ($value === '' || self::backTopImage($value))
			};
			if (!$valid) {
				$invalid[] = $key;
				continue;
			}
			$values[$key] = is_int($values[$key]) ? (int)$value : $value;
		}
		if ($values['type'] === 'image' && $values['image'] === '') {
			if (!in_array('image', $invalid, true)) $invalid[] = 'image';
			$values['type'] = 'icon';
		}
		return $values;
	}

	private static function backTopImage(string $value): bool {
		$path = html_entity_decode($value, ENT_QUOTES, 'UTF-8');
		if (!str_starts_with($path, 'catalog/') || str_contains($path, '..') || preg_match('/[\x00-\x1f\\\\:]/', $path)
			|| !preg_match('/\.(?:png|jpe?g|gif|webp)$/iD', $path)) return false;
		$root = realpath(DIR_IMAGE . 'catalog');
		$file = realpath(DIR_IMAGE . $path);
		return $root && $file && str_starts_with($file, $root . DIRECTORY_SEPARATOR) && is_file($file);
	}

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

	public const VALUES = [
		'width'   => ['auto', 'narrow', 'normal', 'wide', 'custom', 'fluid'],
		'typeface' => ['system', 'golos', 'manrope', 'lora'],
		'font_source' => ['local', 'google'],
		'radius'  => ['auto', 'square', 'normal', 'round'],
		'shadow'  => ['auto', 'none', 'light', 'deep'],
		'density' => ['auto', 'compact', 'normal', 'airy'],
		'font'    => ['normal', 'small', 'large'],
		'mode'    => ['auto', 'light', 'dark']
	];

	public static function customWidth(mixed $width): ?int {
		$value = filter_var($width, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1024, 'max_range' => 2560]]);
		return $value === false ? null : $value;
	}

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

		$data['ocn_style_values']['max_width'] = self::customWidth($values['max_width'] ?? null) ?? 1440;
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
