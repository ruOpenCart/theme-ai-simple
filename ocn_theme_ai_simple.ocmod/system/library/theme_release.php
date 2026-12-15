<?php
namespace Opencart\System\Library\Extension\OcnThemeAiSimple;

final class ThemeRelease {
	private const REPO = 'ruOpenCart/ocn_theme_ai_simple';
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
			$feed = new \SimpleXMLElement($xml, LIBXML_NONET);
			$list = [];
			foreach ($feed->entry as $entry) {
				$tag = basename((string)$entry->id);
				$title = trim((string)$entry->title);
				$name = '[OCN] AI Simple ' . substr($tag, 1);
				$list[] = [
					'draft' => false,
					'tag_name' => $tag,
					'prerelease' => preg_match('/\bBeta$/i', $title) ? true : ($title === $name ? false : null)
				];
			}

			return ['limited' => true, 'releases' => self::select($list)];
		}

		$list = json_decode($body, true, 32, JSON_THROW_ON_ERROR);
		if (!is_array($list) || !array_is_list($list)) {
			throw new \RuntimeException('Invalid release list');
		}

		return ['limited' => false, 'releases' => self::select($list)];
	}

	public static function select(array $releases): array {
		$versions = [];
		foreach ($releases as $release) {
			if (($release['draft'] ?? true) !== false || !preg_match('/^v(4\.1\.\d+\.\d+)$/D', $release['tag_name'] ?? '', $match)) {
				continue;
			}

			$version = $match[1];
			$beta = $release['prerelease'] ?? null;
			$versions[$version] = [
				'version' => $version,
				'url' => 'https://github.com/' . self::REPO . '/releases/tag/' . $match[0],
				'beta' => is_bool($beta) ? $beta : null,
				'digest' => ''
			];

			foreach ($release['assets'] ?? [] as $asset) {
				if (($asset['name'] ?? '') === self::ASSET && ($asset['state'] ?? '') === 'uploaded' && preg_match('/^sha256:([a-f0-9]{64})$/D', $asset['digest'] ?? '', $hash)) {
					$versions[$version]['digest'] = $hash[1];
					break;
				}
			}
		}

		uksort($versions, static fn(string $a, string $b): int => version_compare($b, $a));

		return $versions;
	}

	public static function reason(array $release, string $current, bool $limited, bool $modify, bool $writable): string {
		return match (true) {
			version_compare($release['version'], $current, '==') => 'current',
			// Earlier packages omit modules registered by this theme.
			version_compare($release['version'], '4.1.1.0', '<') => 'older',
			$limited => 'limited',
			!$release['digest'] || $release['beta'] === null => 'missing',
			!$modify => 'permissions',
			!$writable => 'installation',
			default => ''
		};
	}

	public static function download(array $release): string {
		$url = 'https://github.com/' . self::REPO . '/releases/download/v' . $release['version'] . '/' . self::ASSET;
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
