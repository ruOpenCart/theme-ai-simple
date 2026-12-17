<?php
namespace Opencart\Catalog\Controller\Extension\OcnThemeAiSimple\Product;

class Restock extends \Opencart\System\Engine\Controller {
	private const ROUTE = 'extension/ocn_theme_ai_simple/product/restock';
	private const MODEL = 'extension/ocn_theme_ai_simple/catalog/restock';

	public function subscribe(): void {
		$this->load->language(self::ROUTE);
		$errors = ['warning' => 'invalid'];
		if (($this->request->server['REQUEST_METHOD'] ?? '') === 'POST') {
			try {
				$this->load->model(self::MODEL);
				$errors = $this->model_extension_ocn_theme_ai_simple_catalog_restock->subscribe($this->request->post);
			} catch (\Throwable $error) {
				// SQL and SMTP exceptions may contain personal data.
				$this->log->write('Restock request failed: ' . $error::class);
			}
		}
		$json = [];
		foreach ($errors as $field => $message) $json['error'][$field] = $this->language->get('error_restock_' . $message);
		if (!$errors) $json['success'] = $this->language->get('text_restock_requested');
		$this->response->addHeader('Content-Type: application/json; charset=utf-8');
		$this->response->addHeader('Cache-Control: private, no-store');
		$this->response->setOutput(json_encode($json, JSON_INVALID_UTF8_SUBSTITUTE));
	}

	public function confirm(): void {
		$this->manage(true);
	}

	public function unsubscribe(): void {
		$this->manage(false);
	}

	private function manage(bool $confirm): void {
		$this->load->language(self::ROUTE);
		$method = $this->request->server['REQUEST_METHOD'] ?? '';
		$post = $method === 'POST';
		$mode = $confirm ? 'confirm' : 'unsubscribe';
		$token = ($post ? $this->request->post : $this->request->get)['token'] ?? '';
		$valid = is_string($token) && preg_match('/^[a-f0-9]{64}$/D', $token);
		$language = (string)$this->config->get('config_language');
		$csrf = $this->session->data['ocn_restock_csrf'] ??= bin2hex(random_bytes(32));
		$data = [
			'language' => $language,
			'base' => $this->config->get('config_url'),
			'store' => html_entity_decode((string)$this->config->get('config_name'), ENT_QUOTES, 'UTF-8'),
			'action' => $this->url->link(self::ROUTE . '.' . $mode, ['language' => $language]),
			'home' => $this->url->link('common/home', ['language' => $language]),
			'title' => $this->language->get('heading_restock_' . $mode),
			'message' => $this->language->get('text_restock_expired')
		];
		// Email clients and link scanners follow GETs automatically. Both
		// actions need an explicit, same-session submission.
		if ($valid && $method === 'GET') {
			$data['token'] = $token;
			$data['csrf'] = $csrf;
			$data['message'] = $this->language->get('text_restock_' . $mode);
			$data['button'] = $this->language->get('button_restock_' . $mode);
		} elseif ($valid && $post && is_string($this->request->post['csrf'] ?? null) && hash_equals($csrf, $this->request->post['csrf'])) {
			try {
				$this->load->model(self::MODEL);
				if ($this->model_extension_ocn_theme_ai_simple_catalog_restock->manage($token, $confirm)) {
					$data['message'] = $this->language->get('text_restock_' . $mode . '_done');
				}
			} catch (\Throwable $error) {
				$this->log->write('Restock action failed: ' . $error::class);
				$data['message'] = $this->language->get('error_restock_invalid');
			}
		}
		// No analytics, scripts, shared store header or outgoing referrer on
		// this page: the URL contains a single-subscription bearer token.
		$this->response->addHeader('Cache-Control: private, no-store');
		$this->response->addHeader('Referrer-Policy: no-referrer');
		$this->response->addHeader('X-Robots-Tag: noindex, nofollow');
		$this->response->addHeader("Content-Security-Policy: default-src 'none'; style-src 'self'; base-uri 'none'; form-action 'self'; frame-ancestors 'none'");
		$this->response->setOutput($this->load->view(self::ROUTE . '_manage', $data));
	}
}
