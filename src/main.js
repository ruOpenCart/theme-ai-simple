globalThis.plainTheme = globalThis.plainTheme || {}

if (import.meta.hot) {
  import.meta.hot.on('plain:theme-css', (data) => {
    const link = document.querySelector('link[data-plain-theme]')

    if (!(link instanceof HTMLLinkElement) || !data || data.v == null) {
      return
    }

    const url = new URL(link.href, window.location.href)
    url.searchParams.set('v', String(data.v))
    link.href = url.toString()
  })
}

const ajaxFormIds = new Set([
  'form-customer',
  'form-authorize',
  'form-forgotten',
  'form-login',
  'form-register',
  'form-reset',
  'form-password',
  'form-return',
  'form-affiliate',
  'form-address',
  'form-newsletter',
  'form-contact',
  'form-gdpr',
  'form-review',
  'form-shipping-address',
  'form-payment-address',
  'form-product',
  'form-quote',
  'form-coupon',
  'form-reward',
  'form-comment',
  'form-shipping',
  'form-shipping-method',
  'form-payment-method',
])

const jsonAction = /(?:checkout\/cart\.(?:add|edit)|common\/cart\.remove|account\/wishlist\.add|product\/compare\.add|product\/review\.write|checkout\/register\.save|checkout\/(?:payment|shipping)_address\.save|extension\/opencart\/checkout\/shipping\.(?:quote|save))/

const jobs = []
let working = false

function chain(task) {
  jobs.push(task)

  if (!working) {
    pump()
  }
}

async function pump() {
  working = true

  while (jobs.length) {
    try {
      await jobs.shift()()
    } catch (error) {
      console.log(error)
    }
  }

  working = false
}

function languageCode() {
  const query = new URLSearchParams(location.search).get('language')

  if (query) {
    return query
  }

  const segment = location.pathname.split('/').filter(Boolean)[0] || ''

  return /^[a-z]{2}-[a-z]{2}$/i.test(segment) ? segment : ''
}

function route(name, extra = {}) {
  const url = new URL('index.php', document.baseURI)
  url.searchParams.set('route', name)
  const language = languageCode()

  if (language) {
    url.searchParams.set('language', language)
  }

  for (const [key, value] of Object.entries(extra)) {
    if (value != null && value !== '') {
      url.searchParams.set(key, String(value))
    }
  }

  return url.pathname + url.search
}

function esc(value) {
  return String(value ?? '').replace(/[&<>"']/g, (char) => ({
    '&': '&amp;',
    '<': '&lt;',
    '>': '&gt;',
    '"': '&quot;',
    "'": '&#39;',
  }[char]))
}

function setLoading(button, on) {
  if (!(button instanceof HTMLElement)) {
    return
  }

  if (on) {
    if (button.dataset.plainHtml == null) {
      button.dataset.plainHtml = button.innerHTML
      button.dataset.plainDisabled = button.disabled ? '1' : '0'
      const width = button.offsetWidth

      if (width) {
        button.style.width = width + 'px'
      }
    }

    button.disabled = true
    button.innerHTML = '<i class="fa-solid fa-circle-notch fa-spin"></i>'
    return
  }

  if (button.dataset.plainHtml == null) {
    return
  }

  button.disabled = button.dataset.plainDisabled === '1'
  button.innerHTML = button.dataset.plainHtml
  button.style.width = ''
  delete button.dataset.plainHtml
  delete button.dataset.plainDisabled
}

function showAlert(kind, message) {
  const host = document.getElementById('alert')

  if (!host || !message) {
    return
  }

  const icon = kind === 'success' ? 'fa-circle-check' : 'fa-circle-exclamation'
  const type = kind === 'success' ? 'alert-success' : 'alert-danger'
  host.insertAdjacentHTML('afterbegin', `<div class="alert ${type} alert-dismissible"><i class="fa-solid ${icon}"></i> ${message} <button type="button" class="btn-close" data-bs-dismiss="alert"></button></div>`)
}

function clearInvalid(form) {
  if (!(form instanceof HTMLElement)) {
    return
  }

  form.querySelectorAll('.is-invalid').forEach((node) => node.classList.remove('is-invalid'))
  form.querySelectorAll('.invalid-feedback').forEach((node) => node.classList.remove('d-block'))
}

function markInvalid(prefix, key, message) {
  const name = String(key).replaceAll('_', '-')
  const input = document.getElementById('input-' + prefix + name)
  const error = document.getElementById('error-' + prefix + name)

  if (input) {
    input.classList.add('is-invalid')
    input.querySelectorAll('.form-control, .form-select, .form-check-input, .form-check-label').forEach((node) => node.classList.add('is-invalid'))
  }

  if (error) {
    error.innerHTML = message
    error.classList.add('d-block')
  }
}

function errorPrefix(form) {
  if (form.id === 'form-shipping-address') {
    return 'shipping-'
  }

  if (form.id === 'form-payment-address') {
    return 'payment-'
  }

  if (form.id.startsWith('form-product-') && document.getElementById('account-order')) {
    return form.id.slice('form-product-'.length) + '-'
  }

  return ''
}

async function request(url, { method = 'GET', body, button } = {}) {
  setLoading(button, true)

  try {
    const headers = { 'X-Requested-With': 'XMLHttpRequest' }
    let payload = body

    if (body instanceof URLSearchParams) {
      headers['Content-Type'] = 'application/x-www-form-urlencoded;charset=UTF-8'
      payload = body.toString()
    }

    const response = await fetch(url, {
      method,
      body: payload,
      headers,
      credentials: 'same-origin',
    })
    const text = await response.text()
    const trimmed = text.trim()

    if (trimmed.startsWith('{') || trimmed.startsWith('[')) {
      try {
        return { json: JSON.parse(text), text }
      } catch (error) {
        console.log(error)
      }
    }

    return { json: null, text }
  } catch (error) {
    console.log(error)
    return { json: null, text: '' }
  } finally {
    setLoading(button, false)
  }
}

async function fill(selector, url) {
  const node = typeof selector === 'string' ? document.querySelector(selector) : selector

  if (!node || !url) {
    return
  }

  const result = await request(url)
  node.innerHTML = result.text
}

async function refreshCart() {
  await fill('#cart', route('common/cart.info'))

  if (document.getElementById('shopping-cart')) {
    await fill('#shopping-cart', route('checkout/cart.list'))
  }
}

function actionUrl(form, submitter) {
  const fromButton = submitter instanceof HTMLElement ? submitter.getAttribute('formaction') : ''

  if (fromButton) {
    return fromButton
  }

  if (form.getAttribute('action')) {
    return form.getAttribute('action')
  }

  if (form.id === 'form-quote') {
    return route('extension/opencart/checkout/shipping.quote')
  }

  if (form.querySelector('[name="product_id"]')) {
    return route('checkout/cart.add')
  }

  return ''
}

