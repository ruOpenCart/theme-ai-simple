<?php
declare(strict_types=1);

// Run in the fork after building all ten local ZIPs. No network or database.
$ocn = dirname(__DIR__, 2);
require $ocn . '/updater/ocn_updater.ocmod/system/library/schema.php';
foreach (['theme', 'bundles', 'gifts', 'price_drop', 'recent', 'related', 'callback', 'contacts', 'stories', 'timer'] as $name) {
    $theme = $name === 'theme';
    $code = $theme ? 'ocn_theme_ai_simple' : 'ocn_' . $name;
    $zip = new ZipArchive();
    if ($zip->open("$ocn/$name/dist/$code.ocmod.zip") !== true) {
        throw new RuntimeException($code);
    }
    $json = $zip->getFromName('install.json');
    $zip->close();
    $meta = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
    if ($meta !== json_decode(file_get_contents("$ocn/$name/$code.ocmod/install.json"), true, 512, JSON_THROW_ON_ERROR)) {
        throw new RuntimeException("Stale archive: $code");
    }
    foreach ($theme ? ['1.2.0', '1.3.0-beta.1', '1.3.0-rc.1', '1.3.0'] : ['1.0.0-beta.1', '1.0.0-rc.1'] as $from) {
        if (OcnUpdater\Schema::rules($code, $from, $meta) !== []) {
            throw new RuntimeException("Unexpected DDL: $code");
        }
        echo "$code $from -> {$meta['version']} OK\n";
    }
    try {
        OcnUpdater\Schema::rules($code, '0.0.0', $meta);
    } catch (RuntimeException $error) {
        if ($error->getMessage() === 'schema') {
            continue;
        }
        throw $error;
    }
    throw new RuntimeException("Unexpected source accepted: $code");
}
