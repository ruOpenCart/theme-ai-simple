<?php
namespace Opencart\Admin\Controller\Extension\OcnThemeAiSimple\Theme;
use Opencart\System\Library\Extension\OcnThemeAiSimple\HomeLayout;
require_once DIR_EXTENSION . 'ocn_theme_ai_simple/system/library/home_layout.php';
use Opencart\System\Library\Extension\OcnThemeAiSimple\Notice;
use Opencart\System\Library\Extension\OcnThemeAiSimple\LinkedVariants;
use Opencart\System\Library\Extension\OcnThemeAiSimple\ProductTabs;
use Opencart\System\Library\Extension\OcnThemeAiSimple\ProductDocuments;
use Opencart\System\Library\Extension\OcnThemeAiSimple\CheckoutFields;
use Opencart\System\Library\Extension\OcnThemeAiSimple\StyleSettings;
use Opencart\System\Library\Extension\OcnThemeAiSimple\DesignSettings;
use Opencart\System\Library\Extension\OcnThemeAiSimple\ThemePackage;
use Opencart\System\Library\Extension\OcnThemeAiSimple\ThemeRelease;
use Opencart\System\Library\Extension\OcnThemeAiSimple\ThemeVersion;

require_once DIR_EXTENSION . 'ocn_theme_ai_simple/system/library/checkout_fields.php';
require_once DIR_EXTENSION . 'ocn_theme_ai_simple/system/library/style_settings.php';
require_once DIR_EXTENSION . 'ocn_theme_ai_simple/system/library/design_settings.php';
require_once DIR_EXTENSION . 'ocn_theme_ai_simple/system/library/notice.php';
require_once DIR_EXTENSION . 'ocn_theme_ai_simple/system/library/linked_variants.php';
require_once DIR_EXTENSION . 'ocn_theme_ai_simple/system/library/product_tabs.php';
require_once DIR_EXTENSION . 'ocn_theme_ai_simple/system/library/theme_version.php';
require_once DIR_EXTENSION . 'ocn_theme_ai_simple/system/library/theme_package.php';
class AiSimple extends \Opencart\System\Engine\Controller {
	private const THEME_CODE = 'ai_simple';

	private const CORE_THEME = 'basic';
	private const MENU_EVENT = 'ocn_ai_simple_admin_menu';
	private const ROUTE = 'extension/ocn_theme_ai_simple/theme/ai_simple';

	private const PALETTE = [
		'accent'        => '#1059c9',
		'light_bg'      => '#ffffff',
		'light_surface' => '#ffffff',
		'light_text'    => '#13243f',
		'dark_bg'       => '#080a0c',
		'dark_surface'  => '#1e2a3c',
		'dark_text'     => '#eff5ff'
	];

