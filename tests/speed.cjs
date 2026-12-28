// Optional local benchmark. Install Playwright separately and point NODE_PATH to its node_modules.
// node tests/speed.cjs split http://localhost:4186/ /en-gb /en-gb/catalog/desktops /en-gb/product/macbook
const { chromium } = require('playwright')
const assert = require('node:assert/strict')

const [mode, origin, ...routes] = process.argv.slice(2)
assert(['split', 'combined'].includes(mode))
assert.equal(routes.length, 3)
const urls = routes.map(route => new URL(route, origin))
for (const url of urls) {
  assert(['localhost', '127.0.0.1'].includes(url.hostname))
  assert.equal(url.origin, new URL(origin).origin)
}

async function measure(browser, url, mobile, run) {
  const context = await browser.newContext({
    viewport: mobile ? { width: 390, height: 844 } : { width: 1440, height: 900 },
    isMobile: mobile, hasTouch: mobile, deviceScaleFactor: mobile ? 2 : 1,
  })
  try {
    const page = await context.newPage()
    const errors = []
    page.on('pageerror', error => errors.push(error.message))
    page.on('response', response => {
      if (response.status() >= 400) errors.push(response.status())
    })
    const cdp = await context.newCDPSession(page)
    await cdp.send('Network.enable')
    await cdp.send('Network.emulateNetworkConditions', {
      offline: false, latency: mobile ? 90 : 30,
      downloadThroughput: (mobile ? 5 : 20) * 125000,
      uploadThroughput: 1000000,
    })
    if (mobile) await cdp.send('Emulation.setCPUThrottlingRate', { rate: 4 })
    await page.addInitScript(() => {
      window.metrics = { lcp: 0, cls: 0, block: 0 }
      for (const type of ['largest-contentful-paint', 'layout-shift', 'longtask']) {
        new PerformanceObserver(list => {
          for (const entry of list.getEntries()) {
            if (type === 'largest-contentful-paint') window.metrics.lcp = entry.startTime
            else if (type === 'layout-shift') {
              if (!entry.hadRecentInput) window.metrics.cls += entry.value
            } else window.metrics.block += entry.duration - 50
          }
        }).observe({ type, buffered: true })
      }
    })
    const response = await page.goto(url)
    assert.equal(response.status(), 200)
    await page.evaluate(() => document.fonts.ready.then(() => true))
    await page.waitForTimeout(850)
    const data = await page.evaluate(() => {
      const nav = performance.getEntriesByType('navigation')[0]
      const assets = performance.getEntriesByType('resource').filter(r => r.name.startsWith('http'))
      return {
        ...window.metrics, ttfb: nav.responseStart, load: nav.loadEventEnd,
        fcp: performance.getEntriesByName('first-contentful-paint')[0]?.startTime,
        bytes: nav.transferSize + assets.reduce((sum, r) => sum + r.transferSize, 0),
        js: assets.filter(r => r.name.split('?')[0].endsWith('.js')).reduce((sum, r) => sum + r.decodedBodySize, 0),
        images: assets.filter(r => r.initiatorType === 'img').reduce((sum, r) => sum + r.transferSize, 0),
        webp: assets.filter(r => r.name.includes('/cache/ocn-webp/')).length,
        heading: document.querySelector('h1')?.innerText,
        requests: assets.length + 1, overflow: document.body.scrollWidth > innerWidth + 1,
        logos: [...document.querySelectorAll('#logo img, #mobile-logo img')].filter(img => img.offsetWidth).length,
      }
    })
    assert(data.lcp > 0 && !data.overflow && data.logos <= 1)
    assert.deepEqual(errors, [])
    console.log(JSON.stringify({ mode, url, mobile, run, ...data }))
  } finally {
    await context.close()
  }
}

async function run() {
  const browser = await chromium.launch(process.env.CHROMIUM_PATH
    ? { executablePath: process.env.CHROMIUM_PATH }
    : { channel: 'msedge' })
  try {
    const resolved = []
    for (const url of urls) {
      const response = await fetch(url)
      const html = await response.text()
      assert(response.ok && !html.includes('@vite/client'))
      assert(html.includes(mode === 'combined' ? 'combined.css' : 'theme.css'))
      resolved.push(response.url)
    }
    for (const mobile of [false, true]) {
      for (let run = 0; run < 3; run++) {
        for (const url of resolved) await measure(browser, url, mobile, run)
      }
    }
  } finally {
    await browser.close()
  }
}

run().catch(error => {
  console.error(error)
  process.exitCode = 1
})
