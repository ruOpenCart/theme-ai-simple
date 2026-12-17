(() => {
  'use strict'

  const editor = document.getElementById('feedback-editor')
  if (!editor) return
  const form = editor.querySelector('#form-feedback')
  const status = editor.querySelector('#input-status')
  const text = form.dataset
  const tabs = [...form.querySelectorAll('[role="tab"]')]
  const message = editor.querySelector('[data-message]')
  const dirtyLabel = editor.querySelector('[data-unsaved]')
  const preview = editor.querySelector('.feedback-preview')
  let saved
  let leaving = false
  const historyPanel = form.querySelector('[data-settings-history]')
  historyPanel.addEventListener('ocn:settings-reload', () => { leaving = true })
  let saving = false

  function showTab(tab) {
    for (const button of tabs) {
      const selected = button === tab
      button.setAttribute('aria-selected', String(selected))
      button.tabIndex = selected ? 0 : -1
      document.getElementById(button.getAttribute('aria-controls')).hidden = !selected
    }
  }

  for (const tab of tabs) {
    tab.addEventListener('click', () => showTab(tab))
    tab.addEventListener('keydown', event => {
      const visible = tabs.filter(button => !button.hidden)
      const index = visible.indexOf(event.currentTarget)
      const target = {
        ArrowLeft: (index + visible.length - 1) % visible.length,
        ArrowRight: (index + 1) % visible.length,
        Home: 0,
        End: visible.length - 1
      }[event.key]
      if (target === undefined) return
      event.preventDefault()
      showTab(visible[target])
      visible[target].focus()
    })
  }

  function notify(content, type) {
    message.className = 'alert alert-' + type
    message.textContent = content
    message.hidden = !content
  }

  function snapshot() {
    return new URLSearchParams(new FormData(form)).toString()
  }

  const replies = [...form.querySelectorAll('[data-answer]')]
  const question = preview.querySelector('[data-preview-question]')
  const answer = preview.querySelector('[data-preview-answer]')
  const dirty = () => saved !== snapshot() || replies.some(field => field.value !== field.defaultValue)

  function render() {
    preview.querySelector('[data-preview-disabled]').hidden = status.checked
    dirtyLabel.hidden = !dirty()
  }
  editor.addEventListener('input', event => {
    const field = event.target
    if (field.form !== form) return
    if (field.matches('[data-answer]')) {
      const row = field.closest('[data-question-id]')
      question.textContent = row.querySelector('.feedback-question').textContent
      answer.textContent = field.value
      field.classList.remove('is-invalid')
      row.querySelector('[data-result]').textContent = ''
    }
    message.hidden = true
    render()
  })

  const queue = document.getElementById('feedback-tab-questions')
  const reviews = document.getElementById('feedback-tab-reviews')
  const params = new URL(location.href).searchParams
  if (reviews && params.has('review_page')) showTab(reviews)
  else if (params.has('page')) showTab(queue)
  form.querySelector('[data-show-reviews]')?.addEventListener('click', () => {
    showTab(reviews)
    reviews.focus()
  })
  const panel = document.getElementById('feedback-reviews')
  panel?.addEventListener('click', async event => {
    const button = event.target.closest('[data-review-action]')
    if (!button || saving) return
    const row = button.closest('[data-review-change]')
    const action = button.dataset.reviewAction
    if (row.inert || (action === 'reject' && !confirm(panel.dataset.confirmReject))) return
    const result = panel.querySelector('[data-review-result]')
    row.inert = true
    result.hidden = true
    try {
      const response = await fetch(panel.dataset.reviewUrl, {
        method: 'POST',
        body: new URLSearchParams({ change_id: row.dataset.reviewChange, action })
      })
      if (!response.ok) throw new Error()
      const json = await response.json()
      if (json.success) {
        const count = reviews.querySelector('[data-review-count]')
        count.textContent = String(Number(count.textContent) - 1)
        count.hidden = count.textContent === '0'
        panel.querySelector('[data-reviews-empty]').hidden = !count.hidden
      }
      result.textContent = json.success || json.error || text.errorSave
      result.className = 'alert mb-0 ' + (json.success ? 'alert-success' : 'alert-danger')
      row.before(result)
      if (json.success) row.remove()
    } catch {
      result.className = 'alert alert-danger mb-0'
      result.textContent = text.errorSave
      row.before(result)
    } finally {
      row.inert = false
      result.hidden = false
      result.tabIndex = -1
      result.focus({ preventScroll: true })
      result.scrollIntoView({ block: 'nearest' })
    }
  })
  form.querySelector('[data-show-questions]').addEventListener('click', () => {
    showTab(queue)
    queue.focus()
  })
  form.addEventListener('click', async event => {
    const button = event.target.closest('[data-moderate]')
    if (!button || saving) return
    const row = button.closest('[data-question-id]')
    const field = row.querySelector('[data-answer]')
    const result = row.querySelector('[data-result]')
    const data = new FormData()
    data.set('question_id', row.dataset.questionId)
    data.set('status', button.dataset.moderate)
    data.set('answer', field.value)
    row.inert = true
    result.textContent = ''
    try {
      const response = await fetch(text.moderateUrl, { method: 'POST', body: data })
      if (!response.ok) throw new Error()
      const json = await response.json()
      if (!json.success) {
        result.classList.add('text-danger')
        result.textContent = json.error || text.errorSave
        field.classList.add('is-invalid')
        row.inert = false
        field.focus()
        return
      }
      field.defaultValue = field.value
      row.querySelector('[data-question-status]').textContent = json.success
      result.classList.remove('text-danger')
      result.textContent = json.success
      render()
    } catch {
      result.classList.add('text-danger')
      result.textContent = text.errorSave
    } finally {
      row.inert = false
    }
  })

  form.addEventListener('submit', async event => {
    event.preventDefault()
    if (saving) return
    message.hidden = true
    const data = new FormData(form)
    if (event.submitter?.name === 'close') data.set('close', '1')
    saving = true
    form.inert = true
    editor.querySelector('.feedback-actions').inert = true
    notify(text.textSaving, 'info')
    try {
      const response = await fetch(form.action, {
        method: 'POST', body: data, headers: { 'X-Requested-With': 'XMLHttpRequest' }
      })
      if (!response.ok) throw new Error()
      const json = await response.json()
      form.inert = false
      if (json.error) {
        notify(json.error, 'danger')
        message.focus()
        return
      }
      if (json.redirect) {
        if (replies.some(field => field.value !== field.defaultValue) && !confirm(text.textDiscard)) return
        leaving = true
        location.assign(json.redirect)
        return
      }
      if (!json.success) throw new Error()
      historyPanel.dispatchEvent(new Event('ocn:settings-saved'))
      saved = snapshot()
      render()
      notify(json.success, 'success')
      message.focus({ preventScroll: true })
      message.scrollIntoView({ block: 'nearest' })
    } catch {
      notify(text.errorSave, 'danger')
      message.focus()
    } finally {
      form.inert = false
      editor.querySelector('.feedback-actions').inert = false
      saving = false
    }
  })

  editor.querySelector('[data-cancel]').addEventListener('click', event => {
    if (event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return
    if (dirty() && !confirm(text.textDiscard)) event.preventDefault()
    else leaving = true
  })
  window.addEventListener('beforeunload', event => {
    if (leaving || !dirty()) return
    event.preventDefault()
    event.returnValue = true
  })

  window.addEventListener('pageshow', () => { leaving = false })
  render()
  saved = snapshot()
  dirtyLabel.hidden = true
})()
