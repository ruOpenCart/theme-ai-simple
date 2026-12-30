import { initCatalogueCards } from './catalogue-cards.js'
import { initMobile } from './mobile.js'
import { initMenuTrees } from './menu-tree.js'
import { initMenuOverflow } from './menu-overflow.js'

const phone = window.matchMedia('(width < 1024px)')
let currentMain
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

function menuLevels(catalog, bs, signal) {
  if (!catalog?.querySelector('[data-menu-builder]')) return () => {}
  const body = catalog.querySelector('.drawer-body')
  const root = body.querySelector('.navbar-nav')
  const levels = []

  function back(restore = true) {
    const level = levels.pop()
    if (!level) return
    const { panel, placeholder, previous, trigger, scroll } = level
    delete panel.dataset.menuCurrent
    placeholder.replaceWith(panel)
    trigger.setAttribute('aria-expanded', 'false')
    previous.hidden = false
    if (previous !== root) previous.dataset.menuCurrent = ''
    body.scrollTop = scroll
    if (restore) trigger.focus({ preventScroll: true })
  }

  function reset() {
    while (levels.length) back(false)
  }
  catalog.addEventListener('hidden.bs.drawer', reset, { signal })
  catalog.addEventListener('close', reset, { signal })
  catalog.addEventListener('click', event => {
    if (!phone.matches) return
    if (event.target.closest('[data-menu-back]')) return back()
    const trigger = event.target.closest('[data-menu-forward]')
    if (!trigger) return
    const panel = document.getElementById(trigger.getAttribute('aria-controls'))
    const previous = levels.at(-1)?.panel || root
    if (!panel || !previous.contains(panel)) return
    // Move the actual links rather than duplicating them for mobile.
    const placeholder = document.createComment('menu level')
    levels.push({ panel, placeholder, previous, trigger, scroll: body.scrollTop })
    trigger.setAttribute('aria-expanded', 'true')
    panel.replaceWith(placeholder)
    previous.hidden = true
    delete previous.dataset.menuCurrent
    panel.dataset.menuCurrent = ''
    body.append(panel)
    body.scrollTop = 0
    panel.querySelector('[data-menu-back]').focus({ preventScroll: true })
  }, { signal })

  // Bootstrap Menu's arrow-key navigation only considers direct children.
  // Intercept keys for the grouped layout before its delegated handler.
  window.addEventListener('keydown', event => {
    if (event.defaultPrevented || event.isComposing || event.ctrlKey || event.altKey || event.metaKey) return
    if (phone.matches) {
      if (levels.length && catalog.open && ['Escape', 'ArrowLeft'].includes(event.key)) {
        event.preventDefault()
        event.stopPropagation()
        back()
      }
      return
    }
    const owner = event.target.closest?.('[data-menu-builder]')
    if (!owner || owner.closest('#ocn-menu-overflow') || !['ArrowDown', 'ArrowUp', 'Home', 'End'].includes(event.key)) return
    const trigger = owner.querySelector('[data-ocn-menu-parent]')
    if (event.target === trigger && ['Home', 'End'].includes(event.key)) return
    event.preventDefault()
    event.stopPropagation()
    const panel = owner.querySelector('.ocn-menu-panel')
    bs.Menu.getOrCreateInstance(trigger).show()
    const links = [...panel.querySelectorAll('a.menu-item')].filter(item => item.getClientRects().length)
    const i = links.indexOf(event.target)
    const reverse = event.key === 'ArrowUp'
    const next = event.key === 'Home' ? 0 : event.key === 'End' ? -1 :
      i < 0 ? (reverse ? -1 : 0) : (i + (reverse ? -1 : 1)) % links.length
    links.at(next)?.focus()
  }, { capture: true, signal })
  return reset
}

