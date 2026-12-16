(() => {
  'use strict'

  const editor = document.getElementById('wall-editor')
  if (!editor) return
  const form = editor.querySelector('#form-module')
  const status = editor.querySelector('#input-status')
  const list = form.querySelector('#wall-selection')
  const picker = form.querySelector('#wall-picker')
  const search = form.querySelector('#wall-search')
  const add = form.querySelector('#wall-add')
  const media = form.querySelector('#wall-media')
  const mediaSelect = media.querySelector('#wall-media-category')
  const image = media.querySelector('#wall-image')
  const thumb = media.querySelector('#wall-thumb')
  const overrides = form.querySelector('#wall-overrides')
  const categories = new Map([...picker.options].filter(o => o.value).map(option => [
    option.value, { ...option.dataset, id: option.value, path: option.textContent, option }
  ]))
  const selected = () => [...list.children].map(row => row.dataset.id)
  const source = form.elements.source
  const parent = form.elements.parent_id
  const mode = form.elements.image_mode
  const text = form.dataset
  const tabs = [...form.querySelectorAll('[role="tab"]')]
  const message = editor.querySelector('[data-message]')
  const dirtyLabel = editor.querySelector('[data-unsaved]')
  const preview = editor.querySelector('.wall-preview')
  const language = preview.querySelector('[data-preview-language]')
  const grid = preview.querySelector('[data-preview-grid]')
  let device = 'xl'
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

  function available() {
    if (source.value === 'manual') return selected().map(id => categories.get(id))
    const root = source.value === 'root' ? '0' : parent.value
    if (source.value === 'children' && root === '0') return []
    return [...categories.values()].filter(item => item.parent === root)
  }

  function currentIcon(item) {
    return item.icon || 'layer-group'
  }

  function render() {
    const heading = preview.querySelector('[data-preview-title]')
    heading.textContent = form.elements['title[' + language.value + ']']?.value.trim() || ''
    heading.hidden = !heading.textContent
    preview.querySelector('[data-preview-size]').textContent = form.elements['columns_' + device].closest('label').querySelector('small').textContent
    preview.querySelector('[data-preview-disabled]').hidden = status.checked
    preview.dataset.size = device
    grid.style.setProperty('--columns', form.elements['columns_' + device].value)
    grid.dataset.layout = form.elements.layout.value

    const hideEmpty = form.querySelector('#input-hide-empty').checked
    const count = form.querySelector('#input-show-count').checked
    const sort = form.elements.sort.value
    const rows = available().filter(item => item.active === '1' && item.store === '1' && (!hideEmpty || Number(item.total)))
    if (sort === 'count_desc') rows.sort((a, b) => b.total - a.total)
    if (sort === 'name_asc' || sort === 'name_desc') {
      const direction = sort === 'name_asc' ? 1 : -1
      rows.sort((a, b) => direction * a.name.localeCompare(b.name, document.documentElement.lang || undefined, { numeric: true }))
    }

    const fragment = document.createDocumentFragment()
    for (const item of rows.slice(0, Number(form.elements.limit.value) || rows.length)) {
      const card = document.createElement('div')
      card.className = 'wall-preview-card'
      const photo = document.createElement('div')
      photo.className = 'wall-preview-media'
      const url = mode.value === 'custom' && item.customThumb ? item.customThumb : item.thumb
      if (grid.dataset.layout !== 'chips' && mode.value !== 'icon' && url) {
        const img = new Image()
        img.alt = ''
        img.loading = 'lazy'
        img.src = url
        img.addEventListener('error', () => {
          img.remove()
          previewText(photo, 'i', '').className = 'fa-solid fa-' + currentIcon(item)
        }, {once: true})
        photo.append(img)
      } else {
        previewText(photo, 'i', '').className = 'fa-solid fa-' + currentIcon(item)
      }
      if (grid.dataset.layout !== 'chips') card.append(photo)
      previewText(card, 'strong', item.name)
      if (count) previewText(card, 'span', item.total)
      fragment.append(card)
    }
    grid.replaceChildren(fragment)
    preview.querySelector('[data-preview-empty]').hidden = !!grid.childElementCount
    dirtyLabel.hidden = saved === snapshot()
  }

  function setOverride(item, key, value) {
    const name = key + '[' + item.id + ']'
    let hidden = form.elements.namedItem(name)
    if (!value) return hidden?.remove()
    if (!hidden) {
      hidden = document.createElement('input')
      hidden.type = 'hidden'
      hidden.name = name
      overrides.append(hidden)
    }
    hidden.value = value
  }

  function showMedia() {
    const item = categories.get(mediaSelect.value)
    if (!item) return
    image.value = item.custom
    thumb.src = item.customThumb || item.thumb || text.placeholder
    for (const button of media.querySelectorAll('[data-icon]')) {
      button.setAttribute('aria-pressed', String(button.dataset.icon === currentIcon(item)))
    }
  }

  function updateSource() {
    for (const panel of form.querySelectorAll('[data-source]')) panel.hidden = panel.dataset.source !== source.value
    for (const group of media.querySelectorAll('[data-mode]')) group.hidden = group.dataset.mode !== mode.value
    const items = available()
    media.hidden = !items.length || mode.value === 'category'
    const previous = mediaSelect.value
    mediaSelect.replaceChildren(...items.map(item => new Option(item.path, item.id)))
    if (items.some(item => item.id === previous)) mediaSelect.value = previous
    showMedia()
  }

  // The OpenCart image manager sets the hidden value without dispatching input.
  new MutationObserver(() => {
    const item = categories.get(mediaSelect.value)
    if (!item || item.custom === image.value) return
    item.custom = image.value
    item.customThumb = item.custom ? thumb.getAttribute('src') : ''
    setOverride(item, 'images', item.custom)
    showMedia()
    render()
  }).observe(image, {attributes: true, attributeFilter: ['value']})

  mediaSelect.addEventListener('change', showMedia)
  media.addEventListener('click', event => {
    const button = event.target.closest('[data-icon]')
    const item = categories.get(mediaSelect.value)
    if (!button || !item) return
    item.icon = button.dataset.icon === 'layer-group' ? '' : button.dataset.icon
    setOverride(item, 'icons', item.icon)
    showMedia()
    render()
  })

  function filter() {
    const query = search.value.trim().toLowerCase()
    const used = new Set(selected())
    let first = ''
    for (const item of categories.values()) {
      item.option.hidden = used.has(item.id) || item.active !== '1' || (item.id !== query && !item.path.toLowerCase().includes(query))
      if (!first && !item.option.hidden) first = item.id
    }
    if (picker.selectedOptions[0]?.hidden || query) picker.value = query ? first : ''
    form.querySelector('[data-search-empty]').hidden = !!first
    add.disabled = !picker.value
  }

  function insert(id) {
    const item = categories.get(id)
    if (!item || selected().includes(id)) return
    const row = document.getElementById('wall-row').content.firstElementChild.cloneNode(true)
    row.dataset.id = id
    row.querySelector('input').value = id
    row.querySelector('.wall-item-name').textContent = item.path
    row.classList.toggle('is-disabled', item.active !== '1')
    list.append(row)
  }

  function arrange() {
    for (const row of list.children) {
      row.querySelector('[data-action="up"]').disabled = !row.previousElementSibling
      row.querySelector('[data-action="down"]').disabled = !row.nextElementSibling
    }
    filter()
    updateSource()
    render()
  }

  search.addEventListener('input', filter)
  search.addEventListener('keydown', event => {
    if (event.key !== 'Enter') return
    event.preventDefault()
    add.click()
  })
  picker.addEventListener('change', () => { add.disabled = !picker.value })
  add.addEventListener('click', () => {
    insert(picker.value)
    search.value = picker.value = ''
    clearError(picker)
    arrange()
    search.focus()
  })

  function move(row, target, after) {
    if (!target || target === row) return
    if (after) target.after(row)
    else target.before(row)
    arrange()
    row.querySelector('button:enabled').focus()
  }

  list.addEventListener('click', event => {
    const row = event.target.closest('[data-id]')
    const action = event.target.closest('[data-action]')?.dataset.action
    if (action === 'up') move(row, row.previousElementSibling, false)
    if (action === 'down') move(row, row.nextElementSibling, true)
    if (action === 'remove') {
      row.remove()
      arrange()
      search.focus()
    }
  })

  let dragged
  function clearDrop() {
    list.querySelector('.is-drop')?.classList.remove('is-drop')
  }
  list.addEventListener('dragstart', event => {
    if (!event.target.closest('.wall-grip')) return
    dragged = event.target.closest('[data-id]')
    event.dataTransfer.effectAllowed = 'move'
    event.dataTransfer.setData('text/plain', dragged.dataset.id)
    dragged.classList.add('is-dragging')
  })
  list.addEventListener('dragover', event => {
    const target = event.target.closest('[data-id]')
    if (!dragged || !target || dragged === target) return
    event.preventDefault()
    event.dataTransfer.dropEffect = 'move'
    if (!target.classList.contains('is-drop')) {
      clearDrop()
      target.classList.add('is-drop')
    }
  })
  list.addEventListener('drop', event => {
    const target = event.target.closest('[data-id]')
    if (!dragged || !target) return
    event.preventDefault()
    const source = dragged
    clearDrop()
    source.classList.remove('is-dragging')
    dragged = null
    move(source, target, [...list.children].indexOf(source) < [...list.children].indexOf(target))
  })
  list.addEventListener('dragend', () => {
    clearDrop()
    dragged?.classList.remove('is-dragging')
    dragged = null
  })

  form.addEventListener('input', event => {
    const field = event.target
    if (!field.name) return
    if (field.dataset.title) language.value = field.dataset.title
    if (field.dataset.size) device = field.dataset.size
    if (field === source || field === parent || field === mode) {
      clearError(parent)
      clearError(picker)
      updateSource()
    }
    if (field.classList.contains('is-invalid')) {
      clearError(field)
      const problem = fieldError(field)
      if (problem) markError(field, problem)
    }
    message.hidden = true
    render()
  })
  preview.addEventListener('click', event => {
    const button = event.target.closest('[data-device]')
    if (!button) return
    device = button.dataset.device
    render()
  })
  status.addEventListener('change', () => {
    message.hidden = true
    render()
  })
  language.addEventListener('change', render)

  function clearError(field) {
    field.classList.remove('is-invalid')
    field.removeAttribute('aria-invalid')
    if (field.hasAttribute('aria-describedby')) {
      document.getElementById(field.getAttribute('aria-describedby'))?.remove()
      field.removeAttribute('aria-describedby')
    }
  }

  let errorId = 0
  function markError(field, reason) {
    if (field.classList.contains('is-invalid')) return
    const note = document.createElement('div')
    note.className = 'invalid-feedback d-block'
    note.textContent = reason
    note.id = 'wall-error-' + errorId++
    field.classList.add('is-invalid')
    field.setAttribute('aria-invalid', 'true')
    field.setAttribute('aria-describedby', note.id)
    const anchor = field.closest('.input-group, .wall-breakpoint') || field
    anchor.after(note)
  }

  function fieldError(field) {
    if (field.name === 'name' && (field.value.trim().length < 3 || field.value.trim().length > 64)) return text.errorName
    if (field === parent && source.value === 'children' && (parent.value === '0' || !parent.value || parent.selectedOptions[0]?.disabled)) return text.errorParent
    if (field.matches('[type="number"]') && !field.validity.valid) {
      return text.errorRange + ' (' + field.min + '–' + field.max + ')'
    }
    return field.validationMessage
  }

  function focusError() {
    const first = form.querySelector('.is-invalid')
    if (first) reveal(first)
    else message.focus()
  }

  form.addEventListener('submit', async event => {
    event.preventDefault()
    if (saving) return
    message.hidden = true
    for (const field of form.querySelectorAll('.is-invalid')) clearError(field)
    for (const field of form.querySelectorAll('input[name], select[name]')) {
      if (!field.willValidate) continue
      const problem = fieldError(field)
      if (problem) markError(field, problem)
    }
    if (source.value === 'manual' && !list.childElementCount) markError(picker, text.errorCategories)
    if (form.querySelector('.is-invalid')) {
      focusError()
      return
    }

    const data = new FormData(form)
    if (event.submitter?.name === 'close') data.set('close', '1')
    saving = true
    form.inert = true
    editor.querySelector('.wall-actions').inert = true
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
        notify(Object.values(errors).join(' '), 'danger')
        for (const [key, reason] of Object.entries(errors)) {
          const field = key === 'category_ids' ? picker : form.elements.namedItem(key)
          if (field?.willValidate) markError(field, reason)
        }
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
      editor.querySelector('.wall-actions').inert = false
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

  for (const flag of form.querySelectorAll('[data-ocn-flag]')) {
    if (flag.complete && !flag.naturalWidth) flag.remove()
    else flag.addEventListener('error', () => flag.remove(), { once: true })
  }
  for (const item of categories.values()) {
    setOverride(item, 'icons', item.icon)
    setOverride(item, 'images', item.custom)
  }
  text.selected.split(',').forEach(insert)
  saved = snapshot()
  arrange()
})()
