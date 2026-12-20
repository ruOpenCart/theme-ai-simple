import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'

const root = 'ocn_theme_ai_simple.ocmod'
const { version, compatibility } = JSON.parse(readFileSync(root + '/install.json', 'utf8'))
const composer = JSON.parse(readFileSync('composer.json', 'utf8'))
const xml = readFileSync(root + '/ocmod/ocn_theme_ai_simple.ocmod.xml', 'utf8')

const number = /0|[1-9]\d*/
const identifier = /0|[1-9]\d*|\d*[a-zA-Z-][a-zA-Z0-9-]*/
const semver = new RegExp(String.raw`^(${number.source})\.(${number.source})\.(${number.source})(?:-(?:${identifier.source})(?:\.(?:${identifier.source}))*)?(?:\+[a-zA-Z0-9-]+(?:\.[a-zA-Z0-9-]+)*)?$`)
assert.match(version, semver)
assert.ok(readFileSync('CHANGELOG.md', 'utf8').split(/\r?\n/).includes('## v' + version), 'Missing release notes')
assert.equal(composer.version, version, 'Update composer.json to match install.json')
assert.equal(composer.require.php, '>=' + compatibility.php_min)
assert.match(compatibility.php_min, /^\d+\.\d+(?:\.\d+)?$/)
assert.match(compatibility.opencart_min, /^\d+\.\d+\.\d+\.\d+$/)
assert.ok(Array.isArray(compatibility.opencart_tested) && compatibility.opencart_tested.length)
for (const core of compatibility.opencart_tested) assert.match(core, /^\d+\.\d+\.\d+\.\d+$/)
assert.equal(xml.match(/<version>([^<]+)<\/version>/)?.[1], version, 'Update the OCMOD version')
if (process.env.GITHUB_REF_TYPE === 'tag') {
  assert.equal(process.env.GITHUB_REF_NAME, 'v' + version, 'Tag must match install.json')
}
console.log('[OCN] AI Simple ' + version)
