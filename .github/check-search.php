<?php
// Exercise the module's real query builder, including pagination, in isolation.
namespace Opencart\Catalog\Model\Catalog;

use Opencart\Catalog\Model\Extension\OcnSearch\Module\OcnSearch;
use PDO;
use RuntimeException;

define('DB_PREFIX', 'oc_');

class Product {
	protected array $statement = ['discount' => 'NULL AS discount', 'special' => 'NULL AS special'];
	public function __construct(public SearchFixture $db, public SearchFixture $config) {}
}

final class SearchFixture {
	public int $store = 0;
	public int $language = 1;
	public string $operator = 'and';
	public int $queries = 0;
	public PDO $pdo;

	public function __construct() {
		$this->pdo = new PDO('sqlite::memory:');
		$this->pdo->sqliteCreateFunction('NOW', static fn() => '2026-01-01');
		$this->pdo->exec(<<<'SQL'
			CREATE TABLE oc_product(product_id INTEGER PRIMARY KEY, model TEXT COLLATE NOCASE, status INTEGER DEFAULT 1,
				date_available TEXT DEFAULT '2020-01-01', sort_order INTEGER DEFAULT 0, quantity INTEGER DEFAULT 1,
				master_id INTEGER DEFAULT 0, image TEXT, variant TEXT, override TEXT, stock_status_id INTEGER DEFAULT 0,
				price REAL DEFAULT 1, tax_class_id INTEGER DEFAULT 0, rating REAL DEFAULT 0);
			CREATE TABLE oc_product_to_store(product_id INTEGER, store_id INTEGER);
			CREATE TABLE oc_product_description(product_id INTEGER, language_id INTEGER, name TEXT COLLATE NOCASE, description TEXT, tag TEXT);
			CREATE TABLE oc_product_code(product_id INTEGER, code TEXT, value TEXT COLLATE NOCASE);
			CREATE TABLE oc_stock_status(stock_status_id INTEGER, language_id INTEGER, name TEXT);
			CREATE TABLE oc_category(category_id INTEGER, status INTEGER);
			CREATE TABLE oc_category_to_store(category_id INTEGER, store_id INTEGER);
			CREATE TABLE oc_category_description(category_id INTEGER, language_id INTEGER);
			CREATE TABLE oc_product_to_category(product_id INTEGER, category_id INTEGER);
			CREATE TABLE oc_category_path(category_id INTEGER, path_id INTEGER);
			INSERT INTO oc_product (product_id, model) VALUES
				(1,'MacBook'),(2,'Pro'),(3,'Phone-X'),(4,'Inactive'),(5,'Future'),(6,'Other'),(7,'100%_'),
				(8,'Secret'),(9,'RU'),(10,'Mobile'),(11,'Tablet');
			UPDATE oc_product SET status=0 WHERE product_id=4;
			UPDATE oc_product SET date_available='2050-01-01' WHERE product_id=5;
			INSERT INTO oc_product_description VALUES
				(1,1,'MacBook Pro','laptop','notebook'), (2,1,'MacBook Air','lightweight','notebook'),
				(3,1,'iPhone','mobile','phone'), (4,1,'Invisible','disabled',''), (5,1,'Not yet','future',''),
				(6,1,'Foreign','other store',''), (7,1,'Literal','test',''), (8,2,'Secret','translation',''),
				(9,1,'ноутбук','ru',''), (10,1,'MacBook','plain',''), (11,1,'iPad','tablet','');
			INSERT INTO oc_product_to_store SELECT product_id, CASE WHEN product_id=6 THEN 2 ELSE 0 END FROM oc_product;
			INSERT INTO oc_product_code VALUES
				(3,'SKU','MacBook'),(3,'EAN','12345'),(3,'SKU','MacBook'),(6,'SKU','Hidden'),(5,'SKU','Soon');
			INSERT INTO oc_category VALUES (11,1),(12,1),(13,0),(14,1);
			INSERT INTO oc_category_to_store VALUES (11,0),(12,0),(13,0),(14,2);
			INSERT INTO oc_category_description VALUES (11,1),(12,1),(13,1),(14,1);
			INSERT INTO oc_product_to_category VALUES (1,11),(1,12),(2,12),(3,13),(3,14);
			INSERT INTO oc_category_path VALUES (11,11),(12,11),(12,12),(13,13),(14,14);
		SQL);
	}

