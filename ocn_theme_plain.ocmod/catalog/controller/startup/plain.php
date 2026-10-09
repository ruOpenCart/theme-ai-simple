<?php
namespace Opencart\Catalog\Controller\Extension\OcnThemePlain\Startup;
class Plain extends \Opencart\System\Engine\Controller {
	public function index(): void {
		if ($this->config->get('config_theme') == 'plain' && $this->config->get('theme_plain_status')) {
			$this->event->register('view/*/before', new \Opencart\System\Engine\Action('extension/ocn_theme_plain/startup/plain.event'));
		}
	}

	public function event(string &$route, array &$args, mixed &$output): void {
		if (str_starts_with($route, 'extension/')) {
			return;
		}

		$file = DIR_EXTENSION . 'ocn_theme_plain/catalog/view/template/' . $route . '.twig';

		if (is_file($file)) {
			$route = 'extension/ocn_theme_plain/' . $route;
		}
	}
}
