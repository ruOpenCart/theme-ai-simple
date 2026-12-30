// The review form of the theme and of the ocn_feedback package share these hooks: a collapsible form and,
// for the package, the state of the customer's own review in place of the form.
export function openProductReview() {
  const compose = document.querySelector('[data-ocn-review-compose]')
  if (compose) {
    compose.open = true
    const field = compose.querySelector('#input-author')
    const target = !field || field.value ? compose.querySelector('#input-text') : field
    ;(target || compose.querySelector('summary')).focus({ preventScroll: true })
    return compose
  }
  const status = document.querySelector('[data-review-state]:not([hidden])')
  status?.focus({ preventScroll: true })
  return status
}

let reviewObserver

function initReviewPhotos() {
  reviewObserver?.disconnect()
  reviewObserver = null
  const destination = document.querySelector('#product-info [data-review-photos]')
  const reviews = document.getElementById('review')
  if (!destination || !reviews) return

  const render = () => {
    const images = new Map()
    for (const link of reviews.querySelectorAll('a[data-review-zoom][href]')) {
      if (link.querySelector('img') && !images.has(link.href)) images.set(link.href, link)
      if (images.size === 4) break
    }
    destination.hidden = images.size === 0
    destination.replaceChildren()
    if (!images.size) return
    const title = document.createElement('strong')
    title.textContent = destination.dataset.title
    const strip = document.createElement('div')
    strip.className = 'ocn-review-photo-strip'
    for (const link of images.values()) {
      const copy = link.cloneNode(false)
      copy.append(link.querySelector('img').cloneNode(false))
      strip.append(copy)
    }
    destination.append(title, strip)
  }

  reviewObserver = new MutationObserver(render)
  reviewObserver.observe(reviews, { childList: true, subtree: true })
  render()
}

// A wide product page shows the latest review under the photos.
export function initProductReviews() {
  initReviewPhotos()
  const excerpt = document.querySelector('#review :is(.ocn-review, .ocn-feedback-review) p')
  const photos = document.querySelector('#product-info .ocn-photo-panel')
  const label = document.querySelector('.ocn-item-reviews [data-ocn-review-tab]')
  if (!excerpt || !photos || !label || photos.querySelector('.ocn-review-excerpt')) return
  const link = document.createElement('a')
  link.href = '#tab-review'
  link.className = 'ocn-review-excerpt'
  link.dataset.ocnReviewTab = ''
  const text = document.createElement('span')
  text.textContent = excerpt.textContent.trim()
  const title = document.createElement('strong')
  title.textContent = label.textContent
  link.append(title, text)
  photos.append(link)
}
