<?php
namespace Opencart\Admin\Controller\Extension\OcnPrivacy\Privacy;

use Opencart\System\Library\Extension\OcnThemeAiSimple\ThemeVersion;

require_once DIR_EXTENSION . 'ocn_theme_ai_simple/system/library/theme_version.php';
/**
 * Class Privacy
 *
 * Connection to opencart.com and the consent to the processing of personal data.
 *
 * While the connection is off, the admin sends nothing to opencart.com: the marketplace and the
 * upgrade check show a notice instead, the promotion block in the extension lists is skipped.
 * The consent checkbox itself is added to the storefront forms by catalog/controller/other/consent.php;
 * here are its settings and the consent log.
 *
 * @package Opencart\Admin\Controller\Extension\OcnPrivacy\Privacy
 */
class Privacy extends \Opencart\System\Engine\Controller {
	/**
	 * Index
	 *
	 * @return void
	 */
	public function index(): void {
		$this->load->language('extension/ocn_privacy/privacy/privacy');

		$this->document->setTitle($this->language->get('heading_title'));
		$view = dirname(__DIR__, 2) . '/view/';
		$this->load->language('extension/ocn_privacy/component/preview_panel');
		foreach (['privacy', 'privacy-preview', 'preview-panel'] as $name) {
			$css = 'stylesheet/' . $name . '.css';
			$this->document->addStyle('../extension/ocn_privacy/admin/view/' . $css . '?v=' . filemtime($view . $css));
		}

		$data['breadcrumbs'] = [];

		$data['breadcrumbs'][] = [
			'text' => $this->language->get('text_home'),
			'href' => $this->url->link('common/dashboard', 'user_token=' . $this->session->data['user_token'])
		];

		$data['breadcrumbs'][] = [
			'text' => $this->language->get('text_extension'),
			'href' => $this->url->link('marketplace/extension', 'user_token=' . $this->session->data['user_token'] . '&type=theme')
		];

		$data['breadcrumbs'][] = [
			'text' => $this->language->get('heading_title'),
			'href' => $this->url->link('extension/ocn_privacy/privacy/privacy', 'user_token=' . $this->session->data['user_token'])
		];

		$data['save'] = $this->url->link('extension/ocn_privacy/privacy/privacy.save', 'user_token=' . $this->session->data['user_token']);
		$data['back'] = $this->url->link('marketplace/extension', 'user_token=' . $this->session->data['user_token'] . '&type=theme');
		$data['consent'] = $this->url->link('extension/ocn_privacy/privacy/privacy.consent', 'user_token=' . $this->session->data['user_token']);
		$data['export'] = $this->url->link('extension/ocn_privacy/privacy/privacy.export', 'user_token=' . $this->session->data['user_token']);

		$data['other_privacy_status'] = $this->config->get('other_privacy_status');
		$data['other_privacy_opencart'] = $this->config->get('other_privacy_opencart');
		$data['other_privacy_consent_status'] = $this->config->get('other_privacy_consent_status');
		$data['other_privacy_consent_information_id'] = (int)$this->config->get('other_privacy_consent_information_id');
		$data['other_privacy_policy_information_id'] = (int)$this->config->get('other_privacy_policy_information_id');
		$data['other_privacy_consent_form'] = (array)$this->config->get('other_privacy_consent_form');

		$this->load->model('catalog/information');

		$data['informations'] = $this->model_catalog_information->getInformations();

		// Cookie banner: OpenCart shows it while Settings > Option > Cookie Policy is set.
		$cookie_info = $this->model_catalog_information->getInformation((int)$this->config->get('config_cookie_id'));
		$setting = $this->url->link('setting/setting', 'user_token=' . $this->session->data['user_token']);

		$data['cookie_banner'] = (bool)$cookie_info;

		if ($cookie_info) {
			$descriptions = $this->model_catalog_information->getDescriptions((int)$cookie_info['information_id']);
			$title = $descriptions[(int)$this->config->get('config_language_id')]['title'] ?? (string)(reset($descriptions)['title'] ?? $cookie_info['information_id']);

			$data['text_cookie_banner'] = sprintf($this->language->get('text_cookie_on'), $title, $setting);
		} else {
			$data['text_cookie_banner'] = sprintf($this->language->get('text_cookie_off'), $setting);
		}

		$data['forms'] = $this->getForms();

		$data['consent_list'] = $this->getConsentList();
		$data['privacy_version'] = filemtime($view . 'javascript/privacy.js');
		$data['privacy_preview_version'] = filemtime($view . 'javascript/privacy-preview.js');
		$data['preview_version'] = filemtime($view . 'javascript/preview-panel.js');
		$data['preview_languages'] = [];
		$data['preview_language_id'] = (int)$this->config->get('config_language_id');
		$this->load->model('localisation/language');
		$dir = dirname(__DIR__, 3) . '/catalog/language/';
		$_ = [];
		require $dir . 'en-gb/other/consent.php';
		$fallback = $_;
		foreach ($this->model_localisation_language->getLanguages() as $language) {
			if (empty($language['status'])) {
				continue;
			}
			$_ = $fallback;
			$file = $dir . $language['code'] . '/other/consent.php';
			if ($language['code'] !== 'en-gb' && is_file($file)) {
				require $file;
			}
			$data['preview_languages'][] = [
				'code'        => $language['code'],
				'language_id' => (int)$language['language_id'],
				'name'        => $language['name']
			] + $_;
		}

		// The settings page always checks anew and refreshes what the dashboard shows.
		$data['counters'] = $this->getForeignCounters(true);

		$data['theme_package_version'] = ThemeVersion::get();

		$history_view = DIR_EXTENSION . 'ocn_theme_ai_simple/admin/view/';
		$this->load->language('extension/ocn_theme_ai_simple/component/settings_history');
		$data['settings_history_url'] = $this->url->link('extension/ocn_privacy/privacy/privacy.settingsHistory', 'user_token=' . $this->session->data['user_token']);
		$data['settings_history_version'] = filemtime($history_view . 'javascript/settings-history.js');
		$this->document->addStyle('../extension/ocn_theme_ai_simple/admin/view/stylesheet/settings-history.css?v=' . filemtime($history_view . 'stylesheet/settings-history.css'));

		$data['header'] = $this->load->controller('common/header');
		$data['column_left'] = $this->load->controller('common/column_left');
		$data['footer'] = $this->load->controller('common/footer');

		$this->response->setOutput($this->load->view('extension/ocn_privacy/privacy/privacy', $data));
	}

