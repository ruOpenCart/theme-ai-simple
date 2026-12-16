(() => {
  'use strict'

  const editor = document.getElementById('popular-editor')
  if (!editor) return
  const form = editor.querySelector('#form-module')
  const status = editor.querySelector('#input-status')
  const list = form.querySelector('#block-panels')
  const text = form.dataset
  const blocks = () => [...list.children]
  const tabs = [...form.querySelectorAll('[role="tab"]')]
  const message = editor.querySelector('[data-message]')
  const dirtyLabel = editor.querySelector('[data-unsaved]')
  const preview = editor.querySelector('.popular-preview')
  const language = preview.querySelector('[data-preview-language]')
  const grid = preview.querySelector('[data-preview-grid]')
  const pending = new WeakMap()
  let serial = list.childElementCount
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

  function expand(block, open) {
    block.querySelector('.popular-panel').hidden = !open
    block.querySelector('.popular-toggle').setAttribute('aria-expanded', String(open))
  }

  function reveal(field) {
    const section = field.closest('[role="tabpanel"]')
    if (section) showTab(document.getElementById(section.getAttribute('aria-labelledby')))
    const block = field.closest('[data-block]')
    if (block) expand(block, true)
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
    const id = language.value
    const limit = Number(form.elements.child_limit.value)
    const columns = Number(form.elements['columns_' + device].value)
    const title = preview.querySelector('[data-preview-title]')
    title.textContent = form.elements['title[' + id + ']']?.value.trim() || ''
    title.hidden = !title.textContent
    preview.querySelector('[data-preview-size]').textContent = form.elements['columns_' + device].closest('label').querySelector('small').textContent
    preview.querySelector('[data-preview-filter]').hidden = !form.querySelector('#input-hide-empty').checked
    preview.querySelector('[data-preview-disabled]').hidden = status.checked
    preview.dataset.size = device
    grid.style.setProperty('--columns', columns)
    grid.style.setProperty('--image-ratio', (Number(form.elements.width.value) || 300) + ' / ' + (Number(form.elements.height.value) || 200))
    grid.dataset.layout = form.elements.layout.value
    const fragment = document.createDocumentFragment()
    for (const block of blocks()) {
      const category = block.querySelector('.block-category')
      const option = category.selectedOptions[0]
      const name = category.value ? option.textContent.replace(/^-+\s*/, '').trim() : ''
      const enabled = block.querySelector('[data-active]').checked
      const custom = block.querySelector('[data-image]').value
      const thumb = block.querySelector('.popular-image img')
      const image = custom ? thumb.getAttribute('src') : option?.dataset.thumb
      if (!custom && thumb.getAttribute('src') !== (image || text.placeholder)) {
        thumb.setAttribute('src', image || text.placeholder)
      }
      block.querySelector('[data-caption]').textContent = name || text.textNew
      block.classList.toggle('is-disabled', !enabled)
      if (!enabled || !category.value) continue
      const card = document.createElement('div')
      card.className = 'popular-preview-card'
      const media = document.createElement('div')
      media.className = 'popular-preview-media'
      if (grid.dataset.layout !== 'directory' && image && image !== text.placeholder) {
        const img = new Image()
        img.alt = ''
        img.addEventListener('error', () => {
          img.remove()
          previewText(media, 'i', '').className = 'fa-solid fa-layer-group'
        }, { once: true })
        img.src = image
        media.append(img)
      } else {
        previewText(media, 'i', '').className = 'fa-solid fa-layer-group'
      }
      const body = document.createElement('div')
      const directory = grid.dataset.layout === 'directory'
      const accordion = grid.dataset.layout === 'accordion'
      const label = block.querySelector('[data-title="' + id + '"]')?.value.trim() || name
      const heading = previewText(body, 'strong', label)
      if (accordion) heading.prepend(media)
      else if (!directory) card.append(media)
      if (directory || accordion) previewText(heading, 'i', '').className = 'fa-solid fa-arrow-right'
      const selected = [...block.querySelectorAll('.block-subs :checked')]
      if (selected.length) {
        const chips = document.createElement('div')
        for (const input of selected.slice(0, limit || selected.length)) {
          previewText(chips, 'span', input.closest('label').textContent.trim())
        }
        if (accordion) {
          const details = document.createElement('details')
          const summary = previewText(details, 'summary', '')
          summary.setAttribute('aria-label', text.textChildren + ' — ' + label)
          previewText(summary, 'i', '').className = 'fa-solid fa-chevron-down'
          details.append(chips)
          body.append(details)
        } else {
          body.append(chips)
        }
      }
      if (!directory && !accordion) previewText(body, 'small', text.textAll + ' →')
      card.append(body)
      fragment.append(card)
    }
    grid.replaceChildren(fragment)
    preview.querySelector('[data-preview-empty]').hidden = !!grid.childElementCount
    dirtyLabel.hidden = saved === snapshot()
  }

  function reindex() {
    const items = blocks()
    form.querySelector('[data-empty]').hidden = !!items.length
    items.forEach((block, index) => {
      for (const input of block.querySelectorAll('[name]')) {
        input.name = input.name.replace(/^blocks\[[^\]]+\]/, 'blocks[' + index + ']')
      }
      block.querySelector('[data-order]').value = index
      block.querySelector('.popular-number').textContent = index + 1
      block.querySelector('[data-action="up"]').disabled = !index
      block.querySelector('[data-action="down"]').disabled = index === items.length - 1
    })
  }

  function filterCategory(block) {
    const query = block.querySelector('[data-category-search]').value.trim().toLowerCase()
    const select = block.querySelector('.block-category')
    let matches = 0
    for (const option of select.options) {
      if (!option.value) continue
      option.hidden = !option.textContent.toLowerCase().includes(query) && option.value !== query
      if (!option.hidden) matches++
    }
    block.querySelector('[data-no-category]').hidden = !query || matches > 0
  }

  function filterChildren(block) {
    const query = block.querySelector('[data-child-search]').value.trim().toLowerCase()
    const labels = [...block.querySelectorAll('.block-subs label')]
    for (const label of labels) label.hidden = !label.textContent.toLowerCase().includes(query)
    if (labels.length) block.querySelector('[data-child-message]').textContent = labels.every(label => label.hidden) ? text.textNoMatches : ''
  }

  function insertBlock(source) {
    const original = source || document.getElementById('template-block').content.firstElementChild
    const block = original.cloneNode(true)
    for (const note of block.querySelectorAll('.invalid-feedback')) note.remove()
    for (const input of block.querySelectorAll('.is-invalid')) {
      input.classList.remove('is-invalid')
      input.removeAttribute('aria-invalid')
      input.removeAttribute('aria-describedby')
    }
    // Stable IDs keep the OpenCart image picker attached to the correct block after reordering.
    block.dataset.block = serial++
    for (const element of block.querySelectorAll('[id], [for], [aria-controls], [data-oc-thumb]')) {
      for (const key of ['id', 'for', 'aria-controls', 'data-oc-target', 'data-oc-thumb']) {
        if (element.hasAttribute(key)) {
          element.setAttribute(key, element.getAttribute(key).replace(/-(?:\d+|__IDX__)$/, '-' + block.dataset.block))
        }
      }
    }
    if (source) block.querySelector('.block-category').value = source.querySelector('.block-category').value
    for (const input of block.querySelectorAll('[type="search"]')) input.value = ''
    filterCategory(block)
    filterChildren(block)
    if (source) source.after(block)
    else list.append(block)
    expand(block, true)
    reindex()
    render()
    block.querySelector('[data-category-search]').focus()
  }

  async function loadChildren(block) {
    pending.get(block)?.abort()
    const controller = new AbortController()
    pending.set(block, controller)
    const category = block.querySelector('.block-category')
    const children = block.querySelector('.block-subs')
    const note = block.querySelector('[data-child-message]')
    const tools = block.querySelector('.popular-child-tools')
    const retry = block.querySelector('[data-action="retry"]')
    const copy = block.querySelector('[data-action="copy"]')
    block.querySelector('[data-child-search]').value = ''
    children.replaceChildren()
    tools.hidden = retry.hidden = true
    copy.disabled = true
    note.textContent = text.textLoading
    render()
    try {
      if (!category.value) {
        note.textContent = text.textPickFirst
        return
      }
      const url = new URL(text.subcategoriesUrl, document.baseURI)
      url.searchParams.set('category_id', category.value)
      const response = await fetch(url, {signal: controller.signal, cache: 'no-store'})
      if (!response.ok) throw new Error()
      const data = await response.json()
      if (controller.signal.aborted) return
      if (!Array.isArray(data)) throw new Error()
      const prefix = category.name.slice(0, category.name.indexOf(']') + 1)
      for (const child of data) {
        const label = document.createElement('label')
        const input = document.createElement('input')
        input.type = 'checkbox'
        input.name = prefix + '[subcategories][]'
        input.className = 'form-check-input'
        input.value = child.category_id
        label.append(input)
        // OpenCart stores category titles with HTML entities.
        const name = new DOMParser().parseFromString(child.name || String(child.category_id), 'text/html').body.textContent
        previewText(label, 'span', name)
        children.append(label)
      }
      tools.hidden = !data.length
      note.textContent = data.length ? '' : text.textNoSub
    } catch {
      if (controller.signal.aborted) return
      note.textContent = text.errorLoad
      retry.hidden = false
    } finally {
      if (!controller.signal.aborted) {
        pending.delete(block)
        if (category.classList.contains('is-invalid')) {
          clearError(category)
          const problem = fieldError(category)
          if (problem) markError(category, problem)
        }
        copy.disabled = !retry.hidden
        render()
      }
    }
  }

  function move(block, target, after) {
    if (!target || target === block) return
    if (after) target.after(block)
    else target.before(block)
    reindex()
    render()
    block.querySelector('.popular-toggle').focus()
  }

  form.querySelector('#button-add-block').addEventListener('click', () => insertBlock())
  list.addEventListener('click', event => {
    const action = event.target.closest('[data-action]')?.dataset.action
    if (!action) return
    const block = event.target.closest('[data-block]')
    if (action === 'toggle') expand(block, block.querySelector('.popular-panel').hidden)
    if (action === 'copy') insertBlock(block)
    if (action === 'up') move(block, block.previousElementSibling, false)
    if (action === 'down') move(block, block.nextElementSibling, true)
    if (action === 'remove' && (!block.querySelector('.block-category').value || confirm(text.textDelete))) {
      const next = block.nextElementSibling || block.previousElementSibling
      pending.get(block)?.abort()
      block.remove()
      reindex()
      render()
      const focus = next?.querySelector('.popular-toggle') || form.querySelector('#button-add-block')
      focus.focus()
    }
    if (action === 'all' || action === 'none') {
      for (const input of block.querySelectorAll('.block-subs input')) input.checked = action === 'all'
      render()
    }
    if (action === 'retry') loadChildren(block)
  })

  let dragged
  function clearDrop() {
    list.querySelector('.is-drop')?.classList.remove('is-drop')
  }
  list.addEventListener('dragstart', event => {
    if (!event.target.closest('.popular-grip')) return
    dragged = event.target.closest('[data-block]')
    event.dataTransfer.effectAllowed = 'move'
    event.dataTransfer.setData('text/plain', dragged.dataset.block)
    dragged.classList.add('is-dragging')
  })
  list.addEventListener('dragover', event => {
    const target = event.target.closest('[data-block]')
    if (!dragged || !target || dragged === target) return
    event.preventDefault()
    event.dataTransfer.dropEffect = 'move'
    if (!target.classList.contains('is-drop')) {
      clearDrop()
      target.classList.add('is-drop')
    }
  })
  list.addEventListener('drop', event => {
    const target = event.target.closest('[data-block]')
    if (!dragged || !target) return
    event.preventDefault()
    const source = dragged
    clearDrop()
    source.classList.remove('is-dragging')
    dragged = null
    move(source, target, blocks().indexOf(source) < blocks().indexOf(target))
  })
  list.addEventListener('dragend', () => {
    clearDrop()
    dragged?.classList.remove('is-dragging')
    dragged = null
  })

  form.addEventListener('input', event => {
    const input = event.target
    const block = input.closest('[data-block]')
    if (input.matches('[data-category-search]')) return filterCategory(block)
    if (input.matches('[data-child-search]')) return filterChildren(block)
    if (input.dataset.title) language.value = input.dataset.title
    if (input.dataset.size) device = input.dataset.size
    if (!input.matches('.block-category')) render()
  })
  form.addEventListener('keydown', event => {
    const input = event.target
    if (event.key !== 'Enter' || !input.matches('[type="search"]')) return
    event.preventDefault()
    if (!input.matches('[data-category-search]')) return
    const select = input.closest('[data-block]').querySelector('.block-category')
    const first = [...select.options].find(option => option.value && !option.hidden)
    if (first && input.value.trim() && select.value !== first.value) {
      select.value = first.value
      select.dispatchEvent(new Event('change', { bubbles: true }))
    }
  })
  form.addEventListener('change', event => {
    if (!event.target.matches('.block-category')) return
    const block = event.target.closest('[data-block]')
    block.querySelector('[data-category-search]').value = ''
    filterCategory(block)
    loadChildren(block)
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

  // The standard admin image picker sets the hidden value and thumbnail without an input event.
  new MutationObserver(records => {
    if (records.some(record => record.target.matches('.popular-image img, [data-image]'))) render()
  }).observe(list, { subtree: true, attributes: true, attributeFilter: ['src', 'value'] })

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
    note.id = 'popular-error-' + errorId++
    field.classList.add('is-invalid')
    field.setAttribute('aria-invalid', 'true')
    field.setAttribute('aria-describedby', note.id)
    const anchor = field.closest('.input-group, .popular-breakpoint') || field
    anchor.after(note)
    const block = field.closest('[data-block]')
    if (block) expand(block, true)
  }

  function fieldError(field) {
    if (field.name === 'name' && (field.value.trim().length < 3 || field.value.trim().length > 64)) return text.errorName
    if (field.matches('.block-category')) {
      const block = field.closest('[data-block]')
      if (!field.value) return text.textPickFirst
      if (pending.has(block)) return text.textLoading
      if (!block.querySelector('[data-action="retry"]').hidden) return text.errorLoad
    }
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

  form.addEventListener('input', event => {
    const field = event.target
    if (field.classList.contains('is-invalid')) {
      clearError(field)
      const problem = fieldError(field)
      if (problem) markError(field, problem)
      if (!form.querySelector('.is-invalid')) message.hidden = true
    }
  })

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
    if (form.querySelector('.is-invalid')) {
      focusError()
      return
    }
    if (!list.childElementCount) {
      reveal(form.querySelector('#button-add-block'))
      notify(text.errorBlocks, 'danger')
      return
    }

    const data = new FormData(form)
    if (event.submitter?.name === 'close') data.set('close', '1')
    saving = true
    form.inert = true
    editor.querySelector('.popular-actions').inert = true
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
          const field = form.elements.namedItem(key) || (
            key === 'title' ? form.querySelector('[data-title]') :
            key === 'category' ? form.querySelector('.block-category') : null)
          if (field?.willValidate) markError(field, reason)
        }
        if (errors.blocks && !form.querySelector('.is-invalid')) reveal(form.querySelector('#button-add-block'))
        else focusError()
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
      editor.querySelector('.popular-actions').inert = false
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
  reindex()
  if (list.firstElementChild) expand(list.firstElementChild, true)
  saved = snapshot()
  render()
})()
