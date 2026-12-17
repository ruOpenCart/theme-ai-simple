<?php
namespace Opencart\System\Library\Extension\OcnThemeAiSimple;

use RuntimeException;

final class ProductDocuments {
	private const MAX_BYTES = 10 * 1024 * 1024;

	public static function maxBytes(): int {
		// Allow room for the multipart envelope when post_max_size is the limiting factor.
		return max(0, min(self::MAX_BYTES, self::limit('upload_max_filesize'), self::limit('post_max_size') - 65536));
	}

	private static function limit(string $setting): int {
		$value = trim((string)ini_get($setting));
		if ((int)$value <= 0) return PHP_INT_MAX;
		$factor = match (strtolower(substr($value, -1))) {
			'g' => 1073741824, 'm' => 1048576, 'k' => 1024, default => 1
		};
		return (int)min(PHP_INT_MAX, (int)$value * $factor);
	}

	private static function filename(string $label): string {
		$label = basename(str_replace('\\', '/', html_entity_decode($label, ENT_QUOTES, 'UTF-8')));
		$label = preg_replace('/\.pdf$/iD', '', trim($label));
		$label = preg_replace('/[^\p{L}\p{M}\p{N} ()_.-]+/u', '_', $label) ?? '';
		$label = trim(mb_strcut($label, 0, 160, 'UTF-8'), ' ._');
		if ($label === '' || preg_match('/^(?:con|prn|aux|nul|com\d|lpt\d)(?:\.|$)/i', $label)) $label = 'manual';
		return $label . '.pdf';
	}

	// Only the server stores the random key. No upload name or product label is part of the path.
	private static function path(string $file, bool $create = false): string {
		if (!preg_match('/^[a-f0-9]{32}$/D', $file)) throw new RuntimeException('Invalid document key');
		$base = realpath(DIR_UPLOAD);
		if (!$base || !is_dir($base)) throw new RuntimeException('Upload directory unavailable');
		$dir = $base . DIRECTORY_SEPARATOR . 'ocn_product_documents';
		if ($create && !is_dir($dir) && !@mkdir($dir, 0700) && !is_dir($dir)) {
			throw new RuntimeException('Cannot create document directory');
		}
		if (is_link($dir) || realpath($dir) !== $dir || !is_dir($dir)) throw new RuntimeException('Invalid document directory');
		if ($create) {
			$deny = $dir . DIRECTORY_SEPARATOR . '.htaccess';
			if (is_link($deny) || (!is_file($deny) && !@file_put_contents($deny, "Require all denied\n", LOCK_EX))) {
				throw new RuntimeException('Cannot protect document directory');
			}
		}
		$path = $dir . DIRECTORY_SEPARATOR . $file . '.bin';
		if (is_link($path)) throw new RuntimeException('Invalid document path');
		return $path;
	}

