<?php
namespace Opencart\Admin\Model\Extension\OcnPrivacy\Privacy;
/**
 * Class Privacy
 *
 * Consent log of the processing of personal data. The tables are kept when the extension is
 * uninstalled: the log is the proof of the consents given.
 *
 * @package Opencart\Admin\Model\Extension\OcnPrivacy\Privacy
 */
class Privacy extends \Opencart\System\Engine\Model {
	/**
	 * Install
	 *
	 * The catalog model creates the same tables on first use.
	 *
	 * @return void
	 */
	public function install(): void {
		$this->db->query("CREATE TABLE IF NOT EXISTS `" . DB_PREFIX . "ocn_consent_text` (`consent_text_id` int(11) NOT NULL AUTO_INCREMENT, `information_id` int(11) NOT NULL, `language_id` int(11) NOT NULL, `label` text NOT NULL, `title` varchar(255) NOT NULL, `description` mediumtext NOT NULL, `hash` char(64) NOT NULL, `date_added` datetime NOT NULL, PRIMARY KEY (`consent_text_id`), UNIQUE KEY `hash` (`hash`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");
		$this->db->query("CREATE TABLE IF NOT EXISTS `" . DB_PREFIX . "ocn_consent` (`consent_id` int(11) NOT NULL AUTO_INCREMENT, `consent_text_id` int(11) NOT NULL, `form` varchar(32) NOT NULL, `store_id` int(11) NOT NULL DEFAULT '0', `language_id` int(11) NOT NULL, `customer_id` int(11) NOT NULL DEFAULT '0', `name` varchar(128) NOT NULL, `email` varchar(96) NOT NULL, `telephone` varchar(32) NOT NULL, `ip` varchar(40) NOT NULL, `user_agent` varchar(255) NOT NULL, `date_added` datetime NOT NULL, PRIMARY KEY (`consent_id`), KEY `email` (`email`), KEY `date_added` (`date_added`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");
	}

	/**
	 * Get Consents
	 *
	 * @param array<string, mixed> $data
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public function getConsents(array $data = []): array {
		$sql = "SELECT `c`.*, `ct`.`title` FROM `" . DB_PREFIX . "ocn_consent` `c` LEFT JOIN `" . DB_PREFIX . "ocn_consent_text` `ct` ON (`c`.`consent_text_id` = `ct`.`consent_text_id`)" . $this->getWhere($data) . " ORDER BY `c`.`consent_id` DESC";

		if (isset($data['start']) || isset($data['limit'])) {
			$start = max(0, (int)($data['start'] ?? 0));
			$limit = max(1, (int)($data['limit'] ?? 20));

			$sql .= " LIMIT " . $start . "," . $limit;
		}

		return $this->db->query($sql)->rows;
	}

	/**
	 * Get Total Consents
	 *
	 * @param array<string, mixed> $data
	 *
	 * @return int
	 */
	public function getTotalConsents(array $data = []): int {
		$query = $this->db->query("SELECT COUNT(*) AS `total` FROM `" . DB_PREFIX . "ocn_consent` `c`" . $this->getWhere($data));

		return (int)$query->row['total'];
	}

	/**
	 * Get Consent Text
	 *
	 * @param int $consent_text_id
	 *
	 * @return array<string, mixed>
	 */
	public function getConsentText(int $consent_text_id): array {
		$query = $this->db->query("SELECT * FROM `" . DB_PREFIX . "ocn_consent_text` WHERE `consent_text_id` = '" . (int)$consent_text_id . "'");

		return $query->row;
	}

