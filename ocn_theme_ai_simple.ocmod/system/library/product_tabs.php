<?php
namespace Opencart\System\Library\Extension\OcnThemeAiSimple;

require_once __DIR__ . '/product_documents.php';

final class ProductTabs {
	public const SCOPES = ['all', 'product', 'category', 'manufacturer'];

	// Empty is an explicit deletion. Only an absent setting uses the old slots.
	public static function read(mixed $saved, array $product): array {
		if (is_array($saved)) return $saved;
		$tabs = [];
		foreach (['custom1', 'custom2', 'custom3'] as $id) {
			$tab = $product['tabs'][$id] ?? [];
			$translations = [];
			foreach ($tab['description'] ?? [] as $language => $row) {
				if ($row['title'] === '' && $row['text'] === '') continue;
				$translations[$language] = [
					'title' => html_entity_decode($row['title'], ENT_QUOTES, 'UTF-8'),
					'text' => html_entity_decode($row['text'], ENT_QUOTES, 'UTF-8'),
					'documents' => []
				];
			}
			if (!$translations && empty($tab['status'])) continue;
			$tabs[] = [
				'id' => $id, 'status' => (int)$tab['status'], 'sort_order' => (int)$tab['sort_order'],
				'scope' => 'all', 'ids' => [], 'description' => $translations
			];
		}
		return $tabs;
	}

	private static function plain(mixed $text, int $limit): string {
		if (!is_string($text) || mb_strlen($text, 'UTF-8') > $limit || strip_tags($text) !== $text || str_contains($text, "\0")) {
			throw new \InvalidArgumentException('error_product_tabs');
		}
		return trim($text);
	}

	private static function documents(mixed $input): array {
		if (!is_array($input) || !array_is_list($input)) throw new \InvalidArgumentException('error_product_document');
		$documents = [];
		foreach ($input as $item) {
			$label = self::plain($item['label'] ?? '', 120);
			$url = self::plain($item['url'] ?? '', 2048);
			$file = $item['file'] ?? '';
			if ($label === '' || !is_string($file) || ($url === '') === ($file === '')) {
				throw new \InvalidArgumentException('error_product_document');
			}
			if ($url !== '' && (!filter_var($url, FILTER_VALIDATE_URL) || !preg_match('~^https?://~i', $url)
				|| str_contains($url, '\\') || parse_url($url, PHP_URL_USER) !== null)) {
				throw new \InvalidArgumentException('error_product_tabs_url');
			}
			if ($file !== '' && !ProductDocuments::exists($file)) throw new \InvalidArgumentException('error_product_document');
			$documents[] = compact('label', 'url', 'file');
		}
		return $documents;
	}

	// Tab-separated cells can be pasted directly from a spreadsheet.
	public static function chart(string $text): array {
		$lines = preg_split('/\R/u', trim($text), -1, PREG_SPLIT_NO_EMPTY);
		if (!$lines || count($lines) < 2) return [];
		$delimiter = str_contains($lines[0], "\t") ? "\t" : '|';
		$rows = [];
		foreach ($lines as $line) {
			$cells = array_map('trim', explode($delimiter, $line));
			if (count($cells) < 2 || count($cells) > 16 || $cells[0] === ''
				|| (!$rows && in_array('', $cells, true))
				|| ($rows && count($cells) !== count($rows[0]))) return [];
			$rows[] = $cells;
		}
		return $rows;
	}

	public static function normalize(mixed $input): array {
		if (!is_array($input) || !array_is_list($input)) throw new \InvalidArgumentException('error_product_tabs');
		$result = [];
		foreach ($input as $tab) {
			$id = $tab['id'] ?? '';
			$scope = $tab['scope'] ?? '';
			$order = filter_var($tab['sort_order'] ?? null, FILTER_VALIDATE_INT);
			if (!is_string($id) || !preg_match('/^(?:custom[1-3]|extra[a-zA-Z0-9_-]{1,48})$/D', $id) || isset($result[$id])
				|| !in_array($tab['status'] ?? null, [0, 1, '0', '1'], true) || $order === false || $order < 0 || $order > 999
				|| !in_array($scope, self::SCOPES, true) || !is_array($tab['ids'] ?? null) || !is_array($tab['description'] ?? null)) {
				throw new \InvalidArgumentException('error_product_tabs');
			}
			$ids = [];
			foreach ($tab['ids'] as $value) {
				if (is_bool($value) || !filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]])) {
					throw new \InvalidArgumentException('error_product_tabs_target');
				}
				$ids[(int)$value] = (int)$value;
			}
			if (($scope === 'all') !== !$ids) throw new \InvalidArgumentException('error_product_tabs_target');
			$chart = $tab['size_chart'] ?? 0;
			if (!in_array($chart, [0, 1, '0', '1'], true)) throw new \InvalidArgumentException('error_size_chart');
			$description = [];
			foreach ($tab['description'] as $language => $row) {
				if (!is_int($language) || $language < 1 || !is_array($row)) throw new \InvalidArgumentException('error_product_tabs');
				$title = self::plain($row['title'] ?? '', 80);
				$text = self::plain($row['text'] ?? '', 4000);
				$documents = self::documents($row['documents'] ?? []);
				if ($title === '' && $text === '' && !$documents) continue;
				if ($tab['status'] && ($title === '' || ($text === '' && !$documents))) throw new \InvalidArgumentException('error_product_tabs');
				if ($chart && $tab['status'] && !self::chart($text)) throw new \InvalidArgumentException('error_size_chart');
				$description[$language] = compact('title', 'text', 'documents');
			}
			if ($tab['status'] && !$description) throw new \InvalidArgumentException('error_product_tabs');
			$result[$id] = [
				'id' => $id, 'status' => (int)$tab['status'], 'sort_order' => $order,
				'shortcut' => (int)in_array($tab['shortcut'] ?? 0, [1,'1'], true), 'size_chart' => (int)$chart, 'scope' => $scope, 'ids' => array_values($ids), 'description' => $description
			];
		}
		return array_values($result);
	}
}