// A drawer can have several openers (header, mobile bar and keyboard).
// Remember the actual control, including when the cart contents are replaced.
function trackDrawerFocus(body, signal) {
  const openers = new WeakMap()
  const supported = '#ocn-search-offcanvas, #cart-offcanvas, #ocn-filter-drawer'
  body.addEventListener('show.bs.drawer', event => {
    const drawer = event.target
    if (!drawer.matches(supported)) return
    const trigger = event.relatedTarget || document.activeElement
    if (trigger instanceof HTMLElement && trigger.getAttribute('aria-controls') === drawer.id) {
      openers.set(drawer, trigger)
    }
  }, { signal })
  body.addEventListener('hidden.bs.drawer', event => {
    const drawer = event.target
    if (!drawer.matches(supported)) return
    const trigger = openers.get(drawer)
    openers.delete(drawer)
    const active = document.activeElement
    if (trigger?.isConnected && trigger.getClientRects().length &&
        (active === body || drawer.contains(active))) trigger.focus({ preventScroll: true })
  }, { signal })
}

function initFooter(body, signal) {
  const links = body.querySelector('.ocn-footer[data-footer-layout="dark"] .ocn-footer-links')
  if (!links) return
  const phone = window.matchMedia('(width < 768px)')
  for (const section of links.children) {
    const list = section.querySelector('ul')
    if (!list) continue
    const heading = section.querySelector('h2')
    const details = document.createElement('details')
    const summary = document.createElement('summary')
    details.append(summary)
    const adapt = () => {
      const focused = document.activeElement
      if (phone.matches) {
        section.append(details)
        summary.append(heading)
        details.append(list)
        if (list.contains(focused)) details.open = true
      } else if (details.isConnected) {
        details.replaceWith(heading, list)
      }
      if (list.contains(focused)) focused.focus({ preventScroll: true })
      else if (focused === summary) list.querySelector('a, button:not([hidden])')?.focus({ preventScroll: true })
    }
    adapt()
    phone.addEventListener('change', adapt, { signal })
  }
}

function initSearchScope(body, signal) {
  const forms = [...body.querySelectorAll('form[data-ocn-action="search"]:has(.ocn-scope)')]
  if (!forms.length) return

  function sync(value) {
    for (const form of forms) {
      const category = form.elements.category_id
      category.value = value
      const active = value !== '0'
      form.elements.sub_category.checked = active
      const clear = form.elements.clear_scope
      clear.hidden = !active
      clear.firstElementChild.textContent = category.selectedOptions[0]?.textContent || ''
      form.classList.toggle('ocn-scoped', active)
    }
  }

  for (const form of forms) {
    const input = form.elements.search
    form.elements.category_id.addEventListener('change', event => sync(event.target.value), { signal })
    form.elements.clear_scope.addEventListener('click', () => {
      sync('0')
      input.focus()
    }, { signal })
    input.addEventListener('input', () => {
      for (const other of forms) if (other !== form) other.elements.search.value = input.value
    }, { signal })
  }
  sync(forms[0].elements.category_id.value || '0')
}

