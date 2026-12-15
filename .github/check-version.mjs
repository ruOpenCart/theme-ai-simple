import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'

const root = 'ocn_theme_ai_simple.ocmod'
const { version } = JSON.parse(readFileSync(root + '/install.json', 'utf8'))
const composer = JSON.parse(readFileSync('composer.json', 'utf8'))
const xml = readFileSync(root + '/ocmod/ocn_theme_ai_simple.ocmod.xml', 'utf8')

assert.match(version, /^\d+\.\d+\.\d+\.\d+$/)
assert.equal(composer.version, version, 'Update composer.json to match install.json')
assert.equal(xml.match(/<version>([^<]+)<\/version>/)?.[1], version, 'Update the OCMOD version')
if (process.env.GITHUB_REF_TYPE === 'tag') {
  assert.equal(process.env.GITHUB_REF_NAME, 'v' + version, 'Tag must match install.json')
}
console.log('[OCN] AI Simple ' + version)
