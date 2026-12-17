<?php
namespace Opencart\System\Engine;

use Opencart\Catalog\Model\Extension\OcnThemeAiSimple\Catalog\Bundle;
use Opencart\Catalog\Model\Extension\OcnThemeAiSimple\Catalog\Quote;
use Opencart\Catalog\Model\Extension\OcnThemeAiSimple\Total\OcnBundle;
use DomainException;
use RuntimeException;

define('DB_PREFIX', 'oc_');
define('DIR_IMAGE', __DIR__ . '/');
$models = dirname(__DIR__) . '/ocn_theme_ai_simple.ocmod/catalog/model/catalog/';
require $models . 'quote.php';
require $models . 'bundle.php';
require $models . '../total/ocn_bundle.php';

// Use the storefront quote and bundle models with an isolated transactional cart.
class Model {
	public array $settings = [
		'total_sub_total_status' => 1, 'text_ocn_bundle_discount' => 'Bundle discount',
		'config_theme' => 'ai_simple', 'theme_ai_simple_status' => 1, 'config_tax' => 1,
		'config_store_id' => 0, 'config_language' => 'en-gb', 'config_customer_price' => 0,
		'theme_ai_simple_bundles' => [['status' => 1, 'product_id' => 1, 'items' => [2, 3, 4, 5], 'discount' => 10]]
	];
	public array $data = ['currency' => 'USD', 'order_id' => 100];
	public array $rows = [];
	public array $products = [];
	public int $fail = 0;
	public int $stock = 10;
	public int $available = 2;
	public string $type = 'select';
	public array $subscriptions = [];
	private ?array $previous = null;

	public function __construct(public ?Model $fixture = null) {}
	public function __get(string $name): object {
		if ($name === 'currency') return new class {
			public function format(float $value, string $currency): string {
				return sprintf('%.2f %s', $value * ($currency === 'USD' ? 1 : .8), $currency);
			}
		};
		return $name === 'model_extension_ocn_theme_ai_simple_catalog_quote' ? new Quote($this) : ($this->fixture ?? $this);
	}
	public function model(string $route): void {}
	public function language(string $route): void {}
	public function getProducts(): array { return $this->products; }
	public function getExtensionByCode(string $type, string $code): array {
		return $type === 'total' && $code === 'sub_total' ? ['extension' => 'opencart'] : [];
	}
	public function getRates(float $amount, int $taxId): array {
		return $taxId ? [1 => ['type' => 'P', 'amount' => $amount * .2], 2 => ['type' => 'F', 'amount' => 2]] : [];
	}
	public function isLogged(): bool { return false; }
	public function getId(): int { return 0; }
	public function get(string $key): mixed { return $this->settings[$key] ?? null; }
	public function link(string $route, array $params): string { return $route; }
	public function resize(string $path, int $w, int $h): string { return $path; }
	public function getProduct(int $id): array {
		if ($id === 5) return [];
		return [
			'product_id' => $id, 'name' => 'Item ' . $id, 'tax_class_id' => $id === 1 ? 1 : 0,
			'master_id' => $id === 3 ? 2 : 0, 'minimum' => $id === 1 ? 2 : 1, 'quantity' => $this->stock,
			'variant' => [8 => 9], 'override' => $id === 3 ? ['variant' => [8 => 1]] : []
		];
	}
	public function getSubscriptions(int $id): array { return $this->subscriptions[$id] ?? []; }
	public function getOptions(int $id): array {
		if ($id !== 2 && $id !== 4) return [];
		return [[
			'product_option_id' => 8, 'name' => 'Size', 'type' => $id === 4 ? 'file' : $this->type, 'required' => 1,
			'product_option_value' => [
				['product_option_value_id' => 9, 'name' => 'Small', 'price' => 10, 'price_prefix' => '+', 'quantity' => $this->available, 'subtract' => 1],
				['product_option_value_id' => 10, 'name' => 'Large', 'price' => 50, 'price_prefix' => '+', 'quantity' => 0, 'subtract' => 1]
			]
		]];
	}
	public function calculate(float $amount, int $taxId, bool $enabled): float {
		return $taxId && $enabled ? $amount * 1.2 + 2 : $amount;
	}
	public function escape(string $value): string { return $value; }
	public function query(string $sql): object {
		if ($sql === 'START TRANSACTION') $this->previous = $this->rows;
		elseif ($sql === 'ROLLBACK') $this->rows = $this->previous;
		elseif ($sql === 'COMMIT') $this->previous = null;
		elseif (str_starts_with($sql, 'SELECT product_id, quantity')) return (object)['rows' => $this->rows];
		elseif (str_starts_with($sql, 'SELECT SUM(quantity)')) return (object)['row' => ['total' => 0]];
		elseif (str_starts_with($sql, 'SELECT p.price AS base')) {
			$main = str_contains($sql, 'WHERE p.product_id = 1') && str_contains($sql, 'd.quantity <= 2');
			return (object)['row' => $main ? ['base' => 100, 'type' => 'P', 'price' => 10] : ['base' => 50, 'type' => null, 'price' => null]];
		} else throw new RuntimeException('Unexpected fixture query');
		return (object)[];
	}
	public function add(int $id, int $quantity, array $option, int $plan, array $override): void {
		if ($this->previous === null || $plan) throw new RuntimeException('Unprotected cart write');
		if ($id === $this->fail) throw new RuntimeException('Simulated insert failure');
		if ($id === -$this->fail) return;
		$this->rows[] = ['product_id' => $id, 'quantity' => $quantity, 'option' => json_encode($option), 'override' => json_encode($override)];
	}
}

