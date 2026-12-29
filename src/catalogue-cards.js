// Delegate to the current page so filtered and appended cards work too.
export function initCatalogueCards(body, signal) {
  function preview(button, select = false) {
    const card = button.closest('[data-card-view]')
    const photo = card?.querySelector('.card-img-top')
    if (!photo) return
    photo.dataset.original ??= photo.getAttribute('src')
    const row = button.closest('.ocn-samples-row')
    if (select) {
      const pressed = button.getAttribute('aria-pressed') === 'true'
      for (const item of row.children) item.setAttribute('aria-pressed', String(!pressed && item === button))
    }
    photo.src = button.dataset.colourPreview
    if (select) restore(button)
  }
  function restore(button) {
    const card = button.closest('[data-card-view]')
    const photo = card?.querySelector('.card-img-top')
    if (photo?.dataset.original) photo.src = card.querySelector('[data-colour-preview][aria-pressed=true]')?.dataset.colourPreview || photo.dataset.original
  }
  for (const type of ['pointerover','focusin','pointerout','focusout','click']) {
    body.addEventListener(type, event => {
      const button = event.target.closest?.('[data-colour-preview]')
      if (!button || button.contains(event.relatedTarget)) return
      if (type.endsWith('out')) restore(button)
      else preview(button, type === 'click')
    }, {signal})
  }

  const recent = body.querySelector('[data-recent]')
  if (!recent || document.querySelector('script[data-ocn-search]')) return
  const key = 'ocn.catalogue.' + recent.dataset.recent + '.' + document.baseURI.split('?')[0] + '.' + document.documentElement.lang
  const query = body.querySelector('#input-search')?.value.trim()
  try {
    const saved = JSON.parse(sessionStorage.getItem(key) || '[]')
    if (!Array.isArray(saved)) return
    const items = saved.filter(item => typeof item === 'string' && item.length <= 128 && item !== query).slice(0, 5)
    if (query && query.length >= 2 && query.length <= 128) {
      sessionStorage.setItem(key, JSON.stringify([query, ...items].slice(0, 5)))
    }
    const clear = recent.querySelector('button')
    for (const item of items) {
      const link = document.createElement('a')
      const url = new URL(recent.dataset.url, document.baseURI)
      url.searchParams.set('search', item)
      link.href = url.href
      link.textContent = item
      clear.before(link)
    }
    recent.hidden = !items.length
    clear.addEventListener('click', () => {
      recent.hidden = true
      try { sessionStorage.removeItem(key) } catch {}
    }, {signal})
  } catch { /* Browsing with storage disabled still supports normal search. */ }
}
