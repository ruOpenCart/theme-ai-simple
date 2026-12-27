<?php
// Run from the OpenCart shop root. Read-only comparison of all category counts.
if (PHP_SAPI !== 'cli' || getenv('OCN_TEST_COUNTS') !== '1' || empty($argv[1]) || empty($argv[2])) exit(2);
require 'config.php';
require 'system/startup.php';
require 'system/engine/registry.php';
require 'system/engine/controller.php';
require 'system/library/db.php';
require 'system/library/db/mysqli.php';
require $argv[1];
$db = new \Opencart\System\Library\DB(DB_DRIVER, DB_HOSTNAME, DB_USERNAME, DB_PASSWORD, DB_DATABASE, DB_PORT);
$registry = new \Opencart\System\Engine\Registry();
$registry->set('config', new class((int)$argv[2]) {
	public bool $count = true;
	public function __construct(private int $language) {}
	public function get(string $key): mixed {
		return match ($key) {
			'config_language_id' => $this->language,
			'config_product_count' => $this->count,
			default => 0
		};
	}
});
$registry->set('url', new class {
	public function link(string $route, string $params): string { return $params; }
});
$spy = new class($db) {
	public bool $count = true;
	public function __construct(private object $db) {}
	public function query(string $sql): object {
		if (!$this->count) {
			if (str_contains($sql,'COUNT(')) throw new Exception('Counts not disabled');
			return $this->db->query($sql);
		}
		$original = str_replace('SELECT STRAIGHT_JOIN COUNT(', 'SELECT COUNT(', $sql, $hits);
		if ($hits !== 1) throw new Exception('Missing ordered join');
		foreach ([$original, $sql] as $q) {
			$t = hrtime(true);
			$result = $this->db->query($q);
			echo count($result->rows), ' categories, ', round((hrtime(true)-$t)/1e6, 2), " ms\n";
			if (!$result->rows || (isset($before) && $before !== $result->rows)) throw new Exception('Category rows changed');
			$before = $result->rows;
		}
		return $result;
	}
};
$registry->set('db', $spy);
$plain = new \Opencart\Catalog\Controller\Extension\OcnThemeAiSimple\Startup\Plain($registry);
$branches = new ReflectionMethod($plain, 'categoryBranches');
$parents = $db->query("SELECT DISTINCT parent_id AS category_id FROM `" . DB_PREFIX . "category`")->rows;
$db->query('START TRANSACTION WITH CONSISTENT SNAPSHOT');
try {
	foreach ([true, false] as $count) {
		$spy->count = $registry->get('config')->count = $count;
		$args = ['category_id'=>-1, 'categories'=>$parents];
		$branches->invokeArgs($plain, [&$args]);
	}
	echo "PASS counts and disabled mode\n";
} finally {
	$db->query('ROLLBACK');
}
