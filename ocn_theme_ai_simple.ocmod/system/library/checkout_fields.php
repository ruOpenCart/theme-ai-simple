<?php
namespace Opencart\System\Library\Extension\OcnThemeAiSimple;

final class CheckoutFields {
	public const OPTIONAL = ['telephone', 'company', 'address_2', 'newsletter', 'comment'];

	public static function normalize(mixed $settings): array {
		$settings = is_array($settings) ? $settings : [];
		$result = ['order' => ($settings['order'] ?? '') === 'contacts_first' ? 'contacts_first' : 'names_first'];

		foreach (self::OPTIONAL as $key) {
			$result[$key] = (int)!in_array($settings[$key] ?? 1, [0, '0', false], true);
		}

		return $result;
	}
}
