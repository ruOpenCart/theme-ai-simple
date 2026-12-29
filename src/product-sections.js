let dispose

export function initProductSections() {
  dispose?.()
  dispose = null
  const root = document.getElementById('product-info')
  if (!root) return
  const nav = root.querySelector('.ocn-product-nav')
  const pinHeight = () => parseFloat(document.body.style.getPropertyValue('--ocn-pin')) || 0
  const menu = document.querySelector('.ocn-menu-sticky')
  const options = root.querySelector('[data-sticky-options]')
  const track = document.querySelector('.ocn-reading-track')
  const progress = track?.querySelector('.ocn-reading-progress')
  const links = [...root.querySelectorAll('[data-ocn-section]')]
  const sticky = nav?.classList.contains('ocn-product-nav-sticky')
  const list = nav?.querySelector('.ocn-item-tabs')
  if (!list && !progress && !options) return

  // Keyboard navigation and the review shortcut can activate an off-screen tab.
  function reveal(link) {
    const item = link.getBoundingClientRect()
    const box = list.getBoundingClientRect()
    if (item.top < box.top || item.bottom > box.bottom) {
      list.scrollTop += item.top - box.top - (box.height - item.height) / 2
    }
    if (item.left < box.left || item.right > box.right) {
      list.scrollLeft += item.left - box.left - (box.width - item.width) / 2
    }
  }
  function shown(event) {
    reveal(event.target)
  }
  list?.addEventListener('shown.bs.tab', shown)

  // OpenCart sets the document base to the store's home page.
  const sections = links.map(link => {
    const id = link.getAttribute('aria-controls')
    link.href = location.pathname + location.search + '#' + id
    return document.getElementById(id)
  })
  let inset = 0
  let menuPinned = false
  let active = -1
  let frame
  function update() {
    frame = null
    const bottom = document.documentElement.scrollHeight - innerHeight
    if (progress) {
      const fraction = bottom > 0 ? Math.max(0, Math.min(1, scrollY / bottom)) : 0
      const top = Math.max(pinHeight(), menuPinned ? menu.getBoundingClientRect().bottom : 0)
      track.style.top = top + 'px'
      progress.style.transform = 'scaleX(' + fraction + ')'
    }
    if (!sections.length) return
    const index = bottom > 0 && scrollY >= bottom - 1 ? sections.length - 1 :
      Math.max(0, sections.findLastIndex(section => section.getBoundingClientRect().top <= inset + 18))
    if (active === index) return
    active = index
    for (const [i, link] of links.entries()) {
      link.classList.toggle('active', i === index)
      if (i === index) link.setAttribute('aria-current', 'location')
      else link.removeAttribute('aria-current')
    }
    reveal(links[index])
  }
  function schedule() {
    if (!frame) frame = requestAnimationFrame(update)
  }
  function measure() {
    menuPinned = menu && getComputedStyle(menu).position === 'sticky'
    const offset = pinHeight() + (menuPinned ? menu.offsetHeight : 0) + (progress?.offsetHeight || 0)
    const sidebar = nav && getComputedStyle(nav.parentElement).display === 'grid'
    inset = offset + (sticky && !sidebar ? nav.offsetHeight : 0)
    root.style.setProperty('--ocn-product-offset', offset + 'px')
    root.style.setProperty('--ocn-section-inset', inset + 'px')
    options?.classList.toggle('ocn-options-fit', options.offsetHeight + offset + 32 < innerHeight)
    schedule()
  }
  const sizes = new ResizeObserver(measure)
  for (const node of [nav, menu, options, document.body]) if (node) sizes.observe(node)
  const attributes = new MutationObserver(measure)
  if (menu) attributes.observe(menu, { attributes: true, attributeFilter: ['data-ocn-menu-sticky'] })
  window.addEventListener('resize', measure)
  if (progress || links.length) window.addEventListener('scroll', schedule, { passive: true })
  measure()
  const initial = sections.find(section => '#' + section.id === location.hash)
  if (initial) initial.scrollIntoView({ block: 'start', behavior: 'instant' })
  dispose = () => {
    list?.removeEventListener('shown.bs.tab', shown)
    sizes.disconnect()
    attributes.disconnect()
    window.removeEventListener('resize', measure)
    window.removeEventListener('scroll', schedule)
    cancelAnimationFrame(frame)
  }
}
