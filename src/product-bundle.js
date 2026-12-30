const bound = new WeakSet()

export function initProductBundle({ browserUrl, request, showAlert, refreshCart }) {
  const form = document.getElementById('form-bundle')
  if (!form || bound.has(form)) return
  bound.add(form)
  const jump = document.querySelector('.ocn-bundle-jump')
  const section = form.closest('#bundle')
  if (jump && section) {
    jump.href = location.href.split('#')[0] + '#bundle'
    jump.onclick = event => {
      if (event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return
      event.preventDefault()
      section.focus({ preventScroll: true })
      section.scrollIntoView({ block: 'start' })
    }
  }
  const rows = [...form.querySelectorAll('[data-bundle-row]')]
  const button = form.querySelector('[type=submit]')
  const hint = form.querySelector('[data-bundle-hint]')
  const fixedTax = form.querySelector('[data-fixed-tax]')
  const prices = form.querySelector('dl')
  let generation = 0
  let adding = false

  const tools = form.querySelector('.ocn-bundle-tools')
  const choices = [...form.querySelectorAll('input[name="items[]"]')]
  const all = tools?.querySelector('[data-bundle-all]')
  all?.addEventListener('click', () => {
    if (adding) return
    const include = choices.some(choice => !choice.checked)
    for (const choice of choices) choice.checked = include
    quote()
  })

  function sync() {
    if (tools) {
      const picked = choices.filter(choice => choice.checked).length
      tools.hidden = !choices.length
      tools.querySelector('[data-bundle-count]').textContent = String(1 + picked)
      all.textContent = picked === choices.length ? all.dataset.clear : all.dataset.include
    }
    for (const row of rows) {
      const choice = row.querySelector('input[name="items[]"]')
      const options = row.querySelector('fieldset')
      row.toggleAttribute('data-bundle-excluded', !!choice && !choice.checked)
      if (choice && options) options.disabled = options.hidden = !choice.checked
    }
    return !!form.querySelector('input[name="items[]"]:checked')
  }

  function render(json, selected) {
    for (const row of rows) {
      const price = json.prices[row.dataset.bundleRow]
      if (price) row.querySelector('[data-bundle-price]').textContent = price
    }
    prices.querySelector('[data-subtotal]').textContent = json.subtotal
    prices.querySelector('[data-saving]').textContent = json.discount
    prices.querySelector('[data-total]').textContent = json.total
    prices.hidden = false
    fixedTax.hidden = !json.fixed_tax
    hint.hidden = json.ready
    hint.textContent = selected ? form.dataset.options : form.dataset.extra
    button.disabled = !selected || !json.ready
  }

  async function quote() {
    const selected = sync()
    const current = ++generation
    button.disabled = true
    const { json } = await request(browserUrl(form.dataset.quote), {
      method:'POST', body:new FormData(form), block:prices
    })
    if (!form.isConnected || current !== generation) return
    if (json?.prices) render(json, selected)
    else {
      prices.hidden = hint.hidden = fixedTax.hidden = true
      showAlert('danger', json?.error || form.dataset.failure)
    }
  }

  form.addEventListener('change', () => { if (!adding) quote() })
  form.addEventListener('submit', async event => {
    if (event.defaultPrevented) return
    event.preventDefault()
    if (adding || button.disabled || !sync()) return
    adding = true
    const controls = [...form.querySelectorAll('input:enabled,select:enabled')]
    const body = new FormData(form)
    for (const field of controls) field.disabled = true
    try {
      const { json } = await request(browserUrl(form.action), { method:'POST', body, button })
      if (!json?.success) {
        showAlert('danger', json?.error || form.dataset.failure)
        return
      }
      showAlert('success', json.success)
      await refreshCart()
    } finally {
      for (const field of controls) field.disabled = false
      adding = false
    }
  })
  // Currency and language changes restore the user's choices before boot.
  if (!sync() || [...form.querySelectorAll('input,select')].some(field =>
    field.type === 'checkbox' || field.type === 'radio' ? field.checked !== field.defaultChecked :
    field.tagName === 'SELECT' && field.selectedIndex > 0)) quote()
}
