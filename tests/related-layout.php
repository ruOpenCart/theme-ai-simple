<?php
declare(strict_types=1);

// Run inside the fork with the OpenCart vendor tree installed.
require dirname(__DIR__, 3) . '/upload/system/storage/vendor/autoload.php';
$base = 'extension/ocn_theme_ai_simple/catalog/view/template/product/';
$templates = [];
foreach (glob(dirname(__DIR__) . '/ocn_theme_ai_simple.ocmod/catalog/view/template/product/*.twig') as $path) {
    $templates[$base . basename($path)] = file_get_contents($path);
}
$twig = new Twig\Environment(new Twig\Loader\ArrayLoader($templates), ['autoescape' => false]);
$module = '<a data-ocn-related="42">OCN</a>';
foreach (['content_top', 'column_left', 'content_bottom', 'column_right'] as $position) {
    foreach ([$module, '', '<div>Other block</div>'] as $content) {
        $html = $twig->render($base . 'product.twig', [
            'related' => '<div>Native recommendations</div>',
            $position => $content, 'images' => [], 'ocn_product_tabs' => [],
        ]);
        if (substr_count($html, 'Native recommendations') !== (int)($content !== $module)
            || ($content !== '' && substr_count($html, $content) !== 1)) {
            throw new RuntimeException("Unexpected recommendations in $position");
        }
    }
}
echo "Related products: all four positions and fallback OK\n";
