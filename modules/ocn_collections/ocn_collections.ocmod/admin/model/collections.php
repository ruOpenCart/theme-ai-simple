<?php
namespace Opencart\Admin\Model\Extension\OcnCollections;

class Collections extends \Opencart\System\Engine\Model {
	public function isCollections(int $module_id): bool {
		return (bool)$this->db->query("SELECT module_id FROM `" . DB_PREFIX . "module` WHERE module_id = " . $module_id . " AND code = 'ocn_collections.collections'")->num_rows;
	}
}