function shouldAjax(form, submitter) {
  if (form.dataset.plainAjax != null || form.dataset.ocToggle === 'ajax') {
    return true
  }

  if (submitter instanceof HTMLElement && (submitter.dataset.plainAjax != null || submitter.dataset.ocToggle === 'ajax')) {
    return true
  }

  if (ajaxFormIds.has(form.id) || form.closest('#output-cart, #cart')) {
    return true
  }

  return jsonAction.test(decodeURIComponent(actionUrl(form, submitter)).replaceAll('&amp;', '&'))
}

function cartAction(url) {
  return /cart\.(?:add|edit|remove)/.test(url)
}

function showModal(node) {
  if (node && window.bootstrap) {
    bootstrap.Modal.getOrCreateInstance(node).show()
  }
}

function hideModal(node) {
  if (!node || !window.bootstrap) {
    return
  }

  const modal = bootstrap.Modal.getInstance(node)

  if (modal) {
    modal.hide()
  }
}

function applyErrors(form, json) {
  if (!json || json.error == null) {
    return
  }

  if (typeof json.error === 'string') {
    showAlert('danger', json.error)
    return
  }

  if (json.error.warning) {
    showAlert('danger', json.error.warning)
  }

  const prefix = errorPrefix(form)

  for (const key of Object.keys(json.error)) {
    if (key !== 'warning') {
      markInvalid(prefix, key, json.error[key])
    }
  }
}

function addressOptions(placeholder, addresses) {
  const options = [`<option value="">${esc(placeholder)}</option>`]

  for (const address of Object.values(addresses || {})) {
    const company = address.company ? address.company + ', ' : ''
    const label = `${address.firstname} ${address.lastname}, ${company}${address.address_1}, ${address.city}, ${address.zone}, ${address.country}`
    options.push(`<option value="${esc(address.address_id)}">${esc(label)}</option>`)
  }

  return options.join('')
}

function clearCheckoutMethods(paymentToo) {
  const shipping = document.getElementById('input-shipping-method')
  const shippingCode = document.getElementById('input-shipping-code')

  if (shipping) {
    shipping.value = ''
  }

  if (shippingCode) {
    shippingCode.value = ''
  }

  if (!paymentToo) {
    return
  }

  const payment = document.getElementById('input-payment-method')
  const paymentCode = document.getElementById('input-payment-code')

  if (payment) {
    payment.value = ''
  }

  if (paymentCode) {
    paymentCode.value = ''
  }
}

async function reloadConfirm() {
  if (document.getElementById('checkout-confirm')) {
    await fill('#checkout-confirm', route('checkout/confirm.confirm'))
  }
}

function checkedLabel(name) {
  const input = document.querySelector(`input[name="${name}"]:checked`)
  const label = input && input.parentElement ? input.parentElement.querySelector('label') : null

  return {
    value: input ? input.value : '',
    text: label ? label.textContent.trim() : '',
  }
}

function methodModal({ id, formId, action, title, text, name, groups, groupKey, buttonText, current }) {
  document.getElementById(id)?.remove()

  let body = `<p>${esc(text)}</p>`
  let first = true

  for (const [groupId, group] of Object.entries(groups || {})) {
    body += `<p><strong>${esc(group.name)}</strong></p>`

    if (group.error) {
      body += `<div class="alert alert-danger">${esc(group.error)}</div>`
      continue
    }

    for (const [itemId, item] of Object.entries(group[groupKey] || {})) {
      const code = groupId + '-' + String(itemId).replaceAll('_', '-')
      const selected = item.code === current || (!current && first)
      first = first && !selected
      body += `<div class="form-check"><input type="radio" name="${name}" value="${esc(item.code)}" id="input-${name}-${code}"${selected ? ' checked' : ''}/><label for="input-${name}-${code}">${esc(item.name)}${item.text ? ' - ' + esc(item.text) : ''}</label></div>`
    }
  }

  const wrap = document.createElement('div')
  wrap.innerHTML = `<div id="${id}" class="modal"><div class="modal-dialog modal-dialog-centered"><div class="modal-content"><div class="modal-header"><h5 class="modal-title">${esc(title)}</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div><div class="modal-body"><form id="${formId}" action="${esc(action)}">${body}<div class="text-end"><button type="submit" class="btn btn-primary">${esc(buttonText)}</button></div></form></div></div></div></div>`
  const modal = wrap.firstElementChild
  document.body.append(modal)
  showModal(modal)
}

async function applyForm(form, json, action) {
  if (!json) {
    return
  }

  if (form.id === 'form-quote') {
    clearInvalid(form)
    applyErrors(form, json)

    if (json.shipping_methods) {
      methodModal({
        id: 'modal-shipping',
        formId: 'form-shipping',
        action: route('extension/opencart/checkout/shipping.save'),
        title: form.dataset.title,
        text: form.dataset.text,
        name: 'shipping_method',
        groups: json.shipping_methods,
        groupKey: 'quote',
        buttonText: form.dataset.continue,
        current: form.dataset.code || '',
      })
    }

    return
  }

  if (form.id === 'form-shipping') {
    if (json.redirect) {
      location.href = json.redirect
      return
    }

    applyErrors(form, json)

    if (json.success) {
      showAlert('success', json.success)
      hideModal(document.getElementById('modal-shipping'))
      await refreshCart()
    }

    return
  }

  if (form.id === 'form-shipping-method' || form.id === 'form-payment-method') {
    const kind = form.id === 'form-shipping-method' ? 'shipping' : 'payment'

    if (json.redirect) {
      location.href = json.redirect
      return
    }

    if (typeof json.error === 'string') {
      showAlert('danger', json.error)
    }

    if (json.success) {
      showAlert('success', json.success)
      hideModal(document.getElementById(kind === 'shipping' ? 'modal-shipping' : 'modal-payment'))
      const picked = checkedLabel(kind + '_method')
      const input = document.getElementById('input-' + kind + '-method')
      const code = document.getElementById('input-' + kind + '-code')

      if (input) {
        input.value = picked.text
      }

      if (code) {
        code.value = picked.value
      }

      if (kind === 'shipping') {
        const payment = document.getElementById('input-payment-method')
        const paymentCode = document.getElementById('input-payment-code')

        if (payment) {
          payment.value = ''
        }

        if (paymentCode) {
          paymentCode.value = ''
        }

        await fill('#cart', route('common/cart.info'))
      }

      await reloadConfirm()
    }

    return
  }

  clearInvalid(form)
  document.querySelectorAll('#alert .alert-dismissible').forEach((node) => node.remove())

  if (json.redirect && !json.error) {
    location.href = json.redirect
    return
  }

  applyErrors(form, json)

  if (json.success) {
    showAlert('success', json.success)
    const load = form.getAttribute('data-oc-load') || form.dataset.plainLoad
    const target = form.getAttribute('data-oc-target') || form.dataset.plainTarget

    if (load && target) {
      await fill(target, load)
    }

    if (cartAction(action) || target === '#cart' || target === '#shopping-cart') {
      await refreshCart()
    }

    if (form.id === 'form-review') {
      const text = document.getElementById('input-text')

      if (text) {
        text.value = ''
      }

      document.querySelectorAll('#input-rating input[type="radio"]').forEach((node) => {
        node.checked = false
      })
    }

    if (form.id === 'form-comment') {
      const field = document.getElementById('input-comment')

      if (field && field.form === form) {
        field.value = ''
      }

      const trigger = document.querySelector(form.dataset.ocTrigger || form.getAttribute('data-oc-trigger') || '')

      if (trigger) {
        trigger.click()
      }
    }

    if (form.id === 'form-shipping-address' || form.id === 'form-payment-address') {
      form.reset()
      const placeholder = document.querySelector('#input-shipping-address option[value=""], #input-payment-address option[value=""]')
      const html = addressOptions(placeholder ? placeholder.textContent : '', json.addresses)
      const shipping = document.getElementById('input-shipping-address')
      const payment = document.getElementById('input-payment-address')
      const paymentValue = payment ? payment.value : ''

      if (shipping) {
        shipping.innerHTML = html
        shipping.value = json.address_id || ''
      }

      const shippingList = document.getElementById('shipping-addresses')

      if (shippingList) {
        shippingList.style.display = 'block'
      }

      document.getElementById('input-shipping-existing')?.click()

      if (payment) {
        payment.innerHTML = html

        if (form.id === 'form-payment-address') {
          payment.value = json.address_id || ''
        } else if (paymentValue) {
          payment.value = paymentValue
        }
      }

      const paymentList = document.getElementById('payment-addresses')

      if (paymentList) {
        paymentList.style.display = 'block'
      }

      document.getElementById('input-payment-existing')?.click()
      clearCheckoutMethods(true)
      await reloadConfirm()
    }

    if (form.id === 'form-register' && document.getElementById('checkout-confirm')) {
      document.querySelectorAll('#form-register input[name="account"], #input-customer-group, #input-password, #input-captcha, #input-register-agree').forEach((node) => {
        node.disabled = true
      })
      clearCheckoutMethods(true)
      await reloadConfirm()
    }
  }
}

