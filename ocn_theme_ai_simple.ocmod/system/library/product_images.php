<?php
namespace Opencart\System\Library\Extension\OcnThemeAiSimple;

use Opencart\System\Engine\Registry;

final class ProductImages {
	private static array $converted = [];
	public static function prepare(string $view, array &$data, Registry $registry): void {
		$config = $registry->get('config');
		$thumb = (string)($data['thumb'] ?? '');
		$data['ocn_photo'] = self::dimensions($thumb);

		if ($view === 'product/thumb') {
			// Prioritize the first two cards. Related products sit below the product details.
			$index = (int)$config->get('ai_simple_card_index');
			$config->set('ai_simple_card_index', $index + 1);
			$data['thumb'] = self::webp($thumb, $registry);
			$route = $registry->get('request')->get['route'] ?? '';
			$data['ocn_lazy_photo'] = $index >= 2 || $route === 'product/product';
			$data['ocn_priority_photo'] = $index === 0 && in_array($route, ['product/category','product/search','product/manufacturer.info','product/special'], true);
			return;
		}

		foreach ($data['images'] ?? [] as $i => $image) {
			$thumbnail = (string)($image['thumb'] ?? '');
			$data['images'][$i]['ocn_photo'] = self::dimensions($thumbnail);
			$data['images'][$i]['thumb'] = self::webp($thumbnail, $registry);
		}

		// Only mix square renditions of the same local image. Respect custom crops,
		// externally hosted photos and replacement URLs supplied by extensions.
		$product = $config->get('ai_simple_seo_product');
		$photo = $data['ocn_photo'];
		if (!$photo || $photo['width'] !== $photo['height'] || empty($product['image'])
			|| (int)$product['product_id'] !== (int)($data['product_id'] ?? 0)) return;

		$path = html_entity_decode($product['image'], ENT_QUOTES, 'UTF-8');
		$stem = substr($path, 0, (int)strrpos($path, '.'));
		$prefix = $config->get('config_url') . 'image/cache/' . str_replace(' ', '%20', $stem) . '-';
		$extension = pathinfo($path, PATHINFO_EXTENSION);
		$cacheUrl = static fn(int $size): string => $prefix . $size . 'x' . $size . '.' . $extension;
		$width = $photo['width'];
		if (!$stem || $thumb !== $cacheUrl($width) || preg_match('/[\s,]/', $thumb)) return;

		$sources = [$width => $thumb];
		$popup = (string)($data['popup'] ?? '');
		$large = self::dimensions($popup);
		if ($large && $large['width'] === $large['height'] && $large['width'] > $width
			&& $large['width'] <= 1024 && $popup === $cacheUrl($large['width'])) {
			$sources[$large['width']] = $popup;
		}
		// Generate at most one additional cached file, never one per catalogue tile.
		if ($width >= 420 && $registry->has('model_tool_image')) {
			$small = $registry->get('model_tool_image')->resize($product['image'], 320, 320);
			if ($small === $cacheUrl(320)) $sources[320] = $small;
		}
		if (count($sources) < 2) return;
		ksort($sources);
		$set = [];
		foreach ($sources as $pixels => $source) $set[] = self::webp($source, $registry) . ' ' . $pixels . 'w';
		$data['ocn_photo']['srcset'] = implode(', ', $set);
		// Match the square photo inside the object-fit: contain gallery frame.
		$data['ocn_photo']['sizes'] = '(max-width: 991px) clamp(190px, 65vw - 26px, 360px), min(39vw, 500px)';
	}

	// Use explicit Accept entries. A wildcard does not advertise support for a codec.
	public static function formats(string $accept): array {
		$result = [];
		foreach (explode(',', strtolower($accept)) as $range) {
			[$type, $params] = array_pad(explode(';', trim($range), 2), 2, '');
			$type = trim($type);
			if (!in_array($type, ['image/avif','image/webp'], true)) continue;
			$quality = 1.0;
			if (preg_match('/(?:^|;)\s*q\s*=\s*([^;]+)(?:;|$)/', $params, $match)) {
				$value = trim($match[1]);
				$quality = is_numeric($value) && (float)$value <= 1 ? (float)$value : 0.0;
			}
			if ($quality > 0) $result[substr($type, 6)] = $quality;
		}
		// On a tie, prefer AVIF. WebP remains the fallback for capable browsers.
		uksort($result, static fn(string $a, string $b): int => $result[$b] <=> $result[$a] ?: strcmp($a, $b));
		return array_keys($result);
	}

