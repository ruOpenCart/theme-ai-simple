<?php
use Opencart\System\Library\Extension\OcnThemeAiSimple\ProductMedia;
require dirname(__DIR__) . '/ocn_theme_ai_simple.ocmod/system/library/product_media.php';

$input = "43 | catalog/video/demo.mp4 | catalog/video/demo.vtt\r\n 40 | catalog/clip.webm";
$expected = [43 => ['video' => 'catalog/video/demo.mp4', 'captions' => 'catalog/video/demo.vtt'],
    40 => ['video' => 'catalog/clip.webm', 'captions' => '']];
if (ProductMedia::parse($input) !== $expected || ProductMedia::parse('') !== []) {
    throw new RuntimeException('Video configuration parsing');
}
foreach (['43 | https://example.com/video.mp4', '43 | catalog/../clip.mp4', '43 | catalog/clip.mp4?x=1',
    '43 | catalog/%2e%2e/clip.mp4', '43 | catalog/clip.mp4 | catalog/sub.mp4',
    "43 | catalog/a.mp4\n43 | catalog/b.mp4", '0 | catalog/clip.mp4'] as $invalid) {
    if (ProductMedia::parse($invalid) !== null) throw new RuntimeException('Invalid configuration accepted');
}
echo "Product media OK", PHP_EOL;
