(() => {
  if (customElements.get('ocn-wall-carousel')) return

  class WallCarousel extends HTMLElement {
    connectedCallback() {
      const grid = this.querySelector('.ocn-wall__grid')
      const controls = this.querySelector('.ocn-wall__controls')
      if (!grid?.firstElementChild || !controls) return

      const rtl = getComputedStyle(grid).direction === 'rtl'
      const buttons = controls.querySelectorAll('button')
      const update = () => {
        const end = grid.scrollWidth - grid.clientWidth
        controls.hidden = end < 2
        grid.tabIndex = end < 2 ? -1 : 0
        buttons[0].disabled = Math.abs(grid.scrollLeft) < 1
        buttons[1].disabled = Math.abs(grid.scrollLeft) >= end - 1
      }
      this.abort = new AbortController()
      const {signal} = this.abort
      controls.addEventListener('click', event => {
        const button = event.target.closest('button[data-step]')
        if (!button) return
        const step = grid.firstElementChild.getBoundingClientRect().width + parseFloat(getComputedStyle(grid).columnGap)
        grid.scrollBy({
          left: step * Number(button.dataset.step) * (rtl ? -1 : 1),
          behavior: matchMedia('(prefers-reduced-motion: reduce)').matches ? 'instant' : 'smooth'
        })
      }, {signal})
      grid.addEventListener('scroll', update, {passive: true, signal})
      this.observer = new ResizeObserver(update)
      this.observer.observe(grid)
      this.observer.observe(grid.firstElementChild)
      update()
    }

    disconnectedCallback() {
      this.abort?.abort()
      this.observer?.disconnect()
    }
  }

  const register = () => customElements.define('ocn-wall-carousel', WallCarousel)
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', register, { once: true })
  else register()
})()
