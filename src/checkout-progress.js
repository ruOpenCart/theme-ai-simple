function checkoutParts(layout) {
  const details = layout.querySelector('#checkout-register, #checkout-shipping-address, #checkout-payment-address')
  const shipping = layout.querySelector('#checkout-shipping-method')
  const payment = layout.querySelector('#checkout-payment-method')
  const order = layout.querySelector('#checkout-confirm')
  const register = layout.querySelector('#form-register')
  return {
    details, shipping, payment, order,
    saved: (!register || register.dataset.saved === 'true') && !layout.hasAttribute('data-checkout-dirty'),
    shipped: !shipping || Boolean(shipping.querySelector('#input-shipping-code')?.value),
    paid: Boolean(payment?.querySelector('#input-payment-code')?.value)
  }
}

export function updateCheckoutProgress() {
  const layout = document.querySelector('.ocn-checkout-layout:has([data-checkout-progress])')
  if (!layout) return
  const parts = checkoutParts(layout)
  const current = !parts.saved ? 'details' : !parts.shipped ? 'shipping' : !parts.paid ? 'payment' : 'order'
  for (const button of layout.querySelectorAll('[data-checkout-step]')) {
    const key = button.dataset.checkoutStep
    button.hidden = !parts[key]
    if (current === key) button.setAttribute('aria-current', 'step')
    else button.removeAttribute('aria-current')
  }
}

export function initCheckoutProgress() {
  const progress = document.querySelector('[data-checkout-progress]')
  if (!progress || progress.dataset.ready) return
  progress.dataset.ready = '1'
  const layout = progress.closest('.ocn-checkout-layout')
  const status = layout.querySelector('[data-checkout-progress-status]')
  progress.addEventListener('click', event => {
    const button = event.target.closest('[data-checkout-step]')
    if (!button) return
    const step = button.dataset.checkoutStep
    const parts = checkoutParts(layout)
    const blocked = !parts.saved && step !== 'details' && step !== 'order'
    const target = parts[blocked ? 'details' : step]
    if (!target) return
    status.textContent = blocked ? layout.dataset.saveContact : ''
    target.tabIndex = -1
    target.focus({ preventScroll: true })
    target.scrollIntoView({ block: 'start' })
  })
  updateCheckoutProgress()
  progress.hidden = false
}
