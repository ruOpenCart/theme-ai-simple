<?php
// php tests/size-guide.php
use Opencart\System\Library\Extension\OcnThemeAiSimple\ProductTabs;

require dirname(__DIR__) . '/ocn_theme_ai_simple.ocmod/system/library/product_tabs.php';

$tab = [
	'id' => 'extrasizes', 'scope' => 'product', 'ids' => [43], 'sort_order' => 40,
	'status' => 1, 'size_chart' => 1, 'description' => [
		1 => ['title' => 'Size guide', 'text' => "Size\tWidth, cm\r\nS\t36\r\nM\t38"],
		2 => ['title' => 'Размеры', 'text' => "Размер | Ширина, см\nS | 36\nM | 38"]
	]
];
$saved = ProductTabs::normalize([$tab])[0];
foreach ($saved['description'] as $item) {
	$chart = ProductTabs::chart($item['text']);
	if (count($chart) !== 3 || $chart[2] !== ['M', '38']) throw new Exception('Chart mismatch');
}
foreach (["Only title", "A|B\n1", "A|B\n|42", "A|\n1|2", "Size | Width\nS | 1 | 2", str_repeat('x|', 16) . "y\n1"] as $bad) {
	$tab['description'][1]['text'] = $bad;
	try {
		ProductTabs::normalize([$tab]);
		throw new Exception('Invalid chart accepted');
	} catch (InvalidArgumentException $e) {
		if ($e->getMessage() !== 'error_size_chart') throw $e;
	}
}
unset($tab['size_chart']);
$tab['description'][1]['text'] = 'Plain text';
if (ProductTabs::normalize([$tab])[0]['size_chart'] !== 0) throw new Exception('Legacy tab');
echo "OK size guide\n";
