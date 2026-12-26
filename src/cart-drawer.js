const edits = new Map()
const line = '[data-mini-key]'
const quantity = '[data-mini-quantity]'
let saving = false

export function drawerPending() {
  return saving
}

function syncButtons(input) {
  for (const button of input.parentElement.querySelectorAll('[data-mini-step]')) {
    const bound = button.dataset.miniStep === '1' ? input.max : input.min
    button.setAttribute('aria-disabled', String(input.value === bound))
  }
}

// Keep the native dialog, its Bootstrap instance and the opener in the document.
export function updateCartDrawer(cart, html) {
  const drawer = cart.querySelector('#cart-offcanvas')
  const opener = cart.querySelector('[data-ocn-cart-count]')
  if (!drawer || !opener) return false
  const template = document.createElement('template')
  template.innerHTML = html
  const next = template.content.querySelector('#cart-offcanvas')
  const trigger = template.content.querySelector('[data-ocn-cart-count]')
  if (!next || !trigger) return false

  const active = document.activeElement
  const row = active.closest(line)
  const rows = [...next.querySelectorAll(line)]
  const position = [...drawer.querySelectorAll(line)].indexOf(row)
  const scroll = drawer.querySelector('.drawer-body').scrollTop
  for (const item of rows) {
    const edit = edits.get(item.dataset.miniKey)
    const input = item.querySelector(quantity)
    if (edit?.remove) item.inert = true
    else if (edit || (row?.dataset.miniKey === item.dataset.miniKey && active.matches(quantity) && !active.validity.valid)) {
      input.value = edit?.value ?? active.value
      syncButtons(input)
    }
  }

  opener.dataset.ocnCartCount = trigger.dataset.ocnCartCount
  opener.replaceChildren(...trigger.childNodes)
  drawer.replaceChildren(...next.childNodes)
  if (!drawer.open) return true
  drawer.querySelector('.drawer-body').scrollTop = scroll
  const target = rows.find(item => item.dataset.miniKey === row?.dataset.miniKey)
    || rows[Math.min(position, rows.length - 1)]
  const control = ['[data-mini-step="-1"]', '[data-mini-step="1"]', quantity, '.ocn-mini-remove',
    '.ocn-mini-name', '[data-ocn-href="cart"]', '[data-ocn-href="checkout"]'].find(selector => active.matches(selector))
  const focus = control && (target || drawer).querySelector(control)
  const fallback = drawer.querySelector('.ocn-mini-empty button') || drawer.querySelector('.drawer-header .btn-close')
  const restored = focus || fallback
  restored?.focus({ preventScroll: true })
  return true
}

export function initCartDrawer({ chain, request, refreshCart, route, syncPaymentLock, totalsPending, showAlert }) {
  let destination
  let changedAt

  async function save() {
    let failed = false
    try {
      while (edits.size) {
        // Fold rapid taps into a single absolute quantity per cart line.
        while (Date.now() < changedAt) await new Promise(resolve => setTimeout(resolve, changedAt - Date.now()))
        for (const [key, edit] of [...edits]) {
          if (edits.get(key) !== edit) continue
          const body = new URLSearchParams({ key })
          if (edit.remove) {
            if (document.getElementById('checkout-confirm')) body.set('ocn_checkout', '1')
          } else body.set('quantity', edit.value)
          const { json } = await request(edit.remove || route('checkout/cart.edit'), { method: 'POST', body })
          // Core redirects to the empty cart when the last line is removed.
          if (!json?.success && !(edit.remove && json?.redirect && !json.error)) failed = true
          if (edits.get(key) === edit) edits.delete(key)
        }
        if (!edits.size) await refreshCart(null, true)
      }
    } catch (error) {
      failed = true
      edits.clear()
      throw error
    } finally {
      saving = false
      syncPaymentLock()
      const link = destination
      destination = null
      if (failed) {
        const message = document.documentElement.lang.startsWith('ru')
          ? 'Не удалось обновить корзину. Проверьте количество товаров.'
          : 'Could not update the cart. Check the item quantities.'
        const body = document.querySelector('#cart-offcanvas[open] .drawer-body')
        if (!body) showAlert('danger', message)
        else {
          const notice = document.createElement('div')
          notice.className = 'alert theme-danger'
          notice.setAttribute('role', 'alert')
          notice.textContent = message
          body.prepend(notice)
          body.scrollTop = 0
        }
      } else if (link && !totalsPending() && !document.querySelector('#cart [data-ocn-cart-count="0"]')) {
        location.href = link
      }
    }
  }

  function enqueue(row, edit) {
    edits.set(row.dataset.miniKey, edit)
    changedAt = Date.now() + (edit.remove ? 0 : 320)
    if (saving) return
    saving = true
    syncPaymentLock()
    chain(save)
  }

  document.addEventListener('click', event => {
    const step = event.target.closest('[data-mini-step]')
    if (step) {
      const input = step.parentElement.querySelector(quantity)
      if (!input.validity.valid) input.value = input.defaultValue
      const before = input.value
      input.stepUp(Number(step.dataset.miniStep))
      if (before !== input.value) input.dispatchEvent(new Event('input', { bubbles: true }))
      return
    }
    const link = event.target.closest('#cart-offcanvas .drawer-footer a, .ocn-cart-actions a.theme-primary')
    if (saving && link) {
      event.preventDefault()
      event.stopPropagation()
      destination = link.href
      changedAt = 0
    }
  }, true)

  document.addEventListener('input', ({ target }) => {
    if (!target.matches(quantity)) return
    syncButtons(target)
    if (target.validity.valid) enqueue(target.closest(line), { value: target.value })
  })
  document.addEventListener('change', ({ target }) => {
    if (target.matches(quantity) && !target.validity.valid) {
      target.value = edits.get(target.closest(line).dataset.miniKey)?.value ?? target.defaultValue
      syncButtons(target)
    }
  })
  document.addEventListener('keydown', event => {
    if (event.key === 'Enter' && event.target.matches(quantity)) {
      event.preventDefault()
      if (event.target.reportValidity()) changedAt = 0
    }
  })
  document.addEventListener('submit', event => {
    const form = event.target
    if (!form.matches('#cart-offcanvas [data-ocn-cart-product]')) return
    event.preventDefault()
    const row = form.closest(line)
    if (edits.get(row.dataset.miniKey)?.remove) return
    form.querySelector('button').setAttribute('aria-disabled', 'true')
    row.querySelector('.ocn-mini-qty').inert = true
    enqueue(row, { remove: form.action })
  }, true)
}
