<?php
namespace Opencart\Catalog\Controller\Extension\OcnThemeAiSimple\Startup;

class Seo extends \Opencart\System\Engine\Controller {
	// On the language-save request the core builds the redirect immediately after
	// validating the target. Let its own rewriter keep path, filters and page.
	public function switchLanguage(string &$route, array &$args, mixed &$language): void {
		if (($this->request->get['route'] ?? '') === 'common/language.save' && !empty($language['status'])
			&& $language['code'] === ($this->request->post['code'] ?? '')) {
			$this->config->set('config_language_id', (int)$language['language_id']);
		}
	}

	// OCN SEO marks the actual header data when its callback runs.
	public function header(string &$route, array &$data, string &$output): void {
		$this->config->set('ai_simple_seo_provider', array_key_exists('ocn_seo_noindex', $data));
	}

	// Use the rendered document, not stale settings from possibly removed extensions.
	public function page(string &$route, array &$data, string &$output): void {
		$end = stripos($output, '</head>');
		if (!$end || $this->config->get('ocn_seo_not_found_page') || !preg_match('/^\s*<!doctype html/i', $output)) {
			return;
		}

		$view = str_replace('extension/ocn_theme_ai_simple/', '', $route);
		$head = substr($output, 0, $end);
		$provider = (bool)$this->config->get('ai_simple_seo_provider');
		$listing = in_array($view, ['product/category', 'product/special', 'product/manufacturer_info', 'cms/blog'], true);
		$page = $listing ? (int)($this->request->get['page'] ?? 1) : 1;
		$variant = $listing && preg_grep('/^(?:sort$|order$|limit$|filter|ocf_)/', array_keys($this->request->get));
		if ($listing && ($page < 1 || ($page > 1 && empty($data[$view === 'cms/blog' ? 'articles' : 'products'])))) {
			$this->response->addHeader($this->request->server['SERVER_PROTOCOL'] . ' 404 Not Found');
			$this->response->addHeader('X-Robots-Tag: noindex, follow');
			$head = preg_replace('~<link\b[^>]*\brel=["\'](?:canonical|prev|next|alternate)["\'][^>]*>~i', '', $head);
			$output = $head . substr($output, $end);
			return;
		}
		$home = $view === 'common/home';
		$store = $this->text($this->config->get('config_name'));
		$title = preg_match('~<title>(.*?)</title>~is', $head, $match) ? $this->text($match[1]) : '';
		$title = $title ?: ($this->text($data['heading_title'] ?? '') ?: $store);
		$head = preg_replace_callback('~<title>\s*</title>~i', fn() => '<title>' . $this->escape($title) . '</title>', $head);
		if ($page > 1 && !($provider && $this->config->get('other_seo_pagination'))) {
			$suffix = (str_starts_with($this->config->get('config_language'), 'ru') ? ' — страница ' : ' — page ') . $page;
			if (!str_ends_with($title, $suffix)) {
				$title .= $suffix;
				$head = str_ireplace('</title>', $this->escape($suffix) . '</title>', $head);
			}
			$head = preg_replace_callback('~(<meta\b[^>]*\bname="description"[^>]*\bcontent=")([^"]+)(")~i', fn($m) => $m[1] . $m[2] . $this->escape($suffix) . $m[3], $head);
		}
		$body = substr($output, $end);
		if ($home && !preg_match('/<h1\b/i', $body)) {
			$body = preg_replace_callback('~<div id="content"[^>]*>~', fn($m) => $m[0] . '<h1 class="visually-hidden">' . $this->escape($title) . '</h1>', $body, 1);
		}

		$url = $this->pageUrl($view, $head);
		if (!$url) {
			return;
		}

		// An alternative page size may create pages beyond the default last page.
		// Only replace a core link, preserving a custom canonical from another provider.
		if ($variant && $page > 1 && !($provider && $this->config->get('other_seo_canonical')) && $url === $this->pageUrl($view, '')) {
			$url = $this->pageUrl($view, '', null, true);
			$head = preg_replace('~<link\b[^>]*\brel=["\'](?:canonical|prev|next)["\'][^>]*>~i', '', $head);
		}
		$tags = [];
		if (!preg_match('~<link\b[^>]*\brel\s*=\s*["\']canonical["\']~i', $head)) {
			$tags[] = '<link rel="canonical" href="' . $this->escape($url) . '"/>';
		}
		if ($variant && !($provider && $this->config->get('other_seo_noindex')) && !preg_match('~<meta\b[^>]*\bname\s*=\s*["\']robots["\']~i', $head)) {
			$tags[] = '<meta name="robots" content="noindex, follow"/>';
		}
		// Without rewritten URLs the core can resolve language links even when
		// a provider supplies only the canonical. Never override its own links.
		$managed = $provider && $this->config->get('other_seo_canonical');
		if (!$variant && $page === 1 && !preg_match('/\bhreflang\s*=|noindex/i', $head)
			&& (!$managed || (!$this->config->get('config_seo_url') && !isset($this->request->get['page'])))) {
			$tags = array_merge($tags, $this->alternates($view, $url));
		}

		$description = preg_match('~<meta\b[^>]*\bname="description"[^>]*\bcontent="([^"]*)"~i', $head, $match)
			? $this->text($match[1]) : $this->text($this->document->getDescription());
		if (!preg_match('~<meta\b[^>]*\bname=["\']description["\']~i', $head)) {
			$description = mb_substr($this->text($data['description'] ?? '') ?: $title, 0, 180);
			$tags[] = '<meta name="description" content="' . $this->escape($description) . '"/>';
		}

		$logo = (string)$this->config->get('config_logo');
		$logo = $logo && is_file(DIR_IMAGE . $logo) ? rtrim($this->config->get('config_url'), '/') . '/image/' . $logo : '';
		$image = $this->decode(($data['popup'] ?? '') ?: (($data['thumb'] ?? '') ?: $logo));
		$type = match ($view) {
			'product/product' => 'product',
			'cms/blog_info' => 'article',
			default => 'website'
		};
		foreach (['og' => 'property', 'twitter' => 'name'] as $prefix => $attribute) {
			if (preg_match('~<meta\b[^>]*(?:name|property)\s*=\s*["\']' . $prefix . ':~i', $head)) {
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
		preg_match_all('~<script\b[^>]*type\s*=\s*["\']application/ld\+json["\'][^>]*>(.*?)</script>~is', $output, $scripts);
		foreach ($scripts[1] as $json) {
			$tree = json_decode($json, true);
			if (is_array($tree)) {
				$this->collectTypes($tree, $existing);
			}
		}

		preg_match_all('~\bitemtype\s*=\s*["\']https?://schema\.org/([a-z]+)["\']~i', $output, $microdata);
		$existing = array_merge($existing, $microdata[1]);

		$nodes = [];
		if ($home) {
			$nodes[] = array_filter(['@type' => 'Organization', 'name' => $store, 'url' => $url, 'logo' => $logo]);
		} elseif ($type === 'article') {
			$nodes[] = array_filter(['@type' => 'Article', 'headline' => $this->text($data['heading_title'] ?? $title), 'url' => $url, 'description' => $description]);
		} elseif ($type === 'product' && !array_intersect(['Product', 'ProductGroup'], $existing) && !empty($data['product_id'])) {
			$nodes[] = $this->product($data, $url, $body);
		}

		if ($view === 'information/information' && !empty($data['ocn_landing_items']) && str_contains($output, 'data-ocn-landing')) {
			$products = [];
			foreach ($data['ocn_landing_items'] as $item) {
				$link = $this->decode($item['href']);
				if (!preg_match('~^https?://~i', $link) || preg_match('/token=/i', $link)) continue;
				$products[] = ['@type' => 'ListItem', 'position' => count($products) + 1, 'name' => $this->text($item['name']), 'url' => $link];
			}
			if ($products) $nodes[] = ['@type' => 'ItemList', 'name' => $this->text($data['heading_title'] ?? $title), 'itemListElement' => $products];
		}

		if (!$variant && !in_array('ItemList', $existing, true)
			&& in_array($view, ['product/category', 'product/manufacturer_info', 'product/special'], true)
			&& !preg_match('~<meta\b[^>]*name=["\']robots["\'][^>]*noindex~i', $head)) {
			$list = $this->visibleProducts($body, $url);
			if ($list) $nodes[] = ['@type' => 'ItemList', 'name' => $this->text($data['heading_title'] ?? $title), 'itemListElement' => $list];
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

	private function visibleProducts(string $body, string $canonical): array {
		if (!preg_match('~<!-- ocn-product-list:start -->(.*?)<!-- ocn-product-list:end -->~s', $body, $listing)) return [];
		preg_match_all('~<a\b[^>]*\shref="([^"]+)"[^>]*\bdata-ocn-product-name="\d+"[^>]*>(.*?)</a>~is', $listing[1], $matches, PREG_SET_ORDER);
		$origin = parse_url($canonical);
		$items = [];
		foreach ($matches as [, $href, $title]) {
			$href = $this->decode($href);
			$parts = parse_url($href);
			if (!is_array($parts) || isset($parts['user']) || isset($parts['pass']) ||
				!in_array($parts['scheme'] ?? '', ['http', 'https'], true) || ($parts['scheme'] ?? '') !== ($origin['scheme'] ?? '') ||
				($parts['host'] ?? '') !== ($origin['host'] ?? '') ||
				($parts['port'] ?? 0) !== ($origin['port'] ?? 0) ||
				preg_match('/(?:^|[?&])[^=&]*token=/i', $href) || isset($items[$href])) continue;
			$name = $this->text($title);
			if ($name !== '') $items[$href] = ['@type' => 'ListItem', 'position' => count($items) + 1, 'url' => $href, 'name' => $name];
		}
		return array_values($items);
	}

	private function collectTypes(array $tree, array &$types): void {
		foreach ((array)($tree['@type'] ?? []) as $type) {
			if (is_string($type)) $types[] = preg_replace('~^https?://schema\.org/~', '', $type);
		}
		foreach ($tree as $child) {
			if (is_array($child)) $this->collectTypes($child, $types);
		}
	}

	// Resolve each translated slug through the store's rewriter, never by editing a path.
	private function alternates(string $view, string $url): array {
		$code = $this->config->get('config_language');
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

		if (count($languages) < 2) return [];

		$current = $this->config->get('config_language_id');
		$urls = [];
		try {
			foreach ($languages as $language) {
				// OpenCart's keyword lookup uses config_language_id even with an explicit language parameter.
				$this->config->set('config_language_id', (int)$language['language_id']);
				$urls[$language['code']] = $this->pageUrl($view, '', $language['code']);
			}
		} finally {
			$this->config->set('config_language_id', $current);
		}
		if (($urls[$code] ?? '') !== $url || count(array_unique($urls)) !== count($urls)) return [];

		$links = [];
		foreach ($urls as $language => $link) {
			$links[] = '<link rel="alternate" hreflang="' . $this->escape($language) . '" href="' . $this->escape($link) . '"/>';
		}
		return $links;
	}

	private function pageUrl(string $view, string $head, ?string $language = null, bool $first = false): string {
		if (preg_match('~<link\b(?=[^>]*\brel\s*=\s*["\']canonical["\'])[^>]*\bhref\s*=\s*["\']([^"\']+)~i', $head, $match)) {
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
		$query = 'language=' . ($language ?? $this->config->get('config_language'));
		if ($key && isset($this->request->get[$key])) $query .= '&' . $key . '=' . (int)$this->request->get[$key];
		if ($view === 'product/category') $query .= '&path=' . preg_replace('/[^0-9_]/', '', $this->request->get['path'] ?? '');
		if (!$first && in_array($view, ['product/category', 'product/special', 'product/manufacturer_info', 'cms/blog']) && (int)($this->request->get['page'] ?? 1) > 1) {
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

		if (!empty($product['model'])) $node['model'] = $this->text($product['model']);
		// OpenCart 4.1 filters disabled identifiers before passing them to the view.
		foreach ($data['product_codes'] ?? [] as $identifier) {
			$key = strtolower($identifier['code']);
			$value = $this->text($identifier['value']);
			if (in_array($key, ['sku', 'mpn'], true) && $value !== '') $node[$key] = $value;
			if (in_array($key, ['gtin', 'upc', 'ean', 'jan'], true) && preg_match('/^(?:\d{8}|\d{12,14})$/D', $value)) {
				$node['gtin'] ??= $value;
			}
		}
		if (!empty($data['ocn_variants']['markup']) && str_contains($body, 'data-ocn-variants')) {
			$node += $data['ocn_variants']['markup'];
			if (($node['isVariantOf']['name'] ?? '') === $node['name']) {
				$node['name'] .= ' — ' . implode(', ', array_intersect_key($node, ['color' => true, 'size' => true]));
			}
		}
		// Do not publish customer group prices, hidden prices or a stale amount replaced by an extension.
		if (!$this->customer->isLogged() && !$this->config->get('config_customer_price') && !empty($data['price'])) {
			$currency = $this->session->data['currency'];
			$special = !empty($data['special']);
			$amount = $this->tax->calculate((float)$product[$special ? 'special' : 'price'], $product['tax_class_id'], $this->config->get('config_tax'));
			if ($this->currency->format($amount, $currency) === $data[$special ? 'special' : 'price']) {
				$stock = (int)$product['quantity'] >= max(1, (int)($product['minimum'] ?? 1));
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
