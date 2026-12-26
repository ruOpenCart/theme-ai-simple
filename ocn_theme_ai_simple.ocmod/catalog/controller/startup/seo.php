<?php
namespace Opencart\Catalog\Controller\Extension\OcnThemeAiSimple\Startup;

class Seo extends \Opencart\System\Engine\Controller {
	// Use the rendered document, not stale settings from possibly removed extensions.
	public function page(string &$route, array &$data, string &$output): void {
		$end = stripos($output, '</head>');
		if (!$end || $this->config->get('ocn_seo_not_found_page') || !preg_match('/^\s*<!doctype html/i', $output)) {
			return;
		}

		$view = str_replace('extension/ocn_theme_ai_simple/', '', $route);
		$head = substr($output, 0, $end);
		$home = $view === 'common/home';
		$store = $this->text($this->config->get('config_name'));
		$title = preg_match('~<title>(.*?)</title>~is', $head, $match) ? $this->text($match[1]) : '';
		$title = $title ?: ($this->text($data['heading_title'] ?? '') ?: $store);
		$head = preg_replace_callback('~<title>\s*</title>~i', fn() => '<title>' . $this->escape($title) . '</title>', $head);
		$body = substr($output, $end);
		if ($home && !preg_match('/<h1\b/i', $body)) {
			$body = preg_replace_callback('~<div id="content"[^>]*>~', fn($m) => $m[0] . '<h1 class="visually-hidden">' . $this->escape($title) . '</h1>', $body, 1);
		}

		$url = $this->pageUrl($view, $head);
		if (!$url) {
			return;
		}

		$tags = [];
		if (!preg_match('~<link\b[^>]*\brel=["\']canonical["\']~i', $head)) {
			$tags[] = '<link rel="canonical" href="' . $this->escape($url) . '"/>';
		}
		if (!preg_match('/\bhreflang\s*=|noindex/i', $head) && !$this->config->get('config_seo_url')
			&& !($this->config->get('other_seo_status') && $this->config->get('other_seo_canonical'))) {
			$tags = array_merge($tags, $this->alternates($view, $url));
		}

		$description = $this->text($this->document->getDescription());
		if (!preg_match('~<meta\b[^>]*\bname=["\']description["\']~i', $head)) {
			$description = mb_substr($this->text($data['description'] ?? '') ?: $title, 0, 180);
			$tags[] = '<meta name="description" content="' . $this->escape($description) . '"/>';
		}

		$logo = (string)$this->config->get('config_logo');
		$logo = $logo && is_file(DIR_IMAGE . $logo) ? rtrim($this->config->get('config_url'), '/') . '/image/' . $logo : '';
		$image = $this->decode($data['popup'] ?? $data['thumb'] ?? $logo);
		$type = match ($view) {
			'product/product' => 'product',
			'cms/blog_info' => 'article',
			default => 'website'
		};
		foreach (['og' => 'property', 'twitter' => 'name'] as $prefix => $attribute) {
			if (preg_match('~<meta\b[^>]*(?:name|property)=["\']' . $prefix . ':~i', $head)) {
				continue;
			}
			$values = $prefix === 'og' ? ['type' => $type, 'url' => $url, 'site_name' => $store] : ['card' => $image ? 'summary_large_image' : 'summary'];
			foreach ($values + ['title' => $title, 'description' => $description, 'image' => $image] as $key => $value) {
				if ($value !== '') {
					$tags[] = '<meta ' . $attribute . '="' . $prefix . ':' . $key . '" content="' . $this->escape($value) . '"/>';
				}
			}
		}

		$existing = [];
		preg_match_all('~<script\b[^>]*type=["\']application/ld\+json["\'][^>]*>(.*?)</script>~is', $output, $scripts);
		foreach ($scripts[1] as $json) {
			$tree = json_decode($json, true);
			if (is_array($tree)) {
				array_walk_recursive($tree, static function($value, $key) use (&$existing) {
					if ($key === '@type') $existing[] = $value;
				});
			}
		}

		$nodes = [];
		if ($home) {
			$nodes[] = array_filter(['@type' => 'Organization', 'name' => $store, 'url' => $url, 'logo' => $logo]);
		} elseif ($type === 'article') {
			$nodes[] = array_filter(['@type' => 'Article', 'headline' => $this->text($data['heading_title'] ?? $title), 'url' => $url, 'description' => $description]);
		} elseif ($type === 'product' && !in_array('Product', $existing, true) && !empty($data['product_id'])) {
			$nodes[] = $this->product($data, $url, $body);
		}

		$items = [];
		foreach ($data['breadcrumbs'] ?? [] as $crumb) {
			$name = $this->text($crumb['text']) ?: $store;
			$href = $this->decode($crumb['href']);
			if (preg_match('~^https?://~i', $href) && !preg_match('/token=|search=/i', $href)) {
				$items[] = ['@type' => 'ListItem', 'position' => count($items) + 1, 'name' => $name, 'item' => $href];
			}
		}
		if (count($items) > 1) {
			$items[count($items) - 1]['item'] = $url;
			$nodes[] = ['@type' => 'BreadcrumbList', 'itemListElement' => $items];
		}

		foreach ($nodes as $node) {
			if (in_array($node['@type'], $existing, true)) continue;
			$json = json_encode(['@context' => 'https://schema.org'] + $node, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
			$tags[] = '<script type="application/ld+json">' . $json . '</script>';
		}
		$output = $head . implode("\n", $tags) . "\n" . $body;
	}

	// Only plain OpenCart URLs with a verified translation. Never guess rewritten slugs or page N.
	private function alternates(string $view, string $url): array {
		$code = $this->config->get('config_language');
		if (!str_contains($url, 'language=' . $code) || str_contains($url, '&page=')) return [];
		$this->load->model('localisation/language');
		$languages = $this->model_localisation_language->getLanguages();
		if (count($languages) < 2) return [];

		$entity = match ($view) {
			'product/product' => 'product',
			'product/category' => 'category',
			'information/information' => 'information',
			'cms/blog_info' => 'article',
			'cms/blog' => !empty($this->request->get['topic_id']) ? 'topic' : '',
			default => ''
		};
		if ($entity) {
			$id = $this->request->get[$entity . '_id'] ?? 0;
			if ($entity === 'category') {
				$path = explode('_', $this->request->get['path'] ?? '');
				$id = end($path);
			}
			$rows = $this->db->query("SELECT language_id FROM " . DB_PREFIX . $entity . "_description WHERE " . $entity . "_id = " . (int)$id)->rows;
			$ids = array_column($rows, 'language_id');
			$languages = array_filter($languages, fn($language) => in_array($language['language_id'], $ids));
		}

		$links = [];
		if (count($languages) > 1) {
			foreach ($languages as $language) {
				$link = str_replace('language=' . $code, 'language=' . $language['code'], $url);
				$links[] = '<link rel="alternate" hreflang="' . $this->escape($language['code']) . '" href="' . $this->escape($link) . '"/>';
			}
		}
		return $links;
	}

	private function pageUrl(string $view, string $head): string {
		if (preg_match('~<link\b(?=[^>]*\brel=["\']canonical["\'])[^>]*\bhref=["\']([^"\']+)~i', $head, $match)) {
			return $this->decode($match[1]);
		}
		$route = match ($view) {
			'product/manufacturer_info' => 'product/manufacturer.info',
			'product/manufacturer_list' => 'product/manufacturer',
			'cms/blog_info' => 'cms/blog.info',
			default => $view
		};
		$key = match ($view) {
			'information/information' => 'information_id',
			'cms/blog_info' => 'article_id',
			'product/product' => 'product_id',
			'product/manufacturer_info' => 'manufacturer_id',
			'cms/blog' => 'topic_id',
			default => ''
		};
		$query = 'language=' . $this->config->get('config_language');
		if ($key && isset($this->request->get[$key])) $query .= '&' . $key . '=' . (int)$this->request->get[$key];
		if ($view === 'product/category') $query .= '&path=' . preg_replace('/[^0-9_]/', '', $this->request->get['path'] ?? '');
		if (in_array($view, ['product/category', 'product/special', 'product/manufacturer_info', 'cms/blog']) && (int)($this->request->get['page'] ?? 1) > 1) {
			$query .= '&page=' . (int)$this->request->get['page'];
		}
		return $this->decode($this->url->link($route, $query));
	}

	private function product(array $data, string $url, string $body): array {
		$product = $this->config->get('ai_simple_seo_product') ?? [];
		$node = ['@type' => 'Product', 'name' => $this->text($data['heading_title']), 'url' => $url];
		if (!empty($data['popup'])) $node['image'] = $this->decode($data['popup']);
		if (!empty($data['manufacturer'])) $node['brand'] = ['@type' => 'Brand', 'name' => $this->text($data['manufacturer'])];
		if (!empty($data['description'])) $node['description'] = mb_substr($this->text($data['description']), 0, 500);
		if (($product['product_id'] ?? 0) != $data['product_id']) return $node;

		foreach (['model', 'sku', 'mpn', 'gtin'] as $key) {
			if (!empty($product[$key])) $node[$key] = $this->text($product[$key]);
		}
		// Do not publish customer group prices, hidden prices or a stale amount replaced by an extension.
		if (!$this->customer->isLogged() && !$this->config->get('config_customer_price') && !empty($data['price'])) {
			$currency = $this->session->data['currency'];
			$special = !empty($data['special']);
			$amount = $this->tax->calculate((float)$product[$special ? 'special' : 'price'], $product['tax_class_id'], $this->config->get('config_tax'));
			if ($this->currency->format($amount, $currency) === $data[$special ? 'special' : 'price']) {
				$stock = (int)$product['quantity'] > 0;
				foreach ($data['options'] ?? [] as $option) {
					if ($option['required'] && in_array($option['type'], ['select', 'radio', 'checkbox']) && empty($option['product_option_value'])) $stock = false;
				}
				$availability = $stock ? 'InStock' : (preg_match('/pre[- ]?order|предзаказ/iu', $data['stock'] ?? '') ? 'PreOrder' : 'OutOfStock');
				$node['offers'] = [
					'@type' => 'Offer', 'url' => $url, 'priceCurrency' => $currency,
					'price' => $this->currency->format($amount, $currency, 0, false),
					'availability' => 'https://schema.org/' . $availability
				];
			}
		}
		if (!empty($data['review_status']) && str_contains($body, 'data-ocn-review-tab') && $product['reviews'] > 0) {
			// The cached product rating can lag behind moderation.
			$stats = $this->db->query("SELECT AVG(rating) AS rating, COUNT(*) AS total FROM " . DB_PREFIX . "review WHERE product_id = " . (int)$data['product_id'] . " AND status = 1")->row;
			if (empty($stats['total']) || $stats['rating'] <= 0) return $node;
			$node['aggregateRating'] = ['@type' => 'AggregateRating', 'ratingValue' => round((float)$stats['rating'], 1), 'reviewCount' => (int)$stats['total']];
			foreach ($this->config->get('ai_simple_seo_reviews') ?? [] as $row) {
				// Core passes only published rows to review_list and omits status and product_id.
				if (empty($row['text']) || empty($row['author']) || !str_contains($body, $row['text']) || !str_contains($body, $row['author'])) continue;
				$node['review'][] = [
					'@type' => 'Review', 'author' => ['@type' => 'Person', 'name' => $this->text($row['author'])],
					'reviewBody' => $this->text($row['text']), 'reviewRating' => ['@type' => 'Rating', 'ratingValue' => (int)$row['rating']]
				];
			}
		}
		return $node;
	}

	private function decode(string $value): string {
		return html_entity_decode($value, ENT_QUOTES | ENT_HTML5, 'UTF-8');
	}

	private function text(string $value): string {
		return trim(preg_replace('/\s+/u', ' ', strip_tags($this->decode($value))) ?? '');
	}

	private function escape(string $value): string {
		return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
	}
}
