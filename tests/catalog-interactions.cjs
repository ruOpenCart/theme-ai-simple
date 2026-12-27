// Run with Playwright on NODE_PATH. Browser-only fixtures, no running shop needed.
const { chromium } = require('playwright')
const assert = require('node:assert/strict')
const path = require('node:path')

async function check(browser, width, lang) {
  const page = await browser.newPage({ viewport: {width, height: 760} })
  page.setDefaultTimeout(4500)
  const errors = []
  page.on('pageerror', e => errors.push(e.message))
  let photos = 0
  const product = id => '<div class="col"><div class="ocn-product-card"><a data-ocn-product-href="' + id + '" data-ocn-product-name="' + id + '"><img width="80" height="80" class="card-img-top" src="/first.svg"></a><button data-quick-id="' + id + '" type="button">View</button><form><button type="submit" data-quick-id="' + id + '"><span class="ocn-card-buy">Options</span></button></form></div></div>'
  const listing = n => '<section class="ocn-catalogue" id="category"><div id="product-list" data-ocn-page-number="' + n + '">' + product(n) + '</div><div><button data-ocn-load-more data-shown="%s" data-error="error" hidden>More</button><span data-ocn-load-status></span><span data-ocn-field="results"></span><nav>' + (n < 2 ? '<a data-ocn-page="next" href="/next">Next</a>' : '') + '</nav></div></section>'
  await page.route('**/*', route => {
    const name = new URL(route.request().url()).pathname
    if (/^\/[a-z0-9-]+\.(js|css)$/.test(name)) return route.fulfill({path: path.join(__dirname, '../src', name.slice(1))})
    if (name.endsWith('.svg')) return route.fulfill({contentType:'image/svg+xml',body:'<svg xmlns="http://www.w3.org/2000/svg" width="80" height="80"/>'})
    if (name.endsWith('.photo')) {
      photos++
      return route.fulfill({json:{photo:'/second.svg'}})
    }
    if (name.endsWith('/quick')) return route.fulfill({contentType:'text/html',body:'<dialog id="ocn-quick"><div class="ocn-quick-top"><span></span><button data-quick-close>Close</button></div><div class="ocn-quick-content"><form id="form-product"><select name="option[4]"><option value="5">Red</option></select></form></div></dialog>'})
    if (name === '/next') return route.fulfill({contentType:'text/html', body:listing(2)})
    return route.fulfill({contentType:'text/html', body:'<!doctype html><html lang="'+lang+'"><link rel="stylesheet" href="/catalog130.css"><link rel="stylesheet" href="/quick-view.css"><body>'+listing(1)+'<script type="module">import {initQuickView} from "/quick-view.js";import {initLoadMore} from "/load-more.js";initQuickView({route:x=>"/"+x,browserUrl:x=>x,chain:f=>f()});initLoadMore({browserUrl:x=>x,onAppend:()=>{}})</script></body></html>'})
  })
  try {
    await page.goto('http://localhost/')
    await page.locator('.ocn-automatic-pages input').check()
    await page.locator('[data-ocn-product-name="2"]').waitFor()
    assert.equal(await page.locator('.col').count(),2)
    assert(await page.locator('.ocn-automatic-pages').isHidden())
    const photo = page.locator('.card-img-top').last()
    await photo.hover()
    await page.locator('[src="/second.svg"]').waitFor()
    await page.mouse.move(0,0)
    assert.equal(await photo.getAttribute('src'),'/first.svg')
    assert.equal(photos,1)
    await page.locator('[data-quick-id="2"][type=submit]').click()
    assert.equal(await page.locator('.ocn-product-card #form-product select').inputValue(),'5')
    assert.equal(await page.locator('dialog:modal').count(),0)
    await page.locator('[data-quick-id="1"][type=button]').click()
    await page.locator('dialog:modal').waitFor()
    assert.equal(await page.locator('#form-product').count(),1)
    await page.keyboard.press('Escape')
    await page.locator('#form-product').waitFor({state:'detached'})
    assert.deepEqual(errors,[])
  } finally { await page.close() }
}

;(async()=>{
  const browser = await chromium.launch({executablePath:process.env.CHROME_BIN})
  try {
    await check(browser,1440,'en')
    await check(browser,390,'ru')
    console.log('Listing interactions OK')
  } finally { await browser.close() }
})().catch(e=>{console.error(e);process.exitCode=1})
