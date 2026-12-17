<?php
namespace Opencart\System\Engine;

use DomainException;
use Opencart\Catalog\Model\Extension\OcnQuickOrder\Module\QuickOrder;
use PDO;
use RuntimeException;

define('DB_PREFIX', 'oc_');
define('DB_DATABASE', 'memory');
require dirname(__DIR__) . '/modules/ocn_quick_order/ocn_quick_order.ocmod/catalog/model/module/quick_order.php';

// The fixture has no shopping cart. Any attempted cart write fails the test.
class Model {
	public array $settings = [
		'config_store_id' => 0, 'config_language' => 'en-gb', 'config_language_id' => 1,
		'config_theme' => 'ai_simple', 'theme_ai_simple_status' => 1, 'config_checkout_guest' => 1,
		'config_processing_status' => ['1','2'], 'config_complete_status' => ['5'], 'config_tax' => 1,
		'total_sub_total_status' => 1, 'total_total_status' => 1, 'total_tax_status' => 1,
		'module_quick_order_status' => 1, 'module_quick_order_order_status_id' => 21, 'module_quick_order_information_id' => 7
	];
	public array $get = [];
	public array $server = ['REMOTE_ADDR' => '192.0.2.8'];
	public array $data = ['currency' => 'USD', 'order_id' => 99, 'coupon' => 'existing', 'shipping_method' => ['code' => 'test']];
	public array $order = [];
	public bool $available = true;
	public bool $logged = false;
	public bool $history = true;
	public int $optionStock = 5;
	public string $type = 'select';
	public string $policy = 'Policy';
	public PDO $pdo;
	private int $affected;

	public function __construct() {
		$this->pdo = new PDO('sqlite::memory:');
		$this->pdo->exec(<<<'SQL'
			CREATE TABLE oc_ocn_quick_order(request_key TEXT PRIMARY KEY,store_id INTEGER,product_id INTEGER,
				information_id INTEGER,ip_hash TEXT,phone_hash TEXT,date_added TEXT,order_id INTEGER DEFAULT 0);
			CREATE TABLE oc_product(product_id INTEGER, price REAL);
			CREATE TABLE oc_product_discount(product_id INTEGER,customer_group_id INTEGER,quantity INTEGER,
				date_start TEXT,date_end TEXT,type TEXT,price REAL,priority INTEGER);
			CREATE TABLE oc_product_to_download(product_id INTEGER);
			CREATE TABLE oc_product_option_value(product_option_value_id INTEGER,product_id INTEGER);
			INSERT INTO oc_product VALUES (42,100);
			INSERT INTO oc_product_discount VALUES (42,0,2,'0000-00-00','0000-00-00','P',10,0);
		SQL);
	}

	public function __get(string $name): object {
		if ($name === 'tax') return new Tax();
		if ($name === 'cart') throw new RuntimeException('Cart accessed');
		return $this;
	}
	public function get(string $key): mixed { return $this->settings[$key] ?? (preg_match('/^(text|error)_/', $key) ? $key : null); }
	public function isLogged(): bool { return $this->logged; }
	public function getId(): int { return $this->logged ? 15 : 0; }
	public function getFirstName(): string { return 'Example'; }
	public function getTelephone(): string { return '0000000000'; }
	public function getEmail(): string { return 'user@example.invalid'; }
	public function model(string $route): self { return $this; }
	public function getSetting(string $code, int $store): array { return !$store && $code === 'module_quick_order' ? $this->settings : []; }
	public function getExtensionByCode(string $type, string $code): array { return ['extension' => 'ocn_quick_order']; }
	public function getExtensionsByType(string $type): array {
		return array_map(static fn($code) => ['extension' => 'opencart', 'code' => $code], ['sub_total','tax','total']);
	}
	public function getOrderStatus(int $id): array { return ['name' => 'Awaiting confirmation']; }
	public function getInformation(int $id): array { return ['title' => $this->policy, 'description' => 'Consent terms']; }
	public function getLanguage(int $id): array { return ['status' => 1, 'code' => 'en-gb']; }
	public function getCurrencyByCode(string $code): array { return ['currency_id' => 1, 'value' => 1, 'code' => $code, 'decimal_place' => 2]; }
	public function has(string $currency): bool { return $currency === 'USD'; }
	public function getProduct(int $id): array {
		return $id === 42 && $this->available ? [
			'product_id' => 42, 'name' => 'Screen', 'model' => 'Test', 'minimum' => 2, 'quantity' => 5, 'master_id' => 0,
			'tax_class_id' => 1, 'reward' => 2, 'variant' => [], 'override' => []
		] : [];
	}
	public function getSubscriptions(int $id): array { return []; }
	public function getOptions(int $id): array {
		return [[
			'product_option_id' => 13, 'type' => $this->type, 'required' => 1, 'name' => 'Size',
			'product_option_value' => [['product_option_value_id' => 25, 'price' => 10,
				'name' => 'Large', 'quantity' => $this->optionStock, 'subtract' => 1, 'price_prefix' => '+']]
		]];
	}
	public function query(string $sql): object {
		if (str_contains($sql, 'GET_LOCK(')) return (object)['row' => ['acquired' => 1]];
		if (str_contains($sql, 'RELEASE_LOCK(')) return (object)[];
		$sql = preg_replace('/DATE_SUB\(NOW\(\), INTERVAL (\d+) (MINUTE|HOUR)\)/', "datetime('now','-$1 $2')", $sql);
		$statement = $this->pdo->query(str_replace(['NOW()', ' FOR UPDATE', 'START TRANSACTION'], ["datetime('now')", '', 'BEGIN'], $sql));
		$this->affected = $statement->rowCount();
		$rows = $statement->fetchAll(PDO::FETCH_ASSOC);
		return (object)['rows' => $rows, 'row' => $rows[0] ?? [], 'num_rows' => count($rows)];
	}
	public function countAffected(): int { return $this->affected; }
	public function format(float $price, string $code): string { return sprintf('%.2f %s', $price,$code); }
	public function addOrder(array $order): int { $this->order = $order; return 11; }
	public function addHistory(int $id, int $status, string $text, bool $notify): int {
		return $this->history && $id === 11 && $status === 21 && !$notify ? 42 : 0;
	}
}

