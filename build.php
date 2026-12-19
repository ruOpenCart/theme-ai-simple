<?php
/**
 * Собирает ocn_theme_ai_simple.ocmod.zip из каталога ocn_theme_ai_simple.ocmod.
 * Рабочее дерево не меняется: версия в архиве берётся из install.json или из аргумента.
 *
 * php ocn/theme/build.php [версия] [--version=версия]
 * Справка: php ocn/theme/build.php --help
 */

$scriptDir = realpath(__DIR__);

if ($scriptDir === false) {
	fwrite(STDERR, "Не удалось определить каталог скрипта.\n");
	exit(1);
}

$requested = parseBuildArgs(scriptArgs());
$packageRoot = $scriptDir . DIRECTORY_SEPARATOR . 'ocn_theme_ai_simple.ocmod';
$install = readInstall($packageRoot . DIRECTORY_SEPARATOR . 'install.json');
$version = $requested['version'] ?? $install['version'];

$buildRoot = $scriptDir . DIRECTORY_SEPARATOR . 'build';
$stagingDir = $buildRoot . DIRECTORY_SEPARATOR . 'staging';
$distDir = $scriptDir . DIRECTORY_SEPARATOR . 'dist';
$zipPath = $distDir . DIRECTORY_SEPARATOR . 'ocn_theme_ai_simple.ocmod.zip';

assertInside($scriptDir, $buildRoot);
// Other build subdirectories can contain the local store configuration.
assertInside($buildRoot, $stagingDir);
// Keep the directory itself mounted when Docker serves the combined package.
clearStagingDirectory($stagingDir);

if (!is_dir($stagingDir) && !mkdir($stagingDir, 0777, true) && !is_dir($stagingDir)) {
	fail('Не удалось создать ' . $stagingDir);
}

$copied = copyPackage($packageRoot, $stagingDir);
// Keep the module sources portable. Only the staged copy belongs to the theme.
$modules = [
	'ocn_benefits' => ['benefits', 'module'],
	'ocn_collections' => ['collections', 'module'],
	'ocn_footer'   => ['footer', 'module'],
	'ocn_feedback' => ['feedback', 'module'],
	'ocn_menu_builder' => ['menu_builder', 'module'],
	'ocn_quick_order' => ['quick_order', 'module'],
	'ocn_search'   => ['ocn_search', 'search'],
	'ocn_privacy'  => ['privacy', 'privacy'],
];
$moduleFiles = [];
foreach ($modules as $code => [$name, $type]) {
	$root = $scriptDir . "/modules/$code/$code.ocmod";
	$metadata = json_decode(file_get_contents($root . '/install.json'), true);
	if (($metadata['code'] ?? '') !== $code) {
		fail("Некорректный код модуля $code");
	}
	$routes = match ($type) {
		'search' => ["catalog/module/$name"],
		'privacy' => ['admin/privacy/privacy', 'catalog/other/consent', 'catalog/other/cookie'],
		default => ["admin/module/$name", "catalog/module/$name"],
	};
	// The header integration and instances on layouts use the same module.
	if ($code === 'ocn_menu_builder') {
		foreach (['admin/model/menu_builder.php', 'admin/model/menu_tree.php', 'catalog/model/catalog/menu_builder.php'] as $model) {
			if (!is_file("$root/$model")) fail("Отсутствует $code/$model");
		}
	}
	foreach ($routes as $route) {
		[$side, $path] = explode('/', $route, 2);
		$directories = $type === 'search' ? ['controller', 'model'] : ['controller', 'language/en-gb', 'language/ru-ru'];
		foreach ($directories as $dir) {
			$file = "$side/$dir/$path.php";
			if (!is_file("$root/$file")) {
				fail("Отсутствует $code/$file");
			}
		}
		// Footer supplies data to the theme's shared footer instead of rendering a layout block.
		if ($code === 'ocn_footer' && $side === 'catalog') {
			if (!is_file("$packageRoot/catalog/view/template/common/footer_columns.twig")) {
				fail('Отсутствует шаблон колонок футера');
			}
		} elseif ($type === 'module' && !is_file("$root/$side/view/template/module/$name.twig")) {
			fail("Отсутствует шаблон $code/$side");
		}
	}
	$namespace = str_replace('_', '', ucwords($code, '_'));
	$copied += copyPackage($root, $stagingDir, [
		'Extension\\' . $namespace => 'Extension\\OcnThemeAiSimple',
		"extension/$code/" => 'extension/ocn_theme_ai_simple/',
		"model_extension_{$code}_" => 'model_extension_ocn_theme_ai_simple_',
		"$code.$name" => "ocn_theme_ai_simple.$name",
	], $moduleFiles);
}
$install['version'] = $version;
writeFile($stagingDir . DIRECTORY_SEPARATOR . 'install.json', encodeInstall([
	'name'        => $install['name'],
	'description' => $install['description'],
	'code'        => $install['code'],
	'version'     => $version,
	'author'      => $install['author'],
	'link'        => $install['link'],
]));

