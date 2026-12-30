<?php
namespace Opencart\System\Library\Extension\OcnThemeAiSimple;

final class CheckoutFields {
	public const OPTIONAL = ['telephone', 'company', 'address_2', 'newsletter', 'comment'];

	public static function normalize(mixed $settings): array {
		$settings = is_array($settings) ? $settings : [];
		$result = ['order' => ($settings['order'] ?? '') === 'contacts_first' ? 'contacts_first' : 'names_first'];

		$layout = $settings['layout'] ?? '';
		$result['layout'] = in_array($layout, ['delivery_first', 'single'], true) ? $layout : 'standard';
		$result['address_order'] = ($settings['address_order'] ?? '') === 'region_first' ? 'region_first' : 'street_first';
		foreach (['next_method', 'cart_bar'] as $key) {
			$result[$key] = (int)!in_array($settings[$key] ?? ($key === 'next_method'), [0, '0', false], true);
		}
		$result['summary'] = ($settings['summary'] ?? '') === 'compact' ? 'compact' : 'expanded';
		foreach (self::OPTIONAL as $key) {
			$result[$key] = (int)!in_array($settings[$key] ?? 1, [0, '0', false], true);
		}

		return $result;
	}
}
