import { initCheckoutProgress, updateCheckoutProgress } from './checkout-progress.js'
import { initDesk } from './desk.js'
import { initBasket } from './basket.js'
import './bootstrap.js'
import { initItemOptions } from './item-options.js'
import { initItemDetails } from './item-details.js'
import { initItemGallery } from './item-gallery.js'
import { initListingView, rememberListingProduct, restoreListingProduct } from './listing-view.js'
import { initAdvancedFilters, legacyFilters } from './advanced-filters.js'
import { beginLoading, isLoading } from './loading.js'
import { initFilters, closeFilters, syncFilters } from './filters.js'
import { initLoadMore, disposeLoadMore, loadMoreUntil } from './load-more.js'
import { notifyStore, clearNotices } from './notifications.js'
import { initForms, disposeForms, formFocusTarget, uploadFeedback } from './forms.js'
import { initNavigation } from './navigation.js'
import { initProductBundle } from './product-bundle.js'
import { initCompare } from './compare.js'
import { initCompareGallery } from './compare-gallery.js'
import { syncLists, toggleProduct, removedText } from './lists.js'
import { initStickyBuy } from './sticky-buy.js'
import { initProductSections } from './product-sections.js'
import { initProductReviews, openProductReview } from './product-reviews.js'
import { initQuickView, closeQuickView } from './quick-view.js'
import { initProductQuote, refreshProductQuote } from './product-quote.js'
import { initCartProduct, syncCartProduct } from './cart-product.js'
import { initAccountTools } from './account130.js'
import { initCartDrawer, updateCartDrawer, drawerPending } from './cart-drawer.js'
import { transferPageState, updatePrices } from './storefront.js'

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

