<?php
namespace Opencart\Admin\Model\Extension\OcnFooter;

class Footer extends \Opencart\System\Engine\Model {
	public function isFooter(int $module_id): bool {
		return (bool)$this->db->query("SELECT module_id FROM `" . DB_PREFIX . "module` WHERE module_id = " . $module_id . " AND code = 'ocn_footer.footer'")->num_rows;
	}
}
