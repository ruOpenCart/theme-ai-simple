import { cancelPendingLoad } from './load-more.js'

// The standalone module owns the form, counts, URLs and the native dialog.
// Older releases need a normal navigation to initialise the next form.
export function legacyFilters() {
  return !!document.querySelector('.ocn-catalogue [data-ocf]:not([data-ocf-mounted])')
}

export function initAdvancedFilters(visit) {
  document.dispatchEvent(new Event('ocf:mount'))
  const root = document.querySelector('.ocn-catalogue [data-ocf]')
  if (!root || root.id === 'ocn-facets') return
  const content = document.querySelector('.ocn-catalogue #content')
  const anchor = content?.querySelector('#ocn-filters-open, #display-control, .ocn-category-empty')
  if (!anchor) return
  const ru = document.documentElement.lang.startsWith('ru')
  root.id = 'ocn-facets'
  const dialog = root.querySelector('dialog')
  const open = root.querySelector('.ocf-open')
  const form = root.querySelector('form')
  const chips = root.querySelector('.ocf-chips')
  const column = root.closest('aside')
  if (!column) anchor.before(root)
  if (chips) {
    chips.classList.add('ocn-facet-chips')
    anchor.before(chips)
  }

  // Panel state follows the current history entry, including Back and Forward.
  const toggle = document.createElement('button')
  toggle.type = 'button'
  toggle.className = 'ocn-facet-toggle'
  toggle.setAttribute('aria-controls', 'ocn-facet-options')
  const update = collapsed => {
    root.classList.toggle('ocn-folded', collapsed)
    toggle.setAttribute('aria-expanded', String(!collapsed))
    toggle.textContent = collapsed ? (ru ? 'Развернуть' : 'Expand') : (ru ? 'Свернуть' : 'Collapse')
  }
  const enhance = () => {
    const grid = form.querySelector('.ocf-grid')
    grid.id = 'ocn-facet-options'
    if (!column && grid.children.length > 4 && !form.querySelector('.ocn-facet-more')) {
      const more = document.createElement('button')
      more.type = 'button'
      more.className = 'ocn-facet-more'
      more.setAttribute('aria-controls', grid.id)
      const set = expanded => {
        grid.classList.toggle('ocn-first-groups', !expanded)
        more.setAttribute('aria-expanded', String(expanded))
        more.textContent = expanded
          ? (ru ? 'Меньше фильтров' : 'Fewer filters')
          : (ru ? 'Ещё фильтры' : 'More filters') + ' · ' + (grid.children.length - 4)
      }
      set(!!grid.querySelector(':scope > :nth-child(n+5) :checked'))
      more.onclick = () => set(grid.classList.contains('ocn-first-groups'))
      form.querySelector('.ocf-apply').before(more)
    }
    form.querySelector('.ocf-head').append(toggle)
    for (const group of form.querySelectorAll('.ocf-group')) {
      if (group.querySelectorAll('label').length < 6 || group.querySelector('input[type=search]')) continue
      const field = document.createElement('input')
      field.type = 'search'
      field.className = 'ocn-facet-find'
      field.placeholder = ru ? 'Поиск' : 'Search'
      field.setAttribute('aria-label', field.placeholder + ' · ' + group.getAttribute('aria-label'))
      const values = group.querySelector('.ocf-values')
      values.before(field)
      const empty = document.createElement('small')
      empty.hidden = true
      empty.textContent = ru ? 'Нет совпадений' : 'No matches'
      values.after(empty)
      field.oninput = event => {
        event.stopPropagation()
        const query = field.value.trim().toLocaleLowerCase()
        let any = false
        for (const option of values.querySelectorAll('label')) {
          option.hidden = !option.querySelector('span').textContent.toLocaleLowerCase().includes(query)
          if (!option.hidden) any = true
        }
        empty.hidden = any
      }
      field.onkeydown = event => { if (event.key === 'Enter') event.preventDefault() }
    }
  }
  enhance()
  update(!!history.state?.ocnFolded)
  toggle.onclick = () => {
    update(!root.classList.contains('ocn-folded'))
    history.replaceState({ ...history.state, ocnFolded: root.classList.contains('ocn-folded') }, '')
  }
  open.setAttribute('aria-controls', 'ocn-facet-dialog')
  open.setAttribute('aria-expanded', 'false')
  dialog.id = 'ocn-facet-dialog'
  open.addEventListener('click', () => {
    open.setAttribute('aria-expanded', String(dialog.open))
    dialog.querySelector('.ocf-close')?.focus({ preventScroll: true })
  })
  dialog.addEventListener('close', () => {
    open.setAttribute('aria-expanded', 'false')
    enhance()
  })
  dialog.addEventListener('click', event => {
    if (event.target === dialog && event.clientX < dialog.getBoundingClientRect().left) dialog.close()
  })

  root.dispatchEvent(new CustomEvent('ocn:filters-ready', { bubbles: true }))
  if (!root.dataset.ocfMounted) return
  const apply = url => {
    cancelPendingLoad()
    if (dialog.open) dialog.close()
    visit(url, root)
  }
  root.addEventListener('ocf:apply', event => {
    event.preventDefault()
    apply(event.detail.url)
  })
  const follow = event => {
    const link = event.target.closest('a')
    if (!link || event.button || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return
    event.preventDefault()
    apply(link.href)
  }
  chips?.addEventListener('click', follow)
  form.addEventListener('click', follow)
}
