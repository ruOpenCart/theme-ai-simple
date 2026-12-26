// Use a local bilingual demo store with AI Simple and product 40.
const { chromium } = require('playwright')
const assert = require('node:assert/strict')

const base = new URL(process.argv[2])
assert(['localhost', '127.0.0.1'].includes(base.hostname))
const url = new URL('index.php?route=product/product&product_id=40&language=en-gb', base)

async function check(browser, width) {
  const page = await browser.newPage({
    viewport: { width, height: 900 },
    isMobile: width <= 768,
    hasTouch: width <= 768,
    colorScheme: 'light',
  })
  const first = selector => page.locator(selector).first()
  const errors = []
  page.on('pageerror', error => errors.push(error.message))
  page.setDefaultTimeout(12000)
  try {
    await page.goto(url.href, { timeout: 30000 })
    const consent = page.getByText(/Только необходимые|Necessary only|Only necessary/).first()
    if (await consent.isVisible()) await consent.click()
    for (const [mode, lang, label] of [
      ['dark', 'ru', 'в корзину'],
      ['light', 'en', 'add to cart'],
    ]) {
      await first('[data-ocn-mode-menu] button').click()
      await first('[data-ocn-mode=' + mode + ']').click()
      await page.waitForSelector('html[data-bs-theme=' + mode + ']')
      await first('[data-ocn-language]').click()
      await first('#form-language [data-code^=' + lang + ']').click()
      for (const reload of [false, true]) {
        if (reload) await page.reload({ timeout: 30000 })
        await page.waitForSelector('html[lang^=' + lang + '][data-bs-theme=' + mode + ']')
        await page.waitForFunction(text =>
          document.querySelector('#button-cart')?.innerText.trim().toLowerCase() === text, label)
        assert(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1))
      }
    }
    assert.deepEqual(errors, [])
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
    for (const width of [1440, 768, 390, 320]) await check(browser, width)
  } finally {
    await browser.close()
  }
}

run().catch(error => {
  console.error(error)
  process.exitCode = 1
})
