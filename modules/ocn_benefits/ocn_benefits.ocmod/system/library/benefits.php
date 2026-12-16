<?php
namespace Opencart\System\Library\Extension\OcnBenefits;

final class Benefits {
	public const ICONS = [
		'truck', 'shield-halved', 'rotate-left', 'credit-card', 'box', 'gift',
		'headset', 'clock', 'lock', 'store', 'star', 'circle-check'
	];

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
