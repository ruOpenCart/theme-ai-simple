<?php
require __DIR__ . '/../ocn_theme_ai_simple.ocmod/system/library/home_layout.php';
use Opencart\System\Library\Extension\OcnThemeAiSimple\HomeLayout;
$source = ['a'=>['code'=>'a'], 'b'=>['code'=>'b'], 'c'=>['code'=>'c']];
$input = ['enabled'=>'1', 'blocks'=>['b'=>['device'=>'phone','tone'=>'accent'], 'removed'=>[], 'a'=>['width'=>'7','space'=>'0;color:red','device'=>'<script>']]];
$result = HomeLayout::order($source,$input);
if (array_keys($result) !== ['b','a','c'] || $result['b']['device'] !== 'phone' || $result['a']['width'] !== '12' || $result['a']['space'] !== '0' || $result['a']['device'] !== 'all') throw new Exception('Invalid layout');
if (HomeLayout::clean(null)['enabled'] || HomeLayout::clean(['enabled'=>'0'])['enabled']) throw new Exception('Default layout');
echo "Home layout OK\n";
