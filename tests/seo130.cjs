// Local demo stores only. NODE_PATH must point to Playwright's node_modules.
// node tests/seo130.cjs http://localhost:4186/ http://localhost:4187/ --filters
const assert = require('node:assert/strict')
const { chromium } = require('playwright')

function local(href, base) {
  const url = new URL(href)
  assert.equal(url.origin, base.origin)
  assert(!url.username && !url.password && !url.hash)
  assert(!/(?:[?&])(?:customer|user|review)_token=/i.test(url.href))
  return url
}

async function read(url, status = 200, hops = 0) {
  const response = await fetch(url, { redirect: 'manual', signal: AbortSignal.timeout(15000) })
  if ([301, 302, 307, 308].includes(response.status)) {
    const target = response.headers.get('location')
    assert(target && hops < 3, url.href)
    await response.body?.cancel()
    return read(local(new URL(target, url), url), status, hops + 1)
  }
  assert.equal(response.status, status, url.href)
  const html = await response.text()
  assert(!/(?:Fatal error|Deprecated):|(?:PHP |<b>)Warning:|Warning:[^<]{0,256} in .+ on line/i.test(html), url.href)
  const preferred = [...html.matchAll(/<link\b(?=[^>]*\brel="canonical")[^>]*\bhref="([^"]+)"/gi)]
  const noindex = /<meta\b(?=[^>]*name="robots")[^>]*content="[^"]*noindex/i.test(html)
  assert.equal(preferred.length, status === 404 ? 0 : 1, url.href)
  if (status === 404) return { noindex }
  const canonical = local(preferred[0][1].replaceAll('&amp;', '&'), url)
  for (const re of [/<h1\b/gi, /<meta\b[^>]*property="og:title"/gi, /<meta\b[^>]*name="description"/gi]) {
    assert.equal([...html.matchAll(re)].length, 1, re + ' ' + url)
  }
  const schemas = [...html.matchAll(/<script\b[^>]*type="application\/ld\+json"[^>]*>(.*?)<\/script>/gis)]
    .map(([, s]) => JSON.parse(s)['@type']).sort()
  const links = new Map()
  for (const [, tag] of html.matchAll(/(<a\b[^>]*\bdata-ocn-page="\d+"[^>]*>)/gi)) {
    const page = Number(tag.match(/data-ocn-page="(\d+)"/)[1])
    const href = tag.match(/href="([^"]+)"/)[1].replaceAll('&amp;', '&')
    links.set(page, local(href, url))
  }
  const products = [...html.matchAll(/<a\b[^>]*data-ocn-product-name="(\d+)"[^>]*>/gi)]
    .map(([tag, id]) => ({ id, href: local(tag.match(/href="([^"]+)"/)[1].replaceAll('&amp;', '&'), url) }))
  return { canonical, schemas, links, products, noindex, filters: /name="ocf_stock"/.test(html) }
}

async function audit(browser, origin) {
  const base = new URL(origin)
  assert(['localhost', '127.0.0.1'].includes(base.hostname) && base.protocol === 'http:')
  const category = new URL('index.php?route=product/category&path=20', base)
  const main = await read(category)
  const pageTwo = main.links.get(2)
  assert(pageTwo, 'Demo category 20 must contain at least two pages')
  const next = await read(pageTwo)
  assert.equal(next.canonical.href, pageTwo.href)
  assert(!next.noindex && !main.noindex)
  assert.equal((await read(next.links.get(1))).canonical.href, main.canonical.href)
  const all = [...main.products, ...next.products]
  assert(main.products.length && next.products.length)
  assert.equal(new Set(all.map(product => product.id)).size, all.length)
  for (const product of all) {
    const detail = await read(product.href)
    assert.deepEqual(detail.schemas, ['BreadcrumbList', 'Product'])
    assert(!detail.noindex)
  }

  const parameter = query => {
    const url = new URL(main.canonical)
    for (const [key, value] of new URLSearchParams(query)) url.searchParams.set(key, value)
    return url
  }
  for (const query of ['filter=71', 'ocf_stock=1', 'sort=pd.name&order=DESC', 'limit=3&page=2']) {
    const result = await read(parameter(query))
    assert(result.noindex, query)
    assert.equal(result.canonical.href, main.canonical.href)
    if (query.startsWith('ocf_stock') && main.filters) {
      for (const link of result.links.values()) assert.equal(link.searchParams.get('ocf_stock'), '1')
    }
  }

  if (main.filters) {
    const filtered = await read(parameter('ocf_brand[]=8&ocf_stock=1&limit=3'))
    assert(filtered.noindex && filtered.products.length === 3)
    const more = filtered.links.get(2)
    assert.equal(more.searchParams.get('ocf_stock'), '1')
    assert.equal(more.searchParams.get('ocf_brand'), '8')
    const end = await read(more)
    assert(end.noindex && end.products.length === 2)
    assert.equal(end.canonical.href, main.canonical.href)
    assert.equal(new Set([...filtered.products, ...end.products].map(p => p.id)).size, 5)
    const range = await read(parameter('ocf_min=999&ocf_max=2000'))
    assert(range.noindex && range.products.length > 0 && range.products.length < main.products.length)
    const empty = await read(parameter('ocf_min=9999999'))
    assert(empty.noindex && !empty.products.length)
    assert.equal(empty.canonical.href, main.canonical.href)
  } else if (process.argv.includes('--filters')) assert.fail('OCN Filters form missing')

  const first = await read(parameter('limit=3'))
  const last = Math.max(...first.links.keys())
  assert(last > 2)
  const reduced = [...first.products]
  for (let n = 2; n <= last; ++n) {
    const link = first.links.get(n)
    assert.equal(link.searchParams.get('limit'), '3')
    const result = await read(link)
    assert(result.noindex && result.products.length > 0 && result.products.length <= 3)
    assert.equal(result.canonical.href, main.canonical.href)
    reduced.push(...result.products)
  }
  assert.deepEqual(reduced.map(p => p.id), all.map(p => p.id))
  assert((await read(parameter('limit=3&page=' + (last + 1)), 404)).noindex)
  assert((await read(parameter('page=99999'), 404)).noindex)

  for (const width of [1440, 390]) {
    const context = await browser.newContext({ viewport: { width, height: 900 }, isMobile: width < 768, hasTouch: width < 768 })
    try {
      const page = await context.newPage()
      const errors = []
      page.on('pageerror', e => errors.push(e.message))
      await page.route('**/*', route => {
        const request = route.request()
        if (request.method() !== 'GET' || new URL(request.url()).origin !== base.origin) return route.abort()
        return route.continue()
      })
      for (const [url, expected] of [[main.canonical, main], [pageTwo, next], [all[0].href, await read(all[0].href)]]) {
        const response = await page.goto(url.href)
        assert.equal(response.status(), 200)
        assert.equal(await page.locator('h1').count(), 1)
        assert.equal(await page.locator('link[rel=canonical]').getAttribute('href'), expected.canonical.href)
        const actual = await page.locator('script[type="application/ld+json"]').evaluateAll(nodes =>
          nodes.map(node => JSON.parse(node.textContent)['@type']).sort())
        assert.deepEqual(actual, expected.schemas)
        if (expected.products.length) assert.equal(await page.locator('[data-ocn-product-name]').count(), expected.products.length)
        assert(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1))
      }
      assert.deepEqual(errors, [])
    } finally {
      await context.close()
    }
  }
  console.log(base.host, 'OK', all.length, 'products,', last, 'limited pages, OCN Filters form:', main.filters)
}

async function run() {
  const urls = process.argv.slice(2).filter(arg => arg !== '--filters')
  assert(urls.length)
  const browser = await chromium.launch(process.env.CHROMIUM_PATH ? { executablePath: process.env.CHROMIUM_PATH } : { channel: 'msedge' })
  try {
    for (const url of urls) await audit(browser, url)
  } finally {
    await browser.close()
  }
}
run().catch(error => { console.error(error); process.exitCode = 1 })
