<?php
namespace Opencart\Catalog\Controller\Extension\OcnThemeAiSimple\Startup;
use Opencart\System\Library\Extension\OcnThemeAiSimple\HomeLayout;
require_once DIR_EXTENSION . 'ocn_theme_ai_simple/system/library/home_layout.php';

class HomeBuilder extends \Opencart\System\Engine\Controller {
    public function replace(string &$route, array &$args): void {
        if (($this->request->get['route'] ?? 'common/home') !== 'common/home') return;
        $route = 'extension/ocn_theme_ai_simple/startup/home_builder.' . ($route === 'common/content_top' ? 'render' : 'emptySlot');
    }

    public function emptySlot(): string {
        return '';
    }

    public function render(): string {
        $blocks = HomeLayout::blocks($this->db, (int)$this->config->get('config_store_id'), (int)$this->config->get('config_layout_id'), $this->config->get('theme_ai_simple_home'));
        $this->load->model('setting/module');
        $items = [];
        foreach ($blocks as $key=>$block) {
            if ($block['device'] === 'hidden') continue;
            $part = explode('.', $block['code']);
            $route = 'extension/' . $part[0] . '/module/' . $part[1];
            $settings = isset($part[2]) ? $this->model_setting_module->getModule((int)$part[2]) : ['status'=>$this->config->get('module_' . $part[1] . '_status')];
            if (empty($settings['status'])) continue;
            $html = isset($part[2]) ? $this->load->controller($route, $settings) : $this->load->controller($route);
            if (is_string($html) && trim($html) !== '') $items[$key] = $block + ['html'=>$html];
        }
        return $this->load->view('extension/ocn_theme_ai_simple/common/home_blocks', ['items'=>$items, 'finish'=>HomeLayout::finish($this->config->get('theme_ai_simple_home'))]);
    }
}