	/**
	 * Save
	 *
	 * @return void
	 */
	public function settingsHistory(): void {
		$this->load->model('extension/ocn_theme_ai_simple/settings_history');
		$this->model_extension_ocn_theme_ai_simple_settings_history->handle('privacy');
	}

	public function save(): void {
		$this->load->language('extension/ocn_privacy/privacy/privacy');

		$json = [];

		if (!$this->user->hasPermission('modify', 'extension/ocn_privacy/privacy/privacy')) {
			$json['error']['warning'] = $this->language->get('error_permission');
		}

		$consent_status = !empty($this->request->post['other_privacy_consent_status']);
		$consent_information_id = (int)($this->request->post['other_privacy_consent_information_id'] ?? 0);

		if (!$json && $consent_status && !$consent_information_id) {
			$json['error']['warning'] = $this->language->get('error_consent_information');
			$json['error']['consent_information'] = $this->language->get('error_consent_information');
		}

		if (!$json) {
			$forms = array_values(array_intersect(array_keys($this->getForms()), (array)($this->request->post['other_privacy_consent_form'] ?? [])));

			$this->load->model('setting/setting');

			$this->load->model('extension/ocn_theme_ai_simple/settings_history');
			$before = $this->model_extension_ocn_theme_ai_simple_settings_history->read('privacy', 0);
			$this->model_setting_setting->editSetting('other_privacy', [
				'other_privacy_status'                 => !empty($this->request->post['other_privacy_status']) ? '1' : '0',
				'other_privacy_opencart'               => !empty($this->request->post['other_privacy_opencart']) ? '1' : '0',
				'other_privacy_consent_status'         => $consent_status ? '1' : '0',
				'other_privacy_consent_information_id' => (string)$consent_information_id,
				'other_privacy_policy_information_id'  => (string)(int)($this->request->post['other_privacy_policy_information_id'] ?? 0),
				'other_privacy_consent_form'           => $forms
			]);

			// Promotion blocks fetched while the connection was on stay in the cache for a day.
			$this->cache->delete('promotion');
			$this->model_extension_ocn_theme_ai_simple_settings_history->record('privacy', 0, $before);

			$json['success'] = $this->language->get('text_success');
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	/**
	 * Consent log list, for AJAX.
	 *
	 * @return void
	 */
	public function consent(): void {
		$this->load->language('extension/ocn_privacy/privacy/privacy');

		$this->response->setOutput($this->getConsentList());
	}

	/**
	 * Consent log list.
	 *
	 * @return string
	 */
	private function getConsentList(): string {
		$filter = $this->getFilter();
		$page = max(1, (int)($this->request->get['page'] ?? 1));
		$limit = 20;

		$this->load->model('extension/ocn_privacy/privacy/privacy');

		$this->model_extension_ocn_privacy_privacy_privacy->install();

		$forms = $this->getForms();

		$data['consents'] = [];

		$results = $this->model_extension_ocn_privacy_privacy_privacy->getConsents($filter + ['start' => ($page - 1) * $limit, 'limit' => $limit]);

		foreach ($results as $result) {
			$data['consents'][] = [
				'date_added' => date($this->language->get('datetime_format'), strtotime($result['date_added'])),
				'form'       => $forms[$result['form']] ?? $result['form'],
				'name'       => $result['name'],
				'email'      => $result['email'],
				'telephone'  => $result['telephone'],
				'ip'         => $result['ip'],
				'user_agent' => $result['user_agent'],
				'customer'   => $result['customer_id'] ? $this->url->link('customer/customer.form', 'user_token=' . $this->session->data['user_token'] . '&customer_id=' . $result['customer_id']) : '',
				'title'      => (string)$result['title'],
				'text'       => $this->url->link('extension/ocn_privacy/privacy/privacy.text', 'user_token=' . $this->session->data['user_token'] . '&consent_text_id=' . $result['consent_text_id'])
			];
		}

		$total = $this->model_extension_ocn_privacy_privacy_privacy->getTotalConsents($filter);

		$url = $this->getFilterUrl($filter);

		$data['pagination'] = $this->load->controller('common/pagination', [
			'total' => $total,
			'page'  => $page,
			'limit' => $limit,
			'url'   => $this->url->link('extension/ocn_privacy/privacy/privacy.consent', 'user_token=' . $this->session->data['user_token'] . $url . '&page={page}')
		]);

		$data['results'] = sprintf($this->language->get('text_pagination'), $total ? (($page - 1) * $limit) + 1 : 0, ((($page - 1) * $limit) > ($total - $limit)) ? $total : ((($page - 1) * $limit) + $limit), $total, ceil($total / $limit));

		return $this->load->view('extension/ocn_privacy/privacy/privacy_consent', $data);
	}

	/**
	 * Consent log as CSV, with the current filter.
	 *
	 * @return void
	 */
	public function export(): void {
		$this->load->language('extension/ocn_privacy/privacy/privacy');

		$this->load->model('extension/ocn_privacy/privacy/privacy');

		$this->model_extension_ocn_privacy_privacy_privacy->install();

		$forms = $this->getForms();

		$output = fopen('php://temp', 'r+');

		// Excel opens a CSV with a BOM as UTF-8.
		fwrite($output, "\xEF\xBB\xBF");

		fputcsv($output, [
			$this->language->get('column_consent_id'),
			$this->language->get('column_date_added'),
			$this->language->get('column_form'),
			$this->language->get('column_name'),
			$this->language->get('column_email'),
			$this->language->get('column_telephone'),
			$this->language->get('column_customer_id'),
			$this->language->get('column_ip'),
			$this->language->get('column_user_agent'),
			$this->language->get('column_text'),
			$this->language->get('column_consent_text_id')
		], ';', '"', '');

		foreach ($this->model_extension_ocn_privacy_privacy_privacy->getConsents($this->getFilter()) as $result) {
			fputcsv($output, [
				$result['consent_id'],
				$result['date_added'],
				$forms[$result['form']] ?? $result['form'],
				$this->csvCell($result['name']),
				$this->csvCell($result['email']),
				$this->csvCell($result['telephone']),
				$result['customer_id'],
				$result['ip'],
				$this->csvCell($result['user_agent']),
				(string)$result['title'],
				$result['consent_text_id']
			], ';', '"', '');
		}

		rewind($output);

		$csv = (string)stream_get_contents($output);

		fclose($output);

		$this->response->addHeader('Content-Type: text/csv; charset=utf-8');
		$this->response->addHeader('Content-Disposition: attachment; filename="consent-' . date('Y-m-d') . '.csv"');
		$this->response->setOutput($csv);
	}

	/**
	 * A value typed by a visitor, safe to open in a spreadsheet: a cell starting with = + - @ is
	 * read there as a formula, so it gets a leading quote. A telephone number stays as it is.
	 *
	 * @param string $value
	 *
	 * @return string
	 */
	private function csvCell(string $value): string {
		if ($value !== '' && in_array($value[0], ['=', '+', '-', '@'], true) && !preg_match('/^\+?[0-9 ()-]+$/', $value)) {
			return "'" . $value;
		}

		return $value;
	}

	/**
	 * Text a consent was given to: the checkbox label and the consent page as they were then.
	 *
	 * @return void
	 */
	public function text(): void {
		$this->load->language('extension/ocn_privacy/privacy/privacy');

		$this->load->model('extension/ocn_privacy/privacy/privacy');

		$this->model_extension_ocn_privacy_privacy_privacy->install();

		$text_info = $this->model_extension_ocn_privacy_privacy_privacy->getConsentText((int)($this->request->get['consent_text_id'] ?? 0));

		$this->document->setTitle($this->language->get('text_consent_text'));

		$data['breadcrumbs'] = [];

		$data['breadcrumbs'][] = [
			'text' => $this->language->get('text_home'),
			'href' => $this->url->link('common/dashboard', 'user_token=' . $this->session->data['user_token'])
		];

		$data['breadcrumbs'][] = [
			'text' => $this->language->get('heading_title'),
			'href' => $this->url->link('extension/ocn_privacy/privacy/privacy', 'user_token=' . $this->session->data['user_token'])
		];

		if ($text_info) {
			$data['date_added'] = date($this->language->get('datetime_format'), strtotime($text_info['date_added']));
			$data['label'] = nl2br(htmlspecialchars($text_info['label'], ENT_QUOTES, 'UTF-8'));
			$data['title'] = $text_info['title'];
			$data['description'] = $text_info['description'];
		} else {
			$data['date_added'] = '';
			$data['label'] = '';
			$data['title'] = '';
			$data['description'] = '';
		}

		$data['back'] = $this->url->link('extension/ocn_privacy/privacy/privacy', 'user_token=' . $this->session->data['user_token']);

		$data['header'] = $this->load->controller('common/header');
		$data['column_left'] = $this->load->controller('common/column_left');
		$data['footer'] = $this->load->controller('common/footer');

		$this->response->setOutput($this->load->view('extension/ocn_privacy/privacy/privacy_text', $data));
	}


	/**
	 * Event: before a controller that talks to opencart.com. Pages get a notice, AJAX calls a JSON error.
	 *
	 * @param string            $route
	 * @param array<int, mixed> $args
	 *
	 * @return void
	 */
	public function block(string &$route, array &$args): void {
		if (!$this->isBlocked()) {
			return;
		}

		$pos = strrpos($route, '.');
		$method = $pos !== false ? substr($route, $pos + 1) : 'index';

		$route = 'extension/ocn_privacy/privacy/privacy.' . (in_array($method, ['index', 'info'], true) ? 'notice' : 'error');
	}

	/**
	 * Event: before the promotion block of the extension lists.
	 *
	 * @param string            $route
	 * @param array<int, mixed> $args
	 *
	 * @return void
	 */
	public function promotion(string &$route, array &$args): void {
		if ($this->isBlocked()) {
			$route = 'extension/ocn_privacy/privacy/privacy.nothing';
		}
	}

	/**
	 * Page shown instead of a page that loads data from opencart.com.
	 *
	 * @return void
	 */
	public function notice(): void {
		$this->load->language('extension/ocn_privacy/privacy/privacy');

		$this->document->setTitle($this->language->get('text_notice_title'));

		$data['breadcrumbs'] = [];

		$data['breadcrumbs'][] = [
			'text' => $this->language->get('text_home'),
			'href' => $this->url->link('common/dashboard', 'user_token=' . $this->session->data['user_token'])
		];

		$data['text_notice'] = sprintf($this->language->get('text_notice'), $this->url->link('extension/ocn_privacy/privacy/privacy', 'user_token=' . $this->session->data['user_token']));

		$data['header'] = $this->load->controller('common/header');
		$data['column_left'] = $this->load->controller('common/column_left');
		$data['footer'] = $this->load->controller('common/footer');

		$this->response->setOutput($this->load->view('extension/ocn_privacy/privacy/privacy_notice', $data));
	}

	/**
	 * Answer to an AJAX call that would go to opencart.com.
	 *
	 * @return void
	 */
	public function error(): void {
		$this->load->language('extension/ocn_privacy/privacy/privacy');

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode(['error' => $this->language->get('error_blocked')]));
	}

	/**
	 * Event: after the dashboard template. A warning above the widgets if foreign counters are found.
	 *
	 * @param string               $route
	 * @param array<string, mixed> $data
	 * @param string               $output
	 *
	 * @return void
	 */
	public function dashboard(string &$route, array &$data, string &$output): void {
		$alert = $this->getCountersAlert();

		if ($alert === '') {
			return;
		}

		// The second container-fluid of #content holds the widgets, the first one the page header.
		$start = strpos($output, 'id="content"');
		$first = $start !== false ? strpos($output, '<div class="container-fluid">', $start) : false;
		$second = $first !== false ? strpos($output, '<div class="container-fluid">', $first + 1) : false;

		if ($second !== false) {
			$position = $second + strlen('<div class="container-fluid">');

			$output = substr_replace($output, $alert, $position, 0);
		}
	}

	/**
	 * Event: after the list of analytics extensions. The same warning above the list.
	 *
	 * @param string               $route
	 * @param array<string, mixed> $data
	 * @param string               $output
	 *
	 * @return void
	 */
	public function analytics(string &$route, array &$data, string &$output): void {
		$output = $this->getCountersAlert(true) . $output;
	}

	/**
	 * Warning about foreign counters, or an empty string.
	 *
	 * @param bool $always_info in the analytics list, say what is checked even if nothing is found
	 *
	 * @return string
	 */
	private function getCountersAlert(bool $always_info = false): string {
		if (!$this->config->get('other_privacy_status') || !$this->user->hasPermission('access', 'extension/ocn_privacy/privacy/privacy')) {
			return '';
		}

		$this->load->language('extension/ocn_privacy/privacy/privacy', 'ocn_privacy');

		$counters = $this->getForeignCounters();
		$link = $this->url->link('extension/ocn_privacy/privacy/privacy', 'user_token=' . $this->session->data['user_token']);

		if ($counters) {
			$services = array_unique(array_column($counters, 'service'));

			return '<div class="alert alert-warning"><i class="fa-solid fa-triangle-exclamation"></i> ' . sprintf($this->language->get('ocn_privacy_text_counters_alert'), htmlspecialchars(implode(', ', $services), ENT_QUOTES, 'UTF-8'), $link) . '</div>';
		}

		if ($always_info) {
			return '<div class="alert alert-info"><i class="fa-solid fa-circle-info"></i> ' . sprintf($this->language->get('ocn_privacy_text_counters_hint'), $link) . '</div>';
		}

		return '';
	}

	/**
	 * Foreign counters on the storefront, checked once a day.
	 *
	 * @param bool $refresh check now
	 *
	 * @return array<int, array{service:string, source:string}>
	 */
	private function getForeignCounters(bool $refresh = false): array {
		$counters = $refresh ? null : $this->cache->get('ocn_privacy.counters');

		if (!is_array($counters)) {
			$this->load->model('extension/ocn_privacy/privacy/privacy');

			$counters = $this->model_extension_ocn_privacy_privacy_privacy->getForeignCounters();

			$this->cache->set('ocn_privacy.counters', $counters, 86400);
		}

		return $counters;
	}

	/**
	 * Empty promotion block.
	 *
	 * @return string
	 */
	public function nothing(): string {
		return '';
	}

	/**
	 * @return bool
	 */
	private function isBlocked(): bool {
		return (bool)$this->config->get('other_privacy_status') && !$this->config->get('other_privacy_opencart');
	}

	/**
	 * Forms with the consent checkbox: code => name.
	 *
	 * @return array<string, string>
	 */
	private function getForms(): array {
		$forms = [];

		foreach (array_keys($this->getPackageConfig()['ocn_privacy_consent_forms']) as $code) {
			$forms[$code] = $this->language->get('text_form_' . $code);
		}

		return $forms;
	}

	/**
	 * @return array<string, string>
	 */
	private function getFilter(): array {
		$filter = [];

		foreach (['filter_customer', 'filter_form', 'filter_date_from', 'filter_date_to'] as $key) {
			$filter[$key] = isset($this->request->get[$key]) ? trim((string)$this->request->get[$key]) : '';
		}

		foreach (['filter_date_from', 'filter_date_to'] as $key) {
			if ($filter[$key] !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $filter[$key])) {
				$filter[$key] = '';
			}
		}

		return $filter;
	}

	/**
	 * @param array<string, string> $filter
	 *
	 * @return string
	 */
	private function getFilterUrl(array $filter): string {
		$url = '';

		foreach ($filter as $key => $value) {
			if ($value !== '') {
				$url .= '&' . $key . '=' . urlencode(html_entity_decode($value, ENT_QUOTES, 'UTF-8'));
			}
		}

		return $url;
	}

	/**
	 * Events, forms and default settings, shared with the storefront and the release build.
	 *
	 * @return array<string, mixed>
	 */
	private function getPackageConfig(): array {
		$_ = [];

		require(dirname(__DIR__, 3) . '/system/config/privacy.php');

		return $_;
	}
}