async function loadZones(country) {
  const zoneId = country.id === 'input-country' ? 'input-zone' : country.id.replace(/country$/, 'zone')
  const postcodeId = country.id === 'input-country' ? 'input-postcode' : country.id.replace(/country$/, 'postcode')
  const zone = document.getElementById(zoneId)

  if (!zone) {
    return
  }

  const selected = zone.dataset.ocValue || zone.value
  country.disabled = true
  zone.disabled = true
  const result = await request(route('localisation/country', { country_id: country.value }))
  country.disabled = false
  zone.disabled = false
  const json = result.json

  if (!json) {
    return
  }

  const postcode = document.getElementById(postcodeId)
  const holder = postcode && postcode.closest('.mb-3, .row')

  if (holder) {
    holder.classList.toggle('required', String(json.postcode_required) === '1')
  }

  const placeholder = (zone.querySelector('option[value=""]') || country.querySelector('option[value=""]') || {}).textContent || ''
  const none = zone.dataset.textNone || document.getElementById('form-quote')?.dataset.textNone || placeholder
  const zones = Array.isArray(json.zone) ? json.zone : []
  let html = `<option value="">${esc(placeholder)}</option>`

  if (zones.length) {
    for (const item of zones) {
      html += `<option value="${esc(item.zone_id)}"${String(item.zone_id) === String(selected) ? ' selected' : ''}>${esc(item.name)}</option>`
    }
  } else {
    html += `<option value="0" selected>${esc(none)}</option>`
  }

  zone.innerHTML = html
}

async function loadCustomFields(select) {
  select.disabled = true
  const result = await request(route('account/custom_field', { customer_group_id: select.value }))
  select.disabled = false
  const list = Array.isArray(result.json) ? result.json : []
  document.querySelectorAll('.custom-field').forEach((node) => {
    node.classList.add('d-none')
    node.style.display = 'none'
    node.classList.remove('required')
  })

  for (const field of list) {
    document.querySelectorAll('.custom-field-' + field.custom_field_id).forEach((node) => {
      node.classList.remove('d-none')
      node.style.display = ''

      if (field.required) {
        node.classList.add('required')
      }
    })
  }
}

function bindUpload(button) {
  if (button.disabled) {
    return
  }

  const form = document.createElement('form')
  form.enctype = 'multipart/form-data'
  form.style.display = 'none'
  const input = document.createElement('input')
  input.type = 'file'
  input.name = 'file'
  form.append(input)
  document.body.append(form)
  input.click()
  input.addEventListener('change', async () => {
    const file = input.files && input.files[0]

    if (!file) {
      form.remove()
      return
    }

    const max = Number.parseInt(button.dataset.ocSizeMax || '0', 10)

    if (max && file.size / 1024 > max) {
      window.alert(button.dataset.ocSizeError || '')
      form.remove()
      return
    }

    const data = new FormData(form)
    const result = await request(button.dataset.ocUrl, { method: 'POST', body: data, button })
    form.remove()
    const json = result.json

    if (!json) {
      return
    }

    if (json.error) {
      window.alert(json.error)
    }

    if (json.success) {
      window.alert(json.success)
    }

    if (json.code) {
      const target = document.querySelector(button.dataset.ocTarget || '')

      if (target) {
        target.value = json.code
      }
    }
  })
}

function start() {
  syncThemeSwitch()

  document.querySelectorAll('[data-bs-toggle="tooltip"]').forEach((node) => {
    if (window.bootstrap) {
      bootstrap.Tooltip.getOrCreateInstance(node)
    }
  })

  const alertHost = document.getElementById('alert')

  if (alertHost) {
    const observer = new MutationObserver(() => {
      window.setTimeout(() => {
        alertHost.querySelectorAll('.alert-dismissible').forEach((node) => {
          node.style.transition = 'opacity 0.4s'
          node.style.opacity = '0'
          window.setTimeout(() => node.remove(), 400)
        })
      }, 3000)
    })
    observer.observe(alertHost, { childList: true })
  }

  const category = document.getElementById('input-category')
  const subCategory = document.getElementById('input-sub-category')

  if (category && subCategory) {
    const syncCategory = () => {
      subCategory.disabled = category.value === '0'
    }
    category.addEventListener('change', syncCategory)
    syncCategory()
  }

  const country = document.getElementById('input-country')
  const zone = document.getElementById('input-zone')

  if (country && zone && country.value && zone.options.length <= 1) {
    loadZones(country)
  }

  const customerGroup = document.getElementById('input-customer-group')

  if (customerGroup && document.querySelector('.custom-field')) {
    customerGroup.addEventListener('change', () => loadCustomFields(customerGroup))
    loadCustomFields(customerGroup)
  }

  document.querySelectorAll('input[name="payment_method"]').forEach((input) => {
    const sync = () => {
      document.querySelectorAll('.payment').forEach((node) => {
        node.style.display = 'none'
      })
      const box = document.getElementById('payment-' + input.value)

      if (input.checked && box) {
        box.style.display = ''
      }
    }

    input.addEventListener('change', () => {
      document.querySelectorAll('input[name="payment_method"]').forEach((node) => {
        if (node.checked) {
          document.querySelectorAll('.payment').forEach((item) => {
            item.style.display = 'none'
          })
          const box = document.getElementById('payment-' + node.value)

          if (box) {
            box.style.display = ''
          }
        }
      })
    })

    if (input.checked) {
      sync()
    }
  })

  const generator = document.getElementById('input-generator')

  if (generator) {
    const menu = document.getElementById(generator.dataset.ocTarget || 'autocomplete-generator')
    let timer = 0
    const lookup = () => {
      window.clearTimeout(timer)
      timer = window.setTimeout(async () => {
        if (!menu) {
          return
        }

        const code = document.getElementById('input-code')
        const token = new URLSearchParams(location.search).get('customer_token') || ''
        menu.innerHTML = '<li><span class="dropdown-item text-center disabled"><i class="fa-solid fa-circle-notch fa-spin"></i></span></li>'
        menu.classList.add('show')
        const result = await request(route('account/tracking.autocomplete', {
          customer_token: token,
          search: generator.value,
          tracking: code ? code.value : '',
        }))
        const items = Array.isArray(result.json) ? result.json : []
        menu.innerHTML = items.map((item) => `<li><a href="${esc(item.link)}" class="dropdown-item">${esc(item.name)}</a></li>`).join('')

        if (!items.length) {
          menu.classList.remove('show')
        }
      }, 150)
    }
    generator.addEventListener('focus', lookup)
    generator.addEventListener('input', lookup)
    generator.addEventListener('focusout', (event) => {
      if (!menu) {
        return
      }

      const next = event.relatedTarget

      if (!(next instanceof Element) || !next.classList.contains('dropdown-item')) {
        window.setTimeout(() => menu.classList.remove('show'), 150)
      }
    })
    menu?.addEventListener('click', (event) => {
      const link = event.target.closest('a')

      if (!link) {
        return
      }

      event.preventDefault()
      const field = document.getElementById('input-link')

      if (field) {
        field.value = link.getAttribute('href') || ''
      }

      menu.classList.remove('show')
    })
  }
}

