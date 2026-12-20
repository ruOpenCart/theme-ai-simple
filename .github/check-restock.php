<?php
use Opencart\System\Library\Extension\OcnThemeAiSimple\ThemePackage;

$root = dirname(__DIR__) . '/ocn_theme_ai_simple.ocmod/';
require $root . 'system/library/theme_package.php';

foreach ([
	'admin/model/restock_setup.php',
	'catalog/model/catalog/restock.php',
	'catalog/controller/cron/restock.php',
	'catalog/controller/product/restock.php',
	'catalog/language/ru-ru/product/restock.php',
	'catalog/view/template/product/restock.twig',
	'catalog/view/template/product/restock_manage.twig'
] as $file) {
	if (is_file($root . $file) || !ThemePackage::extractedFile($file)) {
		throw new RuntimeException('Restock must be a separate package: ' . $file);
	}
}

if (!str_contains(file_get_contents($root . 'catalog/view/template/product/product.twig'), '{{ ocn_restock_html }}')) {
	throw new RuntimeException('Missing restock form position');
}
echo "Standalone restock integration passed\n";
