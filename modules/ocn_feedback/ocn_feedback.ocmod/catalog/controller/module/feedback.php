<?php
namespace Opencart\Catalog\Controller\Extension\OcnFeedback\Module;

class Feedback extends \Opencart\System\Engine\Controller {
	private const ROUTE = 'extension/ocn_feedback/module/feedback';

	private function token(int $product_id): string {
		$context = [$this->customer->getId(), $product_id, $this->config->get('config_store_id'), $this->config->get('config_language_id')];
		$this->session->data['ocn_question_secret'] ??= oc_token(32);
		return hash_hmac('sha256', implode(':', $context), $this->session->data['ocn_question_secret']);
	}

	public function index(array $setting = []): string {
		$product_id = (int)($setting['product_id'] ?? 0);
		if (!$this->config->get('module_feedback_status') || $product_id < 1) {
			return '';
		}
		$this->load->language(self::ROUTE);
		$this->load->model('extension/ocn_feedback/feedback');
		$model = $this->model_extension_ocn_feedback_feedback;
		$logged = $this->customer->isLogged();
		$language = 'language=' . $this->config->get('config_language');
		$pending = $logged && $model->pending($product_id, (int)$this->customer->getId());
		return $this->load->view(self::ROUTE, [
			'questions' => $model->published($product_id),
			'product_id' => $product_id,
			'logged' => $logged,
			'pending' => $pending,
			'question_token' => $logged && !$pending ? $this->token($product_id) : '',
			'login' => $this->url->link('account/login', $language),
			'write' => $this->url->link(self::ROUTE . '.write', $language)
		]);
	}

	public function vote(): void {
		$this->load->language('extension/ocn_theme_ai_simple/theme/phone');
		$post = $this->request->post;
		$review = filter_var($post['review_id'] ?? '', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
		$vote = $post['vote'] ?? null;
		$token = $post['vote_token'] ?? null;
		$json = [];
		if (($this->request->server['REQUEST_METHOD'] ?? '') === 'POST' && $review
			&& in_array($vote, ['0', '1'], true) && is_string($token) && $this->customer->isLogged()
			&& $this->config->get('config_theme') === 'ai_simple' && $this->config->get('theme_ai_simple_status')) {
			$this->load->model('extension/ocn_theme_ai_simple/catalog/product_review');
			$json = $this->model_extension_ocn_theme_ai_simple_catalog_product_review->vote($review, (int)$vote, $token);
		}
		$this->response->addHeader('Content-Type: application/json');
		$this->response->addHeader('Cache-Control: no-store');
		$this->response->setOutput(json_encode($json ?: ['error' => $this->language->get('text_ocn_review_vote_error')]));
	}

	public function write(): void {
		$this->load->language(self::ROUTE);
		$post = $this->request->post;
		$product_id = filter_var($post['product_id'] ?? 0, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
		$token = $post['question_token'] ?? '';
		$question = is_string($post['question'] ?? null) ? trim(html_entity_decode($post['question'], ENT_QUOTES, 'UTF-8')) : '';
		$json = [];
		if (!$this->config->get('module_feedback_status') || ($this->request->server['REQUEST_METHOD'] ?? '') !== 'POST'
				|| !$this->customer->isLogged() || !$product_id || !is_string($token) || !hash_equals($this->token($product_id), $token)) {
			$json['error'] = $this->language->get('error_ocn_question_access');
		} elseif (!oc_validate_length($question, 10, 1000)) {
			$json['error'] = $this->language->get('error_ocn_question_length');
		} else {
			$this->load->model('catalog/product');
			if (!$this->model_catalog_product->getProduct($product_id)) {
				$json['error'] = $this->language->get('error_ocn_question_access');
			} else {
				$this->load->model('extension/ocn_feedback/feedback');
				if ($this->model_extension_ocn_feedback_feedback->submit($product_id, (int)$this->customer->getId(), $question)) {
					$json['success'] = $this->language->get('text_ocn_question_pending');
				} else {
					$json['error'] = $this->language->get('error_ocn_question_repeat');
				}
			}
		}
		$this->response->addHeader('Content-Type: application/json');
		$this->response->addHeader('Cache-Control: no-store');
		$this->response->setOutput(json_encode($json));
	}
}
