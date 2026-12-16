<?php
namespace Opencart\System\Library\Extension\OcnThemeAiSimple;

final class Notice {
	public const DEFAULTS = [
		'status'      => 0,
		'description' => [],
		'background'  => '#1059c9',
		'color'       => '#ffffff',
		'start'       => '',
		'end'         => '',
		'dismissible' => 1
	];

	public static function validLink(string $link): bool {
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

	public static function validDate(string $value): bool {
		if ($value === '') {
			return true;
		}

		if (!preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}$/D', $value) || str_starts_with($value, '0000')) {
			return false;
		}

		$date = \DateTimeImmutable::createFromFormat('!Y-m-d\TH:i', $value, new \DateTimeZone('UTC'));
		return $date && $date->format('Y-m-d\TH:i') === $value;
	}
}
