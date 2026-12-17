<?php
namespace Opencart\Catalog\Controller\Extension\OcnPrivacy\Other;
/**
 * Class Consent
 *
 * Consent to the processing of personal data (152-FZ): a separate checkbox, not checked by default,
 * in the forms listed in system/config/privacy.php. A form is not accepted without it, and each
 * accepted form is written to the consent log with the text that was agreed to.
 *
 * @package Opencart\Catalog\Controller\Extension\OcnPrivacy\Other
 */
class Consent extends \Opencart\System\Engine\Controller {
	/**
	 * @var array<string, mixed>|null
	 */
	private ?array $consent = null;

	/**
	 * Event: after the template of a form. Adds the checkbox before the submit button.
	 *
	 * @param string               $route
	 * @param array<string, mixed> $data
	 * @param string               $output
	 *
	 * @return void
	 */
	public function form(string &$route, array &$data, string &$output): void {
		[$code, $form] = $this->getForm($route, 'view');

		if (!$code || ($code === 'review' && ((!empty($data['ocn_review_state']) && empty($data['ocn_edit'])) || (isset($data['review_guest']) && !$data['review_guest'])))) {
			return;
		}

		$consent = $this->getConsent();

		if (!$consent) {
			return;
		}

		$block = $this->load->view('extension/ocn_privacy/other/consent', [
			'code'  => $code,
			'label' => $consent['label']
		]);

		$result = $this->insertBlock($output, $form['form'], $form['anchor'] ?? '<div class="text-end">', $block);

		if ($result === null) {
			// A theme with other markup: the form is accepted without the checkbox while this
			// is in the cache, and the error log gets a warning once per cache period.
			if (!$this->cache->get($this->getMissingKey($code))) {
				$this->log->write('ocn_privacy: no submit button in #' . $form['form'] . ' of ' . $route . ', the consent checkbox is not shown');
			}

			$this->cache->set($this->getMissingKey($code), 1);

			return;
		}

		$output = $result;

		$this->session->data['ocn_consent_shown'][$code] = true;
	}

	/**
	 * Event: before the controller a form posts to. Without the consent the form gets an error.
	 *
	 * @param string            $route
	 * @param array<int, mixed> $args
	 *
	 * @return void
	 */
	public function check(string &$route, array &$args): void {
		[$code] = $this->getForm($route, 'submit');

		if (!$code || !$this->isRequired($code) || !$this->getConsent()) {
			return;
		}

		if (empty($this->request->post['ocn_consent'])) {
			$route = 'extension/ocn_privacy/other/consent.error';
		}
	}

	/**
	 * Event: after the controller a form posts to. An accepted form goes to the consent log.
	 *
	 * @param string            $route
	 * @param array<int, mixed> $args
	 * @param mixed             $output
	 *
	 * @return void
	 */
	public function log(string &$route, array &$args, &$output): void {
		[$code, $form] = $this->getForm($route, 'submit');

		if (!$code || empty($this->request->post['ocn_consent'])) {
			return;
		}

		$json = json_decode($this->response->getOutput(), true);

		if (!is_array($json) || isset($json['error'])) {
			return;
		}

		$consent = $this->getConsent();

		if (!$consent) {
			return;
		}

		$this->load->model('extension/ocn_privacy/other/consent');

		$consent_text_id = $this->model_extension_ocn_privacy_other_consent->getConsentTextId([
			'information_id' => $consent['information_id'],
			'label'          => $consent['text'],
			'title'          => $consent['title'],
			'description'    => $consent['description']
		]);

		$values = [];

		foreach (['name', 'email', 'telephone'] as $field) {
			$parts = [];

			foreach ($form['fields'][$field] ?? [] as $key) {
				if (isset($this->request->post[$key]) && is_scalar($this->request->post[$key])) {
					$parts[] = trim((string)$this->request->post[$key]);
				}
			}

			$values[$field] = trim(implode(' ', $parts));
		}

		// The checkout form may be sent several times: one entry per form, text and details.
		$key = hash('sha256', implode("\n", [$code, $consent_text_id, $values['name'], $values['email'], $values['telephone']]));

		if (isset($this->session->data['ocn_consent'][$key])) {
			return;
		}

		$this->model_extension_ocn_privacy_other_consent->addConsent([
			'consent_text_id' => $consent_text_id,
			'form'            => $code,
			'customer_id'     => $this->customer->getId(),
			'name'            => $values['name'],
			'email'           => $values['email'],
			'telephone'       => $values['telephone'],
			'ip'              => (string)($this->request->server['REMOTE_ADDR'] ?? ''),
			'user_agent'      => (string)($this->request->server['HTTP_USER_AGENT'] ?? '')
		]);

		$this->session->data['ocn_consent'][$key] = true;
	}