const storeOrigin = 'http://localhost:8088'
const themeKey = 'ocn-theme'

function themeName() {
  return document.documentElement.getAttribute('data-bs-theme') === 'dark' ? 'dark' : 'light'
}

function syncThemeSwitch() {
  const theme = themeName()
  const icon = document.querySelector('[data-theme-icon]')

  if (icon) {
    icon.classList.toggle('fa-sun', theme !== 'dark')
    icon.classList.toggle('fa-moon', theme === 'dark')
  }

  document.querySelectorAll('[data-theme-value]').forEach((node) => {
    const selected = node.getAttribute('data-theme-value') === theme
    node.classList.toggle('active', selected)

    if (selected) {
      node.setAttribute('aria-current', 'true')
    } else {
      node.removeAttribute('aria-current')
    }
  })

  const label = document.querySelector('[data-theme-label]')
  const current = document.querySelector(`[data-theme-value="${theme}"]`)

  if (label && current) {
    label.textContent = current.textContent.trim()
  }
}

function applyTheme(theme) {
  const next = theme === 'dark' ? 'dark' : 'light'
  document.documentElement.setAttribute('data-bs-theme', next)

  try {
    localStorage.setItem(themeKey, next)
  } catch (error) {
    console.log(error)
  }

  syncThemeSwitch()
}

function postedRedirect(value) {
  if (location.hostname !== 'localhost' || location.origin === storeOrigin || !value.startsWith(location.origin)) {
    return value
  }

  const rest = value.slice(location.origin.length)

  if (rest === '' || rest.startsWith('?') || rest.startsWith('#')) {
    return storeOrigin + '/' + rest
  }

  return storeOrigin + rest
}

function browserUrl(value) {
  return String(value).replaceAll(storeOrigin, location.origin)
}

function syncNamedMeta(doc, name) {
  const incoming = doc.head ? doc.head.querySelector(`meta[name="${name}"]`) : null
  const current = document.head.querySelector(`meta[name="${name}"]`)

  if (!incoming) {
    current?.remove()
    return
  }

  const node = current || document.createElement('meta')

  if (!current) {
    node.setAttribute('name', name)
    document.head.append(node)
  }

  node.setAttribute('content', incoming.getAttribute('content') || '')
}

function takeDocument(doc) {
  if (doc.title) {
    document.title = doc.title
  }

  const lang = doc.documentElement.getAttribute('lang')
  const dir = doc.documentElement.getAttribute('dir')

  if (lang) {
    document.documentElement.lang = lang
  }

  if (dir) {
    document.documentElement.dir = dir
  }

  const nextBase = doc.querySelector('base')
  const base = document.querySelector('base')

  if (nextBase instanceof HTMLBaseElement && base instanceof HTMLBaseElement && nextBase.getAttribute('href')) {
    base.setAttribute('href', nextBase.getAttribute('href'))
  }

  syncNamedMeta(doc, 'description')
  syncNamedMeta(doc, 'keywords')
  doc.body.querySelectorAll('script').forEach((node) => node.remove())
  closeProductGallery()
  document.body.replaceWith(document.adoptNode(doc.body))
}

async function swapPage(url, { push = true } = {}) {
  try {
    const response = await fetch(url, {
      credentials: 'same-origin',
      cache: 'no-store',
      headers: { Accept: 'text/html' },
    })
    const type = response.headers.get('content-type') || ''
    const text = await response.text()
    const trimmed = text.trimStart()

    if (!response.ok || !type.includes('text/html') || trimmed.startsWith('{') || trimmed.startsWith('[')) {
      return false
    }

    const doc = new DOMParser().parseFromString(text, 'text/html')

    if (!(doc.body instanceof HTMLBodyElement) || doc.body.childElementCount < 1) {
      return false
    }

    takeDocument(doc)
    const next = new URL(response.url || url, location.href)
    const nextUrl = next.pathname + next.search + next.hash
    const currentUrl = location.pathname + location.search + location.hash

    if (push && next.origin === location.origin && nextUrl !== currentUrl) {
      history.pushState({ plainSwap: 1 }, '', nextUrl)
    }

    bootPage()
    return true
  } catch (error) {
    console.log(error)
    return false
  }
}

function priceText(value) {
  if (typeof value !== 'string' && typeof value !== 'number') {
    return null
  }

  return String(value)
}

