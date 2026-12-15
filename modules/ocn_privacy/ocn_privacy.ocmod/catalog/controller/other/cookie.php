<?php
namespace Opencart\Catalog\Controller\Extension\OcnPrivacy\Other;
/**
 * Class Cookie
 *
 * Cookie banner of OpenCart (common/cookie): shown while Settings > Option > Cookie Policy is set
 * and the visitor has not chosen yet. Until the visitor accepts, common/header loads no analytics
 * extensions. Here the banner gets a clear text and buttons, and the choice can be changed.
 *
 * @package Opencart\Catalog\Controller\Extension\OcnPrivacy\Other
 */
class Cookie extends \Opencart\System\Engine\Controller {
	/**
	 * Event: before the template of the cookie banner.
	 *
	 * @param string               $route
	 * @param array<string, mixed> $data
	 * @param string               $code
	 * @param string               $output
	 *
	 * @return void
	 */
	public function banner(string &$route, array &$data, string &$code, string &$output): void {
		if (!$this->config->get('other_privacy_status')) {
			return;
		}

		$this->load->language('extension/ocn_privacy/other/cookie');

		$data['text_cookie'] = sprintf($this->language->get('text_ocn_cookie'), $this->url->link('information/information.info', 'language=' . $this->config->get('config_language') . '&information_id=' . (int)$this->config->get('config_cookie_id')));
		$data['button_agree'] = $this->language->get('button_ocn_cookie_agree');
		$data['button_disagree'] = $this->language->get('button_ocn_cookie_disagree');
	}

	/**
	 * Forgets the choice, so the banner is shown again. Linked from the cookie page.
	 *
	 * @return void
	 */
	public function reset(): void {
		if (isset($this->request->cookie['policy'])) {
			setcookie('policy', '', [
				'expires'  => time() - 3600,
				'path'     => $this->config->get('session_path'),
				'secure'   => $this->request->server['HTTPS'],
				'httponly' => true,
				'samesite' => 'Lax'
			]);
		}

		$this->response->redirect($this->url->link('common/home', 'language=' . $this->config->get('config_language')));
	}
}
