import { uploadFeedback as feedback } from './forms.js'

const bound = new WeakMap()

export function refreshQuickOrder(doc) {
  const form = document.getElementById('form-quick-order')
  bound.get(form)?.(doc.getElementById('form-quick-order'))
}

export function initQuickOrder({ browserUrl, request }) {
  const form = document.getElementById('form-quick-order')
  const purchase = document.getElementById('form-product')
  const open = document.getElementById('button-quick-order')
  if (!form || !purchase || !open || bound.has(form)) return

  const dialog = form.closest('dialog')
  const node = key => dialog.querySelector('[data-qo-' + key + ']')
  const quantity = form.elements.namedItem('quantity')
  const sourceQty = purchase.elements.namedItem('quantity')
  const submit = form.querySelector('[type="submit"]')
  const choices = purchase.querySelector('.ocn-options')
  const options = node('options')
  const warning = node('warning')
  const success = node('success')
  const edit = node('edit')
  const unit = node('unit')
  let timer, signature, revision = 0, saving = false

  // Only the quote and submit routes receive the selected product fields.
  function selection() {
    const body = new FormData()
    body.set('product_id',form.dataset.product)
    body.set('quick_order_token',form.dataset.token)
    body.set('quantity',quantity.value)
    for (const [key,value] of new FormData(purchase)) {
      if (key.startsWith('option[')) body.append(key,value)
    }
    return body
  }

  function errors(error) {
    const notice = typeof error === 'string' ? error : error?.warning || error?.option
    let first
    for (const key of ['quantity', 'name', 'telephone', 'agree']) {
      if (!error?.[key]) continue
      const field = form.elements.namedItem(key)
      feedback(field,error[key])
      first ||= field
    }
    warning.hidden = !notice && !!first
    warning.textContent = notice || form.dataset.failure
    const target = first || warning
    target.focus({ preventScroll:true })
    target.scrollIntoView({ block:'nearest' })
  }

  function showOptions(items) {
    options.replaceChildren()
    for (const item of items || []) {
      const row = document.createElement('div')
      const key = document.createElement('dt')
      const value = document.createElement('dd')
      key.textContent = item.name + ' · '
      value.textContent = item.value
      row.append(key,value)
      options.append(row)
    }
    options.hidden = !options.childElementCount
  }

  function cancelQuote() {
    revision++
    clearTimeout(timer)
    signature = ''
    submit.disabled = true
  }

  function quote(delay = 0) {
    cancelQuote()
    const current = revision
    warning.hidden = true
    unit.hidden = true
    node('total').textContent = '—'
    for (const button of form.querySelectorAll('[data-qo-step]')) {
      button.disabled = button.dataset.qoStep === '-1'
        ? quantity.valueAsNumber <= Number(quantity.min)
        : !!quantity.max && quantity.valueAsNumber >= Number(quantity.max)
    }
    if (!quantity.validity.valid) {
      feedback(quantity,quantity.dataset.ocnRequiredMessage)
      return
    }
    feedback(quantity,'')
    node('total').textContent = form.dataset.loading
    timer = setTimeout(async () => {
      const { json } = await request(browserUrl(form.dataset.quote), {method:'POST', body:selection(), silent:true})
      if (current !== revision || !dialog.open || !dialog.isConnected) return
      if (!json?.signature || !json.total || json.error) {
        node('total').textContent = '—'
        errors(json?.error)
        return
      }
      node('product').textContent = json.name
      showOptions(json.options)
      node('total').textContent = json.total
      unit.hidden = Number(json.quantity) <= 1 || !json.price
      unit.querySelector('span').textContent = json.price
      signature = json.signature
      submit.disabled = false
    },delay)
  }

  // The shared validator runs first, including grouped checkboxes and required options.
  purchase.addEventListener('submit', event => {
    if (event.submitter !== open || event.defaultPrevented) return
    event.preventDefault()
    if (dialog.open || saving) return
    dialog.showModal()
    dialog.scrollTop = 0
    if (!success.hidden) return success.focus()
    quantity.value = sourceQty.value
    edit.hidden = !choices
    node('product').textContent = document.querySelector('#product-info h1')?.textContent.trim() || ''
    showOptions([])
    quote()
  })

  edit.addEventListener('click', () => {
    if (quantity.validity.valid) {
      sourceQty.value = quantity.value
      sourceQty.dispatchEvent(new Event('input', {bubbles:true}))
    }
    dialog.close()
    const target = choices?.querySelector('select:enabled, input:enabled:not([type=hidden]), textarea:enabled')
    target?.focus({ preventScroll:true })
    target?.scrollIntoView({ block:'center' })
  })
  for (const button of dialog.querySelectorAll('[data-qo-close]')) {
    button.addEventListener('click', () => { if (!saving) dialog.close() })
  }
  dialog.addEventListener('cancel', event => { if (saving) event.preventDefault() })
  dialog.addEventListener('close', cancelQuote)
  for (const button of form.querySelectorAll('[data-qo-step]')) {
    button.addEventListener('click', () => {
      quantity.stepUp(Number(button.dataset.qoStep))
      quantity.dispatchEvent(new Event('input', {bubbles:true}))
    })
  }
  quantity.addEventListener('input', () => quote(200))

  function validateContact(field) {
    const value = field.value.trim()
    const valid = field.name === 'telephone'
      ? /^\+?[\d ()-]+$/.test(value) && /^\d{7,15}$/.test(value.replace(/\D/g,''))
      : /\p{L}/u.test(value) && !/[<>]/.test(value)
    field.setCustomValidity(valid ? '' : field.dataset.ocnRequiredMessage)
  }
  const contacts = [form.elements.namedItem('name'), form.elements.namedItem('telephone')]
  for (const input of contacts) input.addEventListener('input', () => validateContact(input))
  form.addEventListener('submit', () => contacts.forEach(validateContact), true)
  form.addEventListener('submit', async event => {
    if (event.defaultPrevented) return
    event.preventDefault()
    if (saving || !signature || submit.disabled || !dialog.open || !success.hidden) return
    const body = selection()
    for (const input of contacts) body.set(input.name,input.value.trim())
    body.set('agree',form.elements.namedItem('agree').checked ? '1' : '0')
    body.set('signature',signature)
    saving = true
    warning.hidden = true
    form.inert = true
    form.setAttribute('aria-busy','true')
    node('close').disabled = true
    let json
    try {
      const result = await request(browserUrl(form.action), {method:'POST', body, button:submit})
      json = result.json
    } finally {
      saving = false
      form.inert = false
      form.removeAttribute('aria-busy')
      node('close').disabled = false
    }
    if (!dialog.isConnected) return
    if (json?.success && json.order_id) {
      cancelQuote()
      form.reset()
      form.hidden = true
      node('order').textContent = json.order_id
      success.querySelector('p').textContent = json.success
      success.hidden = false
      success.focus()
      dialog.scrollTop = 0
    } else {
      errors(json?.error)
    }
  })
  bound.set(form, fresh => {
    if (!fresh || saving || !success.hidden) return
    form.dataset.token = fresh.dataset.token
    form.dataset.quote = fresh.dataset.quote
    if (dialog.open) quote()
  })
  open.disabled = false
}
