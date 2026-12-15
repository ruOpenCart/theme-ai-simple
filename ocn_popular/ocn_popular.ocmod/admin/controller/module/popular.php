<?php
namespace Opencart\Admin\Controller\Extension\OcnPopular\Module;
/**
 * Модуль «Популярные категории».
 *
 * Handcrafted OpenCart extension (no TGO).
 *
 * @see https://ocn.design
 */
class Popular extends \Opencart\System\Engine\Controller {
	/**
	 * @param array<string, mixed> $data
	 *
	 * @return void
	 */
	public function index(array $data = []): void {
		$this->load->language('extension/ocn_popular/module/popular');

		$this->document->setTitle($this->language->get('heading_title'));

		if (isset($this->request->get['module_id'])) {
			$this->load->model('setting/module');

			$module = $this->model_setting_module->getModule($this->request->get['module_id']);
		} else {
			$module = '';
		}

		$data['breadcrumbs'] = [];

		$data['breadcrumbs'][] = [
			'text' => $this->language->get('text_home'),
			'href' => $this->url->link('common/dashboard', 'user_token=' . $this->session->data['user_token'])
		];

		$data['breadcrumbs'][] = [
			'text' => $this->language->get('heading_title'),
			'href' => $this->url->link('extension/ocn_popular/module/popular', 'user_token=' . $this->session->data['user_token'] . (isset($this->request->get['module_id']) ? '&module_id=' . $this->request->get['module_id'] : ''))
		];

		$data['cancel'] = $this->url->link('marketplace/installer/installer', 'user_token=' . $this->session->data['user_token']);

		if (isset($this->request->get['module_id'])) {
			$data['save'] = $this->url->link('extension/ocn_popular/module/popular.save', 'user_token=' . $this->session->data['user_token'] . '&module_id=' . $this->request->get['module_id']);
			$data['back'] = $this->url->link('extension/ocn_popular/module/popular', 'user_token=' . $this->session->data['user_token'] . '&module_id=' . $this->request->get['module_id']);
		} else {
			$data['save'] = $this->url->link('extension/ocn_popular/module/popular.save', 'user_token=' . $this->session->data['user_token']);
			$data['back'] = $this->url->link('extension/ocn_popular/module/popular', 'user_token=' . $this->session->data['user_token']);
		}

		$data['user_token'] = $this->session->data['user_token'];

		// AJAX-подгрузка списка подкатегорий для блока.
		$data['subcategories_url'] = $this->url->link('extension/ocn_popular/module/popular.getSubcategories', 'user_token=' . $this->session->data['user_token']);

		$this->load->model('extension/ocn_popular/category');

		// Языки магазина. Картинку флага модель языков не отдаёт (в таблице её нет),
		// поэтому собираем путь к флагу по той же схеме, что и ядро.
		$this->load->model('localisation/language');

		$languages = $this->model_localisation_language->getLanguages();

		foreach ($languages as $key => $language) {
			if ($language['extension']) {
				$image = 'extension/' . $language['extension'] . '/catalog/language/' . $language['code'] . '/' . $language['code'] . '.png';
			} else {
				$image = 'catalog/language/' . $language['code'] . '/' . $language['code'] . '.png';
			}

			$languages[$key]['image'] = HTTP_CATALOG . $image;
		}

		$data['languages'] = $languages;

		$setting = [];

		// getModule() уже возвращает декодированный массив настроек.
		if (is_array($module) && $module) {
			$setting = $module;
		}

		if (isset($this->request->post['name'])) {
			$data['name'] = $this->request->post['name'];
		} elseif (isset($setting['name'])) {
			$data['name'] = $setting['name'];
		} else {
			$data['name'] = '';
		}

		// Заголовки модуля на витрине по языкам.
		if (isset($this->request->post['title']) && is_array($this->request->post['title'])) {
			$titles = $this->request->post['title'];
		} elseif (isset($setting['title']) && is_array($setting['title'])) {
			$titles = $setting['title'];
		} elseif (isset($setting['title']) && is_string($setting['title'])) {
			// Совместимость со старыми настройками, где заголовок был одной строкой.
			$titles = [];

			foreach ($languages as $language) {
				$titles[$language['language_id']] = $setting['title'];
			}
		} else {
			$titles = [];
		}

		$data['titles'] = $titles;

		// Блоки категорий.
		if (isset($this->request->post['blocks']) && is_array($this->request->post['blocks'])) {
			$blocks = $this->request->post['blocks'];
		} elseif (!empty($setting['blocks'])) {
			$blocks = $setting['blocks'];
		} else {
			$blocks = [];
		}

		foreach ($blocks as $key => $block) {
			$category_id = (int) ($block['category_id'] ?? 0);

			$blocks[$key]['category_id'] = $category_id;
			$blocks[$key]['title'] = $block['title'] ?? '';
			$blocks[$key]['sort_order'] = (int) ($block['sort_order'] ?? 0);

			$checked = array_map('intval', (array) ($block['subcategories'] ?? []));

			$blocks[$key]['subcategories'] = $checked;

			if ($category_id > 0) {
				$category = $this->model_extension_ocn_popular_category->getCategory($category_id);

				$blocks[$key]['category_name'] = $category ? $category['name'] : '';
				$blocks[$key]['children'] = $this->model_extension_ocn_popular_category->getChildren($category_id);
			} else {
				$blocks[$key]['category_name'] = '';
				$blocks[$key]['children'] = [];
			}
		}

		$data['blocks'] = $blocks;

		// Все категории магазина одним списком с отступами для дерева.
		$data['categories'] = $this->getCategoryOptions();

		$defaults = [
			'width' => 300,
			'height' => 200,
			'columns_sm' => 1,
			'columns_md' => 2,
			'columns_lg' => 2,
			'columns_xl' => 3,
			'columns_xxl' => 3,
			'layout' => 'bottom',
			'status' => 1,
		];

		foreach ($defaults as $key => $default) {
			if (isset($this->request->post[$key])) {
				$data[$key] = $this->request->post[$key];
			} elseif (isset($setting[$key])) {
				$data[$key] = $setting[$key];
			} else {
				$data[$key] = $default;
			}
		}

		if (isset($this->request->post['module_id']) || isset($this->request->get['module_id'])) {
			$data['module_id'] = (int) ($this->request->post['module_id'] ?? $this->request->get['module_id']);
		} elseif (!empty($setting['module_id'])) {
			$data['module_id'] = (int) $setting['module_id'];
		} else {
			$data['module_id'] = 0;
		}

		$data['header'] = $this->load->controller('common/header');
		$data['column_left'] = $this->load->controller('common/column_left');
		$data['footer'] = $this->load->controller('common/footer');

		$this->response->setOutput($this->load->view('extension/ocn_popular/module/popular', $data));
	}

