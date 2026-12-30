// NODE_PATH must include playwright and axe-core. Use on local seeded stores only.
const { chromium } = require('playwright')
const assert = require('node:assert/strict')
const fs = require('node:fs')
const [origin, lang, mode, file] = process.argv.slice(2)
assert(/^http:\/\/localhost:\d+$/.test(origin) && ['ru-ru', 'en-gb'].includes(lang))
assert(['bench', 'audit', 'keyboard'].includes(mode))
const routes = {
  home: 'common/home',
  category: 'product/category&path=18',
  deep: 'product/category&path=18&page=1500',
  search: 'product/search&search=Benchmark',
  product: 'product/product&product_id=43',
  cart: 'checkout/cart',
}
;(async () => {
  const b = await chromium.launch(process.env.TEST_BROWSER ? { executablePath: process.env.TEST_BROWSER } : {})
  const out = []
  try {
    if (mode === 'keyboard') {
      await keyboard(b, origin, lang)
      return
    }
    for (const width of [1440, 390]) {
      for (const [name, route] of Object.entries(routes)) {
        const audit = mode === 'audit'
        if (!audit && (['home', 'cart'].includes(name) || (process.env.OCN_BENCH_PROFILE === '168' && name === 'deep'))) continue
        const url = origin + '/index.php?language=' + lang + '&route=' + route
        for (let i = audit ? 1 : 0; i <= (audit ? 1 : 3); i++) {
          const p = await b.newPage({
            viewport: { width, height: width === 390 ? 844 : 990 },
            isMobile: width === 390,
            hasTouch: width === 390,
          })
          if (process.env.OCN_BENCH_PROFILE === '168' && !audit) {
            const cdp = await p.context().newCDPSession(p)
            await cdp.send('Network.enable')
            await cdp.send('Network.emulateNetworkConditions', {
              offline: false, latency: width === 390 ? 70 : 20,
              downloadThroughput: (width === 390 ? 8 : 30) * 125000,
              uploadThroughput: 1000000,
            })
          }
          const errors = []
          p.on('pageerror', (e) => errors.push(e.message))
          await p.addInitScript(() => {
            window.cls = 0
            new PerformanceObserver((l) => {
              for (const e of l.getEntries()) window.lcp = e.startTime
            }).observe({ type: 'largest-contentful-paint', buffered: true })
            new PerformanceObserver((l) => {
              for (const e of l.getEntries()) if (!e.hadRecentInput) window.cls += e.value
            }).observe({ type: 'layout-shift', buffered: true })
          })
          const res = await p.goto(url, { timeout: 90000 })
          await p.waitForTimeout(350)
          const data = await p.evaluate(() => {
            const n = performance.getEntriesByType('navigation')[0]
            const one = (s) => document.querySelector(s)
            return {
              ttfb: Math.round(n.responseStart),
              load: Math.round(n.loadEventEnd),
              lcp: Math.round(window.lcp),
              cls: +window.cls.toFixed(4),
              bytes:
                n.encodedBodySize +
                performance.getEntriesByType('resource').reduce((s, r) => s + r.encodedBodySize, 0),
              html: n.decodedBodySize,
              photos: performance.getEntriesByType('resource').filter(r => r.initiatorType === 'img').reduce((a, r) => a + r.encodedBodySize, 0),
              imageRequests: performance.getEntriesByType('resource').filter(r => r.initiatorType === 'img').length,
              js: performance.getEntriesByType('resource').filter(r => /\.js(?:[?#]|$)/.test(r.name)).reduce((a, r) => a + r.encodedBodySize, 0),
              cards: document.querySelectorAll('#product-list [data-ocn-product-name]').length,
              h1: document.querySelectorAll('h1').length,
              title: document.title,
              canonical: one('link[rel=canonical]')?.href,
              robots: one('meta[name=robots]')?.content,
              schema: [...document.querySelectorAll('script[type="application/ld+json"]')].map(
                (n) => JSON.parse(n.textContent)['@type'],
              ),
              overflow: document.documentElement.scrollWidth - innerWidth,
              warning: /Warning:|Fatal error|Deprecated:/.test(document.body.innerText),
            }
          })
          const row = { name, width, i, status: res.status(), ...data, errors }
          if (audit) {
            await p.addScriptTag({ path: require.resolve('axe-core/axe.min.js') })
            row.issues = await p.evaluate(async () =>
              (
                await window.axe.run({
                  runOnly: { type: 'tag', values: ['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa'] },
                })
              ).violations.map((v) => [
                v.id,
                v.nodes.length,
                v.nodes.slice(0, 3).map((n) => [n.target, n.failureSummary, n.html.slice(0, 180)]),
              ]),
            )
            await p.keyboard.press('Tab')
            row.first = await p.evaluate(() => document.activeElement.outerHTML.slice(0, 125))
          }
          await p.close()
          if (i) out.push(row)
          fs.writeFileSync(file, JSON.stringify(out))
        }
        console.log(name, width, out.at(-1).status, out.at(-1).ttfb)
      }
    }
    for (const row of out) {
      const { name, width, status, h1, warning, errors, cards, overflow, canonical, robots, schema } = row
      const context = name + ' ' + width
      assert.equal(status, 200, context)
      assert.equal(h1, 1, context)
      assert(!warning && !errors.length && overflow <= 1, context)
      if (['category', 'deep', 'search'].includes(name)) assert.equal(cards, 10, context)
      if (['cart', 'search'].includes(name)) assert.match(robots, /noindex/, context)
      else {
        assert.equal(new URL(canonical).origin, origin, context)
        assert(!robots?.includes('noindex'), context)
      }
      if (name === 'deep') assert.equal(new URL(canonical).searchParams.get('page'), '1500')
      if (name === 'product') assert(schema.includes('Product') && schema.includes('BreadcrumbList'))
      if (mode === 'audit') assert.deepEqual(row.issues, [], context)
    }
  } finally {
    await b.close()
  }
})().catch((e) => {
  console.error(e)
  process.exitCode = 1
})

async function keyboard(b, origin, lang) {
  const url = origin + '/index.php?language=' + lang + '&route='
  for (const width of [1440, 390]) {
    const p = await b.newPage({
      viewport: { width, height: 900 },
      hasTouch: width === 390,
      isMobile: width === 390,
    })
    p.setDefaultTimeout(12000)
    await p.goto(url + 'common/home')
    const cookie = p.getByText(/Только необходимые|Necessary only|Only necessary/).first()
    if (await cookie.isVisible()) await cookie.click()
    const slider = p.locator('.ocn-banner .carousel-inner:visible').first()
    await slider.focus()
    assert(await slider.evaluate((el) => document.activeElement === el))
    await p.keyboard.press('Tab')
    assert(await slider.evaluate((el) => document.activeElement !== el))
    await p.goto(url + 'product/category&path=18')
    const counts = await p.locator('[data-ocn-side="18"]').allTextContents()
    console.log(width, counts)
    assert(counts.some((x) => x.includes('50005')))
    if (width === 1440) {
      for (const item of await p.locator('.ocn-category-branch').all()) {
        const name = await item.locator(':scope > a').boundingBox()
        const toggle = await item.locator('summary').boundingBox()
        assert(name && toggle && toggle.y >= name.y - 1 && toggle.y + toggle.height <= name.y + name.height + 1)
      }
      const branch = p.locator('.ocn-category-branch').first()
      const link = branch.locator(':scope > a')
      await link.focus()
      await p.keyboard.press('Tab')
      const summary = branch.locator('summary')
      assert(await summary.evaluate((el) => el === document.activeElement))
      const opened = await summary.evaluate((el) => el.parentNode.open)
      await p.keyboard.press('Enter')
      assert.notEqual(await summary.evaluate((el) => el.parentNode.open), opened)
      await p.keyboard.press('Space')
      assert.equal(await summary.evaluate((el) => el.parentNode.open), opened)
    }
    await p.goto(url + 'product/search&search=Mac')
    let input = p.locator('#input-search')
    await input.fill('MacBook')
    await p.locator('.ocn-search-suggest a:visible').first().waitFor()
    await p.keyboard.press('ArrowDown')
    assert(await p.evaluate(() => !!document.activeElement.closest('.ocn-search-suggest')))
    await p.keyboard.press('Escape')
    assert.equal(await p.locator('.ocn-search-suggest:visible').count(), 0)
    assert.equal(await input.inputValue(), 'MacBook')
    console.log(width, 'PASS')
    await p.close()
  }
}
