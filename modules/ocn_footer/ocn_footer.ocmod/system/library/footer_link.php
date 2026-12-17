<?php
namespace Opencart\System\Library\Extension\OcnFooter;

class FooterLink {
	public static function valid(string $link): bool {
		if ($link === '') {
			return true;
		}
		if (preg_match('/[\x00-\x20\x7f\\\\]/', $link)) {
			return false;
		}
		if (str_starts_with($link, '/') || str_starts_with($link, 'index.php?')) {
			return !str_starts_with($link, '//');
		}
		return preg_match('#^https?://#i', $link) && filter_var($link, FILTER_VALIDATE_URL);
	}
}
