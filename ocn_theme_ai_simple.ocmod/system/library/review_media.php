<?php
namespace Opencart\System\Library\Extension\OcnThemeAiSimple;

use RuntimeException;

final class ReviewMedia {
	private const MIB = 1048576;
	private const TYPES = [
		'image/jpeg' => 'image', 'image/png' => 'image', 'image/webp' => 'image',
		'video/mp4' => 'video', 'video/webm' => 'video'
	];

	private static function iniBytes(string $name): int {
		$value = trim((string)ini_get($name));
		if ((int)$value <= 0) return PHP_INT_MAX;
		$factor = match (strtolower(substr($value, -1))) {
			'g' => 1073741824, 'm' => self::MIB, 'k' => 1024, default => 1
		};
		return (int)min(PHP_INT_MAX, (int)$value * $factor);
	}

	public static function limits(): array {
		// Reserve space for the form fields and the multipart envelope.
		$total = max(0, min(24 * self::MIB, self::iniBytes('post_max_size') - 65536));
		if (!ini_get('file_uploads') || (int)ini_get('max_file_uploads') < 1) $total = 0;
		$single = min($total, self::iniBytes('upload_max_filesize'));
		return ['total' => $total, 'video' => min(20 * self::MIB, $single), 'image' => min(5 * self::MIB, $single)];
	}

	private static function directory(bool $create = false): string {
		$base = realpath(DIR_UPLOAD);
		if (!$base || !is_dir($base)) throw new RuntimeException('Upload directory missing');
		$dir = $base . DIRECTORY_SEPARATOR . 'ocn_review_media';
		if ($create && !is_dir($dir)) {
			if (!@mkdir($dir, 0700) && !is_dir($dir)) throw new RuntimeException('Cannot create media directory');
		}
		if (is_link($dir) || !is_dir($dir) || realpath($dir) !== $dir) throw new RuntimeException('Invalid media directory');
		if ($create && !file_exists($dir . '/.htaccess')) {
			if (!@file_put_contents($dir . '/.htaccess', "Require all denied\n", LOCK_EX)) throw new RuntimeException('Cannot protect media directory');
		}
		return $dir . DIRECTORY_SEPARATOR;
	}

	private static function path(array $item): ?string {
		foreach (['key', 'id'] as $key) {
			if (!is_string($item[$key] ?? null) || !preg_match('/^[a-f0-9]{32}$/D', $item[$key])) return null;
		}
		try {
			$path = self::directory() . $item['key'] . '.bin';
			return !is_link($path) && is_file($path) ? $path : null;
		} catch (RuntimeException) {
			return null;
		}
	}

	public static function remove(array $items): void {
		foreach ($items as $item) {
			if (is_array($item) && ($path = self::path($item))) @unlink($path);
		}
	}

	/** The caller supplies retained metadata from storage, never from the request. */
	public static function receive(array $files, array $kept): array {
		$limits = self::limits();
		$size = 0;
		foreach ($kept as $item) {
			$bytes = (int)($item['size'] ?? 0);
			if ($bytes <= 0 || $bytes > 20 * self::MIB) throw new RuntimeException('Invalid media size');
			$size += $bytes;
		}
		if (count($kept) > 4 || $size > 24 * self::MIB) throw new RuntimeException('Media limit exceeded');
		if (!$files) return [];
		if (!is_array($files['error'] ?? null)) throw new RuntimeException('Invalid upload');
		$new = [];
		$original = $size;
		try {
			foreach ($files['error'] as $index => $error) {
				if (in_array($error, [UPLOAD_ERR_NO_FILE, '4'], true)) continue;
				$tmp = $files['tmp_name'][$index] ?? null;
				if (!in_array($error, [UPLOAD_ERR_OK, '0'], true) || !is_string($tmp) || !is_uploaded_file($tmp)) {
					throw new RuntimeException('Upload failed');
				}
				$bytes = filesize($tmp);
				$original += $bytes;
				if (!$bytes || count($new) + count($kept) >= 4 || $original > $limits['total']) {
					throw new RuntimeException('Media limit exceeded');
				}
				$mime = (new \finfo(FILEINFO_MIME_TYPE))->file($tmp);
				$type = self::TYPES[$mime] ?? null;
				if (!$type || $bytes > $limits[$type]) throw new RuntimeException('Unsupported media');
				// The public ID cannot be used to guess the storage filename.
				$item = ['id' => bin2hex(random_bytes(16)), 'key' => bin2hex(random_bytes(16)), 'type' => $type, 'mime' => $mime];
				$path = self::directory(true) . $item['key'] . '.bin';
				$out = @fopen($path, 'xb');
				if (!$out) throw new RuntimeException('Cannot store media');
				$new[$index] = $item;
				try {
					if ($type === 'image') {
						self::image($tmp, $mime, $out);
					} else {
						self::video($tmp, $mime, $bytes, $out);
					}
					if (!fflush($out)) throw new RuntimeException('Write failed');
					$stored = fstat($out)['size'];
				} finally {
					fclose($out);
				}
				$size += $stored;
				if (!$stored || $stored > $limits[$type] || $size > $limits['total']) throw new RuntimeException('Media limit exceeded');
				$new[$index]['size'] = $stored;
			}
		} catch (\Throwable $error) {
			self::remove($new);
			throw new RuntimeException('Invalid review media', 0, $error);
		}
		return array_values($new);
	}

