<?php
namespace Opencart\Admin\Model\Extension\OcnPopular;
/**
 * Модуль «Популярные категории».
 *
 * Handcrafted OpenCart extension (no TGO).
 *
 * @see https://ocn.design
 */
class Category extends \Opencart\System\Engine\Model {
	/**
	 * Все категории магазина с названиями (для дерева в <select>).
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public function getAllCategories(): array {
		$query = $this->db->query("SELECT c.category_id, c.parent_id, c.image, cd.name FROM `" . DB_PREFIX . "category` c LEFT JOIN `" . DB_PREFIX . "category_description` cd ON (c.category_id = cd.category_id AND cd.language_id = '" . (int) $this->config->get('config_language_id') . "') ORDER BY c.parent_id, c.sort_order, cd.name");

		return $query->rows;
	}

	/**
	 * Категория по идентификатору (название текущего языка).
	 *
	 * @param int $category_id
	 *
	 * @return array<string, mixed>|null
	 */
	public function getCategory(int $category_id): ?array {
		$query = $this->db->query("SELECT c.category_id, c.parent_id, c.status, cd.name FROM `" . DB_PREFIX . "category` c LEFT JOIN `" . DB_PREFIX . "category_description` cd ON (c.category_id = cd.category_id AND cd.language_id = '" . (int) $this->config->get('config_language_id') . "') WHERE c.category_id = '" . (int) $category_id . "'");

		return $query->row ? $query->row : null;
	}

	/**
	 * Дочерние категории (активные, текущего языка) — для чекбоксов блока.
	 *
	 * @param int $parent_id
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public function getChildren(int $parent_id): array {
		$query = $this->db->query("SELECT c.category_id, cd.name FROM `" . DB_PREFIX . "category` c LEFT JOIN `" . DB_PREFIX . "category_description` cd ON (c.category_id = cd.category_id AND cd.language_id = '" . (int) $this->config->get('config_language_id') . "') WHERE c.parent_id = '" . (int) $parent_id . "' AND c.status = '1' ORDER BY c.sort_order, cd.name");

		return $query->rows;
	}
}
