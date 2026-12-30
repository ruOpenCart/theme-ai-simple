<?php
use Opencart\System\Library\Extension\OcnThemeAiSimple\ProductTabs;
use Opencart\System\Library\Extension\OcnThemeAiSimple\StyleSettings;
use Opencart\System\Library\Extension\OcnThemeAiSimple\DesignSettings;

$library = dirname(__DIR__) . '/build/staging/system/library/';
require $library . 'style_settings.php';
require $library . 'design_settings.php';
require $library . 'product_tabs.php';

function checkTab(bool $ok, string $message): void {
	if (!$ok) throw new RuntimeException($message);
}

$design = new DesignSettings(['accent' => '#1059c9'], ['blue' => '#1059c9', 'custom' => '#1059c9']);
$values = $design->capture(['theme_ai_simple_status' => 1, 'theme_ai_simple_tabs' => ['secret'], 'theme_ai_simple_style_values' => ['width' => 'custom', 'max_width' => '1310']]);
checkTab($design->valid($values) && $values['style_values[max_width]'] === '1310', 'Design round trip');
checkTab(!str_contains(json_encode($values), 'secret') && !isset($values['status']), 'Exclude store content');
checkTab(!$design->valid($values + ['status' => '0']) && !$design->valid(array_slice($values, 1)), 'Reject additional and missing fields');
foreach (['style' => 'unknown', 'palette[accent]' => 'red', 'style_values[max_width]' => '999', 'mobile[order][cart]' => '-1', 'card[tax]' => true] as $key => $value) {
	checkTab(!$design->valid(array_replace($values, [$key => $value])), 'Invalid design field ' . $key);
}

$legacy = [];
foreach (['custom1', 'custom2', 'custom3'] as $i => $key) {
	$legacy['tabs'][$key] = [
		'status' => $i % 2, 'sort_order' => 45 - $i,
		'description' => [1 => ['title' => 'Terms', 'text' => 'Delivery &amp; pickup'], 2 => ['title' => 'Условия', 'text' => 'Доставка и самовывоз']]
	];
}
$product = StyleSettings::product($legacy);
checkTab(count(array_filter(StyleSettings::cardParts(null))) === 7, 'All original card parts');
$parts = StyleSettings::cardParts(['compare' => '0', 'unknown' => 1]);
checkTab(!$parts['compare'] && $parts['wishlist'] && !isset($parts['unknown']), 'Independent card actions');
$mobile = StyleSettings::mobileNav(['order' => ['cart' => '0', 'home' => -1, 'other' => 5], 'labels' => '0']);
checkTab(array_key_first($mobile['order']) === 'cart' && $mobile['order']['home'] === 10 && $mobile['order']['filters'] === 80 && count($mobile['order']) === 8, 'Mobile order');
checkTab(!$mobile['labels'] && !$mobile['home'] && StyleSettings::mobileNav(null)['labels'], 'Mobile defaults');
checkTab($product['layout'] === 'tabs' && !$product['sticky_desktop'] && $product['sticky'], 'Legacy purchase defaults');
foreach (['tabs', 'sections', 'sidebar'] as $layout) {
	$errors = [];
	$choice = StyleSettings::product(['layout' => $layout, 'sticky' => '0', 'sticky_desktop' => '1'], $errors);
	checkTab(!$errors && $choice['layout'] === $layout && !$choice['sticky'] && $choice['sticky_desktop'], 'Independent purchase settings');
}
$errors = [];
checkTab(StyleSettings::product(['layout' => 'unknown'], $errors)['layout'] === 'tabs' && isset($errors['layout']), 'Invalid layout');
checkTab($product['badge_order'] === 'sale,new,rated', 'Legacy badge order');
$invalid = [];
$fallback = StyleSettings::product(['badge_order' => 'sale,sale,new'], $invalid);
checkTab(isset($invalid['badge_order']) && $fallback['badge_order'] === $product['badge_order'], 'Duplicate badge priority');
foreach (StyleSettings::BADGE_ORDERS as $order) {
	$keys = explode(',', $order);
	$all = ['sale' => '−20%', 'new' => true, 'rated' => true];
	for ($mask = 0; $mask < 8; $mask++) {
		$badges = array_filter($all, static fn($key) => $mask & ['sale' => 1, 'new' => 2, 'rated' => 4][$key], ARRAY_FILTER_USE_KEY);
		$expected = array_replace(array_flip(array_intersect($keys, array_keys($badges))), $badges);
		checkTab(StyleSettings::orderedBadges($badges, $order, false) === $expected, 'Full badge order');
		checkTab(StyleSettings::orderedBadges($badges, $order, true) === array_slice($expected, 0, 2, true), 'Card badge limit');
	}
}
$tabs = ProductTabs::normalize(ProductTabs::read(null, $product));
checkTab(array_column($tabs, 'id') === array_keys($legacy['tabs']), 'Legacy IDs');
checkTab(array_column($tabs, 'status') === [0, 1, 0] && array_column($tabs, 'sort_order') === [45, 44, 43], 'Legacy order and status');
checkTab($tabs[0]['description'][1]['text'] === 'Delivery & pickup' && $tabs[2]['description'][2]['title'] === 'Условия', 'Translations');
checkTab(ProductTabs::read([], $product) === [], 'Deleted tabs must stay deleted');

$extra = [
	'id' => 'extraGuide', 'scope' => 'product', 'status' => 1, 'sort_order' => 15, 'ids' => [43, 43, 44],
	'description' => [1 => ['title' => 'Guide', 'documents' => [['label' => 'Instructions', 'url' => 'https://example.com/guide']]]]
];
$saved = ProductTabs::normalize([...$tabs, $extra]);
checkTab(count($saved) === 4 && $saved[3]['ids'] === [43, 44], 'Multiple targets and more than three tabs');
$unsafe = $extra;
$unsafe['description'][1]['documents'][0]['url'] = 'javascript:invalid';
foreach ([[$extra, $extra], [$unsafe], [array_replace($extra, ['ids' => []])], [array_replace($extra, ['id' => 'review'])]] as $bad) {
	try {
		ProductTabs::normalize($bad);
		throw new RuntimeException('Unexpected valid tab configuration');
	} catch (InvalidArgumentException $e) {
		checkTab(str_starts_with($e->getMessage(), 'error_product_'), 'Expected translated validation error');
	}
}
echo "Product tab checks passed.\n";