function expectBundle(bool $ok, string $case): void {
	if (!$ok) throw new RuntimeException($case);
}

$model = new Bundle();
$view = $model->getBundle(1);
expectBundle(array_column($view['products'], 'product_id') === [1,2,3], 'Skip missing and complex products');
expectBundle(!$view['ready'] && $view['products'][1]['options'][0]['product_option_value'][1]['disabled'], 'Required choice and stock');
expectBundle($view['products'][2]['options'] === [] && $view['products'][2]['price'] === '60.00 USD', 'Locked variant');
$post = ['product_id' => 1, 'items' => [2], 'bundle_token' => $view['token'], 'option' => [2 => [8 => '9']]];
$quote = $model->submit($post, false);
expectBundle($quote['fixed_tax'], 'Explain fixed taxes in the quote');
expectBundle($quote['ready'] && $quote['subtotal'] === '278.00 USD' && $quote['discount'] === '27.60 USD' && $quote['total'] === '250.40 USD', 'Minimum, discount tier, options and fixed tax');
expectBundle(!$model->submit(['items' => []] + $post, false)['ready'], 'No add-ons');
expectBundle(!$model->submit(['option' => []] + $post, false)['ready'], 'Missing required choice');
$model->settings['config_tax'] = 0;
$model->data['currency'] = 'EUR';
expectBundle($model->submit($post, false)['total'] === '172.80 EUR', 'Tax excluded, selected currency');
$model->settings['config_tax'] = 1;
$model->data['currency'] = 'USD';

