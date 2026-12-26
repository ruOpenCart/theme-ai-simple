<?php
namespace Opencart\System\Library\Extension\OcnThemeAiSimple;

final class VariantMarkup {
	// Only the current page has a verified image, price, tax and stock.
	// Link to the other pages without copying this product's Offer to them.
	public static function build(string $groupId, array $items, array $products, int $current, int $language): array {
		$fields = ['productID' => (string)$current, 'inProductGroupWithID' => $groupId];
		$names = $axes = $links = [];
		foreach ($items as $id => $item) {
			$color = $item['color'][$language] ?? reset($item['color']);
			$values = array_filter(['color' => $color, 'size' => $item['size']], 'strlen');
			foreach ($values as $axis => $label) {
				$axes[$axis][mb_strtolower($label, 'UTF-8')] = true;
				if ($id === $current) $fields[$axis] = $label;
			}

			// The series name is private. Only use a common storefront title,
			// optionally followed by exact colour and size labels.
			$title = trim(strip_tags(html_entity_decode($products[$id]['name'], ENT_QUOTES | ENT_HTML5, 'UTF-8')));
			$labels = array_map(fn($value) => preg_quote($value, '~'), $values);
			if ($labels) {
				$title = preg_replace('~(?:[\s,–—-]+(?:' . implode('|', $labels) . ')){1,2}$~iu', '', $title);
			}
			$names[trim($title)] = true;
			if ($id !== $current && $item['available']) {
				$url = html_entity_decode($item['href'], ENT_QUOTES | ENT_HTML5, 'UTF-8');
				$links[$url] = ['@type' => 'Product', 'url' => $url];
			}
		}

		if (count($names) !== 1 || isset($names[''])) return $fields;
		$varies = [];
		foreach ($axes as $axis => $values) {
			if (count($values) > 1) $varies[] = 'https://schema.org/' . $axis;
		}
		if (!$varies) return $fields;
		$group = [
			'@type' => 'ProductGroup', 'name' => (string)array_key_first($names),
			'productGroupID' => $groupId, 'variesBy' => $varies
		];
		if ($links) $group['hasVariant'] = array_values($links);
		$fields['isVariantOf'] = $group;
		return $fields;
	}
}
