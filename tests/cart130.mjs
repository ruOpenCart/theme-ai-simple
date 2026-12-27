import assert from 'node:assert/strict'
import { initCartDrawer, drawerPending } from '../src/cart-drawer.js'

const handlers = {}
const events = { addEventListener(type, fn) { handlers[type] = fn } }
globalThis.document = { documentElement: events, addEventListener() {}, querySelector: () => null }
const calls = []
let job
initCartDrawer({
  chain(fn) { job = fn },
  syncPaymentLock() {},
  route: url => url,
  async request(url, options) {
    calls.push([url, options.body.toString()])
    return { json: options.body.get('coupon') === 'BAD' ? { error: 'invalid' } : { success: 'OK' } }
  },
  async refreshCart(target, changed) { assert.equal(changed, true); calls.push('refresh') },
  showAlert(kind) { calls.push(kind) }
})
const submit = (value, remove = false) => handlers.submit({
  target: {
    matches: () => true,
    querySelector: selector => selector === '[data-mini-remove-coupon]' && remove,
    elements: { coupon: { value } }
  },
  preventDefault() {}
})
submit(' TEST ')
assert.equal(drawerPending(), true)
submit('DUPLICATE')
await job()
assert.equal(drawerPending(), false)
submit('TEST', true)
await job()
submit('BAD')
await job()
const route = 'extension/opencart/checkout/coupon.'
assert.deepEqual(calls, [
  [route + 'save', 'coupon=TEST'], 'refresh', 'success',
  [route + 'remove', ''], 'refresh', 'success',
  [route + 'save', 'coupon=BAD'], 'danger'
])
console.log('Drawer coupon: apply, remove, duplicate click, validation and totals OK')