	/** Check the PDF header, final marker and referenced cross-reference table or PDF 1.5+ stream. */
	private static function validate($in, int $size): void {
		$head = fread($in, 8192);
		if (!$head || !preg_match('/\A%PDF-(?:1\.[0-7]|2\.0)[\r\n]/', $head)
			|| !preg_match('/\s[1-9]\d*\s+\d+\s+obj\b/', $head)) {
			throw new RuntimeException('Invalid PDF header');
		}
		if (fseek($in, max(0, $size - 1024)) !== 0 ||
			!preg_match('/\bstartxref\s+(\d{1,10})\s+%%EOF[ \t\r\n]*\z/', (string)fread($in, 1024), $match)) {
			throw new RuntimeException('Invalid PDF ending');
		}
		$offset = (int)$match[1];
		if ($offset < 9 || $offset >= $size || fseek($in, $offset) !== 0) throw new RuntimeException('Invalid PDF offset');
		$index = (string)fread($in, 65536);
		if (preg_match('/\Axref\s+\d+\s+[1-9]\d*\s+\d{10}\s+\d{5}\s+[nf]\b/', $index)) {
			// Large tables can span megabytes. Read the trailer separately.
			if (fseek($in, max($offset, $size - 65536)) !== 0) throw new RuntimeException('Invalid PDF trailer');
			$tail = (string)fread($in, 65536);
			$position = strrpos($tail, 'trailer');
			if ($position === false || !preg_match('/\Atrailer\s*<</', substr($tail, $position))) throw new RuntimeException('Missing PDF trailer');
			$dictionary = substr($tail, $position);
		} else {
			$position = strpos($index, 'stream');
			$dictionary = substr($index, 0, (int)$position);
			if (!preg_match('/\A\d+\s+\d+\s+obj\s*<</', $dictionary) || !preg_match('~/Type\s*/XRef\b~', $dictionary)
				|| !preg_match('~/W\s*\[~', $dictionary)) {
				throw new RuntimeException('Invalid PDF cross-reference stream');
			}
		}
		if (!str_contains($dictionary, '>>') || !preg_match('~/Size\s+[1-9]\d*\b~', $dictionary) ||
			!preg_match('~/(?:Root\s+\d+\s+\d+\s+R\b|Prev\s+[1-9]\d*\b)~', $dictionary)) {
			throw new RuntimeException('Invalid PDF dictionary');
		}
	}

	/** @return array{file: string, name: string} */
	public static function receive(array $formFile): array {
		$tmp = $formFile['tmp_name'] ?? null;
		$name = $formFile['name'] ?? null;
		if (!in_array($formFile['error'] ?? null, [UPLOAD_ERR_OK, '0'], true) || !is_string($tmp) || !is_uploaded_file($tmp)
			|| !is_string($name) || !preg_match('/\.pdf$/iD', $name)) {
			throw new RuntimeException('A PDF upload is required');
		}
		$size = filesize($tmp);
		if (!$size || $size > self::maxBytes()) {
			throw new RuntimeException('Invalid PDF size');
		}
		if (!class_exists(\finfo::class) || (new \finfo(FILEINFO_MIME_TYPE))->file($tmp) !== 'application/pdf') {
			throw new RuntimeException('Invalid PDF type');
		}
		$in = @fopen($tmp, 'rb');
		if (!$in) throw new RuntimeException('Cannot read PDF');
		try {
			self::validate($in, $size);
			$item = ['file' => bin2hex(random_bytes(16)), 'name' => self::filename($name)];
			$path = self::path($item['file'], true);
			$out = @fopen($path, 'xb');
			if (!$out) throw new RuntimeException('Cannot store PDF');
			$complete = false;
			try {
				$complete = rewind($in) && stream_copy_to_stream($in, $out) === $size && fflush($out);
				if (!$complete) throw new RuntimeException('Incomplete PDF upload');
			} finally {
				fclose($out);
				if (!$complete) @unlink($path);
			}
			return $item;
		} finally {
			fclose($in);
		}
	}

	public static function exists(string $file): bool {
		try {
			$path = self::path($file);
			return is_file($path) && is_readable($path);
		} catch (RuntimeException) {
			return false;
		}
	}

	/** The caller must verify that the document belongs to a visible product. */
	public static function serve(string $file, string $label): void {
		header('Cache-Control: private, no-store');
		header('X-Content-Type-Options: nosniff');
		header("Content-Security-Policy: default-src 'none'; sandbox");
		header('Cross-Origin-Resource-Policy: same-origin');
		if (!self::exists($file) || !($in = @fopen(self::path($file), 'rb'))) {
			http_response_code(404);
			return;
		}
		try {
			$name = self::filename($label);
			header('Content-Type: application/pdf');
			header('Content-Disposition: attachment; filename="manual.pdf"; filename*=UTF-8\'\'' . rawurlencode($name));
			header('Content-Length: ' . fstat($in)['size']);
			if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'HEAD') fpassthru($in);
		} finally {
			fclose($in);
		}
	}
}
