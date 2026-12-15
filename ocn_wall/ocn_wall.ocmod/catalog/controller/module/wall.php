<?php
namespace Opencart\Catalog\Controller\Extension\OcnWall\Module;
/**
 * Class Wall
 *
 * @package Opencart\Catalog\Controller\Extension\OcnWall\Module
 */
class Wall extends \Opencart\System\Engine\Controller {
	/**
	 * @var bool
	 */
	private static bool $assets = false;

	/**
	 * Index
	 *
	 * @param array<string, mixed> $setting
	 *
	 * @return string
	 */
	public function index(array $setting): string {
		$this->load->language('extension/ocn_wall/module/wall');
		$this->load->model('catalog/category');
		$this->load->model('tool/image');

		static $module = 0;

		$width = (int)($setting['width'] ?? 300);
		$height = (int)($setting['height'] ?? 200);

		if ($width < 1 || $height < 1) {
			return '';
		}

		$columns = (int)($setting['columns'] ?? 4);

		if (!in_array($columns, [1, 2, 3, 4, 5, 6], true)) {
			$columns = 4;
		}

		$limit = (int)($setting['limit'] ?? 0);

		$categories = $this->model_catalog_category->getCategories(0);

		$data['categories'] = [];

		foreach ($categories as $category) {
			if ($limit > 0 && count($data['categories']) >= $limit) {
				break;
			}

			$image = html_entity_decode((string)($category['image'] ?? ''), ENT_QUOTES, 'UTF-8');

			if ($image !== '' && is_file(DIR_IMAGE . $image)) {
				$thumb = $this->model_tool_image->resize($image, $width, $height);
			} else {
				$thumb = $this->model_tool_image->resize('no_image.png', $width, $height);
			}

			if ($thumb === '') {
				continue;
			}

			$data['categories'][] = [
				'name'  => (string)$category['name'],
				'href'  => $this->url->link('product/category', 'path=' . (int)$category['category_id']),
				'image' => $thumb
			];
		}

		if (!$data['categories']) {
			return '';
		}

		if (!self::$assets) {
			$this->document->addStyle('extension/ocn_wall/catalog/view/stylesheet/wall.css');
			self::$assets = true;
		}

		$row_classes = [
			1 => 'row-cols-1',
			2 => 'row-cols-1 row-cols-sm-2',
			3 => 'row-cols-2 row-cols-md-3',
			4 => 'row-cols-2 row-cols-md-4',
			5 => 'row-cols-2 row-cols-lg-5',
			6 => 'row-cols-3 row-cols-lg-6'
		];

		$data['module'] = $module++;
		$data['row_class'] = $row_classes[$columns];
		$data['title'] = trim((string)($setting['title'] ?? ''));
		$data['width'] = $width;
		$data['height'] = $height;
		$data['text_wall'] = $this->language->get('text_wall');

		return $this->load->view('extension/ocn_wall/module/wall', $data);
	}
}
