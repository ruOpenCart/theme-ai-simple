// node tests/seo.mjs http://localhost:4120/ [demo product ID]
import assert from 'node:assert/strict'

const base = new URL(process.argv[2])
const id = Number(process.argv[3] || 43)
assert(['localhost', '127.0.0.1'].includes(base.hostname))
assert(Number.isSafeInteger(id) && id > 0)

for (const [route, expected] of [
  ['common/home', ['Organization']],
  ['product/product&product_id=' + id, ['Product', 'BreadcrumbList']],
  ['product/category&path=20', ['BreadcrumbList']],
  ['product/special', ['BreadcrumbList']],
  ['product/product&product_id=99999999', []],
]) {
  const response = await fetch(new URL('index.php?route=' + route, base))
  assert.equal(response.status, expected.length ? 200 : 404, route)
  const html = await response.text()
  assert.doesNotMatch(html, /(?:Fatal error|Warning|Deprecated):/)
  const types = []
  for (const [, json] of html.matchAll(/<script\b[^>]*type=["']application\/ld\+json["'][^>]*>(.*?)<\/script>/gis)) {
    const node = JSON.parse(json)
    assert.doesNotMatch(json, /(?:customer_token|user_token|review_token)=/)
    types.push(node['@type'])
    if (node['@type'] === 'Product') {
      assert(node.name && node.url)
      if (node.offers) {
        assert(Number.isFinite(Number(node.offers.price)))
        assert.match(node.offers.priceCurrency, /^[A-Z]{3}$/)
      }
    }
  }
  assert.deepEqual(types.sort(), expected.sort(), route)
  if (expected.length) {
    for (const pattern of [/<h1\b/gi, /<link\b[^>]*rel=["']canonical["']/gi, /<meta\b[^>]*property=["']og:title["']/gi, /<meta\b[^>]*name=["']description["']/gi]) {
      assert.equal([...html.matchAll(pattern)].length, 1, route + ' ' + pattern)
    }
  }
  console.log(response.status, route, types.join(', '))
}
