// Test text nodes interleaved with links, as rendered by Bundles and Gifts.
const { chromium } = require('playwright')
const assert = require('node:assert/strict')
const path = require('node:path')

async function main() {
  const browser = await chromium.launch({ executablePath: process.env.QA_BROWSER })
  try {
    const page = await browser.newPage()
    for (const file of ['theme.css', 'combined.css']) {
      await page.setContent(`
        <meta charset="utf-8">
        <style>.alert { display: flex }</style>
        <div id="content">
          <aside class="alert alert-info" role="note">Скидка на пару
            <a class="alert-link" href="#">iPhone</a> и <a class="alert-link" href="#">MacBook</a>.
            Проверьте итог перед оплатой.</aside>
          <aside class="alert alert-info" role="note">Add <a class="alert-link" href="#">MacBook</a>
            to the cart. Check your total before paying.</aside>
        </div>`)
      await page.addStyleTag({
        path: path.resolve(__dirname, '../ocn_theme_ai_simple.ocmod/catalog/view/stylesheet', file)
      })
      for (const width of [320, 390, 768, 1440]) {
        await page.setViewportSize({ width, height: 844 })
        const flow = await page.locator('aside').evaluateAll(notes => notes.map(note =>
          getComputedStyle(note).display === 'block' && note.scrollWidth <= note.clientWidth
        ))
        assert.deepEqual(flow, [true, true], file + ' at ' + width)
      }
    }
  } finally {
    await browser.close()
  }
}

main().catch(error => {
  console.error(error)
  process.exitCode = 1
})
