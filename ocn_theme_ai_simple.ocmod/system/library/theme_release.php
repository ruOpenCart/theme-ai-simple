<?php
namespace Opencart\System\Library\Extension\OcnThemeAiSimple;

require_once __DIR__ . '/theme_version.php';

final class ThemeRelease {
	private const FIRST = '1.0.0-beta.1';
	private const REPO = 'ruOpenCart/theme-ai-simple';
	private const ASSET = 'ocn_theme_ai_simple.ocmod.zip';

	public static function catalog(): array {
		try {
			$body = self::request('https://api.github.com/repos/' . self::REPO . '/releases?per_page=100', 4194304);
		} catch (\RuntimeException $error) {
			if (!in_array($error->getCode(), [403, 429], true)) {
				throw $error;
			}

			// Atom is display-only. It lacks the API's asset digest and prerelease flag.
			$xml = self::request('https://github.com/' . self::REPO . '/releases.atom', 4194304);
			return ['limited' => true, 'releases' => self::atom($xml)];
		}

		$list = json_decode($body, true, 32, JSON_THROW_ON_ERROR);
		if (!is_array($list) || !array_is_list($list)) {
			throw new \RuntimeException('Invalid release list');
		}

		return ['limited' => false, 'releases' => self::select($list)];
	}

	public static function atom(string $xml): array {
		$feed = new \SimpleXMLElement($xml, LIBXML_NONET);
		$list = [];
		foreach ($feed->entry as $entry) {
			$tag = rawurldecode(basename((string)$entry->id));
			$list[] = [
				'draft' => false,
				'tag_name' => $tag,
				// A prerelease suffix rules out stable; titles cannot prove stable status.
				'prerelease' => self::preview($tag) ? true : null
			];
		}

		return self::select($list);
	}

	private static function preview(string $version): bool {
		return str_contains(explode('+', $version, 2)[0], '-');
	}

	public static function select(array $releases): array {
		$versions = [];
		foreach ($releases as $release) {
			$tag = $release['tag_name'] ?? '';
			if (($release['draft'] ?? true) !== false || !is_string($tag) || !str_starts_with($tag, 'v') || !ThemeVersion::valid(substr($tag, 1))) {
				continue;
			}

			$version = substr($tag, 1);
			$beta = $release['prerelease'] ?? null;
			$versions[$version] = [
				'version' => $version,
				'url' => 'https://github.com/' . self::REPO . '/releases/tag/' . rawurlencode($tag),
				'beta' => $beta === self::preview($version) ? $beta : null,
				'digest' => ''
			];

			if (!is_array($release['assets'] ?? null)) {
				continue;
			}
			foreach ($release['assets'] as $asset) {
				$digest = $asset['digest'] ?? '';
				if (($asset['name'] ?? '') === self::ASSET && ($asset['state'] ?? '') === 'uploaded' && is_string($digest) && preg_match('/^sha256:([a-f0-9]{64})$/D', $digest, $hash)) {
					$versions[$version]['digest'] = $hash[1];
					break;
				}
			}
		}

		uksort($versions, static fn(string $a, string $b): int => ThemeVersion::compare($b, $a));

		return $versions;
	}

	public static function reason(array $release, string $current, bool $limited, bool $modify, bool $writable): string {
		return match (true) {
			ThemeVersion::compare($release['version'], $current) === 0 => 'current',
			ThemeVersion::compare($release['version'], self::FIRST) < 0 => 'older',
			$limited => 'limited',
			!$release['digest'] || $release['beta'] !== self::preview($release['version']) => 'missing',
			!$modify => 'permissions',
			!$writable => 'installation',
			default => ''
		};
	}

	public static function download(array $release): string {
		$url = 'https://github.com/' . self::REPO . '/releases/download/v' . rawurlencode($release['version']) . '/' . self::ASSET;
		$zip = self::request($url, 33554432, true);

		if (!hash_equals($release['digest'], hash('sha256', $zip))) {
			throw new \RuntimeException('ZIP checksum mismatch');
		}

		$path = tempnam(DIR_DOWNLOAD, 'ocn-');
		if (!$path || file_put_contents($path, $zip) !== strlen($zip)) {
			if ($path) {
				unlink($path);
			}
			throw new \RuntimeException('Cannot stage theme archive');
		}

		return $path;
	}

	private static function request(string $url, int $limit, bool $download = false): string {
		$data = '';
		$ch = curl_init($url);
		curl_setopt_array($ch, [
			CURLOPT_USERAGENT => 'OCN-AI-Simple',
			CURLOPT_CONNECTTIMEOUT => 6,
			CURLOPT_TIMEOUT => $download ? 60 : 15,
			CURLOPT_FOLLOWLOCATION => $download,
			CURLOPT_MAXREDIRS => 3,
			CURLOPT_REDIR_PROTOCOLS => CURLPROTO_HTTPS,
			CURLOPT_WRITEFUNCTION => static function ($ch, string $chunk) use (&$data, $limit): int {
				if (strlen($data) + strlen($chunk) > $limit) {
					return 0;
				}

				$data .= $chunk;
				return strlen($chunk);
			}
		]);

		if (!curl_exec($ch) || curl_getinfo($ch, CURLINFO_HTTP_CODE) !== 200) {
			$status = curl_getinfo($ch, CURLINFO_HTTP_CODE);
			throw new \RuntimeException('GitHub HTTP ' . $status . ', curl ' . curl_errno($ch), $status);
		}

		return $data;
	}
}