function chain(task, button, block) {
  if (isLoading(button)) return
  // Lock before enqueueing, through subsequent fragment refreshes.
  const finish = button || block ? beginLoading(button, block || button.closest(
    '.ocn-product-card, [data-compare-product], tr, form, .card, .dialog-body, .ocn-checkout-picker, #checkout-payment'
  ) || button.form) : null
  jobs.push(async () => {
    try {
      return await task()
    } finally {
      finish?.()
    }
  })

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

function closeLabel() {
  return document.documentElement.lang.startsWith('ru') ? 'Закрыть' : 'Close'
}

function showAlert(kind, message) {
  const dialog = kind === 'success' ? null : document.querySelector('dialog.dialog[open] .dialog-body, #ocn-quick[open] .ocn-item-panel')
  if (!message) return
  if (!dialog) return notifyStore(kind, browserUrl(message), closeLabel())
  dialog.querySelector(':scope > .alert')?.remove()
  dialog.insertAdjacentHTML('afterbegin', `<div class="alert theme-danger" role="alert"><div>${message}</div><button type="button" class="btn-close ms-auto" data-bs-dismiss="alert" aria-label="${closeLabel()}"></button></div>`)
}

function clearInvalid(form) {
  if (!(form instanceof HTMLElement)) {
    return
  }

  form.querySelectorAll('.is-invalid').forEach((node) => {
    node.classList.remove('is-invalid')
    node.removeAttribute('aria-invalid')
  })
  form.querySelectorAll('.invalid-feedback').forEach((node) => node.classList.remove('d-block'))
}

function markInvalid(prefix, key, message) {
  const name = String(key).replaceAll('_', '-')
  const input = document.getElementById('input-' + prefix + name)
  const error = document.getElementById('error-' + prefix + name)

  if (input) {
    input.classList.add('is-invalid')
    input.setAttribute('aria-invalid', 'true')
    input.querySelectorAll('.form-control, .check, .switch, .radio, .form-label').forEach((node) => node.classList.add('is-invalid'))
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

async function request(url, { method = 'GET', body, button, block, silent } = {}) {
  const finish = silent || isLoading(button) ? null : beginLoading(button, block)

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

    return { json: null, text, ok: response.ok }
  } catch (error) {
    console.log(error)
    return { json: null, text: '' }
  } finally {
    finish?.()
  }
}

const totalsFragments = {
  cart: '#cart-offcanvas',
  'shopping-cart': '#output-cart, h1 + p + .text-end, h1 + p + .ocn-basket + .text-end',
  'checkout-confirm': '#checkout-payment',
}

function totalsPending() {
  return drawerPending() || !!document.querySelector('[data-ocn-totals-pending]')
}

const checkoutMethodForms = ['form-shipping-method', 'form-payment-method']
let checkoutMethodRequests = 0
let checkoutRevision = 0
let confirmingOrder = false

function checkoutBlocked() {
  return totalsPending() || confirmingOrder || checkoutMethodRequests > 0 ||
    !!document.querySelector('.ocn-checkout-layout[data-checkout-dirty], .ocn-methods, dialog[open] #form-shipping-method, dialog[open] #form-payment-method')
}

function checkoutRequest(task, button) {
  if (isLoading(button)) return
  checkoutMethodRequests++
  syncPaymentLock()
  chain(async () => {
    try {
      await task()
    } finally {
      checkoutMethodRequests--
      syncPaymentLock()
    }
  }, button)
}

function checkoutMessage(ru, en) {
  showAlert('danger', document.documentElement.lang.startsWith('ru') ? ru : en)
}

function syncPaymentLock() {
  updateCheckoutProgress()
  const payment = document.getElementById('checkout-payment')
  if (!payment) return
  const pending = checkoutBlocked() || !!document.querySelector('#checkout-payment-method[inert]')
  payment.inert = pending
  const button = payment.querySelector('#button-confirm')
  if (pending && button && !button.disabled) {
    button.dataset.totalsLock = ''
    button.disabled = true
  } else if (!pending && button?.hasAttribute('data-totals-lock')) {
    delete button.dataset.totalsLock
    button.disabled = false
    if (commentPending) lockCommentConfirmation()
  }
}

function fragmentError(node, url) {
  const ru = document.documentElement.lang.startsWith('ru')
  const message = node.id === 'checkout-confirm'
    ? (ru ? 'Не удалось обновить сумму заказа.' : 'Could not refresh the order total.')
    : (ru ? 'Не удалось обновить корзину.' : 'Could not refresh the cart.')
  const notice = document.createElement('div')
  notice.className = 'alert theme-danger d-flex flex-wrap align-items-center gap-2 mb-3'
  notice.dataset.ocnRetry = node.id
  notice.setAttribute('role', 'alert')
  notice.textContent = message
  const retry = document.createElement('button')
  retry.type = 'button'
  retry.className = 'btn btn-outline theme-danger ms-auto'
  const icon = document.createElement('i')
  icon.className = 'fa-solid fa-rotate-right'
  icon.setAttribute('aria-hidden', 'true')
  retry.append(icon, ru ? ' Повторить' : ' Retry')
  retry.addEventListener('click', () => {
    retry.disabled = true
    // Only repeat the read. The original POST may already have succeeded.
    chain(() => node.isConnected && notice.isConnected && fill(node, url), retry, node)
  })
  notice.append(retry)
  clearNotices()
  if (node.id === 'cart') {
    const drawer = node.querySelector('dialog[open]')
    if (drawer) drawer.querySelector('.drawer-body').prepend(notice)
    else document.querySelector('main').prepend(notice)
  } else {
    node.before(notice)
  }
  const rect = notice.getBoundingClientRect()
  if (!rect.height || rect.bottom < 0 || rect.top > window.innerHeight) showAlert('danger', message)
}

async function fill(selector, url) {
  const node = typeof selector === 'string' ? document.querySelector(selector) : selector

  if (!node || !url) {
    return
  }

  const expected = totalsFragments[node.id]
  if (expected) {
    node.dataset.ocnTotalsPending = ''
    syncPaymentLock()
  }
  const result = await request(url, { block: node })
  if (!node.isConnected) return
  if (expected) {
    document.querySelectorAll('[data-ocn-retry="' + node.id + '"]').forEach(item => item.remove())
    const template = document.createElement('template')
    template.innerHTML = result.ok ? result.text : ''
    if (!template.content.querySelector(expected) || template.content.querySelector('main, #container')) {
      fragmentError(node, url)
      return
    }
    delete node.dataset.ocnTotalsPending
  }
  const itemsOpen = node.querySelector('[data-checkout-items]')?.open
  disposeComponents(node)
  if (node.id !== 'cart' || !updateCartDrawer(node, result.text)) node.innerHTML = result.text
  const items = node.querySelector('[data-checkout-items]')
  if (typeof itemsOpen === 'boolean' && items) items.open = itemsOpen
  initComponents(node)
  if (node.id === 'checkout-confirm') syncCheckoutShipping(node)
  if (expected) syncPaymentLock()
}

// The last shippable item can disappear while the customer is filling out checkout.
function syncCheckoutShipping(summary) {
  const layout = summary.closest('.ocn-checkout-layout')
  if (!layout || !summary.querySelector('[data-ocn-shipping-required="0"]')) return
  for (const section of layout.querySelectorAll('#checkout-shipping-method, #checkout-shipping-address, #form-register #shipping-address, [data-ocn-address-match]')) {
    disposeComponents(section)
    section.remove()
  }
  const customer = layout.querySelector('.ocn-checkout-customer')
  if (customer && !customer.childElementCount) customer.remove()
}

// A cart refresh replaces every row, including other rows still being edited.
const cartEdits = new Map()

function cancelCartEdit(key) {
  clearTimeout(cartEdits.get(key)?.timer)
  cartEdits.delete(key)
}

function cartRow(key) {
  return document.getElementById('cart-name-' + key)?.closest('tr').querySelector('form')
}

function cartRedirect(url) {
  const target = new URL(redirectUrl(url), location.href)
  if (document.getElementById('shopping-cart') && target.origin === location.origin &&
      (target.searchParams.get('route') === 'checkout/cart' || target.pathname + target.search === location.pathname + location.search)) {
    return refreshCart()
  }
  location.href = target.href
}

document.addEventListener('input', (event) => {
  if (event.target.matches('#output-cart input[name="quantity"]')) {
    cancelCartEdit(event.target.form.elements.namedItem('key').value)
  }
})

async function refreshCart(refreshed, cartChanged = false) {
  if (refreshed !== '#cart') await fill('#cart', route('common/cart.info'))

  refreshProductQuote()
  if (refreshed !== '#shopping-cart' && document.getElementById('shopping-cart')) {
    await fill('#shopping-cart', route('checkout/cart.list'))
  }
  if (document.getElementById('checkout-confirm')) {
    if (document.querySelector('#cart [data-ocn-cart-count="0"]')) {
      location.replace(route('checkout/cart'))
      return
    }
    if (cartChanged) clearCheckoutMethods(true)
    await reloadConfirm()
    if (cartChanged && checkoutReady() && !document.querySelector('#checkout-shipping-method[inert]')) {
      lockCheckout(false)
      nextMethod()
    }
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

function removeDialog(id) {
  const node = document.getElementById(id)
  if (node instanceof HTMLDialogElement) {
    disposeForms(node)
    bootstrap.Dialog.getInstance(node)?.dispose()
    node.remove()
  }
}

function showModal(node) {
  if (node instanceof HTMLDialogElement && window.bootstrap) {
    bootstrap.Dialog.getOrCreateInstance(node).show()
  }
}

function hideModal(node) {
  if (!node || !window.bootstrap) {
    return
  }

  const modal = bootstrap.Dialog.getInstance(node)

  if (modal) {
    modal.hide()
  }
}

function applyErrors(form, json, action = '') {
  if (!json || json.error == null) {
    return
  }

  if (typeof json.error === 'string') {
    if (form.id === 'form-reward' && form.querySelector('#error-reward')) {
      markInvalid('', 'reward', json.error)
      return
    }
    if (form.id === 'form-authorize' && form.querySelector('#error-code')) {
      markInvalid('', 'code', json.error)
      return
    }
    showAlert(action.includes('wishlist.add') ? 'wishlist' : 'danger', json.error)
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

function checkoutReady() {
  const register = document.getElementById('form-register')
  return !register || register.dataset.saved === 'true'
}

function nextMethod() {
  if (!document.querySelector('.ocn-checkout-layout[data-next-method]')) return
  const kind = document.getElementById('checkout-shipping-method') ? 'shipping' : 'payment'
  document.getElementById('button-' + kind + '-methods')?.click()
}

function lockCheckout(dirty) {
  if (dirty) checkoutRevision++
  document.querySelector('.ocn-checkout-layout')?.toggleAttribute('data-checkout-dirty', dirty)
  for (const block of document.querySelectorAll('#checkout-shipping-method, #checkout-payment-method')) {
    block.inert = dirty
  }
  syncPaymentLock()
}

document.addEventListener('input', event => {
  if (event.target.closest('#checkout-register, #form-shipping-address, #form-payment-address')) {
    const register = document.getElementById('form-register')
    if (register) register.dataset.saved = 'false'
    lockCheckout(true)
  }
})

function clearCheckoutMethods(paymentToo) {
  document.getElementById('form-shipping-method')?.remove()
  if (paymentToo) document.getElementById('form-payment-method')?.remove()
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

function checkedLabel(name, root = document) {
  const input = root.querySelector(`input[name="${name}"]:checked`)
  const label = input && input.parentElement ? input.parentElement.querySelector('label') : null

  return {
    value: input ? input.value : '',
    text: label ? label.textContent.trim() : '',
  }
}

function methodModal({ id, formId, action, title, text, name, groups, groupKey, buttonText, current }) {
  removeDialog(id)

  let body = `<p>${esc(text)}</p>`
  let first = true

  for (const [groupId, group] of Object.entries(groups || {})) {
    const choices = Object.entries(group[groupKey] || {})
    if (group.error || choices.length !== 1 || choices[0][1].name !== group.name) {
      body += `<p><strong>${esc(group.name)}</strong></p>`
    }

    if (group.error) {
      body += `<div class="alert theme-danger" role="alert">${esc(group.error)}</div>`
      continue
    }

    for (const [itemId, item] of choices) {
      const code = esc(groupId + '-' + String(itemId).replaceAll('_', '-'))
      const selected = item.code === current || (!current && first)
      first = first && !selected
      body += `<div class="d-flex gap-2 mb-2"><input class="radio" type="radio" required name="${name}" value="${esc(item.code)}" id="input-${name}-${code}"${selected ? ' checked' : ''}/><label for="input-${name}-${code}">${esc(item.name)}${item.text ? ' - ' + esc(item.text) : ''}</label></div>`
    }
  }

  const wrap = document.createElement('div')
  wrap.innerHTML = `<dialog id="${id}" class="dialog" aria-labelledby="${id}-title"><div class="dialog-header"><h5 id="${id}-title" class="dialog-title">${esc(title)}</h5><button type="button" class="btn-close" aria-label="${closeLabel()}" data-bs-dismiss="dialog"></button></div><div class="dialog-body"><form data-bs-validate id="${formId}" action="${esc(action)}">
    <div id="input-${formId}" role="radiogroup" aria-labelledby="${id}-title" aria-describedby="error-${formId}">${body}</div>
    <div class="invalid-feedback" id="error-${formId}" role="alert"></div>
    <div class="text-end"><button type="submit" class="btn btn-solid theme-primary">${esc(buttonText)} <i class="fa-solid fa-arrow-right" aria-hidden="true"></i></button></div></form></div></dialog>`
  const modal = wrap.firstElementChild
  const picker = document.querySelector('#checkout-' + formId.slice(5) + ' .ocn-checkout-picker')
  if (picker && formId.endsWith('-method')) {
    const form = modal.querySelector('form')
    form.classList.add('ocn-methods')
    const group = form.querySelector('[role="radiogroup"]')
    group.removeAttribute('aria-labelledby')
    group.setAttribute('aria-label', title)
    group.tabIndex = -1
    form.querySelector('[type="submit"]').disabled = !group.querySelector('input')
    const layout = picker.closest('.ocn-checkout-layout')
    const payment = layout.querySelector('#checkout-payment-method')
    const shipping = formId === 'form-shipping-method'
    if (shipping && payment) {
      document.getElementById('form-payment-method')?.remove()
      payment.inert = true
    }
    const cancel = document.createElement('button')
    cancel.type = 'button'
    cancel.className = 'btn btn-subtle theme-secondary'
    cancel.textContent = layout.dataset.cancelMethod
    cancel.onclick = () => {
      disposeForms(form)
      form.remove()
      if (shipping && payment) payment.inert = layout.hasAttribute('data-checkout-dirty')
      syncPaymentLock()
      picker.querySelector('button')?.focus({ preventScroll: true })
    }
    form.querySelector('[type="submit"]').before(cancel)
    document.getElementById(formId)?.remove()
    picker.after(form)
    initForms(form)
    syncPaymentLock()
    group.focus({ preventScroll: true })
    form.scrollIntoView({ block: 'center' })
    return
  }
  document.body.append(modal)
  if (!modal.querySelector('input[type="radio"]')) modal.querySelector('[type="submit"]').disabled = true
  initForms(modal)
  showModal(modal)
}

async function applyForm(form, json, action, checkoutChoice) {
  if (!json) {
    if (checkoutMethodForms.includes(form.id) || form.closest('#checkout-register, #checkout-shipping-address, #checkout-payment-address')) {
      checkoutMessage('Не удалось сохранить данные. Проверьте форму и повторите.', 'Could not save your details. Review the form and try again.')
    } else if (form.closest('#ocn-quick[open]')) switchError()
    return
  }

  if (form.id === 'form-quote') {
    clearInvalid(form)
    applyErrors(form, json)

    if (typeof json.ocn_shipping_hint === 'string') {
      for (const slot of document.querySelectorAll('[data-ocn-shipping-hint]')) {
        slot.innerHTML = json.ocn_shipping_hint
      }
    }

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
      location.href = redirectUrl(json.redirect)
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
      location.href = redirectUrl(json.redirect)
      return
    }

    if (typeof json.error === 'string') {
      showAlert('danger', json.error)
    }

    if (json.success) {
      hideModal(document.getElementById(kind === 'shipping' ? 'modal-shipping' : 'modal-payment'))
      const picked = checkoutChoice || checkedLabel(kind + '_method', form)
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
      }

      form.remove()
      await refreshCart()
      if (kind === 'shipping') {
        const paymentSection = document.getElementById('checkout-payment-method')
        if (!paymentSection || document.querySelector('.ocn-checkout-layout[data-checkout-dirty]')) return
        paymentSection.inert = false
        if (document.querySelector('.ocn-checkout-layout[data-next-method]')) {
          document.getElementById('button-payment-methods')?.click()
        } else {
          document.getElementById('button-payment-methods')?.focus({ preventScroll: true })
        }
      } else {
        document.getElementById('checkout-confirm')?.scrollIntoView({ block: 'nearest' })
      }
    }

    return
  }

  clearInvalid(form)
  clearNotices()

  const needsOptions = cartAction(action) && form.id !== 'form-product' && !form.closest('#account-order')
  if (json.redirect && (!json.error || needsOptions)) {
    location.href = redirectUrl(json.redirect)
    return
  }

  applyErrors(form, json, action)

  if (form.closest('.ocn-checkout-customer, #product-info, #ocn-quick, [id^="account-"], #information-contact, #form-authorize, #form-reward, #form-gdpr')) {
    const controls = form.querySelectorAll('input, select, textarea')
    let first
    for (const field of controls) {
      const invalid = field.classList.contains('is-invalid')
      const id = field.closest('[id^="input-"]:not(input, textarea, select)')?.id || field.id
      const message = id ? document.getElementById(id.replace(/^input-/, 'error-')) : null
      const focusTarget = field.closest('.ocn-option-file')?.querySelector('[data-oc-toggle="upload"]') || formFocusTarget(field)
      if (message?.classList.contains('invalid-feedback')) {
        const hint = field.id === 'input-quantity' && form.querySelector('#product-minimum') ? ' product-minimum' : ''
        focusTarget.setAttribute('aria-describedby', message.id + hint)
        focusTarget.setAttribute('aria-invalid', String(invalid))
        if (field !== focusTarget) field.setAttribute('aria-invalid', String(invalid))
      }
      if (invalid && !first && !focusTarget.disabled && focusTarget.getClientRects().length) first = focusTarget
    }
    if (first) {
      first.focus({ preventScroll: true })
      first.scrollIntoView({ block: 'center' })
    }
  }

  if (json.success) {
    form.closest('#ocn-quick')?.close()
    if (!form.closest('.ocn-checkout-customer')) showAlert('success', json.success)
    if (json.ocn_lists) {
      syncLists(json.ocn_lists)
    } else if (json.total && /(?:wishlist|compare)\.add/.test(action)) {
      const counter = document.getElementById(action.includes('wishlist.add') ? 'wishlist-total' : 'compare-total')
      const text = counter?.querySelector('span')
      if (text) text.textContent = json.total
      if (counter?.hasAttribute('title')) counter.title = json.total
    }
    const load = form.getAttribute('data-oc-load') || form.dataset.plainLoad
    const target = form.getAttribute('data-oc-target') || form.dataset.plainTarget

    if (load && target) {
      await fill(target, load)
    }

    if (cartAction(action) || target === '#cart' || target === '#shopping-cart') {
      await refreshCart(load ? target : null)
    }

    if (form.id === 'form-review') {
      const author = form.elements.namedItem('author')
      const name = author?.value
      form.reset()
      if (author) author.value = name
      const image = form.querySelector('#captcha img[src*="basic.captcha"]')
      if (image) {
        const url = new URL(image.src)
        url.searchParams.set('_', Date.now())
        image.src = url.href
      }
    }

    if (form.id === 'form-comment') {
      hideModal(document.getElementById('modal-comment'))
      const field = document.getElementById('input-comment')

      if (field && field.form === form) {
        field.value = ''
      }

      const trigger = form.dataset.ocTrigger && document.querySelector(form.dataset.ocTrigger)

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
        document.getElementById('shipping-address')?.style.removeProperty('display')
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
      await refreshCart()
      lockCheckout(false)
      nextMethod()
    }

    if (form.id === 'form-register' && document.getElementById('checkout-confirm')) {
      form.dataset.saved = 'true'
      // OpenCart checks CAPTCHA again when a guest edits their address.
      const captcha = form.querySelector('#input-captcha')
      if (captcha && !form.querySelector('#input-guest:checked')) captcha.disabled = true
      document.querySelectorAll('#form-register input[name="account"], #input-customer-group, #input-password, #input-register-agree').forEach((node) => {
        node.disabled = true
      })
      clearCheckoutMethods(true)
      await refreshCart()
      lockCheckout(false)
      nextMethod()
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
  delete zone.dataset.ocValue
  country.disabled = true
  zone.disabled = true
  const result = await request(route('localisation/country', { country_id: country.value }), { block: zone.parentElement })
  country.disabled = false
  zone.disabled = false
  const json = result.json

  if (!json || !country.isConnected) {
    return
  }

  const postcode = document.getElementById(postcodeId)
  const holder = postcode && postcode.closest('.mb-3, .row')

  if (holder) {
    postcode.required = String(json.postcode_required) === '1'
    holder.classList.toggle('required', postcode.required)
    if (!postcode.required) postcode.dispatchEvent(new Event('input', { bubbles: true }))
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
  zone.required = zones.length > 0
  zone.dispatchEvent(new Event('input', { bubbles: true }))
}

async function loadCustomFields(select) {
  const disabled = select.disabled
  select.disabled = true
  const result = await request(route('account/custom_field', { customer_group_id: select.value }), { block: select.form })
  select.disabled = disabled
  if (!select.isConnected) return
  if (!Array.isArray(result.json)) return
  const list = result.json
  select.form.querySelectorAll('.custom-field').forEach((node) => {
    clearInvalid(node)
    node.classList.add('d-none')
    node.style.display = 'none'
    node.classList.remove('required')
  })

  for (const field of list) {
    select.form.querySelectorAll('.custom-field-' + field.custom_field_id).forEach((node) => {
      node.classList.remove('d-none')
      node.style.display = ''

      const required = field.required === true || Number(field.required) === 1
      node.classList.toggle('required', required)
      for (const input of node.querySelectorAll('input[name], select[name], textarea[name]')) {
        if (input.type === 'checkbox') {
          input.closest('[id^="input-"]:not(input)')?.toggleAttribute('data-ocn-required-group', required)
        } else if (input.type === 'hidden') {
          input.toggleAttribute('data-ocn-required-upload', required)
        } else {
          input.required = required
        }
      }
    })
  }
}

function bindUpload(button) {
  if (button.disabled) {
    return
  }

  const target = button.form?.querySelector(button.dataset.ocTarget)
  if (!target) return

  const input = document.createElement('input')
  input.type = 'file'
  input.hidden = true
  document.body.append(input)
  input.addEventListener('cancel', () => input.remove(), { once: true })
  input.addEventListener('change', () => {
    const file = input.files?.[0]
    input.remove()
    if (!file || !target.isConnected) return

    const fail = message => {
      uploadFeedback(target, message || (document.documentElement.lang.startsWith('ru')
        ? 'Не удалось загрузить файл. Попробуйте ещё раз.'
        : 'Could not upload the file. Please try again.'))
      button.focus()
    }
    target.value = ''
    const max = Number.parseInt(button.dataset.ocSizeMax || '0', 10)
    if (max && file.size > max) return fail(button.dataset.ocSizeError)

    chain(async () => {
      if (!target.isConnected) return
      const data = new FormData()
      data.append('file', file)
      const { json } = await request(button.dataset.ocUrl, { method: 'POST', body: data, button })
      if (!target.isConnected) return
      if (!json?.code || json.error) return fail(json?.error)
      target.value = json.code
      uploadFeedback(target, '')
      target.dispatchEvent(new Event('change', { bubbles: true }))
      if (json.success) showAlert('success', json.success)
    }, button)
  }, { once: true })
  input.click()
}

const bannerMotion = window.matchMedia('(prefers-reduced-motion: reduce)')

function bannerPauseKey(node) {
  return 'ocn:paused:' + node.id + ':' + node.querySelector('img')?.getAttribute('src')
}

function bannerAutoplay(node) {
  if (node.dataset.ocnAutoplay !== 'true' || bannerMotion.matches) return false
  try { return !sessionStorage.getItem(bannerPauseKey(node)) } catch { return true }
}

// Bootstrap handles the toggle in the capture phase. Only remember explicit choices.
document.addEventListener('click', event => {
  const button = event.target.closest('.ocn-banner .carousel-control-play-pause')
  if (!button || !event.isTrusted) return
  const key = bannerPauseKey(button.closest('.ocn-banner'))
  try {
    if (button.classList.contains('paused')) sessionStorage.setItem(key, '1')
    else sessionStorage.removeItem(key)
  } catch {}
})

bannerMotion.addEventListener('change', () => {
  if (!bannerMotion.matches) return
  document.querySelectorAll('.ocn-banner .carousel-control-play-pause:not(.paused)').forEach(button => button.click())
})

// Touch uses native scroll snap. Mouse gestures use Bootstrap navigation, including its loop.
function enableBannerDrag(viewport) {
  if (viewport.classList.contains('ocn-draggable')) return
  viewport.classList.add('ocn-draggable')
  let start
  viewport.addEventListener('dragstart', event => event.preventDefault())
  viewport.addEventListener('pointerdown', event => {
    if (event.pointerType !== 'mouse' || event.button !== 0) return
    start = { id: event.pointerId, x: event.clientX, y: event.clientY }
    event.target.setPointerCapture(event.pointerId)
  })
  viewport.addEventListener('pointermove', event => {
    if (event.pointerId !== start?.id || start.dragging) return
    const dx = Math.abs(event.clientX - start.x)
    if (dx < 8 || dx <= Math.abs(event.clientY - start.y)) return
    start.dragging = true
    // Retarget pointerup to the viewport so releasing over a link cannot activate it.
    viewport.setPointerCapture(event.pointerId)
    viewport.classList.add('is-dragging')
  })
  viewport.addEventListener('lostpointercapture', event => {
    if (event.pointerId !== start?.id || (start.dragging && event.target !== viewport)) return
    viewport.classList.remove('is-dragging')
    start = null
  })
  viewport.addEventListener('pointerup', event => {
    if (event.pointerId !== start?.id || !start.dragging) return
    const dx = event.clientX - start.x
    if (Math.abs(dx) < 32) return
    const carousel = bootstrap.Carousel.getInstance(viewport.closest('.ocn-banner'))
    if ((dx < 0) !== viewport.matches(':dir(rtl)')) carousel.next()
    else carousel.prev()
  })
}

function prepareSlide(slide) {
  const photo = slide?.querySelector('template[data-ocn-slide-photo]')
  if (photo) photo.replaceWith(photo.content)
}

// A horizontal scroll container loads even native lazy images one screen away.
// Prepare only the requested slide, including touch swipes and autoplay.
document.addEventListener('slide.bs.carousel', event => {
  if (event.target.matches('.ocn-promo')) prepareSlide(event.relatedTarget)
})

document.addEventListener('pointerdown', event => {
  const banner = event.target.closest('.ocn-promo')
  if (!banner) return
  const active = banner.querySelector('.carousel-item.active')
  prepareSlide(active?.nextElementSibling)
  prepareSlide(active?.previousElementSibling)
}, { passive: true })

function syncBanner(banner) {
  for (const item of banner.querySelectorAll('.carousel-item')) item.inert = !item.classList.contains('active')
  const dot = banner.querySelector('.carousel-indicators .active')
  if (!dot) return
  const row = dot.parentElement
  if (row.scrollWidth <= row.clientWidth) return
  const item = dot.getBoundingClientRect()
  const bounds = row.getBoundingClientRect()
  if (item.left < bounds.left || item.right > bounds.right) row.scrollLeft += item.left - bounds.left + (item.width - bounds.width) / 2
}

document.addEventListener('slid.bs.carousel', event => {
  if (event.target.matches('.ocn-banner')) syncBanner(event.target)
})

document.addEventListener('focusin', event => {
  const banner = event.target.closest('.ocn-banner')
  if (!banner || !event.target.matches(':focus-visible')) return
  const pause = banner.querySelector('.carousel-control-play-pause:not(.paused)')
  if (pause && event.target !== pause) pause.click()
})

function initComponents(root) {
  initFilters()
  syncCartProduct()
  syncLists(undefined, root)
  initForms(root)
  if (commentPending) lockCommentConfirmation()
  for (const [key, edit] of cartEdits) {
    const row = cartRow(key)
    if (row) row.elements.namedItem('quantity').value = edit.value
    else cancelCartEdit(key)
  }

  // Touch focus can leave a tooltip covering the title after the action completes.
  const tooltipOptions = window.matchMedia('(hover: hover)').matches ? {} : { trigger: 'manual' }
  root.querySelectorAll('[data-bs-toggle="tooltip"]').forEach(node => bootstrap.Tooltip.getOrCreateInstance(node, tooltipOptions))
  root.querySelectorAll('[data-bs-toggle="tab"].active').forEach(node => bootstrap.Tab.getOrCreateInstance(node))
  root.querySelectorAll('.carousel[data-bs-autoplay="true"], .ocn-banner').forEach(node => {
    if (!node.matches('.ocn-banner')) return bootstrap.Carousel.getOrCreateInstance(node)
    if (!node.querySelector('.carousel-item + .carousel-item')) return
    bootstrap.Carousel.getOrCreateInstance(node, {
      autoplay: bannerAutoplay(node),
      pause: node.classList.contains('ocn-brands') ? false : 'hover'
    })
    if (node.querySelector('.ocn-banner-row')) enableBannerDrag(node.querySelector('.carousel-inner'))
    if (node.matches('.ocn-promo') && bannerAutoplay(node)) {
      setTimeout(() => {
        if (node.isConnected && bannerAutoplay(node)) prepareSlide(node.querySelector('.carousel-item.active + .carousel-item'))
      }, Math.max(0, Number(node.dataset.bsInterval) - 1200))
    }
    syncBanner(node)
  })
}

function disposeComponents(root) {
  if (root === document.body) {
    disposeLoadMore()
    clearNotices()
  }
  disposeForms(root)
  root.querySelectorAll('[data-bs-toggle="tooltip"]').forEach(node => bootstrap.Tooltip.getInstance(node)?.dispose())
  root.querySelectorAll('[data-bs-toggle="tab"]').forEach(node => bootstrap.Tab.getInstance(node)?.dispose())
  root.querySelectorAll('.carousel').forEach(node => bootstrap.Carousel.getInstance(node)?.dispose())
  root.querySelectorAll('dialog.dialog').forEach(node => bootstrap.Dialog.getInstance(node)?.dispose())
}


function start() {

  initComponents(document)
  initCheckoutProgress()

  const plan = document.querySelector('#form-product #input-subscription')
  if (plan) {
    const syncPlan = () => {
      document.querySelectorAll('#form-product .subscription').forEach((node) => {
        node.classList.toggle('d-none', node.id !== 'subscription-description-' + plan.value)
      })
    }
    plan.addEventListener('change', syncPlan)
    syncPlan()
  }

  initListingView()
  initAdvancedFilters(visitListing)

  const category = document.getElementById('input-category')
  const subCategory = document.getElementById('input-sub-category')

  if (category && subCategory) {
    const syncCategory = () => {
      subCategory.disabled = category.value === '0'
      if (subCategory.disabled) subCategory.checked = false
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
        menu.innerHTML = '<li><span class="menu-item text-center disabled"><i class="fa-solid fa-circle-notch fa-spin"></i></span></li>'
        menu.classList.add('show')
        const result = await request(route('account/tracking.autocomplete', {
          customer_token: token,
          search: generator.value,
          tracking: code ? code.value : '',
        }))
        const items = Array.isArray(result.json) ? result.json : []
        menu.innerHTML = items.map((item) => `<li><a href="${esc(item.link)}" class="menu-item">${esc(item.name)}</a></li>`).join('')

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

      if (!(next instanceof Element) || !next.classList.contains('menu-item')) {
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

const storeOrigin = import.meta.env.DEV ? __OCN_STORE_ORIGIN__ : window.location.origin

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

// JSON redirects can contain the backend origin, even when HTML is served by Vite.
// A payment provider's URL may contain a signed return URL. Leave it intact.
function redirectUrl(value) {
  if (!import.meta.env.DEV || !value.startsWith(storeOrigin + '/')) return value
  return location.origin + value.slice(storeOrigin.length)
}

const structuredData = 'script[type="application/ld+json" i]:not([src])'
const seoTags = [
  'meta[name="description" i]', 'meta[name="keywords" i]', 'meta[name="robots" i]',
  'meta[property^="og:" i]', 'meta[name^="og:" i]', 'meta[property^="product:" i]',
  'meta[property^="article:" i]', 'meta[name^="twitter:" i]', 'meta[property^="twitter:" i]',
  'link[rel~="canonical" i]', 'link[rel~="prev" i]', 'link[rel~="next" i]',
  'link[rel~="alternate" i][hreflang]', structuredData,
].join(',')

// Replace the whole set, including tags absent from the new response. Multiple
// images, languages and JSON-LD blocks must retain their server order.
function syncSeo(doc) {
  document.title = doc.title
  document.head.querySelectorAll(seoTags).forEach(node => node.remove())
  document.head.append(...doc.head.querySelectorAll(seoTags))
}

function takeDocument(doc) {
  closeQuickView()
  syncSeo(doc)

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

  const appearance = document.getElementById('ocn-appearance')
  const incoming = doc.getElementById('ocn-appearance')
  if (appearance && incoming) appearance.dataset.config = incoming.dataset.config
  // Keep the store defaults and allowed colors in sync when replacing the page.
  const oldPalette = document.getElementById('ocn-palette')
  const palette = doc.getElementById('ocn-palette')
  if (palette) {
    if (oldPalette) oldPalette.replaceWith(palette)
    else document.head.append(palette)
  } else oldPalette?.remove()
  if (doc.documentElement.hasAttribute('data-ocn-accent')) document.documentElement.dataset.ocnAccent = ''
  else document.documentElement.removeAttribute('data-ocn-accent')
  // OCN SEO emits inert JSON-LD before </body>. Never adopt executable scripts.
  doc.body.querySelectorAll('script').forEach(node => {
    if (!node.matches(structuredData)) node.remove()
  })
  closeProductGallery()
  disposeComponents(document.body)
  // Quick Order watches the live body for new product forms. Keep that
  // observer attached across filters, sort changes and history traversal.
  if (document.getElementById('ocn-quick-order-list') && doc.getElementById('ocn-quick-order-list')) {
    const body = document.body
    for (const name of body.getAttributeNames()) {
      if (!doc.body.hasAttribute(name)) body.removeAttribute(name)
    }
    for (const {name, value} of doc.body.attributes) body.setAttribute(name, value)
    body.replaceChildren(...doc.body.childNodes)
  } else {
    document.body.replaceWith(document.adoptNode(doc.body))
  }
}

// POST the preference once, then read the current storefront in the selected
// locale. Nested cart, checkout and module views are not part of the root JSON.
let navigationVersion = 0
let renderedPath = location.pathname + location.search

function switchError(control) {
  const message = document.documentElement.lang.startsWith('ru')
    ? 'Не удалось обновить страницу магазина. Попробуйте ещё раз.'
    : 'The store could not be updated. Please try again.'
  // The store toast is outside the native dialog's top layer.
  const drawer = control?.closest?.('#ocn-filter-drawer[open]')
  if (drawer) {
    drawer.querySelector('.ocn-filter-error')?.remove()
    const error = document.createElement('p')
    error.className = 'ocn-filter-error'
    error.setAttribute('role', 'alert')
    error.textContent = message
    drawer.querySelector('.drawer-header').after(error)
  } else {
    showAlert('danger', message)
  }
}

async function refreshStorefront(url, { currency = false, push = false, traverse = false, version, listingFocus = '', listingScroll }) {
  const next = new URL(browserUrl(url), location.href)
  if (next.origin !== location.origin) throw new Error('Unexpected store origin')
  if (legacyFilters()) {
    location.assign(next)
    return
  }

  const response = await fetch(next, {
    credentials: 'same-origin',
    cache: 'no-store',
    headers: { Accept: 'text/html' },
  })
  if ((!response.ok && response.status !== 404) || !response.headers.get('content-type')?.includes('text/html')) {
    throw new Error('Invalid storefront response')
  }
  const doc = new DOMParser().parseFromString(await response.text(), 'text/html')
  if (version !== navigationVersion) return
  const destination = new URL(redirectUrl(response.url || next.href))
  if (destination.origin !== location.origin) throw new Error('Unexpected storefront redirect')
  destination.hash = location.hash
  const page = document.querySelector('main > .container[id]')
  const incoming = doc.querySelector('main > .container[id]')
  if (!doc.querySelector('#container #top') || (page && page.id !== incoming?.id) ||
      (response.status === 404 && (page?.id !== 'error-not-found' || incoming?.id !== 'error-not-found'))) {
    throw new Error('Unexpected storefront route')
  }

  if (currency && !document.querySelector('[data-ocf]') && updatePrices(doc)) {
    syncSeo(doc)
    // The price-only path keeps the current body, including stale Offer data.
    document.body.querySelectorAll(structuredData).forEach(node => node.remove())
    document.body.append(...doc.body.querySelectorAll(structuredData))
    initProductQuote(browserUrl)
    return
  }

  const scroll = [window.scrollX, window.scrollY]
  const activeTabs = Array.from(document.querySelectorAll('[data-bs-toggle="tab"].active[id]'), node => node.id)
  closeFilters()
  transferPageState(doc, { listing: !!listingFocus })
  if (push && destination.href !== location.href) {
    if (listingFocus) history.replaceState({ ...history.state, listingFocus, listingScroll: scroll }, '')
    history.pushState(listingFocus ? { listingFocus, listingScroll: scroll, ocnFolded: history.state?.ocnFolded } : { plainLanguage: true }, '', destination)
  } else if (traverse && response.redirected && destination.href !== location.href) {
    // A renamed SEO path can redirect on Back. Keep this entry and its scroll state.
    history.replaceState(history.state, '', destination)
  }
  const compareCategory = document.querySelector('[data-compare-category][aria-pressed="true"]')?.dataset.compareCategory
  takeDocument(doc)
  renderedPath = location.pathname + location.search
  await bootPage(compareCategory)
  if (version !== navigationVersion) return
  for (const id of activeTabs) {
    const active = document.getElementById(id)
    if (active?.matches('[data-bs-toggle="tab"]')) bootstrap.Tab.getOrCreateInstance(active).show()
  }
  if (listingFocus) {
    const focus = [
      document.getElementById(listingFocus),
      document.getElementById('ocn-filters-open'),
      document.querySelector('[data-ocn-filter-remove]'),
      document.getElementById('button-filter'),
      document.getElementById('input-sort'),
    ].find(node => node?.getClientRects().length)
    focus?.focus({ preventScroll: true })
  }
  if (!traverse && listingFocus === 'ocn-facets') {
    const target = document.querySelector('.ocn-facet-chips, #display-control, .ocn-category-empty')
    if (target) {
      target.tabIndex = -1
      target.focus({ preventScroll: true })
      target.scrollIntoView({ block: 'start', behavior: 'instant' })
      return
    }
  }
  const [left, top] = listingScroll || scroll
  window.scrollTo({ left, top, behavior: 'instant' })
}

document.addEventListener('hidden.bs.drawer', event => {
  if (event.target.id === 'ocn-filter-drawer') event.target.querySelector('.ocn-filter-error')?.remove()
})

function visitListing(url, control) {
  if (isLoading(control)) return
  control.closest('#ocn-filter-drawer')?.querySelector('.ocn-filter-error')?.remove()
  const results = document.querySelector('#product-list, .ocn-category-empty') || document.getElementById('content')
  const version = ++navigationVersion
  chain(async () => {
    try {
      if (version !== navigationVersion) return
      await refreshStorefront(url, { version, push: true, listingFocus: control.id || 'button-filter' })
    } catch (error) {
      if (version !== navigationVersion) return
      if (control instanceof HTMLSelectElement) {
        control.selectedIndex = Math.max(0, [...control.options].findIndex(option => option.defaultSelected))
      }
      switchError(control)
    }
  }, control instanceof HTMLSelectElement ? null : control, results)
}

async function saveSwitcher(form, button, currency) {
  const version = navigationVersion
  if (!form.isConnected) return
  const body = new URLSearchParams(new FormData(form))
  if (button?.dataset.code) body.set('code', button.dataset.code)
  if (body.get('redirect')) body.set('redirect', postedRedirect(body.get('redirect')))

  try {
    const { json } = await request(form.action, { method: 'POST', body, silent: true })
    if (version !== navigationVersion) return
    if (!json?.redirect || json.error) {
      if (typeof json?.error === 'string') showAlert('danger', esc(json.error))
      else switchError()
      return
    }
    await refreshStorefront(json.redirect, { currency, push: !currency, version })
  } catch (error) {
    console.warn(error)
    if (version === navigationVersion) switchError()
  }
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

function closeSelectorMenu(form) {
  const toggle = form.querySelector('[data-bs-toggle="menu"]')
  if (toggle) {
    bootstrap.Menu.getInstance(toggle)?.hide()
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
    if (!(node instanceof HTMLElement) || node.id === 'ocn-currency-veil' || node.id === 'ocn-language-veil') {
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
  if (currencyBusy || languageBusy || !(form instanceof HTMLFormElement)) {
    return false
  }

  currencyBusy = true
  closeSelectorMenu(form)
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

let languageBusy = false

function languageWaitLabel() {
  const lang = `${document.documentElement.lang || ''} ${languageCode()}`.toLowerCase()

  if (lang.includes('ru')) {
    return 'Меняем язык…'
  }

  return 'Changing language…'
}

function lockLanguageForm(form, on) {
  if (on) {
    form.setAttribute('aria-busy', 'true')
  } else {
    form.removeAttribute('aria-busy')
  }

  form.querySelectorAll('[data-code], [data-ocn-language]').forEach((node) => {
    if (!(node instanceof HTMLButtonElement)) {
      return
    }

    if (on) {
      node.setAttribute('aria-disabled', 'true')
      node.style.pointerEvents = 'none'

      if (node.dataset.ocnLanguageDisabled == null) {
        node.dataset.ocnLanguageDisabled = node.disabled ? '1' : '0'
      }

      node.disabled = true
      return
    }

    node.style.pointerEvents = ''
    node.removeAttribute('aria-disabled')

    if (node.dataset.ocnLanguageDisabled != null) {
      node.disabled = node.dataset.ocnLanguageDisabled === '1'
      delete node.dataset.ocnLanguageDisabled
    }
  })
}

function showLanguageVeil() {
  if (document.getElementById('ocn-language-veil')) {
    holdPage(true)
    document.documentElement.classList.add('ocn-language-busy')
    return
  }

  const label = languageWaitLabel()
  const veil = document.createElement('div')
  veil.id = 'ocn-language-veil'
  veil.className = 'ocn-language-veil'
  veil.setAttribute('role', 'status')
  veil.setAttribute('aria-live', 'polite')
  veil.setAttribute('aria-busy', 'true')
  veil.innerHTML = `<p class="ocn-language-veil__note"><i class="fa-solid fa-circle-notch fa-spin" aria-hidden="true"></i><span>${esc(label)}</span></p>`
  const stop = (event) => {
    event.preventDefault()
    event.stopPropagation()
  }
  veil.addEventListener('click', stop, true)
  veil.addEventListener('pointerdown', stop, true)
  document.body.append(veil)
  holdPage(true)
  document.documentElement.classList.add('ocn-language-busy')
}

function hideLanguageVeil() {
  document.getElementById('ocn-language-veil')?.remove()
  holdPage(false)
  document.documentElement.classList.remove('ocn-language-busy')
}

function beginLanguageSwitch(form) {
  if (languageBusy || currencyBusy || !(form instanceof HTMLFormElement)) {
    return false
  }

  languageBusy = true
  closeSelectorMenu(form)
  lockLanguageForm(form, true)
  showLanguageVeil()
  return true
}

function endLanguageSwitch(form) {
  languageBusy = false

  if (form instanceof HTMLFormElement && form.isConnected) {
    lockLanguageForm(form, false)
  }

  hideLanguageVeil()
}

function languageChoice(target) {
  const node = target instanceof Element ? target : target instanceof Node ? target.parentElement : null

  if (!(node instanceof Element)) {
    return null
  }

  const choice = node.closest('#form-language [data-code]')

  return choice instanceof HTMLElement ? choice : null
}

function runLanguageSwitch(form, button) {
  return Promise.resolve()
    .then(() => saveSwitcher(form, button, false))
    .finally(() => {
      endLanguageSwitch(form)
    })
}

function runCurrencySwitch(form, button) {
  return Promise.resolve()
    .then(() => saveSwitcher(form, button, true))
    .finally(() => {
      endCurrencySwitch(form)
    })
}

document.addEventListener('keydown', (event) => {
  if (!currencyBusy && !languageBusy) {
    return
  }

  if (event.key === 'Tab' || event.key === 'Enter' || event.key === ' ' || event.key === 'Escape') {
    event.preventDefault()
    event.stopPropagation()
  }
}, true)

document.addEventListener('click', (event) => {
  const language = languageChoice(event.target)

  if (language) {
    event.preventDefault()
    event.stopPropagation()
    const form = language.closest('form')

    if (!(form instanceof HTMLFormElement) || !beginLanguageSwitch(form)) {
      return
    }

    chain(() => runLanguageSwitch(form, language))
    return
  }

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

  if (event.defaultPrevented || !(form instanceof HTMLFormElement)) {
    return
  }

  if (form.id === 'form-language') {
    event.preventDefault()
    event.stopPropagation()

    if (!beginLanguageSwitch(form)) {
      return
    }

    const button = event.submitter instanceof HTMLElement ? event.submitter : languageChoice(event.submitter)
    chain(() => runLanguageSwitch(form, button))
    return
  }

  if (!shouldAjax(form, event.submitter)) {
    return
  }

  event.preventDefault()
  const button = event.submitter instanceof HTMLElement ? event.submitter : null
  if (isLoading(button)) return
  if (button) bootstrap.Tooltip.getInstance(button)?.hide()
  const action = actionUrl(form, event.submitter).replaceAll('&amp;', '&')
  const fields = new FormData(form)
  const body = form.enctype === 'multipart/form-data' ? fields : new URLSearchParams(fields)
  if (form.id === 'form-register' && form.closest('#checkout-register')) {
    const group = form.querySelector('#input-customer-group:disabled')
    if (group) body.set('customer_group_id', group.value)
  }
  if (form.matches('[data-ocn-cart-product]') && document.getElementById('checkout-confirm')) {
    body.set('ocn_checkout', '1')
  }
  if (button?.dataset.ocnList) {
    chain(() => toggleProduct({ form, button, action, body, request, browserUrl, showAlert, switchError }), button)
    return
  }
  if (form.closest('.ocn-cart-qty')) {
    const key = body.get('key')
    const edit = { value: body.get('quantity') }
    cancelCartEdit(key)
    cartEdits.set(key, edit)
    chain(async () => {
      try {
        const { json } = await request(action, { method: 'POST', body, button })
        if (json?.redirect) return await cartRedirect(json.redirect)
        if (!json?.success && cartEdits.get(key) === edit) {
          const quantity = cartRow(key)?.elements.namedItem('quantity')
          if (quantity) quantity.value = quantity.defaultValue
        }
        if (!json?.success && !json?.error) {
          showAlert('danger', document.documentElement.lang.startsWith('ru')
            ? 'Не удалось изменить количество товара. Попробуйте ещё раз.'
            : 'Could not update the quantity. Please try again.')
          return
        }
        await applyForm(cartRow(key) || form, json, action)
      } finally {
        if (cartEdits.get(key) === edit) cartEdits.delete(key)
      }
    }, button, form.closest('tr') || form)
    return
  }
  if (checkoutMethodForms.includes(form.id)) {
    const revision = checkoutRevision
    const choice = checkedLabel(form.id === 'form-shipping-method' ? 'shipping_method' : 'payment_method', form)
    checkoutRequest(async () => {
      if (!form.isConnected || revision !== checkoutRevision) return
      form.inert = true
      try {
        const { json } = await request(action, { method: 'POST', body, button })
        if (!form.isConnected || revision !== checkoutRevision) return
        await applyForm(form, json, action, choice)
      } finally {
        form.inert = false
      }
    }, button || form.querySelector('button[type="submit"]'))
    return
  }
  chain(() => request(action, { method: 'POST', body, button }).then((result) => applyForm(form, result.json, action)),
    button || form.querySelector('button[type="submit"]'), form.closest('.ocn-product-card, [data-compare-product], tr') || form)
})

initQuickView({ route, browserUrl, chain })

document.addEventListener('ocn:cookie-confirmed', () => {
  for (const control of document.querySelectorAll('[data-ocn-cookie-reset]')) control.hidden = false
})

document.addEventListener('click', (event) => {
  const review = event.target.closest('a[data-ocn-review-tab]')
  const tab = review && document.getElementById('tab-review-link')

  if (tab) {
    event.preventDefault()
    const section = tab.hasAttribute('data-ocn-section')
    const ready = section ? Promise.resolve() : bootstrap.Tab.getOrCreateInstance(tab).show()
    ready.then(() => {
      // The ocn_feedback package keeps questions in the same tab: the rating links lead to the reviews.
      document.querySelector('[data-feedback-show="reviews"][aria-pressed="false"]')?.click()
      const target = review.dataset.ocnReviewTab === 'write' && openProductReview()
      ;(target || (section ? document.getElementById('tab-review') : tab.closest('.ocn-product-details'))).scrollIntoView({ block: 'start' })
    })
    return
  }

  const quantityStep = event.target.closest('#form-product [data-ocn-quantity-step]')
  if (quantityStep) {
    const field = quantityStep.form.elements.namedItem('quantity')
    field.stepUp(Number(quantityStep.dataset.ocnQuantityStep))
    field.dispatchEvent(new Event('input', { bubbles: true }))
    return
  }


  const shippingChoose = event.target.closest('#button-shipping-methods')

  if (shippingChoose) {
    event.preventDefault()
    const revision = checkoutRevision
    checkoutRequest(async () => {
      if (!shippingChoose.isConnected || revision !== checkoutRevision || shippingChoose.closest('[inert]')) return
      const result = await request(route('checkout/shipping_method.quote'), { button: shippingChoose })
      if (!shippingChoose.isConnected || revision !== checkoutRevision || shippingChoose.closest('[inert]')) return
      if (!result.json) {
        checkoutMessage('Не удалось загрузить способы. Попробуйте ещё раз.', 'Could not load the available methods. Please try again.')
        return
      }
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
    }, shippingChoose)
    return
  }

  const paymentChoose = event.target.closest('#button-payment-methods')

  if (paymentChoose) {
    event.preventDefault()
    const revision = checkoutRevision
    checkoutRequest(async () => {
      if (!paymentChoose.isConnected || revision !== checkoutRevision || paymentChoose.closest('[inert]')) return
      const result = await request(route('checkout/payment_method.getMethods'), { button: paymentChoose })
      if (!paymentChoose.isConnected || revision !== checkoutRevision || paymentChoose.closest('[inert]')) return
      if (!result.json) {
        checkoutMessage('Не удалось загрузить способы. Попробуйте ещё раз.', 'Could not load the available methods. Please try again.')
        return
      }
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
    }, paymentChoose)
    return
  }

  if (event.target.closest('#button-update-comment')) {
    document.querySelector('#checkout-payment-method #input-comment')?.dispatchEvent(new Event('input', { bubbles: true }))
    return
  }

  const confirmButton = event.target.closest('#checkout-payment [data-confirm]')

  if (confirmButton) {
    event.preventDefault()
    if (checkoutBlocked() || commentPending || confirmButton.disabled) return
    const revision = checkoutRevision
    confirmingOrder = true
    syncPaymentLock()
    chain(async () => {
      if (!confirmButton.isConnected || revision !== checkoutRevision || commentPending || totalsPending()) {
        confirmingOrder = false
        syncPaymentLock()
        return
      }
      const { json } = await request(route(confirmButton.dataset.confirm), { button: confirmButton })
      if (json?.redirect) {
        location.href = redirectUrl(json.redirect)
      } else if (typeof json?.error === 'string' && json.error) {
        confirmingOrder = false
        syncPaymentLock()
        showAlert('danger', json.error)
      } else {
        // The server may have created the order before the connection broke.
        checkoutMessage('Не удалось получить подтверждение. Обновите страницу и проверьте заказ перед повторной оплатой.',
          'Confirmation could not be received. Reload the page and check the order before paying again.')
      }
    })
    return
  }

  const filterButton = event.target.closest('#button-filter')

  if (filterButton) {
    if (filterButton.getAttribute('aria-busy') === 'true') return
    const block = filterButton.closest('.ocn-filters') || document
    const ids = [...block.querySelectorAll('input[name="filter[]"]:checked')].map((node) => node.value)
    const url = new URL(browserUrl(filterButton.dataset.filterAction), document.baseURI)
    if (ids.length) url.searchParams.set('filter', ids.join(','))
    else url.searchParams.delete('filter')
    visitListing(url.href, filterButton)
    return
  }

  const resetFilter = event.target.closest('a[data-ocn-filter-remove], a.ocn-filter-reset, #product-category .ocn-category-empty a:not([data-ocn-href])')
  if (resetFilter && !event.ctrlKey && !event.shiftKey && !event.metaKey && !event.altKey) {
    event.preventDefault()
    visitListing(resetFilter.href, resetFilter)
    return
  }

  const send = event.target.closest('#button-send')

  if (send) {
    event.preventDefault()
    chain(() => request(route('account/authorize.send'), { button: send }).then((result) => {
      const json = result.json || {}

      if (json.redirect) {
        location.href = redirectUrl(json.redirect)
      }

      if (typeof json.error === 'string') {
        showAlert('danger', json.error)
      }

      if (json.success) {
        showAlert('success', json.success)
      }
    }), send)
    return
  }

  const reset = event.target.closest('#button-reset')

  if (reset) {
    event.preventDefault()
    chain(() => request(route('account/authorize.confirm'), { button: reset }).then((result) => {
      const json = result.json || {}

      if (json.redirect) {
        location.href = redirectUrl(json.redirect)
      }

      if (typeof json.error === 'string') {
        showAlert('danger', json.error)
      }

      if (json.success) {
        showAlert('success', json.success)
      }
    }), reset)
    return
  }

  const cancel = event.target.closest('#button-cancel')

  if (cancel && cancel.dataset.url) {
    event.preventDefault()
    chain(() => request(cancel.dataset.url, { button: cancel }).then(async (result) => {
      const json = result.json
      if (!json) return switchError()
      if (json.redirect) {
        location.href = redirectUrl(json.redirect)
        return
      }

      if (typeof json.error === 'string') {
        showAlert('danger', json.error)
      }

      if (json.success) {
        cancel.disabled = true
        try {
          await refreshStorefront(location.href, { version: navigationVersion })
        } catch {
          location.reload()
          return
        }
        showAlert('success', json.success)
      }
    }), cancel)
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
    }), nextButton)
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
    }), rateButton)
    return
  }

  const pageLink = event.target.closest('#review .pagination a, #comment .pagination a, #history .pagination a, #order .pagination a')

  // The ocn_feedback package pages its own review list.
  if (pageLink && !event.defaultPrevented) {
    event.preventDefault()
    const box = pageLink.closest('#review, #comment, #history, #order')
    chain(() => box.isConnected && fill(box, pageLink.href), pageLink, box)
    return
  }

  const step = event.target.closest('[data-ocn-cart-step]')

  if (step) {
    const quantity = step.form.elements.namedItem('quantity')
    const key = step.form.elements.namedItem('key').value
    const previous = quantity.value
    quantity.stepUp(Number(step.dataset.ocnCartStep))
    if (previous === quantity.value) return
    quantity.dispatchEvent(new Event('input', { bubbles: true }))
    const timer = setTimeout(() => cartRow(key)?.requestSubmit(), 350)
    cartEdits.set(key, { value: quantity.value, timer })
    return
  }

  const checkout = event.target.closest('.ocn-cart-actions a.theme-primary, a[data-ocn-href="checkout"]')

  if (checkout && (cartEdits.size || totalsPending())) {
    event.preventDefault()
    const pending = [...cartEdits]
    for (const [key, edit] of pending) {
      if (edit.timer) cartRow(key)?.requestSubmit()
    }
    chain(() => {
      if (totalsPending()) {
        const retry = document.querySelector('[data-ocn-retry] button')
        const drawer = document.querySelector('#cart-offcanvas')
        if (retry?.closest('dialog:not([open])')) document.querySelector('main').prepend(retry.parentElement)
        if (drawer?.open && !drawer.contains(retry)) {
          drawer.addEventListener('hidden.bs.drawer', () => retry?.focus(), { once: true })
          bootstrap.Drawer.getInstance(drawer)?.hide()
        } else {
          retry?.focus()
        }
      } else if (!cartEdits.size && pending.every(([key, edit]) => cartRow(key)?.elements.namedItem('quantity').defaultValue === edit.value)) {
        location.href = checkout.href
      }
    })
    return
  }

  const removeLink = event.target.closest('#shopping-cart a.theme-danger, #wishlist a.theme-danger, #address a.theme-danger')

  if (removeLink) {
    event.preventDefault()
    const key = removeLink.closest('.ocn-cart-remove')?.parentElement.querySelector('[name="key"]')
    if (key) cancelCartEdit(key.value)
    chain(() => request(removeLink.href, { button: removeLink }).then(async (result) => {
      const json = result.json || {}

      if (json.redirect) {
        if (key) return cartRedirect(json.redirect)
        location.href = redirectUrl(json.redirect)
        return
      }

      if (typeof json.error === 'string') {
        showAlert('danger', json.error)
      }

      if (json.success) {
        if (json.ocn_lists) syncLists(json.ocn_lists)
        showAlert('success', removeLink.closest('#wishlist') ? removedText('wishlist') : json.success)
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
    }), removeLink)
    return
  }

  const cookieReset = event.target.closest('[data-ocn-cookie-reset]')
  if (cookieReset) {
    event.preventDefault()
    const first = document.querySelector('#cookie button[value]')
    if (first) {
      first.focus()
      return
    }
    if (cookieReset.hasAttribute('aria-busy')) return
    chain(async () => {
      const { json } = await request(cookieReset.dataset.ocnCookieReset, { method: 'POST', button: cookieReset })
      if (json?.success) location.reload()
      else switchError()
    }, cookieReset)
    return
  }

  const choice = event.target.closest('#cookie button[value]')
  if (choice) {
    event.preventDefault()
    const banner = choice.closest('#cookie')
    if (banner.hasAttribute('aria-busy')) return
    banner.setAttribute('aria-busy', 'true')
    const buttons = banner.querySelectorAll('button')
    for (const button of buttons) button.disabled = true
    chain(async () => {
      const { json } = await request(choice.value)
      if (json?.success) {
        const agreed = new URL(choice.value, document.baseURI).searchParams.get('agree') === '1'
        document.getElementById('cookie')?.remove()
        document.dispatchEvent(new CustomEvent('ocn:cookie-confirmed', { detail: { agreed } }))
      } else {
        banner.removeAttribute('aria-busy')
        for (const button of buttons) button.disabled = false
        choice.focus()
        switchError()
      }
    }, choice, banner)
    return
  }

  const modalLink = event.target.closest('.modal-link')

  if (modalLink) {
    event.preventDefault()
    chain(() => request(modalLink.href).then((result) => {
      if (modalLink.closest('#cookie') && !result.text.includes('modal-information')) {
        switchError()
        return
      }
      removeDialog('modal-information')
      document.body.insertAdjacentHTML('beforeend', result.text)
      showModal(document.getElementById('modal-information'))
    }), modalLink)
  }
})

document.addEventListener('change', (event) => {
  const target = event.target

  if (!(target instanceof HTMLElement)) {
    return
  }

  if (target.matches('select[data-ocn-navigate]') && target.value) {
    visitListing(target.value, target)
    return
  }

  if (target.matches('.ocn-filters input[name="filter[]"]')) {
    syncFilters(target.closest('.ocn-filters'))
    return
  }

  if (target instanceof HTMLSelectElement && (target.id === 'input-country' || target.id.endsWith('-country') || /_country_id$/.test(target.name))) {
    chain(() => loadZones(target))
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
        await refreshCart()
        lockCheckout(false)
        nextMethod()
      }
    }), null, target.parentElement)
  }

  if (target.matches('#checkout-register input[name="account"]')) {
    for (const id of ['password', 'register-agree']) {
      document.getElementById(id)?.classList.toggle('d-none', target.value === '0')
    }
  }

  if (target.id === 'input-address-match') {
    const box = document.getElementById('shipping-address')

    if (box) {
      box.classList.toggle('d-none', target.checked)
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

let commentPending = null

function lockCommentConfirmation() {
  const button = document.querySelector('#checkout-payment #button-confirm:not(:disabled)')
  if (button) {
    button.disabled = true
    button.dataset.commentPending = ''
  }
  const error = document.getElementById('error-checkout-comment')
  const retry = document.getElementById('button-update-comment')
  if (error && retry) {
    error.textContent = commentPending?.error || ''
    error.classList.toggle('d-block', !!error.textContent)
    retry.hidden = !error.textContent
  }
}

document.addEventListener('input', (event) => {
  const field = event.target

  if (!(field instanceof HTMLTextAreaElement) || field.id !== 'input-comment' || !field.closest('#checkout-payment-method')) {
    return
  }

  clearTimeout(commentPending?.timer)
  const pending = { value: field.value }
  commentPending = pending
  lockCommentConfirmation()
  pending.timer = setTimeout(() => {
    chain(() => request(route('checkout/payment_method.comment'), {
      method: 'POST',
      body: new URLSearchParams({ comment: pending.value }),
      block: field.parentElement,
    }).then((result) => {
      if (commentPending !== pending) return
      const json = result.json || {}
      if (!json.success) {
        pending.error = json.error || (document.documentElement.lang.startsWith('ru')
          ? 'Комментарий не сохранён. Попробуйте ещё раз.'
          : 'Your comment was not saved. Please try again.')
        lockCommentConfirmation()
        return
      }
      commentPending = null
      const button = document.querySelector('#checkout-payment [data-comment-pending]')
      if (button) {
        delete button.dataset.commentPending
        button.disabled = false
      }
      showAlert('success', json.success)
    }))
  }, 500)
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
  // slideInit precedes append(), which performs the initial sizing and zoom.
  if (!slide.holderElement) return
  slide.calculateSize()

  if (typeof slide.updateContentSize === 'function') {
    slide.updateContentSize(true)
  }

  if (slide.isActive && typeof slide.zoomAndPanToInitial === 'function' && typeof slide.applyCurrentZoomPan === 'function') {
    slide.zoomAndPanToInitial()
    slide.applyCurrentZoomPan()
  }
}

function syncPhotoSizes(viewer) {
  const measure = ({ slide }) => {
    const content = slide.content
    const img = content.element
    if (!(img instanceof HTMLImageElement) || !img.naturalWidth || !img.naturalHeight) return
    const link = content.data.element
    if (link instanceof HTMLAnchorElement && link.href === content.data.src) {
      link.dataset.pswpWidth = String(img.naturalWidth)
      link.dataset.pswpHeight = String(img.naturalHeight)
    }
    writeSlideSize(content, { width: img.naturalWidth, height: img.naturalHeight })
  }
  // PhotoSwipe can finish a cached or preloaded image before a slide exists.
  // Let it fetch the full image only once, after opening the viewer.
  viewer.on('slideInit', measure)
  viewer.on('loadComplete', measure)
}

function initProductGallery() {
  closeProductGallery()
  const gallery = document.querySelector('.product-gallery')
  if (!(gallery instanceof HTMLElement)) return

  productLightbox = initItemGallery(gallery, lightbox => {
    lightbox.addFilter('domItemData', (itemData, element) => {
      const link = element instanceof HTMLAnchorElement ? element : element?.querySelector?.('a[href]')
      const size = productPhotoSize(link)
      itemData.width = size.width
      itemData.height = size.height
      itemData.w = size.width
      itemData.h = size.height
      return itemData
    })
    syncPhotoSizes(lightbox)
  })
}

initCartProduct({ chain, request, refreshCart, showAlert })
initCartDrawer({ chain, request, refreshCart, route, syncPaymentLock, totalsPending, showAlert })
initAccountTools({ chain, request, refreshCart, route, showAlert })
initCompareGallery({ browserUrl, productPhotoSize, syncPhotoSizes })

document.addEventListener('click', rememberListingProduct)

async function bootPage(compareCategory) {
  initDesk({ chain, request, refreshCart, route })
  initBasket(refreshCart)
  window.OcnSlider?.boot?.()
  initNavigation(window.bootstrap)
  initCompare({ browserUrl, chain, showAlert, switchError }, compareCategory)
  initItemOptions()
  initItemDetails()
  start()
  initProductGallery()
  initStickyBuy()
  initProductSections()
  initProductReviews()
  initProductBundle({ browserUrl, request, showAlert, refreshCart })
  initProductQuote(browserUrl)
  initLoadMore({
    browserUrl,
    onAppend(cards, url, page) {
      if (cards.length) syncLists(undefined, cards)
      for (const card of cards) initForms(card)
      if (location.pathname + location.search === renderedPath) {
        history.replaceState({ ...history.state, listingPage: page, listingUrl: renderedPath }, '')
      }
    }
  })
  await restoreListingProduct(loadMoreUntil)
}

window.addEventListener('pageshow', event => {
  if (event.persisted && confirmingOrder) location.reload()
})

window.addEventListener('popstate', event => {
  const version = ++navigationVersion
  if (location.pathname + location.search === renderedPath) return
  const url = location.href
  chain(async () => {
    if (version !== navigationVersion) return
    try {
      await refreshStorefront(url, { version, traverse: true, listingFocus: event.state?.listingFocus, listingScroll: event.state?.listingScroll })
    } catch (error) {
      console.warn(error)
      if (version !== navigationVersion) return
      // The browser already changed the URL. Let it render the actual response
      // (including 404) rather than keeping a previous category and its metadata.
      if (document.querySelector('.ocn-catalogue')) location.reload()
      else switchError()
    }
  }, null, document.querySelector('#product-list, #content'))
})

if (document.readyState === 'loading') {
  document.addEventListener('DOMContentLoaded', () => bootPage())
} else {
  bootPage()
}
