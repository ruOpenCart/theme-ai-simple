<?php
namespace Opencart\Admin\Model\Extension\OcnThemeAiSimple\Theme;

use Opencart\System\Library\Extension\OcnThemeAiSimple\ThemePackage;
use Opencart\System\Library\Extension\OcnThemeAiSimple\ThemeVersion;

require_once DIR_EXTENSION . 'ocn_theme_ai_simple/system/library/theme_package.php';
require_once DIR_EXTENSION . 'ocn_theme_ai_simple/system/library/theme_version.php';

class Update extends \Opencart\System\Engine\Model {
	private const CODE = 'ocn_theme_ai_simple';
	private const XML = 'ocmod/' . self::CODE . '.ocmod.xml';
	private const ARCHIVE = DIR_STORAGE . 'marketplace/' . self::CODE . '.ocmod.zip';
	private const ROOT = DIR_EXTENSION . self::CODE;

	public function canUpdate(): bool {
		try {
			$this->installation();

			return true;
		} catch (\Throwable $e) {
			return false;
		}
	}

	// Only accepts a local release archive whose digest was verified by the controller.
	public function apply(string $zipPath, string $version, bool $downgrade = false, string $expected = ''): void {
		$this->permissions();
		$this->check(stream_is_local($zipPath) && is_file($zipPath) && !is_link($zipPath), 'Invalid release file');
		$this->check(ThemeVersion::valid($version), 'Invalid release version');

		$lock = fopen(DIR_STORAGE . 'marketplace/.' . self::CODE . '.lock', 'c');
		$this->check($lock !== false, 'Cannot open update lock');

		try {
			$this->check(flock($lock, LOCK_EX | LOCK_NB), 'Update already in progress');
			$installed = $this->installation();
			$this->check($expected === '' || $installed['version'] === $expected, 'Installed version changed');
			$direction = ThemeVersion::compare($version, $installed['version']);
			$this->check($downgrade ? $direction < 0 : $direction > 0, 'Unexpected update direction');

			$id = bin2hex(random_bytes(10));
			$work = DIR_EXTENSION . '.' . self::CODE . '-' . $id;
			$pending = self::ARCHIVE . '.' . $id;
			$backup = DIR_STORAGE . 'marketplace/' . self::CODE . '-' . $installed['version'] . '-' . $id . '.backup.zip';
			$this->check(mkdir($work, 0700), 'Cannot create staging directory');

			try {
				$this->check(copy($zipPath, $pending), 'Cannot stage archive');
				$package = $this->stage($pending, $work . '/new', $version);
				$this->replace($installed, $package, $work, $pending, $backup);
			} finally {
				// Never discard a recovery copy if reverting a rename failed.
				if (!is_dir($work . '/old') && !is_dir($work . '/ocmod')) {
					$this->cleanup($work);
				}

				$this->cleanup($pending);
			}
		} finally {
			fclose($lock);
		}
	}

	private function permissions(): void {
		foreach (['marketplace/installer', 'marketplace/modification', 'extension/theme', 'extension/' . self::CODE . '/theme/ai_simple'] as $route) {
			$this->check($this->user->hasPermission('modify', $route), 'Insufficient update permissions');
		}
	}

