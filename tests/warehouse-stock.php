<?php
use Opencart\System\Library\Extension\OcnThemeAiSimple\WarehouseStock;
require dirname(__DIR__) . '/ocn_theme_ai_simple.ocmod/system/library/warehouse_stock.php';

function splitStock(array $values, int $total, bool $numbers = true): array {
    $rows = [];
    foreach ($values as $i => $text) $rows[] = ['name'=>'Store ' . $i, 'text'=>$text];
    $groups = [['attribute_group_id'=>8, 'attribute'=>$rows], ['attribute_group_id'=>9]];
    $result = WarehouseStock::extract($groups, 8, $total, $numbers);
    if ($groups !== [['attribute_group_id'=>9]]) throw new RuntimeException('Stock leaked into specifications');
    return $result;
}

foreach (['-1','1.5','2 units','','<b>2</b>','1e2'] as $bad) {
    if (splitStock([$bad], (int)$bad)) throw new RuntimeException('Invalid count');
}
if (splitStock(['9','3'], 11)) throw new RuntimeException('Mismatched total');
$split = splitStock(['9','3','0'], 12);
if (count($split) !== 3 || $split[2]['available'] || $split[0]['quantity'] !== '9') throw new RuntimeException('Availability');
if (splitStock(['1'], 1, false)[0]['quantity'] !== '') throw new RuntimeException('Hidden count');
echo "Warehouse stock OK", PHP_EOL;
