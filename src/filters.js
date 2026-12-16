const phone = window.matchMedia('(width < 768px)')
let active = null

function updateBadge(badge, count) {
  if (!badge) return
  badge.textContent = String(count)
  badge.hidden = !count
}

export function syncFilters(panel) {
  const count = panel.querySelectorAll('input[name="filter[]"]:checked').length
  updateBadge(panel.querySelector('.ocn-filter-count'), count)
  if (active?.panel === panel) updateBadge(active.drawer.querySelector('.drawer-header .ocn-filter-count'), count)
  panel.querySelector('.ocn-filter-reset').hidden = !count && !panel.querySelector('input[checked]')
}

export function initFilters() {
  const panel = document.getElementById('ocn-filters')
  const trigger = document.getElementById('ocn-filters-open')
  const mobile = phone.matches && !!trigger && !!document.getElementById('ocn-filter-drawer')
  if (trigger) trigger.hidden = !panel || !mobile
  if (!panel || active?.panel === panel) return
  panel.hidden = mobile
  syncFilters(panel)
}

function restorePanel() {
  if (!active) return
  const { panel, trigger, marker, expanded, checks } = active
  active = null
  trigger.setAttribute('aria-expanded', 'false')
  // Closing without applying discards only this drawer's uncommitted choices.
  for (const [input, checked] of checks) input.checked = checked
  panel.open = expanded
  panel.hidden = phone.matches
  marker.replaceWith(panel)
  syncFilters(panel)
}

// Called before replacing the listing or changing from mobile to desktop.
export function closeFilters() {
  const drawer = active?.drawer || document.getElementById('ocn-filter-drawer')
  if (drawer) window.bootstrap.Drawer.getInstance(drawer)?.dispose()
  restorePanel()
}

document.addEventListener('show.bs.drawer', event => {
  const drawer = event.target
  if (drawer.id !== 'ocn-filter-drawer') return
  const panel = document.getElementById('ocn-filters')
  const trigger = document.getElementById('ocn-filters-open')
  if (!phone.matches || !panel || !trigger || active) return event.preventDefault()

  // Use the original OpenCart checkboxes, with one set of IDs and actions.
  const marker = document.createComment('ocn-filters')
  const checks = Array.from(panel.querySelectorAll('input[name="filter[]"]'), input => [input, input.checked])
  active = { drawer, panel, trigger, marker, expanded: panel.open, checks }
  panel.before(marker)
  const body = drawer.querySelector('.drawer-body')
  body.append(panel)
  panel.hidden = false
  panel.open = true
  body.scrollTop = 0
  trigger.setAttribute('aria-expanded', 'true')
  syncFilters(panel)
})

document.addEventListener('hidden.bs.drawer', event => {
  if (event.target === active?.drawer) restorePanel()
})

phone.addEventListener('change', () => {
  closeFilters()
  initFilters()
})
