const phone = window.matchMedia('(width < 1024px)')
let currentBody
let cleanup

export function initNavigation(bs) {
  // A page swap replaces the body. Retire observers and Bootstrap instances
  // belonging to the previous page before wiring up its replacement.
  if (currentBody === document.body) return
  cleanup?.()
  currentBody = document.body
  const body = currentBody
  const events = new AbortController()
  const { signal } = events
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

  const tabObserver = new ResizeObserver(() => {
    body.style.setProperty('--ocn-tabbar-height', tabs.offsetHeight + 'px')
  })
  if (tabs) tabObserver.observe(tabs)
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
    for (const dialog of [catalog, search, cart?.querySelector('dialog')]) {
      if (dialog) bs.Drawer.getInstance(dialog)?.dispose()
    }
    for (const trigger of body.querySelectorAll('#top [data-bs-toggle="menu"], [data-ocn-menu-parent]')) {
      bs.Menu.getInstance(trigger)?.dispose()
    }
  }
}
