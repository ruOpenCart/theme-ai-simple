<?php
namespace Opencart\Catalog\Controller\Extension\OcnPopular\Module;
/**
 * Модуль «Популярные категории».
 *
 * Handcrafted OpenCart extension (no TGO).
 *
 * @see https://ocn.design
 */
class Popular extends \Opencart\System\Engine\Controller {
	/**
	 * @var bool
	 */
	private static bool $assets = false;

	/**
	 * Wall из блоков категорий, собранных в админке.
	 *
	 * @param array<string, mixed> $setting
	 *
	 * @return string
	 */
	public function index(array $setting): string {
		$this->load->language('extension/ocn_popular/module/popular');
		$this->load->model('catalog/category');
		$this->load->model('tool/image');

		static $module = 0;

		$width = (int) ($setting['width'] ?? 300);
		$height = (int) ($setting['height'] ?? 200);

		if ($width < 1 || $height < 1) {
			return '';
		}

		$columns = [];

		foreach (['sm' => 1, 'md' => 2, 'lg' => 2, 'xl' => 3, 'xxl' => 3] as $breakpoint => $default) {
			$value = (int) ($setting['columns_' . $breakpoint] ?? $default);

			$columns[$breakpoint] = in_array($value, [1, 2, 3, 4, 5, 6], true) ? $value : $default;
		}

		$layout = ($setting['layout'] ?? '') === 'right' ? 'right' : 'bottom';

		// Заголовок на витрине берётся по текущему языку; строка — старая совместимость.
		if (isset($setting['title']) && is_array($setting['title'])) {
			$title = trim((string) ($setting['title'][(int) $this->config->get('config_language_id')] ?? ''));
		} else {
			$title = trim((string) ($setting['title'] ?? ''));
		}

		$blocks = [];

		if (!empty($setting['blocks']) && is_array($setting['blocks'])) {
			foreach ($setting['blocks'] as $block) {
				$category_id = (int) ($block['category_id'] ?? 0);

				if ($category_id > 0) {
					$blocks[] = [
						'category_id'   => $category_id,
						'title'         => trim((string) ($block['title'] ?? '')),
						'subcategories' => array_map('intval', (array) ($block['subcategories'] ?? [])),
						'sort_order'    => (int) ($block['sort_order'] ?? 0),
					];
				}
			}
		}

		usort($blocks, function (array $a, array $b): int {
			return $a['sort_order'] <=> $b['sort_order'];
		});

		$data['categories'] = [];

		foreach ($blocks as $block) {
			$category = $this->model_catalog_category->getCategory($block['category_id']);

			if (!$category) {
				continue;
			}

			$image = html_entity_decode((string) ($category['image'] ?? ''), ENT_QUOTES, 'UTF-8');

			if ($image !== '' && is_file(DIR_IMAGE . $image)) {
				$thumb = $this->model_tool_image->resize($image, $width, $height);
			} else {
				$thumb = $this->model_tool_image->resize('no_image.png', $width, $height);
			}

			if ($thumb === '') {
				continue;
			}

			$children = [];

			if ($block['subcategories']) {
				foreach ($this->model_catalog_category->getCategories($block['category_id']) as $child) {
					if (in_array((int) $child['category_id'], $block['subcategories'], true)) {
						$children[] = [
							'name' => (string) $child['name'],
							'href' => $this->url->link('product/category', 'path=' . (int) $child['category_id'])
						];
					}
				}
			}

			$data['categories'][] = [
				'name'     => $block['title'] !== '' ? $block['title'] : (string) $category['name'],
				'href'     => $this->url->link('product/category', 'path=' . $block['category_id']),
				'image'    => $thumb,
				'children' => $children
			];
		}

		if (!$data['categories']) {
			return '';
		}

		if (!self::$assets) {
			$this->document->addStyle('extension/ocn_popular/catalog/view/stylesheet/popular.css');

			self::$assets = true;
		}

		$data['module'] = $module++;
		$data['layout'] = $layout;
		$data['row_class'] = 'row-cols-' . $columns['sm'] . ' row-cols-md-' . $columns['md'] . ' row-cols-lg-' . $columns['lg'] . ' row-cols-xl-' . $columns['xl'] . ' row-cols-xxl-' . $columns['xxl'];
		$data['title'] = $title;
		$data['width'] = $width;
		$data['height'] = $height;
		$data['text_popular'] = $this->language->get('text_popular');
		$data['text_all_categories'] = $this->language->get('text_all_categories');

		return $this->load->view('extension/ocn_popular/module/popular', $data);
	}
}
