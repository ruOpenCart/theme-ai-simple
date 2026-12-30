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
      if (node.isVariantOf) {
        assert.equal(node.isVariantOf['@type'], 'ProductGroup')
        assert.equal(node.isVariantOf.productGroupID, node.inProductGroupWithID)
        assert(node.isVariantOf.variesBy.length)
        for (const variant of node.isVariantOf.hasVariant || []) {
          assert.notEqual(variant.url, node.url)
          assert.equal(new URL(variant.url).origin, base.origin)
          assert(!variant.offers, 'Do not copy the current offer to another variant')
        }
      }
      if (node.offers) {
        assert(Number.isFinite(Number(node.offers.price)))
        assert.match(node.offers.priceCurrency, /^[A-Z]{3}$/)
      }
    }
  }
  const listing = html.match(/<!-- ocn-product-list:start -->(.*?)<!-- ocn-product-list:end -->/s)
  if (listing?.[1].includes('data-ocn-product-name=')) expected.push('ItemList')
  assert.deepEqual(types.sort(), expected.sort(), route)
  if (expected.length) {
    for (const pattern of [/<h1\b/gi, /<link\b[^>]*rel=["']canonical["']/gi, /<meta\b[^>]*property=["']og:title["']/gi, /<meta\b[^>]*name=["']description["']/gi]) {
      assert.equal([...html.matchAll(pattern)].length, 1, route + ' ' + pattern)
    }
  }
  console.log(response.status, route, types.join(', '))
}

// The demo category must have at least two pages for the optional multilingual check.
if (process.argv.includes('--catalog')) {
  const links = (html) => [...html.matchAll(/<link\b[^>]*>/gi)].map(([tag]) =>
    Object.fromEntries([...tag.matchAll(/(hreflang|href|rel)="([^"]*)"/gi)].map(([, k, v]) => [k, v.replaceAll('&amp;', '&')])))
  const category = await fetch(new URL('index.php?route=product/category&language=en-gb&path=20', base))
  const canonical = links(await category.text()).find(l => l.rel === 'canonical').href
  const html = await (await fetch(canonical)).text()
  const translations = links(html).filter(l => l.hreflang && l.hreflang !== 'x-default')
  assert(translations.length >= 2)
  assert.equal(new Set(translations.map(l => l.hreflang)).size, translations.length)
  assert.equal(new Set(translations.map(l => l.href)).size, translations.length)
  for (const { href, hreflang } of translations) {
    const translated = await fetch(href)
    assert.equal(translated.status, 200)
    const page = await translated.text()
    assert.equal(links(page).find(l => l.rel === 'canonical').href, href)
    assert(links(page).some(l => l.hreflang === 'en-gb' && l.href === canonical), hreflang)
  }
  for (const [query, status] of [['page=2', 200], ['page=99999', 404], ['filter=71', 200], ['limit=3&page=2', 200]]) {
    const url = new URL(canonical)
    for (const [key, value] of new URLSearchParams(query)) url.searchParams.set(key, value)
    const response = await fetch(url)
    assert.equal(response.status, status, query)
    const body = await response.text()
    assert(!links(body).some(l => l.hreflang), query)
    const preferred = links(body).filter(l => l.rel === 'canonical')
    assert.equal(preferred.length, status === 404 ? 0 : 1, query)
    if (status !== 404) {
      // URLSearchParams encodes the slash in route=product/category.
      const expected = new URL(query === 'page=2' ? url : canonical)
      const actual = new URL(preferred[0].href)
      actual.search = actual.searchParams.toString()
      expected.search = expected.searchParams.toString()
      assert.equal(actual.href, expected.href)
      if (query !== 'page=2') assert.match(body, /<meta[^>]*name="robots"[^>]*noindex/i)
    }
  }
  console.log('OK', canonical, 'hreflang, pagination, filters')
}
