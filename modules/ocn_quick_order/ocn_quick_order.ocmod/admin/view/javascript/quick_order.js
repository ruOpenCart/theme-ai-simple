(() => {
  'use strict'

  const container = document.getElementById('quick_order-editor')
  if (!container) return
  const form = container.querySelector('#form-quick_order')
  const status = container.querySelector('#input-status')
  const text = form.dataset
  const tabs = [...form.querySelectorAll('[role="tab"]')]
  const message = container.querySelector('[data-message]')
  const dirtyLabel = container.querySelector('[data-unsaved]')
  const preview = container.querySelector('.quick_order-preview')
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

  const fields = [...form.querySelectorAll('[data-field]')]
  const actions = container.querySelector('.quick_order-actions')
  const snapshot = () => [status.checked, ...fields.map(field => field.value)].join('/')

  function render() {
    for (const field of fields) field.required = status.checked
    preview.querySelector('[data-preview-disabled]').hidden = status.checked
    preview.querySelector('[data-preview-article]').textContent = fields[1].selectedOptions[0].textContent
    preview.querySelector('[data-preview-status] strong').textContent = fields[0].selectedOptions[0].textContent
  }

  function fieldError(field, error) {
    field.classList.toggle('is-invalid', !!error)
    field.setAttribute('aria-invalid', String(!!error))
    document.getElementById(field.getAttribute('aria-errormessage')).textContent = error || ''
  }

  function showErrors(errors) {
    showTab(tabs[0])
    for (const field of fields) fieldError(field, errors[field.dataset.field])
    const first = fields.find(field => errors[field.dataset.field])
    notify(errors.warning || (first ? '' : text.errorSave), 'danger')
    return first || message
  }

  for (const control of [status, ...fields]) {
    control.addEventListener('change', () => {
      dirtyLabel.hidden = saved === snapshot()
      message.hidden = true
      for (const field of fields) {
        if (field === control || !status.checked) fieldError(field, '')
      }
      render()
    })
  }
  form.addEventListener('submit', async event => {
    event.preventDefault()
    if (saving) return
    const errors = {}
    for (const field of fields) {
      if (status.checked && field.value === '0') errors[field.dataset.field] = field.dataset.error
    }
    if (Object.keys(errors).length) {
      showErrors(errors).focus()
      return
    }
    const body = new FormData(form)
    const close = event.submitter?.name === 'close'
    if (close) body.set('close', '1')
    saving = true
    form.inert = actions.inert = true
    form.setAttribute('aria-busy', 'true')
    notify(text.saving, 'info')
    let focus = message
    try {
      const response = await fetch(form.action, {
        method: 'POST', body, headers: { 'X-Requested-With': 'XMLHttpRequest' }
      })
      if (!response.ok) throw new Error()
      const data = await response.json()
      if (data.error || !data.success) {
        focus = showErrors(data.error || {})
        return
      }
      if (close) {
        leaving = true
        location.assign(data.redirect || container.querySelector('[data-cancel]').href)
        return
      }
      saved = snapshot()
      dirtyLabel.hidden = true
      historyPanel.dispatchEvent(new Event('ocn:settings-saved'))
      notify(data.success, 'success')
    } catch {
      notify(text.errorSave, 'danger')
    } finally {
      form.inert = actions.inert = false
      form.removeAttribute('aria-busy')
      saving = false
      focus.focus({ preventScroll: true })
      focus.scrollIntoView({ block: 'nearest' })
    }
  })

  for (const link of container.querySelectorAll('[data-cancel], [data-store]')) {
    link.addEventListener('click', event => {
      if (event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return
      if (saved !== snapshot() && !confirm(text.textDiscard)) event.preventDefault()
      else leaving = true
    })
  }
  window.addEventListener('beforeunload', event => {
    if (leaving || saved === snapshot()) return
    event.preventDefault()
    event.returnValue = true
  })
  window.addEventListener('pageshow', () => { leaving = false })
  saved = snapshot()
  render()
})()
