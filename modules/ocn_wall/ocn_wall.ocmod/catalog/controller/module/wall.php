<?php
namespace Opencart\Catalog\Controller\Extension\OcnWall\Module;

class Wall extends \Opencart\System\Engine\Controller {
	public function index(array $setting): string {
		static $module = 0;

		$source = $setting['source'] ?? 'root';
		$layout = $setting['layout'] ?? 'tiles';
		$sort = $setting['sort'] ?? 'default';
		$mode = $layout === 'chips' ? 'icon' : ($setting['image_mode'] ?? 'category');
		$ids = array_map('intval', (array)($setting['category_ids'] ?? []));
		$parent_id = (int)($setting['parent_id'] ?? 0);
		$limit = max(0, (int)($setting['limit'] ?? 0));
		$width = (int)($setting['width'] ?? 300);
		$height = (int)($setting['height'] ?? 200);

		if ($width < 1 || $height < 1 || ($source === 'children' && !$parent_id)) {
			return '';
		}

		if ($source === 'children') {
			$this->load->model('catalog/category');

			if (!$this->model_catalog_category->getCategory($parent_id)) {
				return '';
			}
		}

		$this->load->model('extension/ocn_wall/wall');
		$parent = $source === 'manual' ? null : ($source === 'children' ? $parent_id : 0);
		$categories = $this->model_extension_ocn_wall_wall->getCategories($parent, $ids);
		$counts = [];

		if (!empty($setting['show_count']) || !empty($setting['hide_empty']) || $sort === 'count_desc') {
			$counts = $this->model_extension_ocn_wall_wall->getCounts(array_keys($categories));
		}

		if (!empty($setting['hide_empty'])) {
			$categories = array_filter($categories, static fn($id) => !empty($counts[$id]), ARRAY_FILTER_USE_KEY);
		}

		if (!$categories) {
			return '';
		}

		if ($sort === 'count_desc') {
			uksort($categories, static fn($a, $b) => ($counts[$b] ?? 0) <=> ($counts[$a] ?? 0));
		} elseif ($sort === 'name_asc' || $sort === 'name_desc') {
			$direction = $sort === 'name_asc' ? 1 : -1;
			uasort($categories, static fn($a, $b) => $direction * strnatcmp(mb_strtolower($a['name']), mb_strtolower($b['name'])));
		}

		$this->load->language('extension/ocn_wall/module/wall');
		$this->load->model('tool/image');
		$language = $this->config->get('config_language');
		$data['categories'] = [];

		foreach ($categories as $id => $category) {
			if ($limit && count($data['categories']) >= $limit) {
				break;
			}

			$thumb = '';
			if ($mode === 'custom' && !empty($setting['images'][$id])) {
				$thumb = $this->model_tool_image->resize($setting['images'][$id], $width, $height);
			}

			if (!$thumb && $mode !== 'icon' && $category['image'] && $category['image'] !== 'no_image.png') {
				$thumb = $this->model_tool_image->resize($category['image'], $width, $height);
			}

			$icon = $setting['icons'][$id] ?? 'layer-group';
			$data['categories'][] = [
				'name'  => $category['name'],
				'href'  => $this->url->link('product/category', 'language=' . $language . '&path=' . implode('_', $category['path'])),
				'image' => $thumb,
				'icon'  => preg_match('/^[a-z0-9-]+$/D', $icon) ? $icon : 'layer-group',
				'count' => (int)($counts[$id] ?? 0)
			];
		}

		$this->document->addStyle('extension/ocn_wall/catalog/view/stylesheet/wall.css?v=' . filemtime(dirname(__DIR__, 2) . '/view/stylesheet/wall.css'));
		if ($layout === 'carousel') {
			$this->document->addScript('extension/ocn_wall/catalog/view/javascript/wall.js');
		}

		$title = $setting['title'] ?? '';
		$data['title'] = trim(is_array($title) ? ($title[$this->config->get('config_language_id')] ?? '') : $title);
		$data['module'] = $module++;
		$data['layout'] = in_array($layout, ['list', 'carousel', 'circles', 'chips'], true) ? $layout : 'tiles';
		$data['columns'] = $this->columns($setting);
		$data['show_count'] = !empty($setting['show_count']);
		$data['width'] = $width;
		$data['height'] = $height;
		foreach (['text_wall', 'text_wall_prev', 'text_wall_next', 'text_wall_products'] as $key) {
			$data[$key] = $this->language->get($key);
		}

		return $this->load->view('extension/ocn_wall/module/wall', $data);
	}

	private function columns(array $setting): array {
		// Legacy "columns" used fewer tiles on phones and tablets.
		$n = max(1, min(6, (int)($setting['columns'] ?? 4)));
		$columns = [
			'sm' => $n <= 2 ? 1 : 2,
			'md' => $n > 4 ? 3 : $n,
			'lg' => $n,
			'xl' => $n,
			'xxl' => $n
		];

		foreach ($columns as $size => $default) {
			$columns[$size] = max(1, min(6, (int)($setting['columns_' . $size] ?? $default)));
		}

		return $columns;
	}
}
