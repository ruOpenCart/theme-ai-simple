<?php
// Run with PHP CLI. No store, real mail or customer database is required.
namespace Opencart\System\Engine;

if (PHP_SAPI !== 'cli') {
	exit;
}

class Controller {
	public function __get($key) {
		return $GLOBALS['fixture'];
	}
}

class Fixture {
	public array $data = [];
	public array $post = [];
	public array $server = ['REMOTE_ADDR' => '192.0.2.1'];
	public string $output = '';
	public bool $known = true;
	public bool $fail = false;
	public int $sent = 0;
	public int $logged = 0;

	public function language($route) {}
	public function model($route) {}
	public function addHeader($header) {}
	public function get($key) { return $key; }
	public function link($route) { return $route; }
	public function setOutput($value) { $this->output = $value; }
	public function write($line) { $this->logged++; }
	public function getCustomerByEmail($email) { return $this->known ? ['customer_id' => 12] : []; }
	public function addToken($id, $type, $code) {
		check($id === 12 && $type === 'password' && strlen($code) === 40);
		if ($this->fail) {
			echo 'transport warning';
			throw new \RuntimeException();
		}
		$this->sent++;
	}
}

function check(bool $ok): void {
	if (!$ok) {
		throw new \RuntimeException('Failed assertion on line ' . debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 1)[0]['line']);
	}
}

require dirname(__DIR__) . '/ocn_security.ocmod/catalog/controller/event/security.php';
define('DIR_CACHE', sys_get_temp_dir() . '/ocn-reset-' . bin2hex(random_bytes(8)) . '/');
mkdir(DIR_CACHE, 0700);
$fixture = new Fixture();
$controller = new \Opencart\Catalog\Controller\Extension\OcnSecurity\Event\Security();
function submit(string $email): array {
	global $fixture, $controller;
	$fixture->post = ['email' => $email];
	$fixture->data = [];
	ob_start();
	$controller->confirm();
	check(ob_get_clean() === '');
	return [json_decode($fixture->output, true), $fixture->data];
}

try {
	check(submit('invalid') === [['error' => 'error_ocn_email'], []]);
	$expected = [['redirect' => 'account/login'], ['success' => 'text_ocn_reset_requested']];
	$fixture->known = false;
	check(submit('unknown@example.invalid') === $expected && $fixture->sent === 0);
	$fixture->known = true;
	for ($i = 1; $i <= 4; $i++) {
		check(submit($i === 4 ? 'TEST@example.invalid' : 'test@example.invalid') === $expected);
		check($fixture->sent === min($i, 3));
	}
	$fixture->fail = true;
	check(submit('failure@example.invalid') === $expected && $fixture->logged === 1);
	$fixture->fail = false;
	for ($i = 7; $i <= 21; $i++) {
		check(submit("test$i@example.invalid") === $expected);
		check($fixture->sent === min($i, 20) - 3);
	}
	echo "OK: format, uniform response, reset dispatch, mail failure, email and IP limits\n";
} finally {
	foreach (glob(DIR_CACHE . 'ocn-reset-*.json') as $path) {
		unlink($path);
	}
	rmdir(DIR_CACHE);
}

namespace Opencart\Catalog\Controller\Extension\OcnSecurity\Event;
function oc_token(int $length): string {
	return str_repeat('x', $length);
}
