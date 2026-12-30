import { watchNextPage } from './catalog130.js'
import { beginLoading } from './loading.js'

let current = null

const nextSelector = 'a[data-ocn-page="next"]'
const productSelector = '[data-ocn-product-name]'
const productId = card => card.querySelector(productSelector)?.dataset.ocnProductName

export function disposeLoadMore() {
  if (!current) return
  cancelPendingLoad()
  current.controller.abort()
  current = null
}

// A new filter query invalidates an in-flight next page, even before the list is replaced.
export function cancelPendingLoad() {
  current?.request?.abort()
}

export function initLoadMore({ browserUrl, onAppend }) {
  const list = document.querySelector('.ocn-catalogue #product-list')
  const pages = list?.nextElementSibling
  const button = pages?.querySelector('[data-ocn-load-more]')
  if (current && current.list === list && current.button === button) return
  disposeLoadMore()
  const nav = pages?.querySelector('nav')
  if (!button || !nav?.querySelector(nextSelector)) return

  const controller = new AbortController()
  const page = Number(list.dataset.ocnPageNumber)
  const state = {
    list, pages, button, nav, page, controller, browserUrl, onAppend,
    status: pages.querySelector('[data-ocn-load-status]'),
    results: pages.querySelector('[data-ocn-field="results"]'),
    keepLinks: page > 1,
    seen: new Set(Array.from(list.children, productId).filter(Boolean)),
    pending: null,
    request: null
  }
  current = state
  pages.classList.add('ocn-load-more-mode')
  // A direct visit to page 2 or later must retain links to earlier products.
  nav.hidden = !state.keepLinks
  button.hidden = false
  watchNextPage(button, () => loadNext(state, false), controller.signal)
  button.addEventListener('click', event => {
    if (!state.pending) loadNext(state, event.detail === 0)
  }, { signal: controller.signal })
}

export async function loadMoreUntil(page) {
  const state = current
  if (!state) return 0
  while (state === current && state.page < page && state.nav.querySelector(nextSelector)) {
    if (!await loadNext(state, false)) break
  }
  return state === current ? state.page : 0
}

function loadNext(state, keyboard) {
  if (!state.pending) {
    state.pending = appendPage(state, keyboard).finally(() => { state.pending = null })
  }
  return state.pending
}

async function appendPage(state, keyboard) {
  const { list, button, nav, status, results, seen } = state
  const next = nav.querySelector(nextSelector)
  if (!next || state !== current) return false
  const controller = new AbortController()
  state.request = controller
  status.classList.remove('ocn-load-error')
  const finish = beginLoading(button, list, () => { status.textContent = button.dataset.loading })
  try {
    // The stock next link already contains the store's SEO URL, filters and sort.
    const url = new URL(state.browserUrl(next.href), document.baseURI)
    if (url.origin !== location.origin) throw new Error('Invalid listing URL')
    const response = await fetch(url, {
      signal: controller.signal, credentials: 'same-origin', cache: 'no-store',
      headers: { Accept: 'text/html' }
    })
    if (!response.ok || !response.headers.get('content-type')?.includes('text/html')) throw new Error('Invalid listing response')
    const html = await response.text()
    if (controller.signal.aborted || state !== current || !list.isConnected) return false
    const doc = new DOMParser().parseFromString(html, 'text/html')
    const fresh = doc.getElementById('product-list')
    const page = Number(fresh?.dataset.ocnPageNumber)
    if (page !== state.page + 1 || fresh?.closest('.ocn-catalogue')?.id !== list.closest('.ocn-catalogue').id) {
      throw new Error('Unexpected listing page')
    }

    const cards = Array.from(fresh.children).filter(card => {
      const id = productId(card)
      if (!id || seen.has(id)) return false
      seen.add(id)
      return true
    })
    const incoming = fresh.nextElementSibling?.querySelector('nav')
    const hasNext = !!incoming?.querySelector(nextSelector)
    list.append(...cards)
    state.page = page
    list.dataset.ocnPageNumber = String(page)
    nav.replaceChildren(...Array.from(incoming?.children || []))
    nav.hidden = !state.keepLinks || !incoming
    results.hidden = true
    status.textContent = button.dataset.shown.replace('%s', list.children.length)
    button.hidden = !hasNext
    state.onAppend(cards, url.href, page)
    if (keyboard) (cards[0]?.querySelector(productSelector) || (!hasNext ? list.lastElementChild?.querySelector(productSelector) : null))?.focus()
    return true
  } catch {
    if (state !== current || controller.signal.aborted) return false
    nav.hidden = false
    status.classList.add('ocn-load-error')
    status.textContent = button.dataset.error
    return false
  } finally {
    if (state.request === controller) state.request = null
    finish()
  }
}
