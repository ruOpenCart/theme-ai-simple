<?php
use Opencart\System\Library\Extension\OcnThemeAiSimple\StyleSettings;
require dirname(__DIR__) . '/ocn_theme_ai_simple.ocmod/system/library/style_settings.php';

$old = StyleSettings::mobileNav(['labels' => '0', 'home' => 1, 'order' => ['cart' => 1]]);
if ($old['bar'] !== 'classic' || $old['menu'] !== 'list' || $old['gestures'] || $old['dense'] || $old['find']
    || !$old['home'] || $old['labels'] || array_key_first($old['order']) !== 'cart') {
    throw new RuntimeException('Legacy navigation changed');
}
foreach (['compact','island','dock'] as $bar) {
    $nav = StyleSettings::mobileNav(['bar' => $bar, 'menu' => 'tiles', 'gestures' => '1', 'find' => 1, 'dense' => true]);
    if ($nav['bar'] !== $bar || $nav['menu'] !== 'tiles' || !$nav['gestures'] || !$nav['find'] || !$nav['dense']
        || StyleSettings::mobileNav($nav) !== $nav) throw new RuntimeException('Navigation round trip failed');
}
if (StyleSettings::mobileNav(['bar' => [], 'menu' => 'invalid', 'gestures' => 'on']) !== StyleSettings::mobileNav([])) {
    throw new RuntimeException('Invalid settings accepted');
}
$extra = StyleSettings::mobileNav(['search_view' => 'sheet', 'filters' => '1', 'order' => ['filters' => 1]]);
if (!$extra['filters'] || $extra['search_view'] !== 'sheet' || array_key_first($extra['order']) !== 'filters'
    || StyleSettings::mobileNav([])['search_view'] !== 'full' || StyleSettings::mobileNav([])['filters']) {
    throw new RuntimeException('Mobile search and filter settings');
}
require dirname(__DIR__) . '/ocn_theme_ai_simple.ocmod/system/library/design_settings.php';
$designs = new \Opencart\System\Library\Extension\OcnThemeAiSimple\DesignSettings(['accent' => '#123456'], ['custom' => '#123456']);
$oldDesign = $designs->capture([]);
if (!$designs->valid($oldDesign) || isset($oldDesign['mobile[order][filters]'])) {
    throw new RuntimeException('Existing design file format changed');
}
echo "Mobile navigation OK", PHP_EOL;