if (!is_dir($distDir) && !mkdir($distDir, 0777, true) && !is_dir($distDir)) {
	fail('Не удалось создать ' . $distDir);
}

if (is_file($zipPath)) {
	unlink($zipPath);
}

writeZip($stagingDir, $zipPath);
verifyZip($zipPath, $version, $moduleFiles);

fwrite(STDOUT, 'Версия: ' . $version . PHP_EOL);
fwrite(STDOUT, 'Файлов пакета: ' . $copied . PHP_EOL);
fwrite(STDOUT, 'Архив: ' . $zipPath . PHP_EOL);

function fail(string $message): void {
	fwrite(STDERR, $message . PHP_EOL);
	exit(1);
}

function scriptArgs(): array {
	if (isset($_SERVER['argv']) && is_array($_SERVER['argv'])) {
		return $_SERVER['argv'];
	}

	return [];
}

function buildUsage(): string {
	return implode(PHP_EOL, [
		'Сборка темы. Запуск из корня форка или из каталога скрипта:',
		'  php ocn/theme/build.php',
		'  php build.php 4.1.0.0',
		'  php build.php --version=4.1.0.0',
		'Без версии поле version берётся из ocn_theme_ai_simple.ocmod/install.json.',
		'Рабочее дерево не меняется. Zip пишется в dist/.',
	]);
}

function parseBuildArgs(array $argv): array {
	$args = array_slice($argv, 1);

	if (in_array('-h', $args, true) || in_array('--help', $args, true)) {
		fwrite(STDOUT, buildUsage() . PHP_EOL);
		exit(0);
	}

	$positional = null;
	$flagVersion = null;
	$flagVersionSeen = false;

	for ($index = 0, $count = count($args); $index < $count; $index++) {
		$arg = $args[$index];

		if ($arg === '--version') {
			$next = $args[$index + 1] ?? null;

			if ($next === null || str_starts_with($next, '-')) {
				fail('У --version нет значения.' . PHP_EOL . buildUsage());
			}

			if ($flagVersionSeen) {
				fail('Версия указана дважды.' . PHP_EOL . buildUsage());
			}

			$flagVersion = $next;
			$flagVersionSeen = true;
			$index++;
			continue;
		}

		if (str_starts_with($arg, '--version=')) {
			if ($flagVersionSeen) {
				fail('Версия указана дважды.' . PHP_EOL . buildUsage());
			}

			$flagVersion = substr($arg, strlen('--version='));
			$flagVersionSeen = true;
			continue;
		}

		if (str_starts_with($arg, '-')) {
			fail('Неизвестный аргумент: ' . $arg . PHP_EOL . buildUsage());
		}

		if ($positional !== null) {
			fail('Ожидается один позиционный аргумент — версия.' . PHP_EOL . buildUsage());
		}

		$positional = $arg;
	}

	$version = null;

	if ($positional !== null && $flagVersionSeen) {
		$fromPositional = requireToken($positional, 'Версия');
		$fromFlag = requireToken((string)$flagVersion, 'Версия');

		if ($fromPositional !== $fromFlag) {
			fail('Позиционный аргумент и --version задают разные версии.' . PHP_EOL . buildUsage());
		}

		$version = $fromPositional;
	} elseif ($flagVersionSeen) {
		$version = requireToken((string)$flagVersion, 'Версия');
	} elseif ($positional !== null) {
		$version = requireToken($positional, 'Версия');
	}

	return ['version' => $version];
}

