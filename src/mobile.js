// Keep the original menu intact, including overflow, disclosure state and custom links.
function initCategoryFinder(catalog, list, tabs, phone, signal) {
  const box = document.createElement('div')
  box.className = 'ocn-category-finder'
  const field = document.createElement('input')
  field.type = 'search'
  field.className = 'form-control'
  field.placeholder = tabs.dataset.find
  field.setAttribute('aria-label', field.placeholder)
  const matches = document.createElement('div')
  matches.className = 'ocn-category-matches'
  const status = document.createElement('span')
  status.setAttribute('role', 'status')
  box.append(field, status, matches)
  list.before(box)

  function filter() {
    const query = field.value.trim().toLocaleLowerCase()
    matches.replaceChildren()
    list.classList.toggle('ocn-finding', !!query)
    status.textContent = ''
    if (!query) return
    const seen = new Set()
    for (const link of list.querySelectorAll('a[href]')) {
      if (!link.textContent.toLocaleLowerCase().includes(query) || seen.has(link.href)) continue
      seen.add(link.href)
      const result = document.createElement('a')
      result.href = link.href
      result.textContent = link.textContent.trim()
      matches.append(result)
    }
    status.textContent = seen.size ? tabs.dataset.found + ' · ' + seen.size : tabs.dataset.empty
  }
  function reset() {
    field.value = ''
    filter()
  }
  field.addEventListener('input', filter, { signal })
  field.addEventListener('keydown', event => {
    if (event.key === 'Escape' && field.value) {
      event.preventDefault()
      event.stopPropagation()
      reset()
    }
  }, { signal })
  phone.addEventListener('change', reset, { signal })
  catalog.addEventListener('close', reset, { signal })
}

function initMobileFilters(body, tabs, phone, signal) {
  const shortcut = tabs.querySelector('[data-mobile-filters]')
  if (!shortcut) return
  const badge = shortcut.querySelector('.ocn-mobile-filter-count')
  let opener
  let dialog

  function sync() {
    const module = body.querySelector('.ocn-catalogue #ocn-facets[data-ready]')
    const moduleButton = module?.querySelector('.ocf-open')
    const standard = body.querySelector('#ocn-filters-open:not([hidden])')
    opener = [moduleButton, standard].find(button => button?.getClientRects().length)
    dialog = opener === moduleButton ? module?.querySelector('dialog') : body.querySelector('#ocn-filter-drawer')
    shortcut.hidden = !phone.matches || !opener || !dialog
    if (shortcut.hidden) {
      shortcut.removeAttribute('aria-controls')
      shortcut.removeAttribute('aria-expanded')
      return
    }

    shortcut.setAttribute('aria-controls', dialog.id)
    shortcut.setAttribute('aria-expanded', String(dialog.open))
    const count = opener === moduleButton
      ? body.querySelectorAll('.ocn-catalogue .ocn-facet-chips a:not(.ocf-reset)').length
      : 0
    badge.hidden = !count
    badge.textContent = String(count)
  }

  shortcut.addEventListener('click', () => {
    sync()
    if (shortcut.hidden || dialog.open) return
    const current = dialog
    opener.click()
    if (!current.open) return
    shortcut.setAttribute('aria-expanded', 'true')
    current.addEventListener('close', () => {
      shortcut.setAttribute('aria-expanded', 'false')
      if (shortcut.isConnected && !shortcut.hidden) shortcut.focus({ preventScroll: true })
    }, { once: true, signal })
  }, { signal })
  phone.addEventListener('change', sync, { signal })
  body.addEventListener('ocn:filters-ready', sync, { signal })
  requestAnimationFrame(() => { if (!signal.aborted) sync() })
}

function initSearchClear(body, phone, signal) {
  const search = body.querySelector('#ocn-drawer-search')
  const clear = search?.querySelector('[data-mobile-search-clear]')
  const field = search?.querySelector('input[name="search"]')
  if (!clear || !field) return
  const sync = () => { clear.hidden = !phone.matches || !field.value }
  field.addEventListener('input', sync, { signal })
  search.closest('dialog').addEventListener('shown.bs.drawer', sync, { signal })
  phone.addEventListener('change', sync, { signal })
  clear.addEventListener('click', () => {
    field.value = ''
    field.dispatchEvent(new Event('input', { bubbles: true }))
    field.focus({ preventScroll: true })
  }, { signal })
  sync()
}

export function initMobile(body, tabs, catalog, phone, signal) {
  if (!tabs) return
  const list = catalog?.querySelector('.drawer-body > .navbar-nav')
  if (list && tabs.dataset.find) initCategoryFinder(catalog, list, tabs, phone, signal)
  initSearchClear(body, phone, signal)
  initMobileFilters(body, tabs, phone, signal)
  if (!tabs.hasAttribute('data-gestures')) return

  let start
  function direction(point) {
    return { dx: point.clientX - start.x, dy: point.clientY - start.y }
  }
  body.addEventListener('touchstart', event => {
    start = null
    if (!phone.matches || event.touches.length !== 1) return
    const target = event.target
    if (target.closest('input, textarea, select, [contenteditable], [role=slider]')) return
    const header = target.closest('#ocn-search-offcanvas[open] .drawer-header, #ocn-facets dialog[open] .ocf-head, #ocn-filter-drawer[open] .drawer-header')
    const area = header?.closest('dialog') || target.closest('#ocn-tabbar, #navbar-menu[open], #cart-offcanvas[open]')
    if (!area || (header && target.closest('button, a'))) return
    const point = event.touches[0]
    if (!header && (point.clientX < 22 || point.clientX > innerWidth - 22)) return
    start = { area, vertical: !!header, x: point.clientX, y: point.clientY, time: event.timeStamp }
  }, { passive: true, signal })

  body.addEventListener('touchmove', event => {
    if (!start) return
    if (event.touches.length !== 1) {
      start = null
      return
    }
    const { dx, dy } = direction(event.touches[0])
    const travel = start.vertical ? dy : Math.abs(dx)
    const cross = Math.abs(start.vertical ? dx : dy)
    if (travel < -12 || cross > 34 || (cross > 10 && cross >= travel)) {
      start = null
      return
    }
    if (travel > 10 && travel > 2 * cross && event.cancelable) event.preventDefault()
  }, { passive: false, signal })
  body.addEventListener('touchcancel', () => { start = null }, { signal })
  body.addEventListener('touchend', event => {
    if (!start) return
    const { dx, dy } = direction(event.changedTouches[0])
    const { area, vertical, time } = start
    start = null
    if (!phone.matches || event.touches.length || event.timeStamp - time > 750) return
    let button
    if (vertical) {
      if (dy < 58 || dy < 2 * Math.abs(dx) || !area.open) return
      button = area.querySelector('[data-bs-dismiss="drawer"], .ocf-close')
    } else {
      if (Math.abs(dx) < 58 || Math.abs(dx) < 2 * Math.abs(dy)) return
      const right = dx > 0
      if (area === tabs) {
        button = tabs.querySelector(right ? '[aria-controls="navbar-menu"]' : '[aria-controls="cart-offcanvas"]')
      } else if (area.open && right === area.classList.contains('drawer-end')) {
        button = area.querySelector('[data-bs-dismiss="drawer"]')
      }
    }
    if (!button || button.hidden) return
    if (event.cancelable) event.preventDefault()
    button.click()
  }, { passive: false, signal })
}
