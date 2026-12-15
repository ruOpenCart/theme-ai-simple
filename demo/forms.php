<?php
// php -S 127.0.0.1:5188 -t ocn/theme/demo ocn/theme/demo/forms.php
if (!in_array(PHP_SAPI, ['cli', 'cli-server'], true)) {
	http_response_code(404);
	exit;
}

$view = dirname(__DIR__) . '/ocn_theme_ai_simple.ocmod/catalog/view/';
$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);

if ($path === '/forms.js') {
	header('Content-Type: text/javascript');
	readfile(__DIR__ . '/forms.js');
	exit;
}

if ($path !== '/') {
	$assets = [
		'stylesheet/bootstrap.min.css' => 'text/css',
		'stylesheet/fontawesome.min.css' => 'text/css',
		'stylesheet/theme.css' => 'text/css',
		'javascript/bootstrap.bundle.min.js' => 'text/javascript',
		'javascript/theme.js' => 'text/javascript',
		'webfonts/fa-solid-900.woff2' => 'font/woff2',
		'webfonts/fa-regular-400.woff2' => 'font/woff2',
		'webfonts/fa-brands-400.woff2' => 'font/woff2',
		'webfonts/fa-v4compatibility.woff2' => 'font/woff2'
	];

	$key = ltrim($path, '/');

	if (!isset($assets[$key]) || !is_file($view . $key)) {
		http_response_code(404);
		exit;
	}

	header('Content-Type: ' . $assets[$key]);
	readfile($view . $key);
	exit;
}

require dirname(__DIR__, 3) . '/upload/system/storage/vendor/autoload.php';

$components = [];

foreach (glob($view . 'template/component/*.twig') as $file) {
	$components['extension/ocn_theme_ai_simple/catalog/view/template/component/' . basename($file)] = file_get_contents($file);
}

$loader = new Twig\Loader\ChainLoader([
	new Twig\Loader\ArrayLoader($components),
	new Twig\Loader\FilesystemLoader(__DIR__)
]);

$twig = new Twig\Environment($loader, ['autoescape' => false]);
echo $twig->render('forms.twig');
