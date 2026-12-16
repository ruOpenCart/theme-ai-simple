const buttons = new WeakMap()
const blocks = new WeakMap()
let visible = 0
const indicators = []

function loadingFeatures() {
  const mode = document.body.dataset.ocnLoadingMode || 'block'
  return (mode === 'block' ? 'bar section' : mode === 'overlay' ? 'dim spinner' : mode).split(/\s+/)
}

function placeProgress() {
  const host = [...document.querySelectorAll('dialog[open]:modal')].at(-1) || document.body
  for (const node of indicators) {
    if (node.parentNode !== host) host.append(node)
  }
}

function spinnerClass() {
  return document.body.dataset.ocnSpinnerStyle === 'grow' ? 'spinner-grow' : 'spinner-border'
}

function addIndicator(id, features) {
  const node = document.createElement('div')
  node.id = id
  node.setAttribute('aria-hidden', 'true')
  if (id === 'ocn-progress') {
    const style = document.body.dataset.ocnBarStyle
    const bar = document.createElement('div')
    node.className = 'progress'
    bar.className = 'progress-bar'
    if (style === 'striped' || style === 'animated') bar.classList.add('progress-bar-striped')
    if (style === 'animated') bar.classList.add('progress-bar-animated')
    node.append(bar)
  } else {
    if (features.includes('spinner')) {
      const center = document.createElement('span')
      center.className = 'ocn-loading-center ' + spinnerClass()
      node.append(center)
    }
    const text = document.body.dataset.ocnLoadingText?.trim()
    if (features.includes('text') && text) {
      const label = document.createElement('span')
      label.className = 'ocn-loading-text'
      label.textContent = text
      node.append(label)
    }
    if (!node.childElementCount && !features.includes('dim')) return
  }
  indicators.push(node)
}

// A modal drawer is above every z-index in the document. Move the same
// indicator back if the drawer closes or its fragment is replaced mid-request.
const dialogs = new MutationObserver(placeProgress)

// Keep keyboard focus and preserve the submitter in FormData.
document.addEventListener('click', event => {
  const button = event.target.closest?.('[aria-busy="true"][aria-disabled="true"]')
  if (!buttons.has(button)) return
  event.preventDefault()
  event.stopImmediatePropagation()
}, true)

export function isLoading(button) {
  return buttons.has(button)
}

function spinner(button) {
  const icon = button.querySelector(':scope > i')
  const host = icon && icon.offsetWidth ? icon : button
  const element = document.createElement('span')
  element.className = 'ocn-loading-spinner ' + spinnerClass()
  element.setAttribute('aria-hidden', 'true')
  if (getComputedStyle(host).position === 'static') host.dataset.ocnSpinnerAnchor = ''
  host.dataset.ocnSpinnerHost = ''
  host.append(element)
  return () => {
    element.remove()
    delete host.dataset.ocnSpinnerAnchor
    delete host.dataset.ocnSpinnerHost
  }
}

function lock(button) {
  const busy = button.getAttribute('aria-busy')
  const disabled = button.getAttribute('aria-disabled')
  button.setAttribute('aria-busy', 'true')
  button.setAttribute('aria-disabled', 'true')
  const state = {
    count: 0,
    release() {
      state.removeSpinner?.()
      delete button.dataset.ocnLoading
      if (busy === null) button.removeAttribute('aria-busy')
      else button.setAttribute('aria-busy', busy)
      if (disabled === null) button.removeAttribute('aria-disabled')
      else button.setAttribute('aria-disabled', disabled)
      buttons.delete(button)
    },
  }
  buttons.set(button, state)
  return state
}

