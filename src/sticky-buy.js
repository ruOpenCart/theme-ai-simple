import { formFocusTarget } from './forms.js'

let cleanup

// The fixed button uses the original form, including validation, files and options.
export function initStickyBuy() {
  cleanup?.()
  cleanup = null
  const panel = document.querySelector('#product-info .ocn-sticky-buy')
  const form = document.querySelector('#product-info #form-product')
  if (!panel || !form) return
  const submit = form.querySelector('#button-cart')
  const quantity = form.elements.namedItem('quantity')
  const price = document.querySelector('#product-info .ocn-item-panel .price-new')
  const action = panel.querySelector('button')
  const amount = panel.querySelector('[data-sticky-price]')
  const controller = new AbortController()
  const { signal } = controller

  function missingField() {
    return [...form.elements].find(field => {
      if (field.disabled) return false
      if (field.hasAttribute('data-ocn-required-upload')) return !field.value
      const group = field.closest('[data-ocn-required-group]')
      if (group) return !group.querySelector('input:checked:not(:disabled)')
      return field.willValidate && !field.validity.valid
    })
  }

  function sync() {
    const choose = !!missingField()
    const count = quantity.valueAsNumber
    amount.textContent = price ? (count > 1 ? count + ' × ' : '') + price.textContent : ''
    action.querySelector('span').textContent = choose ? action.dataset.choose : action.dataset.buy
    action.querySelector('i').className = choose ? 'fa-solid fa-sliders' : 'fa-solid fa-cart-shopping'
    action.disabled = submit.disabled || submit.getAttribute('aria-busy') === 'true'
  }

  action.addEventListener('click', () => {
    const field = missingField()
    if (field) {
      const target = field.closest('.ocn-option-file')?.querySelector('button') || formFocusTarget(field)
      target.focus({ preventScroll: true })
      target.scrollIntoView({ block: 'center' })
    } else if (!submit.disabled && submit.getAttribute('aria-busy') !== 'true') {
      form.requestSubmit(submit)
    }
  }, { signal })
  form.addEventListener('input', sync, { signal })
  form.addEventListener('change', sync, { signal })
  const changes = new MutationObserver(sync)
  changes.observe(submit, { attributes: true, attributeFilter: ['aria-busy', 'disabled'] })
  if (price) changes.observe(price, { childList: true, characterData: true, subtree: true })
  const tabs = document.getElementById('ocn-tabbar')
  const bundle = document.getElementById('form-bundle')
  const restock = document.getElementById('restock')
  let visibility
  function observe() {
    visibility?.disconnect()
    const visible = new Set()
    visibility = new IntersectionObserver(entries => {
      for (const entry of entries) {
        if (entry.isIntersecting) visible.add(entry.target)
        else visible.delete(entry.target)
      }
      panel.hidden = visible.size > 0
    }, { rootMargin: '0px 0px -' + (tabs?.offsetHeight || 0) + 'px 0px' })
    visibility.observe(submit)
    if (bundle) visibility.observe(bundle)
    if (restock) visibility.observe(restock)
  }
  const resize = new ResizeObserver(observe)
  if (tabs) resize.observe(tabs)
  observe()
  sync()
  cleanup = () => {
    controller.abort()
    resize.disconnect()
    visibility.disconnect()
    changes.disconnect()
  }
}
