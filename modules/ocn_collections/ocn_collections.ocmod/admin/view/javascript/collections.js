(() => {
  'use strict'

  const editor = document.getElementById('collections-editor')
  if (!editor) return
  const form = editor.querySelector('#form-module')
  const status = editor.querySelector('#input-status')
  const list = form.querySelector('[data-items]')
  const add = form.querySelector('[data-add]')
  const template = editor.querySelector('#collections-row')
  const rows = () => [...list.children]
  let drag
  let errorId = 0
  const text = form.dataset
  const tabs = [...form.querySelectorAll('[role="tab"]')]
  const message = editor.querySelector('[data-message]')
  const dirtyLabel = editor.querySelector('[data-unsaved]')
  const preview = editor.querySelector('.collections-preview')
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


  const sampleTabs = preview.querySelector('[data-preview-tabs]')
  let selected
  function render() {
    const heading = preview.querySelector('[data-preview-title]')
    heading.textContent = form.elements.namedItem('title[' + language.value + ']')?.value.trim() || ''
    heading.hidden = !heading.textContent
    preview.querySelector('[data-preview-disabled]').hidden = status.checked
    grid.replaceChildren()
    sampleTabs.replaceChildren()
    const items = rows()
    if (!items.includes(selected)) selected = items[0]
    form.elements.tab_count.value = items.length
    const viewed = items.find(row => row.querySelector('[data-source]').value === 'viewed')
    items.forEach((row, index) => {
      const source = row.querySelector('[data-source]')
      source.querySelector('option[value="viewed"]').disabled = !!viewed && viewed !== row
      const manual = source.value === 'featured'
      row.querySelector('[data-manual]').hidden = !manual
      row.querySelector('[data-caption]').textContent = text.itemLabel + ' ' + (index + 1)
      row.querySelector('[data-action="up"]').disabled = index === 0
      row.querySelector('[data-action="down"]').disabled = index === items.length - 1
      row.querySelector('[data-action="copy"]').disabled = source.value === 'viewed'
      for (const field of row.querySelectorAll('[name]')) {
        field.name = field.name.replace(/^tabs\[\d+\]/, 'tabs[' + index + ']')
      }
      const products = [...row.querySelectorAll('[data-products] input')]
      for (const field of products) field.disabled = !manual
      const title = row.querySelector('[data-language="' + language.value + '"]')?.value.trim() || source.selectedOptions[0].textContent
      const button = previewText(sampleTabs, 'button', title)
      button.type = 'button'
      button.setAttribute('aria-pressed', String(row === selected))
      button.addEventListener('click', () => {
        selected = row
        render()
        sampleTabs.children[index].focus({preventScroll:true})
      })
      if (selected !== row) return
      const limit = Number(row.querySelector('[data-limit]').value)
      const count = manual ? Math.min(limit, products.length) : limit
      for (let i = 0; i < count; i++) {
        const card = previewText(grid, 'article', '')
        previewText(card, 'i', '').className = 'fa-solid fa-box-open'
        previewText(card, 'strong', manual ? products[i].parentNode.querySelector('span').textContent : text.sample + ' ' + (i + 1))
      }
    })
    const empty = preview.querySelector('[data-preview-empty]')
    empty.hidden = !!grid.childElementCount
    if (items.length && !grid.childElementCount) empty.textContent = text.errorProducts
    else empty.textContent = text.errorItems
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
    feedback.id = 'collections-error-' + ++errorId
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

  const requests = new WeakMap()
  function search(input) {
    const row = input.closest('[data-item]')
    const results = row.querySelector('[data-results]')
    requests.get(input)?.abort()
    results.replaceChildren()
    const term = input.value.trim()
    if (!term) return
    const request = new AbortController()
    requests.set(input, request)
    const timer = setTimeout(async () => {
      const url = new URL(text.autocomplete, location.href)
      url.searchParams.set('filter_name', term)
      results.textContent = text.loading
      try {
        const response = await fetch(url, {signal:request.signal})
        if (!response.ok) throw new Error()
        const products = await response.json()
        if (request.signal.aborted || !input.isConnected) return
        if (!Array.isArray(products)) throw new Error()
        results.replaceChildren()
        for (const product of products) {
          const id = Number(product.product_id)
          if (!id || row.querySelector('[data-products] input[value="' + id + '"]')) continue
          const option = previewText(results, 'button', product.name + ' · #' + id)
          option.type = 'button'
          option.className = 'list-group-item list-group-item-action'
          option.addEventListener('click', () => {
            const chip = editor.querySelector('#collections-product').content.firstElementChild.cloneNode(true)
            chip.querySelector('input').value = id
            chip.querySelector('span').textContent = product.name
            row.querySelector('[data-products]').append(chip)
            clearError(input)
            results.replaceChildren()
            input.value = ''
            input.focus()
            render()
          })
        }
        if (!results.childElementCount) results.textContent = text.empty
      } catch {
        if (!request.signal.aborted) results.textContent = text.errorSearch
      }
    }, 240)
    request.signal.addEventListener('abort', () => clearTimeout(timer))
  }

  list.addEventListener('keydown', event => {
    if (!event.target.matches('[data-search]')) return
    if (event.key === 'Enter' || event.key === 'ArrowDown') {
      event.preventDefault()
      event.target.closest('[data-item]').querySelector('[data-results] button')?.focus()
    } else if (event.key === 'Escape') {
      event.target.value = ''
      search(event.target)
    }
  })

  function insert(source) {
    const row = template.content.firstElementChild.cloneNode(true)
    if (source) {
      const fields = source.querySelectorAll('select, [data-field]')
      row.querySelectorAll('select, [data-field]').forEach((field, i) => { field.value = fields[i].value })
      for (const product of source.querySelectorAll('[data-remove-product]')) {
        row.querySelector('[data-products]').append(product.cloneNode(true))
      }
      source.after(row)
    } else {
      list.append(row)
    }
    selected = row
    clearError(add)
    render()
    row.querySelector('[data-field="title"]').focus()
  }

  add.addEventListener('click', () => insert())
  list.addEventListener('click', event => {
    const product = event.target.closest('[data-remove-product]')
    if (product) {
      product.closest('[data-item]').querySelector('[data-search]').focus()
      product.remove()
      render()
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
    if (!row.isConnected) ((next || prev)?.querySelector('[data-source]') || add).focus()
    else if (button.disabled) row.querySelector('[data-source]').focus()
    else button.focus()
  })

  list.addEventListener('dragstart', event => {
    if (!event.target.closest('[data-drag]')) return
    drag = event.target.closest('[data-item]')
    event.dataTransfer.effectAllowed = 'move'
    event.dataTransfer.setData('text/plain', String(rows().indexOf(drag)))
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
    if (field.form !== form) return
    clearError(field)
    message.hidden = true
    if (field.matches('[data-search]')) return search(field)
    if (field.matches('[data-source]')) clearError(field.closest('[data-item]').querySelector('[data-search]'))
    if (field.closest('[data-item]')) selected = field.closest('[data-item]')
    if (field.dataset.language || field.dataset.title) language.value = field.dataset.language || field.dataset.title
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
    let viewed = false
    for (const row of rows()) {
      const source = row.querySelector('[data-source]')
      if (source.value === 'viewed') {
        if (viewed) markError(source, text.errorViewed)
        viewed = true
      }
      if (source.value === 'featured' && !row.querySelector('[data-products] input')) {
        markError(row.querySelector('[data-search]'), text.errorProducts)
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
    editor.querySelector('.collections-actions').inert = true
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
          const product = key.match(/^tabs\[(\d+)\]\[products\]$/)
          const field = product ? rows()[Number(product[1])]?.querySelector('[data-search]') : key === 'tabs' ? add : form.elements.namedItem(key)
          if (field && (field.willValidate || field === add)) markError(field, reason)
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
      editor.querySelector('.collections-actions').inert = false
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
