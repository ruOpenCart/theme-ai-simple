// Run once per cache state. This test never changes the store configuration.
import assert from 'node:assert/strict'

const [origin, mode, product = '40'] = process.argv.slice(2)
const base = new URL(origin)
assert(['localhost', '127.0.0.1'].includes(base.hostname) && base.protocol === 'http:')
assert(['on', 'off'].includes(mode), 'Expected on or off')
assert(/^[1-9]\d*$/.test(product))

const url = new URL('index.php', base)
url.searchParams.set('route', 'product/product')
url.searchParams.set('product_id', product)

async function request(data) {
  let target = url
  const signal = AbortSignal.timeout(30000)
  for (let i = 0; i < 5; i++) {
    const response = await fetch(target, {
      headers: data ? { 'X-OCN-Data': '1' } : {},
      redirect: 'manual',
      signal,
    })
    if (![301, 302, 303, 307, 308].includes(response.status)) return response
    await response.body?.cancel()
    const location = response.headers.get('location')
    assert(location, 'Missing redirect location')
    target = new URL(location, target)
    assert.equal(target.origin, base.origin, 'Redirect outside the test store')
  }
  assert.fail('Too many redirects')
}

for (const data of [false, true, false]) {
  const response = await request(data)
  assert.equal(response.status, 200)
  const type = response.headers.get('content-type') || ''
  const body = await response.text()
  assert(!/(?:Fatal error|Warning|Deprecated|Parse error):/i.test(body), 'PHP diagnostic')
  if (data && mode === 'on') {
    assert.match(type, /^application\/json\b/i)
    // A trailing HTML fragment (including JSON-LD) must fail the entire response.
    const payload = JSON.parse(body)
    assert.equal(payload.route, 'product/product')
    assert.equal(String(payload.product?.product_id), product)
  } else {
    assert.match(type, /^text\/html\b/i)
    assert(body.includes('id="button-cart"'), 'Missing product form')
  }
}
console.log(base.host, 'OCMOD', mode, 'OK')
