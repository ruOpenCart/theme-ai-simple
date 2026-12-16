<?php
// Exercise the assembled module with store and language changes in one process.
namespace Opencart\System\Engine;

use Opencart\Catalog\Controller\Extension\OcnThemeAiSimple\Module\Benefits;

function expectBenefit(bool $ok, string $message): void {
	if (!$ok) {
		throw new \RuntimeException($message);
	}
}

class Controller {
	public array $settings = ['config_language_id' => 1, 'config_theme' => 'ai_simple', 'theme_ai_simple_status' => 1];
	public array $get = ['route' => 'common/home'];
	public array $views = [];

	public function __get(string $key): self {
		return $this;
	}

	public function get(string $key): mixed {
		return $this->settings[$key] ?? '';
	}

	public function set(string $key, mixed $value): void {
		$this->settings[$key] = $value;
	}

	public function addStyle(string $path): void {
		expectBenefit((bool)preg_match('~^extension/ocn_theme_ai_simple/catalog/view/stylesheet/benefits\.css\?v=\d+$~D', $path), 'Stylesheet path');
	}

	public function model(string $route): void {
		expectBenefit($route === 'tool/image', 'Image model');
	}

	public function resize(string $file, int $width, int $height): string {
		expectBenefit($file === 'catalog/test.png' && $width === 96 && $height === 96, 'Thumbnail');
		return 'thumb.png';
	}

	public function language(string $route): void {
		expectBenefit($route === 'extension/ocn_theme_ai_simple/module/benefits', 'Language route');
	}

	public function view(string $route, array $data): string {
		expectBenefit($route === 'extension/ocn_theme_ai_simple/module/benefits', 'View route');
		$this->views[] = $data;
		return $data['title'];
	}
}

require dirname(__DIR__) . '/build/staging/catalog/controller/module/benefits.php';

$controller = new Benefits();
$settings = ['title' => [1 => 'Shop', 2 => 'Магазин'], 'items' => [
	['icon' => 'truck', 'sort_order' => 2, 'description' => [1 => ['title' => 'Delivery'], 2 => ['title' => 'Доставка']]],
	['icon' => 'gift', 'sort_order' => 1, 'description' => [1 => ['title' => 'Gifts &amp; more', 'link' => '/gifts']]]
]];
expectBenefit($controller->index($settings) === 'Shop', 'Home position');
expectBenefit(array_column($controller->views[0]['items'], 'title') === ['Gifts & more', 'Delivery'], 'Order and plain text');
expectBenefit($controller->views[0]['columns'] === ['mobile' => 0, 'tablet' => 0, 'desktop' => 0], 'Existing configurations use Auto');
$controller->settings['config_language_id'] = 3;
expectBenefit($controller->index($settings) === '' && count($controller->views) === 1, 'No empty block');
$controller->settings['config_language_id'] = 2;
$controller->get['route'] = 'product/product';
$settings['layout'] = 'product';
expectBenefit($controller->index($settings) === '', 'No duplicate at layout position');
expectBenefit(array_column($controller->views[1]['items'], 'title') === ['Доставка'], 'Language isolation');
$settings['title'][2] = 'Оплата';
$controller->index($settings);
expectBenefit($controller->get('ocn_product_benefits') === 'МагазинОплата', 'Multiple instances in order');
$controller->settings['config_theme'] = 'basic';
expectBenefit($controller->index($settings) === 'Оплата', 'Regular position for standard theme');

define('DIR_IMAGE', sys_get_temp_dir() . '/benefits-' . bin2hex(random_bytes(8)) . '/');
mkdir(DIR_IMAGE . 'catalog', 0700, true);
try {
	touch(DIR_IMAGE . 'catalog/test.png');
	$settings['layout'] = 'cards';
	$settings += ['columns_mobile' => '2', 'columns_tablet' => '3', 'columns_desktop' => '6'];
	$settings['items'][0]['image'] = 'catalog/test.png';
	$settings['items'][0]['icon'] = 'truck-fast';
	$controller->index($settings);
	$data = end($controller->views);
	expectBenefit($data['columns'] === ['mobile' => 2, 'tablet' => 3, 'desktop' => 6], 'Custom columns');
	expectBenefit($data['items'][0]['thumb'] === 'thumb.png', 'Custom image');
	unlink(DIR_IMAGE . 'catalog/test.png');
	$settings['columns_mobile'] = '9';
	$controller->index($settings);
	$data = end($controller->views);
	expectBenefit($data['columns']['mobile'] === 0, 'Invalid column count must fall back to Auto');
	expectBenefit(!$data['items'][0]['thumb'] && $data['items'][0]['icon'] === 'truck-fast', 'Missing image falls back to icon');
} finally {
	if (is_file(DIR_IMAGE . 'catalog/test.png')) {
		unlink(DIR_IMAGE . 'catalog/test.png');
	}
	rmdir(DIR_IMAGE . 'catalog');
	rmdir(DIR_IMAGE);
}
echo "Benefits checks passed.\n";