	private static function image(string $tmp, string $mime, $out): void {
		$info = @getimagesize($tmp);
		if (!$info || $info['mime'] !== $mime || !$info[0] || !$info[1] || max($info[0], $info[1]) > 16384) {
			throw new RuntimeException('Invalid image');
		}
		$pixels = $info[0] * $info[1];
		if ($pixels > 16000000 || memory_get_usage(true) + $pixels * 8 + 8 * self::MIB > self::iniBytes('memory_limit')) {
			throw new RuntimeException('Image too large');
		}
		$image = match ($mime) {
			'image/jpeg' => @imagecreatefromjpeg($tmp),
			'image/png' => @imagecreatefrompng($tmp),
			'image/webp' => @imagecreatefromwebp($tmp)
		};
		if (!$image) throw new RuntimeException('Image decoding failed');
		imagesavealpha($image, true);
		$ok = match ($mime) {
			'image/jpeg' => @imagejpeg($image, $out, 88),
			'image/png' => @imagepng($image, $out, 6),
			'image/webp' => @imagewebp($image, $out, 86)
		};
		if (!$ok) throw new RuntimeException('Image encoding failed');
	}

	private static function video(string $tmp, string $mime, int $bytes, $out): void {
		if (memory_get_usage(true) + $bytes + 4 * self::MIB > self::iniBytes('memory_limit')) throw new RuntimeException('Video too large');
		$data = file_get_contents($tmp);
		if (!$data || strlen($data) !== $bytes) throw new RuntimeException('Invalid video');
		$valid = $mime === 'video/mp4' ? self::mp4($data) : self::webm($data);
		if (!$valid || fwrite($out, $data) !== $bytes) throw new RuntimeException('Invalid video');
	}

	// Walk bounded container elements, skipping payloads without scanning compressed frames for magic strings.
	private static function elements(string $data, int $pos, int $end, bool $webm = false): \Generator {
		$count = 0;
		while ($pos < $end) {
			if (++$count > 8192) throw new RuntimeException('Too many elements');
			if ($webm) {
				$name = self::vint($data, $pos, $end, true);
				$size = self::vint($data, $pos, $end, false);
				if ($size === -1 && in_array($name, [0x18538067, 0x1f43b675], true)) $size = $end - $pos;
			} else {
				if ($end - $pos < 8) throw new RuntimeException('Incomplete box');
				$size = unpack('N', $data, $pos)[1];
				$name = substr($data, $pos + 4, 4);
				$pos += 8;
				if ($size === 1) {
					if ($end - $pos < 8 || unpack('N', $data, $pos)[1]) throw new RuntimeException('Invalid box length');
					$size = unpack('N', $data, $pos + 4)[1] - 16;
					$pos += 8;
				} else {
					$size = $size ? $size - 8 : $end - $pos;
				}
			}
			if ($size < 0 || $size > $end - $pos) throw new RuntimeException('Invalid element length');
			yield [$name, $pos, $pos + $size];
			$pos += $size;
		}
	}

	private static function mp4(string $data): bool {
		if (substr($data, 4, 4) !== 'ftyp') return false;
		$brand = $payload = $video = false;
		foreach (self::elements($data, 0, strlen($data)) as [$type, $from, $to]) {
			if ($type === 'ftyp' && $to - $from >= 8 && substr($data, $from, 4) !== 'qt  ') $brand = true;
			if ($type === 'mdat' && $to > $from) $payload = true;
			if ($type !== 'moov') continue;
			foreach (self::elements($data, $from, $to) as [$box, $a, $b]) {
				if ($box !== 'trak') continue;
				foreach (self::elements($data, $a, $b) as [$track, $start, $end]) {
					if ($track !== 'mdia') continue;
					$handler = $samples = false;
					foreach (self::elements($data, $start, $end) as [$field, $i, $j]) {
						if ($field === 'hdlr' && $j - $i >= 24 && substr($data, $i + 8, 4) === 'vide') $handler = true;
						if ($field === 'minf' && self::hasVideoSamples($data, $i, $j)) $samples = true;
					}
					if ($handler && $samples) $video = true;
				}
			}
		}
		return $brand && $payload && $video;
	}

