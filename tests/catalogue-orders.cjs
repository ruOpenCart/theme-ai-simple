// Local demo category 20, Filters by price, Quick Order enabled for all demo items.
// NODE_PATH must include Playwright. Pass the shop URL and language as arguments.
const { chromium } = require('playwright')
const assert = require('node:assert/strict')
const base = new URL(process.argv[2])
assert(['localhost', '127.0.0.1'].includes(base.hostname))
const url = new URL('index.php?route=product/category&path=20', base)
url.searchParams.set('language', process.argv[3] || 'en-gb')

async function check(browser, width) {
  const page = await browser.newPage({ viewport: {width, height: 844}, isMobile: width < 768, hasTouch: width < 768 })
  try {
    await page.goto(url.href)
    const consent = page.getByText(/Только необходимые|Necessary only|Only necessary/).first()
    if (await consent.isVisible()) await consent.click()
    const root = page.locator('[data-ocf]').first()
    async function reveal() {
      const open = root.locator('.ocf-open')
      if (await open.isVisible()) await open.click()
      else if (await root.evaluate(el => el.classList.contains('ocn-folded'))) await root.locator('.ocn-facet-toggle').click()
    }
    async function orders() {
      await page.waitForFunction(() => {
        const cards = [...document.querySelectorAll('#product-list .ocn-product-card')]
        return cards.length && cards.every(card => card.querySelectorAll('[data-qo-list-open]').length === 1)
      })
      return page.locator('#product-list [data-qo-list-open]').count()
    }
    const initial = await orders()
    await reveal()
    await root.locator('[name=ocf_min]').fill('400')
    await root.locator('.ocf-apply').click()
    await page.waitForURL(/ocf_min=400/)
    const filtered = await orders()
    assert(filtered < initial)
    await page.locator('#product-list [data-qo-list-open="43"]').click()
    const dialog = page.locator('.ocn-quick-order-dialog')
    await dialog.waitFor({state:'visible'})
    assert(await dialog.evaluate(el => el.scrollWidth <= el.clientWidth + 1))
    await dialog.locator('[data-qo-close]').first().click()
    await reveal()
    await root.locator('.ocf-foot .ocf-reset').click()
    await page.waitForURL(u => !u.searchParams.has('ocf_min'))
    assert.equal(await orders(), initial)
    await page.goBack()
    await page.waitForFunction(n => document.querySelectorAll('#product-list .ocn-product-card').length === n, filtered)
    assert.equal(await orders(), filtered)
    console.log(width, initial, filtered, 'OK')
  } finally {
    await page.close()
  }
}

;(async () => {
  const browser = await chromium.launch({ executablePath: process.env.CHROME_BIN })
  try {
    for (const width of [1440, 390]) await check(browser, width)
  } finally {
    await browser.close()
  }
})().catch(error => { console.error(error); process.exitCode = 1 })
