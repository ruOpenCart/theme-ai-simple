const galleryAssets = new Map()

function loadAsset(url, stylesheet) {
  if (galleryAssets.has(url)) return galleryAssets.get(url)
  const promise = new Promise((resolve, reject) => {
    const element = document.createElement(stylesheet ? 'link' : 'script')
    if (stylesheet) {
      element.rel = 'stylesheet'
      element.href = url
    } else {
      element.src = url
    }
    element.onload = resolve
    element.onerror = () => {
      element.remove()
      reject(new Error('Gallery asset unavailable'))
    }
    const theme = stylesheet && document.head.querySelector('link[data-plain-theme]')
    if (theme) theme.before(element)
    else document.head.append(element)
  }).catch(error => {
    galleryAssets.delete(url)
    throw error
  })
  galleryAssets.set(url, promise)
  return promise
}

function loadViewer({ viewerCss, viewerCore, viewerLightbox }) {
  if (!viewerCss || !viewerCore || !viewerLightbox) return Promise.reject(new Error('Missing gallery assets'))
  const css = new URL(viewerCss, document.baseURI).href
  const loaded = Array.from(document.styleSheets).some(sheet => sheet.href === css)
  return Promise.all([
    loaded || loadAsset(css, true),
    globalThis.PhotoSwipe || loadAsset(viewerCore),
    globalThis.PhotoSwipeLightbox || loadAsset(viewerLightbox),
  ])
}

