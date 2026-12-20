<?php
use Opencart\System\Library\Extension\OcnThemeAiSimple\ThemePackage;
use Opencart\System\Library\Extension\OcnThemeAiSimple\ThemeRelease;
use Opencart\System\Library\Extension\OcnThemeAiSimple\ThemeVersion;

$root = ($argv[1] ?? '') === '--source' ? 'ocn_theme_ai_simple.ocmod' : 'build/staging';
require dirname(__DIR__) . '/' . $root . '/system/library/theme_release.php';
require dirname(__DIR__) . '/' . $root . '/system/library/theme_package.php';

$manifest = ['compatibility' => ['opencart_min' => '4.1.0.4', 'opencart_tested' => ['4.1.0.4'], 'php_min' => '8.1']];
foreach ([
	['4.1.0.4', '8.1.0', 'tested'],
	['4.1.0.4', '8.0.30', 'unsupported'],
	['4.1.0.3', '8.3.0', 'unsupported'],
	['4.1.0.10', '8.3.0', 'untested'],
	['4.2.0.0', '8.4.0', 'untested']
] as [$core, $php, $expected]) {
	if (ThemePackage::compatibility($manifest, $core, $php)['status'] !== $expected) {
		throw new RuntimeException("Unexpected compatibility for OpenCart $core and PHP $php");
	}
}

foreach (['', '4.1.6.0', 'v1.0.0', '1.0', '00.1.0', '1.01.1', '1.0.00', '1.0.0-', '1.0.0-01', '1.0.0-rc.01', '1.0.0-rc..1', '1.0.0+abc..def', '1.0.0+', '1.0.0+abc+def', '1.0.0-α', "1.0.0\n"] as $bad) {
	if (ThemeVersion::valid($bad)) {
		throw new RuntimeException('Accepted invalid version ' . $bad);
	}
	try {
		ThemeVersion::compare('1.0.0', $bad);
		throw new RuntimeException('Compared invalid version ' . $bad);
	} catch (InvalidArgumentException $expected) {
	}
}

$order = ['0.0.0', '1.0.0-alpha', '1.0.0-alpha.1', '1.0.0-alpha.beta', '1.0.0-beta', '1.0.0-beta.2', '1.0.0-beta.11', '1.0.0-rc.1', '1.0.0', '1.0.1-01a', '1.0.1-A', '1.0.1-a', '1.2.3', '1.10.0', '100000000000000000000.0.0', '100000000000000000001.0.0'];
foreach ($order as $i => $a) {
	foreach ($order as $j => $b) {
		if (ThemeVersion::compare($a, $b . '+001.test-build') !== ($i <=> $j)) {
			throw new RuntimeException("Unexpected SemVer precedence: $a vs $b");
		}
	}
}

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
	releaseRow('4.1.6.0', false),
	releaseRow('1.0.0-beta.1', true),
	releaseRow('1.0.0-beta.10', true),
	releaseRow('1.0.0-beta.2', true),
	releaseRow('1.0.0', false),
	releaseRow('1.0.0-alpha.1', true),
	releaseRow('1.0.1', false, true),
	releaseRow('1.0.2-beta.01', true),
	['tag_name' => '1.0.3'] + releaseRow('1.0.3', false),
	['draft' => null] + releaseRow('1.0.4', false),
	['tag_name' => []] + releaseRow('1.0.5', false)
]);
if (array_keys($versions) !== ['1.0.0', '1.0.0-beta.10', '1.0.0-beta.2', '1.0.0-beta.1', '1.0.0-alpha.1']) {
	throw new RuntimeException('Unexpected order or release filter');
}

$beta = $versions['1.0.0-beta.1'];
$stable = $versions['1.0.0'];
if ($beta['beta'] !== true || $stable['beta'] !== false || ThemeRelease::select([])) {
	throw new RuntimeException('Unexpected release channel');
}

$atom = ThemeRelease::atom('<feed xmlns="http://www.w3.org/2005/Atom">
	<entry><id>tag:github.com,2008:Repository/1/v1.0.0-rc.1</id><title>Stable</title></entry>
	<entry><id>tag:github.com,2008:Repository/1/v1.0.0%2Bbuild-1</id><title>OCN: AI Simple 1.0.0</title></entry>
	<entry><id>tag:github.com,2008:Repository/1/v4.1.6.0</id></entry>
</feed>');
if (array_keys($atom) !== ['1.0.0+build-1', '1.0.0-rc.1'] || $atom['1.0.0+build-1']['beta'] !== null || $atom['1.0.0-rc.1']['beta'] !== true || $atom['1.0.0-rc.1']['digest'] !== '') {
	throw new RuntimeException('Unexpected Atom release status');
}

foreach ([releaseRow('1.0.1', true), releaseRow('1.0.1-rc.1', false), ['prerelease' => 0] + releaseRow('1.0.1', false)] as $row) {
	$release = array_values(ThemeRelease::select([$row]))[0];
	if ($release['beta'] !== null || ThemeRelease::reason($release, '1.0.0', false, true, true) !== 'missing') {
		throw new RuntimeException('Inconsistent release status');
	}
}

foreach ([
	[$beta, '1.0.0', false, true, true, ''],
	[$stable, '1.0.0-beta.1', false, true, true, ''],
	[$stable, '1.0.0+001', false, true, true, 'current'],
	[$versions['1.0.0-alpha.1'], '1.0.0', false, true, true, 'older'],
	[$atom['1.0.0-rc.1'], '1.0.0', true, true, true, 'limited'],
	[$beta, '1.0.0', false, false, true, 'permissions'],
	[$beta, '1.0.0', false, true, false, 'installation'],
	[['digest' => ''] + $beta, '1.0.0', false, true, true, 'missing'],
	[['beta' => null] + $beta, '1.0.0', false, true, true, 'missing']
] as [$item, $current, $limited, $modify, $writable, $expected]) {
	if (ThemeRelease::reason($item, $current, $limited, $modify, $writable) !== $expected) {
		throw new RuntimeException('Unexpected release eligibility for ' . $item['version']);
	}
}

echo "Theme release checks passed.\n";
