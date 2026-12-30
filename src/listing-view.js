const layouts = ['grid', 'list', 'compact']

export function initListingView() {
  const list = document.querySelector('.ocn-catalogue #product-list')
  const group = document.querySelector('.ocn-view-switch')
  if (!list || !group) return

  const select = layout => {
    list.classList.toggle('ocn-list', layout !== 'grid')
    list.classList.toggle('ocn-compact', layout === 'compact')
    for (const button of group.querySelectorAll('[data-ocn-view]')) {
      button.setAttribute('aria-pressed', String(button.dataset.ocnView === layout))
    }
  }

  // Reuse the existing grid/list preference even after an AJAX replacement.
  let saved
  try { saved = localStorage.getItem('display') } catch {}
  const initial = matchMedia('(width < 768px)').matches ? list.dataset.viewPhone : list.dataset.viewDesktop
  select(layouts.includes(saved) ? saved : layouts.includes(initial) ? initial : 'grid')
  group.onclick = event => {
    const layout = event.target.closest('[data-ocn-view]')?.dataset.ocnView
    if (!layouts.includes(layout)) return
    select(layout)
    try { localStorage.setItem('display', layout) } catch {}
  }
}

export function rememberListingProduct(event) {
  if (event.defaultPrevented || event.button !== 0 || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return
  const link = event.target.closest('#product-list a[data-ocn-product-href], #ocn-quick a[data-ocn-product-href]')
  if (!link || link.target === '_blank') return
  const listingProduct = link.dataset.ocnProductHref
  const item = listingItem(listingProduct)
  if (!item) return
  history.replaceState({
    ...history.state, listingProduct, listingUrl: location.pathname + location.search,
    listingScroll: [window.scrollX, window.scrollY],
    listingOffset: item.getBoundingClientRect().top
  }, '')
}

function listingItem(id) {
  return document.querySelector('.ocn-catalogue #product-list [data-ocn-product-name="' + CSS.escape(id) + '"]')
}

export async function restoreListingProduct(loadMoreUntil) {
  const state = history.state
  const url = location.pathname + location.search
  const list = document.querySelector('.ocn-catalogue #product-list')
  if (!list || state?.listingUrl !== url) return
  if (state.listingPage) await loadMoreUntil(state.listingPage)
  if (!list.isConnected || url !== location.pathname + location.search ||
      !state.listingProduct || history.state?.listingProduct !== state.listingProduct) return
  const item = listingItem(state.listingProduct)
  if (!item) return
  // The browser may restore scroll before additional pages exist. Anchor the
  // actual product instead of relying on identical card heights on return.
  item.focus({ preventScroll: true })
  const top = Number.isFinite(state.listingOffset)
    ? window.scrollY + item.getBoundingClientRect().top - state.listingOffset
    : state.listingScroll?.[1]
  if (Number.isFinite(top)) window.scrollTo({ left: state.listingScroll?.[0] || 0, top, behavior: 'instant' })
}
