<?php
use Opencart\System\Library\Extension\OcnThemeAiSimple\LinkedVariants;

require dirname(__DIR__) . '/build/staging/system/library/linked_variants.php';

function checkVariant(bool $condition, string $message): void {
	if (!$condition) throw new RuntimeException($message);
}

function series(array $items): array {
	$invalid = [];
	$groups = LinkedVariants::normalize([['name' => 'Demo', 'items' => $items]], $invalid);
	checkVariant(!$invalid, 'Valid series rejected');
	return array_column($groups[0]['items'], null, 'product_id');
}

$red = ['hex' => '#A01010', 'color' => [1 => 'Red', 2 => 'Красный']];
$blue = ['hex' => '#114488', 'color' => [1 => 'Blue']];
$rows = [
	$red + ['product_id' => 1, 'size' => 'S'],
	$red + ['product_id' => 2, 'size' => 'M'],
	$blue + ['product_id' => 3, 'size' => 'S'],
	$blue + ['product_id' => 4, 'size' => 'M'],
	$blue + ['product_id' => 5, 'size' => 'L']
];
$items = series($rows);
foreach ($items as $id => $item) {
	$items[$id] += ['available' => $id !== 3, 'image' => '', 'href' => 'product/' . $id];
}
$s = LinkedVariants::choices($items, 1, 2);
checkVariant($s['colors'][0]['label'] === 'Красный' && $s['colors'][1]['label'] === 'Blue', 'Translation fallback');
checkVariant($s['colors'][1]['id'] === 4 && $s['colors'][1]['fallback'] === 'M', 'Size change must be announced');
checkVariant($s['sizes'][2]['id'] === 0 && !$s['sizes'][2]['available'], 'Missing combination');
$m = LinkedVariants::choices($items, 2, 1);
checkVariant($m['colors'][1]['id'] === 4 && $m['colors'][1]['fallback'] === '', 'Preserve size');
$blueM = LinkedVariants::choices($items, 4, 1);
checkVariant($blueM['sizes'][0]['id'] === 3 && !$blueM['sizes'][0]['available'], 'Out of stock');
checkVariant(!LinkedVariants::choices([$items[1]], 1, 1), 'Hidden series');
foreach (['size', 'color'] as $axis) {
	$only = $axis === 'size' ? [['product_id' => 6, 'size' => '40'], ['product_id' => 7, 'size' => '42']]
		: [$red + ['product_id' => 6], $blue + ['product_id' => 7]];
	$single = series($only);
	foreach ($single as $id => $item) $single[$id] += ['available' => true, 'image' => '', 'href' => 'product/' . $id];
	$choices = LinkedVariants::choices($single, 6, 1);
	checkVariant(count($choices[$axis . 's']) === 2 && count($choices['colors']) + count($choices['sizes']) === 2, 'Single axis');
}
foreach (['product_id' => 1, 'size' => 's', 'hex' => 'malformed', 'color' => []] as $key => $value) {
	$bad = $rows;
	$bad[1][$key] = $value;
	$errors = [];
	$groups = LinkedVariants::normalize([['name' => 'Demo', 'items' => $bad]], $errors);
	checkVariant(!$groups && isset($errors['variants']), 'Invalid ' . $key);
}
echo "Linked variants OK\n";