	public function get(string $key): mixed {
		return match ($key) {
			'config_language_id' => $this->language,
			'config_store_id' => $this->store,
			'config_product_search' => $this->operator,
			default => 0
		};
	}

	public function query(string $sql): object {
		$this->queries++;
		// Options are already covered by the storefront tests.
		if (str_contains($sql, 'oc_product_option')) return (object)['rows' => []];
		$rows = $this->pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC);
		return (object)['rows' => $rows, 'row' => $rows[0] ?? [], 'num_rows' => count($rows)];
	}

	public function escape(string $term): string {
		return str_replace("'", "''", $term);
	}
}

require dirname(__DIR__) . '/modules/ocn_search/ocn_search.ocmod/catalog/model/module/ocn_search.php';
$db = new SearchFixture();
$model = new OcnSearch($db, $db);

function checkSearch(string $term, array $ids, string $correction = '', array $filters = []): void {
	global $model;
	$data = $filters + ['filter_search' => $term, 'filter_tag' => $term];
	$suggestions = $model->suggestProducts($term, 10, false, $data);
	$products = $model->smartProducts($data);
	if (array_column($suggestions, 'product_id') !== $ids || array_column($products, 'product_id') !== $ids
		|| $model->smartTotal($data) !== count($ids) || $model->correction($data) !== $correction
		|| isset($suggestions[0]['price'])) {
		throw new RuntimeException($term . ': ' . json_encode([$filters, array_column($products, 'product_id'), $model->correction($data)], JSON_UNESCAPED_UNICODE));
	}
}

checkSearch('MacBook', [3,1,10,2]);
checkSearch('MacBook', [1], '', ['filter_category_id' => 11]);
checkSearch('MacBook', [1,2], '', ['filter_category_id' => 11, 'filter_sub_category' => 1]);
checkSearch('MacBook', [], '', ['filter_category_id' => 13]);
checkSearch('MacBook', [], '', ['filter_category_id' => 14]);
checkSearch('1234', [3]);
checkSearch('100%_', [7]);
checkSearch("%_'", []);
checkSearch('lightweight', []);
checkSearch('lightweight', [2], '', ['filter_description' => 1]);
checkSearch('notebook', [2,1]);
checkSearch('Kitchen', [2,1], '', ['filter_tag' => 'notebook']);
checkSearch('MacBook Pro', [1]);
$db->operator = 'or';
checkSearch('MacBook Pro', [1,10,2]);
$db->operator = 'and';
checkSearch('ьфсищщл', [3,1,10,2], 'MacBook');
checkSearch('yjen,er', [9], 'ноутбук');
checkSearch('iphnoe', [3], 'iPhone');
checkSearch('iapd', [11], 'iPad');
checkSearch('iPda', [11], 'iPad');
checkSearch('ноутбк', [9], 'ноутбук');
checkSearch('macbok pro', [1], 'MacBook Pro');
checkSearch('iphnoe', [], '', ['filter_category_id' => 11, 'filter_sub_category' => 1]);
checkSearch('ьфсищщл', [1], 'MacBook', ['filter_category_id' => 11]);
$before = $db->queries;
if ($model->correction(['filter_search' => 'iphnoe']) !== 'iPhone' || $db->queries !== $before) {
	throw new RuntimeException('Repeated lookups must reuse the resolved term');
}
if (array_column($model->smartProducts(['filter_search' => 'MacBook', 'sort' => 'pd.name', 'order' => 'DESC']), 'product_id') !== [1,2,10,3]) {
	throw new RuntimeException('Explicit sorting should override relevance');
}
foreach (['Invisible', 'Not yet', 'Foreign', 'Secret', 'Hidden', 'Soon', 'Foregn'] as $term) checkSearch($term, []);
if (array_column($model->smartProducts(['filter_search' => 'macbok', 'start' => 1, 'limit' => 2]), 'product_id') !== [1,10]) {
	throw new RuntimeException('Incorrect page for corrected query');
}
$db->store = 2;
checkSearch('Foreign', [6]);
$db->store = 0;
$db->language = 2;
checkSearch('Secret', [8]);
checkSearch('MacBook', []);
echo "Search checks passed\n";
