import { initCardPhotos } from './catalog130.js'
import { initForms, disposeForms } from './forms.js'
import { initProductQuote, disposeProductQuote } from './product-quote.js'

let pending

export function closeQuickView() {
  pending?.abort()
  document.getElementById('ocn-quick')?.close()
}

export function initQuickView({ route, browserUrl, chain }) {
  initCardPhotos(route)
  // Delegate so filtering and "Show more" need no new listeners.
  document.addEventListener('click', event => {
    const button = event.target.closest('#product-list [data-quick-id], #ocn-quick[open] a[data-variant-id]')
    if (!button || event.defaultPrevented || event.button || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return
    const current = button.closest('#ocn-quick')
    const link = current ? button : button.closest('.ocn-product-card').querySelector('a[data-ocn-product-href]')
    const inline = document.querySelector('#ocn-quick.ocn-inline-options')
    if (!link || (!current && !inline && document.getElementById('form-product'))) return
    if (!current && inline) {
      const same = inline.closest('.ocn-product-card')?.contains(button) && button.type === 'submit'
      inline.close()
      inline.remove()
      if (same) {
        event.preventDefault()
        return
      }
    }
    event.preventDefault()
    if (current?.hasAttribute('aria-busy')) return
    const productId = current ? button.dataset.variantId : button.dataset.quickId
    pending?.abort()
    const controller = new AbortController()
    pending = controller
    chain(async () => {
      const { signal } = controller
      if (signal.aborted || !button.isConnected || (current && !current.open)) return
      const content = current?.querySelector('.ocn-quick-content')
      if (current) {
        current.setAttribute('aria-busy', 'true')
        content.inert = true
      }
      try {
        const response = await fetch(route('extension/ocn_theme_ai_simple/product/quick', {
          product_id: productId
        }), { signal, headers: { 'X-Requested-With': 'XMLHttpRequest' } })
        if (!response.ok) throw new Error('Product unavailable')
        const template = document.createElement('template')
        template.innerHTML = await response.text()
        if (signal.aborted || !button.isConnected || (current && !current.open)) return
        const dialog = template.content.querySelector('dialog#ocn-quick')
        if (!dialog) throw new Error('Quick view unavailable')
        if (current) {
          const next = dialog.querySelector('.ocn-quick-content')
          if (!next || dialog.dataset.productId !== productId) throw new Error('Unexpected variant')
          const axis = button.closest('[data-variant-group]').dataset.variantGroup
          disposeForms(content)
          disposeProductQuote(content)
          content.replaceWith(next)
          current.dataset.productId = productId
          initForms(next)
          initProductQuote(browserUrl)
          const title = next.querySelector('#ocn-quick-title')
          const status = current.querySelector('[data-variant-status]')
          status.textContent = status.dataset.variantStatus + ' ' + title.textContent
          const selected = next.querySelector(`[data-variant-group="${axis}"] [aria-current="true"]`)
          const focus = selected || current.querySelector('[data-quick-close]')
          focus.focus({ preventScroll: true })
          focus.scrollIntoView({ block: 'nearest' })
          return
        }
        // The eye always previews. The purchase action skips a second click
        // when a file, date or subscription needs the full product page.
        if (button.type === 'submit' && !dialog.querySelector('#form-product')) {
          link.click()
          return
        }
        show(dialog, button, browserUrl)
      } catch {
        if (!signal.aborted && current?.open) location.assign(browserUrl(link.href))
        else if (!signal.aborted && !current && link.isConnected) link.click()
      } finally {
        if (current) {
          content.inert = false
          current.removeAttribute('aria-busy')
        }
        if (pending === controller) pending = null
      }
    }, button)
  })
  window.addEventListener('pagehide', closeQuickView)
}

function show(dialog, trigger, browserUrl) {
  const inline = trigger.type === 'submit'
  if (inline) {
    dialog.classList.add('ocn-inline-options')
    dialog.setAttribute('closedby', 'closerequest')
    trigger.setAttribute('aria-expanded', 'true')
    dialog.querySelector('.ocn-quick-top span').textContent = trigger.querySelector('.ocn-card-buy').textContent
    trigger.closest('.ocn-product-card').append(dialog)
  } else {
    document.body.append(dialog)
  }
  dialog.querySelector('[data-quick-close]').addEventListener('click', () => dialog.close())
  dialog.addEventListener('click', event => {
    const gallery = event.target.closest('.ocn-quick-gallery')
    if (!gallery) return
    const buttons = [...gallery.querySelectorAll('.ocn-quick-thumbs button')]
    const step = event.target.closest('[data-quick-step]')
    let index = buttons.indexOf(event.target.closest('.ocn-quick-thumbs button'))
    if (step && buttons.length) {
      const active = buttons.findIndex(button => button.getAttribute('aria-pressed') === 'true')
      index = (Math.max(0, active) + Number(step.dataset.quickStep) + buttons.length) % buttons.length
    }
    if (index < 0) return
    const thumb = buttons[index]
    gallery.querySelector('[data-quick-photo]').src = thumb.querySelector('img').src
    gallery.querySelector('[data-quick-index]').textContent = (index + 1) + ' / ' + buttons.length
    for (const button of buttons) button.setAttribute('aria-pressed', String(button === thumb))
  })
  dialog.addEventListener('close', () => {
    if (inline) trigger.setAttribute('aria-expanded', 'false')
    if (dialog.isConnected) pending?.abort()
    disposeForms(dialog)
    disposeProductQuote(dialog)
    dialog.remove()
    if (trigger.isConnected && !document.getElementById('ocn-quick')) trigger.focus({ preventScroll: true })
  }, { once: true })
  if (inline) {
    dialog.show()
    dialog.scrollIntoView({ block: 'nearest' })
  } else dialog.showModal()
  initForms(dialog)
  initProductQuote(browserUrl)
}