function requireToken(string $raw, string $label): string {
	if (str_contains($raw, "\n") || str_contains($raw, "\r")) {
		fail('Параметр «' . $label . '» не должен содержать перевод строки.' . PHP_EOL . buildUsage());
	}

	$value = trim($raw);

	if ($value === '') {
		fail('Параметр «' . $label . '» не может быть пустым.' . PHP_EOL . buildUsage());
	}

	return $value;
}

function readInstall(string $path): array {
	$raw = file_get_contents($path);

	if ($raw === false) {
		fail('Не удалось прочитать ' . $path);
	}

	$data = json_decode($raw, true);

	if (!is_array($data)) {
		fail('Не удалось разобрать ' . $path);
	}

	foreach (['name', 'description', 'code', 'version', 'author', 'link'] as $key) {
		if (!array_key_exists($key, $data) || !is_string($data[$key])) {
			fail('В install.json нет строки ' . $key);
		}

		if ($key !== 'link' && $data[$key] === '') {
			fail('В install.json пустое поле ' . $key);
		}
	}

	return $data;
}

function assertInside(string $parent, string $child): void {
	$parent = strtolower(str_replace('\\', '/', rtrim($parent, '/\\')));
	$child = strtolower(str_replace('\\', '/', $child));

	if (!str_starts_with($child, $parent . '/')) {
		fail('Отказ: путь вне каталога скрипта: ' . $child);
	}
}

function clearStagingDirectory(string $dir): void {
	if (!file_exists($dir)) {
		return;
	}

	$iterator = new RecursiveIteratorIterator(
		new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS),
		RecursiveIteratorIterator::CHILD_FIRST
	);

	foreach ($iterator as $item) {
		$path = $item->getPathname();
		if ($item->isDir() && !$item->isLink()) {
			// Windows may briefly retain handles on a mounted staging directory.
			for ($attempt = 0; !@rmdir($path); $attempt++) {
				if ($attempt >= 5) {
					fail('Cannot clear staging directory ' . $path);
				}
				usleep(50000);
			}
		} elseif (!unlink($path)) {
			fail('Cannot remove staging file ' . $path);
		}
	}
}

function copyPackage(string $packageRoot, string $stagingDir, array $bindings = [], array &$moduleFiles = []): int {
	if (!is_dir($packageRoot)) {
		fail('Нет каталога пакета: ' . $packageRoot);
	}

	$count = 0;
	$iterator = new RecursiveIteratorIterator(
		new RecursiveDirectoryIterator($packageRoot, FilesystemIterator::SKIP_DOTS)
	);

	foreach ($iterator as $item) {
		if (!$item->isFile()) {
			continue;
		}

		$relative = relativeTo($packageRoot, $item->getPathname());

		if (shouldSkip($relative)) {
			continue;
		}

		$target = $stagingDir . '/' . $relative;
		if (file_exists($target)) {
			fail('Конфликт файлов при сборке: ' . $relative);
		}
		if ($bindings && !preg_match('~^(admin|catalog)/~', $relative) && !in_array($relative, ['system/config/privacy.php', 'system/library/benefits.php', 'system/library/footer_link.php'], true)) {
			fail('Неожиданный файл модуля: ' . $relative);
		}
		copyInto($stagingDir, $relative, $item->getPathname());
		if ($bindings) {
			$moduleFiles[] = $relative;
			if (preg_match('/[.](php|twig|js|css)$/', $relative)) {
				writeFile($target, strtr(file_get_contents($target), $bindings));
			}
		}
		$count++;
	}

	if ($count === 0) {
		fail('Пакет пуст: ' . $packageRoot);
	}

	return $count;
}

function shouldSkip(string $relative): bool {
	$relative = str_replace('\\', '/', $relative);

	foreach (explode('/', $relative) as $part) {
		if ($part === '.git' || $part === '.idea' || $part === 'vendor' || $part === 'node_modules' || $part === 'src') {
			return true;
		}
	}

	return $relative === 'install.json' || $relative === 'hot' || $relative === 'dev.json' || str_ends_with($relative, '.map');
}