	public function index(): void {
		$this->load->language('extension/ocn_theme_ai_simple/theme/ai_simple');

		$this->document->setTitle($this->language->get('heading_title'));
		$view = DIR_EXTENSION . 'ocn_theme_ai_simple/admin/view/';
		$this->document->addStyle('../extension/ocn_theme_ai_simple/catalog/view/stylesheet/typefaces.css?v=' . filemtime(DIR_EXTENSION . 'ocn_theme_ai_simple/catalog/view/stylesheet/typefaces.css'));
		$this->document->addStyle('../extension/ocn_theme_ai_simple/admin/view/stylesheet/ai_simple.css?v=' . filemtime($view . 'stylesheet/ai_simple.css'));
		$this->load->language('extension/ocn_theme_ai_simple/component/preview_panel');
		$preview = dirname(__DIR__, 2) . '/view/';
		$this->document->addStyle('../extension/ocn_theme_ai_simple/admin/view/stylesheet/preview-panel.css?v=' . filemtime($preview . 'stylesheet/preview-panel.css'));
		$data['preview_version'] = filemtime($preview . 'javascript/preview-panel.js');
		$data['palette_version'] = filemtime($view . 'javascript/palette.js');
		$data['theme_version'] = ThemeVersion::get();
		$data['php_version'] = PHP_VERSION;
		$manifest = json_decode((string)file_get_contents(DIR_EXTENSION . 'ocn_theme_ai_simple/install.json'), true);
		$compatibility = ThemePackage::compatibility(is_array($manifest) ? $manifest : [], VERSION, PHP_VERSION);
		$data['opencart_version'] = VERSION;
		$data['opencart_minimum'] = $compatibility['opencart_min'];
		$data['opencart_tested'] = implode(', ', $compatibility['opencart_tested']);
		$kit = json_decode((string)@file_get_contents(DIR_EXTENSION . 'ocn_theme_ai_simple/system/library/kit/kit.json'), true);
		$data['kit_version'] = $kit['version'] ?? '';
		$data['theme_prerelease'] = str_contains(explode('+', $data['theme_version'])[0], '-');
		$data['core_status'] = match (true) {
			$compatibility['status'] === 'invalid' => 'unknown',
			!preg_match('/^\d+\.\d+\.\d+\.\d+$/D', VERSION) => 'untested',
			version_compare(VERSION, $compatibility['opencart_min'], '<') => 'below',
			in_array(VERSION, $compatibility['opencart_tested'], true) => 'tested',
			default => 'untested'
		};
		$data['php_status'] = $compatibility['status'] === 'invalid' ? 'unknown'
			: (version_compare(PHP_VERSION, $compatibility['php_min'], '<') ? 'below' : 'ok');
		$data['php_minimum'] = $compatibility['php_min'];
		$data['php_recommended'] = '8.3+';
		$query = 'user_token=' . $this->session->data['user_token'];
		$data['download_fonts'] = $this->url->link(self::ROUTE . '.downloadFonts', $query);
		$data['check_update'] = $this->url->link(self::ROUTE . '.checkUpdate', $query);
		$data += $this->extracted($query);
		$data['apply_update'] = $this->url->link(self::ROUTE . '.applyUpdate', $query);

		if (isset($this->request->get['store_id'])) {
			$store_id = (int)$this->request->get['store_id'];
		} else {
			$store_id = 0;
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
			'href' => $this->url->link('extension/ocn_theme_ai_simple/theme/ai_simple', 'user_token=' . $this->session->data['user_token'] . '&store_id=' . $store_id)
		];

		$data['save'] = $this->url->link('extension/ocn_theme_ai_simple/theme/ai_simple.save', 'user_token=' . $this->session->data['user_token'] . '&store_id=' . $store_id);
		$data['back'] = $this->url->link('marketplace/extension', 'user_token=' . $this->session->data['user_token'] . '&type=theme');

		$this->load->model('setting/setting');

		$setting_info = $this->model_setting_setting->getSetting('theme_ai_simple', $store_id);
		$design = $this->designSettings();
		$data['design_labels'] = json_decode($this->language->get('design_ui'), true);
		$data['design_stores'] = $this->designStores($store_id);
		$data['design_url'] = $this->url->link(self::ROUTE . '.design', 'user_token=' . $this->session->data['user_token'] . '&store_id=' . $store_id);
		$data['design_config'] = [
			'format' => DesignSettings::FORMAT,
			'version' => $data['theme_version'],
			'rules' => $design->rules(),
			'storefronts' => DesignSettings::storefrontDesigns(),
			'library' => $this->designLibrary($store_id),
			'previous' => $setting_info['theme_ai_simple_previous_design'] ?? null
		];
		$data['design_js'] = filemtime($view . 'javascript/designs.js');

		if (isset($setting_info['theme_ai_simple_status'])) {
			$data['theme_ai_simple_status'] = $setting_info['theme_ai_simple_status'];
		} else {
			$data['theme_ai_simple_status'] = '';
		}

		$data['theme_ai_simple_default'] = $this->model_setting_setting->getValue('config_theme', $store_id) === self::THEME_CODE;
		$data['theme_ai_simple_light_js'] = $setting_info['theme_ai_simple_light_js'] ?? '1';
		$data['theme_ai_simple_webp'] = $setting_info['theme_ai_simple_webp'] ?? '1';
		$data['landing_map'] = $setting_info['theme_ai_simple_landings'] ?? [];
		$this->load->model('setting/module');
		$data['landing_modules'] = $this->model_setting_module->getModulesByCode('opencart.featured');
		$this->load->model('catalog/information');
		$data['landing_pages'] = $this->model_catalog_information->getInformations();
		$data['theme_ai_simple_seo'] = $setting_info['theme_ai_simple_seo'] ?? '1';

		$data['theme_ai_simple_footer_layout'] = StyleSettings::footerLayout($setting_info['theme_ai_simple_footer_layout'] ?? null);
		$data['theme_ai_simple_header_layout'] = StyleSettings::headerLayout($setting_info['theme_ai_simple_header_layout'] ?? null);
		$sticky = $setting_info['theme_ai_simple_menu_sticky'] ?? null;
		// The header menu and the catalogue button belong to the standalone ocn_menu_builder package.
		$menu_route = 'extension/ocn_menu_builder/module/menu_builder';
		$this->load->model('setting/extension');
		$menu = $this->model_setting_extension->getExtensionByCode('module', 'menu_builder');
		if (($menu['extension'] ?? '') === 'ocn_menu_builder' && $this->user->hasPermission('access', $menu_route)) {
			$data['menu_builder_link'] = $this->url->link($menu_route, $query . '&store_id=' . $store_id);
		}
		$data['header_pin'] = $setting_info['theme_ai_simple_header_pin'] ?? 'none';
		$data['mega_style'] = $setting_info['theme_ai_simple_mega_style'] ?? 'classic';
		$data['phone_tree'] = (int)($setting_info['theme_ai_simple_phone_tree'] ?? 0);
		$data['phone_layout'] = $setting_info['theme_ai_simple_phone_layout'] ?? 'inherit';
		if (isset($data['menu_builder_link'])) {
			$this->load->model('extension/ocn_menu_builder/menu_tree');
			$data['phone_choices'] = $this->model_extension_ocn_menu_builder_menu_tree->menus($store_id);
		}
		$data['theme_ai_simple_show_preferences'] = (string)($setting_info['theme_ai_simple_show_preferences'] ?? '1') === '1';
		$data['theme_ai_simple_menu_sticky'] = ($sticky === null || $sticky === '' || (string)$sticky === '1') ? '1' : '0';

		$data += StyleSettings::read($setting_info);
		$data['loading'] = StyleSettings::loading($setting_info['theme_ai_simple_loading'] ?? []);
		$data['loading_effects'] = StyleSettings::LOADING_EFFECTS;
		$data['spinner_sizes'] = StyleSettings::SPINNER_SIZES;
		$data['loading_styles'] = StyleSettings::LOADING_STYLES;
		$data['loading_ranges'] = StyleSettings::LOADING_RANGES;
		$data['ocn_top_nav'] = StyleSettings::topNav($setting_info['theme_ai_simple_top_nav'] ?? []);
		$data['ocn_top_links'] = StyleSettings::topLinks($setting_info['theme_ai_simple_top_links'] ?? []);
		$data['back_top'] = StyleSettings::backTop($setting_info['theme_ai_simple_back_top'] ?? []);
		$data['back_top_icons'] = StyleSettings::BACK_TOP_ICONS;
		$data['back_top_sizes'] = StyleSettings::BACK_TOP_SIZES;
		$this->load->model('tool/image');
		$data['back_top_placeholder'] = $this->model_tool_image->resize('no_image.png', 96, 96);
		$data['back_top_thumb'] = $data['back_top']['image'] ? $this->model_tool_image->resize($data['back_top']['image'], 96, 96) : '';
		$data['back_top']['image'] = html_entity_decode($data['back_top']['image'], ENT_QUOTES, 'UTF-8');
		$data['theme_ai_simple_user_settings'] = $data['ocn_user_settings'];

		$full_width = $setting_info['theme_ai_simple_menu_full_width'] ?? null;
		$data['theme_ai_simple_menu_full_width'] = ((string)$full_width === '1') ? '1' : '0';
		foreach (['style', 'desktop', 'phone'] as $key) {
			$data['catalog_design'][$key] = $setting_info['theme_ai_simple_catalog_design'][$key] ?? ($key === 'style' ? 'classic' : 'grid');
		}
		$data['catalog_max_columns'] = StyleSettings::CATALOG_COLUMNS;
		$data['catalog_columns'] = StyleSettings::catalogColumns($setting_info['theme_ai_simple_catalog_columns'] ?? []);
		$data['checkout_optional'] = CheckoutFields::OPTIONAL;
		$data['checkout_fields'] = CheckoutFields::normalize($setting_info['theme_ai_simple_checkout'] ?? null);
		$data['scope_options']['category'] = $this->db->query("SELECT d.category_id AS id, d.name FROM " . DB_PREFIX . "category_description d JOIN " . DB_PREFIX . "category_to_store s ON s.category_id=d.category_id WHERE s.store_id=" . (int)$store_id . " AND d.language_id=" . (int)$this->config->get('config_language_id') . " ORDER BY d.name, d.category_id")->rows;
		$data['scope_options']['manufacturer'] = $this->db->query("SELECT m.manufacturer_id AS id, m.name FROM " . DB_PREFIX . "manufacturer m JOIN " . DB_PREFIX . "manufacturer_to_store s ON s.manufacturer_id=m.manufacturer_id WHERE s.store_id=" . (int)$store_id . " ORDER BY m.name, m.manufacturer_id")->rows;
		$data['scope_items'] = $setting_info['theme_ai_simple_scopes'] ?? [];
		$this->load->model('tool/image');
		$data['studio_images'] = [];
		foreach ($this->db->query("SELECT p.image FROM " . DB_PREFIX . "product p JOIN " . DB_PREFIX . "product_to_store s ON p.product_id=s.product_id WHERE s.store_id=" . (int)$store_id . " AND p.status=1 AND p.image<>'' ORDER BY p.product_id LIMIT 4")->rows as $sample) {
			$data['studio_images'][] = $this->model_tool_image->resize($sample['image'], 120, 90);
		}
		$data['home_finish'] = HomeLayout::finish($setting_info['theme_ai_simple_home'] ?? []);
		$data['finish_choices'] = HomeLayout::FINISH;
		$data['layout_sections'] = HomeLayout::sections($setting_info['theme_ai_simple_layout_sections'] ?? []);
		foreach (HomeLayout::PAGES as $type => $keys) {
			$data['page_layouts'][$type] = HomeLayout::page($type, $setting_info['theme_ai_simple_pages'][$type] ?? []);
		}
		$this->load->model('extension/ocn_theme_ai_simple/theme/integrations');
		$data['home_integrations'] = $this->model_extension_ocn_theme_ai_simple_theme_integrations->inventory($store_id, $this->session->data['user_token']);
		$active = [];
		foreach ($data['home_integrations'] as $component) {
			if ($component['state'] === 'enabled') $active[$component['extension']] = true;
		}
		// Quick Order 1.11.0 declines third-party totals instead of ignoring their discounts.
		$data['quick_order_totals'] = isset($active['ocn_quick_order']) && (isset($active['ocn_gifts']) || isset($active['ocn_bundles']));
		$theme_seo = (string)($setting_info['theme_ai_simple_seo'] ?? '1') !== '0';
		$data['integration_seo'] = isset($active['ocn_seo']) ? ($theme_seo ? 'combined' : 'module') : ($theme_seo ? 'theme' : 'off');
		$data['integration_cookie'] = isset($active['ocn_privacy']) && is_file(DIR_EXTENSION . 'ocn_privacy/catalog/controller/other/cookie.php') ? 'module' : 'theme';
		$data['integration_sales_count'] = count(array_filter($data['home_integrations'], static fn(array $row): bool => $row['sales']));
		$data['integration_js'] = filemtime($view . 'javascript/integrations.js');

		$data['home_enabled'] = $setting_info['theme_ai_simple_home']['enabled'] ?? 0;
		$data['home_blocks'] = HomeLayout::blocks($this->db, $store_id, (int)$this->config->get('config_layout_id'), $setting_info['theme_ai_simple_home'] ?? []);
		$data['buy_info'] = $setting_info['theme_ai_simple_buy_info'] ?? [];
		$data['stock_groups'] = $this->db->query("SELECT attribute_group_id, name FROM " . DB_PREFIX . "attribute_group_description WHERE language_id=" . (int)$this->config->get('config_language_id') . " ORDER BY name")->rows;
		$data['product_design'] = $setting_info['theme_ai_simple_product_design'] ?? 'classic';
		$data['gallery_layout'] = $setting_info['theme_ai_simple_gallery_layout'] ?? 'standard';
		$video_lines = [];
		foreach ((array)($setting_info['theme_ai_simple_product_video'] ?? []) as $id => $media) {
			$video_lines[] = $id . ' | ' . $media['video'] . (!empty($media['captions']) ? ' | ' . $media['captions'] : '');
		}
		$data['product_video'] = implode("\n", $video_lines);
		$data['catalog_pagination'] = $setting_info['theme_ai_simple_catalog_pagination'] ?? 'pages';
		$data['catalog_filter_mode'] = ($setting_info['theme_ai_simple_catalog_filter_mode'] ?? '') === 'standard' ? 'standard' : 'combined';
		$this->load->model('localisation/language');
		$data['notice_languages'] = $this->model_localisation_language->getLanguages();
		$data['badge_orders'] = StyleSettings::BADGE_ORDERS;
		$data['product_settings'] = StyleSettings::product($setting_info['theme_ai_simple_product'] ?? []);
		$data['card_view'] = $setting_info['theme_ai_simple_card_view'] ?? 'classic';
		$data['search_recent'] = !empty($setting_info['theme_ai_simple_search_recent']);
		$data['card_parts'] = StyleSettings::cardParts($setting_info['theme_ai_simple_card'] ?? []);
		$data['mobile_nav'] = StyleSettings::mobileNav($setting_info['theme_ai_simple_mobile'] ?? []);
		$data['product_progress_default'] = StyleSettings::PRODUCT_PROGRESS_COLOR;
		$variants = $setting_info['theme_ai_simple_variants'] ?? [];
		$data['variants_json'] = json_encode($variants, JSON_UNESCAPED_UNICODE);
		$data['variant_names'] = json_encode($this->variantNames($variants), JSON_UNESCAPED_UNICODE);
		$data['variant_autocomplete'] = $this->url->link('catalog/product.autocomplete', 'user_token=' . $this->session->data['user_token']);
		$data['variants_version'] = filemtime($view . 'javascript/linked-variants.js');
		$bundles = $setting_info['theme_ai_simple_bundles'] ?? [];
		$data['bundles_json'] = json_encode($bundles);
		$data['bundle_names'] = json_encode($this->bundleNames($store_id, $bundles), JSON_UNESCAPED_UNICODE);
		$data['bundles_version'] = filemtime($view . 'javascript/bundles.js');
		$tabs = ProductTabs::read($setting_info['theme_ai_simple_tabs'] ?? null, $data['product_settings']);
		$data['product_tabs_language'] = (int)$this->config->get('config_language_id');
		$data['product_tabs_limit'] = floor(ProductDocuments::maxBytes() / 1048576 * 100) / 100;
		$data['product_tabs_json'] = json_encode($tabs, JSON_UNESCAPED_UNICODE);
		$data['product_tabs_names'] = json_encode($this->tabNames($store_id, $tabs), JSON_UNESCAPED_UNICODE);
		$data['product_tabs_version'] = filemtime($view . 'javascript/product-tabs.js');
		foreach (['search', 'matches', 'upload'] as $operation) {
			$data['product_tabs_' . $operation] = $this->url->link(self::ROUTE . '.tab' . ucfirst($operation), $query . '&store_id=' . $store_id);
		}
		$notice = $setting_info['theme_ai_simple_notice'] ?? [];
		$data['notice'] = (is_array($notice) ? $notice : []) + Notice::DEFAULTS;
		foreach ($data['notice_languages'] as $language) {
			$id = $language['language_id'];
			foreach (['text', 'link'] as $key) {
				$value = $data['notice']['description'][$id][$key] ?? '';
				$data['notice_values'][$id][$key] = is_string($value) ? html_entity_decode($value, ENT_QUOTES, 'UTF-8') : '';
			}
		}

		$data['palette_defaults'] = self::PALETTE;
		$data['palette'] = $this->paletteOverrides($setting_info['theme_ai_simple_palette'] ?? []) + self::PALETTE;

		$presets = $this->palettePresets();
		$choices = $presets + ['custom' => $data['palette']['accent']];
		$data['palette_choices'] = [];

		foreach ($choices as $id => $color) {
			$data['palette_choices'][] = [
				'id'    => $id,
				'name'  => $this->language->get('text_palette_' . $id),
				'color' => $color
			];
		}

		$data['palette_default'] = $this->paletteDefault($setting_info['theme_ai_simple_palette_default'] ?? '', $choices);
		$data['palette_allowed'] = $this->allowedValues($setting_info['theme_ai_simple_palette_allowed'] ?? array_keys($presets), array_keys($choices));

		$history_view = DIR_EXTENSION . 'ocn_theme_ai_simple/admin/view/';
		$this->load->language('extension/ocn_theme_ai_simple/component/settings_history');
		$data['settings_history_url'] = $this->url->link('extension/ocn_theme_ai_simple/theme/ai_simple.settingsHistory', 'user_token=' . $this->session->data['user_token']);
		$data['settings_history_version'] = filemtime($history_view . 'javascript/settings-history.js');
		$this->document->addStyle('../extension/ocn_theme_ai_simple/admin/view/stylesheet/settings-history.css?v=' . filemtime($history_view . 'stylesheet/settings-history.css'));
		$data['store_id'] = $store_id;

		$data['ocn_notice'] = (require DIR_EXTENSION . 'ocn_theme_ai_simple/system/library/kit/notice.php')((string)$this->config->get('config_language_admin'));
		$data['header'] = $this->load->controller('common/header');
		$data['column_left'] = $this->load->controller('common/column_left');
		$data['footer'] = $this->load->controller('common/footer');

		$this->response->setOutput($this->load->view('extension/ocn_theme_ai_simple/theme/ai_simple', $data));
	}