function applyCurrencyData(data) {
  const currency = data.currency && typeof data.currency === 'object' ? data.currency : null

  if (!currency || typeof currency.code !== 'string' || currency.code === '') {
    return false
  }

  const symbol = typeof currency.symbol_left === 'string' && currency.symbol_left !== ''
    ? currency.symbol_left
    : (typeof currency.symbol_right === 'string' ? currency.symbol_right : '')

  document.querySelectorAll('[data-ocn-currency-symbol]').forEach((node) => {
    node.textContent = symbol
  })

  const products = new Map()

  if (Array.isArray(data.products)) {
    data.products.forEach((product) => {
      if (product && product.product_id != null) {
        products.set(String(product.product_id), product)
      }
    })
  }

  if (data.product && typeof data.product === 'object' && data.product.product_id != null) {
    const id = String(data.product.product_id)
    products.set(id, { ...products.get(id), ...data.product })
  }

  document.querySelectorAll('[data-ocn-product][data-ocn-kind]').forEach((node) => {
    const product = products.get(node.getAttribute('data-ocn-product') || '')

    if (!product) {
      return
    }

    const text = priceText(product[node.getAttribute('data-ocn-kind') || ''])

    if (text === null) {
      return
    }

    node.textContent = text
  })

  if (data.product && Array.isArray(data.product.discounts)) {
    document.querySelectorAll('[data-ocn-discount]').forEach((node) => {
      if (String(data.product.product_id) !== (node.getAttribute('data-ocn-product') || '')) {
        return
      }

      const row = data.product.discounts.find((item) => String(item.quantity) === (node.getAttribute('data-ocn-discount') || ''))
      const text = row ? priceText(row.price) : null

      if (text === null) {
        return
      }

      node.textContent = text
    })
  }

  if (data.product && Array.isArray(data.product.options)) {
    const options = new Map(data.product.options.map((item) => [String(item.product_option_value_id), item]))

    document.querySelectorAll('[data-ocn-option]').forEach((node) => {
      const item = options.get(node.getAttribute('data-ocn-option') || '')
      const text = item ? priceText(item.price) : null

      if (text === null) {
        return
      }

      const prefix = item && typeof item.price_prefix === 'string' ? item.price_prefix : ''
      const price = `${prefix}${text}`

      if (node instanceof HTMLOptionElement) {
        const name = node.getAttribute('data-ocn-name') || ''
        node.textContent = price ? `${name} (${price})` : name
        return
      }

      node.textContent = `(${price})`
    })
  }

  const cart = data.cart && typeof data.cart === 'object' ? data.cart : null

  if (cart) {
    if (typeof cart.text_items === 'string') {
      document.querySelectorAll('[data-ocn-cart="items"]').forEach((node) => {
        node.textContent = cart.text_items
      })
    }

    const lines = new Map()

    if (Array.isArray(cart.products)) {
      cart.products.forEach((item) => {
        if (item && item.cart_id != null) {
          lines.set(String(item.cart_id), item)
        }
      })
    }

    document.querySelectorAll('[data-ocn-cart-id]').forEach((node) => {
      const item = lines.get(node.getAttribute('data-ocn-cart-id') || '')
      const text = item ? priceText(item[node.getAttribute('data-ocn-kind') || 'total']) : null

      if (text === null) {
        return
      }

      node.textContent = text
    })

    const totals = new Map()

    if (Array.isArray(cart.totals)) {
      cart.totals.forEach((item) => {
        if (item && item.code) {
          totals.set(String(item.code), item)
        }
      })
    }

    document.querySelectorAll('[data-ocn-total]').forEach((node) => {
      const item = totals.get(node.getAttribute('data-ocn-total') || '')
      const text = item ? priceText(item.text) : null

      if (text === null) {
        return
      }

      node.textContent = text
    })
  }

  return document.querySelector('[data-ocn-currency-symbol]') instanceof HTMLElement
}

async function patchCurrencyPage(url) {
  try {
    const response = await fetch(browserUrl(url), {
      credentials: 'same-origin',
      cache: 'no-store',
      headers: {
        Accept: 'application/json',
        'X-OCN-Data': '1',
      },
    })
    const type = response.headers.get('content-type') || ''

    if (!response.ok || !type.includes('application/json')) {
      return false
    }

    const data = await response.json()

    if (!data || typeof data !== 'object' || Array.isArray(data)) {
      return false
    }

    return applyCurrencyData(data)
  } catch (error) {
    console.log(error)
    return false
  }
}

function saveSwitcher(form, button, { swap = false, prices = false } = {}) {
  const code = button instanceof HTMLElement ? button.getAttribute('data-code') || '' : ''
  const body = new URLSearchParams(new FormData(form))

  if (code) {
    body.set('code', code)
  }

  const redirect = body.get('redirect')

  if (redirect) {
    body.set('redirect', postedRedirect(redirect))
  }

  const action = form.getAttribute('action') || form.action
  setLoading(button, true)

  return request(action, { method: 'POST', body }).then(async (result) => {
    const json = result.json
    const redirect = json && typeof json.redirect === 'string' ? json.redirect : ''

    if (!redirect) {
      if (json && typeof json.error === 'string') {
        showAlert('danger', json.error)
      }

      return
    }

    const next = browserUrl(redirect)

    if (prices) {
      await patchCurrencyPage(next)
      return
    }

    if (!swap) {
      location.assign(next)
      return
    }

    const swapped = await swapPage(next)

    if (!swapped) {
      location.assign(next)
    }
  }).finally(() => {
    setLoading(button, false)
  })
}

let currencyBusy = false

function currencyChoice(target) {
  const node = target instanceof Element ? target : target instanceof Node ? target.parentElement : null

  if (!(node instanceof Element)) {
    return null
  }

  const choice = node.closest('#form-currency [data-code]')

  return choice instanceof HTMLElement ? choice : null
}

function currencyWaitLabel() {
  const lang = `${document.documentElement.lang || ''} ${languageCode()}`.toLowerCase()

  if (lang.includes('ru')) {
    return 'Меняем валюту…'
  }

  return 'Changing currency…'
}

function closeCurrencyMenu(form) {
  const toggle = form.querySelector('[data-bs-toggle="dropdown"]')

  if (!(toggle instanceof HTMLElement)) {
    return
  }

  const Dropdown = window.bootstrap && window.bootstrap.Dropdown

  if (typeof Dropdown === 'function') {
    try {
      Dropdown.getOrCreateInstance(toggle).hide()
    } catch (error) {
      console.log(error)
    }
  }

  toggle.classList.remove('show')
  toggle.setAttribute('aria-expanded', 'false')
  const menu = form.querySelector('.dropdown-menu')

  if (menu instanceof HTMLElement) {
    menu.classList.remove('show')
  }
}

function lockCurrencyForm(form, on) {
  if (on) {
    form.setAttribute('aria-busy', 'true')
  } else {
    form.removeAttribute('aria-busy')
  }

  form.querySelectorAll('[data-code], [data-ocn-currency]').forEach((node) => {
    if (!(node instanceof HTMLButtonElement)) {
      return
    }

    if (on) {
      node.setAttribute('aria-disabled', 'true')
      node.style.pointerEvents = 'none'

      if (node.dataset.ocnCurrencyDisabled == null) {
        node.dataset.ocnCurrencyDisabled = node.disabled ? '1' : '0'
      }

      node.disabled = true
      return
    }

    node.style.pointerEvents = ''
    node.removeAttribute('aria-disabled')

    if (node.dataset.ocnCurrencyDisabled != null) {
      node.disabled = node.dataset.ocnCurrencyDisabled === '1'
      delete node.dataset.ocnCurrencyDisabled
    }
  })
}

function holdPage(on) {
  if (on) {
    document.documentElement.setAttribute('aria-busy', 'true')
  } else {
    document.documentElement.removeAttribute('aria-busy')
  }

  ;[...document.body.children].forEach((node) => {
    if (!(node instanceof HTMLElement) || node.id === 'ocn-currency-veil') {
      return
    }

    if (on) {
      if (node.dataset.ocnHeld == null) {
        node.dataset.ocnHeld = node.inert ? '1' : '0'
      }

      node.inert = true
      return
    }

    if (node.dataset.ocnHeld == null) {
      return
    }

    node.inert = node.dataset.ocnHeld === '1'
    delete node.dataset.ocnHeld
  })
}