export function initNavigation(bs) {
  // A page swap replaces the body. Retire observers and Bootstrap instances
  // belonging to the previous page before wiring up its replacement.
  const main = document.querySelector('main')
  if (currentBody === document.body && currentMain === main) return
  currentMain = main
  cleanup?.()
  currentBody = document.body
  const body = currentBody
  const events = new AbortController()
  const { signal } = events
  initPreferences(body, signal)
  const catalog = body.querySelector('#navbar-menu')
  const menu = body.querySelector('#menu')
  const tabs = body.querySelector('#ocn-tabbar')
  const cart = body.querySelector('#cart')
  const count = tabs?.querySelector('.ocn-cart-count')
  const search = body.querySelector('#ocn-search-offcanvas')
  const parents = body.querySelectorAll('[data-ocn-menu-parent]')
  const buttons = body.querySelectorAll('.ocn-submenu-toggle:not([data-menu-forward])')
  const resetLevels = menuLevels(catalog, bs, signal)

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

  // Cart edits update the opener in place. A full refresh may replace the drawer.
  const cartObserver = new MutationObserver(records => {
    for (const record of records) {
      for (const node of record.removedNodes) {
        if (node instanceof HTMLDialogElement) bs.Drawer.getInstance(node)?.dispose()
      }
    }
    syncCartCount()
  })
  if (cart) cartObserver.observe(cart, { childList: true, subtree: true, attributeFilter: ['data-ocn-cart-count'] })
  syncCartCount()

  const cookie = body.querySelector(':scope > .ocn-cookie')
  const purchase = body.querySelector('.ocn-sticky-buy')
  const menuBar = body.querySelector('.ocn-menu-sticky')
  const pins = body.querySelectorAll('[data-pin-desktop], [data-pin-phone]')
  initBackTop(body, signal)
  trackDrawerFocus(body, signal)
  const tabObserver = new ResizeObserver(() => {
    const height = [...pins].reduce((n, el) => n + (getComputedStyle(el).position === 'sticky' ? el.offsetHeight : 0), 0)
    body.style.setProperty('--ocn-pin', height + 'px')
    if (menuBar) body.style.setProperty('--ocn-menu-height', menuBar.offsetHeight + 'px')
    if (tabs) body.style.setProperty('--ocn-tabbar-height', (tabs.offsetHeight + (parseFloat(getComputedStyle(tabs).bottom) || 0)) + 'px')
    if (cookie) body.style.setProperty('--ocn-cookie-height', cookie.offsetHeight + 'px')
    if (purchase) body.style.setProperty('--ocn-purchase-height', purchase.offsetHeight + 'px')
  })
  if (tabs) tabObserver.observe(tabs)
  if (cookie) tabObserver.observe(cookie)
  if (purchase) tabObserver.observe(purchase)
  for (const pin of pins) tabObserver.observe(pin)
  if (menuBar) tabObserver.observe(menuBar)
  if (!catalog) tabs?.querySelector('[aria-controls="navbar-menu"]')?.remove()
  initFooter(body, signal)
  initSearchScope(body, signal)
  initCatalogueCards(body, signal)
  // Escape in a native search input would otherwise erase the shared query.
  search?.addEventListener('keydown', event => {
    if (event.key !== 'Escape' || event.defaultPrevented || event.isComposing ||
        !event.target.matches('#ocn-drawer-search input[name="search"]:not([aria-expanded="true"]):not([data-ocn-suggestions-open])')) return
    event.preventDefault()
    bs.Drawer.getInstance(search)?.hide()
  }, { signal })
  search?.addEventListener('shown.bs.drawer', () => search.querySelector('input[name="search"]')?.focus(), { signal })

  for (const button of buttons) {
    button.addEventListener('click', () => {
      const expand = button.getAttribute('aria-expanded') !== 'true'
      for (const item of buttons) item.setAttribute('aria-expanded', String(item === button && expand))
    }, { signal })
  }

  function syncNavigation() {
    if (!catalog || !menu) return
    resetLevels()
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
        link.parentElement.classList.remove('show')
        link.parentElement.querySelector('.menu').classList.remove('show')
      } else {
        link.dataset.bsToggle = 'menu'
        link.setAttribute('aria-expanded', 'false')
      }
    }
  }
  syncNavigation()
  phone.addEventListener('change', syncNavigation, { signal })
  initMenuOverflow(catalog, phone, bs, signal)
  initMenuTrees(body, phone, signal)
  initMobile(body, tabs, catalog, phone, signal)

  const toggle = body.querySelector('.ocn-header-catalog')
  if (toggle && menu && catalog) {
    const syncToggle = () => {
      toggle.hidden = phone.matches || menu.closest('.ocn-menu-sticky')?.hidden
      toggle.setAttribute('aria-expanded', 'false')
    }
    syncToggle()
    phone.addEventListener('change', syncToggle, { signal })
    toggle.addEventListener('click', () => {
      const open = toggle.getAttribute('aria-expanded') !== 'true'
      toggle.setAttribute('aria-expanded', String(open))
      if (open && toggle.matches(':focus-visible')) menu.querySelector('a, summary, button')?.focus()
    }, { signal })
    menu.addEventListener('keydown', event => {
      if (event.key !== 'Escape' || phone.matches || event.defaultPrevented || menu.querySelector('.show, details[open]')) return
      toggle.setAttribute('aria-expanded', 'false')
      toggle.focus()
    }, { signal })
  }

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
