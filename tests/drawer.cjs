// Uses a new guest cart. Does not submit an order.
const { chromium } = require('playwright')
const assert = require('node:assert/strict')
const base = new URL(process.argv[2])
assert(['localhost', '127.0.0.1'].includes(base.hostname))

async function check(browser, width) {
  const page = await browser.newPage({
    viewport: { width, height: 900 }, isMobile: width < 768, hasTouch: width < 768,
  })
  page.setDefaultTimeout(10000)
  const drawer = page.locator('#cart-offcanvas')
  async function count(n) {
    await page.waitForSelector('[data-ocn-cart-count="' + n + '"]', { state: 'attached' })
    if (width < 768) assert.equal(await page.locator('.ocn-cart-count').first().textContent(), String(n))
  }
  try {
    await page.goto(new URL('index.php?route=product/product&product_id=40&language=en-gb', base).href)
    const cookie = page.getByText(/Только необходимые|Necessary only|Only necessary/).first()
    if (await cookie.isVisible()) await cookie.click()
    await page.locator('#button-cart').click()
    await count(1)
    await page.locator('[data-bs-target="#cart-offcanvas"]:visible').first().click()
    await drawer.locator('[data-mini-step="1"]').dblclick()
    await count(3)
    await drawer.locator('[data-mini-step="-1"]').click()
    await count(2)
    await drawer.locator('[data-mini-quantity]').fill('4')
    await count(4)
    assert(await drawer.isVisible())
    assert(await drawer.evaluate(node => node.scrollWidth <= node.clientWidth))
    await drawer.locator('.ocn-mini-remove').click()
    await count(0)
    await drawer.locator('.ocn-mini-empty').waitFor()
    assert.equal(await drawer.locator('.alert').count(), 0)
    console.log(base.host, width, 'OK')
  } finally {
    await page.context().close()
  }
}

async function run() {
  const browser = await chromium.launch(process.env.CHROMIUM_PATH
    ? { executablePath: process.env.CHROMIUM_PATH }
    : { channel: 'msedge' })
  try {
    for (const width of [1440, 390]) await check(browser, width)
  } finally {
    await browser.close()
  }
}
run().catch(error => {
  console.error(error)
  process.exitCode = 1
})