function copyInto(string $stagingDir, string $relative, string $source): void {
	$relative = str_replace('\\', '/', $relative);

	if (str_contains($relative, '..') || str_starts_with($relative, '/')) {
		fail('Некорректный путь назначения: ' . $relative);
	}

	$destination = $stagingDir . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relative);
	$directory = dirname($destination);

	if (!is_dir($directory) && !mkdir($directory, 0777, true) && !is_dir($directory)) {
		fail('Не удалось создать каталог ' . $directory);
	}

	if (!copy($source, $destination)) {
		fail('Не удалось скопировать ' . $source);
	}
}

function relativeTo(string $root, string $path): string {
	$root = rtrim(str_replace('\\', '/', $root), '/') . '/';
	$path = str_replace('\\', '/', $path);

	if (!str_starts_with($path, $root)) {
		fail('Путь вне корня: ' . $path);
	}

	return substr($path, strlen($root));
}

function encodeInstall(array $data): string {
	$json = json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

	if ($json === false) {
		fail('Не удалось закодировать install.json');
	}

	$json = preg_replace_callback('/^(?:    )+/m', static function (array $match): string {
		return str_repeat('  ', intdiv(strlen($match[0]), 4));
	}, $json);

	return $json . "\n";
}

function writeFile(string $path, string $contents): void {
	if (file_put_contents($path, $contents) === false) {
		fail('Не удалось записать ' . $path);
	}
}

function writeZip(string $stagingDir, string $zipPath): void {
	if (class_exists(ZipArchive::class)) {
		$zip = new ZipArchive();
		$opened = $zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE);

		if ($opened !== true) {
			fail('Не удалось создать zip, код ' . $opened);
		}

		$iterator = new RecursiveIteratorIterator(
			new RecursiveDirectoryIterator($stagingDir, FilesystemIterator::SKIP_DOTS)
		);

		foreach ($iterator as $item) {
			if (!$item->isFile()) {
				continue;
			}

			$relative = relativeTo($stagingDir, $item->getPathname());

			if (!$zip->addFile($item->getPathname(), $relative)) {
				fail('Не удалось добавить в zip ' . $relative);
			}
		}

		if (!$zip->close()) {
			fail('Не удалось закрыть zip');
		}

		return;
	}

	$builder = new ZipBuilder();
	$iterator = new RecursiveIteratorIterator(
		new RecursiveDirectoryIterator($stagingDir, FilesystemIterator::SKIP_DOTS)
	);

	foreach ($iterator as $item) {
		if (!$item->isFile()) {
			continue;
		}

		$relative = relativeTo($stagingDir, $item->getPathname());
		$contents = file_get_contents($item->getPathname());

		if ($contents === false) {
			fail('Не удалось прочитать ' . $item->getPathname());
		}

		$builder->addFile($relative, $contents);
	}

	$builder->save($zipPath);
}

