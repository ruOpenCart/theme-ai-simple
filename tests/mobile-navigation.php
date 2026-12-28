<?php
use Opencart\System\Library\Extension\OcnThemeAiSimple\StyleSettings;
require dirname(__DIR__) . '/ocn_theme_ai_simple.ocmod/system/library/style_settings.php';

$old = StyleSettings::mobileNav(['labels' => '0', 'home' => 1, 'order' => ['cart' => 1]]);
if ($old['bar'] !== 'classic' || $old['menu'] !== 'list' || $old['gestures'] || $old['dense'] || $old['find']
    || !$old['home'] || $old['labels'] || array_key_first($old['order']) !== 'cart') {
    throw new RuntimeException('Legacy navigation changed');
}
foreach (['compact','island'] as $bar) {
    $nav = StyleSettings::mobileNav(['bar' => $bar, 'menu' => 'tiles', 'gestures' => '1', 'find' => 1, 'dense' => true]);
    if ($nav['bar'] !== $bar || $nav['menu'] !== 'tiles' || !$nav['gestures'] || !$nav['find'] || !$nav['dense']
        || StyleSettings::mobileNav($nav) !== $nav) throw new RuntimeException('Navigation round trip failed');
}
if (StyleSettings::mobileNav(['bar' => [], 'menu' => 'invalid', 'gestures' => 'on']) !== StyleSettings::mobileNav([])) {
    throw new RuntimeException('Invalid settings accepted');
}
echo "Mobile navigation OK", PHP_EOL;
