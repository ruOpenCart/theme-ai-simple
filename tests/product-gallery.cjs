// Browser integration with local PhotoSwipe and a synthetic video. No store data.
const { chromium } = require('playwright')
const assert = require('node:assert/strict')
const path = require('node:path')

async function check(browser, width, lang) {
  const page = await browser.newPage({viewport:{width,height:800}})
  page.setDefaultTimeout(12000)
  const errors = []
  page.on('pageerror', e => errors.push(e.message))
  const clip = await page.evaluate(async () => {
    const c = document.createElement('canvas')
    const recorder = new MediaRecorder(c.captureStream(10), {mimeType:'video/webm'})
    const video = new Promise(resolve => { recorder.ondataavailable = e => resolve(e.data.arrayBuffer()) })
    recorder.start()
    for(let i=0;i<6;i++){
      c.getContext('2d').fillRect(i*10,0,20,20)
      await new Promise(resolve=>setTimeout(resolve,90))
    }
    recorder.stop()
    return Array.from(new Uint8Array(await video))
  })
  let videos = 0
  await page.route('**/*', route => {
    const name = new URL(route.request().url()).pathname
    if (name === '/photoswipe.css') return route.fulfill({path:path.join(__dirname,'../node_modules/photoswipe/dist/photoswipe.css')})
    if (/^\/[a-z0-9-]+\.(js|css)$/.test(name)) return route.fulfill({path:path.join(__dirname,'../src',name.slice(1))})
    if (/^\/photoswipe(-lightbox)?\.esm\.js$/.test(name)) return route.fulfill({path:path.join(__dirname,'../node_modules/photoswipe/dist', name.slice(1))})
    if (name.endsWith('.svg')) return route.fulfill({contentType:'image/svg+xml',body:'<svg xmlns="http://www.w3.org/2000/svg" width="500" height="500"/>'})
    if (name === '/demo.webm') {
      videos++
      return route.fulfill({contentType:'video/webm',body:Buffer.from(clip)})
    }
    if(name === '/photo') return route.fulfill({json:{photo:'/blue.svg'}})
    return route.fulfill({contentType:'text/html',body:`<!doctype html>
    <html lang="${lang}"><style>
    #product-info { container:item / inline-size }
    .ocn-item-layout{display:grid;grid-template-columns:1fr}
    .ocn-photo-frame{position:relative}
    .ocn-photo-main{display:block}
    img{max-width:100%;max-height:250px}
    @container item (width >= 45rem) {
      .ocn-item-layout {grid-template-columns:1fr 1fr}
      .ocn-photo-panel {grid-column:1;grid-row:1/3}
    }
    </style><link rel="stylesheet" href="/catalog130.css"><body>
    <div id="product-info">
      <div class="ocn-item-layout" data-ocn-gallery-layout="right">
        <h1>Phone</h1>
        <div class="ocn-photo-panel"><div class="product-gallery" data-viewer-css="/photoswipe.css" data-viewer-core="/photoswipe.esm.js" data-viewer-lightbox="/photoswipe-lightbox.esm.js">
          <div class="ocn-photo-frame"><a class="ocn-photo-main" href="/red.svg"><img alt="Red" src="/red.svg"></a></div>
        </div></div>
        <div data-variant-group="color"><a href="/variant" data-variant-id="15"><img width="36" src="/blue.svg">Blue</a></div>
      </div>
      <div data-ocn-field-html="description"><a href="/demo.webm">Demo</a><a href="/demo.webm">Demo</a><a href="javascript:void(0)">Bad.mp4</a><a href="/page.html">More</a></div>
    </div><script type="module">
    import {initCardPhotos} from '/catalog130.js'
    import {initItemGallery} from '/item-gallery.js'
    import Lightbox from '/photoswipe-lightbox.esm.js'
    import PhotoSwipe from '/photoswipe.esm.js'
    initCardPhotos(()=>'/photo')
    globalThis.PhotoSwipeLightbox=Lightbox
    globalThis.PhotoSwipe=PhotoSwipe
    initItemGallery(document.querySelector('.product-gallery'), lightbox => {
      lightbox.addFilter('domItemData',data=>({...data,width:500,height:500}))
    })
    </script></body>`})
  })
  try {
    await page.goto('http://localhost/')
    assert.equal(await page.locator('.ocn-product-videos button').count(),1)
    assert.equal(videos,0)
    const bounds=async()=>page.locator('.ocn-photo-panel').boundingBox()
    const right = await bounds()
    assert.equal(right.x > width * .4,width>=720)
    await page.locator('.ocn-item-layout').evaluate(e=>e.dataset.ocnGalleryLayout='wide')
    const wide = await bounds()
    assert.equal(wide.width>right.width,width>=720)
    const variant=page.locator('[data-variant-id]')
    await variant.focus()
    await page.locator('.ocn-variant-preview').waitFor()
    assert.equal(await page.locator('.ocn-photo-main').getAttribute('href'),'/red.svg')
    await variant.blur()
    await page.locator('.ocn-variant-preview').waitFor({state:'detached'})
    await page.locator('.ocn-product-videos button').click()
    await page.waitForFunction(()=>document.querySelector('dialog video')?.readyState>=2)
    assert(videos>0)
    await page.keyboard.press('Escape')
    await page.locator('dialog').waitFor({state:'detached'})
    const photo = page.locator('.ocn-photo-main')
    await photo.focus()
    await photo.press('Enter')
    const lightbox = page.locator('.pswp')
    await lightbox.waitFor({state:'attached'})
    await page.waitForFunction(() => document.activeElement.closest('.pswp'))
    await page.keyboard.press('Escape')
    await lightbox.waitFor({state:'detached'})
    assert(await photo.evaluate(link => document.activeElement === link))
    assert.deepEqual(errors,[])
  } finally { await page.close() }
}

;(async()=>{
  const browser=await chromium.launch({executablePath:process.env.CHROME_BIN})
  try {
    await check(browser,1440,'en')
    await check(browser,390,'ru')
    console.log('Product gallery OK')
  } finally { await browser.close() }
})().catch(e=>{console.error(e);process.exitCode=1})