function showCurrencyVeil() {
  if (document.getElementById('ocn-currency-veil')) {
    holdPage(true)
    document.documentElement.classList.add('ocn-currency-busy')
    return
  }

  const label = currencyWaitLabel()
  const veil = document.createElement('div')
  veil.id = 'ocn-currency-veil'
  veil.className = 'ocn-currency-veil'
  veil.setAttribute('role', 'status')
  veil.setAttribute('aria-live', 'polite')
  veil.setAttribute('aria-busy', 'true')
  veil.innerHTML = `<p class="ocn-currency-veil__note"><i class="fa-solid fa-circle-notch fa-spin" aria-hidden="true"></i><span>${esc(label)}</span></p>`
  const stop = (event) => {
    event.preventDefault()
    event.stopPropagation()
  }
  veil.addEventListener('click', stop, true)
  veil.addEventListener('pointerdown', stop, true)
  document.body.append(veil)
  holdPage(true)
  document.documentElement.classList.add('ocn-currency-busy')
}

function hideCurrencyVeil() {
  document.getElementById('ocn-currency-veil')?.remove()
  holdPage(false)
  document.documentElement.classList.remove('ocn-currency-busy')
}

function beginCurrencySwitch(form) {
  if (currencyBusy || !(form instanceof HTMLFormElement)) {
    return false
  }

  currencyBusy = true
  closeCurrencyMenu(form)
  lockCurrencyForm(form, true)
  showCurrencyVeil()
  return true
}

function endCurrencySwitch(form) {
  currencyBusy = false

  if (form instanceof HTMLFormElement && form.isConnected) {
    lockCurrencyForm(form, false)
  }

  hideCurrencyVeil()
}

function runCurrencySwitch(form, button) {
  return Promise.resolve()
    .then(() => saveSwitcher(form, button, { prices: true }))
    .finally(() => {
      endCurrencySwitch(form)
    })
}

document.addEventListener('keydown', (event) => {
  if (!currencyBusy) {
    return
  }

  if (event.key === 'Tab' || event.key === 'Enter' || event.key === ' ' || event.key === 'Escape') {
    event.preventDefault()
    event.stopPropagation()
  }
}, true)

document.addEventListener('click', (event) => {
  const choice = currencyChoice(event.target)

  if (!choice) {
    return
  }

  event.preventDefault()
  event.stopPropagation()
  const form = choice.closest('form')

  if (!(form instanceof HTMLFormElement) || !beginCurrencySwitch(form)) {
    return
  }

  chain(() => runCurrencySwitch(form, choice))
}, true)

document.addEventListener('submit', (event) => {
  const form = event.target

  if (!(form instanceof HTMLFormElement) || form.id !== 'form-currency') {
    return
  }

  event.preventDefault()
  event.stopPropagation()

  if (!beginCurrencySwitch(form)) {
    return
  }

  const button = event.submitter instanceof HTMLElement ? event.submitter : currencyChoice(event.submitter)
  chain(() => runCurrencySwitch(form, button))
}, true)

document.addEventListener('submit', (event) => {
  const form = event.target

  if (!(form instanceof HTMLFormElement)) {
    return
  }

  if (form.id === 'form-language') {
    event.preventDefault()
    const button = event.submitter instanceof HTMLElement ? event.submitter : null
    chain(() => saveSwitcher(form, button))
    return
  }

  if (!shouldAjax(form, event.submitter)) {
    return
  }

  event.preventDefault()
  const button = event.submitter instanceof HTMLElement ? event.submitter : null
  const action = actionUrl(form, event.submitter).replaceAll('&amp;', '&')
  const body = new URLSearchParams(new FormData(form))
  chain(() => request(action, { method: 'POST', body, button }).then((result) => applyForm(form, result.json, action)))
})

