<?php
// Run after packaging. Only temporary copies of the current ZIP are modified.
namespace Opencart\System\Engine;

use Opencart\Admin\Controller\Extension\OcnThemeAiSimple\Theme\AiSimple;
use Opencart\Admin\Model\Extension\OcnThemeAiSimple\Theme\Update;
use PDO;
use ZipArchive;

const CODE = 'ocn_theme_ai_simple';
const SOURCE = __DIR__ . '/../ocn_theme_ai_simple.ocmod/';
const XML = 'ocmod/' . CODE . '.ocmod.xml';

function check(bool $ok, string $message): void {
	if (!$ok) {
		throw new \RuntimeException($message);
	}
}

// Only the OpenCart services called by the update and lifecycle hooks are substituted.
class Model {
	public bool $failRefresh = false;
	public string $output = '';
	public array $startups = [];

	public function __construct(public PDO $sql) {}
	public function __get(string $key): self { return $this; }
	public function hasPermission(string $type, string $route): bool { return $route !== 'extension/other'; }
	public function model(string $route): void {}
	public function escape(string $value): string { return str_replace("'", "''", $value); }
	public function query(string $sql): object {
		if (str_contains($sql, 'information_schema.TABLES')) {
			return (object)['row' => ['total' => 4]];
		}
		if (str_starts_with($sql, 'SELECT `setting_id`')) {
			return (object)['num_rows' => (int)(bool)$this->sql->query($sql)->fetchColumn()];
		}

		$this->sql->exec($sql === 'START TRANSACTION' ? 'BEGIN' : $sql);
		return (object)[];
	}

	public function getInstallByCode(string $code): array {
		return $this->sql->query('SELECT * FROM extension_install')->fetch(PDO::FETCH_ASSOC);
	}

	public function getModificationByCode(string $code): array {
		return $this->sql->query('SELECT * FROM modification')->fetch(PDO::FETCH_ASSOC);
	}

	public function getPathsByExtensionInstallId(int $id): array {
		return $this->sql->query('SELECT path FROM extension_path WHERE extension_install_id = ' . $id)->fetchAll(PDO::FETCH_ASSOC);
	}

	public function addPath(int $id, string $path): void {
		$this->sql->prepare('INSERT INTO extension_path VALUES (?, ?)')->execute([$id, $path]);
	}

	public function controller(string $route): void {
		check($route === 'marketplace/modification.refresh', $route);
		$this->output = $this->failRefresh ? '{}' : '{"success":true}';
	}

	public function getOutput(): string { return $this->output; }
	public function setOutput(string $output): void { $this->output = $output; }
	public function getEventByCode(string $code): array { return ['code' => $code]; }
	public function deleteEventByCode(string $code): void {}
	public function getStartupByCode(string $code): array { return $this->startups[$code] ?? []; }
	public function addStartup(array $data): void {
		check(!isset($this->startups[$data['code']]), 'Duplicate startup');
		$this->startups[$data['code']] = $data;
	}
	public function deleteStartupByCode(string $code): void { unset($this->startups[$code]); }
}

class Controller extends Model {
	public array $history = [];
	public function read(string $kind, int $store): array {
		check($kind === 'ai_simple' && $store === 0, 'Unexpected history scope');
		return $this->settings;
	}
	public function record(string $kind, int $store, array $before): void {
		$this->history[] = [$before['theme_ai_simple_status'], $this->read($kind, $store)['theme_ai_simple_status']];
	}
	public array $get = ['store_id' => 0];
	public array $post = [];
	public array $server = ['REQUEST_METHOD' => 'POST'];
	public array $settings = ['theme_ai_simple_status' => '1', 'theme_ai_simple_combine' => '1'];
	public function language(string $route): void {}
	public function get(string $key): string { return $key; }
	public function addHeader(string $header): void {}
	public function getSetting(string $code, int $store): array { return $this->settings; }
	public function editSetting(string $code, array $settings, int $store): void { $this->settings = $settings; }
	public function getValue(string $key, int $store): string {
		$stmt = $this->sql->prepare('SELECT value FROM setting WHERE key = ? AND store_id = ?');
		$stmt->execute([$key, $store]);
		return $stmt->fetchColumn();
	}
	public function editValue(string $code, string $key, string $value, int $store): void {
		$this->sql->prepare('UPDATE setting SET value = ? WHERE key = ? AND store_id = ?')->execute([$value, $key, $store]);
	}

	public function __get(string $key): Model {
		if (in_array($key, ['model_extension_ocn_theme_ai_simple_extracted', 'model_extension_ocn_theme_ai_simple_restock_setup'], true)) {
			return new class($this->sql) extends Model {
				public function uninstall(): void {}
			};
		}

		return $this;
	}
}

$tmp = sys_get_temp_dir() . '/ai-simple-' . bin2hex(random_bytes(10));
check(mkdir($tmp, 0700), 'Temporary directory unavailable');
define('DIR_EXTENSION', $tmp . '/extension/');
define('DIR_STORAGE', $tmp . '/storage/');
define('DB_PREFIX', '');
define('VERSION', '4.1.0.4');