	/**
	 * Answer to a form sent without the consent.
	 *
	 * @return void
	 */
	public function error(): void {
		$this->load->language('extension/ocn_privacy/other/consent');

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode(['error' => ['ocn_consent' => $this->language->get('error_ocn_consent')]]));
	}

	/**
	 * Form of a template or of a submit route, if the consent is asked in it.
	 *
	 * @param string $route
	 * @param string $by    view or submit
	 *
	 * @return array{0:string,1:array<string, mixed>}
	 */
	private function getForm(string $route, string $by): array {
		if (!$this->config->get('other_privacy_status') || !$this->config->get('other_privacy_consent_status')) {
			return ['', []];
		}

		$enabled = (array)$this->config->get('other_privacy_consent_form');

		foreach ($this->getPackageConfig()['ocn_privacy_consent_forms'] as $code => $form) {
			if (!in_array($code, $enabled, true)) {
				continue;
			}

			// A theme may move the template, so the view is matched by the end of the route.
			if ($by == 'view' ? ($route == $form['view'] || str_ends_with($route, '/' . $form['view'])) : $route == $form['submit']) {
				return [$code, $form];
			}
		}

		return ['', []];
	}

	/**
	 * Whether the form needs the consent. It always does, unless the checkbox could not be added
	 * to it lately and was not shown to this visitor: a theme with other markup does not lock the form.
	 *
	 * @param string $code
	 *
	 * @return bool
	 */
	private function isRequired(string $code): bool {
		return !empty($this->session->data['ocn_consent_shown'][$code]) || !$this->cache->get($this->getMissingKey($code));
	}

	/**
	 * Cache key set while the checkbox cannot be added to the form.
	 *
	 * @param string $code
	 *
	 * @return string
	 */
	private function getMissingKey(string $code): string {
		return 'ocn_privacy.consent_missing.' . (int)$this->config->get('config_store_id') . '.' . $code;
	}

	/**
	 * Consent page and the checkbox label. Empty if the page is not set or not published.
	 *
	 * @return array<string, mixed>
	 */
	private function getConsent(): array {
		if ($this->consent !== null) {
			return $this->consent;
		}

		$this->consent = [];

		$information_id = (int)$this->config->get('other_privacy_consent_information_id');

		if (!$information_id) {
			return $this->consent;
		}

		$this->load->model('catalog/information');

		$information_info = $this->model_catalog_information->getInformation($information_id);

		if (!$information_info) {
			return $this->consent;
		}

		$this->load->language('extension/ocn_privacy/other/consent');

		$link = $this->url->link('information/information.info', 'language=' . $this->config->get('config_language') . '&information_id=' . $information_id);

		$policy_id = (int)$this->config->get('other_privacy_policy_information_id');
		$policy_info = $policy_id && $policy_id != $information_id ? $this->model_catalog_information->getInformation($policy_id) : [];

		if ($policy_info) {
			$label = sprintf($this->language->get('text_ocn_consent_policy'), $link, $this->url->link('information/information.info', 'language=' . $this->config->get('config_language') . '&information_id=' . $policy_id));
		} else {
			$label = sprintf($this->language->get('text_ocn_consent'), $link);
		}

		$this->consent = [
			'information_id' => $information_id,
			'label'          => $label,
			'text'           => trim(strip_tags($label)) . ($policy_info ? "\n" . $policy_info['title'] : ''),
			'title'          => $information_info['title'],
			'description'    => html_entity_decode($information_info['description'], ENT_QUOTES, 'UTF-8')
		];

		return $this->consent;
	}

	/**
	 * Puts $block into the form $form_id: before the last $anchor in front of the submit button,
	 * or right before the button. Null if the form or its submit button is not found.
	 *
	 * @param string $html
	 * @param string $form_id
	 * @param string $anchor
	 * @param string $block
	 *
	 * @return string|null
	 */
	private function insertBlock(string $html, string $form_id, string $anchor, string $block): ?string {
		$start = strpos($html, 'id="' . $form_id . '"');

		if ($start === false) {
			return null;
		}

		$end = strpos($html, '</form>', $start);
		$form = substr($html, $start, ($end === false ? strlen($html) : $end) - $start);

		$submit = strrpos($form, 'type="submit"');

		if ($submit === false) {
			return null;
		}

		$before = substr($form, 0, $submit);
		$tag = max((int)strrpos($before, '<button'), (int)strrpos($before, '<input'));

		if (!$tag) {
			return null;
		}

		$marker = '<!-- ocn-consent -->';
		$position = strrpos($before, $marker);
		if ($position !== false) {
			return substr_replace($html, $block, $start + $position, strlen($marker));
		}

		$wrap = $anchor !== '' ? strrpos(substr($form, 0, $tag), $anchor) : false;

		return substr_replace($html, $block, $start + ($wrap !== false && $wrap > 0 ? $wrap : $tag), 0);
	}

	/**
	 * Forms and events, shared with the admin and the release build.
	 *
	 * @return array<string, mixed>
	 */
	private function getPackageConfig(): array {
		static $config = null;

		if ($config === null) {
			$_ = [];

			require(dirname(__DIR__, 3) . '/system/config/privacy.php');

			$config = $_;
		}

		return $config;
	}
}
