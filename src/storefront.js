// Work with the storefront that OpenCart actually rendered, including nested
// extension views. Neither prices nor form labels require a modified Loader.
const priceSelector = '[data-ocn-currency-symbol], [data-ocn-price], option[data-ocn-option], [data-ocn-price-alt]'

export function updatePrices(doc) {
  const current = document.querySelectorAll(priceSelector)
  const fresh = doc.querySelectorAll(priceSelector)
  // Don't pair prices by position if an extension or another cart changed
  // the rendered list. The caller will reconcile the complete storefront.
  if (!fresh.length || current.length !== fresh.length) return false
  for (const [i, node] of current.entries()) {
    if (node.tagName !== fresh[i].tagName) return false
    for (const key of ['ocnProduct', 'ocnOption', 'ocnCartId', 'ocnKind', 'ocnTotal']) {
      if (node.dataset[key] !== fresh[i].dataset[key]) return false
    }
  }
  for (const [i, node] of current.entries()) {
    if (node instanceof HTMLInputElement || node instanceof HTMLTextAreaElement) node.value = fresh[i].value
    else if (node instanceof HTMLImageElement) node.alt = fresh[i].alt
    else node.replaceChildren(...fresh[i].childNodes)
  }
  // A currency switch may reset the selected checkout methods on the server.
  for (const id of ['input-shipping-code', 'input-payment-code', 'input-payment-method']) {
    const field = document.getElementById(id)
    const incoming = doc.getElementById(id)
    if (field && incoming) field.value = incoming.value
  }
  // OpenCart regenerates form-specific action URLs on every page render.
  for (const form of document.querySelectorAll('main form[id][action]')) {
    const action = doc.getElementById(form.id)?.getAttribute('action')
    if (action) form.setAttribute('action', action)
  }
  return true
}

function formFields(doc) {
  const fields = new Map()
  const uploads = new Set(Array.from(doc.querySelectorAll('[data-oc-toggle="upload"]'), button => button.dataset.ocTarget))
  for (const node of doc.querySelectorAll('input, select, textarea')) {
    // Keep redirect URLs, signed fields, server totals and method codes fresh.
    if (node.readOnly || node.closest('#form-currency, #form-language') ||
        (node.type === 'hidden' && !uploads.has('#' + node.id))) continue
    if (!node.id && !node.name) continue
    const owner = node.form
    const row = owner?.elements.namedItem('key')?.value || owner?.elements.namedItem('product_id')?.value || ''
    const choice = ['radio', 'checkbox'].includes(node.type) ? node.value : ''
    // A revealed password becomes text temporarily. Restore it masked on the new page.
    const type = node.closest('.ocn-password') ? 'password' : node.type
    const key = JSON.stringify([owner?.id, row, node.id, node.name, type, choice])
    if (!fields.has(key)) fields.set(key, [])
    fields.get(key).push(node)
  }
  return fields
}

function transferValue(source, target) {
  if (source.type === 'checkbox' || source.type === 'radio') {
    target.checked = source.checked
  } else if (source.type === 'file') {
    target.files = source.files
  } else if (source instanceof HTMLSelectElement) {
    // Sort and pagination selects contain URLs with the new language.
    const values = new Set(Array.from(source.selectedOptions, option => option.value))
    if (source.id.endsWith('-zone')) {
      // Options can belong to a country selected after the initial page load.
      target.dataset.ocValue = source.value
      if (source.options.length) target.replaceChildren(...Array.from(source.options, option => option.cloneNode(true)))
    }
    if ([...target.options].some(option => values.has(option.value))) {
      for (const option of target.options) option.selected = values.has(option.value)
    }
  } else {
    target.value = source.value
  }
  if (source.classList.contains('is-invalid')) target.classList.add('is-invalid')
}

export function transferPageState(doc) {
  const current = formFields(document)
  for (const [key, incoming] of formFields(doc)) {
    const previous = current.get(key)
    if (!previous || previous.length !== incoming.length) continue
    incoming.forEach((node, i) => transferValue(previous[i], node))
  }

  for (const details of document.querySelectorAll('details[id]')) {
    const next = doc.getElementById(details.id)
    if (next) next.open = details.open
  }
  for (const message of document.querySelectorAll('.invalid-feedback.d-block[id]')) {
    const next = doc.getElementById(message.id)
    if (!next) continue
    next.textContent = message.textContent
    next.classList.add('d-block')
  }
  // Preserve the selected guest/address mode without firing change handlers
  // that can submit the checkout or reset the payment and shipping methods.
  for (const id of ['password', 'register-agree', 'shipping-address', 'shipping-new', 'shipping-existing', 'payment-new', 'payment-existing']) {
    const before = document.getElementById(id)
    const after = doc.getElementById(id)
    if (!before || !after) continue
    after.hidden = before.hidden
    after.classList.toggle('d-none', before.classList.contains('d-none'))
    after.style.display = before.style.display
  }
  for (const field of document.querySelectorAll('#form-register input[name="account"]:disabled, #form-register #input-password:disabled, #input-register-agree:disabled')) {
    const fresh = doc.getElementById(field.id)
    if (fresh) fresh.disabled = true
  }
}