	/**
	 * Get Foreign Counters
	 *
	 * Foreign counters, pixels and tag managers the storefront may load: enabled analytics extensions
	 * (by their code, settings and files), settings, enabled modules, information pages, templates
	 * edited in Design > Theme Editor and the storefront template files. A service is found by its
	 * script address, an analytics extension also by its code and by Google tag ids in its settings.
	 *
	 * @return array<int, array{service:string, source:string}>
	 */
	public function getForeignCounters(): array {
		$found = [];

		$add = static function (string $service, string $source) use (&$found): void {
			$found[$service . "\n" . $source] = ['service' => $service, 'source' => $source];
		};

		$scan = function (string $text, string $source) use ($add): void {
			foreach ($this->findServices($text) as $service) {
				$add($service, $source);
			}
		};

		// Enabled analytics extensions.
		$analytics = $this->db->query("SELECT `extension`, `code` FROM `" . DB_PREFIX . "extension` WHERE `type` = 'analytics'")->rows;

		foreach ($analytics as $extension) {
			if (!$this->config->get('analytics_' . $extension['code'] . '_status')) {
				continue;
			}

			$source = 'analytics: ' . $extension['extension'] . '/' . $extension['code'];

			foreach (self::EXTENSION_CODES as $pattern => $service) {
				if (preg_match($pattern, $extension['code'])) {
					$add($service, $source);
				}
			}

			$settings = $this->db->query("SELECT `value` FROM `" . DB_PREFIX . "setting` WHERE `code` = 'analytics_" . $this->db->escape($extension['code']) . "'")->rows;

			foreach ($settings as $setting) {
				$scan($setting['value'], $source);

				foreach (self::TAG_IDS as $pattern => $service) {
					if (preg_match($pattern, $setting['value'])) {
						$add($service, $source);
					}
				}
			}

			foreach ($this->getFiles(DIR_EXTENSION . $extension['extension'] . '/catalog', ['php', 'twig', 'js']) as $file) {
				$scan((string)file_get_contents($file), $source);
			}
		}

		// Settings, other than those of analytics extensions.
		$settings = $this->db->query("SELECT `code`, `key`, `value` FROM `" . DB_PREFIX . "setting` WHERE `code` NOT LIKE 'analytics\_%'")->rows;

		foreach ($settings as $setting) {
			$scan($setting['value'], 'setting: ' . $setting['key']);
		}

		// Enabled modules, such as HTML Content.
		foreach ($this->db->query("SELECT `name`, `code`, `setting` FROM `" . DB_PREFIX . "module`")->rows as $module) {
			$setting = json_decode($module['setting'], true);

			if (is_array($setting) && !empty($setting['status'])) {
				$scan(html_entity_decode($module['setting'], ENT_QUOTES, 'UTF-8'), 'module: ' . $module['name'] . ' (' . $module['code'] . ')');
			}
		}

		// Information pages.
		foreach ($this->db->query("SELECT `i`.`information_id`, `id`.`title`, `id`.`description` FROM `" . DB_PREFIX . "information` `i` LEFT JOIN `" . DB_PREFIX . "information_description` `id` ON (`i`.`information_id` = `id`.`information_id`) WHERE `i`.`status` = '1'")->rows as $information) {
			$scan(html_entity_decode((string)$information['description'], ENT_QUOTES, 'UTF-8'), 'information: ' . $information['title']);
		}

		// Templates edited in Design > Theme Editor.
		foreach ($this->db->query("SELECT `route`, `code` FROM `" . DB_PREFIX . "theme` WHERE `status` = '1'")->rows as $theme) {
			$scan(html_entity_decode($theme['code'], ENT_QUOTES, 'UTF-8'), 'theme editor: ' . $theme['route']);
		}

		// Storefront templates: the default theme and the themes and modules of extensions.
		$files = $this->getFiles(DIR_CATALOG . 'view/template', ['twig']);

		foreach (glob(DIR_EXTENSION . '*/catalog/view/template', GLOB_ONLYDIR) ?: [] as $dir) {
			$files = array_merge($files, $this->getFiles($dir, ['twig']));
		}

		foreach ($files as $file) {
			$scan((string)file_get_contents($file), 'template: ' . substr(str_replace('\\', '/', $file), strlen(str_replace('\\', '/', dirname(DIR_APPLICATION))) + 1));
		}

		return array_values($found);
	}

