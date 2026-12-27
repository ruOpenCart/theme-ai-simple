// Keep native page links as the non-JS fallback. Automatic loading is optional;
// the switch also lets keyboard users reach the footer without fetching every page.
export function watchNextPage(button, request, signal) {
  if (!('IntersectionObserver' in window)) return
  const ru = document.documentElement.lang.startsWith('ru')
  const label = document.createElement('label')
  label.className = 'ocn-automatic-pages'
  const check = document.createElement('input')
  check.type = 'checkbox'
  check.checked = button.hasAttribute('data-autoload') && !navigator.connection?.saveData
  check.setAttribute('aria-controls', 'product-list')
  label.append(check, ru ? 'Загружать при прокрутке' : 'Load as I scroll')
  button.before(label)
  const observer = new IntersectionObserver(async entries => {
    if (!entries.at(-1)?.isIntersecting || !check.checked || signal.aborted || button.hidden) return
    observer.unobserve(button)
    const ok = await request()
    if (!ok) check.checked = false
    sync()
  }, { rootMargin: '0px 0px 120px' })
  const sync = () => {
    observer.disconnect()
    label.hidden = button.hidden
    if (check.checked && !button.hidden && !signal.aborted) observer.observe(button)
  }
  const visibility = new MutationObserver(sync)
  visibility.observe(button, { attributes: true, attributeFilter: ['hidden'] })
  signal.addEventListener('abort', () => {
    visibility.disconnect()
    observer.disconnect()
    label.remove()
  }, { once: true })
  check.addEventListener('change', sync, { signal })
  sync()
}

export function initCardPhotos(route) {
  initVariantPhotos(route)
  const cache = new WeakMap()
  document.addEventListener('pointerover', event => {
    if (event.pointerType !== 'mouse' || event.buttons) return
    const link = event.target.closest('#product-list a[data-ocn-product-href]')
    const image = link?.querySelector('img.card-img-top')
    if (!image || link.contains(event.relatedTarget)) return
    const original = image.getAttribute('src')
    let active = true
    const timer = setTimeout(async () => {
      try {
        let pending = cache.get(image)
        if (!pending) {
          pending = fetchPhoto(route, link.dataset.ocnProductHref)
          cache.set(image, pending)
        }
        const url = await pending
        if (url && active && image.isConnected) image.src = url
      } catch {
        cache.delete(image)
      }
    }, 220)
    link.addEventListener('pointerleave', () => {
      clearTimeout(timer)
      active = false
      if (image.getAttribute('src') !== original) image.setAttribute('src', original)
    }, { once: true })
  })
}

async function fetchPhoto(route, id, primary = false) {
  const response = await fetch(route('extension/ocn_theme_ai_simple/product/quick.photo', { product_id: id, primary: primary ? 1 : 0 }))
  if (!response.ok) return ''
  const { photo } = await response.json()
  if (!photo) return ''
  const image = new Image()
  image.src = photo
  await image.decode()
  return photo
}

// A preview must never change the selected SKU, cart ID or canonical URL.
function initVariantPhotos(route) {
  const cache = new WeakMap()
  let active
  function enter(event) {
    if (event.type === 'pointerover' && event.pointerType !== 'mouse') return
    const link = event.target.closest('#product-info [data-variant-group="color"] a[data-variant-id]')
    if (!link || link.contains(event.relatedTarget) || !link.querySelector('img')) return
    const frame = link.closest('.ocn-item-layout')?.querySelector('.ocn-photo-frame')
    if (!frame) return
    active?.()
    const preview = document.createElement('div')
    preview.className = 'ocn-variant-preview'
    preview.setAttribute('aria-hidden', 'true')
    const timer = setTimeout(async () => {
      try {
        const request = cache.get(link) || fetchPhoto(route, link.dataset.variantId, true)
        cache.set(link, request)
        const url = await request
        if (!url || active !== leave || !link.isConnected) return
        const image = new Image()
        image.alt = ''
        image.src = url
        const label = document.createElement('span')
        label.textContent = link.innerText.trim()
        preview.append(image, label)
        frame.append(preview)
      } catch { cache.delete(link) }
    }, 180)
    function leave() {
      clearTimeout(timer)
      preview.remove()
      if (active === leave) active = null
    }
    active = leave
    link.addEventListener(event.type === 'focusin' ? 'blur' : 'pointerleave', leave, { once: true })
  }
  document.addEventListener('pointerover', enter)
  document.addEventListener('focusin', enter)
}