export function beginLoading(button, block, onShow, page) {
  const state = button && (buttons.get(button) || lock(button))
  if (state) state.count++
  let done = false
  let shown = false
  let dimmed = false
  function show() {
    shown = true
    const features = loadingFeatures()
    visible++
    if (visible === 1) {
      if (features.some(key => ['dim', 'spinner', 'text'].includes(key))) addIndicator('ocn-loading-overlay', features)
      if (features.includes('bar')) addIndicator('ocn-progress', features)
      if (indicators.length) {
        placeProgress()
        dialogs.observe(document.documentElement, { subtree: true, childList: true, attributeFilter: ['open'] })
      }
    }
    if (page) for (const node of indicators) node.dataset.ocnPageLoading = page.kind
    if (block && features.includes('section')) {
      dimmed = true
      blocks.set(block, (blocks.get(block) || 0) + 1)
      block.dataset.ocnUpdating = ''
    }
    if (state && !state.removeSpinner && button.isConnected) {
      button.dataset.ocnLoading = ''
      state.removeSpinner = spinner(button)
    }
    onShow?.()
  }
  const delay = page ? 200 - (performance.now() - page.start) : 200
  const timer = delay > 0 ? setTimeout(show, delay) : null
  if (timer === null) show()
  return () => {
    if (done) return
    done = true
    clearTimeout(timer)
    if (state && !--state.count) state.release()
    if (!shown) return
    if (page) for (const node of indicators) delete node.dataset.ocnPageLoading
    if (!--visible) {
      dialogs.disconnect()
      for (const node of indicators.splice(0)) node.remove()
    }
    if (dimmed) {
      const others = blocks.get(block) - 1
      if (others) blocks.set(block, others)
      else {
        blocks.delete(block)
        delete block.dataset.ocnUpdating
      }
    }
  }
}

let page
function stopPage() {
  if (!page) return
  clearTimeout(page.fallback)
  page.finish()
  page = null
}

function startPage(kind, start = performance.now()) {
  stopPage()
  if (document.body.dataset.ocnLoadingMode === 'none') return
  page = { kind, start }
  page.finish = beginLoading(null, document.querySelector('main'), null, page)
  // A server can return a download or HTTP 204 without unloading the document.
  if (kind === 'navigation') page.fallback = setTimeout(stopPage, 10000)
}

if (document.readyState !== 'complete') {
  const initial = window.ocnInitialLoading
  initial?.finish()
  startPage('initial', initial?.start)
  window.addEventListener('load', () => {
    if (page?.kind === 'initial') stopPage()
  }, { once: true })
}

window.addEventListener('pagehide', stopPage)
window.addEventListener('pageshow', event => {
  if (event.persisted) stopPage()
})
window.addEventListener('keydown', event => {
  if (event.key === 'Escape' && page?.kind === 'navigation') stopPage()
})

// Observe only ordinary, same-store link clicks after delegated AJAX handlers.
// The browser keeps full control over the navigation and the back/forward cache.
window.addEventListener('click', event => {
  if (event.defaultPrevented || event.button || event.ctrlKey || event.altKey || event.metaKey || event.shiftKey) return
  const link = event.target.closest?.('a[href]')
  if (!link || link.hasAttribute('download') || link.relList.contains('external') ||
      (link.target && link.target.toLowerCase() !== '_self')) return
  const href = link.getAttribute('href').trim()
  if (!href || href.startsWith('#')) return
  let url
  try { url = new URL(link.href) } catch { return }
  if (!/^https?:$/.test(url.protocol) || url.origin !== location.origin ||
      (url.pathname === location.pathname && url.search === location.search && url.hash) ||
      url.searchParams.has('download_id') || url.searchParams.get('route')?.endsWith('.download') ||
      /\.(?:zip|pdf|csv|xlsx?|docx?|jpe?g|gif|png|webp|avif|svg|mp[34])$/i.test(url.pathname)) return

  startPage('navigation')
  const current = page
  if (!current) return
  // Later listeners can still cancel the click. Navigation API aborts also
  // cover Stop, a failed navigation and a replacement navigation.
  const cancel = () => {
    if (page === current) stopPage()
  }
  const track = navigationEvent => {
    if (navigationEvent.defaultPrevented || navigationEvent.hashChange || navigationEvent.downloadRequest != null) cancel()
    else navigationEvent.signal.addEventListener('abort', cancel, { once: true })
  }
  window.navigation?.addEventListener('navigate', track, { once: true })
  setTimeout(() => {
    window.navigation?.removeEventListener('navigate', track)
    if (event.defaultPrevented) cancel()
  }, 0)
})
