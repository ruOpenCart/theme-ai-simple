<?php
namespace Opencart\System\Library\Extension\OcnThemeAiSimple;

final class WarehouseStock {
	// A manual split must reconcile with the product total, even after a sale.
	public static function extract(array &$groups, int $groupId, int $total, bool $showNumbers): array {
		if ($groupId < 1) return [];
		$rows = [];
		foreach ($groups as $key => $group) {
			if ((int)$group['attribute_group_id'] !== $groupId) continue;
			unset($groups[$key]);
			$groups = array_values($groups);
			$sum = 0;
			foreach ($group['attribute'] as $attr) {
				$text = trim($attr['text']);
				$name = trim(html_entity_decode($attr['name'], ENT_QUOTES, 'UTF-8'));
				if ($name === '' || !preg_match('/^(0|[1-9][0-9]{0,9})$/D', $text)) return [];
				$sum += (int)$text;
				$rows[] = ['name'=>$name, 'available'=>(int)$text > 0, 'quantity'=>$showNumbers ? $text : ''];
			}
			return $sum === $total ? $rows : [];
		}
		return [];
	}
}
