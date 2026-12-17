const phone = window.matchMedia('(width < 1024px)')
let currentBody
let cleanup

function initBackTop(body, signal) {
  const button = body.querySelector('#ocn-back-top')
  if (!button) return
  const image = button.querySelector('img')
  if (image) {
    image.addEventListener('error', () => image.remove(), { signal })
    if (image.complete && !image.naturalWidth) image.remove()
  }
  const threshold = Number(button.dataset.threshold)
  function sync() {
    const hide = scrollY <= threshold
    if (button.hidden !== hide) button.hidden = hide
  }
  button.addEventListener('click', () => {
    const first = body.querySelector('#top, header')
    if (first) {
      if (!first.hasAttribute('tabindex')) first.tabIndex = -1
      first.focus({ preventScroll: true })
    }
    window.scrollTo({ top: 0, behavior: matchMedia('(prefers-reduced-motion: reduce)').matches ? 'instant' : 'smooth' })
  }, { signal })
  window.addEventListener('scroll', sync, { passive: true, signal })
  window.addEventListener('pageshow', sync, { signal })
  sync()
}

function initPreferences(body, signal) {
  const script = document.getElementById('ocn-appearance')
  if (!script || !window.ocnAppearance) return
  const config = JSON.parse(script.dataset.config)
  const prefs = window.ocnAppearance(config)
  body.querySelector('aside.ocn-notice button')?.addEventListener('click', prefs.dismissNotice, { signal })
  const panel = body.querySelector('[data-ocn-preferences]')
  const menu = body.querySelector('.ocn-menu-sticky')
  const reset = panel?.querySelector('[data-ocn-restore]')
  const fields = panel?.querySelectorAll('[data-ocn-setting]') || []
  const modes = body.querySelector('[data-ocn-mode-menu]')
  const trigger = modes?.querySelector('[data-bs-toggle]')
  const modeLabel = trigger?.getAttribute('aria-label')
  function refresh() {
    const { value, modified } = prefs.apply()
    if (menu && config.permissions.includes('menu_sticky')) menu.dataset.ocnMenuSticky = value.menu_sticky
    if (menu && config.permissions.includes('menu_full_width')) menu.dataset.ocnMenuFull = value.menu_full_width
    for (const option of modes?.querySelectorAll('[data-ocn-mode]') || []) {
      const selected = option.dataset.ocnMode === value.mode
      option.setAttribute('aria-pressed', String(selected))
      if (selected) {
        trigger.firstElementChild.className = option.firstElementChild.className
        const label = option.textContent.trim()
        trigger.querySelector('[data-ocn-mode-label]').textContent = label
        trigger.title = modeLabel + ' — ' + label
        trigger.setAttribute('aria-label', trigger.title)
      }
    }
    for (const field of fields) {
      const key = field.dataset.ocnSetting
      if (field.type === 'checkbox') {
        field.checked = value[key] === '1'
      } else field.checked = value[key] === field.value
    }
    if (reset) reset.disabled = !modified
  }
  modes?.addEventListener('click', event => {
    const option = event.target.closest('[data-ocn-mode]')
    if (!option) return
    prefs.select('mode', option.dataset.ocnMode)
    refresh()
  }, { signal })
  panel?.addEventListener('change', event => {
    const input = event.target
    if (!input.matches('[data-ocn-setting]')) return
    prefs.select(input.dataset.ocnSetting, input.type === 'checkbox' ? (input.checked ? '1' : '0') : input.value)
    refresh()
  }, { signal })
  reset?.addEventListener('click', () => {
    prefs.reset()
    refresh()
  }, { signal })
  window.addEventListener('storage', event => {
    if (event.key === null || event.key.startsWith(prefs.prefix)) refresh()
  }, { signal })
  prefs.system.addEventListener('change', refresh, { signal })
  window.addEventListener('pageshow', refresh, { signal })
  refresh()
}

