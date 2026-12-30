// Run after npm run build:combined, with Playwright and a PHP CLI with the OpenCart vendor tree.
// All traffic is intercepted in a new browser context, including the synthetic external gateway.
const { chromium } = require('playwright')
const assert = require('node:assert/strict')
const { execFileSync } = require('node:child_process')
const { resolve } = require('node:path')
const view = resolve(__dirname, '../ocn_theme_ai_simple.ocmod/catalog/view')
const autoload = process.env.OC_AUTOLOAD || resolve(__dirname, '../../../upload/system/storage/vendor/autoload.php')
const shop = 'https://store.test'
const provider = 'https://gateway.test'
const checkout = shop + '/index.php?route=checkout/checkout&language=en-gb'
const success = shop + '/index.php?route=checkout/success&language=en-gb'
const cancel = shop + '/index.php?route=checkout/failure&language=en-gb'
const query = new URLSearchParams({ return: success, cancel, reference: 'demo+1/2= & next' })
const gateway = provider + '/pay?' + query

// checkout/failure and checkout/success both load common/success in OpenCart 4.1.
function render(name, args) {
  return execFileSync('php', ['-r', String.raw`
    require $argv[1];
    $twig = new Twig\Environment(new Twig\Loader\FilesystemLoader($argv[2]), ['autoescape'=>false]);
    echo $twig->render($argv[3] . '.twig', json_decode(stream_get_contents(STDIN), true));
  `, autoload, resolve(view, 'template'), name], { input: JSON.stringify(args), encoding: 'utf8' })
}
const confirmation = payment => render('checkout/confirm', {
  payment, column_product: 'Item', column_total: 'Total',
  products: [{ name: 'Demo', quantity: 1, total: '100', model: 'A' }],
  totals: [{ title: 'Total', text: '100' }]
})
const confirm = confirmation('<button type="button" id="button-confirm" data-confirm="extension/demo/payment/demo.confirm">Pay</button>')
const native = confirmation('<form method="post" action="' + gateway.replaceAll('&', '&amp;') +
  '"><input type="hidden" name="reference" value="demo+1/2="/><button id="button-confirm">Pay</button></form>')
const result = label => render('common/success', {
  heading_title: label, text_message: label, breadcrumbs: [{ href: checkout, text: 'Checkout' }],
  continue: shop + '/', button_continue: 'Continue'
})
const approved = result('Paid')
const declined = result('Payment cancelled')
const html = body => ({ contentType: 'text/html; charset=utf-8', body })
const themed = body => html('<!doctype html><html lang="en"><head><meta name="viewport" content="width=device-width">' +
  '<link rel="stylesheet" href="/combined.css"><script type="module" src="/combined.js"></script></head>' +
  '<body><div id="ocn-notices"></div><main>' + body + '</main></body></html>')

async function check(browser, width, mode) {
  const context = await browser.newContext({
    viewport: { width, height: 860 }, isMobile: width < 768, hasTouch: width < 768, serviceWorkers: 'block'
  })
  const page = await context.newPage()
  page.setDefaultTimeout(5000)
  const errors = [], calls = [], transfers = [], returns = []
  page.on('pageerror', error => errors.push(error.message))
  try {
    await context.route('**/*', async route => {
      const req = route.request()
      const url = new URL(req.url())
      if (url.origin === shop) {
        if (url.pathname === '/combined.js') return route.fulfill({ path: resolve(view, 'javascript/combined.js') })
        if (url.pathname === '/combined.css') return route.fulfill({ path: resolve(view, 'stylesheet/combined.css') })
        if (req.resourceType() === 'font') return route.abort()
        if (url.href === checkout) return route.fulfill(themed('<div id="checkout-confirm">' + (mode === 'form' ? native : confirm) + '</div>'))
        if (url.searchParams.get('route') === 'extension/demo/payment/demo.confirm') {
          calls.push(req.method())
          if (mode === 'lost') return route.fulfill({ status: 503, body: 'Temporary failure' })
          return route.fulfill({ json: { redirect: gateway } })
        }
        if (url.href === success || url.href === cancel) {
          returns.push(url.href)
          return route.fulfill(themed(url.href === success ? approved : declined))
        }
        if (url.href === shop + '/') return route.fulfill(themed('<h1>Home</h1>'))
      } else if (url.origin === provider) {
        transfers.push([url.href, req.method(), new URLSearchParams(req.postData() || '').get('reference')])
        return route.fulfill(html('<a id="cancel" href="' + url.searchParams.get('cancel') +
          '">Cancel</a><a id="pay" href="' + url.searchParams.get('return') + '">Approve</a>'))
      }
      errors.push('Unexpected request: ' + url.pathname)
      return route.abort()
    })
    await page.goto(checkout)
    if (mode === 'lost') {
      const confirmButton = page.locator('#button-confirm')
      const repeat = () => confirmButton.evaluate(button => {
        for (let i = 0; i < 2; i++) button.dispatchEvent(new MouseEvent('click', { bubbles: true, cancelable: true }))
      })
      await repeat()
      await page.getByText('Confirmation could not be received.', { exact: false }).waitFor()
      await repeat()
      assert(await confirmButton.isDisabled())
      assert.deepEqual(calls, ['GET'])
      assert.deepEqual(transfers, [])
      assert.deepEqual(errors, [])
      console.log(width, mode, 'ambiguous response kept payment locked and sent one request')
      return
    }
    for (const choice of ['cancel', 'pay']) {
      await page.locator('#button-confirm').click()
      await page.waitForURL(gateway)
      assert.equal(returns.length, choice === 'cancel' ? 0 : 1)
      await page.locator('#' + choice).click()
      await page.waitForURL(choice === 'cancel' ? cancel : success)
      assert.equal(await page.locator('#common-success h1').innerText(), choice === 'cancel' ? 'Payment cancelled' : 'Paid')
      if (choice === 'cancel') {
        await page.locator('.breadcrumb-link').click()
        await page.waitForURL(checkout)
      }
    }
    await page.locator('#common-success .btn').click()
    await page.waitForURL(shop + '/')
    assert.deepEqual(returns, [cancel, success])
    assert.deepEqual(calls, mode === 'json' ? ['GET', 'GET'] : [])
    assert.deepEqual(transfers, Array(2).fill([gateway, mode === 'json' ? 'GET' : 'POST', mode === 'json' ? null : 'demo+1/2=']))
    assert.deepEqual(errors, [])
    console.log(width, mode, 'cancel, return to checkout, retry, success, continue OK')
  } finally {
    await context.close()
  }
}

async function run() {
  const browser = await chromium.launch(process.env.CHROMIUM_PATH ? { executablePath: process.env.CHROMIUM_PATH } : {})
  try {
    for (const width of [1440, 390]) for (const mode of ['json', 'form', 'lost']) await check(browser, width, mode)
  } finally {
    await browser.close()
  }
}
run().catch(error => {
  console.error(error)
  process.exitCode = 1
})
