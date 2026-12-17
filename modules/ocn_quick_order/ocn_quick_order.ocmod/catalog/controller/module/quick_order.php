<?php
namespace Opencart\Catalog\Controller\Extension\OcnQuickOrder\Module;

use DomainException;
use Throwable;

class QuickOrder extends \Opencart\System\Engine\Controller {
	private const ROUTE = 'extension/ocn_quick_order/module/quick_order';

	public function index(array $setting = []): string {
		$id = (int)($setting['product_id'] ?? 0);
		if (!$id || !$this->config->get('module_quick_order_status')) return '';
		$this->load->model(self::ROUTE);
		try {
			$data = $this->model_extension_ocn_quick_order_module_quick_order->form($id);
		} catch (DomainException) {
			return '';
		}
		$this->load->language(self::ROUTE);
		$params = ['language' => $this->config->get('config_language')];
		$data['quote'] = $this->url->link(self::ROUTE . '.quote', $params);
		$data['submit'] = $this->url->link(self::ROUTE . '.submit', $params);
		$data['policy'] = $this->url->link('information/information', $params + ['information_id' => $data['information_id']]);
		return $this->load->view(self::ROUTE, $data);
	}

	public function quote(): void {
		$this->handle(false);
	}

	public function submit(): void {
		$this->handle(true);
	}

	private function handle(bool $submit): void {
		$this->load->language(self::ROUTE);
		try {
			if (($this->request->server['REQUEST_METHOD'] ?? '') !== 'POST') throw new DomainException('warning');
			$this->load->model(self::ROUTE);
			$json = $this->model_extension_ocn_quick_order_module_quick_order->process($this->request->post, $submit);
			if (isset($json['order_id'])) $json['success'] = $this->language->get('text_success');
		} catch (DomainException $e) {
			$key = $e->getMessage();
			$field = in_array($key, ['quantity', 'option'], true) ? $key : 'warning';
			$json = ['error' => [$field => $this->language->get('error_' . $key)]];
		} catch (Throwable $error) {
			// SQL exceptions can contain contact details and session credentials.
			$this->log->write('Quick order failed: ' . $error::class);
			$json = ['error' => ['warning' => $this->language->get('error_warning')]];
		}
		$this->response->addHeader('Content-Type: application/json; charset=utf-8');
		$this->response->addHeader('Cache-Control: private, no-store');
		$this->response->setOutput(json_encode($json, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE));
	}
}
