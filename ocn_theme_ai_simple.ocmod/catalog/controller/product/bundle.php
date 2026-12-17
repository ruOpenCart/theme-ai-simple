<?php
namespace Opencart\Catalog\Controller\Extension\OcnThemeAiSimple\Product;

class Bundle extends \Opencart\System\Engine\Controller {
	public function quote(): void {
		$this->submit(false);
	}

	public function add(): void {
		$this->submit(true);
	}

	private function submit(bool $add): void {
		$this->load->language('extension/ocn_theme_ai_simple/theme/phone');
		try {
			if (($this->request->server['REQUEST_METHOD'] ?? '') !== 'POST') throw new \DomainException('invalid');
			$this->load->model('extension/ocn_theme_ai_simple/catalog/bundle');
			$json = $this->model_extension_ocn_theme_ai_simple_catalog_bundle->submit($this->request->post, $add);
			if ($add) $json['success'] = $this->language->get('text_ocn_bundle_added');
		} catch (\DomainException $e) {
			$key = in_array($e->getMessage(), ['choose', 'option', 'stock'], true) ? $e->getMessage() : 'invalid';
			$json = ['error' => $this->language->get('error_ocn_bundle_' . $key)];
		} catch (\Throwable $e) {
			$this->log->write('Bundle processing failed: ' . $e::class);
			$json = ['error' => $this->language->get('error_ocn_bundle_invalid')];
		}
		$this->response->addHeader('Content-Type: application/json; charset=utf-8');
		$this->response->addHeader('Cache-Control: private, no-store');
		$this->response->setOutput(json_encode($json, JSON_INVALID_UTF8_SUBSTITUTE));
	}
}
