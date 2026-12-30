<?php
require_once __DIR__ . '/../ocn_theme_ai_simple.ocmod/system/library/product_images.php';

use Opencart\System\Library\Extension\OcnThemeAiSimple\ProductImages;

foreach ([
	['text/html, image/avif, image/webp, */*;q=0.8', ['avif', 'webp']],
	['IMAGE/AVIF;q=0.4, image/webp;q=0.9', ['webp', 'avif']],
	['image/webp, image/avif;q=0, image/*', ['webp']],
	['image/avif;q=bogus, image/webp;q=2, */*', []],
	['text/html, image/jpeg, image/*;q=0.5', []],
] as [$accept, $expected]) {
	if (ProductImages::formats($accept) !== $expected) {
		throw new RuntimeException('Unexpected format selection for ' . $accept);
	}
}

echo "Image format negotiation passed\n";

if (!function_exists('imageavif') || !function_exists('imagewebp')) {
	echo "Both GD encoders are required for the local round-trip test\n";
	exit;
}

require_once __DIR__ . '/../../../upload/system/engine/registry.php';

$root = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'ocn168-' . bin2hex(random_bytes(8)) . DIRECTORY_SEPARATOR;
define('DIR_IMAGE', $root);
$base = 'http://localhost/';
$url = $base . 'image/cache/test-320x320.png';
$source = $root . 'cache/test-320x320.png';
if (!mkdir($root . 'cache', 0700, true)) throw new RuntimeException('Cannot create image fixture');
$files = [];

try {
	$image = imagecreatetruecolor(320, 320);
	for ($y = 0; $y < 320; $y++) {
		for ($x = 0; $x < 320; $x++) {
			imagesetpixel($image, $x, $y, (($x % 256) << 16) + (($y % 256) << 8) + (($x + $y) % 256));
		}
	}
	imagepng($image, $source, 0);
	$registry = new \Opencart\System\Engine\Registry();
	$config = new class($base) {
		private array $data;
		public function __construct(string $base) { $this->data = ['config_url' => $base]; }
		public function get(string $key): mixed { return $this->data[$key] ?? null; }
		public function set(string $key, mixed $value): void { $this->data[$key] = $value; }
	};
	$response = new class {
		public array $headers = [];
		public function addHeader(string $header): void { $this->headers[] = $header; }
	};
	$request = (object)['server' => []];
	$registry->set('config', $config);
	$registry->set('response', $response);
	$registry->set('request', $request);
	foreach (['avif' => IMAGETYPE_AVIF, 'webp' => IMAGETYPE_WEBP] as $format => $type) {
		$request->server['HTTP_ACCEPT'] = 'text/html,image/' . $format;
		$output = ProductImages::webp($url, $registry);
		if ($output === $url) throw new RuntimeException("Expected smaller $format image");
		$path = $root . substr($output, strlen($base . 'image/'));
		$files[] = $path;
		$info = getimagesize($path);
		if (!$info || array_slice($info, 0, 3) !== [320, 320, $type]) {
			throw new RuntimeException("Invalid $format rendition");
		}
	}
	$request->server['HTTP_ACCEPT'] = 'image/avif;q=0,image/webp;q=0,*/*';
	if (ProductImages::webp($url, $registry) !== $url || $response->headers !== ['Vary: Accept']) {
		throw new RuntimeException('Invalid fallback or cache header');
	}
	$config->set('theme_ai_simple_webp', '0');
	$request->server['HTTP_ACCEPT'] = 'image/avif,image/webp';
	if (ProductImages::webp($url, $registry) !== $url) {
		throw new RuntimeException('The disabled image cache must leave the URL alone');
	}
	echo "GD AVIF and WebP round trips passed\n";
} finally {
	foreach ($files as $file) {
		unlink($file);
		rmdir(dirname($file));
		rmdir(dirname($file, 2));
	}
	unlink($source);
	rmdir($root . 'cache');
	rmdir($root);
}
