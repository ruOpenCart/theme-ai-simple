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
$base = HomeLayout::page('category', []);
$item = ['enabled'=>1, 'finish'=>['radius'=>'24','gap'=>'32','border'=>'accent','shadow'=>'bad']] + $base;
$draft = HomeLayout::drafts('category', json_encode(['base'=>$base, 'items'=>[20=>$item]]));
if ($draft['base'] != $base || $draft['items'][20]['finish'] !== ['radius'=>'24','shadow'=>'none','border'=>'accent','gap'=>'32']) {
    throw new RuntimeException('Scoped appearance');
}
foreach (['', '{}', '[]', json_encode(['base'=>$base,'items'=>[-1=>$item]]), json_encode(['base'=>$base,'items'=>[1=>[]]])] as $invalid) {
    if (HomeLayout::drafts('category', $invalid) !== null) throw new RuntimeException('Invalid draft accepted');
}
if (HomeLayout::clean(['finish'=>['radius'=>'0;color:red']])['finish']['radius'] !== 'auto') throw new RuntimeException('Unsafe radius');
$legacy = HomeLayout::page('category', ['blocks' => ['intro' => ['width' => '8', 'device' => 'desktop']]])['blocks']['intro'];
if ($legacy['tablet_width'] !== 'auto' || $legacy['phone_width'] !== '12' || $legacy['frame'] !== 'inherit') {
    throw new RuntimeException('Legacy responsive defaults');
}
$options = ['tablet_width' => '6', 'phone_width' => '6', 'frame' => 'accent', 'device' => 'tablet'];
$layout = HomeLayout::page('category', ['blocks' => ['children' => $options, 'listing' => $options]]);
foreach ($options as $key => $value) {
    if ($layout['blocks']['children'][$key] !== $value) throw new RuntimeException($key);
}
if ($layout['blocks']['listing']['phone_width'] !== '12' || $layout['blocks']['listing']['tablet_width'] !== '12') {
    throw new RuntimeException('Listing must stay full width');
}
$library = HomeLayout::sections(json_encode([['name'=>' Секция ', 'fields'=>$options], ['name'=>'<script>']]));
if (array_column($library, 'name') !== ['Секция'] || $library[0]['fields']['frame'] !== 'accent') {
    throw new RuntimeException('Section library validation');
}
echo "Page layouts OK", PHP_EOL;