	/** Modules that left the theme for standalone packages: say what is still waiting for them. */
	private function extracted(string $query): array {
		$this->load->model('extension/ocn_theme_ai_simple/extracted');
		$model = $this->model_extension_ocn_theme_ai_simple_extracted;
		$model->release();
		$installer = $this->url->link('marketplace/installer', $query);
		$modules = $this->url->link('marketplace/extension', $query . '&type=module');
		$data = ['extracted' => []];

		foreach ($model->pending() as $item) {
			// Modules without instances wait for the package with their store settings and tables only.
			$state = $item['instances'] || $item['layouts'] ? $item['state'] : 'store_' . $item['state'];
			$message = sprintf($this->language->get('text_extracted_' . $state), $this->language->get('text_extracted_' . $item['code']),
				$item['package'], $item['instances'], $item['layouts'], $installer, $modules);

			if ($item['settings']) {
				$message .= ' ' . $this->language->get($item['code'] === 'menu_builder' ? 'text_extracted_menu_settings' : 'text_extracted_' . $item['code'] . '_settings');
			}

			$data['extracted'][] = $message;
		}

		$data['extracted_security'] = $model->securityInstalled() ? '' : sprintf($this->language->get('text_extracted_security'), $installer);
		$privacy = $model->privacyPending();
		$data['extracted_privacy'] = $privacy === null ? '' : sprintf($this->language->get('text_extracted_privacy'), $privacy, $installer,
			$this->url->link('marketplace/extension', $query . '&type=other'));
		$data['extracted_search'] = $model->searchInstalled() ? '' : sprintf($this->language->get('text_extracted_search'), $installer,
			$this->url->link('marketplace/extension', $query . '&type=other'));

		return $data;
	}

	public function downloadFonts(): void {
		if (!$this->user->hasPermission('access', self::ROUTE)) {
			$this->response->addHeader('HTTP/1.1 403 Forbidden');
			$this->response->setOutput('Forbidden');
			return;
		}

		$view = DIR_EXTENSION . 'ocn_theme_ai_simple/catalog/view/';
		$path = null;
		try {
			if (!class_exists(\ZipArchive::class) || !is_writable(DIR_CACHE)) {
				throw new \RuntimeException();
			}
			$path = tempnam(DIR_CACHE, 'ai-fonts-');
			$zip = new \ZipArchive();
			if (!$path || $zip->open($path, \ZipArchive::OVERWRITE) !== true) {
				throw new \RuntimeException();
			}

			$css = 'stylesheet/typefaces.css';
			$files = [$css];
			foreach (['golos-text', 'manrope', 'lora'] as $family) {
				$files[] = "webfonts/$family-OFL.txt";
				foreach (['latin', 'cyrillic'] as $subset) {
					$files[] = "webfonts/$family-$subset-wght-normal.woff2";
				}
			}
			// Only include bundled subsets referenced by the stylesheet, never arbitrary paths.
			preg_match_all('~\.\./(webfonts/(?:golos-text|manrope|lora)-[a-z-]+-wght-normal\.woff2)~', file_get_contents($view . $css), $matches);
			foreach (array_unique(array_merge($files, $matches[1])) as $file) {
				if (!is_file($view . $file) || !is_readable($view . $file) || !$zip->addFile($view . $file, $file)) {
					throw new \RuntimeException();
				}
			}
			if (!$zip->close() || !($content = file_get_contents($path))) {
				throw new \RuntimeException();
			}
			$this->response->setCompression(0);
			$this->response->addHeader('Content-Type: application/zip');
			$this->response->addHeader('Content-Disposition: attachment; filename="ai-simple-fonts.zip"');
			$this->response->addHeader('Cache-Control: private, no-store');
			$this->response->setOutput($content);
		} catch (\Throwable $e) {
			$this->response->addHeader('HTTP/1.1 500 Internal Server Error');
			$this->response->setOutput('Font archive unavailable');
		} finally {
			unset($zip);
			if ($path && is_file($path)) {
				unlink($path);
			}
		}
	}

