(() => {
  'use strict'

  const editor = document.getElementById('benefits-editor')
  if (!editor) return
  const form = editor.querySelector('#form-module')
  const status = editor.querySelector('#input-status')
  const list = form.querySelector('[data-items]')
  const add = form.querySelector('[data-add]')
  const template = editor.querySelector('#benefits-row')
  const rows = () => [...list.children]
  let drag
  let errorId = 0
  let nextId = list.childElementCount
  const text = form.dataset
  const tabs = [...form.querySelectorAll('[role="tab"]')]
  const message = editor.querySelector('[data-message]')
  const dirtyLabel = editor.querySelector('[data-unsaved]')
  const preview = editor.querySelector('.benefits-preview')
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
    const heading = preview.querySelector('[data-preview-title]')
    heading.textContent = form.elements.namedItem('title[' + language.value + ']')?.value.trim() || ''
    heading.hidden = !heading.textContent
    preview.querySelector('[data-preview-disabled]').hidden = status.checked
    grid.dataset.layout = form.elements.layout.value
    form.querySelector('[data-columns]').hidden = grid.dataset.layout === 'product'
    grid.replaceChildren()
    const items = rows()
    form.elements.item_count.value = items.length
    items.forEach((row, index) => {
      const icon = row.querySelector('[data-icon-select]').value
      const hasImage = !!row.querySelector('[data-image]').value
      const thumb = row.querySelector('[data-thumb]')
      row.querySelector('[data-image-clear]').disabled = !hasImage
      filterIcons(row)
      const result = row.querySelector('[data-result-icon]')
      result.className = 'fa-solid fa-' + icon
      result.hidden = hasImage
      thumb.hidden = !hasImage
      row.querySelector('[data-result-label]').textContent = hasImage
        ? row.querySelector('[data-image]').value.split('/').pop()
        : row.querySelector('[data-icon-choice="' + icon + '"]')?.title || ''
      row.querySelector('[data-caption]').textContent = text.itemLabel + ' ' + (index + 1)
      row.querySelector('[data-action="up"]').disabled = index === 0
      row.querySelector('[data-action="down"]').disabled = index === items.length - 1
      row.querySelector('[data-order]').value = index
      for (const field of row.querySelectorAll('[name]')) {
        field.name = field.name.replace(/^items\[\d+\]/, 'items[' + index + ']')
      }
      const fields = row.querySelector('[data-language="' + language.value + '"]')
      const title = fields?.querySelector('[data-field="title"]').value.trim()
      if (!title) return
      const card = document.createElement('article')
      if (hasImage) {
        const img = document.createElement('img')
        img.alt = ''
        img.src = thumb.src
        card.append(img)
      } else {
        previewText(card, 'i', '').className = 'fa-solid fa-' + icon
      }
      const body = previewText(card, 'div', '')
      const name = previewText(body, 'strong', title)
      if (fields.querySelector('[data-field="link"]').value.trim()) {
        previewText(name, 'i', '').className = 'fa-solid fa-arrow-right'
      }
      const description = fields.querySelector('[data-field="text"]').value.trim()
      if (description) previewText(body, 'p', description)
      const cell = document.createElement('div')
      cell.append(card)
      grid.append(cell)
    })
    preview.querySelector('[data-preview-empty]').hidden = !!grid.childElementCount
    for (const field of form.querySelectorAll('[data-column]')) {
      const key = '--benefits-' + field.dataset.column
      const count = Math.min(Number(field.value), grid.childElementCount)
      if (count && grid.dataset.layout === 'cards') grid.style.setProperty(key, count)
      else grid.style.removeProperty(key)
    }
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
    feedback.id = 'benefits-error-' + ++errorId
    feedback.textContent = reason
    field.classList.add('is-invalid')
    field.setAttribute('aria-invalid', 'true')
    field.setAttribute('aria-errormessage', feedback.id)
    ;(field.closest('.benefits-choice') || field).after(feedback)
  }

  function focusError() {
    const first = form.querySelector('.is-invalid')
    if (first) reveal(first)
    else message.focus()
  }

  function validLink(link) {
    if (!link) return true
    if (link.length > 1024 || /[\x00-\x20\x7f\\]/.test(link)) return false
    if (link.startsWith('/')) return !link.startsWith('//')
    if (link.startsWith('index.php?')) return link.length > 10
    if (!/^https?:\/\/[^/]/i.test(link)) return false
    try {
      const url = new URL(link)
      return !!url.hostname && !url.username && !url.password
    } catch {
      return false
    }
  }

  function insert(source) {
    const row = template.content.firstElementChild.cloneNode(true)
    // OpenCart addresses the hidden field and thumbnail by ID, independently of form order.
    const picker = row.querySelector('[data-oc-toggle="image"]')
    const image = row.querySelector('[data-image]')
    const thumb = row.querySelector('[data-thumb]')
    image.id = 'benefits-image-' + nextId
    thumb.id = 'benefits-thumb-' + nextId++
    picker.dataset.ocTarget = '#' + image.id
    picker.dataset.ocThumb = '#' + thumb.id
    if (source) {
      const fields = source.querySelectorAll('[data-field], [data-icon-select], [data-image]')
      row.querySelectorAll('[data-field], [data-icon-select], [data-image]').forEach((field, i) => { field.value = fields[i].value })
      thumb.src = source.querySelector('[data-thumb]').src
      source.after(row)
    } else {
      list.append(row)
    }
    clearError(add)
    render()
    row.querySelector('[data-field="title"]').focus()
  }

  function filterIcons(row) {
    const normalize = value => value.toLowerCase().replaceAll('ё', 'е').replaceAll('-', ' ')
    const query = normalize(row.querySelector('[data-icon-search]').value.trim())
    const more = row.querySelector('[data-icon-more]')
    const expanded = more.getAttribute('aria-expanded') === 'true'
    more.hidden = !!query
    more.querySelector('span').hidden = expanded
    more.lastElementChild.hidden = !expanded
    const icons = [...row.querySelectorAll('[data-icon-choice]')]
    const selected = icons.find(btn => btn.dataset.iconChoice === row.querySelector('[data-icon-select]').value)
    const image = row.querySelector('[data-image]').value
    const count = selected && icons.indexOf(selected) >= 8 ? 7 : 8
    icons.forEach((btn, index) => {
      btn.hidden = query
        ? !normalize([btn.title, btn.dataset.alias, btn.dataset.iconChoice].join(' ')).includes(query)
        : !expanded && index >= count && btn !== selected
      btn.setAttribute('aria-pressed', String(!image && btn === selected))
      btn.tabIndex = -1
    })
    const first = icons.find(btn => !btn.hidden)
    row.querySelector('[data-icon-empty]').hidden = !!first
    if (first) (selected && !selected.hidden ? selected : first).tabIndex = 0
  }

  add.addEventListener('click', () => insert())
  list.addEventListener('keydown', event => {
    if (event.target.matches('[data-icon-search]') && event.key === 'Enter') {
      event.preventDefault()
      event.target.closest('[data-item]').querySelector('[data-icon-choice]:not([hidden])')?.focus()
      return
    }
    const button = event.target.closest('[data-icon-choice]')
    if (!button) return
    const choices = [...button.parentElement.children].filter(choice => !choice.hidden)
    const width = getComputedStyle(button.parentElement).gridTemplateColumns.split(' ').length
    const current = choices.indexOf(button)
    const index = {
      ArrowLeft: current - 1, ArrowRight: current + 1, ArrowUp: current - width,
      ArrowDown: current + width, Home: 0, End: choices.length - 1
    }[event.key]
    if (index === undefined) return
    event.preventDefault()
    choices[(index + choices.length) % choices.length].focus()
  })
  new MutationObserver(records => {
    // The native file manager updates the thumbnail and value without dispatching input.
    for (const { target } of records) {
      if (target.matches('[data-thumb], [data-image]')) {
        clearError(target.closest('[data-item]').querySelector('[data-oc-toggle="image"]'))
        message.hidden = true
        render()
        return
      }
    }
  }).observe(list, { subtree: true, attributes: true, attributeFilter: ['src', 'value'] })

  list.addEventListener('click', event => {
    const more = event.target.closest('[data-icon-more]')
    if (more) {
      more.setAttribute('aria-expanded', String(more.getAttribute('aria-expanded') !== 'true'))
      filterIcons(more.closest('[data-item]'))
      return
    }
    const choice = event.target.closest('[data-icon-choice], [data-image-clear]')
    if (choice) {
      const row = choice.closest('[data-item]')
      row.querySelector('[data-icon-search]').value = ''
      row.querySelector('[data-icon-more]').setAttribute('aria-expanded', 'false')
      if (choice.dataset.iconChoice) row.querySelector('[data-icon-select]').value = choice.dataset.iconChoice
      row.querySelector('[data-image]').value = ''
      const thumb = row.querySelector('[data-thumb]')
      thumb.src = thumb.dataset.ocPlaceholder
      clearError(row.querySelector('[data-oc-toggle="image"]'))
      clearError(row.querySelector('[data-icon-choice].is-invalid') || choice)
      render()
      row.querySelector('[data-icon-choice][aria-pressed="true"]')?.focus()
      return
    }
    const button = event.target.closest('[data-action]')
    if (!button) return
    const row = button.closest('[data-item]')
    const next = row.nextElementSibling
    const prev = row.previousElementSibling
    switch (button.dataset.action) {
      case 'copy': return insert(row)
      case 'remove': row.remove(); break
      case 'up': if (prev) prev.before(row); break
      case 'down': if (next) next.after(row); break
    }
    render()
    if (!row.isConnected) ((next || prev)?.querySelector('[data-icon-choice][tabindex="0"]') || add).focus()
    else if (button.disabled) row.querySelector('[data-icon-choice][tabindex="0"]').focus()
    else button.focus()
  })

  list.addEventListener('dragstart', event => {
    if (!event.target.closest('[data-drag]')) return
    drag = event.target.closest('[data-item]')
    event.dataTransfer.effectAllowed = 'move'
    event.dataTransfer.setData('text/plain', drag.querySelector('[data-order]').value)
    drag.classList.add('is-dragging')
  })
  list.addEventListener('dragover', event => {
    if (!drag) return
    event.preventDefault()
    const target = event.target.closest('[data-item]')
    for (const row of rows()) row.classList.toggle('is-target', row === target && row !== drag)
  })
  list.addEventListener('drop', event => {
    if (!drag) return
    event.preventDefault()
    const target = event.target.closest('[data-item]')
    if (!target || target === drag) return
    if (rows().indexOf(target) > rows().indexOf(drag)) target.after(drag)
    else target.before(drag)
    finishDrag()
    render()
  })
  function finishDrag() {
    drag = null
    for (const row of rows()) row.classList.remove('is-dragging', 'is-target')
  }
  list.addEventListener('dragend', finishDrag)

  editor.addEventListener('input', event => {
    const field = event.target
    if (field.matches('[data-icon-search]')) return filterIcons(field.closest('[data-item]'))
    if (field.form !== form) return
    clearError(field)
    message.hidden = true
    if (field.matches('[data-field="title"]') && field.value.trim()) {
      for (const title of field.closest('[data-item]').querySelectorAll('[data-field="title"]')) {
        if (![...title.closest('fieldset').querySelectorAll('[data-field]')].some(node => node.value.trim())) clearError(title)
      }
    }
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
    if (!list.childElementCount) markError(add, text.errorItems)
    for (const row of rows()) {
      let translated = false
      for (const fields of row.querySelectorAll('[data-language]')) {
        const title = fields.querySelector('[data-field="title"]')
        const link = fields.querySelector('[data-field="link"]')
        const content = fields.querySelector('[data-field="text"]')
        if (title.value.trim()) translated = true
        else if (content.value.trim() || link.value.trim()) markError(title, text.errorTitle)
        if (!validLink(link.value.trim())) markError(link, text.errorLink)
      }
      if (!translated && !row.querySelector('[data-field="title"].is-invalid')) {
        markError(row.querySelector('[data-field="title"]'), text.errorTitle)
      }
    }
    if (form.querySelector('.is-invalid')) {
      focusError()
      return
    }

    const data = new FormData(form)
    if (event.submitter?.name === 'close') data.set('close', '1')
    saving = true
    form.inert = true
    editor.querySelector('.benefits-actions').inert = true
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
          let field = key === 'items' ? add : form.elements.namedItem(key)
          if (field?.matches?.('[data-image]')) field = field.closest('[data-item]').querySelector('[data-oc-toggle="image"]')
          if (field?.matches?.('[data-icon-select]')) field = field.closest('[data-item]').querySelector('[data-icon-choice]')
          if (field && (field.willValidate || field.type === 'button')) markError(field, reason)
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
      editor.querySelector('.benefits-actions').inert = false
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
