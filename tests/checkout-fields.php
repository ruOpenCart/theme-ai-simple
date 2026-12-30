<?php
use Opencart\System\Library\Extension\OcnThemeAiSimple\CheckoutFields;
require dirname(__DIR__) . '/ocn_theme_ai_simple.ocmod/system/library/checkout_fields.php';

$legacy = CheckoutFields::normalize(['layout' => 'single', 'company' => '0']);
if ($legacy['layout'] !== 'single' || $legacy['company'] || $legacy['cart_bar']
    || !$legacy['next_method'] || $legacy['summary'] !== 'expanded' || $legacy['address_order'] !== 'street_first') {
    throw new RuntimeException('Legacy checkout options changed');
}
$settings = CheckoutFields::normalize(['address_order' => 'region_first', 'summary' => 'compact',
    'next_method' => '0', 'cart_bar' => '1']);
if ($settings['address_order'] !== 'region_first' || $settings['summary'] !== 'compact'
    || $settings['next_method'] || !$settings['cart_bar'] || CheckoutFields::normalize($settings) !== $settings) {
    throw new RuntimeException('Checkout options failed to round trip');
}
echo "Checkout fields OK", PHP_EOL;