	/**
	 * @return void
	 */
	public function save(): void {
		$this->load->language('extension/ocn_popular/module/popular');

		$json = [];

		$this->load->model('setting/module');

		if (isset($this->request->get['module_id'])) {
			$module_id = (int) $this->request->get['module_id'];
		} else {
			$module_id = 0;
		}

		if (!$this->user->hasPermission('modify', 'extension/ocn_popular/module/popular')) {
			$json['error']['warning'] = $this->language->get('error_permission');
		}

		if ($module_id) {
			$module = $this->model_setting_module->getModule($module_id);

			if (!$module) {
				$json['error']['warning'] = $this->language->get('error_module');
			}
		}

		$name = trim((string) ($this->request->post['name'] ?? ''));

		if (mb_strlen($name, 'UTF-8') < 3 || mb_strlen($name, 'UTF-8') > 64) {
			$json['error']['name'] = $this->language->get('error_name');
		}

		$this->load->model('localisation/language');

		$languages = $this->model_localisation_language->getLanguages();

		$titles = [];

		foreach ($languages as $language) {
			$language_id = (int) $language['language_id'];

			$title = trim((string) ($this->request->post['title'][$language_id] ?? ''));

			if (mb_strlen($title, 'UTF-8') > 255) {
				$json['error']['title'] = $this->language->get('error_title');

				break;
			}

			if ($title !== '') {
				$titles[$language_id] = $title;
			}
		}

		$this->load->model('extension/ocn_popular/category');

		$blocks = [];

		if (!empty($this->request->post['blocks']) && is_array($this->request->post['blocks'])) {
			foreach ($this->request->post['blocks'] as $block) {
				$category_id = (int) ($block['category_id'] ?? 0);

				// Пустые заготовки блоков (их рисует JS при открытии формы) просто отбрасываем.
				if ($category_id <= 0) {
					continue;
				}

				if (!$this->model_extension_ocn_popular_category->getCategory($category_id)) {
					$json['error']['category'] = $this->language->get('error_category');

					break;
				}

				$subcategory_ids = [];

				if (!empty($block['subcategories']) && is_array($block['subcategories'])) {
					foreach ($block['subcategories'] as $subcategory_id) {
						$subcategory_id = (int) $subcategory_id;

						if ($subcategory_id > 0 && !in_array($subcategory_id, $subcategory_ids)) {
							$subcategory_ids[] = $subcategory_id;
						}
					}
				}

				$blocks[] = [
					'category_id'   => $category_id,
					'title'         => trim((string) ($block['title'] ?? '')),
					'subcategories' => $subcategory_ids,
					'sort_order'    => (int) ($block['sort_order'] ?? 0),
				];
			}
		}

		if (!$blocks) {
			$json['error']['blocks'] = $this->language->get('error_blocks');
		}

		$layout = (string) ($this->request->post['layout'] ?? 'bottom');

		if (!in_array($layout, ['bottom', 'right'])) {
			$layout = 'bottom';
		}

		$numeric = [
			'width'       => [1, 4000, 300],
			'height'      => [1, 4000, 200],
			'columns_sm'  => [1, 6, 1],
			'columns_md'  => [1, 6, 2],
			'columns_lg'  => [1, 6, 2],
			'columns_xl'  => [1, 6, 3],
			'columns_xxl' => [1, 6, 3],
		];

		$setting = [
			'name'   => $name,
			'title'  => $titles,
			'blocks' => $blocks,
			'layout' => $layout,
			'status' => !empty($this->request->post['status']) ? 1 : 0,
		];

		foreach ($numeric as $key => [$min, $max, $default]) {
			$value = (int) ($this->request->post[$key] ?? 0);

			if ($value < $min || $value > $max) {
				$json['error'][$key] = $this->language->get('error_range');

				$value = $default;
			}

			$setting[$key] = $value;
		}

		if (!$json) {
			$setting['module_id'] = $module_id;

			if ($module_id) {
				$this->model_setting_module->editModule($module_id, $setting);
			} else {
				$module_id = $this->model_setting_module->addModule('ocn_popular.popular', $setting);

				$setting['module_id'] = $module_id;

				$this->model_setting_module->editModule($module_id, $setting);
			}

			$json['redirect'] = $this->url->link('extension/ocn_popular/module/popular', 'user_token=' . $this->session->data['user_token'] . '&module_id=' . $module_id);
		}

		$this->response->setOutput(json_encode($json));
	}