	public function checkUpdate(): void {
		$this->release(false);
	}

	public function applyUpdate(): void {
		$this->release(true);
	}

	private function release(bool $install): void {
		$this->load->language(self::ROUTE);
		$json = ['error' => $this->language->get('error_release_request')];

		if ($this->request->server['REQUEST_METHOD'] === 'POST' && $this->user->hasPermission('access', self::ROUTE) && (!$install || $this->user->hasPermission('modify', self::ROUTE))) {
			try {
				$json = $this->releaseResult($install);
			} catch (\Throwable $error) {
				$this->log->write('AI Simple update: ' . $error->getMessage());
				$json = ['error' => $this->language->get($install ? 'error_release_install' : 'error_release_check')];
			}
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	private function riskAcknowledged(): bool {
		return ($this->request->server['REQUEST_METHOD'] ?? '') === 'POST'
			&& ($this->request->post['ocn_risk_ack'] ?? null) === '1';
	}

	private function releaseResult(bool $install): array {
		if ($install && !$this->riskAcknowledged()) {
			return ['error' => $this->language->get('error_risk_ack')];
		}
		require_once DIR_EXTENSION . 'ocn_theme_ai_simple/system/library/theme_release.php';
		$current = ThemeVersion::get();
		if (!$current) {
			throw new \RuntimeException('Missing theme version');
		}

		$catalog = ThemeRelease::catalog();
		$modify = $this->user->hasPermission('modify', self::ROUTE);
		$writable = false;
		if ($modify && !$catalog['limited']) {
			$this->load->model('extension/ocn_theme_ai_simple/theme/update');
			$writable = $this->model_extension_ocn_theme_ai_simple_theme_update->canUpdate();
		}

		$pending = $this->session->data['ocn_pending_releases'] ?? [];
		unset($this->session->data['ocn_pending_releases']);
		$rows = [];
		$allowed = [];
		$has_newer = false;
		foreach ($catalog['releases'] as $version => $item) {
			$reason = ThemeRelease::reason($item, $current, $catalog['limited'], $modify, $writable);
			if ($reason === '') {
				$allowed[$version] = [$current, $item['digest'], $item['beta']];
			}

			$order = ThemeVersion::compare($version, $current);
			$has_newer = $has_newer || $order > 0;
			$rows[] = [
				'version' => $version,
				'url' => $item['url'],
				'beta' => $item['beta'],
				'downgrade' => $order < 0,
				'can_update' => $reason === '',
				'reason' => $reason
			];
		}

		if (!$install) {
			$this->session->data['ocn_pending_releases'] = $allowed;

			return ['releases' => $rows, 'limited' => $catalog['limited'], 'has_newer' => $has_newer];
		}

		$version = $this->request->post['version'] ?? '';
		if (!is_string($version) || !isset($allowed[$version]) || ($pending[$version] ?? null) !== $allowed[$version]) {
			return ['error' => $this->language->get('error_release_stale')];
		}

		$downgrade = ThemeVersion::compare($version, $current) < 0;
		if ($downgrade && ($this->request->post['downgrade'] ?? '') !== '1') {
			return ['error' => $this->language->get('error_release_request')];
		}

		$release = $catalog['releases'][$version];

		$file = ThemeRelease::download($release);
		try {
			$this->model_extension_ocn_theme_ai_simple_theme_update->apply($file, $version, $downgrade, $current);
		} finally {
			unlink($file);
		}

		return ['version' => $release['version'], 'success' => $this->language->get('text_release_installed')];
	}

	public function settingsHistory(): void {
		$this->load->model('extension/ocn_theme_ai_simple/settings_history');
		$this->model_extension_ocn_theme_ai_simple_settings_history->handle('ai_simple', function (bool $active, int $store_id): void {
			if ($active || $this->model_setting_setting->getValue('config_theme', $store_id) === self::THEME_CODE) {
				$this->writeConfigTheme($store_id, $active ? self::THEME_CODE : self::CORE_THEME);
			}
		});
	}

	private function tabNames(int $store, array $tabs, bool $validate = false): array {
		$targets = $names = [];
		foreach ($tabs as $tab) {
			foreach ($tab['ids'] as $id) $targets[$tab['scope']][$id] = $id;
		}
		$this->load->model('extension/ocn_theme_ai_simple/product_tabs');
		foreach ($targets as $scope => $ids) {
			$rows = $this->model_extension_ocn_theme_ai_simple_product_tabs->targets($store, $scope, '', $ids);
			$names[$scope] = array_column($rows, 'name', 'id');
			if ($validate && array_diff_key($ids, $names[$scope])) throw new \InvalidArgumentException('error_product_tabs_target');
		}
		return $names;
	}

	public function tabSearch(): void {
		$this->tabRequest('search');
	}

	public function tabMatches(): void {
		$this->tabRequest('matches');
	}

	public function tabUpload(): void {
		$this->tabRequest('upload');
	}

	private function tabRequest(string $operation): void {
		$this->load->language(self::ROUTE);
		$get = $this->request->get;
		$post = $this->request->post;
		$token = $get['user_token'] ?? null;
		$store = (int)($get['store_id'] ?? 0);
		$scope = $operation === 'search' ? ($get['scope'] ?? '') : ($post['scope'] ?? '');
		$this->response->addHeader('Content-Type: application/json');
		$this->response->addHeader('Cache-Control: private, no-store');
		$json = ['error' => $this->language->get('error_permission')];
		if (is_string($token) && $token !== '' && hash_equals($this->session->data['user_token'] ?? '', $token)
			&& $this->user->hasPermission('access', self::ROUTE) && $this->user->hasPermission('modify', self::ROUTE)
			&& ($this->request->server['REQUEST_METHOD'] ?? '') === ($operation === 'search' ? 'GET' : 'POST')) {
			$this->load->model('extension/ocn_theme_ai_simple/product_tabs');
			$model = $this->model_extension_ocn_theme_ai_simple_product_tabs;
			if ($operation === 'upload') {
				try {
					$json = ProductDocuments::receive($this->request->files['file'] ?? []);
				} catch (\RuntimeException $e) {
					$json = ['error' => $this->language->get('error_product_pdf')];
				}
			} elseif (in_array($scope, ProductTabs::SCOPES, true)) {
				if ($operation === 'search' && is_string($get['q'] ?? '')) {
					$json = ['items' => $model->targets($store, $scope, mb_substr($get['q'] ?? '', 0, 150))];
				} else {
					$ids = array_filter(array_map('intval', (array)($post['ids'] ?? [])));
					$json = $model->matches($store, $scope, $ids);
				}
			}
		}
		$this->response->setOutput(json_encode($json));
	}

	private function bundleNames(int $store, array $bundles): array {
		$ids = [];
		foreach ($bundles as $bundle) {
			foreach ([$bundle['product_id'], ...$bundle['items']] as $id) $ids[$id] = $id;
		}
		if (!$ids) return [];
		$this->load->model('extension/ocn_theme_ai_simple/product_tabs');
		$targets = $this->model_extension_ocn_theme_ai_simple_product_tabs->targets($store, 'product', '', $ids);
		return array_column($targets, 'name', 'id') + array_fill_keys($ids, null);
	}

	private function readBundles(int $store, mixed $value): array {
		$groups = is_string($value) ? json_decode(htmlspecialchars_decode($value, ENT_COMPAT)) : null;
		if (!is_array($groups) || count($groups) > 100) throw new \InvalidArgumentException('error_bundles');
		$result = [];
		foreach ($groups as $group) {
			if (!is_object($group) || !in_array($group->status ?? null, [0, 1], true)
				|| !is_int($group->discount ?? null) || $group->discount < 1 || $group->discount > 90
				|| !is_array($group->items ?? null) || !$group->items || count($group->items) > 5) {
				throw new \InvalidArgumentException('error_bundles');
			}
			$seen = [];
			foreach ([$group->product_id ?? 0, ...$group->items] as $id) {
				if (!is_int($id) || $id < 1 || isset($seen[$id])) throw new \InvalidArgumentException('error_bundles');
				$seen[$id] = true;
			}
			if (isset($result[$group->product_id])) throw new \InvalidArgumentException('error_bundle_duplicate');
			$result[$group->product_id] = [
				'status' => $group->status, 'product_id' => $group->product_id,
				'items' => $group->items, 'discount' => $group->discount
			];
		}
		if (in_array(null, $this->bundleNames($store, $result), true)) throw new \InvalidArgumentException('error_variants_missing');
		return array_values($result);
	}

	private function designSettings(): DesignSettings {
		return new DesignSettings(self::PALETTE, $this->palettePresets() + ['custom' => self::PALETTE['accent']]);
	}

	private function designLibrary(int $store): array {
		$row = $this->model_setting_setting->getSetting('ocn_ai_designs', $store);
		return $row['ocn_ai_designs'] ?? [];
	}

	private function designStores(int $current): array {
		if (!$this->user->hasPermission('access', 'setting/store')) return [];
		$this->load->model('setting/store');
		$stores = [0 => (string)$this->model_setting_setting->getValue('config_name', 0)];
		foreach ($this->model_setting_store->getStores() as $store) {
			$stores[(int)$store['store_id']] = $store['name'];
		}
		unset($stores[$current]);
		return $stores;
	}

	// Saving a named design must never submit other edits or activate the theme.
	public function design(): void {
		$this->load->language(self::ROUTE);
		$this->load->model('setting/setting');
		$store = (int)($this->request->get['store_id'] ?? 0);
		$post = $this->request->post;
		$json = [];
		if (($this->request->server['REQUEST_METHOD'] ?? '') !== 'POST' || !$this->user->hasPermission('modify', self::ROUTE)) {
			$json['error'] = $this->language->get('error_permission');
		} elseif (array_key_exists('source_store', $post)) {
			$source = $post['source_store'];
			if (!is_string($source) || !ctype_digit($source) || !array_key_exists($source, $this->designStores($store))) {
				$json['error'] = $this->language->get('error_design');
			} else {
				$settings = $this->model_setting_setting->getSetting('theme_ai_simple', (int)$source);
				$json['source'] = $this->designSettings()->capture($settings);
			}
		} else {
			$library = $this->designLibrary($store);
			$name = is_string($post['name'] ?? null) ? trim($post['name']) : '';
			$id = is_string($post['remove'] ?? null) ? $post['remove'] : '';
			$design = $this->designSettings();
			if ($id !== '') {
				if (!$this->riskAcknowledged() || !isset($library[$id])) {
					$json['error'] = $this->language->get('error_design');
				} else {
					unset($library[$id]);
				}
			} elseif (!preg_match('/^[\p{L}\p{N}][\p{L}\p{N} ._()–—-]{0,47}$/uD', $name) || in_array($name, array_column($library, 'name'), true)) {
				$json['error'] = $this->language->get('error_design_name');
			} elseif (count($library) >= DesignSettings::LIMIT) {
				$json['error'] = $this->language->get('error_design_limit');
			} else {
				$raw = $post['values'] ?? '';
				$values = is_string($raw) && strlen($raw) <= 65536 ? json_decode(html_entity_decode($raw, ENT_QUOTES, 'UTF-8'), true, 5) : null;
				if (!$design->valid($values)) {
					$json['error'] = $this->language->get('error_design');
				} else {
					$json['id'] = bin2hex(random_bytes(8));
					$library[$json['id']] = ['name' => $name, 'values' => $values, 'format' => DesignSettings::FORMAT, 'version' => ThemeVersion::get()];
				}
			}
			if (!$json || isset($json['id'])) {
				$this->model_setting_setting->editSetting('ocn_ai_designs', ['ocn_ai_designs' => $library], $store);
				$json['library'] = $library;
			}
		}
		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	public function save(): void {
		$this->load->language('extension/ocn_theme_ai_simple/theme/ai_simple');

		if (isset($this->request->get['store_id'])) {
			$store_id = (int)$this->request->get['store_id'];
		} else {
			$store_id = 0;
		}

		$json = [];

		if (($this->request->server['REQUEST_METHOD'] ?? '') !== 'POST' || !$this->user->hasPermission('modify', 'extension/ocn_theme_ai_simple/theme/ai_simple')) {
			$json['error'] = $this->language->get('error_permission');
		}

		$drafts = [];
		foreach (['category','manufacturer'] as $type) {
			$raw = $this->request->post['layout_drafts'][$type] ?? null;
			if (!$json && $raw !== null && $raw !== '') {
				$drafts[$type] = HomeLayout::drafts($type, $raw);
				if (!$drafts[$type]) $json['error'] = $this->language->get('error_layout_drafts');
			}
		}

		if (!$json && array_key_exists('theme_ai_simple_product_video', $this->request->post)) {
			require_once DIR_EXTENSION . 'ocn_theme_ai_simple/system/library/product_media.php';
			$text = $this->request->post['theme_ai_simple_product_video'];
			$videos = is_string($text) ? \Opencart\System\Library\Extension\OcnThemeAiSimple\ProductMedia::parse($text) : null;
			if ($videos === null) $json['error']['product_video'] = $this->language->get('error_product_video');
		}
		if (!$json && array_key_exists('theme_ai_simple_bundles', $this->request->post)) {
			try {
				$bundles = $this->readBundles($store_id, $this->request->post['theme_ai_simple_bundles']);
			} catch (\InvalidArgumentException $e) {
				$json['error']['bundles'] = $this->language->get($e->getMessage());
			}
		}

		if (!$json && array_key_exists('theme_ai_simple_tabs', $this->request->post)) {
			try {
				$value = $this->request->post['theme_ai_simple_tabs'];
				if (!is_string($value) || !str_starts_with(ltrim($value), '[')) throw new \InvalidArgumentException('error_product_tabs');
				$tabs = ProductTabs::normalize(json_decode(htmlspecialchars_decode($value, ENT_COMPAT), true));
				$this->tabNames($store_id, $tabs, true);
			} catch (\InvalidArgumentException $e) {
				$json['error']['product_tabs'] = $this->language->get($e->getMessage());
			}
		}

		if (!$json && array_key_exists('theme_ai_simple_variants', $this->request->post)) {
			$value = $this->request->post['theme_ai_simple_variants'];
			$raw = is_string($value) ? json_decode(htmlspecialchars_decode($value, ENT_COMPAT), true) : null;
			if (!is_array($raw) || !array_is_list($raw) || !str_starts_with(ltrim($value), '[')) {
				$json['error']['variants'] = $this->language->get('error_variants_invalid');
			} else {
				$invalid = [];
				$variants = LinkedVariants::normalize($raw, $invalid);
				if ($invalid) {
					$json['error']['variants'] = $this->language->get('error_variants_' . $invalid['variants']);
				} elseif (in_array(null, $this->variantNames($variants), true)) {
					$json['error']['variants'] = $this->language->get('error_variants_missing');
				}
			}
		}

		if (!$json && array_key_exists('theme_ai_simple_back_top', $this->request->post)) {
			$invalid = [];
			$back_top = StyleSettings::backTop($this->request->post['theme_ai_simple_back_top'], $invalid);
			if ($back_top['image'] !== '') {
				$file = DIR_IMAGE . html_entity_decode($back_top['image'], ENT_QUOTES, 'UTF-8');
				$info = @getimagesize($file);
				if (!$info || !in_array($info[2], [IMAGETYPE_PNG, IMAGETYPE_JPEG, IMAGETYPE_GIF, IMAGETYPE_WEBP], true)) $invalid[] = 'image';
			}
			foreach ($invalid as $key) {
				if (in_array($key, ['threshold', 'size', 'side', 'image'], true)) {
					$json['error']['back_top_' . $key] = $this->language->get('error_back_top_' . $key);
				} else {
					$json['error']['warning'] = $this->language->get('error_back_top_settings');
				}
			}
		}

		if (!$json && (isset($this->request->post['ocn_top_links_present']) || isset($this->request->post['theme_ai_simple_top_links']))) {
			$rows = $this->request->post['theme_ai_simple_top_links'] ?? [];
			$this->load->model('localisation/language');
			$languages = array_fill_keys(array_column($this->model_localisation_language->getLanguages(), 'language_id'), '');
			if (is_array($rows)) {
				foreach ($rows as $index => $row) {
					if (is_array($row)) $rows[$index]['title'] = array_replace($languages, array_intersect_key((array)($row['title'] ?? []), $languages));
				}
			}
			$invalid = [];
			$links = StyleSettings::topLinks($rows, $invalid);
			foreach ($invalid as $field => $key) {
				$json['error'][$field === 'warning' ? $field : 'top_link_' . $field] = $this->language->get('error_top_link_' . $key);
			}
		}

		if (!$json && array_key_exists('theme_ai_simple_product', $this->request->post)) {
			$invalid = [];
			$product = $this->validateProduct($this->request->post['theme_ai_simple_product'], $invalid);
			foreach ($invalid as $field => $key) {
				$json['error'][$field === 'warning' ? $field : 'product_' . $field] = $this->language->get('error_product_' . $key);
			}
		}

		if (!$json && array_key_exists('theme_ai_simple_loading', $this->request->post)) {
			$invalid = [];
			$loading = StyleSettings::loading($this->request->post['theme_ai_simple_loading'], $invalid);
			foreach ($invalid as $key) {
				$json['error']['loading_' . $key] = $this->language->get('error_loading_' . $key);
			}
		}

		if (!$json && array_key_exists('theme_ai_simple_notice', $this->request->post)) {
			$errors = [];
			$notice = $this->validateNotice($this->request->post['theme_ai_simple_notice'], $errors);
			if ($errors) {
				$json['error'] = $errors + ['warning' => $this->language->get('error_notice')];
			}
		}

		if (!$json && array_key_exists('theme_ai_simple_catalog_filter_mode', $this->request->post)) {
			$filter_mode = $this->request->post['theme_ai_simple_catalog_filter_mode'];
			if (!in_array($filter_mode, ['combined', 'standard'], true)) {
				$json['error']['catalog_filter_mode'] = $this->language->get('error_catalog_filter_mode');
			}
		}

		$values = $this->request->post['theme_ai_simple_style_values'] ?? [];
		if (!$json && ($values['width'] ?? '') === 'custom' && StyleSettings::customWidth($values['max_width'] ?? null) === null) {
			$json['error']['max_width'] = $this->language->get('error_style_max_width');
		}

		if (!$json && array_key_exists('theme_ai_simple_palette', $this->request->post)) {
			$palette = $this->request->post['theme_ai_simple_palette'];

			if (!is_array($palette) || array_diff_key($palette, self::PALETTE)) {
				$json['error'] = $this->language->get('error_palette');
			} else {
				foreach ($palette as $key => $value) {
					if (!$this->validColor($value)) {
						$json['error']['warning'] = $this->language->get('error_palette');
						$json['error']['palette_' . $key] = $this->language->get('error_color');
					}
				}
			}
		}

		if (!$json) {
			$this->load->model('setting/setting');

			$this->load->model('extension/ocn_theme_ai_simple/settings_history');
			$before = $this->model_extension_ocn_theme_ai_simple_settings_history->read('ai_simple', $store_id);
			$post = $this->request->post;
			// editSetting replaces the whole group. Only update fields exposed in this form.
			$settings = $this->model_setting_setting->getSetting('theme_ai_simple', $store_id);
			unset($settings['theme_ai_simple_history_enabled'], $settings['theme_ai_simple_backups_enabled']);

			if (isset($tabs)) $settings['theme_ai_simple_tabs'] = $tabs;
			if (isset($bundles)) $settings['theme_ai_simple_bundles'] = $bundles;
			if (isset($product)) {
				// Preserve existing translations even when the optional editor did not run.
				$settings['theme_ai_simple_tabs'] ??= ProductTabs::read(null, StyleSettings::product($settings['theme_ai_simple_product'] ?? []));
				$product['tabs'] = array_intersect_key($product['tabs'], array_flip(['description', 'specification', 'review']));
				$settings['theme_ai_simple_product'] = $product;
			}

			if (isset($variants)) {
				$settings['theme_ai_simple_variants'] = $variants;
			}

			if (isset($loading)) {
				$settings['theme_ai_simple_loading'] = $loading;
			}

			if (isset($notice)) {
				$settings['theme_ai_simple_notice'] = $notice;
			}

			foreach (['theme_ai_simple_status', 'theme_ai_simple_seo', 'theme_ai_simple_light_js', 'theme_ai_simple_webp', 'theme_ai_simple_menu_sticky', 'theme_ai_simple_menu_full_width', 'theme_ai_simple_show_preferences'] as $key) {
				if (isset($post[$key])) {
					$settings[$key] = in_array($post[$key], ['1', 1], true) ? '1' : '0';
				}
			}

			if (isset($post['theme_ai_simple_footer_layout'])) {
				$settings['theme_ai_simple_footer_layout'] = StyleSettings::footerLayout($post['theme_ai_simple_footer_layout']);
			}
			foreach (['header_pin'=>['none','desktop','phone','both'], 'mega_style'=>['classic','showcase'], 'phone_layout'=>['inherit','levels','accordion','tiles']] as $key => $choices) {
				$name = 'theme_ai_simple_' . $key;
				if (isset($post[$name]) && in_array($post[$name], $choices, true)) $settings[$name] = $post[$name];
			}
			if (isset($post['theme_ai_simple_phone_tree']) && $this->user->hasPermission('access', 'extension/ocn_menu_builder/module/menu_builder')) {
				$id = (int)$post['theme_ai_simple_phone_tree'];
				if (!$id || $this->db->query("SELECT module_id FROM " . DB_PREFIX . "module WHERE module_id=" . $id . " AND code='ocn_menu_builder.menu_builder'")->num_rows) {
					$settings['theme_ai_simple_phone_tree'] = $id;
				}
			}
			if (isset($post['theme_ai_simple_header_layout'])) {
				$settings['theme_ai_simple_header_layout'] = StyleSettings::headerLayout($post['theme_ai_simple_header_layout']);
			}
			if (isset($post['theme_ai_simple_style_values'])) {
				$post['theme_ai_simple_style_values'] = (array)$post['theme_ai_simple_style_values'] + (array)($settings['theme_ai_simple_style_values'] ?? []);
			}
			$style = StyleSettings::read($post + $settings);
			if (is_array($post['theme_ai_simple_catalog_design'] ?? null)) {
				foreach (['style', 'desktop', 'phone'] as $key) {
					$value = $post['theme_ai_simple_catalog_design'][$key] ?? '';
					$allowed = $key === 'style' ? ['classic', 'showcase', 'business'] : ['grid', 'list', 'compact'];
					if (in_array($value, $allowed, true)) $settings['theme_ai_simple_catalog_design'][$key] = $value;
				}
			}
			if (isset($post['theme_ai_simple_catalog_columns']) && is_array($post['theme_ai_simple_catalog_columns'])) {
				$settings['theme_ai_simple_catalog_columns'] = StyleSettings::catalogColumns(
					$post['theme_ai_simple_catalog_columns'] + (array)($settings['theme_ai_simple_catalog_columns'] ?? [])
				);
			}
			if (is_array($post['theme_ai_simple_checkout'] ?? null)) {
				$settings['theme_ai_simple_checkout'] = CheckoutFields::normalize($post['theme_ai_simple_checkout']);
			}

			if (isset($post['theme_ai_simple_catalog_pagination'])) {
				$settings['theme_ai_simple_catalog_pagination'] = in_array($post['theme_ai_simple_catalog_pagination'], ['auto','more'], true) ? $post['theme_ai_simple_catalog_pagination'] : 'pages';
			}
			$info = $post['theme_ai_simple_buy_info'] ?? [];
			if (is_array($info) && isset($info['group'])) {
				$buy = $settings['theme_ai_simple_buy_info'] ?? [];
				$buy['group'] = max(0, (int)$info['group']);
				$buy['offers'] = (int)!empty($info['offers']);
				foreach ($info['description'] ?? [] as $language => $fields) {
					if (!is_int($language) || !is_array($fields)) continue;
					foreach (['delivery','payment'] as $field) {
						if (!is_string($fields[$field] ?? null)) continue;
						$buy['description'][$language][$field] = mb_substr(trim(htmlspecialchars_decode($fields[$field], ENT_QUOTES)), 0, 500);
					}
				}
				$settings['theme_ai_simple_buy_info'] = $buy;
			}
			if (isset($post['theme_ai_simple_product_design'])) {
				$design = $post['theme_ai_simple_product_design'];
				$settings['theme_ai_simple_product_design'] = in_array($design, ['studio','technical','showroom'], true) ? $design : 'classic';
			}
			if (isset($videos)) $settings['theme_ai_simple_product_video'] = $videos;
			if (isset($post['theme_ai_simple_gallery_layout'])) {
				$settings['theme_ai_simple_gallery_layout'] = in_array($post['theme_ai_simple_gallery_layout'], ['wide','right','rail','grid'], true) ? $post['theme_ai_simple_gallery_layout'] : 'standard';
			}
			foreach (HomeLayout::PAGES as $type => $keys) {
				if (isset($drafts[$type])) {
					$settings['theme_ai_simple_scopes'][$type] = $drafts[$type]['items'];
				}
				$page = $drafts[$type]['base'] ?? $post['theme_ai_simple_pages'][$type] ?? null;
				if (is_array($page)) {
					$settings['theme_ai_simple_pages'][$type] = HomeLayout::page($type, $page);
				}
			}
			if (is_array($post['theme_ai_simple_landings'] ?? null)) {
				$this->load->model('setting/module');
				$allowed = array_column($this->model_setting_module->getModulesByCode('opencart.featured'), 'module_id');
				foreach ($post['theme_ai_simple_landings'] as $id => $module) {
					if ((int)$id < 1 || !is_scalar($module)) continue;
					if ((string)$module === '0') {
						unset($settings['theme_ai_simple_landings'][(int)$id]);
					} elseif (in_array((int)$module, $allowed)) {
						$settings['theme_ai_simple_landings'][(int)$id] = (int)$module;
					}
				}
			}
			if (isset($post['theme_ai_simple_layout_sections'])) {
				$settings['theme_ai_simple_layout_sections'] = HomeLayout::sections($post['theme_ai_simple_layout_sections']);
			}
			if (is_array($post['theme_ai_simple_home'] ?? null)) {
				$settings['theme_ai_simple_home'] = HomeLayout::clean($post['theme_ai_simple_home']);
			}
			if (isset($filter_mode)) {
				$settings['theme_ai_simple_catalog_filter_mode'] = $filter_mode;
			}
			if (isset($post['theme_ai_simple_card_view'])) {
				$view = $post['theme_ai_simple_card_view'];
				$settings['theme_ai_simple_card_view'] = in_array($view, ['gallery','specs','compact','showcase'], true) ? $view : 'classic';
			}
			if (isset($post['theme_ai_simple_search_recent'])) {
				$settings['theme_ai_simple_search_recent'] = (int)($post['theme_ai_simple_search_recent'] === '1');
			}
			if (is_array($post['theme_ai_simple_card'] ?? null)) {
				$settings['theme_ai_simple_card'] = StyleSettings::cardParts($post['theme_ai_simple_card']);
			}
			if (is_array($post['theme_ai_simple_mobile'] ?? null)) {
				$settings['theme_ai_simple_mobile'] = StyleSettings::mobileNav($post['theme_ai_simple_mobile']);
			}
			if (isset($post['theme_ai_simple_top_nav'])) {
				$settings['theme_ai_simple_top_nav'] = StyleSettings::topNav($post['theme_ai_simple_top_nav']);
			}
			if (isset($back_top)) {
				$settings['theme_ai_simple_back_top'] = $back_top;
			}
			if (isset($links)) {
				foreach ($links as &$link) {
					$link['href'] = htmlspecialchars($link['href'], ENT_QUOTES, 'UTF-8');
					$link['title'] = array_map(static fn(string $label): string => htmlspecialchars($label, ENT_QUOTES, 'UTF-8'), $link['title']);
				}
				unset($link);
				$settings['theme_ai_simple_top_links'] = $links;
			}
			$settings['theme_ai_simple_user_settings'] = $style['ocn_user_settings'];
			$settings['theme_ai_simple_style'] = $style['ocn_style'];
			$settings['theme_ai_simple_style_values'] = $style['ocn_style_values'];
			$settings['theme_ai_simple_style_allowed'] = $style['ocn_style_options'];

			if (isset($palette)) {
				// Preserve unsubmitted colors and let the stylesheet supply factory defaults.
				$current = $settings['theme_ai_simple_palette'] ?? [];
				$settings['theme_ai_simple_palette'] = $this->paletteOverrides($palette + (is_array($current) ? $current : []));
			}

			$choices = $this->palettePresets() + ['custom' => self::PALETTE['accent']];

			if (isset($post['theme_ai_simple_palette_default'])) {
				$settings['theme_ai_simple_palette_default'] = $this->paletteDefault($post['theme_ai_simple_palette_default'], $choices);
			}

			if (isset($post['theme_ai_simple_palette_allowed'])) {
				$settings['theme_ai_simple_palette_allowed'] = $this->allowedValues($post['theme_ai_simple_palette_allowed'], array_keys($choices));
			}

			// Confirm before writing either the active theme or its replacement settings.
			if (!$this->riskAcknowledged()) {
				foreach (['tabs', 'bundles', 'variants', 'top_links'] as $key) {
					$name = 'theme_ai_simple_' . $key;
					if (!empty($before[$name]) && $before[$name] != ($settings[$name] ?? [])) {
						$this->response->addHeader('Content-Type: application/json');
						$this->response->setOutput(json_encode([
							'error' => $this->language->get('error_risk_ack'),
							'confirm' => $this->language->get('text_risk_replace')
						]));
						return;
					}
				}
			}

			if (isset($post['theme_default'])) {
				if (in_array($post['theme_default'], ['1', 1], true)) {
					$settings['theme_ai_simple_status'] = '1';
					$this->writeConfigTheme($store_id, self::THEME_CODE);
				} else {
					$current = (string)$this->model_setting_setting->getValue('config_theme', $store_id);

					if ($current === '' || $current === self::THEME_CODE) {
						$this->writeConfigTheme($store_id, self::CORE_THEME);
					}
				}
			}

			$design = $this->designSettings();
			$previous = $design->capture($before);
			if ($design->capture($settings) !== $previous) {
				$settings['theme_ai_simple_previous_design'] = $previous;
			}
			$json['previous_design'] = $settings['theme_ai_simple_previous_design'] ?? null;
			$this->model_setting_setting->editSetting('theme_ai_simple', $settings, $store_id);
			$this->model_extension_ocn_theme_ai_simple_settings_history->record('ai_simple', $store_id, $before);

			// Upgrade existing installations without reinstalling the theme.
			if ($this->user->hasPermission('modify', 'extension/theme')) {
				$this->registerMenu();
			}

			$json['success'] = $this->language->get('text_success');
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	private function variantNames(array $series): array {
		$names = [];
		foreach ($series as $group) {
			foreach ($group['items'] as $item) {
				$names[(int)$item['product_id']] = null;
			}
		}
		if ($names) {
			$this->load->model('extension/ocn_theme_ai_simple/linked_variants');
			return $this->model_extension_ocn_theme_ai_simple_linked_variants->getNames(array_keys($names)) + $names;
		}
		return [];
	}

	private function validateProduct(mixed $input, array &$invalid): array {
		if (!is_array($input) || !is_array($input['tabs'] ?? null)) {
			$invalid['warning'] = 'settings';
			return [];
		}
		$this->load->model('localisation/language');
		$ids = array_column($this->model_localisation_language->getLanguages(), 'language_id');
		$product = StyleSettings::product($input, $invalid);
		foreach ($product['tabs'] as $id => $tab) {
			if (!isset($tab['description'])) continue;
			$rows = array_intersect_key($tab['description'], array_flip($ids));
			$product['tabs'][$id]['description'] = $rows;
			if (!$tab['status']) continue;
			$empty = true;
			foreach ($rows as $language_id => $row) {
				if ($row['title'] === '' && $row['text'] === '') continue;
				$empty = false;
				foreach ($row as $key => $value) {
					if ($value === '') $invalid[$id . '_' . $key . '_' . $language_id] ??= 'required';
				}
			}
			if ($empty && $ids) $invalid[$id . '_title_' . $ids[0]] ??= 'required';
		}
		return $product;
	}

	private function validateNotice(mixed $input, array &$errors): array {
		$notice = Notice::DEFAULTS;
		if (!is_array($input)) {
			$errors['warning'] = $this->language->get('error_notice');
			return $notice;
		}

		foreach (['status', 'dismissible'] as $key) {
			$notice[$key] = (int)in_array($input[$key] ?? 0, ['1', 1], true);
		}

		foreach (['background', 'color'] as $key) {
			if (!$this->validColor($input[$key] ?? null)) {
				$errors['notice_' . $key] = $this->language->get('error_color');
			} else {
				$notice[$key] = strtolower($input[$key]);
			}
		}

		foreach (['start', 'end'] as $key) {
			$value = $input[$key] ?? '';
			if (!is_string($value) || !Notice::validDate($value)) {
				$errors['notice_' . $key] = $this->language->get('error_notice_date');
			} else {
				$notice[$key] = $value;
			}
		}
		if ($notice['end'] !== '' && $notice['start'] > $notice['end']) {
			$errors['notice_end'] = $this->language->get('error_notice_period');
		}

		$this->load->model('localisation/language');
		$ids = array_column($this->model_localisation_language->getLanguages(), 'language_id');
		$has_text = false;
		foreach ($ids as $id) {
			$row = $input['description'][$id] ?? [];
			$text = is_string($row['text'] ?? null) ? trim($row['text']) : '';
			$link = is_string($row['link'] ?? null) ? trim($row['link']) : '';
			$plain = html_entity_decode($text, ENT_QUOTES, 'UTF-8');
			if (mb_strlen($plain, 'UTF-8') > 250 || $plain !== strip_tags($plain) || ($text === '' && $link !== '')) {
				$errors['notice_text_' . $id] = $this->language->get('error_notice_text');
			}
			if (!Notice::validLink(html_entity_decode($link, ENT_QUOTES, 'UTF-8'))) {
				$errors['notice_link_' . $id] = $this->language->get('error_notice_link');
			}
			$has_text = $has_text || $text !== '';
			$notice['description'][$id] = compact('text', 'link');
		}
		if ($notice['status'] && !$has_text && $ids) {
			$errors['notice_text_' . $ids[0]] = $this->language->get('error_notice_required');
		}

		return $notice;
	}

	private function palettePresets(): array {
		$file = DIR_EXTENSION . 'ocn_theme_ai_simple/palettes.json';
		$colors = is_file($file) ? json_decode((string)file_get_contents($file), true) : [];
		$presets = [];

		foreach (['blue', 'indigo', 'violet', 'pink', 'red', 'orange', 'amber', 'green', 'teal', 'cyan'] as $id) {
			if ($this->validColor($colors[$id] ?? null)) {
				$presets[$id] = strtolower($colors[$id]);
			}
		}

		return $presets;
	}

	private function paletteDefault(mixed $value, array $choices): string {
		return is_string($value) && isset($choices[$value]) ? $value : 'custom';
	}

	private function allowedValues(mixed $selection, array $allowed): array {
		return is_array($selection) ? array_values(array_filter($allowed, static fn(string $id): bool => in_array($id, $selection, true))) : [];
	}

	private function validColor(mixed $value): bool {
		return is_string($value) && preg_match('/^#[a-fA-F0-9]{6}$/D', $value);
	}

	private function paletteOverrides(mixed $palette): array {
		$overrides = [];

		foreach (self::PALETTE as $key => $default) {
			$value = $palette[$key] ?? null;

			if ($this->validColor($value) && strtolower($value) !== $default) {
				$overrides[$key] = strtolower($value);
			}
		}

		return $overrides;
	}

	private function writeConfigTheme(int $store_id, string $theme): void {
		$query = $this->db->query("SELECT `setting_id` FROM `" . DB_PREFIX . "setting` WHERE `store_id` = '" . (int)$store_id . "' AND `key` = 'config_theme'");

		if ($query->num_rows) {
			$this->model_setting_setting->editValue('config', 'config_theme', $theme, $store_id);

			return;
		}

		$this->db->query("INSERT INTO `" . DB_PREFIX . "setting` SET `store_id` = '" . (int)$store_id . "', `code` = 'config', `key` = 'config_theme', `value` = '" . $this->db->escape($theme) . "', `serialized` = '0'");
	}

	private function registerMenu(): void {
		$this->load->model('setting/event');

		if (!$this->model_setting_event->getEventByCode(self::MENU_EVENT)) {
			$this->model_setting_event->addEvent([
				'code'        => self::MENU_EVENT,
				'description' => 'OCN: AI Simple admin menu',
				'trigger'     => 'admin/view/common/column_left/before',
				'action'      => self::ROUTE . '.menu',
				'status'      => 1,
				'sort_order'  => 0
			]);
		}
	}

	/** Privacy is the standalone OCN package now: the OCN menu links to it once it is installed. */
	private function privacyRoute(): string {
		$this->load->model('setting/extension');
		$owner = $this->model_setting_extension->getExtensionByCode('other', 'privacy');

		return ($owner['extension'] ?? '') === 'ocn_privacy' ? 'extension/ocn_privacy/other/privacy' : '';
	}

	public function menu(string &$route, array &$data): void {
		// Runs on every admin page, so Extensions > Modules never shows a package as installed under the theme's row.
		$this->load->model('extension/ocn_theme_ai_simple/extracted');
		$this->model_extension_ocn_theme_ai_simple_extracted->release();

		$children = [];
		$query = 'user_token=' . $this->session->data['user_token'];
		if ($this->user->hasPermission('access', self::ROUTE)) {
			$children[] = [
				'name' => 'AI Simple <i class="fa-solid fa-palette float-end lh-base" aria-hidden="true"></i>',
				'href' => $this->url->link(self::ROUTE, $query . '&store_id=0'),
				'children' => []
			];
		}

		$privacy = $this->privacyRoute();
		if ($privacy && $this->user->hasPermission('access', $privacy)) {
			$this->load->language(self::ROUTE, 'ocn_theme');
			$children[] = [
				'name' => $this->language->get('ocn_theme_text_privacy_menu') . ' <i class="fa-solid fa-shield-halved float-end lh-base" aria-hidden="true"></i>',
				'href' => $this->url->link($privacy, $query),
				'children' => []
			];
		}
		if (!$children) {
			return;
		}

		$data['menus'][] = [
			'id'       => 'menu-ocn',
			'icon'     => 'fa-solid fa-layer-group',
			'name'     => 'OCN',
			'href'     => '',
			'children' => $children
		];
	}

	public function install(): void {
		if ($this->user->hasPermission('modify', 'extension/theme')) {
			$this->registerMenu();
			$startup_data = [
				'code'        => 'ocn_theme_ai_simple',
				'description' => 'OCN: AI Simple theme header override',
				'action'      => 'catalog/extension/ocn_theme_ai_simple/startup/plain',
				'status'      => 1,
				'sort_order'  => 2
			];

			$this->load->model('setting/startup');

			if (!$this->model_setting_startup->getStartupByCode($startup_data['code'])) {
				$this->model_setting_startup->addStartup($startup_data);
			}
		}
	}

	public function uninstall(): void {
		if ($this->user->hasPermission('modify', 'extension/theme')) {
			// OpenCart removes theme_ai_simple settings but leaves the store's config_theme.
			$this->db->query("UPDATE `" . DB_PREFIX . "setting` SET `value` = '" . self::CORE_THEME . "' WHERE `code` = 'config' AND `key` = 'config_theme' AND `value` = '" . self::THEME_CODE . "'");

			$this->load->model('setting/event');
			$this->model_setting_event->deleteEventByCode(self::MENU_EVENT);
			// Stale events of the Privacy that 4.1.6.0 built into the theme; those of the package stay.
			$this->load->model('extension/ocn_theme_ai_simple/extracted');
			$this->model_extension_ocn_theme_ai_simple_extracted->uninstall();

			$this->load->model('setting/startup');

			$this->model_setting_startup->deleteStartupByCode('ocn_theme_ai_simple');
		}
	}
}
