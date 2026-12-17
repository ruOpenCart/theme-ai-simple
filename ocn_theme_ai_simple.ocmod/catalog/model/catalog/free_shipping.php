<?php
namespace Opencart\Catalog\Model\Extension\OcnThemeAiSimple\Catalog;

class FreeShipping extends \Opencart\System\Engine\Model {
	public function getIndicator(): array {
		if (!$this->config->get('shipping_free_status')
			|| ($this->config->get('config_customer_price') && !$this->customer->isLogged())
			|| !$this->cart->hasShipping()) return [];

		// Only the built-in provider has a known threshold and geographic rule.
		$this->load->model('setting/extension');
		$extension = $this->model_setting_extension->getExtensionByCode('shipping', 'free');
		if (($extension['extension'] ?? '') !== 'opencart') return [];
		$threshold = $this->config->get('shipping_free_total');
		if ($threshold === '') $threshold = 0;
		if (!is_numeric($threshold) || !is_finite((float)$threshold) || $threshold < 0) return [];
		$threshold = (float)$threshold;
		$geo = filter_var($this->config->get('shipping_free_geo_zone_id'), FILTER_VALIDATE_INT);
		if ($geo === false || $geo < 0) return [];
		$address = $this->session->data['shipping_address'] ?? [];
		if (!is_array($address)) return [];
		if ($geo) {
			$country = filter_var($address['country_id'] ?? null, FILTER_VALIDATE_INT);
			$zone = filter_var($address['zone_id'] ?? null, FILTER_VALIDATE_INT);
			if (!$country || $country < 0 || $zone === false || $zone < 0) return [];
		}

		// Free::getQuote compares product totals after product discounts and
		// options, before taxes and order-level adjustments (coupon, points).
		$subtotal = $this->cart->getSubTotal();
		if (!is_finite($subtotal) || $subtotal < 0) return [];
		$currency = $this->session->data['currency'] ?? '';
		if (!$this->currency->has($currency) || $this->currency->getValue($currency) <= 0) return [];
		if ($subtotal < $threshold) {
			if ($geo) {
				$this->load->model('localisation/geo_zone');
				if (!$this->model_localisation_geo_zone->getGeoZone($geo, $country, $zone)) return [];
			}
			$left = $threshold - $subtotal;
			// Do not promise free shipping for a remainder rounded down to zero.
			if ($this->currency->format($left, $currency, 0, false) <= 0) return [];
			return [
				'available' => false,
				'left' => $this->currency->format($left, $currency),
				'progress' => min(99, (int)floor(100 * $subtotal / $threshold))
			];
		}

		$this->load->model('extension/opencart/shipping/free');
		$method = $this->model_extension_opencart_shipping_free->getQuote($address + ['country_id' => 0, 'zone_id' => 0]);
		$quote = $method['quote']['free'] ?? [];
		if (!empty($method['error']) || ($method['code'] ?? '') !== 'free' || ($quote['code'] ?? '') !== 'free.free'
			|| !is_numeric($quote['cost'] ?? null) || (float)$quote['cost'] !== 0.0) return [];

		return ['available' => true, 'progress' => $threshold > 0 ? 100 : null];
	}
}
