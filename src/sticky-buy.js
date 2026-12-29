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
  const action = panel.querySelector('[data-buy]')
  const edit = panel.querySelector('.ocn-buy-edit')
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
    edit.hidden = choose
    const count = quantity.valueAsNumber
    amount.textContent = price ? (count > 1 ? count + ' × ' : '') + price.textContent : ''
    action.querySelector('span').textContent = choose ? action.dataset.choose : action.dataset.buy
    action.querySelector('i').className = choose ? 'fa-solid fa-sliders' : 'fa-solid fa-cart-shopping'
    action.disabled = submit.disabled || submit.getAttribute('aria-busy') === 'true'
  }

  edit.addEventListener('click', () => {
    const field = form.querySelector('.ocn-options :is(select, input:not([type=hidden]), textarea, button):enabled') || quantity
    const target = formFocusTarget(field)
    target.focus({ preventScroll: true })
    target.scrollIntoView({ block: 'center' })
  }, { signal })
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
  const menu = document.querySelector('.ocn-menu-sticky')
  const bundle = document.getElementById('form-bundle')
  const restock = document.getElementById('restock')
  const alternatives = [bundle, restock].filter(Boolean)
  let frame
  function update() {
    frame = null
    const bottom = tabs?.offsetHeight ? tabs.getBoundingClientRect().top : innerHeight
    const bounds = menu?.getBoundingClientRect()
    const pin = parseFloat(document.body.style.getPropertyValue('--ocn-pin')) || 0
    const top = bounds && bounds.top <= pin + 1 && getComputedStyle(menu).position === 'sticky' ? Math.max(pin, bounds.bottom) : pin
    const hide = submit.getBoundingClientRect().bottom > top || alternatives.some(node => {
      const box = node.getBoundingClientRect()
      return box.height && box.bottom > top && box.top < bottom
    })
    if (panel.hidden !== hide) panel.hidden = hide
  }
  function schedule() {
    if (!frame) frame = requestAnimationFrame(update)
  }
  const resize = new ResizeObserver(schedule)
  for (const node of [document.body, form, tabs, menu, ...alternatives]) if (node) resize.observe(node)
  if (menu) {
    const pin = new MutationObserver(schedule)
    pin.observe(menu, { attributes: true, attributeFilter: ['data-ocn-menu-sticky'] })
    signal.addEventListener('abort', () => pin.disconnect(), { once: true })
  }
  window.addEventListener('scroll', schedule, { passive: true, signal })
  window.addEventListener('resize', schedule, { signal })
  update()
  sync()
  cleanup = () => {
    controller.abort()
    resize.disconnect()
    cancelAnimationFrame(frame)
    changes.disconnect()
  }
}
