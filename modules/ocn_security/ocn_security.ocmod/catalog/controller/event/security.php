<?php
namespace Opencart\Catalog\Controller\Extension\OcnSecurity\Event;

class Security extends \Opencart\System\Engine\Controller {
	private const WINDOW = 900;
	private const IP_LIMIT = 20;
	private const EMAIL_LIMIT = 3;

	public function before(string &$route, array &$args): void {
		if (strcasecmp($route, 'account/forgotten.confirm') === 0 && !$this->customer->isLogged()) {
			$route = 'extension/ocn_security/event/security.confirm';
		}
	}

	public function confirm(): void {
		$this->load->language('extension/ocn_security/event/security');
		$this->response->addHeader('Content-Type: application/json');
		$this->response->addHeader('Cache-Control: no-store');

		$value = $this->request->post['email'] ?? '';
		$email = is_string($value) ? trim(html_entity_decode($value, ENT_QUOTES, 'UTF-8')) : '';

		if (strlen($email) > 96 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
			$this->response->setOutput(json_encode(['error' => $this->language->get('error_ocn_email')]));
			return;
		}

		$this->session->data['success'] = $this->language->get('text_ocn_reset_requested');
		$this->response->setOutput(json_encode([
			'redirect' => $this->url->link('account/login', 'language=' . $this->config->get('config_language'), true)
		]));

		// On FPM finish the storefront response before doing any lookup or SMTP work.
		if (function_exists('fastcgi_finish_request')) {
			register_shutdown_function(function () use ($email): void {
				fastcgi_finish_request();
				$this->deliver($email);
			});
		} else {
			$start = hrtime(true);
			$this->deliver($email);
			// Best effort on synchronous servers. Slow SMTP can exceed this floor.
			usleep(max(0, 400000 - (int)((hrtime(true) - $start) / 1000)));
		}
	}

	private function deliver(string $email): void {
		// Do not let transport warnings or extension output alter the JSON response.
		$level = ob_get_level();
		ob_start();
		try {
			$ip = $this->request->server['REMOTE_ADDR'] ?? '';
			if (!$this->allow('ip', $ip, self::IP_LIMIT) || !$this->allow('email', strtolower($email), self::EMAIL_LIMIT)) {
				return;
			}

			$this->load->model('account/customer');
			$customer = $this->model_account_customer->getCustomerByEmail($email);

			if ($customer) {
				$this->model_account_customer->addToken((int)$customer['customer_id'], 'password', oc_token(40));
			}
		} catch (\Throwable $e) {
			$this->log->write('OCN Security: password reset processing failed (' . get_class($e) . ').');
		} finally {
			while (ob_get_level() > $level && ob_end_clean()) {
			}
		}
	}

	// Bounded number of files, shared across sessions. Hold the lock through read/update.
	private function allow(string $type, string $value, int $limit): bool {
		$key = hash('sha256', $this->config->get('config_store_id') . ':' . $type . ':' . $value);
		$file = fopen(DIR_CACHE . 'ocn-reset-' . substr($key, 0, 2) . '.json', 'c+');
		if (!$file) {
			throw new \RuntimeException('Cannot open reset counters');
		}

		try {
			if (!flock($file, LOCK_EX)) {
				throw new \RuntimeException('Cannot lock reset counters');
			}

			$now = time();
			$rows = json_decode(stream_get_contents($file), true) ?: [];
			foreach ($rows as $id => $times) {
				$rows[$id] = array_values(array_filter($times, static fn($t) => $t > $now - self::WINDOW));
				if (!$rows[$id]) {
					unset($rows[$id]);
				}
			}

			if (count($rows[$key] ?? []) >= $limit) {
				return false;
			}

			$rows[$key][] = $now;
			$data = json_encode($rows, JSON_THROW_ON_ERROR);
			if (!rewind($file) || !ftruncate($file, 0) || fwrite($file, $data) !== strlen($data) || !fflush($file)) {
				throw new \RuntimeException('Cannot save reset counters');
			}
			return true;
		} finally {
			fclose($file);
		}
	}
}
