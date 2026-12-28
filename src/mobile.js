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

export function initMobile(body, tabs, catalog, phone, signal) {
  if (!tabs) return
  const list = catalog?.querySelector('.drawer-body > .navbar-nav')
  if (list && tabs.dataset.find) initCategoryFinder(catalog, list, tabs, phone, signal)
  if (!tabs.hasAttribute('data-gestures')) return

  // Start only on the bar or the side drawers, never on a product gallery or input.
  let start
  body.addEventListener('touchstart', event => {
    start = null
    if (!phone.matches || event.touches.length !== 1) return
    const area = event.target.closest('#ocn-tabbar, #navbar-menu[open], #cart-offcanvas[open]')
    if (!area || event.target.closest('input, textarea, select, [contenteditable], [role=slider]')) return
    const point = event.touches[0]
    if (point.clientX < 22 || point.clientX > innerWidth - 22) return
    area.addEventListener('touchmove', track, { passive: false, signal })
    start = { area, x: point.clientX, y: point.clientY, time: event.timeStamp }
  }, { passive: true, signal })
  function track(event) {
    if (!start) return
    const point = event.touches[0]
    if (event.touches.length !== 1) {
      start = null
      return
    }
    const dx = Math.abs(point.clientX - start.x)
    const dy = Math.abs(point.clientY - start.y)
    if (dy > 34 || (dy > 10 && dy >= dx)) {
      start = null
      return
    }
    if (dx > 10 && dx > 2 * dy && event.cancelable) event.preventDefault()
  }
  body.addEventListener('touchcancel', () => { start = null }, { signal })
  body.addEventListener('touchend', event => {
    const origin = start
    start = null
    if (!origin || !phone.matches || event.touches.length || event.timeStamp - origin.time > 750) return
    const point = event.changedTouches[0]
    const dx = point.clientX - origin.x
    if (Math.abs(dx) < 58 || Math.abs(dx) < 2 * Math.abs(point.clientY - origin.y)) return
    const right = dx > 0
    const { area } = origin
    let button
    if (area === tabs) {
      button = tabs.querySelector(right ? '[aria-controls="navbar-menu"]' : '[aria-controls="cart-offcanvas"]')
    } else if (area.open && right === area.classList.contains('drawer-end')) {
      button = area.querySelector('[data-bs-dismiss="drawer"]')
    }
    if (button) {
      if (event.cancelable) event.preventDefault()
      button.click()
    }
  }, { passive: false, signal })
}
