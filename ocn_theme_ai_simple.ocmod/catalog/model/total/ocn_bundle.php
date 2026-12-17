<?php
namespace Opencart\Catalog\Model\Extension\OcnThemeAiSimple\Total;

class OcnBundle extends \Opencart\System\Engine\Model {
	// Called after the core subtotal, before tax and the final order total.
	public function getTotal(array &$totals, array &$taxes, float &$total): void {
		$rules = array_column((array)$this->config->get('theme_ai_simple_bundles'), null, 'product_id');
		$groups = [];
		foreach ($this->cart->getProducts() as $line) {
			$key = $line['ocn_bundle'] ?? '';
			$main = (int)($line['ocn_bundle_main'] ?? 0);
			$id = (int)$line['product_id'];
			if (!$key || empty($rules[$main]['status']) || !$line['stock_status']
				|| ($id !== $main && !in_array($id, $rules[$main]['items'], true))) continue;
			$minimum = max(1, (int)$line['minimum']);
			$copies = intdiv((int)$line['quantity'], $minimum);
			if ($copies) $groups[$main][$key][$id] = ['copies' => $copies, 'units' => $minimum] + $line;
		}

		$discount = 0.0;
		foreach ($groups as $main => $sets) {
			$percent = (int)$rules[$main]['discount'];
			if ($percent < 1 || $percent > 90) continue;
			foreach ($sets as $lines) {
				if (!isset($lines[$main]) || count($lines) < 2) continue;
				// Each extra can accompany at most one base per copy. A base
				// receives its discount once even when it has several extras.
				$extras = $lines;
				unset($extras[$main]);
				$copies = min($lines[$main]['copies'], max(array_column($extras, 'copies')));
				foreach ($lines as $line) {
					$amount = max(0, $line['price']) * $line['units'] * min($copies, $line['copies']) * $percent / 100;
					$discount += $amount;
					foreach ($this->tax->getRates($amount, $line['tax_class_id']) as $id => $rate) {
						if ($rate['type'] === 'P' && isset($taxes[$id])) $taxes[$id] = max(0, $taxes[$id] - $rate['amount']);
					}
				}
			}
		}
		if ($discount <= 0) return;
		$this->load->language('extension/ocn_theme_ai_simple/theme/phone');
		$totals[] = [
			'extension' => 'ocn_theme_ai_simple',
			'code' => 'ocn_bundle',
			'title' => $this->language->get('text_ocn_bundle_discount'),
			'value' => -$discount,
			'sort_order' => (int)$this->config->get('total_sub_total_sort_order') + 1
		];
		$total -= $discount;
	}
}