// The server emits ordinary image links, also used by the comparison gallery.
// Build one stable set of slides before replacing the large preview.
export function initItemGallery(gallery, configureViewer) {
  const ru = document.documentElement.lang.startsWith('ru')
  initVideos(gallery, ru)
  const photo = ru ? 'Фото' : 'Photo'
  const enlarge = ru ? 'Увеличить фото' : 'Enlarge photo'
  const previous = ru ? 'Предыдущее фото' : 'Previous photo'
  const next = ru ? 'Следующее фото' : 'Next photo'
  const main = gallery.querySelector('.ocn-photo-main')
  const strip = gallery.querySelector('.ocn-photo-strip')
  const original = main?.querySelector('img')
  if (!original) return null
  let index = 0
  main.setAttribute('aria-label', enlarge + ' · ' + original.alt)
  let lightbox
  let disposed = false
  let opening = false
  let chooseSlide
  const controller = {
    destroy() {
      disposed = true
      main.removeEventListener('click', openViewer)
      lightbox?.destroy()
    },
  }

  async function openViewer(event) {
    if (event.defaultPrevented || event.button !== 0 || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return
    event.preventDefault()
    if (opening) return
    opening = true
    const href = main.href
    const slide = index
    try {
      await loadViewer(gallery.dataset)
      if (disposed || !main.isConnected) return
      if (!lightbox) {
        lightbox = new globalThis.PhotoSwipeLightbox({
          gallery,
          children: strip ? '.ocn-photo-strip a[href]' : '.ocn-photo-main',
          pswpModule: globalThis.PhotoSwipe,
          wheelToZoom: true,
          mainClass: 'ocn-photo-viewer',
          // PhotoSwipe's default 1:1 ceiling disables zoom for small catalogue images.
          secondaryZoomLevel: level => Math.min(2, level.fit * 2.5),
          closeTitle: ru ? 'Закрыть' : 'Close',
          zoomTitle: ru ? 'Изменить масштаб' : 'Toggle zoom',
          arrowPrevTitle: previous,
          arrowNextTitle: next,
          errorMsg: ru ? 'Не удалось загрузить фото' : 'The photo could not be loaded',
          showHideAnimationType: 'fade',
        })
        configureViewer(lightbox)
        lightbox.on('change', () => chooseSlide?.(lightbox.pswp.currIndex))
        lightbox.on('destroy', () => {
          if (!disposed && main.isConnected && document.activeElement === document.body) {
            main.focus({ preventScroll: true })
          }
        })
      }
      lightbox.loadAndOpen(slide, { gallery })
    } catch {
      if (!disposed && main.isConnected) location.assign(href)
    } finally {
      opening = false
    }
  }

  if (!strip) {
    main.addEventListener('click', openViewer)
    return controller
  }

  const frame = main.parentElement
  const first = document.createElement('a')
  first.href = main.href
  // Reuse the responsive image the browser already chose for this viewport.
  first.append(original.cloneNode(false))
  strip.prepend(first)
  const slides = [...strip.querySelectorAll('a[href]')]
  const counter = document.createElement('span')
  counter.className = 'ocn-photo-counter'
  counter.setAttribute('role', 'status')
  counter.setAttribute('aria-atomic', 'true')
  frame.append(counter)

  function select(position, focus = false) {
    const target = (position + slides.length) % slides.length
    const slide = slides[target]
    if (target !== index) {
      const image = target === 0 ? original : new Image()
      if (target !== 0) {
        image.alt = original.alt
        image.src = slide.href
      }
      main.querySelector('img').replaceWith(image)
      main.href = slide.href
      index = target
    }
    counter.textContent = (index + 1) + ' / ' + slides.length
    slides.forEach((item, i) => {
      item.setAttribute('aria-pressed', String(i === index))
      item.tabIndex = i === index ? 0 : -1
    })
    if (focus) slide.focus({ preventScroll: true })
    // Do not move the page or dismiss a sticky purchase bar to reveal a thumbnail.
    const bounds = strip.getBoundingClientRect()
    const thumb = slide.getBoundingClientRect()
    const vertical = strip.scrollHeight > strip.clientHeight &&
      gallery.closest('[data-ocn-gallery-layout="rail"]') && getComputedStyle(strip).flexDirection === 'column'
    if (thumb.left < bounds.left || thumb.right > bounds.right ||
      (vertical && (thumb.top < bounds.top || thumb.bottom > bounds.bottom))) {
      strip.scrollBy({
        left: thumb.left - bounds.left - (bounds.width - thumb.width) / 2,
        top: vertical ? thumb.top - bounds.top - (bounds.height - thumb.height) / 2 : 0,
        behavior: 'instant'
      })
    }
  }

  for (const [i, link] of slides.entries()) {
    link.setAttribute('role', 'button')
    link.setAttribute('aria-label', photo + ' ' + (i + 1) + ' · ' + original.alt)
    link.addEventListener('click', event => {
      if (event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return
      event.preventDefault()
      select(i)
    })
    link.addEventListener('keydown', event => {
      if (event.key === ' ') {
        event.preventDefault()
        select(i)
      }
    })
  }
  for (const step of [-1, 1]) {
    const button = document.createElement('button')
    button.type = 'button'
    button.className = 'ocn-photo-step ' + (step < 0 ? 'ocn-photo-prev' : 'ocn-photo-next')
    button.setAttribute('aria-label', step < 0 ? previous : next)
    button.onclick = () => select(index + step)
    frame.append(button)
  }
  gallery.addEventListener('keydown', event => {
    if (event.ctrlKey || event.metaKey || event.altKey || event.shiftKey) return
    const keys = { ArrowLeft: index - 1, ArrowRight: index + 1, Home: 0, End: slides.length - 1 }
    if (!Object.hasOwn(keys, event.key)) return
    event.preventDefault()
    select(keys[event.key], strip.contains(event.target))
  })

  // Keep vertical scrolling and native pinch gestures available.
  let start
  let blockClick = false
  main.addEventListener('dragstart', event => event.preventDefault())
  main.addEventListener('pointerdown', event => {
    blockClick = false
    start = null
    if (!event.isPrimary || event.button !== 0) return
    start = event
    main.setPointerCapture(event.pointerId)
  })
  main.addEventListener('pointercancel', () => { start = null })
  main.addEventListener('pointerup', event => {
    if (start?.pointerId !== event.pointerId) return
    const dx = event.clientX - start.clientX
    const dy = event.clientY - start.clientY
    start = null
    if (Math.abs(dx) < 32 || Math.abs(dx) <= Math.abs(dy)) return
    blockClick = true
    select(index + (dx < 0 ? 1 : -1))
  })
  main.addEventListener('click', event => {
    if (!blockClick || !event.detail) return
    event.preventDefault()
    event.stopPropagation()
    blockClick = false
  })
  chooseSlide = select
  main.addEventListener('click', openViewer)
  select(0)
  return controller
}

// A normal link in the product description remains available without JavaScript.
// Do not create media requests or embed third-party players on the initial view.
function initVideos(gallery, ru) {
  const root = gallery.closest('#product-info')
  if (!root || gallery.querySelector('.ocn-product-videos')) return
  const files = new Set()
  const group = document.createElement('div')
  group.className = 'ocn-product-videos'
  for (const link of root.querySelectorAll('[data-ocn-field-html="description"] a[href]')) {
    if (!/^https?:$/.test(link.protocol) || !/\.(mp4|webm)$/i.test(link.pathname)) continue
    if (location.protocol === 'https:' && link.protocol !== 'https:') continue
    if (files.has(link.href) || link.username || link.password || root.querySelector('.ocn-catalog-video video')?.src === link.href) continue
    files.add(link.href)
    const label = link.textContent.trim() || (ru ? 'Видео ' : 'Video ') + files.size
    const button = document.createElement('button')
    button.type = 'button'
    button.className = 'btn btn-subtle theme-primary'
    button.textContent = label
    button.setAttribute('aria-haspopup', 'dialog')
    button.addEventListener('click', () => {
      const dialog = document.createElement('dialog')
      dialog.className = 'ocn-product-video'
      dialog.setAttribute('aria-label', label)
      const close = document.createElement('button')
      close.type = 'button'
      close.className = 'btn btn-subtle theme-secondary'
      close.textContent = ru ? 'Закрыть' : 'Close'
      const video = document.createElement('video')
      video.playsInline = true
      video.controls = true
      video.src = link.href
      video.setAttribute('aria-label', label)
      const fallback = document.createElement('a')
      fallback.textContent = ru ? 'Открыть видео отдельно' : 'Open video in a new tab'
      fallback.href = link.href
      fallback.target = '_blank'
      fallback.rel = 'noopener noreferrer'
      dialog.append(close, video, fallback)
      close.addEventListener('click', () => dialog.close())
      dialog.addEventListener('close', () => {
        video.pause()
        video.removeAttribute('src')
        video.load()
        dialog.remove()
        if (button.isConnected) button.focus({ preventScroll: true })
      }, { once: true })
      root.append(dialog)
      dialog.showModal()
      video.play().catch(() => {}) // Native controls remain available if playback is blocked.
    })
    group.append(button)
  }
  if (files.size) gallery.append(group)
}
