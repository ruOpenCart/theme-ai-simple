(() => {
  'use strict'

  const editor = document.getElementById('footer-editor')
  if (!editor) return
  const form = editor.querySelector('#form-module')
  const status = editor.querySelector('#input-status')
  const list = form.querySelector('[data-items]')
  const rows = () => [...list.children]
  let errorId = 0
  const text = form.dataset
  const tabs = [...form.querySelectorAll('[role="tab"]')]
  const message = editor.querySelector('[data-message]')
  const dirtyLabel = editor.querySelector('[data-unsaved]')
  const preview = editor.querySelector('.footer-preview')
  const language = preview.querySelector('[data-preview-language]')
  const grid = preview.querySelector('[data-preview-grid]')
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

  function reveal(field) {
    const section = field.closest('[role="tabpanel"]')
    if (section) showTab(document.getElementById(section.getAttribute('aria-labelledby')))
    field.focus()
  }

  function notify(content, type) {
    message.className = 'alert alert-' + type
    message.textContent = content
    message.hidden = !content
  }

  function snapshot() {
    return new URLSearchParams(new FormData(form)).toString()
  }

  function previewText(parent, tag, value) {
    const node = document.createElement(tag)
    node.textContent = value
    parent.append(node)
    return node
  }


  function render() {
    const read = key => form.elements.namedItem('description[' + language.value + '][' + key + ']').value.trim()
    preview.querySelector('[data-preview-disabled]').hidden = status.checked
    grid.replaceChildren()
    for (const row of rows()) {
      row.querySelector('[data-move="up"]').disabled = !row.previousElementSibling
      row.querySelector('[data-move="down"]').disabled = !row.nextElementSibling
      if (!row.querySelector('input').checked) continue
      const column = document.createElement('div')
      const key = row.dataset.section
      const fallback = row.querySelector('span').textContent
      if (key === 'about') {
        if (form.elements.logo.checked && text.logo) {
          const img = document.createElement('img')
          img.src = text.logo
          img.alt = ''
          column.append(img)
        }
        previewText(column, 'strong', read('about_title') || text.store || fallback)
        if (read('about')) previewText(column, 'p', read('about'))
        if (read('link') && read('link_title')) previewText(column, 'span', read('link_title'))
      } else {
        previewText(column, 'strong', key === 'contacts' ? read('contacts_title') || fallback : fallback)
        for (let i = 0; i < 3; i++) column.append(document.createElement('i'))
      }
      grid.append(column)
    }
    preview.querySelector('[data-powered]').textContent = read('copyright').replaceAll('{year}', new Date().getFullYear()) || '© ' + text.store
    dirtyLabel.hidden = saved === snapshot()
  }

  function clearError(field) {
    if (!field.classList.contains('is-invalid')) return
    document.getElementById(field.getAttribute('aria-errormessage'))?.remove()
    field.classList.remove('is-invalid')
    field.removeAttribute('aria-invalid')
    field.removeAttribute('aria-errormessage')
  }

  function markError(field, reason) {
    clearError(field)
    const feedback = document.createElement('div')
    feedback.className = 'invalid-feedback d-block'
    feedback.id = 'footer-error-' + ++errorId
    feedback.textContent = reason
    field.classList.add('is-invalid')
    field.setAttribute('aria-invalid', 'true')
    field.setAttribute('aria-errormessage', feedback.id)
    field.after(feedback)
  }

  function focusError() {
    const first = form.querySelector('.is-invalid')
    if (first) reveal(first)
    else message.focus()
  }

  list.addEventListener('click', event => {
    const button = event.target.closest('[data-move]')
    if (!button) return
    const row = button.closest('[data-section]')
    if (button.dataset.move === 'up') row.previousElementSibling?.before(row)
    else row.nextElementSibling?.after(row)
    render()
    ;(button.disabled ? row.querySelector('input') : button).focus()
  })
  editor.addEventListener('input', event => {
    const field = event.target
    if (field.form !== form) return
    clearError(field)
    message.hidden = true
    if (field.dataset.language) language.value = field.dataset.language
    render()
  })
  language.addEventListener('change', render)

  form.addEventListener('submit', async event => {
    event.preventDefault()
    if (saving) return
    message.hidden = true
    for (const field of form.querySelectorAll('.is-invalid')) clearError(field)
    const name = form.elements.namedItem('name')
    if ([...name.value.trim()].length < 3 || [...name.value.trim()].length > 64) markError(name, text.errorName)
    if (form.querySelector('.is-invalid')) {
      focusError()
      return
    }

    const data = new FormData(form)
    if (event.submitter?.name === 'close') data.set('close', '1')
    saving = true
    form.inert = true
    editor.querySelector('.footer-actions').inert = true
    notify(text.textSaving, 'info')
    try {
      const response = await fetch(form.action, {
        method: 'POST', body: data, headers: { 'X-Requested-With': 'XMLHttpRequest' }
      })
      if (!response.ok) throw new Error()
      const json = await response.json()
      form.inert = false
      if (json.error) {
        const errors = typeof json.error === 'string' ? { warning: json.error } : json.error
        notify(errors.warning || '', 'danger')
        for (const [key, reason] of Object.entries(errors)) {
          const field = form.elements.namedItem(key)
          if (field?.willValidate) markError(field, reason)
        }
        if (!form.querySelector('.is-invalid') && message.hidden) notify(text.errorSave, 'danger')
        focusError()
        return
      }
      if (json.redirect) {
        leaving = true
        location.assign(json.redirect)
        return
      }
      if (!json.success || !json.module_id) throw new Error()
      form.elements.module_id.value = json.module_id
      const url = new URL(location.href)
      url.searchParams.set('module_id', json.module_id)
      history.replaceState(history.state, '', url)
      historyPanel.dataset.id = json.module_id
      historyPanel.dispatchEvent(new Event('ocn:settings-saved'))
      saved = snapshot()
      dirtyLabel.hidden = true
      notify(json.success, 'success')
      message.focus({ preventScroll: true })
      message.scrollIntoView({ block: 'nearest' })
    } catch {
      notify(text.errorSave, 'danger')
      message.focus()
    } finally {
      form.inert = false
      editor.querySelector('.footer-actions').inert = false
      saving = false
    }
  })

  editor.querySelector('[data-cancel]').addEventListener('click', event => {
    if (event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return
    if (saved !== snapshot() && !confirm(text.textDiscard)) event.preventDefault()
    else leaving = true
  })
  window.addEventListener('beforeunload', event => {
    if (leaving || saved === snapshot()) return
    event.preventDefault()
    event.returnValue = true
  })

  window.addEventListener('pageshow', () => { leaving = false })
  render()
  saved = snapshot()
  dirtyLabel.hidden = true
})()
