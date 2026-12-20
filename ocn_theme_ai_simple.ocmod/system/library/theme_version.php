<?php
namespace Opencart\System\Library\Extension\OcnThemeAiSimple;

final class ThemeVersion {
	public static function valid(string $version): bool {
		$number = '(?:0|[1-9][0-9]*)';
		$id = '[0-9A-Za-z-]+';
		if (!preg_match("~^$number\\.$number\\.$number(?:-($id(?:\\.$id)*))?(?:\\+$id(?:\\.$id)*)?$~D", $version, $match)) {
			return false;
		}

		// Only numeric prerelease identifiers forbid leading zeroes. Build identifiers allow them.
		return !isset($match[1]) || !preg_match('/(?:^|\.)0[0-9]+(?:\.|$)/D', $match[1]);
	}

	public static function compare(string $a, string $b): int {
		if (!self::valid($a) || !self::valid($b)) {
			throw new \InvalidArgumentException('Invalid SemVer version');
		}

		$left = explode('-', explode('+', $a, 2)[0], 2);
		$right = explode('-', explode('+', $b, 2)[0], 2);
		$core = self::identifiers($left[0], $right[0]);
		if ($core !== 0) {
			return $core;
		}
		if (!isset($left[1], $right[1])) {
			return count($right) <=> count($left);
		}

		return self::identifiers($left[1], $right[1]);
	}

	private static function identifiers(string $a, string $b): int {
		$left = explode('.', $a);
		$right = explode('.', $b);
		foreach ($left as $i => $x) {
			if (!isset($right[$i])) {
				return 1;
			}
			$y = $right[$i];
			if ($x === $y) {
				continue;
			}
			$numeric = preg_match('/^[0-9]+$/D', $x);
			$other = preg_match('/^[0-9]+$/D', $y);
			if ($numeric !== $other) {
				return $other <=> $numeric;
			}
			// SemVer has no integer size limit. Compare decimal strings without casting.
			if ($numeric && strlen($x) !== strlen($y)) {
				return strlen($x) <=> strlen($y);
			}
			return strcmp($x, $y) <=> 0;
		}

		return count($left) <=> count($right);
	}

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

		return self::valid($version) ? $version : '';
	}
}
