// Run against the built stylesheet with Playwright available in NODE_PATH.
const fs = require('node:fs')
const path = require('node:path')
const assert = require('node:assert/strict')
const { chromium } = require('playwright')

async function run() {
  const browser = await chromium.launch(process.env.CHROMIUM_BIN ? { executablePath: process.env.CHROMIUM_BIN } : {})
  try {
    for (const bundle of ['theme', 'combined']) {
      const page = await browser.newPage()
      const css = fs.readFileSync(path.join(__dirname, '../ocn_theme_ai_simple.ocmod/catalog/view/stylesheet', bundle + '.css'), 'utf8')
      await page.setContent('<div class="ocn-home-grid">' + ['all','all','desktop','phone'].map(device =>
        '<div data-home-block data-device="' + device + '" style="--ocn-span:6">Example</div>').join('') + '</div>')
      await page.addStyleTag({content: css})
      for (const width of [320,390,767,768,1440]) {
        await page.setViewportSize({width,height:900})
        const [first, second, desktop, phone] = await page.locator('[data-home-block]').evaluateAll(nodes =>
          nodes.map(el => ({width:el.offsetWidth, top:el.offsetTop})))
        assert.equal(desktop.width > 0, width >= 768)
        assert.equal(phone.width > 0, width < 768)
        assert.equal(first.top === second.top, width >= 768)
        assert.equal(first.width, second.width)
        assert(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth))
      }
      await page.close()
      console.log(bundle, 'home grid OK')
    }
  } finally {
    await browser.close()
  }
}
run().catch(error => { console.error(error); process.exitCode = 1 })

