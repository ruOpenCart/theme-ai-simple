<?php
namespace Opencart\System\Library\Extension\OcnBenefits;

final class Benefits {
	public const ICONS = [
		'truck', 'shield-halved', 'rotate-left', 'credit-card', 'box', 'gift',
		'headset', 'clock', 'lock', 'store', 'star', 'circle-check',
		'truck-fast', 'location-dot', 'map-location-dot', 'plane', 'globe', 'box-open',
		'wallet', 'money-bill-wave', 'percent', 'tags', 'receipt', 'coins',
		'award', 'medal', 'heart', 'thumbs-up', 'handshake', 'leaf',
		'phone', 'comments', 'envelope', 'calendar-check', 'screwdriver-wrench', 'bolt'
	];

	public const COLUMNS = ['mobile' => 2, 'tablet' => 4, 'desktop' => 6];

	public static function columns(array $setting): array {
		$columns = [];
		foreach (self::COLUMNS as $size => $max) {
			$count = (int)($setting['columns_' . $size] ?? 0);
			$columns[$size] = $count >= 1 && $count <= $max ? $count : 0;
		}
		return $columns;
	}

	public static function validImage(string $raw): bool {
		$path = html_entity_decode($raw, ENT_QUOTES, 'UTF-8');
		return str_starts_with($path, 'catalog/') && !str_contains($path, '..')
			&& !str_contains($path, '\\') && !str_contains($path, "\0")
			&& is_file(DIR_IMAGE . $path);
	}

	public static function validLink(string $raw): bool {
		$link = trim(html_entity_decode($raw, ENT_QUOTES, 'UTF-8'));
		if ($link === '') {
			return true;
		}

		if (mb_strlen($link, 'UTF-8') > 1024 || preg_match('/[\x00-\x20\x7f\\\\]/', $link)) {
			return false;
		}

		if (str_starts_with($link, '/')) {
			return !str_starts_with($link, '//');
		}

		if (str_starts_with($link, 'index.php?')) {
			return strlen($link) > 10;
		}

		$url = parse_url($link);
		return !empty($url['host']) && !isset($url['user']) && !isset($url['pass'])
			&& in_array(strtolower($url['scheme'] ?? ''), ['http', 'https'], true);
	}
}
