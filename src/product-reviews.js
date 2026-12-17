export function openProductReview() {
  const compose = document.querySelector('[data-ocn-review-compose]')
  if (compose) {
    compose.open = true
    const field = compose.querySelector('#input-author')
    const target = !field || field.value ? compose.querySelector('#input-text') : field
    ;(target || compose.querySelector('summary')).focus({ preventScroll: true })
    return compose
  }
  const status = document.querySelector('[data-review-state]')
  status?.focus({ preventScroll: true })
  return status
}

export function productReviewSent(form) {
  const status = form.closest('.ocn-reviews')?.querySelector('[data-review-state]')
  if (!status) return
  if (form.elements.namedItem('ocn_edit_id')) {
    status.querySelector('span').textContent = status.dataset.editPending
    status.querySelector('i').className = 'fa-solid fa-clock'
  }
  disposeAttachments?.()
  form.closest('[data-ocn-review-compose]')?.remove()
  status.hidden = false
  const link = document.querySelector('[data-ocn-review-tab="write"]')
  if (link) link.textContent = status.dataset.label
  status.focus()
}

export function selectFeedback(name) {
  for (const button of document.querySelectorAll('[data-feedback-show]')) {
    const selected = button.dataset.feedbackShow === name
    button.setAttribute('aria-pressed', String(selected))
    document.getElementById(button.getAttribute('aria-controls')).hidden = !selected
  }
}

let disposeAttachments

function initAttachments(box) {
  const input = box.querySelector('#input-media')
  const list = box.querySelector('[data-review-files]')
  const count = box.querySelector('[data-review-count]')
  const error = box.querySelector('#error-media')
  const skip = box.querySelector('[data-review-skip]')
  const labels = box.dataset
  const previews = new Map()
  const events = new AbortController()
  const { signal } = events

  function message(text = '', rejected = false) {
    input.setCustomValidity(text)
    input.classList.toggle('is-invalid', !!text)
    input.setAttribute('aria-invalid', String(!!text))
    error.textContent = text
    error.classList.toggle('d-block', !!text)
    skip.hidden = !rejected
  }

  function restoreFiles() {
    // The picker replaces its FileList on each selection. Submit exactly the
    // local files still visible, while approved files retain their server IDs.
    const transfer = new DataTransfer()
    for (const { file } of previews.values()) transfer.items.add(file)
    input.files = transfer.files
  }

  function bytes() {
    return [...list.children].reduce((total, item) => total + Number(item.dataset.bytes || 0), 0)
  }

  function update() {
    const length = list.childElementCount
    count.textContent = length + ' / 4'
    message(length > 4 ? labels.count : bytes() > Number(labels.total) ? labels.size : '')
  }

  function preview(file) {
    const item = document.createElement('li')
    item.dataset.reviewItem = ''
    item.dataset.bytes = file.size
    const url = URL.createObjectURL(file)
    previews.set(item, { file, url })
    const video = /\.(mp4|webm)$/i.test(file.name)
    const media = document.createElement(video ? 'video' : 'img')
    if (video) {
      media.controls = true
      media.playsInline = true
      media.preload = 'metadata'
      media.setAttribute('aria-label', file.name)
    } else media.alt = file.name
    media.src = url
    const remove = document.createElement('button')
    remove.type = 'button'
    remove.dataset.reviewRemove = ''
    remove.setAttribute('aria-label', labels.remove + ' ' + file.name)
    const icon = document.createElement('i')
    icon.className = 'fa-solid fa-xmark'
    icon.setAttribute('aria-hidden', 'true')
    remove.append(icon)
    item.append(media, remove)
    list.append(item)
  }

  function validate(files) {
    if (list.childElementCount + files.length > 4) return labels.count
    let total = bytes()
    for (const file of files) {
      const video = /\.(mp4|webm)$/i.test(file.name)
      if (!video && !/\.(jpe?g|png|webp)$/i.test(file.name)) return labels.format
      if (!file.size || file.size > Number(video ? labels.video : labels.image)) return labels.size
      total += file.size
    }
    return total > Number(labels.total) ? labels.size : ''
  }

  // Unchecked values survive the storefront's language change, but are not posted.
  for (const keep of list.querySelectorAll('input:not(:checked)')) {
    const item = keep.closest('li')
    list.before(keep)
    item.remove()
  }
  for (const file of input.files) preview(file)
  update()
  input.addEventListener('change', () => {
    const files = [...input.files]
    const problem = validate(files)
    if (!problem) for (const file of files) preview(file)
    restoreFiles()
    if (problem) message(problem, true)
    else update()
  }, { signal })
  skip.addEventListener('click', () => {
    update()
    input.focus()
  }, { signal })
  list.addEventListener('click', event => {
    const item = event.target.closest('[data-review-remove]')?.closest('li')
    if (!item) return
    const next = item.nextElementSibling || item.previousElementSibling
    const keep = item.querySelector('input')
    if (keep) {
      keep.checked = false
      list.before(keep)
    } else {
      URL.revokeObjectURL(previews.get(item).url)
      previews.delete(item)
      restoreFiles()
    }
    item.remove()
    update()
    ;(next?.querySelector('button') || input).focus()
  }, { signal })
  disposeAttachments = () => {
    events.abort()
    for (const [item, { url }] of previews) {
      URL.revokeObjectURL(url)
      item.remove()
    }
    disposeAttachments = null
  }
}

