<?php
// CLI regression checks for both controllers, without writing to a store.
namespace Opencart\System\Engine;

if (PHP_SAPI !== 'cli') {
	exit;
}

define('DIR_IMAGE', __DIR__ . '/');
define('HTTP_CATALOG', '/');
// Mirror the shared editor assets under their installed paths without a store.
define('DIR_EXTENSION', sys_get_temp_dir() . '/popular-' . bin2hex(random_bytes(8)) . '/');
$shared = ['system/library/theme_version.php', 'install.json', 'admin/view/javascript/settings-history.js', 'admin/view/stylesheet/settings-history.css', 'admin/view/javascript/preview-panel.js', 'admin/view/stylesheet/preview-panel.css'];
$files = [...$shared, 'admin/controller/module/popular.php', 'admin/view/javascript/popular.js', 'admin/view/stylesheet/popular.css'];
$theme = DIR_EXTENSION . 'ocn_theme_ai_simple/';
register_shutdown_function(static function () use ($files, $theme) {
	foreach ($files as $file) {
		if (is_file($theme . $file)) unlink($theme . $file);
	}
	foreach (['system/library', 'system', 'admin/controller/module', 'admin/controller', 'admin/view/javascript', 'admin/view/stylesheet', 'admin/view', 'admin', ''] as $dir) {
		if (is_dir($theme . $dir)) rmdir($theme . $dir);
	}
	if (is_dir(DIR_EXTENSION)) rmdir(DIR_EXTENSION);
});
foreach ($files as $file) {
	if (!is_dir(dirname($theme . $file))) mkdir(dirname($theme . $file), 0700, true);
	$source = in_array($file, $shared, true) ? dirname(__DIR__, 3) . '/ocn_theme_ai_simple.ocmod/' : __DIR__ . '/../ocn_popular.ocmod/';
	copy($source . $file, $theme . $file);
}
require $theme . 'admin/controller/module/popular.php';
require __DIR__ . '/../ocn_popular.ocmod/catalog/controller/module/popular.php';

class Controller {
	public function __construct(private Fixture $fixture) {}
	public function __get(string $key): Fixture { return $this->fixture; }
}

class Fixture {
	public array $get = [];
	public array $data = ['user_token' => 'fixture'];
	public array $post = [];
	public array $modules = [];
	public array $view = [];
	public string $output = '';
	public int $languageId = 1;
	public function language($route) {}
	public function model($route) {}
	public function setTitle($title) {}
	public function addStyle($style) {}
	public function read($kind, $id) { return $this->modules[$id] ?? []; }
	public function record($kind, $id, $before) {}
	public function addHeader($header) {}
	public function controller($route) { return ''; }
	public function get($key) { return $key === 'config_language_id' ? $this->languageId : $key; }
	public function getLanguages() { return [['language_id'=>1,'code'=>'en-gb','extension'=>''],['language_id'=>2,'code'=>'ru-ru','extension'=>'']]; }
	public function link($route, $args) { return $route . '?' . $args; }
	public function hasPermission() { return true; }
	public function setOutput($output) { $this->output = $output; }
	public function view($name, $data) { $this->view = $data; return 'rendered'; }
	public function resize($image) { return $image; }
	public function getModule($id) { return $this->modules[$id] ?? []; }
	public function addModule($code, $settings) { $this->modules[] = $settings; return array_key_last($this->modules); }
	public function editModule($id, $settings) { $this->modules[$id] = $settings; }
	public function getAllCategories() { return [$this->getCategory(1), $this->getCategory(2)]; }
	public function getCategory($id) { return ['category_id'=>$id,'parent_id'=>0,'image'=>'default.jpg','name'=>'Category ' . $id]; }
	public function getCategories($id) { return [$this->getCategory(3), $this->getCategory(4)]; }
	public function getChildren($id) { return $this->getCategories($id); }
	public function getTotalProducts($filter) {
		check($filter['filter_sub_category'] === true);
		return in_array($filter['filter_category_id'], [2, 4], true) ? 0 : 1;
	}
}

function check(bool $ok): void {
	if (!$ok) {
		throw new \RuntimeException('Failed at line ' . debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 1)[0]['line']);
	}
}

$f = new Fixture();
$admin = new \Opencart\Admin\Controller\Extension\OcnPopular\Module\Popular($f);
$catalog = new \Opencart\Catalog\Controller\Extension\OcnPopular\Module\Popular($f);
$f->modules[10] = ['name'=>'Demo', 'blocks'=>[
	['category_id'=>2,'sort_order'=>2],
	['category_id'=>1,'sort_order'=>1,'title'=>'Legacy','subcategories'=>[3,4]]
]];
$f->get = ['module_id'=>10];
$admin->index();
check($f->view['blocks'][0]['titles'] === [1=>'Legacy',2=>'Legacy']);
check($f->view['blocks'][0]['status'] === 1 && str_contains($f->view['back'], 'type=module'));
$catalog->index($f->modules[10]);
check($f->view['layout'] === 'bottom');
check(array_column($f->view['categories'], 'name') === ['Legacy','Category 2']);
$f->get = [];
$f->post = ['name'=>'Example','width'=>300,'height'=>200,'columns_sm'=>1,'columns_md'=>2,
	'columns_lg'=>3,'columns_xl'=>4,'columns_xxl'=>5,'child_limit'=>1,'hide_empty'=>1,
	'blocks'=>[
		['category_id'=>1,'title'=>[1=>'Custom',2=>'Перевод'],'subcategories'=>[3,4,99]],
		['category_id'=>1,'status'=>0],
		['category_id'=>2]
	]];
$admin->save();
$id = json_decode($f->output, true)['module_id'];
check($id === 11 && $f->modules[$id]['blocks'][0]['subcategories'] === [3,4]);
$f->languageId = 2;
$catalog->index($f->modules[$id]);
check(array_column($f->view['categories'], 'name') === ['Перевод']);
check(count($f->view['categories'][0]['children']) === 1);
$f->post['module_id'] = $id;
$f->post['hide_empty'] = 0;
$f->post['close'] = 1;
$admin->save();
check(count($f->modules) === 2 && str_contains(json_decode($f->output, true)['redirect'], 'type=module'));
$catalog->index($f->modules[$id]);
check(count($f->view['categories']) === 2 && $f->view['child_limit'] === 1);
check(count($f->view['categories'][0]['children']) === 2);
foreach (['directory', 'accordion', 'right', 'bottom'] as $layout) {
	$f->post['layout'] = $layout;
	$admin->save();
	check($f->modules[$id]['layout'] === $layout);
	$catalog->index($f->modules[$id]);
	check($f->view['layout'] === $layout);
	check(($f->view['categories'][0]['image'] === '') === ($layout === 'directory'));
	check(count($f->view['categories'][0]['children']) === 2);
}
$f->post['child_limit'] = 101;
$admin->save();
check(isset(json_decode($f->output, true)['error']['child_limit']) && $f->modules[$id]['child_limit'] === 1);
echo "Popular OK\n";