function verifyZip(string $zipPath, string $version, array $moduleFiles): void {
	$required = [
		'install.json',
		'system/config/privacy.php',
		'admin/model/privacy/setup.php',
		'admin/view/javascript/privacy.js',
		'admin/view/javascript/privacy-preview.js',
		'admin/view/stylesheet/privacy.css',
		'admin/view/stylesheet/privacy-preview.css',
		'admin/view/template/privacy/privacy_preview.twig',
		'catalog/view/template/component/consent.twig',
		'admin/model/privacy/privacy.php',
		'admin/view/template/privacy/privacy.twig',
		'admin/view/template/privacy/privacy_consent.twig',
		'admin/view/template/privacy/privacy_notice.twig',
		'admin/view/template/privacy/privacy_text.twig',
		'catalog/model/other/consent.php',
		'catalog/view/template/other/consent.twig',
		'admin/view/javascript/preview-panel.js',
		'admin/view/stylesheet/preview-panel.css',
		'admin/view/template/component/preview_panel.twig',
		'admin/language/ru-ru/component/preview_panel.php',
		'admin/language/en-gb/component/preview_panel.php',
		'catalog/controller/startup/plain.php',
		'catalog/controller/product/quote.php',
		'catalog/controller/product/quick.php',
		'catalog/view/template/product/quick.twig',
		'catalog/view/template/product/badges.twig',
		'catalog/view/template/product/price.twig',
		'catalog/view/template/product/purchase.twig',
		'catalog/model/catalog/quote.php',
		'catalog/model/catalog/category_filter.php',
		'catalog/controller/common/cookie.php',
		'catalog/view/template/common/cookie.twig',
		'catalog/view/template/common/header.twig',
		'catalog/view/template/common/preferences.twig',
		'catalog/view/template/common/footer.twig',
		'catalog/view/template/common/footer_columns.twig',
		'system/library/footer_link.php',
		'catalog/view/template/common/home.twig',
		'catalog/view/template/product/product.twig',
		'catalog/view/template/product/category.twig',
		'catalog/view/template/product/catalogue.twig',
		'assets.json',
		'palettes.json',
		'system/library/style_settings.php',
		'system/library/notice.php',
		'system/library/benefits.php',
		'catalog/view/stylesheet/benefits.css',
		'system/library/theme_version.php',
		'system/library/theme_release.php',
		'admin/model/theme/update.php',
		'catalog/view/javascript/appearance.js',
		'catalog/view/stylesheet/bootstrap.min.css',
		'catalog/view/stylesheet/fontawesome.min.css',
		'catalog/view/stylesheet/theme.css',
		'catalog/view/javascript/bootstrap.bundle.min.js',
		'catalog/view/javascript/theme.js',
		'catalog/view/webfonts/fa-solid-900.woff2',
	];
	foreach (['field', 'input', 'checkbox', 'switch', 'combobox', 'search', 'password', 'otp', 'date'] as $component) {
		$required[] = "catalog/view/template/component/$component.twig";
	}
	$required = array_merge($required, $moduleFiles);
	$entries = zipEntries($zipPath);

	foreach ($entries as $name) {
		$normalized = str_replace('\\', '/', $name);

		if (str_starts_with($normalized, 'upload/') || $normalized === 'upload') {
			fail('В корне zip не должно быть upload/: ' . $name);
		}

		if ($normalized === 'hot') {
			fail('В zip попал файл hot');
		}

		foreach (explode('/', $normalized) as $part) {
			if ($part === 'node_modules' || $part === 'src') {
				fail('В zip попало лишнее: ' . $name);
			}
		}

		// Slider, Wall, Popular and Security ship as standalone packages. A copy in the theme would own their module codes again.
		if (preg_match('~^(?:admin|catalog)/(?:controller|model|language/[a-z-]+|view/template)/(?:module/(?:wall|popular|slider)|event/security)\.(?:php|twig)$|^(?:admin|catalog)/view/(?:stylesheet|javascript)/(?:wall|popular|slider)\.(?:css|js)$~', $normalized)) {
			fail('В zip попал файл выделенного модуля: ' . $name . '. Удалите его из ocn_theme_ai_simple.ocmod.');
		}
	}

	foreach ($required as $name) {
		if (!in_array($name, $entries, true)) {
			fail('В zip нет ' . $name);
		}
	}

	$decoded = json_decode(zipRead($zipPath, 'install.json'), true);

	if (!is_array($decoded) || ($decoded['version'] ?? '') !== $version || ($decoded['code'] ?? '') !== 'ocn_theme_ai_simple') {
		fail('install.json архива не содержит код ocn_theme_ai_simple и версию ' . $version);
	}

	$header = zipRead($zipPath, 'catalog/view/template/common/header.twig');
	$footer = zipRead($zipPath, 'catalog/view/template/common/footer.twig');
	$product = zipRead($zipPath, 'catalog/view/template/product/product.twig');

	if (!str_contains($header, 'combine') || !str_contains($header, 'css_combined') || !str_contains($header, 'css_bootstrap') || !str_contains($header, 'css_icons') || !str_contains($header, 'css_theme')) {
		fail('В шапке архива нет развилки отдельных стилей и общего css');
	}

	if (!str_contains($footer, 'combine') || !str_contains($footer, 'js_combined') || !str_contains($header, 'js_bootstrap') || !str_contains($footer, 'js_theme') || !str_contains($footer, 'vite_dev') || !str_contains($footer, 'vite_origin') || !str_contains($footer, '@vite/client')) {
		fail('В подвале архива нет отдельных скриптов и тега Vite');
	}

	if (!str_contains($header, 'for style in styles') || !str_contains($header, 'for script in scripts') || !str_contains($header, 'for link in links')) {
		fail('В шапке архива нет циклов style, script и link');
	}

	if (!str_contains($footer, 'for script in scripts')) {
		fail('В подвале архива нет цикла скриптов');
	}

	if (str_contains($footer, 'live.php')) {
		fail('В подвале архива остался опрос live.php');
	}

	$themeCss = zipRead($zipPath, 'catalog/view/stylesheet/theme.css');

	// Переменные --bs-* тема переопределяет сама. Признак вшитой библиотеки — её баннер.
	if (preg_match('/Bootstrap\s+v\d|Font Awesome (Free|Pro)|@fortawesome/i', $themeCss)) {
		fail('theme.css содержит Bootstrap или Font Awesome');
	}

	$assets = json_decode(zipRead($zipPath, 'assets.json'), true);
	$bootstrap = $assets['bootstrap'] ?? '';

	if (!str_starts_with($bootstrap, '6.') || !str_contains(zipRead($zipPath, 'catalog/view/javascript/theme.js'), 'bootstrap.bundle.min.js?v=' . $bootstrap)) {
		fail('Пересоберите тему с Bootstrap 6 через npm run build:combined.');
	}

	if (!str_contains(zipRead($zipPath, 'catalog/view/stylesheet/bootstrap.min.css'), '--bs-')) {
		fail('В пакете нет стилей Bootstrap');
	}

	if (!str_contains(zipRead($zipPath, 'catalog/view/stylesheet/fontawesome.min.css'), '../webfonts/')) {
		fail('fontawesome.min.css не ссылается на webfonts');
	}

	$forbidden = ['stylesheet.css', '{{ stylesheet }}', 'jquery', 'common.js', 'fontawesome', 'magnific'];

	foreach ($forbidden as $needle) {
		if (stripos($header, $needle) !== false || stripos($footer, $needle) !== false) {
			fail('В шапке или подвале архива осталось: ' . $needle);
		}
	}

	if (str_contains($product, '1111') || str_contains($product, 'magnificPopup')) {
		fail('Карточка товара в архиве содержит тестовую крошку или Magnific Popup');
	}
}