class Tax {
	public function getRates(float $price): array {
		return [['type' => 'F', 'name' => 'Fixed tax', 'amount' => 2], ['type' => 'P', 'name' => 'VAT', 'amount' => $price * .2]];
	}
	public function getTax(float $price): float { return 2 + $price * .2; }
	public function calculate(float $price, int $taxId, bool $enabled): float { return $enabled ? $price + $this->getTax($price) : $price; }
}

function verifyQuick(bool $ok, string $label): void {
	if (!$ok) throw new RuntimeException($label);
}
function denyQuick(callable $callback, string $expected): void {
	try {
		$callback();
		throw new RuntimeException('Unexpected order acceptance');
	} catch (DomainException $error) {
		verifyQuick($error->getMessage() === $expected, 'Expected ' . $expected . ', got ' . $error->getMessage());
	}
}

$model = new QuickOrder();
$form = $model->form(42);
$post = ['product_id' => '42', 'quantity' => '2', 'quick_order_token' => $form['token'], 'option' => [13 => '25'], 'price' => '0.01'];
$quote = $model->process($post, false);
verifyQuick($quote['total'] === '239.60 USD' && $quote['options'][0]['value'] === 'Large', 'Quantity tier with fixed and proportional tax');
verifyQuick($quote['price'] === '', 'Do not multiply the fixed charge by the quantity in the preview');
denyQuick(fn() => $model->process(['quick_order_token' => 'bad'] + $post, false), 'warning');
denyQuick(fn() => $model->process(['quantity' => 1] + $post, false), 'quantity');
denyQuick(fn() => $model->process(['quantity' => 6] + $post, false), 'quantity');
denyQuick(fn() => $model->process(['option' => [13 => 55]] + $post, false), 'option');
$model->type = 'date';
denyQuick(fn() => $model->process(['option' => [13 => '2027-02-29']] + $post, false), 'option');
verifyQuick($model->process(['option' => [13 => '2028-02-29']] + $post, false)['total'] === '218.00 USD', 'Calendar date');
$model->type = 'file';
denyQuick(fn() => $model->form(42), 'checkout');
$model->type = 'select';
$errors = $model->process($post, true)['error'];
verifyQuick(isset($errors['name'], $errors['telephone'], $errors['agree']), 'All required contact fields');
$post += ['name' => 'Test', 'telephone' => '+10000000000', 'agree' => '1', 'signature' => $quote['signature']];
$model->policy = 'Updated';
denyQuick(fn() => $model->process($post, true), 'changed');
$model->policy = 'Policy';
$model->optionStock = 1;
denyQuick(fn() => $model->process($post, true), 'option');
$model->optionStock = 5;
$model->pdo->exec('UPDATE oc_product SET price=120');
denyQuick(fn() => $model->process($post, true), 'changed');
$model->pdo->exec('UPDATE oc_product SET price=100');
$model->settings['module_quick_order_order_status_id'] = 1;
denyQuick(fn() => $model->form(42), 'checkout');
$model->settings['module_quick_order_order_status_id'] = 21;
$model->settings['config_store_id'] = 2;
denyQuick(fn() => $model->form(42), 'checkout');
$model->settings['config_store_id'] = 0;
$model->history = false;
try {
	$model->process($post, true);
	throw new RuntimeException('Unexpected order history acceptance');
} catch (RuntimeException $error) {
	verifyQuick(!$model->query('SELECT * FROM oc_ocn_quick_order')->rows, 'Rollback on history error');
}
$model->history = true;
verifyQuick($model->process($post,true)['order_id'] === 11 && $model->process($post,true)['order_id'] === 11, 'Idempotent submit');
verifyQuick($model->query('SELECT * FROM oc_ocn_quick_order')->num_rows === 1 && $model->order['email'] === '', 'One guest receipt');
verifyQuick($model->order['total'] === 239.6 && $model->order['products'][0]['price'] === 99.0, 'Server-computed amount');
verifyQuick($model->data['order_id'] === 99 && $model->data['coupon'] === 'existing', 'Original checkout intact');
$model->logged = true;
$other = ['quick_order_token' => $model->form(42)['token']] + $post;
$other['signature'] = $model->process($other, false)['signature'];
denyQuick(fn() => $model->process($other, true), 'limit');
$model->process(['telephone' => '10000000001'] + $other, true);
verifyQuick($model->order['customer_id'] === 15 && $model->order['email'] === 'user@example.invalid', 'Linked profile');
echo "Quick order checks passed\n";
