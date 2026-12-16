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
		expectBenefit($path === 'extension/ocn_theme_ai_simple/catalog/view/stylesheet/benefits.css', 'Stylesheet path');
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
echo "Benefits checks passed.\n";
