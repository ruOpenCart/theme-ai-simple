// Use the seeded local catalogue from performance-168.md.
const assert = require('node:assert/strict')
const { chromium } = require('playwright')
const origin = new URL(process.argv[2]).origin
const [desktopLanguage = 'en-gb', mobileLanguage = 'ru-ru'] = process.argv.slice(3)
assert([desktopLanguage, mobileLanguage].every(lang => /^(en-gb|ru-ru)$/.test(lang)))
assert.match(origin, /^http:\/\/localhost:\d+$/)
const galleryAsset = /\/photoswipe(?:-lightbox)?(?:\.umd\.min\.js|\.css)\?/

async function schema(page) {
  const scripts = await page.locator('script[type="application/ld+json"]').allTextContents()
  assert(!scripts.some(text => /(?:customer_token|user_token|review_token)=/i.test(text)))
  return scripts.flatMap(text => {
    const data = JSON.parse(text)
    return data['@graph'] || [data]
  })
}

async function checkCatalogue(page, url) {
  for (const [suffix, canonicalPage] of [['', null], ['&page=1500', '1500']]) {
    const response = await page.goto(url + 'product/category&path=18' + suffix)
    assert.equal(response.status(), 200)
    assert.match(await page.locator('html').getAttribute('lang'), new RegExp('^' + new URL(url).searchParams.get('language').slice(0, 2), 'i'))
    const canonical = new URL(await page.locator('link[rel=canonical]').getAttribute('href'))
    assert.equal(canonical.origin, origin)
    assert.equal(canonical.searchParams.get('page'), canonicalPage)
    const nodes = await schema(page)
    assert.equal(nodes.filter(node => node['@type'] === 'BreadcrumbList').length, 1)
    const lists = nodes.filter(node => node['@type'] === 'ItemList')
    assert.equal(lists.length, 1)
    const items = await page.locator('#product-list a[data-ocn-product-name]').evaluateAll(links =>
      links.map(link => ({ name: link.textContent.trim(), url: link.href }))
    )
    assert.equal(items.length, 10)
    assert.deepEqual(lists[0].itemListElement.map(({ name, url, position }) => ({ name, url, position })),
      items.map((item, index) => ({ ...item, position: index + 1 })))
    assert.equal(await page.locator('#product-list img.card-img-top[fetchpriority=high][width][height]').count(), 1)
    assert.equal(await page.locator('#product-list img.card-img-top[loading=lazy][decoding=async]').count(), 8)
  }
  for (const query of ['sort=pd.name&order=DESC', 'filter=1']) {
    await page.goto(url + 'product/category&path=18&' + query)
    assert.match(await page.locator('meta[name=robots]').getAttribute('content'), /noindex/)
    assert.equal((await schema(page)).filter(node => node['@type'] === 'ItemList').length, 0)
  }
  assert.equal((await page.goto(url + 'product/product&product_id=99999999')).status(), 404)
}

async function checkImages(url) {
  const category = url + 'product/category&path=18'
  const webp = await fetch(category, { headers: { Accept: 'text/html,image/avif,image/webp' } })
  assert.match(webp.headers.get('vary'), /(?:^|,)\s*Accept\s*(?:,|$)/i)
  const optimized = (await webp.text()).match(/<img\b[^>]*\ssrc="([^"]*\/ocn-webp\/[^"]+)"/i)
  assert(optimized, 'GD WebP fixture should return at least one reduced rendition')
  const image = await fetch(optimized[1])
  assert.equal(image.status, 200)
  assert.match(image.headers.get('content-type'), /^image\/webp/)
  assert.equal(Buffer.from(await image.arrayBuffer()).subarray(8, 12).toString(), 'WEBP')
  const original = await fetch(category, { headers: { Accept: 'text/html,image/webp;q=0,image/avif;q=0,*/*' } })
  assert.match(original.headers.get('vary'), /(?:^|,)\s*Accept\s*(?:,|$)/i)
  assert.doesNotMatch(await original.text(), /src="[^"]*\/ocn-(?:avif|webp)\//)
}

async function checkGallery(page, url, mobile) {
  const errors = []
  const assets = []
  page.on('request', request => { if (galleryAsset.test(request.url())) assets.push(request.url()) })
  page.on('pageerror', error => errors.push(error.message))
  await page.goto(url + 'product/product&product_id=43')
  const nodes = await schema(page)
  for (const type of ['Product', 'BreadcrumbList']) assert.equal(nodes.filter(node => node['@type'] === type).length, 1)
  assert.equal(assets.length, 0)
  const consent = page.getByText(/Только необходимые|Necessary only|Only necessary/).first()
  if (await consent.isVisible()) await consent.click()
  const photo = page.locator('.ocn-photo-main')
  const original = await photo.getAttribute('href')
  const next = page.locator('.ocn-photo-next')
  await next.waitFor()
  const move = async () => {
    if (mobile) await next.tap()
    else {
      await photo.focus()
      await page.keyboard.press('ArrowRight')
    }
  }
  await move()
  assert.notEqual(await photo.getAttribute('href'), original)
  if (mobile) await photo.tap()
  else await page.keyboard.press('Enter')
  const viewer = page.locator('.pswp--open')
  await viewer.waitFor()
  assert.equal(await page.evaluate(() => window.pswp.currIndex), 1)
  await page.waitForFunction(() => window.pswp?.opener.isOpen && !window.pswp.opener.isOpening)
  assert.equal(new Set(assets).size, 3)
  await viewer.locator('.pswp__button--close').click()
  await viewer.waitFor({ state: 'detached' })
  await photo.click()
  await viewer.waitFor()
  assert.equal(assets.length, 3)
  assert.deepEqual(errors, [])
}

async function checkViewerFallback(browser, url) {
  const page = await browser.newPage()
  try {
    await page.route(galleryAsset, route => route.abort())
    await page.goto(url + 'product/product&product_id=43')
    const consent = page.getByText(/Только необходимые|Necessary only|Only necessary/).first()
    if (await consent.isVisible()) await consent.click()
    const photo = page.locator('.ocn-photo-main')
    const href = await photo.evaluate(link => link.href)
    await photo.click()
    await page.waitForURL(href)
  } finally {
    await page.close()
  }
}

;(async () => {
  const desktopUrl = origin + '/index.php?language=' + desktopLanguage + '&route='
  await checkImages(desktopUrl)
  const browser = await chromium.launch({ executablePath: process.env.TEST_BROWSER })
  try {
    await checkViewerFallback(browser, desktopUrl)
    for (const mobile of [false, true]) {
      const page = await browser.newPage({
        viewport: mobile ? { width: 390, height: 844 } : { width: 1440, height: 990 },
        isMobile: mobile,
        hasTouch: mobile,
        reducedMotion: 'reduce',
      })
      page.setDefaultTimeout(15000)
      const lang = mobile ? mobileLanguage : desktopLanguage
      const url = origin + '/index.php?language=' + lang + '&route='
      await checkCatalogue(page, url)
      await checkGallery(page, url, mobile)
      console.log(lang, mobile ? 390 : 1440, 'catalogue and gallery passed')
      await page.close()
    }
  } finally {
    await browser.close()
  }
})().catch(error => {
  console.error(error)
  process.exitCode = 1
})