$reject = static function (array $override) use ($model, $post): void {
	$before = $model->rows;
	try {
		$model->submit($override + $post, true);
		throw new RuntimeException('Invalid request accepted');
	} catch (DomainException) {
		expectBundle($before === $model->rows, 'Rejected request must not mutate the cart');
	}
};
foreach ([[], [1], [2,2], [4], [5], [99]] as $ids) $reject(['items' => $ids]);
$reject(['bundle_token' => 'wrong']);
foreach ([[], [8 => 10], [8 => 99], [8 => [9]], [8 => 9, 55 => 9]] as $values) $reject(['option' => [2 => $values]]);
$model->stock = 1;
$reject([]);
$model->stock = 10;
$model->type = 'checkbox';
$reject(['option' => [2 => [8 => [9,9]]]]);
expectBundle($model->submit(['option' => [2 => [8 => [9]]]] + $post, false)['ready'], 'Valid checkbox');
$model->type = 'radio';
$model->subscriptions[2] = [1];
$reject([]);
$model->subscriptions = [];
$model->available = 1;
$reject(['items' => [2,3]]);
$model->settings['config_customer_price'] = 1;
expectBundle(!$model->getBundle(1), 'Hidden guest prices');
$reject([]);
$model->settings['config_customer_price'] = 0;
$model->settings['total_sub_total_status'] = 0;
expectBundle(!$model->getBundle(1), 'No discount without the enabled core subtotal');
$reject([]);
$model->settings['total_sub_total_status'] = 1;
$model->fail = 2;
try {
	$model->submit($post, true);
	throw new RuntimeException('Expected rollback');
} catch (RuntimeException $e) {
	expectBundle($e->getMessage() === 'Simulated insert failure' && !$model->rows && isset($model->data['order_id']), 'Failed second write must roll back the first');
}
$model->fail = -2;
try {
	$model->submit($post, true);
	throw new RuntimeException('Expected rollback after silent failure');
} catch (RuntimeException $e) {
	expectBundle($e->getMessage() === 'Incomplete bundle' && !$model->rows, 'Detect a silently dropped line');
}
$model->fail = 0;
expectBundle($model->submit($post, true) === $quote && count($model->rows) === 2 && !isset($model->data['order_id']), 'Atomic add and quote parity');
$marker = json_decode($model->rows[0]['override'], true);
expectBundle($marker === json_decode($model->rows[1]['override'], true) && $marker['ocn_bundle_main'] === 1 && strlen($marker['ocn_bundle']) === 32, 'Shared bundle marker');
expectBundle(json_decode($model->rows[1]['option'], true)['_ocn_bundle'] === $marker['ocn_bundle'], 'Separate cart rows');
$reject([]);

// Cart::getProducts exposes the saved override fields on each line.
$totalsModel = new OcnBundle($model);
foreach ($model->rows as $row) {
	$id = $row['product_id'];
	$model->products[$id] = $marker + ['quantity' => $row['quantity'], 'price' => $id === 1 ? 90 : 60, 'stock_status' => true] + $model->getProduct($id);
}
$calculate = static function () use ($totalsModel): array {
	$totals = [];
	$taxes = [1 => 36.0, 2 => 2.0];
	$total = 240.0;
	$totalsModel->getTotal($totals, $taxes, $total);
	return [$totals[0]['value'] ?? 0.0, $taxes, $total + array_sum($taxes)];
};
[$value, $taxes, $amount] = $calculate();
expectBundle($value === -24.0 && $taxes === [1 => 32.4, 2 => 2.0] && $model->currency->format($amount, 'USD') === $quote['total'], 'Checkout total matches quoted total');
$model->products[3] = ['product_id' => 3, 'price' => 40] + $model->products[2];
expectBundle($calculate()[0] === -28.0, 'Discount the main item once');
unset($model->products[2]);
expectBundle($calculate()[0] === -22.0, 'One add-on remains');
$model->products[3]['stock_status'] = false;
expectBundle($calculate()[0] === 0.0, 'Out of stock');
$model->products[3]['stock_status'] = true;
$model->products[1]['quantity'] = 1;
expectBundle($calculate()[0] === 0.0, 'Main product below minimum');
$model->products[1]['quantity'] = 2;
$model->products[3]['ocn_bundle'] = 'unrelated';
expectBundle($calculate()[0] === 0.0, 'Never combine separate purchases');
unset($model->products[3]);
expectBundle($calculate()[0] === 0.0, 'No discount on a main product alone');
echo "Bundle checks passed\n";
