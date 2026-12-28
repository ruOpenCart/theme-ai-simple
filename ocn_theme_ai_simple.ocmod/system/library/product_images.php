<?php
namespace Opencart\System\Library\Extension\OcnThemeAiSimple;

use Opencart\System\Engine\Registry;

final class ProductImages {
	public static function prepare(string $view, array &$data, Registry $registry): void {
		$config = $registry->get('config');
		$thumb = (string)($data['thumb'] ?? '');
		$data['ocn_photo'] = self::dimensions($thumb);

		if ($view === 'product/thumb') {
			// Keep the first row eager. Related products sit below the product details.
			$index = (int)$config->get('ai_simple_card_index');
			$config->set('ai_simple_card_index', $index + 1);
			$data['thumb'] = self::webp($thumb, $registry);
			$data['ocn_lazy_photo'] = $index >= 4 || ($registry->get('request')->get['route'] ?? '') === 'product/product';
			return;
		}

		foreach ($data['images'] ?? [] as $i => $image) {
			$data['images'][$i]['ocn_photo'] = self::dimensions($image['thumb'] ?? '');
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

	// Only resize derivatives produced by OpenCart. Never open an arbitrary URL.
	public static function webp(string $url, Registry $registry): string {
		if (!function_exists('imagewebp') || (string)$registry->get('config')->get('theme_ai_simple_webp') === '0') return $url;
		$prefix = $registry->get('config')->get('config_url') . 'image/cache/';
		if (!str_starts_with($url, $prefix) || !preg_match('~-\d+x\d+\.(?:jpe?g|png)$~iD', $url)) return $url;
		$config = $registry->get('config');
		if (!$config->get('ai_simple_vary_image')) {
			$registry->get('response')->addHeader('Vary: Accept');
			$config->set('ai_simple_vary_image', true);
		}
		$accept = $registry->get('request')->server['HTTP_ACCEPT'] ?? '';
		if (!preg_match('~(?:^|,)\s*image/webp\s*(?:,|$)~i', $accept)) return $url;

		$relative = rawurldecode(substr($url, strlen($prefix)));
		if (str_contains($relative, '..') || str_contains($relative, "\0") || str_contains($relative, '\\')) return $url;
		$root = realpath(DIR_IMAGE . 'cache');
		$source = realpath(DIR_IMAGE . 'cache/' . $relative);
		if (!$root || !$source || !str_starts_with($source, $root . DIRECTORY_SEPARATOR) || !is_file($source)) return $url;
		$size = filesize($source);
		if ($size < 1500 || $size > 4194304) return $url;
		$key = hash('sha256', 'v1:' . $relative . ':' . filemtime($source) . ':' . $size);
		$folder = 'ocn-webp/' . substr($key, 0, 2) . '/';
		$path = $root . '/' . $folder;
		$file = $path . $key . '.webp';
		$converted = $prefix . $folder . $key . '.webp';
		if (is_file($file)) return $converted;
		if (is_file($file . '.skip')) return $url;

		$info = @getimagesize($source);
		if (!$info || $info[0] * $info[1] > 2000000 || !in_array($info[2], [IMAGETYPE_PNG, IMAGETYPE_JPEG], true)) return $url;
		if (!is_dir($path) && !@mkdir($path, 0755, true) && !is_dir($path)) return $url;
		$image = $info[2] === IMAGETYPE_PNG ? @imagecreatefrompng($source) : @imagecreatefromjpeg($source);
		if (!$image) return $url;
		if (!imageistruecolor($image)) imagepalettetotruecolor($image);
		imagealphablending($image, false);
		imagesavealpha($image, true);
		$tmp = $file . '.' . bin2hex(random_bytes(6)) . '.tmp';
		try {
			if (!@imagewebp($image, $tmp, 82) || !is_file($tmp) || !filesize($tmp)) return $url;
			if (filesize($tmp) >= $size * .95) {
				@touch($file . '.skip');
				return $url;
			}
			return @rename($tmp, $file) ? $converted : $url;
		} finally {
			if (is_file($tmp)) @unlink($tmp);
		}
	}

	// Modules may use their own thumbnail sizes instead of config_image_product_*.
	private static function dimensions(string $url): array {
		if (!preg_match('~/image/cache/[^?#]+-([1-9]\d{0,4})x([1-9]\d{0,4})\.[a-z0-9]+(?:[?#]|$)~i', $url, $match)) return [];
		return ['width' => (int)$match[1], 'height' => (int)$match[2]];
	}
}
