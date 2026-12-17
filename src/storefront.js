// Work with the storefront that OpenCart actually rendered, including nested
// extension views. Neither prices nor form labels require a modified Loader.
const priceSelector = '[data-ocn-currency-symbol], [data-ocn-price], option[data-ocn-option], [data-ocn-price-alt]'
const basicCaptcha = '#captcha img[src*="basic.captcha"]'

// Basic::index generates a new challenge on each page render. The image URL
// itself does not change, so a cached image and the previous answer are stale.
function refreshBasicCaptcha(doc) {
  const image = doc.querySelector(basicCaptcha)
  if (!image) return
  const url = new URL(image.getAttribute('src'), document.baseURI)
  url.searchParams.set('_', Date.now())
  image.src = url.href
}

export function updatePrices(doc) {
  // Restore the selected bundle options and re-quote them in the new currency.
  if (document.querySelector('#form-bundle') || doc.querySelector('#form-bundle')) return false
  const current = document.querySelectorAll(priceSelector)
  const fresh = doc.querySelectorAll(priceSelector)
  // Don't pair prices by position if an extension or another cart changed
  // the rendered list. The caller will reconcile the complete storefront.
  if (!fresh.length || current.length !== fresh.length) return false
  const captcha = document.querySelector(basicCaptcha)?.closest('fieldset')
  const nextCaptcha = doc.querySelector(basicCaptcha)?.closest('fieldset')
  if (!!captcha !== !!nextCaptcha) return false
  // Rendering the new page rotates OpenCart's upload token. Keep selected
  // files and their hidden codes, but send future uploads to the fresh URL.
  const uploadSelector = '[data-oc-toggle="upload"][data-oc-url]'
  const uploads = [...document.querySelectorAll(uploadSelector)]
  const newUploads = [...doc.querySelectorAll(uploadSelector)]
  if (uploads.length !== newUploads.length || uploads.some((button, i) =>
    button.dataset.ocTarget !== newUploads[i].dataset.ocTarget || !newUploads[i].dataset.ocUrl)) return false
  for (const [i, node] of current.entries()) {
    if (node.tagName !== fresh[i].tagName) return false
    for (const key of ['ocnProduct', 'ocnOption', 'ocnCartId', 'ocnKind', 'ocnTotal']) {
      if (node.dataset[key] !== fresh[i].dataset[key]) return false
    }
  }
  uploads.forEach((button, i) => { button.dataset.ocUrl = newUploads[i].dataset.ocUrl })
  if (captcha) {
    refreshBasicCaptcha(doc)
    captcha.replaceWith(nextCaptcha)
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
  if (source.classList.contains('is-invalid')) {
    target.classList.add('is-invalid')
    target.setAttribute('aria-invalid', 'true')
    const described = source.getAttribute('aria-describedby')?.split(/\s+/)
      .filter(id => target.ownerDocument.getElementById(id))
    if (described?.length) target.setAttribute('aria-describedby', described.join(' '))
  }
}

// Native constraints are rechecked by initForms. For server-only errors,
// translate exact OpenCart messages without resubmitting the form or guessing
// what a third-party validator meant.
function transferredError(message, next) {
  const original = message.textContent
  const from = message.closest('[data-field-errors]')?.dataset.fieldErrors
  const to = next.closest('[data-field-errors]')?.dataset.fieldErrors
  if (!from || !to || from === to) return original
  const old = JSON.parse(from)
  const fresh = JSON.parse(to)
  const key = message.id.replace(/^error-/, '')
  if (old[key] === original && fresh[key]) return fresh[key]
  if (key !== 'password' || !old.rules || !fresh.rules) return original
  // OpenCart formats either the minimum alone or a list of unmet rules
  // followed by the minimum. Preserve the server's exact requirements.
  const minimum = original.match(/\d+/)?.[0]
  if (!minimum) return original
  if (old.length?.replace('%d', minimum) === original && fresh.length) return fresh.length.replace('%d', minimum)
  if (!old.password || !fresh.password) return original
  const [start, end] = old.password.replace('%d', minimum).split('%s')
  if (!end || !original.startsWith(start) || !original.endsWith(end)) return original
  const rules = original.slice(start.length, -end.length).split(', ')
  const translated = rules.map(rule => fresh.rules[old.rules.indexOf(rule)])
  if (translated.some(rule => !rule)) return original
  return fresh.password.replace('%s', translated.join(', ')).replace('%d', minimum)
}

export function transferPageState(doc, { listing = false } = {}) {
  refreshBasicCaptcha(doc)
  const captcha = doc.querySelector(basicCaptcha)?.closest('fieldset')
  const current = formFields(document)
  for (const [key, incoming] of formFields(doc)) {
    if (captcha?.contains(incoming[0])) continue
    // The requested URL determines these controls, especially on reset and Back.
    if (listing && incoming[0].matches('select[data-ocn-navigate], .ocn-filters input')) continue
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
    if (!next || captcha?.contains(next)) continue
    next.textContent = transferredError(message, next)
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
  for (const field of document.querySelectorAll('#form-register input[name="account"]:disabled, #form-register #input-password:disabled, #form-register #input-customer-group:disabled, #input-register-agree:disabled')) {
    const fresh = doc.getElementById(field.id)
    if (fresh) fresh.disabled = true
  }
}
