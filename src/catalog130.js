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
          pending = secondPhoto(route, link.dataset.ocnProductHref)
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

async function secondPhoto(route, id) {
  const response = await fetch(route('extension/ocn_theme_ai_simple/product/quick.photo', { product_id: id }))
  if (!response.ok) return ''
  const { photo } = await response.json()
  if (!photo) return ''
  const image = new Image()
  image.src = photo
  await image.decode()
  return photo
}
