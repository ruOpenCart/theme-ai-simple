<?php
namespace Opencart\Admin\Model\Extension\OcnBenefits;

class Benefits extends \Opencart\System\Engine\Model {
	public function isBenefits(int $module_id): bool {
		return (bool)$this->db->query("SELECT module_id FROM `" . DB_PREFIX . "module` WHERE module_id = " . $module_id . " AND code = 'ocn_benefits.benefits'")->num_rows;
	}
}
