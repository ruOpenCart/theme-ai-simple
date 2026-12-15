<?php
/**
 * Связывает файлы пакета ocn_wall.ocmod жёсткими ссылками с
 * upload/extension/ocn_wall — живой копией для контейнера.
 *
 * php ocn/theme/ocn_wall/link.php
 */

$scriptDir = realpath(__DIR__);

if ($scriptDir === false) {
	fwrite(STDERR, "Не удалось определить каталог скрипта.\n");
	exit(1);
}

$packageRoot = $scriptDir . DIRECTORY_SEPARATOR . "ocn_wall.ocmod";
$targetRoot =
	$scriptDir .
	DIRECTORY_SEPARATOR .
	".." .
	DIRECTORY_SEPARATOR .
	".." .
	DIRECTORY_SEPARATOR .
	".." .
	DIRECTORY_SEPARATOR .
	"upload" .
	DIRECTORY_SEPARATOR .
	"extension" .
	DIRECTORY_SEPARATOR .
	"ocn_wall";

if (!is_dir($packageRoot)) {
	fwrite(STDERR, "Нет каталога пакета ocn_wall.ocmod\n");
	exit(1);
}

$linked = 0;
$iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($packageRoot, FilesystemIterator::SKIP_DOTS));

foreach ($iterator as $item) {
	if (!$item->isFile()) {
		continue;
	}

	$relative = substr(
		str_replace("\\", "/", $item->getPathname()),
		strlen(str_replace("\\", "/", rtrim($packageRoot, "/\\"))) + 1,
	);
	$target = $targetRoot . DIRECTORY_SEPARATOR . str_replace("/", DIRECTORY_SEPARATOR, $relative);
	$directory = dirname($target);

	if (!is_dir($directory) && !mkdir($directory, 0777, true) && !is_dir($directory)) {
		fwrite(STDERR, "Не удалось создать каталог {$directory}\n");
		exit(1);
	}

	if (is_file($target)) {
		unlink($target);
	}

	if (!link($item->getPathname(), $target)) {
		fwrite(STDERR, "Не удалось связать {$relative}\n");
		exit(1);
	}

	$linked++;
}

fwrite(STDOUT, "Связей: {$linked}\n");
fwrite(STDOUT, "Копия: " . realpath($targetRoot) . PHP_EOL);