	private function installation(): array {
		$this->permissions();
		$this->check(class_exists(\ZipArchive::class) && class_exists(\DOMDocument::class), 'ZIP and DOM required');
		$this->check(is_writable(DIR_EXTENSION) && is_writable(dirname(self::ARCHIVE)), 'Directories not writable');
		$this->check(is_file(self::ARCHIVE) && !is_link(self::ARCHIVE), 'Missing installer archive');

		// All four tables are InnoDB in the stock installer. Never offer rollback on MyISAM.
		$tables = [];

		foreach (['extension_install', 'extension_path', 'modification', 'setting'] as $table) {
			$tables[] = "'" . $this->db->escape(DB_PREFIX . $table) . "'";
		}

		$query = $this->db->query("SELECT COUNT(*) AS total FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND ENGINE = 'InnoDB' AND TABLE_NAME IN (" . implode(', ', $tables) . ")");
		$this->check((int)$query->row['total'] === count($tables), 'Transactional tables required');

		$this->load->model('setting/extension');
		$install = $this->model_setting_extension->getInstallByCode(self::CODE);
		$this->check(!empty($install['status']) && ThemeVersion::valid($install['version']), 'No installed release');
		$id = (int)$install['extension_install_id'];

		$this->load->model('setting/modification');
		$mod = $this->model_setting_modification->getModificationByCode(self::CODE);
		$this->check($mod && (int)$mod['extension_install_id'] === $id, 'Unexpected modification owner');

		$paths = array_column($this->model_setting_extension->getPathsByExtensionInstallId($id), 'path');
		$this->check(in_array(self::CODE, $paths, true), 'Missing installer paths');

		foreach ($paths as $path) {
			$this->check($path === self::CODE || str_starts_with($path, self::CODE . '/'), 'Unexpected installer path');
		}

		$this->checkTree(self::ROOT, array_fill_keys($paths, true));
		$meta = json_decode(file_get_contents(self::ROOT . '/install.json'), true);
		$this->check(($meta['code'] ?? '') === self::CODE && ($meta['version'] ?? '') === $install['version'], 'Installed version mismatch');

		return $install + ['mod' => $mod];
	}

	private function checkTree(string $dir, array $owned = []): void {
		$this->check(!is_link($dir) && is_dir($dir) && is_writable($dir), 'Not a writable installation');
		$files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::SELF_FIRST);