document.addEventListener('click', (event) => {
  const themeButton = event.target.closest('[data-theme-value]')

  if (themeButton) {
    event.preventDefault()
    applyTheme(themeButton.getAttribute('data-theme-value') || 'light')
    return
  }

  const languageButton = event.target instanceof Element ? event.target.closest('#form-language [data-code]') : null

  if (languageButton instanceof HTMLElement) {
    event.preventDefault()
    const form = languageButton.closest('form')

    if (form instanceof HTMLFormElement) {
      chain(() => saveSwitcher(form, languageButton))
    }

    return
  }

  const shippingChoose = event.target.closest('#button-shipping-methods')

  if (shippingChoose) {
    event.preventDefault()
    chain(() => request(route('checkout/shipping_method.quote'), { button: shippingChoose }).then((result) => {
      const json = result.json || {}
      const input = document.getElementById('input-shipping-method')
      const error = document.getElementById('error-shipping-method')
      input?.classList.remove('is-invalid')
      error?.classList.remove('d-block')

      if (typeof json.error === 'string') {
        input?.classList.add('is-invalid')

        if (error) {
          error.innerHTML = json.error
          error.classList.add('d-block')
        }
      }

      if (json.shipping_methods) {
        methodModal({
          id: 'modal-shipping',
          formId: 'form-shipping-method',
          action: route('checkout/shipping_method.save'),
          title: shippingChoose.dataset.title,
          text: shippingChoose.dataset.text,
          name: 'shipping_method',
          groups: json.shipping_methods,
          groupKey: 'quote',
          buttonText: shippingChoose.dataset.continue,
          current: document.getElementById('input-shipping-code')?.value || '',
        })
      }
    }))
    return
  }

  const paymentChoose = event.target.closest('#button-payment-methods')

  if (paymentChoose) {
    event.preventDefault()
    chain(() => request(route('checkout/payment_method.getMethods'), { button: paymentChoose }).then((result) => {
      const json = result.json || {}
      const input = document.getElementById('input-payment-method')
      const error = document.getElementById('error-payment-method')
      input?.classList.remove('is-invalid')
      error?.classList.remove('d-block')

      if (typeof json.error === 'string') {
        input?.classList.add('is-invalid')

        if (error) {
          error.innerHTML = json.error
          error.classList.add('d-block')
        }
      }

      if (json.payment_methods) {
        methodModal({
          id: 'modal-payment',
          formId: 'form-payment-method',
          action: route('checkout/payment_method.save'),
          title: paymentChoose.dataset.title,
          text: paymentChoose.dataset.text,
          name: 'payment_method',
          groups: json.payment_methods,
          groupKey: 'option',
          buttonText: paymentChoose.dataset.continue,
          current: document.getElementById('input-payment-code')?.value || '',
        })
      }
    }))
    return
  }

  const confirmButton = event.target.closest('[data-confirm]')

  if (confirmButton) {
    event.preventDefault()
    chain(() => request(route(confirmButton.dataset.confirm), { button: confirmButton }).then((result) => {
      const json = result.json

      if (!json) {
        return
      }

      if (typeof json.error === 'string') {
        showAlert('danger', json.error)
      }

      if (json.redirect) {
        location.href = json.redirect
      }
    }))
    return
  }

  const filterButton = event.target.closest('#button-filter')

  if (filterButton) {
    const ids = [...document.querySelectorAll('input[name="filter[]"]:checked')].map((node) => node.value)
    location.href = (filterButton.dataset.filterAction || '') + '&filter=' + ids.join(',')
    return
  }

  const send = event.target.closest('#button-send')

  if (send) {
    event.preventDefault()
    chain(() => request(route('account/authorize.send'), { button: send }).then((result) => {
      const json = result.json || {}

      if (json.redirect) {
        location.href = json.redirect
      }

      if (typeof json.error === 'string') {
        showAlert('danger', json.error)
      }

      if (json.success) {
        showAlert('success', json.success)
      }
    }))
    return
  }

  const reset = event.target.closest('#button-reset')

  if (reset) {
    event.preventDefault()
    chain(() => request(route('account/authorize.confirm'), { button: reset }).then((result) => {
      const json = result.json || {}

      if (json.redirect) {
        location.href = json.redirect
      }

      if (typeof json.error === 'string') {
        showAlert('danger', json.error)
      }

      if (json.success) {
        showAlert('success', json.success)
      }
    }))
    return
  }

  const cancel = event.target.closest('#button-cancel')

  if (cancel && cancel.dataset.url) {
    event.preventDefault()
    chain(() => request(cancel.dataset.url, { button: cancel }).then(async (result) => {
      const json = result.json || {}

      if (typeof json.error === 'string') {
        showAlert('danger', json.error)
      }

      if (json.success) {
        showAlert('success', json.success)

        if (cancel.dataset.history) {
          await fill('#history', cancel.dataset.history)
        }
      }
    }))
    return
  }

  const blogSearch = event.target.closest('#button-search')

  if (blogSearch && !blogSearch.closest('form') && document.getElementById('input-topic')) {
    const search = document.getElementById('input-search')
    const topic = document.getElementById('input-topic')
    const url = new URL(route('cms/blog'), document.baseURI)

    if (search && search.value) {
      url.searchParams.set('search', search.value)
    }

    if (topic && topic.value && topic.value !== '0') {
      url.searchParams.set('topic_id', topic.value)
    }

    location.href = url.pathname + url.search
    return
  }

  const commentButton = event.target.closest('[data-oc-toggle="comment"]')

  if (commentButton) {
    event.preventDefault()
    const form = document.getElementById('form-comment')

    if (form) {
      form.action = commentButton.value
      form.dataset.ocTarget = commentButton.getAttribute('data-oc-target') || ''
      form.dataset.ocTrigger = commentButton.getAttribute('data-oc-trigger') || ''
    }

    showModal(document.getElementById('modal-comment'))
    return
  }

  const nextButton = event.target.closest('[data-oc-toggle="next"], [data-oc-toggle="refresh"]')

  if (nextButton) {
    event.preventDefault()
    const parent = nextButton.parentElement
    chain(() => request(nextButton.value, { button: nextButton }).then((result) => {
      if (nextButton.dataset.ocToggle === 'refresh') {
        const target = document.querySelector(nextButton.dataset.ocTarget || '')

        if (target) {
          target.remove()
        }
      }

      if (parent) {
        parent.insertAdjacentHTML('beforebegin', result.text)
        parent.remove()
      }
    }))
    return
  }

  const rateButton = event.target.closest('[data-oc-toggle="rate"]')

  if (rateButton) {
    event.preventDefault()
    chain(() => request(rateButton.value, { button: rateButton }).then((result) => {
      const json = result.json || {}

      if (typeof json.error === 'string') {
        showAlert('danger', json.error)
      }

      if (json.success) {
        showAlert('success', json.success)
      }
    }))
    return
  }

  const pageLink = event.target.closest('#review .pagination a, #comment .pagination a, #history .pagination a, #order .pagination a')

  if (pageLink) {
    event.preventDefault()
    const box = pageLink.closest('#review, #comment, #history, #order')
    fill(box, pageLink.href)
    return
  }

  const sort = event.target.closest('#input-sort')

  if (sort && sort.closest('#comment, #cms-blog')) {
    return
  }

  const removeLink = event.target.closest('#shopping-cart a.btn-danger, #wishlist a.btn-danger, #address a.btn-danger, #product-compare a.btn-danger')

  if (removeLink) {
    event.preventDefault()
    chain(() => request(removeLink.href, { button: removeLink }).then(async (result) => {
      const json = result.json || {}

      if (json.redirect) {
        location.href = json.redirect
        return
      }

      if (typeof json.error === 'string') {
        showAlert('danger', json.error)
      }

      if (json.success) {
        showAlert('success', json.success)
        const token = new URLSearchParams(location.search).get('customer_token') || ''

        if (removeLink.closest('#shopping-cart')) {
          await refreshCart()
        } else if (removeLink.closest('#wishlist')) {
          await fill('#wishlist', route('account/wishlist.list', { customer_token: token }))
        } else if (removeLink.closest('#address')) {
          await fill('#address', route('account/address.list', { customer_token: token }))
        } else {
          location.reload()
        }
      }
    }))
    return
  }

  const cookieLink = event.target.closest('#cookie a')

  if (cookieLink && /cookie\.confirm/.test(cookieLink.href)) {
    event.preventDefault()
    chain(() => request(cookieLink.href).then((result) => {
      if (result.json && result.json.success) {
        document.getElementById('cookie')?.remove()
      }
    }))
    return
  }

  const modalLink = event.target.closest('.modal-link')

  if (modalLink) {
    event.preventDefault()
    document.getElementById('modal-information')?.remove()
    chain(() => request(modalLink.href).then((result) => {
      document.body.insertAdjacentHTML('beforeend', result.text)
      showModal(document.getElementById('modal-information'))
    }))
  }
})

