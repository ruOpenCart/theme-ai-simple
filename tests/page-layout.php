<?php
use Opencart\System\Library\Extension\OcnThemeAiSimple\HomeLayout;
require dirname(__DIR__) . '/ocn_theme_ai_simple.ocmod/system/library/home_layout.php';

foreach (HomeLayout::PAGES as $type => $keys) {
    $default = HomeLayout::page($type, null);
    if ($default['enabled'] || array_keys($default['blocks']) !== $keys) {
        throw new RuntimeException($type . ' defaults');
    }
    $rows = array_fill_keys(array_reverse($keys), ['device'=>'hidden', 'tone'=>'bad', 'space'=>'-1', 'width'=>'4']);
    $rows['unknown'] = [];
    $blocks = HomeLayout::page($type, ['enabled'=>'1', 'blocks'=>$rows])['blocks'];
    if (array_keys($blocks) !== array_reverse($keys)) throw new RuntimeException('order');
    foreach ($blocks as $key => $block) {
        $device = in_array($key, ['intro', 'article', 'listing'], true) ? 'all' : 'hidden';
        if ($block['device'] !== $device || $block['width'] !== ($key === 'listing' ? '12' : '4')
            || $block['tone'] !== 'none' || $block['space'] !== '0') {
            throw new RuntimeException($key);
        }
    }
}
echo "Page layouts OK", PHP_EOL;
