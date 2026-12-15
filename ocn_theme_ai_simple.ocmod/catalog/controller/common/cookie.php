<?php
namespace Opencart\Catalog\Controller\Extension\OcnThemeAiSimple\Common;

class Cookie extends \Opencart\System\Engine\Controller {
	public function reset(): void {
		$allowed = $this->config->get('config_cookie_id')
			&& $this->request->server['REQUEST_METHOD'] === 'POST'
			&& ($this->request->server['HTTP_X_REQUESTED_WITH'] ?? '') === 'XMLHttpRequest';

		if ($allowed) {
			setcookie('policy', '', [
				'expires'  => time() - 3600,
				'path'     => $this->config->get('session_path'),
				'secure'   => $this->request->server['HTTPS'],
				'httponly' => true,
				'samesite' => 'Lax'
			]);
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode(['success' => $allowed]));
	}
}
