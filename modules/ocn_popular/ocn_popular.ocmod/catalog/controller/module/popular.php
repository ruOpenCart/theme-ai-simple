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
	 * Популярные категории, выбранные в админке.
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

		$layout = $setting['layout'] ?? 'bottom';
		if (!in_array($layout, ['right', 'directory', 'accordion'], true)) {
			$layout = 'bottom';
		}

		// Заголовок на витрине берётся по текущему языку; строка — старая совместимость.
		if (isset($setting['title']) && is_array($setting['title'])) {
			$title = trim((string) ($setting['title'][(int) $this->config->get('config_language_id')] ?? ''));
		} else {
			$title = trim((string) ($setting['title'] ?? ''));
		}

		$blocks = [];
		$language_id = (int)$this->config->get('config_language_id');
		$hide_empty = !empty($setting['hide_empty']);
		if ($hide_empty) {
			$this->load->model('catalog/product');
		}

		$availability = [];
		$visible = function (int $id) use ($hide_empty, &$availability): bool {
			return !$hide_empty || ($availability[$id] ??= $this->model_catalog_product->getTotalProducts([
				'filter_category_id' => $id,
				'filter_sub_category' => true
			]) > 0);
		};

		if (!empty($setting['blocks']) && is_array($setting['blocks'])) {
			foreach ($setting['blocks'] as $block) {
				$category_id = (int) ($block['category_id'] ?? 0);

				if ($category_id > 0 && ($block['status'] ?? 1)) {
					$heading = $block['title'] ?? '';
					$blocks[] = [
						'category_id'   => $category_id,
						'title'         => trim((string)(is_array($heading) ? ($heading[$language_id] ?? '') : $heading)),
						'image'         => (string)($block['image'] ?? ''),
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
		$language = $this->config->get('config_language');
		$categories = [];

		foreach ($blocks as $block) {
			$category = $categories[$block['category_id']] ??= $this->model_catalog_category->getCategory($block['category_id']);

			if (!$category || !$visible($block['category_id'])) {
				continue;
			}

			// A block can start anywhere in the tree. Preserve its ancestors for breadcrumbs.
			$path = [$block['category_id']];
			$parent_id = (int)$category['parent_id'];

			while ($parent_id && !in_array($parent_id, $path, true)) {
				$parent = $categories[$parent_id] ??= $this->model_catalog_category->getCategory($parent_id);

				if (!$parent) {
					break;
				}

				array_unshift($path, $parent_id);
				$parent_id = (int)$parent['parent_id'];
			}

			$query = 'language=' . $language . '&path=' . implode('_', $path);
			$thumb = '';
			if ($layout !== 'directory') {
				$thumb = $block['image'] ? $this->model_tool_image->resize($block['image'], $width, $height) : '';
				$image = (string)($category['image'] ?? '');
				if (!$thumb && $image !== '' && $image !== 'no_image.png') {
					$thumb = $this->model_tool_image->resize($image, $width, $height);
				}
			}

			$children = [];

			if ($block['subcategories']) {
				foreach ($this->model_catalog_category->getCategories($block['category_id']) as $child) {
					if (in_array((int) $child['category_id'], $block['subcategories'], true) && $visible((int)$child['category_id'])) {
						$children[] = [
							'name' => (string) $child['name'],
							'href' => $this->url->link('product/category', $query . '_' . (int) $child['category_id'])
						];
					}
				}
			}

			$data['categories'][] = [
				'name'     => $block['title'] !== '' ? $block['title'] : (string) $category['name'],
				'href'     => $this->url->link('product/category', $query),
				'image'    => $thumb,
				'children' => $children
			];
		}

		if (!$data['categories']) {
			return '';
		}

		if (!self::$assets) {
			$this->document->addStyle('extension/ocn_popular/catalog/view/stylesheet/popular.css?v=' . filemtime(dirname(__DIR__, 2) . '/view/stylesheet/popular.css'));

			self::$assets = true;
		}

		$data['module'] = $module++;
		$data['layout'] = $layout;
		$data['row_class'] = 'row-cols-' . $columns['sm'] . ' md:row-cols-' . $columns['md'] . ' lg:row-cols-' . $columns['lg'] . ' xl:row-cols-' . $columns['xl'] . ' 2xl:row-cols-' . $columns['xxl'];
		$data['title'] = $title;
		$data['width'] = $width;
		$data['height'] = $height;
		$data['text_popular'] = $this->language->get('text_popular');
		$data['text_all_products'] = $this->language->get('text_all_products');
		$data['child_limit'] = max(0, (int)($setting['child_limit'] ?? 0));
		$data['text_more'] = $this->language->get('text_more');
		$data['text_less'] = $this->language->get('text_less');
		$data['text_subcategories'] = $this->language->get('text_subcategories');

		return $this->load->view('extension/ocn_popular/module/popular', $data);
	}
}