	// Only resize local derivatives produced by OpenCart.
	public static function webp(string $url, Registry $registry): string {
		$config = $registry->get('config');
		if ((string)$config->get('theme_ai_simple_webp') === '0' || (!function_exists('imagewebp') && !function_exists('imageavif'))) return $url;
		$prefix = $config->get('config_url') . 'image/cache/';
		if (!str_starts_with($url, $prefix) || !preg_match('~-\d+x\d+\.(?:jpe?g|png)$~iD', $url)) return $url;
		if (!$config->get('ai_simple_vary_image')) {
			$registry->get('response')->addHeader('Vary: Accept');
			$config->set('ai_simple_vary_image', true);
		}
		$accept = $registry->get('request')->server['HTTP_ACCEPT'] ?? '';
		$formats = array_filter(self::formats($accept), static fn(string $format): bool => function_exists('image' . $format));
		if (!$formats) return $url;
		$key = implode(',', $formats) . ':' . $url;
		return self::$converted[$key] ??= self::convert($url, $prefix, $formats);
	}

	private static function convert(string $url, string $prefix, array $formats): string {
		$relative = rawurldecode(substr($url, strlen($prefix)));
		if (str_contains($relative, '..') || str_contains($relative, "\0") || str_contains($relative, '\\')) return $url;
		$root = realpath(DIR_IMAGE . 'cache');
		$source = realpath(DIR_IMAGE . 'cache/' . $relative);
		if (!$root || !$source || !str_starts_with($source, $root . DIRECTORY_SEPARATOR) || !is_file($source)) return $url;
		$size = filesize($source);
		if ($size < 1500 || $size > 4194304) return $url;
		$key = hash('sha256', 'v1:' . $relative . ':' . filemtime($source) . ':' . $size);
		$image = null;
		foreach ($formats as $format) {
			$folder = 'ocn-' . $format . '/' . substr($key, 0, 2) . '/';
			$path = $root . '/' . $folder;
			$file = $path . $key . '.' . $format;
			$converted = $prefix . $folder . $key . '.' . $format;
			if (is_file($file)) return $converted;
			if (is_file($file . '.skip')) continue;
			if ($image === null) {
				$info = @getimagesize($source);
				if (!$info || $info[0] * $info[1] > 2000000 || !in_array($info[2], [IMAGETYPE_PNG, IMAGETYPE_JPEG], true)) return $url;
				$image = $info[2] === IMAGETYPE_PNG ? @imagecreatefrompng($source) : @imagecreatefromjpeg($source);
				if (!$image) return $url;
				if (!imageistruecolor($image)) imagepalettetotruecolor($image);
				imagealphablending($image, false);
				imagesavealpha($image, true);
			}
			if (!is_dir($path) && !@mkdir($path, 0755, true) && !is_dir($path)) continue;
			$tmp = $file . '.' . bin2hex(random_bytes(6)) . '.tmp';
			try {
				$ok = $format === 'avif' ? @imageavif($image, $tmp, 58, 8) : @imagewebp($image, $tmp, 82);
				if (!$ok || !is_file($tmp) || !filesize($tmp)) continue;
				if (filesize($tmp) >= $size * .95) {
					@touch($file . '.skip');
					continue;
				}
				if (@rename($tmp, $file)) return $converted;
			} finally {
				if (is_file($tmp)) @unlink($tmp);
			}
		}
		return $url;
	}

	// Modules may use their own thumbnail sizes instead of config_image_product_*.
	private static function dimensions(string $url): array {
		if (!preg_match('~/image/cache/[^?#]+-([1-9]\d{0,4})x([1-9]\d{0,4})\.[a-z0-9]+(?:[?#]|$)~i', $url, $match)) return [];
		return ['width' => (int)$match[1], 'height' => (int)$match[2]];
	}
}
