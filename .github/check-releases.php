<?php
use Opencart\System\Library\Extension\OcnThemeAiSimple\ThemeRelease;

require dirname(__DIR__) . '/build/staging/system/library/theme_release.php';

function releaseRow(string $version, bool $beta, bool $draft = false): array {
	return [
		'tag_name' => 'v' . $version,
		'prerelease' => $beta,
		'draft' => $draft,
		'assets' => [[
			'name' => 'ocn_theme_ai_simple.ocmod.zip',
			'state' => 'uploaded',
			'digest' => 'sha256:' . str_repeat('a', 64)
		]]
	];
}

$versions = ThemeRelease::select([
	releaseRow('4.1.9.0', false),
	releaseRow('4.1.10.0', true),
	releaseRow('4.1.0.0', true),
	releaseRow('4.1.12.0', true, true),
	releaseRow('4.2.0.0', false)
]);
if (array_keys($versions) !== ['4.1.10.0', '4.1.9.0', '4.1.0.0']) {
	throw new RuntimeException('Unexpected order or release filter');
}

$beta = $versions['4.1.10.0'];
$stable = $versions['4.1.9.0'];
if (!$beta['beta'] || $stable['beta'] || ThemeRelease::select([])) {
	throw new RuntimeException('Unexpected release channel');
}

foreach ([
	[$beta, '4.1.9.0', false, true, true, ''],
	[$stable, '4.1.10.0', false, true, true, ''],
	[$stable, '4.1.9.0', false, true, true, 'current'],
	[$versions['4.1.0.0'], '4.1.9.0', false, true, true, 'older'],
	[$beta, '4.1.9.0', true, true, true, 'limited'],
	[$beta, '4.1.9.0', false, false, true, 'permissions'],
	[$beta, '4.1.9.0', false, true, false, 'installation'],
	[['digest' => ''] + $beta, '4.1.9.0', false, true, true, 'missing'],
	[['beta' => null] + $beta, '4.1.9.0', false, true, true, 'missing']
] as [$item, $current, $limited, $modify, $writable, $expected]) {
	if (ThemeRelease::reason($item, $current, $limited, $modify, $writable) !== $expected) {
		throw new RuntimeException('Unexpected release eligibility for ' . $item['version']);
	}
}

echo "Theme release checks passed.\n";