try {
	$root = DIR_EXTENSION . CODE;
	$archive = DIR_STORAGE . 'marketplace/' . CODE . '.ocmod.zip';
	$next = $tmp . '/next.zip';
	$package = dirname(__DIR__) . '/dist/' . CODE . '.ocmod.zip';
	mkdir(dirname($archive), 0700, true);
	mkdir(DIR_EXTENSION, 0700);
	check(copy($package, $archive) && copy($package, $next), 'Missing ZIP');

	// Only edit disposable copies. Force different OCMOD XML even for a local rebuild.
	foreach ([$archive => '1.0.0-beta.2', $next => '1.0.0-beta.10'] as $path => $version) {
		$zip = new ZipArchive();
		check($zip->open($path) === true, 'Cannot read fixture');
		$meta = json_decode($zip->getFromName('install.json'), true, 16, JSON_THROW_ON_ERROR);
		check(in_array('1.5.0', $meta['ocn_schema']['from'] ?? [], true), 'OCN Updater must accept installed 1.5.0');
		$meta['version'] = $version;
		$zip->addFromString('install.json', json_encode($meta, JSON_THROW_ON_ERROR));
		$zip->addFromString(XML, preg_replace('~<version>[^<]+</version>~', '<version>' . $version . '</version>', $zip->getFromName(XML)));
		check($zip->close(), 'Cannot write fixture');
	}

	mkdir($root . '/system/library', 0700, true);
	foreach (['theme_package.php', 'theme_version.php'] as $file) {
		copy(SOURCE . 'system/library/' . $file, $root . '/system/library/' . $file);
	}
	require SOURCE . 'admin/model/theme/update.php';
	foreach (['theme_package.php', 'theme_version.php'] as $file) {
		unlink($root . '/system/library/' . $file);
	}
	$sql = new PDO('sqlite::memory:');
	$sql->exec("CREATE TABLE extension_install(extension_install_id, status, version, name, description, author, link);
		INSERT INTO extension_install VALUES(7, 1, '1.0.0-beta.2', '', '', '', '');
		CREATE TABLE extension_path(extension_install_id INTEGER, path TEXT UNIQUE);
		CREATE TABLE modification(modification_id, extension_install_id, status, xml, name, description, author, link, version);
		CREATE TABLE setting(setting_id INTEGER PRIMARY KEY, store_id INTEGER, code, key, value);
		INSERT INTO setting(store_id,code,key,value) VALUES(0,'config','config_theme','ai_simple'),(1,'config','config_theme','other'),(2,'config','config_theme','ai_simple'),
			(0,'theme_ai_simple','theme_ai_simple_status','1'),(1,'other_privacy','other_privacy_status','1');
		CREATE TABLE module(module_id, code, setting);
		INSERT INTO module VALUES(4,'wall','{}'),(5,'popular','{}');
		CREATE TABLE layout_module(layout_id, code);
		INSERT INTO layout_module VALUES(1,'wall.4'),(1,'popular.5');");

	$update = new Update($sql);
	$original = (new \ReflectionMethod(Update::class, 'stage'))->invoke($update, $archive, $root, '1.0.0-beta.2');
	$sql->prepare("INSERT INTO modification VALUES(9,7,1,?,'','','','','1.0.0-beta.2')")->execute([$original['mod']['xml']]);
	foreach ($original['paths'] as $path) {
		$update->addPath(7, $path);
	}

	$before = hash_file('sha256', $archive);
	$snapshot = static fn() => array_map(static fn($table) => $sql->query("SELECT * FROM " . $table)->fetchAll(PDO::FETCH_ASSOC), ['setting', 'module', 'layout_module']);
	$settings = $snapshot();
	file_put_contents($root . '/custom.txt', 'user data');
	check(!$update->canUpdate(), 'Untracked file would be discarded');
	unlink($root . '/custom.txt');
	file_put_contents($root . '/obsolete.txt', 'obsolete');
	$update->addPath(7, CODE . '/obsolete.txt');
	check($update->canUpdate(), 'Cannot update a managed installation');

	$sql->exec("UPDATE extension_install SET version = '4.1.6.0'");
	check(!$update->canUpdate(), 'Legacy version treated as a SemVer installation');
	$sql->exec("UPDATE extension_install SET version = '1.0.0-beta.2'");

	$reject = static function (string $path, string $version, string $reason) use ($update, $archive, $before, $settings, $snapshot): void {
		try {
			$update->apply($path, $version);
			throw new \RuntimeException('Accepted invalid update: ' . $reason);
		} catch (\RuntimeException $e) {
			check($e->getMessage() === $reason, $e->getMessage());
		}
		check($before === hash_file('sha256', $archive) && $settings === $snapshot() && $update->canUpdate(), 'Rejected update changed the installation');
	};

	$reject($next, '4.1.6.0', 'Invalid release version');
	$reject($next, '1.0.0-beta.2', 'Unexpected update direction');
	$reject($next, '1.0.0-beta.2+local', 'Unexpected update direction');
	$invalid = $tmp . '/invalid.zip';
	file_put_contents($invalid, 'broken ZIP');
	$reject($invalid, '1.0.0-beta.10', 'Invalid archive');

	foreach ([
		['xml', 'OCMOD version mismatch'],
		['module', 'Bundled module in theme archive'],
		['missing', 'Incomplete package'],
		['php', 'Incompatible or untested environment'],
		['core', 'Incompatible or untested environment'],
		['untested', 'Incompatible or untested environment'],
		['metadata', 'Incompatible or untested environment']
	] as [$case, $reason]) {
		check(copy($next, $invalid), 'Missing fixture');
		$zip = new ZipArchive();
		check($zip->open($invalid) === true, 'Cannot open invalid fixture');
		$meta = json_decode($zip->getFromName('install.json'), true, 16, JSON_THROW_ON_ERROR);
		match ($case) {
			'xml' => $zip->addFromString(XML, str_replace('1.0.0-beta.10', '1.0.0-beta.11', $zip->getFromName(XML))),
			'module' => $zip->addFromString('admin/controller/module/wall.php', '<?php'),
			'missing' => $zip->deleteName('system/library/theme_package.php'),
			'php' => $meta['compatibility']['php_min'] = '99.0',
			'core' => $meta['compatibility'] = ['opencart_min' => '4.1.0.5', 'opencart_tested' => ['4.1.0.5'], 'php_min' => '8.1'],
			'untested' => $meta['compatibility']['opencart_tested'] = ['4.1.0.5'],
			'metadata' => $meta['compatibility'] = []
		};
		$zip->addFromString('install.json', json_encode($meta, JSON_THROW_ON_ERROR));
		check($zip->close(), 'Cannot write invalid fixture');
		$reject($invalid, '1.0.0-beta.10', $reason);
	}

	$update->failRefresh = true;
	try {
		$update->apply($next, '1.0.0-beta.10', false, '1.0.0-beta.2');
		throw new \RuntimeException('Failed refresh accepted');
	} catch (\RuntimeException $e) {
		check($e->getMessage() === 'OCMOD refresh failed', $e->getMessage());
	}
	check($before === hash_file('sha256', $archive) && is_file($root . '/obsolete.txt') && $update->canUpdate(), 'Failed rollback');
	check($settings === $snapshot(), 'Failed update changed store settings');
	$update->failRefresh = false;
	$update->apply($next, '1.0.0-beta.10', false, '1.0.0-beta.2');
	check($update->getInstallByCode(CODE)['version'] === '1.0.0-beta.10' && $update->canUpdate(), 'Installer version or paths');
	check(!file_exists($root . '/obsolete.txt') && hash_file('sha256', $next) === hash_file('sha256', $archive), 'Installer files');
	check($before === hash_file('sha256', glob(dirname($archive) . '/*.backup.zip')[0]), 'Missing original archive');
	check($settings === $snapshot(), 'Update changed settings, modules or layouts');
	$sql->exec('UPDATE modification SET status = 0');
	$update->failRefresh = true; // Refresh must not run for a disabled modification.
	$backup = glob(dirname($archive) . '/*.backup.zip')[0];
	$update->apply($backup, '1.0.0-beta.2', true, '1.0.0-beta.10');
	$update->apply($next, '1.0.0-beta.10', false, '1.0.0-beta.2');
	check(!$update->getModificationByCode(CODE)['status'] && $settings === $snapshot(), 'Disabled OCMOD or store data changed');

	// Load lifecycle helpers from the checkout.
	foreach (['style_settings.php', 'theme_version.php'] as $file) {
		copy(SOURCE . 'system/library/' . $file, $root . '/system/library/' . $file);
	}
	require SOURCE . 'admin/controller/theme/ai_simple.php';
	$theme = new AiSimple($sql);
	$theme->install();
	$theme->install();
	check(count($theme->startups) === 1, 'Startup missing');
	$theme->post = ['theme_default' => '0', 'theme_ai_simple_status' => '0'];
	$theme->save();
	check($theme->getValue('config_theme', 0) === 'basic' && $theme->settings['theme_ai_simple_status'] === '0', 'Disable failed');
	check($theme->settings['theme_ai_simple_combine'] === '1' && $theme->getValue('config_theme', 2) === 'ai_simple', 'Unrelated settings changed');
	$theme->post = ['theme_default' => '1'];
	$theme->save();
	check($theme->settings['theme_ai_simple_status'] === '1' && $settings === $snapshot(), 'Re-enable failed');
	check($theme->history === [['1', '0'], ['0', '1']], 'Theme history missed the original status');
	$theme->uninstall();
	check(!$theme->startups, 'Orphaned startup');
	$settings[0][0]['value'] = $settings[0][2]['value'] = 'basic';
	check($settings === $snapshot(), 'Uninstall failed to restore only affected stores');
	echo "Theme upgrade, rollback and uninstall checks passed.\n";
} finally {
	foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($tmp, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::CHILD_FIRST) as $item) {
		$item->isDir() ? rmdir($item->getPathname()) : unlink($item->getPathname());
	}
	rmdir($tmp);
}