	/**
	 * Script addresses of foreign counters, pixels and tag managers.
	 */
	private const DOMAINS = [
		'googletagmanager.com'          => 'Google Analytics / Tag Manager',
		'google-analytics.com'          => 'Google Analytics / Tag Manager',
		'analytics.google.com'          => 'Google Analytics / Tag Manager',
		'googleadservices.com'          => 'Google Ads',
		'googlesyndication.com'         => 'Google Ads',
		'doubleclick.net'               => 'Google Ads',
		'connect.facebook.net'          => 'Meta Pixel',
		'facebook.com/tr'               => 'Meta Pixel',
		'hotjar.com'                    => 'Hotjar',
		'clarity.ms'                    => 'Microsoft Clarity',
		'bat.bing.com'                  => 'Microsoft Advertising',
		'analytics.tiktok.com'          => 'TikTok Pixel',
		'snap.licdn.com'                => 'LinkedIn Insight Tag',
		'cdn.segment.com'               => 'Segment',
		'mixpanel.com'                  => 'Mixpanel',
		'amplitude.com'                 => 'Amplitude',
		'hs-scripts.com'                => 'HubSpot',
		'hs-analytics.net'              => 'HubSpot',
		'static.cloudflareinsights.com' => 'Cloudflare Web Analytics'
	];

	/**
	 * Codes of analytics extensions for foreign services.
	 */
	private const EXTENSION_CODES = [
		'/google|gtag|^ga4?(_|$)|gtm/i'  => 'Google Analytics / Tag Manager',
		'/facebook|fb_?pixel|meta_?pixel/i' => 'Meta Pixel',
		'/hotjar/i'                      => 'Hotjar',
		'/clarity/i'                     => 'Microsoft Clarity',
		'/tiktok/i'                      => 'TikTok Pixel'
	];

	/**
	 * Google tag ids, looked for only in the settings of analytics extensions.
	 */
	private const TAG_IDS = [
		'/\b(G|UA)-[A-Z0-9]{6,}(-\d+)?\b/' => 'Google Analytics / Tag Manager',
		'/\bGTM-[A-Z0-9]{4,}\b/'           => 'Google Analytics / Tag Manager',
		'/\bAW-\d{6,}\b/'                  => 'Google Ads'
	];

	/**
	 * Services whose script address is in $text.
	 *
	 * @param string $text
	 *
	 * @return array<int, string>
	 */
	private function findServices(string $text): array {
		$services = [];

		if ($text === '' || !preg_match('/[a-z]\.[a-z]/i', $text)) {
			return $services;
		}

		$text = strtolower($text);

		foreach (self::DOMAINS as $domain => $service) {
			if (str_contains($text, $domain)) {
				$services[$service] = $service;
			}
		}

		return array_values($services);
	}

	/**
	 * Files with the given extensions under $dir.
	 *
	 * @param string             $dir
	 * @param array<int, string> $types
	 *
	 * @return array<int, string>
	 */
	private function getFiles(string $dir, array $types): array {
		$files = [];

		if (!is_dir($dir)) {
			return $files;
		}

		foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS)) as $file) {
			if ($file->isFile() && in_array(strtolower($file->getExtension()), $types, true) && $file->getSize() < 1048576) {
				$files[] = $file->getPathname();
			}
		}

		sort($files);

		return $files;
	}

	/**
	 * @param array<string, mixed> $data
	 *
	 * @return string
	 */
	private function getWhere(array $data): string {
		$implode = [];

		if (!empty($data['filter_customer'])) {
			$value = $this->db->escape('%' . (string)$data['filter_customer'] . '%');

			$implode[] = "(`c`.`name` LIKE '" . $value . "' OR `c`.`email` LIKE '" . $value . "' OR `c`.`telephone` LIKE '" . $value . "')";
		}

		if (!empty($data['filter_form'])) {
			$implode[] = "`c`.`form` = '" . $this->db->escape((string)$data['filter_form']) . "'";
		}

		if (!empty($data['filter_date_from'])) {
			$implode[] = "DATE(`c`.`date_added`) >= DATE('" . $this->db->escape((string)$data['filter_date_from']) . "')";
		}

		if (!empty($data['filter_date_to'])) {
			$implode[] = "DATE(`c`.`date_added`) <= DATE('" . $this->db->escape((string)$data['filter_date_to']) . "')";
		}

		return $implode ? " WHERE " . implode(" AND ", $implode) : '';
	}
}
