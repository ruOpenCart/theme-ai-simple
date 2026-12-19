<?php
namespace Opencart\Admin\Controller\Extension\OcnThemeAiSimple\Privacy;

/**
 * Privacy left the theme for the standalone package ocn_privacy. The route of the built-in settings page stays as a
 * redirect for saved links, and the file itself is required: the updater of AI Simple 4.1.6.0 accepts a new package
 * only when it contains this controller.
 */
class Privacy extends \Opencart\System\Engine\Controller {
	public function index(): void {
		$query = 'user_token=' . $this->session->data['user_token'];
		$this->load->model('setting/extension');
		$owner = $this->model_setting_extension->getExtensionByCode('other', 'privacy');

		if (($owner['extension'] ?? '') === 'ocn_privacy') {
			$this->response->redirect($this->url->link('extension/ocn_privacy/other/privacy', $query));
		}

		// The theme editor says how to install the package.
		$this->response->redirect($this->url->link('extension/ocn_theme_ai_simple/theme/ai_simple', $query . '&store_id=0'));
	}
}
