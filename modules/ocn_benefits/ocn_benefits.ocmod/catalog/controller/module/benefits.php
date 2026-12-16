<?php
namespace Opencart\Catalog\Controller\Extension\OcnBenefits\Module;

use Opencart\System\Library\Extension\OcnBenefits\Benefits as BenefitRules;

require_once dirname(__DIR__, 3) . '/system/library/benefits.php';

class Benefits extends \Opencart\System\Engine\Controller {
	public function index(array $setting): string {
		$language_id = (int)$this->config->get('config_language_id');
		$items = [];
		foreach ($setting['items'] ?? [] as $item) {
			$description = $item['description'][$language_id] ?? [];
			$title = $this->plain($description['title'] ?? '');
			if ($title === '') {
				continue;
			}

			$link = $description['link'] ?? '';
			$thumb = '';
			if (BenefitRules::validImage($item['image'] ?? '')) {
				$this->load->model('tool/image');
				$thumb = $this->model_tool_image->resize($item['image'], 96, 96);
			}
			$items[] = [
				'title'      => $title,
				'text'       => $this->plain($description['text'] ?? ''),
				'link'       => BenefitRules::validLink($link) ? $this->plain($link) : '',
				'icon'       => in_array($item['icon'] ?? '', BenefitRules::ICONS, true) ? $item['icon'] : 'circle-check',
				'thumb'      => $thumb,
				'sort_order' => (int)($item['sort_order'] ?? 0)
			];
		}

		if (!$items) {
			return '';
		}

		usort($items, static fn(array $a, array $b): int => $a['sort_order'] <=> $b['sort_order']);
		$this->load->language('extension/ocn_benefits/module/benefits');
		$this->document->addStyle('extension/ocn_benefits/catalog/view/stylesheet/benefits.css?v=' . filemtime(dirname(__DIR__, 2) . '/view/stylesheet/benefits.css'));
		$product = ($setting['layout'] ?? '') === 'product';
		$html = $this->load->view('extension/ocn_benefits/module/benefits', [
			'items' => $items,
			'columns' => BenefitRules::columns($setting),
			'title' => $this->plain($setting['title'][$language_id] ?? ''),
			'label' => $this->language->get('text_ocn_benefits'),
			'product' => $product
		]);

		// Product renders layout modules before its own view. Preserve layout order.
		if ($product && ($this->request->get['route'] ?? '') === 'product/product'
				&& $this->config->get('config_theme') === 'ai_simple' && $this->config->get('theme_ai_simple_status')) {
			$this->config->set('ocn_product_benefits', $this->config->get('ocn_product_benefits') . $html);
			return '';
		}

		return $html;
	}

	private function plain(string $value): string {
		return trim(html_entity_decode($value, ENT_QUOTES, 'UTF-8'));
	}
}