// Review pagination replaces the list without reloading the document.
document.addEventListener('click', event => {
  const link = event.target.closest('a[data-review-zoom]')
  if (!link || event.defaultPrevented || event.button || event.ctrlKey || event.shiftKey || event.metaKey || event.altKey) return
  event.preventDefault()
  const dialog = document.createElement('dialog')
  dialog.dataset.reviewPhoto = ''
  const image = link.querySelector('img').cloneNode()
  image.loading = 'eager'
  dialog.setAttribute('aria-label', image.alt)
  const close = document.createElement('button')
  close.type = 'button'
  close.setAttribute('aria-label', link.dataset.close)
  close.textContent = '×'
  dialog.append(image, close)
  dialog.addEventListener('click', event => {
    if (event.target !== image) dialog.close()
  })
  dialog.addEventListener('close', () => dialog.remove(), { once: true })
  document.body.append(dialog)
  dialog.showModal()
})

const votingLists = new WeakSet()

function initVoting({ request, browserUrl, showAlert }) {
  const list = document.getElementById('review')
  if (!list || votingLists.has(list)) return
  votingLists.add(list)
  list.addEventListener('click', async event => {
    const button = event.target.closest('button[data-review-vote]')
    const group = button?.closest('[data-review-helpful]')
    if (!group || group.hasAttribute('aria-busy') || button.getAttribute('aria-pressed') === 'true') return
    const { url, token, reviewHelpful, failure } = group.dataset
    const body = new URLSearchParams({ review_id: reviewHelpful, vote_token: token, vote: button.dataset.reviewVote })
    group.setAttribute('aria-busy', 'true')
    try {
      const { json } = await request(browserUrl(url), { method: 'POST', body, button })
      if (!group.isConnected) return
      if (![0, 1].includes(json?.vote) || !Number.isInteger(json.yes) || !Number.isInteger(json.no)) {
        showAlert('danger', json?.error || failure)
        return
      }
      group.querySelector('[data-vote-count="1"]').textContent = json.yes
      group.querySelector('[data-vote-count="0"]').textContent = json.no
      for (const option of group.querySelectorAll('[data-review-vote]')) {
        option.setAttribute('aria-pressed', String(Number(option.dataset.reviewVote) === json.vote))
      }
    } finally {
      group.removeAttribute('aria-busy')
    }
  })
}

export function initProductReviews(services) {
  if (services) initVoting(services)
  disposeAttachments?.()
  const attachments = document.querySelector('[data-review-attachments]')
  if (attachments) initAttachments(attachments)
  const feedback = document.querySelector('.ocn-feedback-switch')
  if (feedback) {
    feedback.querySelector('[data-question-count]').textContent = '(' + document.querySelector('[data-ocn-questions]').dataset.total + ')'
    feedback.addEventListener('click', event => {
      const button = event.target.closest('[data-feedback-show]')
      if (button) selectFeedback(button.dataset.feedbackShow)
    })
  }
  const excerpt = document.querySelector('#review .ocn-review p')
  const photos = document.querySelector('#product-info .ocn-photo-panel')
  if (excerpt && photos && !photos.querySelector('.ocn-review-excerpt')) {
    const link = document.createElement('a')
    link.href = '#tab-review'
    link.className = 'ocn-review-excerpt'
    link.dataset.ocnReviewTab = ''
    const text = document.createElement('span')
    text.textContent = excerpt.textContent.trim()
    const label = document.createElement('strong')
    label.textContent = document.querySelector('.ocn-item-reviews [data-ocn-review-tab]').textContent
    link.append(label, text)
    photos.append(link)
  }
  if (location.hash === '#write-review') document.querySelector('[data-ocn-review-tab="write"]')?.click()
}
