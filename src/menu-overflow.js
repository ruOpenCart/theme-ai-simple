// The header tree supplied by ocn_menu_builder has its own overflow handling.
export function initMenuOverflow(catalog, phone, bs, signal) {
  const more = catalog?.querySelector('.navbar-nav > .ocn-menu-more')
  if (!more) return
  const list = more.parentElement
  const trigger = more.querySelector('button')
  const panel = more.querySelector('#ocn-menu-overflow')
  const items = [...list.children].filter(item => item !== more)
  const limit = 5
  let expanded = false

  function toggle(open) {
    expanded = open
    trigger.setAttribute('aria-expanded', String(open))
    panel.hidden = phone.matches || !open
    if (phone.matches) {
      for (const item of items.slice(limit)) item.hidden = !open
    }
  }

  function inline(item, enabled) {
    const link = item.querySelector('[data-ocn-menu-parent]')
    if (!link) return
    if (enabled) {
      const menu = bs.Menu.getInstance(link)
      menu?.hide()
      menu?.dispose()
      link.removeAttribute('data-bs-toggle')
      link.removeAttribute('aria-expanded')
    } else {
      link.dataset.bsToggle = 'menu'
      link.setAttribute('aria-expanded', 'false')
      item.querySelector('.ocn-submenu-toggle').setAttribute('aria-expanded', 'false')
    }
  }

  function layout() {
    if (signal.aborted || phone.matches || !list.clientWidth) return
    const focus = document.activeElement
    const moved = [...panel.children]
    if (moved.length) more.before(...moved)
    more.hidden = true
    const gap = parseFloat(getComputedStyle(list).columnGap) || 0
    const space = list.getBoundingClientRect().width
    const widths = items.map(item => item.getBoundingClientRect().width + gap)
    let used = widths.reduce((sum, width) => sum + width, -gap)
    let count = items.length
    if (used > space) {
      more.hidden = false
      used += gap + more.getBoundingClientRect().width
      while (count && used > space) used -= widths[--count]
      for (const item of items.slice(count)) {
        if (!moved.includes(item)) inline(item, true)
        panel.append(item)
      }
    }
    for (const item of moved) {
      if (item.parentElement === list) inline(item, false)
    }
    if (more.hidden) toggle(false)
    if (focus === trigger && more.hidden) items.at(-1)?.querySelector('a')?.focus()
    else if (panel.hidden && panel.contains(focus)) trigger.focus()
    else if (list.contains(focus) && focus !== document.activeElement) focus.focus({ preventScroll: true })
  }

  function mode() {
    if (phone.matches) {
      more.before(...panel.children)
      trigger.removeAttribute('aria-controls')
      more.hidden = items.length <= limit
    } else {
      trigger.setAttribute('aria-controls', panel.id)
      for (const item of items) item.hidden = false
    }
    toggle(false)
    layout()
  }

  trigger.addEventListener('click', () => {
    toggle(!expanded)
    if (phone.matches && expanded) items[limit]?.querySelector('a')?.focus()
    if (phone.matches && !expanded) list.parentElement.scrollTop = 0
  }, { signal })
  catalog.addEventListener('close', () => {
    if (!phone.matches) return
    toggle(false)
    list.parentElement.scrollTop = 0
    for (const button of list.querySelectorAll('.ocn-submenu-toggle[aria-expanded="true"]')) {
      button.setAttribute('aria-expanded', 'false')
    }
  }, { signal })

  // Grouped categories use a separate forward button in the mobile drawer.
  panel.addEventListener('click', event => {
    const button = event.target.closest('.ocn-submenu-toggle[data-menu-forward]')
    if (button) button.setAttribute('aria-expanded', String(button.getAttribute('aria-expanded') !== 'true'))
  }, { signal })
  more.addEventListener('keydown', event => {
    if (phone.matches) return
    if (event.key === 'Escape' && expanded) {
      event.preventDefault()
      toggle(false)
      trigger.focus()
    } else if (event.target === trigger && ['ArrowDown', 'ArrowUp'].includes(event.key)) {
      event.preventDefault()
      toggle(true)
      const item = event.key === 'ArrowDown' ? panel.firstElementChild : panel.lastElementChild
      item?.querySelector('a')?.focus()
    }
  }, { signal })
  function outside(event) {
    if (!phone.matches && expanded && !more.contains(event.target)) toggle(false)
  }
  document.addEventListener('click', outside, { signal })
  document.addEventListener('focusin', outside, { signal })
  phone.addEventListener('change', mode, { signal })
  mode()
  const observer = new ResizeObserver(layout)
  observer.observe(list)
  document.fonts.ready.then(layout)
  document.fonts.addEventListener('loadingdone', layout, { signal })
  signal.addEventListener('abort', () => observer.disconnect(), { once: true })
}
