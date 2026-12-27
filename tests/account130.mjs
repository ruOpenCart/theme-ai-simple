import assert from 'node:assert/strict'
import { repeatOrder, initAccountTools } from '../src/account130.js'

const forms = (...states) => states.map(repeatRow => ({ dataset: { repeatRow } }))
const values = rows => rows.map(row => row.dataset.repeatRow)
const rows = forms('auto', 'manual', 'auto', 'auto')
let count = 0
const result = await repeatOrder(rows, async () => ++count === 2 ? { error: { option: 'required' } } : { success: 'ok' })
assert.equal(result, 2)
assert.equal(count, 3)
assert.deepEqual(values(rows), ['added', 'manual', 'manual', 'added'])
assert.equal(await repeatOrder(rows, async () => assert.fail('double add')), 0)
const retry = forms('auto', 'auto', 'auto')
assert.equal(await repeatOrder(retry, async () => null), 0)
assert.deepEqual(values(retry), ['uncertain', 'auto', 'auto'])
console.log('Account repeat: sequential add, manual options, validation and network failure OK')

const events = {}
globalThis.document = {
  documentElement: { lang: 'en' },
  addEventListener(name, listener) { events[name] = listener }
}
let warned = 0
initAccountTools({ showAlert() { warned++ } })
let blocked = 0
for (const [id, disabled] of [['form-address', true], ['form-address', false], ['another', true]]) {
  events.submit({ target: { id, querySelector: () => disabled }, preventDefault() { blocked++ } })
}
assert.equal(warned, 1)
assert.equal(blocked, 1)
console.log('Address zone refresh guard OK')
