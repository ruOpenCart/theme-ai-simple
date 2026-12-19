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

// A wide product page shows the latest review under the photos.
export function initProductReviews() {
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
