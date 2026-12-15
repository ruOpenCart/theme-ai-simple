<?php
// CLI regression checks for both controllers, without writing to a store.
namespace Opencart\System\Engine;

if (PHP_SAPI !== 'cli') {
	exit;
}

define('DIR_IMAGE', __DIR__ . '/');
define('HTTP_CATALOG', '/');
require __DIR__ . '/../ocn_popular.ocmod/admin/controller/module/popular.php';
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
$f->post['child_limit'] = 101;
$admin->save();
check(isset(json_decode($f->output, true)['error']['child_limit']) && $f->modules[$id]['child_limit'] === 1);
echo "Popular OK\n";
