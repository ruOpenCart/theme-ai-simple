// The server emits ordinary image links, also used by the comparison gallery.
// Build one stable set of slides before replacing the large preview.
export function initItemGallery(gallery, Lightbox, PhotoSwipe) {
  const ru = document.documentElement.lang.startsWith('ru')
  const photo = ru ? 'Фото' : 'Photo'
  const enlarge = ru ? 'Увеличить фото' : 'Enlarge photo'
  const previous = ru ? 'Предыдущее фото' : 'Previous photo'
  const next = ru ? 'Следующее фото' : 'Next photo'
  const main = gallery.querySelector('.ocn-photo-main')
  const strip = gallery.querySelector('.ocn-photo-strip')
  const original = main.querySelector('img')
  let index = 0
  main.setAttribute('aria-label', enlarge + ' · ' + original.alt)
  const lightbox = new Lightbox({
    gallery,
    children: strip ? '.ocn-photo-strip a[href]' : '.ocn-photo-main',
    getClickedIndexFn: event => main.contains(event.target) ? index : -1,
    pswpModule: PhotoSwipe,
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
  if (!strip) return lightbox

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
    if (thumb.left < bounds.left || thumb.right > bounds.right) {
      strip.scrollBy({ left: thumb.left - bounds.left - (bounds.width - thumb.width) / 2, behavior: 'instant' })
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
  lightbox.on('change', () => select(lightbox.pswp.currIndex))
  select(0)
  return lightbox
}
