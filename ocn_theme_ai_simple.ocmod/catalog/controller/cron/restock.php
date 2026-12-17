<?php
namespace Opencart\Catalog\Controller\Extension\OcnThemeAiSimple\Cron;

use Opencart\System\Engine\Config;
use Opencart\System\Engine\Registry;
use Opencart\System\Library\Url;

class Restock extends \Opencart\System\Engine\Controller {
	public function index(int $cron_id, string $code, string $cycle, string $date_added, string $date_modified): void {
		if ($code !== 'ocn_restock' || $cron_id < 1) return;
		$table = DB_PREFIX . 'ocn_restock';
		// Even paused stores should not retain expired addresses indefinitely.
		$this->db->query("DELETE FROM $table WHERE date_added < NOW() - INTERVAL 180 DAY
			OR (status='pending' AND date_added < NOW() - INTERVAL 48 HOUR)
			OR (status='sending' AND date_modified < NOW() - INTERVAL 48 HOUR)");

		$stores = $this->db->query("SELECT DISTINCT r.store_id, s.url FROM $table r
			LEFT JOIN " . DB_PREFIX . "store s ON s.store_id=r.store_id
			WHERE r.status='active' AND (r.store_id=0 OR s.store_id IS NOT NULL)")->rows;
		if (!$stores) return;

		$this->load->model('setting/setting');
		require_once DIR_EXTENSION . 'ocn_theme_ai_simple/catalog/model/catalog/restock.php';
		foreach ($stores as $store) {
			$id = (int)$store['store_id'];
			// The cron request's host and language may belong to a different store.
			$config = new Config();
			foreach ($this->model_setting_setting->getSettings($id) as $setting) {
				$config->set($setting['key'], $setting['serialized'] ? json_decode($setting['value'], true) : $setting['value']);
			}
			if ($config->get('config_theme') !== 'ai_simple' || !$config->get('theme_ai_simple_status')
				|| !$config->get('theme_ai_simple_restock_status')) continue;

			$url = $id ? $store['url'] : (defined('HTTP_CATALOG') ? HTTP_CATALOG : HTTP_SERVER);
			$config->set('config_store_id', $id);
			$config->set('config_url', $url);
			$context = new Registry();
			$context->set('config', $config);
			$context->set('url', new Url($url));
			$context->set('db', $this->db);
			$context->set('log', $this->log);
			$model = new \Opencart\Catalog\Model\Extension\OcnThemeAiSimple\Catalog\Restock($context);
			$model->process();
		}
	}
}
