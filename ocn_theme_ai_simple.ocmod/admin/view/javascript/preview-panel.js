(() => {
  'use strict'

  const panel = document.querySelector('dialog[data-preview-panel]')
  if (!panel) return
  const layout = panel.parentElement
  const trigger = document.querySelector('[data-preview-open]')
  const close = panel.querySelector('[data-preview-close]')
  const pin = panel.querySelector('[data-preview-pin]')
  const drawer = panel.querySelector('[data-preview-drawer]')
  const placement = panel.querySelector('[data-preview-placement]')
  let canPin = layout.clientWidth >= 920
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
    placement.hidden = !canPin
    pin.setAttribute('aria-pressed', String(docked))
    drawer.setAttribute('aria-pressed', String(!docked))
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
    preference('open', '0')
    display('closed')
  }
  trigger.addEventListener('click', () => {
    if (panel.open) return dismiss()
    preference('open', '1')
    display(pinned && canPin ? 'pinned' : 'drawer')
  })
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
  function choosePosition(dock) {
    if (!canPin || pinned === dock) return
    pinned = dock
    preference('pinned', pinned ? '1' : '0')
    preference('open', '1')
    display(pinned ? 'pinned' : 'drawer', false)
    ;(pinned ? pin : drawer).focus({ preventScroll: true })
  }
  pin.addEventListener('click', () => choosePosition(true))
  drawer.addEventListener('click', () => choosePosition(false))
  new ResizeObserver(() => {
    const fits = layout.clientWidth >= 920
    if (fits === canPin) return
    canPin = fits
    placement.hidden = !canPin
    if (panel.open && pinned) display(canPin ? 'pinned' : 'drawer', panel.contains(document.activeElement))
  }).observe(layout)
  display(canPin && pinned && preference('open') !== '0' ? 'pinned' : 'closed', false)
})()