function zipEntries(string $path): array {
	return array_keys(zipCatalog($path));
}

function zipRead(string $path, string $name): string {
	$catalog = zipCatalog($path);

	if (!isset($catalog[$name])) {
		fail('В zip нет ' . $name);
	}

	$entry = $catalog[$name];
	$handle = fopen($path, 'rb');

	if ($handle === false) {
		fail('Не удалось открыть ' . $path);
	}

	fseek($handle, $entry['offset']);
	$header = fread($handle, 30);

	if ($header === false || strlen($header) !== 30) {
		fclose($handle);
		fail('Повреждён локальный заголовок zip: ' . $name);
	}

	$local = unpack('Vsig/vver/vflag/vmethod/vtime/vdate/Vcrc/Vcomp/Vuncomp/vnameLen/vextraLen', $header);

	if ($local['sig'] !== 0x04034b50) {
		fclose($handle);
		fail('Неверная сигнатура локального заголовка: ' . $name);
	}

	fseek($handle, $entry['offset'] + 30 + $local['nameLen'] + $local['extraLen']);
	$payload = fread($handle, $entry['compSize']);
	fclose($handle);

	if ($payload === false || strlen($payload) !== $entry['compSize']) {
		fail('Не удалось прочитать данные zip: ' . $name);
	}

	if ($entry['method'] === 0) {
		$data = $payload;
	} elseif ($entry['method'] === 8) {
		$data = gzinflate($payload);

		if ($data === false) {
			fail('Не удалось распаковать ' . $name);
		}
	} else {
		fail('Неподдерживаемый метод сжатия ' . $entry['method'] . ' у ' . $name);
	}

	if (strlen($data) !== $entry['size']) {
		fail('Размер ' . $name . ' в zip не сходится');
	}

	return $data;
}

