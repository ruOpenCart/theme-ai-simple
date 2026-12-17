<?php
namespace Opencart\System\Library\Extension\OcnThemeAiSimple;

final class LinkedVariants {
	private static function label(mixed $value, int $limit = 50): string {
		if (!is_string($value)) throw new \InvalidArgumentException('invalid');
		$value = trim($value);
		if (mb_strlen($value, 'UTF-8') > $limit || preg_match('/[<>\x00-\x1f]/', $value)) {
			throw new \InvalidArgumentException('invalid');
		}
		return $value;
	}

	// The same product must always lead back to the same series.
	public static function normalize(mixed $groups, array &$invalid = []): array {
		$result = $used = [];
		try {
			if (!is_array($groups)) throw new \InvalidArgumentException('invalid');
			foreach ($groups as $group) {
				$name = self::label($group['name'] ?? '', 80);
				if ($name === '' || !is_array($group['items'] ?? null) || count($group['items']) < 2) {
					throw new \InvalidArgumentException('invalid');
				}
				$items = $colors = $pairs = $labels = [];
				$axes = null;
				foreach ($group['items'] as $row) {
					$value = $row['product_id'] ?? null;
					if (!is_int($value) && !is_string($value)) throw new \InvalidArgumentException('invalid');
					$id = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
					if (!$id || !is_array($row['color'] ?? [])) throw new \InvalidArgumentException('invalid');
					$size = self::label($row['size'] ?? '');
					$color = [];
					foreach ($row['color'] ?? [] as $language => $text) {
						if (!is_int($language) || $language < 1) throw new \InvalidArgumentException('invalid');
						$text = self::label($text);
						if ($text !== '') $color[$language] = $text;
					}
					$axes ??= [(bool)$color, $size !== ''];
					if ((!$color && $size === '') || $axes !== [(bool)$color, $size !== '']) {
						throw new \InvalidArgumentException('invalid');
					}
					$hex = $color ? strtolower(self::label($row['hex'] ?? '')) : '';
					if ($color && !preg_match('/^#[a-f0-9]{6}$/D', $hex)) throw new \InvalidArgumentException('invalid');
					$key = mb_strtolower($size, 'UTF-8');
					if (isset($used[$id]) || isset($pairs[$hex][$key])) throw new \InvalidArgumentException('duplicate');
					$used[$id] = $pairs[$hex][$key] = true;
					foreach ($color as $language => $text) {
						$label = mb_strtolower($text, 'UTF-8');
						if (($labels[$language][$label] ?? $hex) !== $hex || ($colors[$hex][$language] ?? $text) !== $text) {
							throw new \InvalidArgumentException('invalid');
						}
						$labels[$language][$label] = $hex;
						$colors[$hex][$language] = $text;
					}
					$items[] = ['product_id' => $id, 'hex' => $hex, 'size' => $size];
				}
				foreach ($items as $i => $item) $items[$i]['color'] = $colors[$item['hex']] ?? [];
				$result[] = ['name' => $name, 'items' => $items];
			}
		} catch (\InvalidArgumentException $e) {
			$invalid['variants'] = $e->getMessage();
			return [];
		}
		return $result;
	}

	// Only rows already checked against this storefront are passed to the selector.
	public static function choices(array $items, int $current, int $language): array {
		if (count($items) < 2 || !isset($items[$current])) return [];
		$active = $items[$current];
		$byColor = $sizes = [];
		foreach ($items as $id => $item) {
			$size = mb_strtolower($item['size'], 'UTF-8');
			$byColor[$item['hex']][$size] = $id;
			$sizes[$size] ??= $item['size'];
		}
		$result = ['colors' => [], 'sizes' => []];
		$selectedSize = mb_strtolower($active['size'], 'UTF-8');
		if ($active['hex'] !== '') {
			foreach ($byColor as $hex => $options) {
				$selected = $hex === $active['hex'];
				$id = $options[$selectedSize] ?? reset($options);
				if (!$selected && (!isset($options[$selectedSize]) || !$items[$id]['available'])) {
					foreach ($options as $other) {
						if ($items[$other]['available']) {
							$id = $other;
							break;
						}
					}
				}
				$item = $items[$id];
				$color = $item['color'];
				$result['colors'][] = [
					'id' => $id, 'selected' => $selected, 'hex' => $hex,
					'label' => $color[$language] ?? reset($color),
					'available' => $item['available'], 'image' => $item['image'], 'href' => $item['href'],
					'fallback' => $item['available'] && $id !== ($options[$selectedSize] ?? 0) ? $item['size'] : ''
				];
			}
		}
		if ($active['size'] !== '') {
			foreach ($sizes as $key => $label) {
				$id = $byColor[$active['hex']][$key] ?? 0;
				$result['sizes'][] = [
					'id' => $id, 'label' => $label, 'selected' => $id === $current,
					'available' => $items[$id]['available'] ?? false, 'href' => $items[$id]['href'] ?? ''
				];
			}
		}
		return $result;
	}
}
