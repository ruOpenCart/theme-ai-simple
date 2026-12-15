(() => {
  'use strict'

  const panel = document.querySelector('dialog[data-preview-panel]')
  if (!panel) return
  const layout = panel.parentElement
  const trigger = document.querySelector('[data-preview-open]')
  const close = panel.querySelector('[data-preview-close]')
  const pin = panel.querySelector('[data-preview-pin]')
  const desktop = window.matchMedia('(min-width: 1161px)')
  const key = 'ocn.preview.' + panel.dataset.previewPanel

  function preference(name, value) {
    try {
      if (value === undefined) return localStorage.getItem(key + '.' + name)
      localStorage.setItem(key + '.' + name, value)
    } catch {
      // The panel remains usable when storage is unavailable.
    }
  }

  function appearance(mode) {
    panel.dataset.appearance = mode
    for (const button of panel.querySelectorAll('[data-preview-mode]')) {
      button.setAttribute('aria-pressed', String(button.dataset.previewMode === mode))
    }
    for (const sample of panel.querySelectorAll('[data-preview-sample]')) {
      sample.hidden = sample.dataset.previewSample !== mode
    }
  }
  for (const button of panel.querySelectorAll('[data-preview-mode]')) {
    button.addEventListener('click', () => {
      appearance(button.dataset.previewMode)
      preference('appearance', panel.dataset.appearance)
    })
  }
  appearance(preference('appearance') === 'dark' ? 'dark' : 'light')

  if (panel.querySelector('[data-device]')) {
    const phone = window.matchMedia('(max-width: 767px)')
    let chosen = false
    panel.addEventListener('click', event => {
      if (event.isTrusted && event.target.closest('[data-device]')) chosen = true
    })
    layout.addEventListener('change', event => {
      if (event.target.matches('select[data-size]')) chosen = true
    })
    function syncDevice() {
      if (!chosen) panel.querySelector(phone.matches ? '[data-device="sm"]' : '[data-device="xl"]').click()
    }
    phone.addEventListener('change', syncDevice)
    syncDevice()
  }

  let pinned = preference('pinned') === '1'
  function display(mode, focus = true) {
    if (panel.open) panel.close()
    const docked = mode === 'pinned'
    layout.classList.toggle('ocn-preview-pinned', docked)
    trigger.setAttribute('aria-expanded', String(mode !== 'closed'))
    pin.hidden = !desktop.matches
    pin.setAttribute('aria-pressed', String(docked))
    pin.title = docked ? pin.dataset.unpin : pin.dataset.pin
    pin.setAttribute('aria-label', pin.title)
    if (docked) {
      // Restore a non-modal panel without stealing focus from the editor.
      panel.open = true
    } else if (mode === 'drawer') {
      panel.showModal()
    }
    if (focus) {
      const target = mode === 'closed' ? trigger : docked ? pin : close
      target.focus({ preventScroll: true })
    }
  }
  function dismiss() {
    if (desktop.matches) {
      pinned = false
      preference('pinned', '0')
    }
    display('closed')
  }
  trigger.addEventListener('click', () => panel.open ? dismiss() : display('drawer'))
  close.addEventListener('click', dismiss)
  panel.addEventListener('cancel', event => {
    event.preventDefault()
    dismiss()
  })
  panel.addEventListener('keydown', event => {
    if (event.key === 'Escape' && !event.defaultPrevented && !panel.matches(':modal')) {
      event.preventDefault()
      dismiss()
    }
  })
  panel.addEventListener('click', event => {
    if (event.target === panel && panel.matches(':modal') && event.clientX < panel.getBoundingClientRect().left) dismiss()
  })
  pin.addEventListener('click', () => {
    if (!desktop.matches) return
    pinned = !pinned
    preference('pinned', pinned ? '1' : '0')
    display(pinned ? 'pinned' : 'drawer')
  })
  desktop.addEventListener('change', () => {
    const focused = panel.contains(document.activeElement)
    if (desktop.matches && pinned) display('pinned', focused)
    else if (layout.classList.contains('ocn-preview-pinned')) display('closed', focused)
    else pin.hidden = !desktop.matches
  })
  display(desktop.matches && pinned ? 'pinned' : 'closed', false)
})()