document.addEventListener('change', (event) => {
  const target = event.target

  if (!(target instanceof HTMLElement)) {
    return
  }

  if (target instanceof HTMLSelectElement && (target.id === 'input-country' || target.id.endsWith('-country') || /_country_id$/.test(target.name))) {
    loadZones(target)
  }

  if (target.name === 'shipping_existing' || target.name === 'payment_existing') {
    const kind = target.name.startsWith('shipping') ? 'shipping' : 'payment'
    const existing = document.getElementById(kind + '-existing')
    const fresh = document.getElementById(kind + '-new')
    const on = target.value === '1'

    if (existing) {
      existing.style.display = on ? '' : 'none'
    }

    if (fresh) {
      fresh.style.display = on ? 'none' : ''
    }
  }

  if (target.id === 'input-shipping-address' || target.id === 'input-payment-address') {
    const kind = target.id.includes('shipping') ? 'shipping' : 'payment'
    target.classList.remove('is-invalid')
    document.getElementById('error-' + kind + '-address')?.classList.remove('d-block')
    chain(() => request(route('checkout/' + kind + '_address.address', { address_id: target.value })).then(async (result) => {
      const json = result.json || {}

      if (typeof json.error === 'string') {
        target.classList.add('is-invalid')
        const error = document.getElementById('error-' + kind + '-address')

        if (error) {
          error.innerHTML = json.error
          error.classList.add('d-block')
        }
      }

      if (json.success) {
        showAlert('success', json.success)
        clearCheckoutMethods(true)
        await reloadConfirm()
      }
    }))
  }

  if (target.name === 'action' && document.getElementById('collapse-remove')) {
    const node = document.getElementById('collapse-remove')
    const show = target.value === 'remove' && target.checked

    if (window.bootstrap && bootstrap.Collapse) {
      bootstrap.Collapse.getOrCreateInstance(node, { toggle: false })[show ? 'show' : 'hide']()
    } else {
      node.classList.toggle('show', show)
    }
  }

  if (target.id === 'input-address-match') {
    const box = document.getElementById('shipping-address')

    if (box) {
      box.hidden = target.checked
    }
  }

  if (target.id === 'input-checkout-agree') {
    const button = document.getElementById('button-confirm')
    chain(() => request(route('checkout/payment_method.agree'), {
      method: 'POST',
      body: new URLSearchParams(target.checked ? { agree: '1' } : {}),
      button,
    }).then(() => reloadConfirm()))
  }

  const commentSort = target.id === 'input-sort' && target.closest('#comment, #cms-blog, #comment-container')

  if (commentSort) {
    fill('#comment', target.value)
  }
})

document.addEventListener('keydown', (event) => {
  const field = event.target

  if (!(field instanceof HTMLTextAreaElement) || field.id !== 'input-comment' || !field.closest('#checkout-payment-method')) {
    return
  }

  const button = document.getElementById('button-confirm')

  if (button) {
    button.disabled = true
  }

  window.clearTimeout(field.plainTimer)
  field.plainTimer = window.setTimeout(() => {
    chain(() => request(route('checkout/payment_method.comment'), {
      method: 'POST',
      body: new URLSearchParams({ comment: field.value }),
    }).then((result) => {
      const json = result.json || {}
      document.querySelectorAll('#alert .alert-dismissible').forEach((node) => node.remove())

      if (typeof json.error === 'string') {
        showAlert('danger', json.error)
      }

      if (json.success) {
        showAlert('success', json.success)
      }

      if (button) {
        button.disabled = false
      }
    }))
  }, 1000)
})

document.addEventListener('click', (event) => {
  const upload = event.target.closest('[data-oc-toggle="upload"]')

  if (upload) {
    event.preventDefault()
    bindUpload(upload)
  }
})

const productPhotoFallback = { width: 800, height: 800 }
let productLightbox = null

function closeProductGallery() {
  try {
    if (globalThis.pswp && typeof globalThis.pswp.destroy === 'function') {
      globalThis.pswp.destroy()
    }
  } catch (error) {
    console.log(error)
  }

  try {
    if (productLightbox && typeof productLightbox.destroy === 'function') {
      productLightbox.destroy()
    }
  } catch (error) {
    console.log(error)
  }

  productLightbox = null
}

function sizeFromPopupUrl(url) {
  let path = url

  try {
    path = new URL(url, window.location.href).pathname
  } catch {
    path = url
  }

  const match = path.match(/-(\d+)x(\d+)\.[a-z0-9]+$/i)

  if (!match) {
    return null
  }

  const width = Number(match[1])
  const height = Number(match[2])

  if (width < 1 || height < 1) {
    return null
  }

  return { width, height }
}

function setProductPhotoSize(link, size) {
  link.dataset.pswpWidth = String(size.width)
  link.dataset.pswpHeight = String(size.height)
}

function productPhotoSize(link) {
  const width = Number(link?.dataset.pswpWidth || 0)
  const height = Number(link?.dataset.pswpHeight || 0)

  if (width > 0 && height > 0) {
    return { width, height }
  }

  return sizeFromPopupUrl(link instanceof HTMLAnchorElement ? link.href : '') || productPhotoFallback
}

function writeSlideSize(content, size) {
  if (!content || !size || size.width < 1 || size.height < 1) {
    return
  }

  if (content.width === size.width && content.height === size.height) {
    return
  }

  content.width = size.width
  content.height = size.height

  if (content.data) {
    content.data.width = size.width
    content.data.height = size.height
    content.data.w = size.width
    content.data.h = size.height
  }

  const slide = content.slide

  if (!slide || typeof slide.calculateSize !== 'function') {
    return
  }

  slide.width = size.width
  slide.height = size.height
  slide.calculateSize()

  if (typeof slide.updateContentSize === 'function') {
    slide.updateContentSize(true)
  }

  if (slide.isActive && typeof slide.zoomAndPanToInitial === 'function' && typeof slide.applyCurrentZoomPan === 'function') {
    slide.zoomAndPanToInitial()
    slide.applyCurrentZoomPan()
  }
}

function measureProductPhoto(link) {
  const guessed = sizeFromPopupUrl(link.href)

  if (guessed) {
    setProductPhotoSize(link, guessed)
  }

  const img = new Image()

  img.onload = () => {
    if (img.naturalWidth < 1 || img.naturalHeight < 1) {
      return
    }

    const size = { width: img.naturalWidth, height: img.naturalHeight }
    setProductPhotoSize(link, size)
    const current = globalThis.pswp?.currSlide?.content

    if (current && current.data && current.data.src === link.href) {
      writeSlideSize(current, size)
    }
  }

  img.src = link.href
}

function initProductGallery() {
  closeProductGallery()
  const gallery = document.querySelector('.product-gallery')
  const Lightbox = globalThis.PhotoSwipeLightbox
  const PhotoSwipe = globalThis.PhotoSwipe

  if (!(gallery instanceof HTMLElement) || typeof Lightbox !== 'function' || typeof PhotoSwipe !== 'function') {
    return
  }

  gallery.querySelectorAll('a[href]').forEach((link) => {
    if (link instanceof HTMLAnchorElement) {
      measureProductPhoto(link)
    }
  })

  const lightbox = new Lightbox({
    gallery,
    children: 'a[href]',
    pswpModule: PhotoSwipe,
    wheelToZoom: true,
  })

  lightbox.addFilter('domItemData', (itemData, element) => {
    const link = element instanceof HTMLAnchorElement ? element : element?.querySelector?.('a[href]')
    const size = productPhotoSize(link)
    itemData.width = size.width
    itemData.height = size.height
    itemData.w = size.width
    itemData.h = size.height
    return itemData
  })

  lightbox.on('loadComplete', (event) => {
    const content = event?.content
    const img = content?.element

    if (!(img instanceof HTMLImageElement) || img.naturalWidth < 1 || img.naturalHeight < 1) {
      return
    }

    writeSlideSize(content, { width: img.naturalWidth, height: img.naturalHeight })
  })

  lightbox.init()
  productLightbox = lightbox
}

function bootPage() {
  start()
  initProductGallery()
}

window.addEventListener('popstate', () => {
  chain(async () => {
    const ok = await swapPage(location.href, { push: false })

    if (!ok) {
      location.reload()
    }
  })
})

if (document.readyState === 'loading') {
  document.addEventListener('DOMContentLoaded', bootPage)
} else {
  bootPage()
}
