// With Playwright on NODE_PATH, run against a local demo category with 5+ products.
// node tests/catalogue.cjs http://localhost:4120/ [--filters]
const { chromium } = require('playwright')
const assert = require('node:assert/strict')

const base = new URL(process.argv[2])
assert(['localhost', '127.0.0.1'].includes(base.hostname))
async function check(browser, width) {
  const context = await browser.newContext({
    viewport: { width, height: 900 }, isMobile: width < 768, hasTouch: width < 768,
  })
  const page = await context.newPage()
  const errors = []
  page.on('pageerror', error => errors.push(error.message))
  try {
    await page.goto(new URL('index.php?route=product/category&path=20&language=en-gb', base).href)
    const first = selector => page.locator(selector).first()
    const catalogue = first('[data-catalog-style]')
    assert(['classic', 'showcase', 'business'].includes(await catalogue.getAttribute('data-catalog-style')))
    const initial = await first('#product-list').getAttribute(width < 768 ? 'data-view-phone' : 'data-view-desktop')
    assert.equal(await first('[data-ocn-view][aria-pressed=true]').getAttribute('data-ocn-view'), initial)
    for (const mode of ['list', 'grid', 'compact']) {
      const button = first('#button-' + mode)
      await button.click()
      assert.equal(await button.getAttribute('aria-pressed'), 'true')
      assert(await page.evaluate(() => document.body.scrollWidth <= innerWidth + 1))
    }
    if (process.argv.includes('--filters')) {
      await first('#ocn-facets[data-ocf-mounted]').waitFor()
      if (width < 768) await first('.ocf-open').click()
      await first('[name=ocf_stock]').check()
      await first('.ocf-apply').click()
      await page.waitForURL(/ocf_stock/)
      await first('.ocn-facet-chips').waitFor()
    }
    await first('#input-sort').selectOption({ index: 1 })
    await page.waitForURL(/sort=/)
    await first('#product-list.ocn-compact').waitFor()
    if (process.argv.includes('--filters')) {
      assert(new URL(page.url()).searchParams.has('ocf_stock'))
      await first('.ocn-facet-chips .ocf-reset').click()
      await first('.ocn-facet-chips').waitFor({ state: 'detached' })
    }
    const more = first('[data-ocn-load-more]')
    const products = page.locator('#product-list [data-ocn-product-name]')
    const count = await products.count()
    const append = await more.isVisible()
    if (append) {
      await more.click()
      await products.nth(count).waitFor()
    }
    const item = products.nth(append ? count : 4)
    await item.evaluate(node => node.scrollIntoView({ block: 'center', behavior: 'instant' }))
    const id = await item.getAttribute('data-ocn-product-name')
    await item.click()
    await first('#product-info').waitFor()
    await page.goBack()
    await item.waitFor()
    assert.equal(await item.getAttribute('data-ocn-product-name'), id)
    await page.waitForFunction(selector => {
      const rect = document.querySelector(selector)?.getBoundingClientRect()
      return rect && rect.top >= 0 && rect.bottom <= innerHeight
    }, '#product-list [data-ocn-product-name="' + id + '"]')
    assert.deepEqual(errors, [])
    console.log('OK', base.origin, width)
  } finally {
    await context.close()
  }
}

async function run() {
  const browser = await chromium.launch(process.env.CHROMIUM_PATH
    ? { executablePath: process.env.CHROMIUM_PATH }
    : { channel: 'msedge' })
  try {
    for (const width of [1440, 390, 320]) await check(browser, width)
  } finally {
    await browser.close()
  }
}
run().catch(error => {
  console.error(error)
  process.exitCode = 1
})