	/**
	 * Список подкатегорий категории — для чекбоксов блока.
	 *
	 * @return void
	 */
	public function getSubcategories(): void {
		$this->load->language('extension/ocn_popular/module/popular');

		$json = [];

		if (!$this->user->isLogged() || !$this->user->hasPermission('access', 'extension/ocn_popular/module/popular')) {
			$json['error'] = $this->language->get('error_permission');
		} else {
			$category_id = (int) ($this->request->get['category_id'] ?? 0);

			if ($category_id <= 0) {
				$json['error'] = $this->language->get('error_category');
			} else {
				$this->load->model('extension/ocn_popular/category');

				$json = $this->model_extension_ocn_popular_category->getChildren($category_id);
			}
		}

		$this->response->setOutput(json_encode($json));
	}

	/**
	 * Плоский список категорий с отступом для дерева в <select>.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function getCategoryOptions(): array {
		$this->load->model('extension/ocn_popular/category');

		$categories = $this->model_extension_ocn_popular_category->getAllCategories();

		$children = [];

		foreach ($categories as $category) {
			$children[(int) $category['parent_id']][] = $category;
		}

		$options = [];

		$walk = function (int $parent_id, int $level) use (&$walk, &$options, &$children): void {
			if (empty($children[$parent_id])) {
				return;
			}

			foreach ($children[$parent_id] as $category) {
				$options[] = [
					'category_id' => (int) $category['category_id'],
					'name'        => str_repeat('-', $level * 3) . ' ' . $category['name'],
				];

				$walk((int) $category['category_id'], $level + 1);
			}
		};

		$walk(0, 0);

		return $options;
	}
}