function zipCatalog(string $path): array {
	$handle = fopen($path, 'rb');

	if ($handle === false) {
		fail('Не удалось открыть ' . $path);
	}

	$size = filesize($path);

	if ($size === false || $size < 22) {
		fclose($handle);
		fail('Слишком маленький zip: ' . $path);
	}

	$scan = min($size, 22 + 65535);
	fseek($handle, -$scan, SEEK_END);
	$tail = fread($handle, $scan);

	if ($tail === false) {
		fclose($handle);
		fail('Не удалось прочитать конец zip');
	}

	$position = strrpos($tail, "PK\x05\x06");

	if ($position === false) {
		fclose($handle);
		fail('В zip нет EOCD');
	}

	$eocd = unpack('Vsig/vdisk/vcdDisk/vdiskEntries/vtotal/VcdSize/VcdOffset/vcomment', substr($tail, $position, 22));
	fseek($handle, $eocd['cdOffset']);
	$central = fread($handle, $eocd['cdSize']);
	fclose($handle);

	if ($central === false || strlen($central) !== $eocd['cdSize']) {
		fail('Не удалось прочитать central directory');
	}

	$entries = [];
	$offset = 0;

	for ($index = 0; $index < $eocd['total']; $index++) {
		$header = unpack(
			'Vsig/vver/vneed/vflag/vmethod/vtime/vdate/Vcrc/Vcomp/Vuncomp/vnameLen/vextraLen/vcommentLen/vdisk/vinternal/Vexternal/Vlocal',
			substr($central, $offset, 46)
		);

		if ($header === false || $header['sig'] !== 0x02014b50) {
			fail('Повреждён central directory');
		}

		$name = substr($central, $offset + 46, $header['nameLen']);
		$entries[$name] = [
			'method'   => $header['method'],
			'compSize' => $header['comp'],
			'size'     => $header['uncomp'],
			'offset'   => $header['local'],
		];
		$offset += 46 + $header['nameLen'] + $header['extraLen'] + $header['commentLen'];
	}

	return $entries;
}

final class ZipBuilder {
	/** @var list<array{name:string,method:int,crc:int,size:int,compSize:int,data:string,offset:int}> */
	private array $files = [];

	public function addFile(string $name, string $contents): void {
		$name = str_replace('\\', '/', $name);

		if (str_contains($name, '..') || str_starts_with($name, '/')) {
			fail('Некорректное имя в zip: ' . $name);
		}

		$size = strlen($contents);
		$deflated = gzdeflate($contents, 9);

		if ($deflated === false || strlen($deflated) >= $size) {
			$method = 0;
			$stored = $contents;
		} else {
			$method = 8;
			$stored = $deflated;
		}

		$this->files[] = [
			'name'     => $name,
			'method'   => $method,
			'crc'      => crc32($contents),
			'size'     => $size,
			'compSize' => strlen($stored),
			'data'     => $stored,
			'offset'   => 0,
		];
	}

	public function save(string $path): void {
		$directory = dirname($path);

		if (!is_dir($directory) && !mkdir($directory, 0777, true) && !is_dir($directory)) {
			fail('Не удалось создать ' . $directory);
		}

		$now = getdate();
		$dosTime = ($now['hours'] << 11) | ($now['minutes'] << 5) | intdiv($now['seconds'], 2);
		$dosDate = (($now['year'] - 1980) << 9) | ($now['mon'] << 5) | $now['mday'];
		$local = '';
		$central = '';
		$offset = 0;

		foreach ($this->files as $index => $file) {
			$nameLen = strlen($file['name']);
			$header = pack(
				'VvvvvvVVVvv',
				0x04034b50,
				20,
				0,
				$file['method'],
				$dosTime,
				$dosDate,
				$file['crc'],
				$file['compSize'],
				$file['size'],
				$nameLen,
				0
			);
			$this->files[$index]['offset'] = $offset;
			$local .= $header . $file['name'] . $file['data'];
			$offset += strlen($header) + $nameLen + $file['compSize'];
			$central .= pack(
				'VvvvvvvVVVvvvvvVV',
				0x02014b50,
				20,
				20,
				0,
				$file['method'],
				$dosTime,
				$dosDate,
				$file['crc'],
				$file['compSize'],
				$file['size'],
				$nameLen,
				0,
				0,
				0,
				0,
				0100644 << 16,
				$this->files[$index]['offset']
			);
			$central .= $file['name'];
		}

		if ($offset !== strlen($local)) {
			fail('Внутренняя ошибка сборки zip: смещение не сходится');
		}

		$eocd = pack(
			'VvvvvVVv',
			0x06054b50,
			0,
			0,
			count($this->files),
			count($this->files),
			strlen($central),
			$offset,
			0
		);

		if (file_put_contents($path, $local . $central . $eocd) === false) {
			fail('Не удалось записать ' . $path);
		}
	}
}
