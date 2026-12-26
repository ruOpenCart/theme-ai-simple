// Run against a local demo store with AI Simple and its OCMOD enabled.
// node .github/check-page-data.mjs http://localhost:4188/ --seo
import assert from 'node:assert/strict'

const url = new URL('index.php', process.argv[2])
url.search = new URLSearchParams({ route: 'product/product', product_id: '43' })
const options = () => ({ signal: AbortSignal.timeout(30000) })

const page = await fetch(url, options())
assert.equal(page.status, 200)
assert.match(page.headers.get('content-type'), /^text\/html/i)
const html = await page.text()
assert.match(html, /id="button-cart"/)
if (process.argv.includes('--seo')) {
  const items = [...html.matchAll(/<script type="application\/ld\+json">([\s\S]*?)<\/script>/g)]
  assert.ok(items.some(match => JSON.parse(match[1])['@type'] === 'Product'), 'Missing Product JSON-LD')
}

const data = await fetch(url, { ...options(), headers: { 'X-OCN-Data': '1' } })
assert.equal(data.status, 200)
assert.match(data.headers.get('content-type'), /^application\/json/i)
// Parsing the entire response catches HTML appended after a valid JSON object.
const payload = await data.json()
assert.equal(payload.route, 'product/product')
assert.equal(Number(payload.product.product_id), 43)
assert.ok(payload.product.price)
assert.ok(payload.currency.code)
console.log('AI Simple product HTML and page data OK', payload.product.price, payload.currency.code)