		foreach ($files as $file) {
			$this->check(!$file->isLink() && ($file->isDir() || $file->isFile()), 'Linked files are not supported');

			if ($owned) {
				$path = self::CODE . '/' . str_replace('\\', '/', substr($file->getPathname(), strlen($dir) + 1));
				$this->check(isset($owned[$path]), 'Untracked files in installation');
			}
		}
	}

	private function stage(string $archive, string $target, string $version): array {
		$zip = new \ZipArchive();
		$this->check($zip->open($archive, \ZipArchive::RDONLY | \ZipArchive::CHECKCONS) === true, 'Invalid archive');

		try {
			$this->check($zip->numFiles <= 5000, 'Too many files');
			$size = 0;
			$seen = [];
			$paths = [self::CODE => true];

			for ($i = 0; $i < $zip->numFiles; $i++) {
				$entry = $zip->statIndex($i);
				$name = $entry['name'];
				$size += $entry['size'];
				$this->check($size <= 128 * 1024 * 1024 && $entry['size'] <= 32 * 1024 * 1024, 'Release too large');
				$this->check($zip->getExternalAttributesIndex($i, $os, $attrs) && in_array(($attrs >> 16) & 0170000, [0, 0100000], true), 'Invalid ZIP entry type');
				$this->check(!isset($seen[strtolower($name)]) && strlen($name) <= 230 && !preg_match('~\.(?:/|$)~D', $name), 'Duplicate or invalid path');
				$seen[strtolower($name)] = true;
				$this->check(!ThemePackage::extractedFile(strtolower($name)), 'Bundled module in theme archive');
				$this->check($name === self::XML || in_array($name, ['install.json', 'assets.json', 'palettes.json', 'live.php'], true)
					|| preg_match('~^(?:admin|catalog|system/(?:library|config))/(?:[a-zA-Z0-9_-][a-zA-Z0-9_.-]*/)*[a-zA-Z0-9_-][a-zA-Z0-9_.-]*$~D', $name), 'Invalid package path');

				$content = $zip->getFromIndex($i);
				$this->check($content !== false && strlen($content) === $entry['size'] && crc32($content) === $entry['crc'], 'Damaged ZIP entry');

				if ($name === self::XML) {
					$mod = $this->modification($content);
					$this->check($mod['version'] === $version, 'OCMOD version mismatch');
					continue;
				}

				if ($name === 'install.json') {
					$meta = json_decode($content, true, 16, JSON_THROW_ON_ERROR);
					$this->check(($meta['code'] ?? '') === self::CODE && ($meta['version'] ?? '') === $version, 'Wrong release');
					$compatibility = ThemePackage::compatibility($meta, VERSION, PHP_VERSION);
					$this->check($compatibility['status'] === 'tested', 'Incompatible or untested environment');
				}

				$path = self::CODE;
				$parts = explode('/', $name);
				array_pop($parts);

				foreach ($parts as $part) {
					$path .= '/' . $part;
					$paths[$path] = true;
				}

				$paths[self::CODE . '/' . $name] = true;
				$file = $target . '/' . $name;
				$this->check(is_dir(dirname($file)) || mkdir(dirname($file), 0755, true), 'Cannot stage directory');
				$this->check(!file_exists($file) && file_put_contents($file, $content) === $entry['size'], 'Cannot stage file');
			}

			foreach (['admin/controller/theme/ai_simple.php', 'admin/controller/privacy/privacy.php', 'admin/model/theme/update.php', 'system/library/theme_release.php', 'system/library/theme_version.php', 'system/library/theme_package.php', 'catalog/controller/startup/plain.php', 'assets.json', 'palettes.json', 'catalog/view/stylesheet/theme.css', 'catalog/view/javascript/theme.js', 'catalog/view/stylesheet/combined.css', 'catalog/view/javascript/combined.js'] as $required) {
				$this->check(is_file($target . '/' . $required) && filesize($target . '/' . $required) > 0, 'Incomplete package');
			}

			$this->check(isset($meta, $mod), 'Missing package metadata');

			return ['paths' => array_keys($paths), 'meta' => $meta, 'mod' => $mod];
		} finally {
			$zip->close();
		}
	}

	private function modification(string $xml): array {
		$dom = new \DOMDocument();
		$this->check($dom->loadXML($xml, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING) && !$dom->doctype
			&& $dom->documentElement->nodeName === 'modification' && $dom->getElementsByTagName('code')->item(0)?->nodeValue === self::CODE, 'Invalid OCMOD');

		$data = ['xml' => $xml];

		foreach (['name', 'description', 'version', 'author', 'link'] as $key) {
			$data[$key] = strip_tags($dom->getElementsByTagName($key)->item(0)?->nodeValue ?? '');
		}

		return $data;
	}

	private function moveRelease(string $from, string $to): bool {
		// Windows can briefly keep a directory locked after staging or rollback.
		if (PHP_OS_FAMILY === 'Windows') {
			foreach ([20000, 50000, 100000, 200000] as $delay) {
				if (@rename($from, $to)) {
					return true;
				}

				usleep($delay);
			}
		}

		return rename($from, $to);
	}

	private function replace(array $installed, array $package, string $work, string $pending, string $backup): void {
		$refresh = $installed['mod']['status'] && $installed['mod']['xml'] !== $package['mod']['xml'];
		$cache = DIR_EXTENSION . 'ocmod';

		if ($refresh && (is_link($cache) || file_exists($cache))) {
			$this->checkTree($cache);
		}

		// Only rename on the same filesystem. Record the reverse operations as we go.
		$undo = [];
		$move = function (string $from, string $to) use (&$undo): void {
			$this->check($this->moveRelease($from, $to), 'Cannot switch release');
			$undo[$to] = $from;
		};

		$this->db->query('START TRANSACTION');

		try {
			$this->register($installed, $package);
			$move(self::ARCHIVE, $backup);
			$move($pending, self::ARCHIVE);
			$move(self::ROOT, $work . '/old');
			$move($work . '/new', self::ROOT);

			if ($refresh) {
				if (is_dir($cache)) {
					$move($cache, $work . '/ocmod');
				}

				$this->check(mkdir($work . '/generated', 0755), 'Cannot prepare OCMOD directory');
				$move($work . '/generated', $cache);

				if (is_file($work . '/ocmod/index.html')) {
					$this->check(copy($work . '/ocmod/index.html', $cache . '/index.html'), 'Cannot copy OCMOD index');
				}

				$this->refresh();
			}

			$this->db->query('COMMIT');
		} catch (\Throwable $error) {
			$failed = false;

			foreach (array_reverse($undo, true) as $from => $to) {
				try {
					if (!$this->moveRelease($from, $to)) {
						$failed = true;
					}
				} catch (\Throwable $restoreError) {
					$failed = true;
				}
			}

			$this->db->query('ROLLBACK');

			if ($failed) {
				throw new \RuntimeException('Restore failed; recovery files retained', 0, $error);
			}

			throw $error;
		} finally {
			$this->invalidateCodeCache($refresh);
		}

		$this->cleanup($work . '/old');
		$this->cleanup($work . '/ocmod');
	}

	// Renaming a directory does not invalidate cached PHP code at its original paths.
	private function invalidateCodeCache(bool $refresh): void {
		if (!function_exists('opcache_invalidate') || !function_exists('opcache_get_status') || !@opcache_get_status(false)) {
			return;
		}

		clearstatcache(true);
		$roots = $refresh ? [self::ROOT, DIR_EXTENSION . 'ocmod'] : [self::ROOT];
		foreach ($roots as $root) {
			if (!is_dir($root) || is_link($root)) {
				continue;
			}

			try {
				$files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS));
				foreach ($files as $file) {
					if (!$file->isLink() && $file->isFile() && $file->getExtension() === 'php') {
						@opcache_invalidate($file->getPathname(), true);
					}
				}
			} catch (\UnexpectedValueException) {
				$this->log->write('AI Simple: could not enumerate PHP files for OPcache invalidation');
			}
		}
	}

	private function register(array $installed, array $package): void {
		$id = (int)$installed['extension_install_id'];
		$meta = $package['meta'];
		$fields = [];

		foreach (['name', 'description', 'author', 'version', 'link'] as $key) {
			$this->check(isset($meta[$key]) && is_string($meta[$key]), 'Invalid installer metadata');
			$fields[] = "`" . $key . "` = '" . $this->db->escape($meta[$key]) . "'";
		}

		$this->db->query("UPDATE `" . DB_PREFIX . "extension_install` SET " . implode(', ', $fields) . " WHERE `extension_install_id` = " . $id);
		$this->db->query("DELETE FROM `" . DB_PREFIX . "extension_path` WHERE `extension_install_id` = " . $id);

		foreach ($package['paths'] as $path) {
			$this->model_setting_extension->addPath($id, $path);
		}

		// Preserve the existing modification ID and the administrator's enabled/disabled choice.
		$fields = [];

		foreach ($package['mod'] as $key => $value) {
			$fields[] = "`" . $key . "` = '" . $this->db->escape($value) . "'";
		}

		$this->db->query("UPDATE `" . DB_PREFIX . "modification` SET " . implode(', ', $fields) . " WHERE `modification_id` = " . (int)$installed['mod']['modification_id'] . " AND `extension_install_id` = " . $id);
	}

	private function refresh(): void {
		$output = $this->response->getOutput();

		// The native refresh controller does not check every filesystem return value.
		set_error_handler(static function (int $level, string $message): bool {
			if (error_reporting() & $level) {
				throw new \ErrorException($message, 0, $level);
			}

			return false;
		}, E_WARNING);

		try {
			$this->response->setOutput('');
			$this->load->controller('marketplace/modification.refresh');
			$result = json_decode($this->response->getOutput(), true);
			$this->check(!empty($result['success']), 'OCMOD refresh failed');
		} finally {
			restore_error_handler();
			$this->response->setOutput($output);
		}
	}

	private function check(bool $condition, string $message): void {
		if (!$condition) {
			throw new \RuntimeException($message);
		}
	}

	private function cleanup(string $path): void {
		try {
			if (is_link($path) || is_file($path)) {
				unlink($path);
			} elseif (is_dir($path)) {
				$files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($path, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::CHILD_FIRST);

				foreach ($files as $file) {
					if ($file->isLink() || $file->isFile()) {
						unlink($file->getPathname());
					} else {
						rmdir($file->getPathname());
					}
				}

				rmdir($path);
			}
		} catch (\Throwable $error) {
			$this->log->write('AI Simple: could not remove temporary update files');
		}
	}
}
