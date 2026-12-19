<?php
namespace Opencart\System\Engine;

use Opencart\Admin\Model\Extension\OcnMenuBuilder\MenuBuilder as AdminMenu;
use Opencart\Admin\Model\Extension\OcnMenuBuilder\MenuTree;
use Opencart\Catalog\Model\Extension\OcnMenuBuilder\Catalog\MenuBuilder as StoreMenu;
use InvalidArgumentException;
use PDO;
use RuntimeException;

define('DB_PREFIX', 'oc_');
define('DIR_IMAGE', sys_get_temp_dir() . '/ocn-menu-' . bin2hex(random_bytes(8)) . '/');
$root = dirname(__DIR__) . '/modules/ocn_menu_builder/ocn_menu_builder.ocmod/';
require dirname(__DIR__) . '/ocn_theme_ai_simple.ocmod/system/library/notice.php';
require $root . 'admin/model/menu_builder.php';
require $root . 'admin/model/menu_tree.php';
require $root . 'catalog/model/catalog/menu_builder.php';

class Model {
	public function __construct(public Fixture $db) {}
	public function __get(string $name): Fixture { return $this->db; }
}

final class Fixture {
	public int $queries = 0;
	public array $get = [];
	public array $data = ['currency' => 'USD'];
	public bool $logged = false;
	public function isLogged(): bool { return $this->logged; }
	public function escape(string $text): string { return str_replace("'", "''", $text); }
	public function calculate(float $price, int $class, bool $tax): float { return $price + ($tax ? $class : 0); }
	public function format(float $amount, string $code): string { return "$code $amount"; }
	public array $stores = [];
	public string $extension = 'ocn_theme_ai_simple';
	public array $settings = ['config_language_id' => 1, 'config_language' => 'en-gb', 'config_store_id' => 0];
	public PDO $pdo;

	public function __construct() {
		$this->pdo = new PDO('sqlite::memory:');
		$this->pdo->exec(<<<'SQL'
			CREATE TABLE oc_category(category_id INTEGER, parent_id INTEGER, status INTEGER, sort_order INTEGER);
			CREATE TABLE oc_category_description(category_id INTEGER, language_id INTEGER, name TEXT);
			CREATE TABLE oc_category_to_store(category_id INTEGER,store_id INTEGER);
			CREATE TABLE oc_category_path(category_id INTEGER,path_id INTEGER);
			INSERT INTO oc_category VALUES
				(1,0,1,0),(2,0,1,1),(3,2,1,0),(4,3,1,2),(5,3,1,1),(6,3,0,3),(7,3,1,4),
				(8,0,0,0),(9,8,1,0),(10,0,1,2),(11,4,1,0),(12,3,1,5);
			INSERT INTO oc_category_to_store SELECT category_id,CASE WHEN category_id IN (7,10) THEN 2 ELSE 0 END FROM oc_category;
			INSERT INTO oc_category_description SELECT category_id,1,'Label &amp; ' || category_id FROM oc_category WHERE category_id<>12;
			INSERT INTO oc_category_description SELECT category_id,2,'RU ' || category_id FROM oc_category;
			INSERT INTO oc_category_path SELECT category_id,category_id FROM oc_category;
			INSERT INTO oc_category_path VALUES (3,2),(4,2),(4,3),(9,8),(11,2),(11,3),(11,4);
			CREATE TABLE oc_manufacturer(manufacturer_id INTEGER, name TEXT);
			CREATE TABLE oc_manufacturer_to_store(manufacturer_id INTEGER, store_id INTEGER);
			INSERT INTO oc_manufacturer VALUES(4,'Maker');
			INSERT INTO oc_manufacturer_to_store VALUES(4,0);
			CREATE TABLE oc_product(product_id INTEGER, manufacturer_id INTEGER, status INTEGER, date_available TEXT, price REAL, tax_class_id INTEGER, image TEXT, model TEXT);
			CREATE TABLE oc_product_description(product_id INTEGER,language_id INTEGER,name TEXT);
			CREATE TABLE oc_product_image(product_image_id INTEGER,product_id INTEGER,sort_order INTEGER,image TEXT);
			INSERT INTO oc_product_image VALUES(1,20,1,'catalog/item.png'),(2,20,0,'catalog/second.png');
			CREATE TABLE oc_product_to_store(product_id INTEGER,store_id INTEGER);
			CREATE TABLE oc_product_to_category(product_id INTEGER,category_id INTEGER);
			CREATE TABLE oc_product_discount(product_id INTEGER,customer_group_id INTEGER,quantity INTEGER,special INTEGER,type TEXT,price REAL,date_start TEXT,date_end TEXT,priority INTEGER);
			INSERT INTO oc_product VALUES(20,4,1,'2000-01-01',100,2,'catalog/item.png','ABC'),
				(21,4,1,'2000-01-01',200,1,'','DEF'),(22,4,1,'2099-01-01',10,1,'','GH');
			INSERT INTO oc_product_description VALUES(20,1,'Phone'),(21,1,'Case'),(22,1,'Future');
			INSERT INTO oc_product_to_store VALUES(20,0),(21,0),(22,0);
			INSERT INTO oc_product_to_category VALUES(20,3);
			INSERT INTO oc_product_discount VALUES(20,2,1,0,'S',5,'0000-00-00','0000-00-00',1),
				(20,2,1,1,'P',25,'0000-00-00','0000-00-00',1);
		SQL);
	}
	public function get(string $key): mixed { return $this->settings[$key] ?? null; }
	public function query(string $sql): object {
		$this->queries++;
		return (object)['rows' => $this->pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC)];
	}
	public function link(string $route, array $params): string { return $params['language'] . '/' . ($params['path'] ?? $params['product_id']); }
	public function model(string $route): void {
		if (!in_array($route, ['tool/image', 'setting/extension', 'setting/setting', 'design/layout', 'extension/ocn_menu_builder/menu_builder'], true)) throw new RuntimeException($route);
	}
	public function getThumb(string $path): string { return (new AdminMenu($this))->getThumb($path); }
	public function getLayouts(): array { return [['layout_id' => 1], ['layout_id' => 2]]; }
	public function getExtensionByCode(string $type, string $code): array {
		if ($type !== 'module' || $code !== 'menu_builder') throw new RuntimeException('Incorrect module code');
		return $this->extension === '' ? [] : ['extension' => $this->extension];
	}
	public function getSetting(string $code, int $store): array {
		if ($code !== 'module_menu_builder') throw new RuntimeException('Incorrect settings code');
		return $this->stores[$store] ?? [];
	}
	public function resize(string $path, int $width, int $height): string { return $width . 'x' . $height . '/' . $path; }
}

