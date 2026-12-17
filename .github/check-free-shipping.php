<?php
// Exercise the packaged model independently of a database and customer session.
namespace Opencart\System\Engine;

use Opencart\Catalog\Model\Extension\OcnThemeAiSimple\Catalog\FreeShipping;

class Model {
	public array $data = ['currency' => 'EUR'];
	public array $settings = ['shipping_free_status' => 1, 'shipping_free_total' => '100', 'shipping_free_geo_zone_id' => 0];
	public bool $physical = true;
	public float $amount = 60;
	public string $provider = 'opencart';
	public array $quote = [];

	public function __get(string $name): self { return $this; }
	public function model(string $route): void {}
	public function get(string $key): mixed { return $this->settings[$key] ?? null; }
	public function hasShipping(): bool { return $this->physical; }
	public function isLogged(): bool { return false; }
	public function getSubTotal(): float { return $this->amount; }
	public function getExtensionByCode(string $type, string $code): array { return ['extension' => $this->provider]; }
	public function has(string $currency): bool { return $currency === 'EUR'; }
	public function getValue(string $currency): float { return 0.8; }
	public function format(float $value, string $currency, float $rate = 0, bool $format = true): string|float {
		$converted = round($value * $this->getValue($currency), 2);
		return $format ? $converted . ' ' . $currency : $converted;
	}
	public function getGeoZone(int $geo, int $country, int $zone): array {
		return [$geo, $country, $zone] === [4, 1, 2] ? ['zone_id' => 2] : [];
	}
	public function getQuote(array $address): array { return $this->quote; }
}

require dirname(__DIR__) . '/build/staging/catalog/model/catalog/free_shipping.php';
$shipping = new FreeShipping();
$check = function (array $expected, string $case) use ($shipping): void {
	if ($shipping->getIndicator() !== $expected) throw new \RuntimeException($case);
};
$partial = ['available' => false, 'left' => '32 EUR', 'progress' => 60];
$check($partial, 'Threshold in the store currency, remainder in the selected currency');
$shipping->settings['shipping_free_geo_zone_id'] = 4;
$check([], 'No address');
$shipping->data['shipping_address'] = ['country_id' => 1, 'zone_id' => 3];
$check([], 'Outside the delivery zone');
$shipping->data['shipping_address']['zone_id'] = 2;
$check($partial, 'Eligible address');
$shipping->amount = 100;
$check([], 'No confirmed quote');
$shipping->quote = ['code' => 'free', 'quote' => ['free' => ['code' => 'free.free', 'cost' => 0]]];
$check(['available' => true, 'progress' => 100], 'Exact threshold');
$shipping->settings['shipping_free_total'] = '';
$check(['available' => true, 'progress' => null], 'No minimum');
$shipping->settings['shipping_free_total'] = '100';
$shipping->quote['quote']['free']['cost'] = 5;
$check([], 'Delivery has a cost');
$shipping->amount = 60;
$shipping->provider = 'custom';
$check([], 'Unknown shipping extension');
$shipping->provider = 'opencart';
$shipping->physical = false;
$check([], 'Digital items only');
$shipping->physical = true;
$shipping->settings['config_customer_price'] = 1;
$check([], 'Guest with hidden prices');
echo "Free shipping checks passed.\n";