	private static function hasVideoSamples(string $data, int $start, int $end): bool {
		foreach (self::elements($data, $start, $end) as [$type, $a, $b]) {
			if ($type !== 'stbl') continue;
			foreach (self::elements($data, $a, $b) as [$table, $i, $j]) {
				// stsd contains a version/flags word, an entry count, then codec descriptions.
				if ($table !== 'stsd' || $j - $i < 8 || !unpack('N', $data, $i + 4)[1]) continue;
				foreach (self::elements($data, $i + 8, $j) as [$codec, $from, $to]) {
					if ($to - $from < 78 || !in_array($codec, ['avc1', 'avc3', 'hvc1', 'hev1', 'av01', 'vp09', 'mp4v'], true)) continue;
					$size = unpack('nwidth/nheight', $data, $from + 24);
					if ($size['width'] && $size['height']) return true;
				}
			}
		}
		return false;
	}

	// EBML uses variable-length integers. Segment and Cluster can have an unknown length.
	private static function vint(string $data, int &$pos, int $end, bool $id): int {
		if ($pos >= $end) throw new RuntimeException('Incomplete EBML header');
		$value = ord($data[$pos++]);
		$mask = 128;
		$length = 1;
		while ($mask && !($value & $mask)) {
			$mask >>= 1;
			$length++;
		}
		if (!$mask || ($id && $length > 4) || $length - 1 > $end - $pos) throw new RuntimeException('Invalid EBML value');
		if (!$id) $value ^= $mask;
		for ($i = 1; $i < $length; $i++) $value = ($value << 8) | ord($data[$pos++]);
		return !$id && $value === (1 << (7 * $length)) - 1 ? -1 : $value;
	}

	private static function webm(string $data): bool {
		$header = $payload = $video = false;
		foreach (self::elements($data, 0, strlen($data), true) as [$type, $from, $to]) {
			if ($type === 0x1a45dfa3) {
				foreach (self::elements($data, $from, $to, true) as [$field, $a, $b]) {
					if ($field === 0x4282 && $b - $a === 4 && substr($data, $a, 4) === 'webm') $header = true;
				}
			}
			if ($type !== 0x18538067 || !$header) continue;
			foreach (self::elements($data, $from, $to, true) as [$box, $a, $b]) {
				if ($box === 0x1f43b675) {
					foreach (self::elements($data, $a, $b, true) as [$block, $i, $j]) {
						if (($block === 0xa3 || $block === 0xa0) && $j - $i > 4) {
							$payload = true;
							break;
						}
					}
				}
				if ($box !== 0x1654ae6b) continue;
				foreach (self::elements($data, $a, $b, true) as [$track, $start, $end]) {
					if ($track !== 0xae) continue;
					$picture = $codec = false;
					foreach (self::elements($data, $start, $end, true) as [$field, $i, $j]) {
						if ($field === 0x83 && $j - $i === 1 && ord($data[$i]) === 1) $picture = true;
						if ($field === 0x86 && $j - $i === 5 && in_array(substr($data, $i, 5), ['V_VP8', 'V_VP9', 'V_AV1'], true)) $codec = true;
					}
					if ($picture && $codec) $video = true;
				}
			}
		}
		return $header && $payload && $video;
	}

	/** Authorization must be checked by the controller before calling this method. */
	public static function serve(array $item): void {
		header('Cache-Control: private, no-store');
		header('X-Content-Type-Options: nosniff');
		header('Content-Security-Policy: default-src \'none\'; sandbox');
		header('Cross-Origin-Resource-Policy: same-origin');
		$path = self::path($item);
		$mime = $item['mime'] ?? '';
		if (!$path || !is_string($mime) || !isset(self::TYPES[$mime]) || self::TYPES[$mime] !== ($item['type'] ?? null) || !($file = @fopen($path, 'rb'))) {
			http_response_code(404);
			return;
		}
		try {
			$size = fstat($file)['size'];
			if (!$size || $size !== (int)($item['size'] ?? 0)) {
				http_response_code(404);
				return;
			}
			$start = 0;
			$end = $size - 1;
			if ($item['type'] === 'video') {
				header('Accept-Ranges: bytes');
				if (isset($_SERVER['HTTP_RANGE'])) {
					$range = trim($_SERVER['HTTP_RANGE']);
					if (!preg_match('/^bytes=(\d*)-(\d*)$/iD', $range, $parts) || ($parts[1] === '' && $parts[2] === '')) {
						$start = $size;
					} elseif ($parts[1] === '') {
						$start = max(0, $size - (int)$parts[2]);
					} else {
						$start = (int)$parts[1];
						if ($parts[2] !== '') $end = min($end, (int)$parts[2]);
					}
					if ($start > $end) {
						http_response_code(416);
						header('Content-Range: bytes */' . $size);
						return;
					}
					http_response_code(206);
					header("Content-Range: bytes $start-$end/$size");
				}
			}
			$length = $end - $start + 1;
			header('Content-Type: ' . $mime);
			header('Content-Length: ' . $length);
			if (($_SERVER['REQUEST_METHOD'] ?? '') === 'HEAD') return;
			if (fseek($file, $start) !== 0) return;
			while ($length > 0 && !connection_aborted()) {
				$chunk = fread($file, min($length, 65536));
				if ($chunk === false || $chunk === '') break;
				echo $chunk;
				$length -= strlen($chunk);
			}
		} finally {
			fclose($file);
		}
	}
}
