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
		foreach ($sources as $pixels => $source) $set[] = $source . ' ' . $pixels . 'w';
		$data['ocn_photo']['srcset'] = implode(', ', $set);
		// Match the square photo inside the object-fit: contain gallery frame.
		$data['ocn_photo']['sizes'] = '(max-width: 991px) clamp(190px, 65vw - 26px, 360px), min(39vw, 500px)';
	}

	// Modules may use their own thumbnail sizes instead of config_image_product_*.
	private static function dimensions(string $url): array {
		if (!preg_match('~/image/cache/[^?#]+-([1-9]\d{0,4})x([1-9]\d{0,4})\.[a-z0-9]+(?:[?#]|$)~i', $url, $match)) return [];
		return ['width' => (int)$match[1], 'height' => (int)$match[2]];
	}
}