export function initNavigation(bs) {
  // A page swap replaces the body. Retire observers and Bootstrap instances
  // belonging to the previous page before wiring up its replacement.
  if (currentBody === document.body) return
  cleanup?.()
  currentBody = document.body
  const body = currentBody
  const events = new AbortController()
  const { signal } = events
  initPreferences(body, signal)
  const top = body.querySelector('#top > .container')
  const logo = body.querySelector('#logo')
  const desktopBrand = body.querySelector('[data-ocn-brand]')
  const catalog = body.querySelector('#navbar-menu')
  const menu = body.querySelector('#menu')
  const tabs = body.querySelector('#ocn-tabbar')
  const cart = body.querySelector('#cart')
  const count = tabs?.querySelector('.ocn-cart-count')
  const search = body.querySelector('#ocn-search-offcanvas')
  const parents = body.querySelectorAll('[data-ocn-menu-parent]')
  const buttons = body.querySelectorAll('.ocn-submenu-toggle')

  const compactAccount = window.matchMedia('(width < 768px)')
  for (const panel of body.querySelectorAll('.ocn-account-menu')) {
    const section = panel.closest('[id^="account-"]')?.id
    for (const link of panel.querySelectorAll('[data-account-section]')) {
      if ('account-' + link.dataset.accountSection === section) link.setAttribute('aria-current', 'page')
    }
    const syncPanel = () => { panel.open = !compactAccount.matches }
    syncPanel()
    compactAccount.addEventListener('change', syncPanel, { signal })
  }

  function syncCartCount() {
    if (!count) return
    const quantity = cart?.querySelector('[data-ocn-cart-count]')?.dataset.ocnCartCount || '0'
    count.hidden = quantity === '0'
    count.textContent = Number(quantity) > 99 ? '99+' : quantity
  }

  // common/cart.info replaces the drawer, including any open dialog.
  const cartObserver = new MutationObserver(records => {
    for (const record of records) {
      for (const node of record.removedNodes) {
        if (node instanceof HTMLDialogElement) bs.Drawer.getInstance(node)?.dispose()
      }
    }
    syncCartCount()
  })
  if (cart) cartObserver.observe(cart, { childList: true })
  syncCartCount()

  const cookie = body.querySelector(':scope > .ocn-cookie')
  const purchase = body.querySelector('.ocn-sticky-buy')
  initBackTop(body, signal)
  const tabObserver = new ResizeObserver(() => {
    if (tabs) body.style.setProperty('--ocn-tabbar-height', tabs.offsetHeight + 'px')
    if (cookie) body.style.setProperty('--ocn-cookie-height', cookie.offsetHeight + 'px')
    if (purchase) body.style.setProperty('--ocn-purchase-height', purchase.offsetHeight + 'px')
  })
  if (tabs) tabObserver.observe(tabs)
  if (cookie) tabObserver.observe(cookie)
  if (purchase) tabObserver.observe(purchase)
  if (!catalog) tabs?.querySelector('[aria-controls="navbar-menu"]')?.remove()
  search?.addEventListener('shown.bs.drawer', () => search.querySelector('input')?.focus(), { signal })

  for (const button of buttons) {
    button.addEventListener('click', () => {
      const expand = button.getAttribute('aria-expanded') !== 'true'
      for (const item of buttons) item.setAttribute('aria-expanded', String(item === button && expand))
    }, { signal })
  }

  function syncNavigation() {
    if (logo && top && desktopBrand) {
      if (phone.matches) top.prepend(logo)
      else desktopBrand.append(logo)
    }
    if (!catalog || !menu) return
    // A mobile drawer must live outside the desktop navbar's stacking context.
    if (phone.matches) {
      body.append(catalog)
    } else {
      if (catalog.open) bs.Drawer.getInstance(catalog)?.dispose()
      menu.append(catalog)
    }
    for (const button of buttons) button.setAttribute('aria-expanded', 'false')
    for (const link of parents) {
      if (phone.matches) {
        bs.Menu.getInstance(link)?.dispose()
        link.removeAttribute('data-bs-toggle')
        link.removeAttribute('aria-expanded')
        link.classList.remove('show')
        link.parentElement.querySelector('.menu').classList.remove('show')
      } else {
        link.dataset.bsToggle = 'menu'
        link.setAttribute('aria-expanded', 'false')
      }
    }
  }
  syncNavigation()
  phone.addEventListener('change', syncNavigation, { signal })

  cleanup = () => {
    events.abort()
    cartObserver.disconnect()
    tabObserver.disconnect()
    for (const dialog of [catalog, search, cart?.querySelector('dialog'), body.querySelector('#ocn-preferences')]) {
      if (dialog) bs.Drawer.getInstance(dialog)?.dispose()
    }
    for (const trigger of body.querySelectorAll('#top [data-bs-toggle="menu"], [data-ocn-menu-parent]')) {
      bs.Menu.getInstance(trigger)?.dispose()
    }
  }
}