function checkMenu(bool $ok, string $case): void {
	if (!$ok) throw new RuntimeException($case);
}

$db = new Fixture();
$admin = new AdminMenu($db);
$store = new StoreMenu($db);
$categories = [['category_id' => '1', 'children' => []], ['category_id' => 2, 'children' => [['name' => 'Default']]]];
checkMenu($store->apply($categories) === $categories && !$db->queries, 'No queries without settings');
$roots = $admin->getCategories(0);
checkMenu(array_column($roots, 'category_id') === [1,2] && $roots[0]['name'] === 'Label & 1', 'Top level only');
checkMenu(array_column($admin->getCategories(2), 'category_id') === [10], 'Current store');

$image = 'catalog/item.png';
mkdir(DIR_IMAGE . 'catalog', 0700, true);
try {
	file_put_contents(DIR_IMAGE . $image, base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII='));
	file_put_contents(DIR_IMAGE . 'catalog/invalid.png', 'Not an image');
	copy(DIR_IMAGE . $image, DIR_IMAGE . 'catalog/second.png');
	$tree = new MenuTree($db);
	$db->settings += ['config_tax' => true, 'config_customer_group_id' => 2];
	$selection = ['type' => 'selection', 'labels' => [1 => 'Picks'], 'products' => [21,20], 'status' => 1,
		'category_id' => 3, 'manufacturer_id' => 4, 'page' => 'product', 'device' => 'mobile'];
	$product = ['type' => 'product', 'id' => 20, 'labels' => [1 => 'Custom'], 'status' => 1];
	$banner = ['type' => 'banner', 'labels' => [1 => 'Info'], 'logo' => $image, 'href' => '/info', 'status' => 1];
	$base = ['name' => 'Featured', 'status' => 1];
	$menu = $tree->normalize($base + ['nodes' => [$selection,$product,$banner]], 0, [1]);
	$editor = $tree->editorNodes($menu['nodes'], 0);
	checkMenu($editor[0]['product_names'] === [21 => 'Case',20 => 'Phone'] && $editor[0]['category_name'] === 'Label & 3'
		&& $editor[0]['manufacturer_name'] === 'Maker' && $editor[1]['target'] === 'Phone', 'Editor product and condition names');
	checkMenu($tree->normalize(['nodes' => $editor] + $base, 0, [1]) === $menu, 'Editor names never stored');
	checkMenu(array_column($tree->targets(0,'product','ABC'), 'id') === [20], 'Product model autocomplete');
	checkMenu(array_column($store->tree($menu)['nodes'], 'type') === ['product','banner'], 'No product-only selection on home');
	$db->get = ['route' => 'product/product','product_id' => '20','path' => '2_9'];
	$db->queries = 0;
	$items = $store->tree($menu)['nodes'];
	checkMenu($items[1]['hover'] === '360x360/catalog/second.png' && $items[0]['children'][1]['hover'] === '112x112/catalog/second.png', 'Size the additional image for the card or selection');
	checkMenu($db->queries === 2 && array_column($items[0]['children'],'name') === ['Case','Phone']
		&& $items[0]['children'][1]['device'] === 'mobile', 'One context and one product query, selection order and inheritance');
	checkMenu($items[1]['name'] === 'Custom' && $items[1]['price'] === 'USD 97' && $items[1]['special'] === 'USD 77'
		&& $items[1]['logo'] === '360x360/' . $image && $items[2]['logo'] === '640x320/' . $image, 'Prices, group, taxes and images');
	$custom = $tree->normalize($base + ['nodes' => [['logo' => $image] + $product, ['hover' => 'catalog/second.png'] + $banner]], 0, [1]);
	$items = $store->tree($custom)['nodes'];
	checkMenu($items[0]['hover'] === '' && $items[1]['hover'] === '640x320/catalog/second.png', 'Custom logo disables automatic image, banner supports explicit hover');
	checkMenu($tree->editorNodes($custom['nodes'], 0)[1]['hover_thumb'] === '100x64/catalog/second.png', 'Editor hover preview');
	$db->pdo->exec("UPDATE oc_product_image SET image='catalog/item.png' WHERE product_image_id=2");
	checkMenu($store->tree($menu)['nodes'][1]['hover'] === '', 'Ignore duplicate additional image');
	$db->settings['config_customer_price'] = 1;
	$hidden = $store->tree($menu)['nodes'][1];
	checkMenu($hidden['price'] === '' && $hidden['special'] === '', 'Guests cannot see specials or regular prices');
	$db->logged = true;
	$db->settings['config_customer_group_id'] = 1;
	$db->data['currency'] = 'EUR';
	$changed = $store->tree($menu)['nodes'][1];
	checkMenu($changed['price'] === 'EUR 102' && $changed['special'] === '', 'Re-evaluate customer group and currency');
	$db->get['product_id'] = '21';
	checkMenu(count($store->tree($menu)['nodes']) === 2, 'Brand alone is insufficient');
	$conditional = $tree->normalize($base + ['nodes' => [
		['category_id' => 3, 'page' => 'category'] + $product,
		['manufacturer_id' => 4, 'page' => 'manufacturer'] + $banner,
		['type' => 'group', 'status' => 1, 'labels' => [1 => 'Shop'], 'children' => [['device' => 'desktop', 'page' => 'search'] + $product]]
	]], 0, [1]);
	$db->get = ['route' => 'product/category','path' => '2_3'];
	checkMenu(array_column($store->tree($conditional)['nodes'], 'type') === ['product'], 'Match terminal category only');
	$db->get = ['route' => 'product/manufacturer.info','manufacturer_id' => '4'];
	checkMenu(array_column($store->tree($conditional)['nodes'], 'type') === ['banner'], 'Match manufacturer');
	$db->get = ['route' => 'product/search'];
	checkMenu($store->tree($conditional)['nodes'][0]['device'] === 'desktop', 'Hide empty groups on mobile');
	$db->settings['config_language_id'] = 2;
	checkMenu(!$store->tree($conditional), 'No untranslated products in group');
	$db->settings['config_language_id'] = 1;
	$db->pdo->exec('UPDATE oc_product SET status=0 WHERE product_id=20');
	checkMenu(!$store->tree($conditional), 'No disabled products in group');
	$db->pdo->exec('UPDATE oc_product SET status=1 WHERE product_id=20');
	$db->settings['config_store_id'] = 2;
	checkMenu(!$store->tree(['store_id' => 2] + $conditional), 'No products outside the store');
	$db->settings['config_store_id'] = 0;
	$db->get = [];
	foreach ([['products' => []] + $selection, ['products' => [20,20]] + $selection, ['page' => 'invalid'] + $selection,
		['products' => [22]] + $selection, ['children' => [$product]] + $selection, ['children' => [$banner]] + $product,
		['logo' => ''] + $banner, ['hover' => 'catalog/../item.png'] + $banner, ['href' => 'javascript:test'] + $banner] as $bad) {
		try {
			$tree->normalize($base + ['nodes' => [$bad]], 0, [1]);
			throw new RuntimeException('Accepted invalid menu item');
		} catch (InvalidArgumentException) {}
	}
	checkMenu($tree->icons() === StoreMenu::ICONS && count($tree->icons()) === 48, 'Icon choices match on both sides');
	$decorated = ['name' => 'Navigation', 'status' => 1, 'display' => 'horizontal', 'mobile' => 'accordion',
		'columns' => '6', 'more' => '12', 'nodes' => [[
			'type' => 'link', 'href' => '/help', 'labels' => [1 => 'Help', 2 => 'Помощь'], 'status' => 1,
			'logo' => $image, 'icon' => 'circle-info', 'tone' => 'success', 'badge' => [1 => 'New', 2 => 'Новое'],
			'caption' => [1 => 'Support'], 'thumb' => 'untrusted'
		]]];
	$saved = $tree->normalize($decorated, 0, [1,2]);
	$preview = $tree->editorNodes($saved['nodes'], 0);
	checkMenu(!isset($saved['nodes'][0]['thumb']) && $preview[0]['thumb'] === '100x64/' . $image, 'Preview uses validated local file');
	checkMenu($tree->normalize(['nodes' => $preview] + $saved, 0, [1,2]) === $saved, 'Editor round trip preserves settings');
	$display = $store->tree($saved);
	checkMenu($display['display'] === 'horizontal' && $display['mobile'] === 'accordion' && $display['columns'] === 6 && $display['more'] === 12, 'Presentation settings');
	$node = $display['nodes'][0];
	checkMenu($node['badge'] === 'New' && $node['tone'] === 'success' && $node['caption'] === 'Support'
		&& $node['logo'] === '96x64/' . $image && $node['icon'] === 'circle-info', 'Decorated menu item');
	$db->settings['config_language_id'] = 2;
	$node = $store->tree($saved)['nodes'][0];
	checkMenu($node['badge'] === 'Новое' && $node['caption'] === '', 'No caption from a different language');
	$db->settings['config_language_id'] = 1;
	foreach (['display' => 'hidden', 'mobile' => 'unknown', 'columns' => 7, 'more' => 13, 'nodes' => [['icon' => 'x y'] + $decorated['nodes'][0]]] as $field => $bad) {
		try {
			$tree->normalize([$field => $bad] + $decorated, 0, [1,2]);
			throw new RuntimeException('Invalid presentation accepted: ' . $field);
		} catch (InvalidArgumentException) {}
	}
	foreach (['badge' => [1 => str_repeat('Я', 25)], 'caption' => [1 => str_repeat('X', 101)], 'tone' => 'other',
		'logo' => 'catalog/../item.png', 'icon' => 'fa-star'] as $field => $bad) {
		try {
			$tree->normalize(['nodes' => [[$field => $bad] + $decorated['nodes'][0]]] + $decorated, 0, [1,2]);
			throw new RuntimeException('Invalid node accepted: ' . $field);
		} catch (InvalidArgumentException) {}
	}
	$group = [
		'title' => [1 => '  Phones & tablets ', 2 => 'Телефоны'], 'image' => $image, 'categories' => [3,3,4],
		'links' => [
			['name' => [1 => 'More', 2 => 'Ещё'], 'href' => 'index.php?route=product/special#top'],
			['name' => [1 => 'Keep language'], 'href' => 'index.php?route=product/search&language=fr-fr'],
			['name' => [1 => 'Help'], 'href' => 'https://example.invalid/docs'],
			['name' => [1 => 'Contacts'], 'href' => '/contact']
		]
	];
	$entry = ['category_id' => 1, 'status' => 1, 'groups' => [$group]];
	$settings = $admin->normalize([$entry], 0, [1,2]);
	checkMenu($settings[0]['groups'][0]['categories'] === [3,4] && $admin->getThumb($image) === '100x64/' . $image, 'Deduplication and thumbnail');
	$db->settings['module_menu_builder_sections'] = $settings;
	$db->settings['module_menu_builder_status'] = 0;
	checkMenu($store->apply($categories) === $categories, 'Disabled module ignores saved sections');
	$db->settings['module_menu_builder_status'] = 1;
	foreach (['', 'another_extension'] as $extension) {
		$db->extension = $extension;
		checkMenu($store->apply($categories) === $categories, 'Only the installed AI Simple module may change the menu');
	}
	$db->extension = 'ocn_theme_ai_simple';
	$db->settings['config_store_id'] = 2;
	checkMenu($store->apply($categories) === $categories, 'A second store does not inherit the default menu');
	$other = [['category_id' => 10, 'children' => []]];
	$db->stores[2] = [
		'module_menu_builder_status' => 1,
		'module_menu_builder_sections' => $admin->normalize([['category_id' => 10, 'status' => 1,
			'groups' => [['links' => [['name' => [1 => 'Only here'], 'href' => '/store-two']]]]]], 2, [1])
	];
	checkMenu($store->apply($other)[0]['menu_groups'][0]['links'][0]['href'] === '/store-two', 'Read the selected store only');
	$db->stores[2]['module_menu_builder_status'] = 0;
	checkMenu($store->apply($other) === $other, 'Local status disables the menu');
	$db->settings['config_store_id'] = 0;
	$db->queries = 0;
	$output = $store->apply($categories);
	$menu = $output[0]['menu_groups'][0];
	checkMenu($db->queries === 1 && $output[1] === $categories[1], 'One query; unrelated menu intact');
	checkMenu($menu['title'] === 'Phones & tablets' && $menu['image'] === '160x100/' . $image, 'Title and image');
	checkMenu($menu['categories'][0]['href'] === 'en-gb/2_3' && $menu['categories'][1]['children'][0]['href'] === 'en-gb/2_3_4_11', 'True path across roots');
	checkMenu(array_column($menu['categories'][0]['children'], 'category_id') === [5,4], 'Children sorted, translated, published, store-scoped');
	checkMenu(array_column($menu['links'], 'href') === ['index.php?route=product/special&language=en-gb#top',
		'index.php?route=product/search&language=fr-fr', 'https://example.invalid/docs', '/contact'], 'Language and anchor preservation');
	$db->settings['config_language_id'] = 2;
	$db->settings['config_language'] = 'ru-ru';
	$ru = $store->apply($categories)[0]['menu_groups'][0];
	checkMenu($ru['title'] === 'Телефоны' && count($ru['links']) === 1 && $ru['links'][0]['href'] === 'index.php?route=product/special&language=ru-ru#top', 'Use only current translations');

	$reject = static function (array $input, string $error) use ($admin): void {
		try {
			$admin->normalize($input, 0, [1,2]);
			throw new RuntimeException('Invalid menu accepted');
		} catch (InvalidArgumentException $e) {
			checkMenu($e->getMessage() === $error, 'Expected ' . $error . ', got ' . $e->getMessage());
		}
	};
	$reject([$entry,$entry], 'error_menu_builder_category');
	$reject([['category_id' => 3] + $entry], 'error_menu_builder_category');
	$reject([['groups' => []] + $entry], 'error_menu_builder');
	$reject([['groups' => [['title' => [1 => 'Empty']]]] + $entry], 'error_menu_builder');
	$reject([['groups' => array_fill(0, 9, $group)] + $entry], 'error_menu_builder');
	$reject([['groups' => [['title' => [1 => '<b>Title</b>']] + $group]] + $entry], 'error_menu_builder');
	foreach ([6,7,9,0,99,'1a',true] as $id) {
		$reject([['groups' => [['categories' => [$id]] + $group]] + $entry], 'error_menu_builder_category');
	}
	foreach (['catalog/../item.png', 'catalog/invalid.png', 'catalog/nonexistent.jpg', 'https://example.invalid/photo.jpg', 'catalog/icon.svg'] as $path) {
		checkMenu($admin->getThumb($path) === '', 'Invalid thumbnail');
		$reject([['groups' => [['image' => $path] + $group]] + $entry], 'error_menu_builder_image');
	}
	foreach (['javascript:invalid','//example.invalid','https://user@example.invalid','index.php?language=en-gb','/a\\b'] as $href) {
		$reject([['groups' => [['links' => [['name' => [1 => 'Bad'], 'href' => $href]]]]]+$entry], 'error_menu_builder_link');
	}
	$db->settings['module_menu_builder_sections'] = [['status' => 0] + $entry];
	$db->queries = 0;
	checkMenu($store->apply($categories) === $categories && !$db->queries, 'Disabled menu is a no-op');
	$db->settings['module_menu_builder_sections'] = [['groups' => [['categories' => [9,7], 'links' => [['name' => [2 => 'Bad'], 'href' => 'javascript:invalid']]]]] + $entry];
	checkMenu($store->apply($categories) === $categories, 'Invalid or hidden content must fall back to original menu');
} finally {
	unlink(DIR_IMAGE . $image);
	unlink(DIR_IMAGE . 'catalog/second.png');
	unlink(DIR_IMAGE . 'catalog/invalid.png');
	rmdir(DIR_IMAGE . 'catalog');
	rmdir(DIR_IMAGE);
}
$db->settings['config_language_id'] = 1;
$missing = $store->tree($saved)['nodes'][0];
checkMenu($missing['name'] === 'Help' && $missing['logo'] === '' && $missing['icon'] === 'circle-info', 'Removed logo keeps the menu item');
$fixture = new Fixture();
$trees = new MenuTree($fixture);
$catalog = new StoreMenu($fixture);
$link = ['type' => 'link', 'href' => 'index.php?route=information/contact', 'labels' => [1 => 'Help'], 'status' => 1];
$group = ['type' => 'group', 'labels' => [1 => 'Shop'], 'status' => 1];
$category = ['type' => 'category', 'id' => 3, 'status' => 1];
$input = ['name' => 'Navigation', 'status' => 1, 'title' => [1 => 'Browse']];
$settings = $trees->normalize($input + ['nodes' => [$group + ['children' => [$category, $link]]]], 0, [1,2]);
$output = $catalog->tree($settings);
$legacy = $catalog->tree($input + ['store_id' => 0, 'nodes' => [$link + ['children' => []]]]);
checkMenu($legacy['display'] === 'grid' && $legacy['mobile'] === '' && $legacy['columns'] === 0
	&& $legacy['more'] === 0 && $legacy['nodes'][0]['badge'] === '', 'Old menu defaults');
checkMenu($output['title'] === 'Browse' && array_column($output['nodes'][0]['children'], 'name') === ['Label & 3', 'Help'], 'Ordered children and native labels');
checkMenu($output['nodes'][0]['children'][1]['href'] === 'index.php?route=information/contact&language=en-gb', 'Local link language');
checkMenu(!$catalog->tree(['store_id' => 2] + $settings) && !$catalog->tree(['status' => 0] + $settings), 'Ignore disabled and other store instances');
$fixture->settings['config_language_id'] = 2;
checkMenu(!$catalog->tree($settings), 'No group without a translation');
$fixture->settings['config_language_id'] = 1;
$nested = $link;
for ($level = 1; $level <= 4; $level++) $nested = $group + ['children' => [$nested]];
foreach ([[$nested], [$group], [array_replace($link, ['href' => 'javascript:test'])], array_fill(0, 101, $link), [['id' => 7] + $category]] as $nodes) {
	try {
		$trees->normalize($input + compact('nodes'), 0, [1,2]);
		throw new RuntimeException('Invalid tree accepted');
	} catch (InvalidArgumentException) {}
}
$slot = ['layout_id' => 1, 'position' => 'content_top', 'sort_order' => 3];
checkMenu(count($trees->checkPlacements([$slot, ['layout_id' => 2] + $slot])) === 2, 'Same menu on multiple layouts');
foreach ([[$slot, $slot], [['layout_id' => 3] + $slot], [['position' => 'unknown'] + $slot]] as $slots) {
	try {
		$trees->checkPlacements($slots);
		throw new RuntimeException('Invalid layout accepted');
	} catch (InvalidArgumentException) {}
}
echo "Menu Builder checks passed\n";
