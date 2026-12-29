<?php
namespace Opencart\Catalog\Controller\Extension\OcnThemeAiSimple\Checkout;

class Basket extends \Opencart\System\Engine\Controller {
	public function index(): void {
		$post = $this->request->post;
		$result = [];
		$token = $this->session->data['ai_basket'] ?? '';
		if ($token && is_string($post['token'] ?? null) && hash_equals($token, $post['token'])
			&& $this->config->get('config_theme') === 'ai_simple' && $this->config->get('theme_ai_simple_status')) {
			$mode = $post['mode'] ?? '';
			if ($mode === 'zones' || $mode === 'estimate') {
				$result = $this->delivery($mode, $post);
			} elseif (in_array($mode, ['edit','preview','restore'], true) && is_string($post['items'] ?? null) && strlen($post['items']) <= 6000) {
				$items = json_decode(html_entity_decode($post['items'], ENT_QUOTES, 'UTF-8'), true, 8);
				$key = $mode === 'edit' ? filter_var($post['key'] ?? null, FILTER_VALIDATE_INT) : 0;
				if (is_array($items) && ($mode !== 'edit' || $key > 0)) {
					$this->load->model('extension/ocn_theme_ai_simple/checkout/basket');
					$result['lines'] = $this->model_extension_ocn_theme_ai_simple_checkout_basket->apply($items, $key, $mode === 'preview');
				}
			}
		}
		$this->response->addHeader('Content-Type: application/json');
		$this->response->addHeader('Cache-Control: private, no-store');
		$this->response->setOutput(json_encode((object)$result));
	}

	private function delivery(string $mode, array $post): array {
		if (!$this->cart->hasShipping()) return [];
		$this->load->model('localisation/country');
		$this->load->model('localisation/zone');
		$id = (int)($post['country_id'] ?? 0);
		$country = $this->model_localisation_country->getCountry($id);
		if (!$country) return [];
		$zones = array_column($this->model_localisation_zone->getZonesByCountryId($id), null, 'zone_id');
		if ($mode === 'zones') return ['zones' => array_values($zones)];
		$zone = (int)($post['zone_id'] ?? 0);
		if (($zones && !isset($zones[$zone])) || (!$zones && $zone)) return [];
		$city = is_string($post['city'] ?? null) ? trim($post['city']) : '';
		$code = is_string($post['postcode'] ?? null) ? trim($post['postcode']) : '';
		if (!$city || mb_strlen($city) > 128 || mb_strlen($code) > 16 || (!$code && $country['postcode_required'])) return [];
		$address = [
			'country_id' => $id, 'country' => $country['name'], 'zone_id' => $zone, 'zone' => $zones[$zone]['name'] ?? '',
			'zone_code' => $zones[$zone]['code'] ?? '', 'city' => $city, 'postcode' => $code,
			'iso_code_2' => $country['iso_code_2'], 'iso_code_3' => $country['iso_code_3'],
			'firstname' => '', 'lastname' => '', 'address_1' => '', 'address_2' => '', 'company' => '', 'custom_field' => []
		];
		$this->load->model('checkout/shipping_method');
		$rates = [];
		foreach ($this->model_checkout_shipping_method->getMethods($address) as $method) {
			if (!empty($method['error'])) continue;
			foreach ($method['quote'] ?? [] as $quote) {
				$rates[] = html_entity_decode(strip_tags($quote['name'] . ' · ' . $quote['text']), ENT_QUOTES, 'UTF-8');
			}
		}
		return ['rates' => $rates];
	}
}
