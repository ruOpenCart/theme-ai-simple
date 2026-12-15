import './compare-gallery.css'

async function fetchPhotos(url, signal, browserUrl) {
  const response = await fetch(url, { signal, headers: { Accept: 'text/html' } })
  if (!response.ok) throw new Error('Product page unavailable')

  // An inert template avoids loading the rest of the page's images and scripts.
  const template = document.createElement('template')
  template.innerHTML = await response.text()
  const base = new URL(template.content.querySelector('base[href]')?.getAttribute('href') || response.url, response.url)
  const photos = new Set()
  for (const photo of template.content.querySelectorAll('.product-gallery a[href]')) {
    const href = photo.getAttribute('href')
    if (!href) continue
    const src = new URL(href, base)
    if (['http:', 'https:'].includes(src.protocol)) photos.add(browserUrl(src.href))
  }
  return [...photos]
}

export function initCompareGallery({ browserUrl, productPhotoSize, writeSlideSize }) {
  const { PhotoSwipeLightbox, PhotoSwipe } = globalThis
  if (!PhotoSwipeLightbox || !PhotoSwipe) return

  const photos = new WeakMap()
  const viewer = new PhotoSwipeLightbox({ pswpModule: PhotoSwipe, wheelToZoom: true })
  viewer.on('loadComplete', ({ content }) => {
    const img = content.element
    if (img instanceof HTMLImageElement && img.naturalWidth && img.naturalHeight) {
      writeSlideSize(content, { width: img.naturalWidth, height: img.naturalHeight })
    }
  })

  let pending
  document.addEventListener('click', async event => {
    const link = event.target.closest('a[data-compare-gallery]')
    if (!link || event.defaultPrevented || event.button || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return
    const url = new URL(browserUrl(link.href))
    if (url.origin !== location.origin) return
    event.preventDefault()
    if (link.hasAttribute('aria-busy') || globalThis.pswp) return

    pending?.abort()
    const controller = new AbortController()
    pending = controller
    const image = link.querySelector('img')
    const icon = link.querySelector('i')
    let sources = photos.get(link)
    if (!sources) {
      link.setAttribute('aria-busy', 'true')
      icon.className = 'fa-solid fa-circle-notch fa-spin'
      const timeout = setTimeout(() => controller.abort(), 10000)
      try {
        sources = await fetchPhotos(url, controller.signal, browserUrl)
        if (sources.length) photos.set(link, sources)
      } catch {
        // The thumbnail is still available offline. Retry the product on the next click.
      } finally {
        clearTimeout(timeout)
        link.removeAttribute('aria-busy')
        icon.className = 'fa-solid fa-magnifying-glass-plus'
      }
    }
    if (!link.isConnected || pending !== controller || globalThis.pswp) return
    pending = null
    if (!sources?.length) sources = [image.currentSrc || image.src]
    const items = sources.map((src, index) => {
      const photo = document.createElement('a')
      photo.href = src
      return { src, alt: image.alt, element: index === 0 ? link : undefined, ...productPhotoSize(photo) }
    })
    viewer.loadAndOpen(0, items)
  })
}
