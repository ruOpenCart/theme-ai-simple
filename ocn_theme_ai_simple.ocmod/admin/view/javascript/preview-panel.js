(() => {
  'use strict'

  const panel = document.querySelector('dialog[data-preview-panel]')
  if (!panel) return
  const layout = panel.parentElement
  const reset = document.querySelector('[data-settings-reset]')
  reset?.addEventListener('click', () => {
    if (!confirm(reset.dataset.confirm)) return
    layout.querySelector('[data-settings-history]')?.dispatchEvent(new Event('ocn:settings-reload'))
    location.reload()
  })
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

  // Keep the sample's layout width independent of the space beside the editor.
  const devices = [...panel.querySelectorAll('[data-device]')]
  const screens = [...panel.querySelectorAll('[data-preview-screen]')]
  for (const screen of screens) {
    const viewport = document.createElement('div')
    viewport.className = 'ocn-preview-viewport'
    screen.before(viewport)
    viewport.append(screen)
  }
  function fitScreens() {
    for (const screen of screens) {
      const viewport = screen.parentElement
      if (!screen.offsetWidth || !viewport.clientWidth) continue
      const scale = Math.min(1, viewport.clientWidth / screen.offsetWidth)
      screen.style.transform = 'scale(' + scale + ')'
      viewport.style.height = Math.ceil(screen.offsetHeight * scale) + 'px'
    }
  }
  const observer = new ResizeObserver(fitScreens)
  for (const screen of screens) {
    observer.observe(screen)
    observer.observe(screen.parentElement)
  }
  function sizeSample(size) {
    // Editing a laptop or wide desktop column count previews that exact range.
    const extra = { lg: 1120, xxl: 1600 }[size]
    const active = extra ? 'xl' : size
    for (const button of devices) {
      const selected = button.dataset.device === active
      const width = selected && extra ? extra : Number(button.dataset.width)
      button.setAttribute('aria-pressed', String(selected))
      button.querySelector('small').textContent = width + ' px'
      if (selected) for (const screen of screens) screen.style.width = width + 'px'
    }
    fitScreens()
  }
  const phone = matchMedia('(max-width: 767px)')
  const tablet = matchMedia('(max-width: 1023px)')
  let chosen = false
  panel.addEventListener('click', event => {
    const button = event.target.closest('[data-device]')
    if (!button) return
    if (event.isTrusted) chosen = true
    sizeSample(button.dataset.device)
  })
  layout.addEventListener('input', event => {
    if (!event.target.matches('select[data-size]')) return
    chosen = true
    sizeSample(event.target.dataset.size)
  })
  function syncDevice() {
    if (chosen) return
    const size = phone.matches ? 'sm' : tablet.matches ? 'md' : 'xl'
    devices.find(button => button.dataset.device === size).click()
  }
  phone.addEventListener('change', syncDevice)
  tablet.addEventListener('change', syncDevice)
  syncDevice()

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
  const tabs = layout.querySelector('form [role="tablist"]')
  if (tabs) {
    new ResizeObserver(() => {
      panel.style.setProperty('--ocn-tabs-height', tabs.getBoundingClientRect().height + 'px')
    }).observe(tabs, { box: 'border-box' })
  }
  new ResizeObserver(() => {
    const fits = layout.clientWidth >= 920
    if (fits === canPin) return
    canPin = fits
    placement.hidden = !canPin
    if (panel.open && pinned) display(canPin ? 'pinned' : 'drawer', panel.contains(document.activeElement))
  }).observe(layout)
  display(canPin && pinned && preference('open') !== '0' ? 'pinned' : 'closed', false)
})()
