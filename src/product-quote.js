let active

export function refreshProductQuote() {
  active?.refresh()
}

export function disposeProductQuote(root) {
  if (root && !root.contains(active?.form)) return
  active?.dispose()
  active = null
}

export function initProductQuote(browserUrl) {
  disposeProductQuote()
  const form = document.querySelector('#form-product[data-quote-url]')
  if (!form) return

  const prices = form.closest('.ocn-item-panel').querySelector('.ocn-product-price')
  const current = prices.querySelector('.price-new')
  const original = prices.querySelector('[data-quote-original]')
  const tax = prices.querySelector('[data-ocn-kind="tax"]')
  const summary = form.querySelector('[data-quote-status]')
  const unit = summary.querySelector('.ocn-unit-price')
  const error = summary.querySelector('p')
  const quantity = form.elements.namedItem('quantity')
  const choices = '.ocn-options select, .ocn-options input:is([type="checkbox"],[type="radio"]):checked, #input-subscription'
  const url = browserUrl(form.dataset.quoteUrl)
  const base = {
    price: current.textContent,
    original: original.hasAttribute('data-ocn-price') ? original.textContent : '',
    tax: tax?.textContent
  }
  let timer, request

  function render(result, showUnit) {
    current.textContent = result.price
    original.textContent = result.original
    original.parentElement.hidden = !result.original
    if (tax) tax.textContent = result.tax
    unit.hidden = !showUnit
    unit.querySelector('strong').textContent = showUnit ? result.price : ''
  }

  function cancel() {
    clearTimeout(timer)
    request?.abort()
    summary.removeAttribute('aria-busy')
  }

  async function refresh() {
    cancel()
    if (!form.isConnected) return
    error.hidden = true
    if (!quantity.value || !quantity.validity.valid) {
      render(base, false)
      return
    }
    // Never send custom text, upload codes or other form data to the quote route.
    const body = new URLSearchParams()
    for (const field of form.querySelectorAll(choices)) {
      if (field.value && !field.disabled) body.append(field.name, field.value)
    }
    const selected = !!body.toString()
    if (!selected && quantity.value === '1' && !prices.querySelector('.ocn-bulk-price')) {
      render(base, false)
      return
    }
    body.set('quantity', quantity.value)
    const controller = new AbortController()
    request = controller
    const { signal } = controller
    summary.setAttribute('aria-busy', 'true')
    try {
      const response = await fetch(url, { method: 'POST', body, signal })
      if (!response.ok) throw new Error('Quote failed')
      const result = await response.json()
      if (!result?.price || typeof result.original !== 'string' || typeof result.tax !== 'string') throw new Error('Invalid quote')
      if (!signal.aborted && form.isConnected) render(result, selected || quantity.value !== '1' || result.price !== base.price)
    } catch {
      if (!signal.aborted && form.isConnected) {
        render(base, false)
        error.hidden = false
      }
    } finally {
      if (!signal.aborted) summary.removeAttribute('aria-busy')
    }
  }

  function change(event) {
    if (event.target === quantity) {
      cancel()
      timer = setTimeout(refresh, 180)
    } else if (event.target.matches('.ocn-options select, .ocn-options input:is([type="checkbox"],[type="radio"]), #input-subscription')) {
      refresh()
    }
  }
  form.addEventListener('input', change)
  active = { form, refresh, dispose() {
    cancel()
    form.removeEventListener('input', change)
  } }
  refresh()
}

window.addEventListener('pageshow', event => {
  if (event.persisted) refreshProductQuote()
})
