(() => {
  'use strict'

  const container = document.getElementById('menu_builder-editor')
  if (!container) return
  const form = container.querySelector('#form-menu_builder')
  const status = container.querySelector('#input-status')
  const text = form.dataset
  const tabs = [...form.querySelectorAll('[role="tab"]')]
  const message = container.querySelector('[data-message]')
  const dirtyLabel = container.querySelector('[data-unsaved]')
  const preview = container.querySelector('.menu_builder-preview')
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

  const editor = document.querySelector('[data-menu-builder-editor], [data-tree-editor]')
  const language = preview.querySelector('[data-preview-language]')
  function mountHeader() {
    const source = form.elements.namedItem('module_menu_builder_header_id')
    function headerSource() {
      editor.hidden = source.value !== '0'
    }
    source.addEventListener('change', () => { headerSource(); changed() })
    form.elements.namedItem('module_menu_builder_catalog_id').addEventListener('change', changed)
    headerSource()
    const field = editor.querySelector('[name="module_menu_builder_sections"]')
    const sections = editor.querySelector('[data-sections]')
    const add = editor.querySelector('[data-new-section]')
    const names = JSON.parse(editor.dataset.names)
    const thumbs = JSON.parse(editor.dataset.thumbs)
    const template = key => editor.querySelector('[data-' + key + '-template]').content.firstElementChild.cloneNode(true)
    const rows = (el, key) => [...el.querySelector('[data-' + key + ']').children]
    const translations = (el, key) => Object.fromEntries([...el.querySelectorAll('[data-' + key + ']')].map(input => [input.dataset[key], input.value]))
    let serial = 0

    function serialize() {
      return JSON.stringify([...sections.children].map(section => ({
        status: Number(section.querySelector('[data-enabled]').checked),
        category_id: Number(section.querySelector('[data-root]').value),
        groups: rows(section, 'groups').map(group => ({
          title: translations(group, 'heading'),
          image: group.querySelector('[data-image]').value,
          categories: rows(group, 'categories').map(row => Number(row.dataset.id)),
          links: rows(group, 'links').map(link => ({
            name: translations(link, 'name'), href: link.querySelector('[data-address]').value
          }))
        }))
      })))
    }

    function limits() {
      add.disabled = sections.children.length >= 24
      for (const section of sections.children) {
        const groups = rows(section, 'groups')
        section.querySelector('[data-new-group]').disabled = groups.length >= 8
        groups.forEach((group, i) => {
          group.querySelector('[data-number]').textContent = i + 1
          group.querySelector('[data-new-link]').disabled = rows(group, 'links').length >= 10
          group.querySelector('[data-search]').disabled = rows(group, 'categories').length >= 20
        })
      }
    }

    function sync() {
      editor.querySelector('#error-menu-builder').hidden = true
      field.value = serialize()
      field.disabled = field.value === initial
      field.dispatchEvent(new Event('change', {bubbles:true}))
    }

    function category(group, id, name) {
      const row = template('category')
      row.dataset.id = id
      row.dataset.title = name || '#' + id
      row.querySelector('[data-label]').textContent = (name || editor.dataset.empty) + ' · #' + id
      group.querySelector('[data-categories]').append(row)
    }

    function search(group) {
      const input = group.querySelector('[data-search]')
      const results = group.querySelector('[data-results]')
      let controller, timer
      function clear() {
        controller?.abort()
        clearTimeout(timer)
        results.replaceChildren()
      }
      input.addEventListener('keydown', event => {
        if (event.key === 'Escape') clear()
        if (['Enter','ArrowDown'].includes(event.key)) {
          event.preventDefault()
          results.querySelector('button')?.focus()
        }
      })
      input.addEventListener('input', () => {
        clear()
        const q = input.value.trim()
        if (!q) return
        timer = setTimeout(async () => {
          if (!input.isConnected) return
          controller = new AbortController()
          const { signal } = controller
          try {
            const url = new URL(editor.dataset.url, document.baseURI)
            url.searchParams.set('scope', 'category')
            url.searchParams.set('q', q)
            const response = await fetch(url, { signal })
            const { items } = await response.json()
            if (signal.aborted) return
            const selected = new Set(rows(group, 'categories').map(row => row.dataset.id))
            for (const item of items) {
              if (selected.has(String(item.id))) continue
              const button = document.createElement('button')
              button.type = 'button'
              button.className = 'list-group-item list-group-item-action'
              button.textContent = item.name + ' · #' + item.id
              button.onclick = () => {
                category(group, item.id, item.name)
                input.value = ''
                clear()
                limits()
                sync()
                input.focus()
              }
              results.append(button)
            }
            if (!results.childElementCount) results.textContent = editor.dataset.empty
          } catch {
            if (!signal.aborted) results.textContent = editor.dataset.error
          }
        }, 220)
      })
    }

    function addLink(group, data = {}) {
      const link = template('link')
      for (const input of link.querySelectorAll('[data-name]')) input.value = data.name?.[input.dataset.name] || ''
      link.querySelector('[data-address]').value = data.href || ''
      group.querySelector('[data-links]').append(link)
      return link
    }

    function addGroup(section, data = {}) {
      const group = template('group')
      for (const input of group.querySelectorAll('[data-heading]')) input.value = data.title?.[input.dataset.heading] || ''
      const file = group.querySelector('[data-image]')
      const thumb = group.querySelector('[data-thumb]')
      const picker = group.querySelector('[data-oc-toggle="image"]')
      const clear = group.querySelector('[data-clear-image]')
      file.id = 'input-menu-builder-image-' + ++serial
      thumb.id = 'thumb-menu-builder-image-' + serial
      picker.dataset.ocTarget = '#' + file.id
      picker.dataset.ocThumb = '#' + thumb.id
      file.value = data.image || ''
      thumb.src = thumbs[file.value] || thumb.dataset.ocPlaceholder
      function preview() {
        clear.disabled = !file.value
        group.querySelector('[data-filename]').textContent = file.value.split('/').pop()
      }
      preview()
      const observer = new MutationObserver(() => { preview(); sync() })
      observer.observe(thumb, {attributes:true, attributeFilter:['src']})
      observer.observe(file, {attributes:true, attributeFilter:['value']})
      clear.onclick = () => { file.value = ''; thumb.src = thumb.dataset.ocPlaceholder; picker.focus() }
      for (const id of data.categories || []) category(group, id, names[id])
      for (const link of data.links || []) addLink(group, link)
      search(group)
      section.querySelector('[data-groups]').append(group)
      return group
    }

    function addSection(data = {status:1,groups:[{}]}) {
      const section = template('section')
      const root = section.querySelector('[data-root]')
      root.value = data.category_id || ''
      section.querySelector('[data-enabled]').checked = Number(data.status) === 1
      for (const group of data.groups) addGroup(section, group)
      sections.append(section)
      return root
    }

    editor.addEventListener('click', event => {
      const button = event.target.closest('button')
      if (!button) return
      const section = button.closest('[data-section]')
      const group = button.closest('[data-group]')
      const row = button.closest('[data-row]')
      let focus
      if (button === add) focus = addSection()
      else if (button.matches('[data-new-group]')) focus = addGroup(section).querySelector('[data-heading]')
      else if (button.matches('[data-new-link]')) focus = addLink(group).querySelector('input')
      else if (button.matches('[data-remove-section]')) {
        section.remove()
        focus = add
      } else if (button.matches('[data-remove]')) {
        focus = row === group ? section.querySelector('[data-new-group]') : group.querySelector(row.dataset.id ? '[data-search]' : '[data-new-link]')
        row.remove()
      } else if (button.matches('[data-move]')) {
        if (button.dataset.move === '-1') row.previousElementSibling?.before(row)
        else row.nextElementSibling?.after(row)
        focus = button
      } else return
      limits()
      sync()
      focus?.focus()
    })
    editor.addEventListener('input', event => {
      const target = event.target
      if (target.dataset.name || target.dataset.heading) language.value = target.dataset.name || target.dataset.heading
      if (!target.matches('[data-search]')) sync()
    })
    JSON.parse(field.value).forEach(addSection)
    let initial = serialize()
    limits()

    const nav = preview.querySelector('[data-preview-sections]')
    const grid = preview.querySelector('[data-preview-groups]')
    let current = sections.firstElementChild

    function append(parent, tag, label) {
      const node = document.createElement(tag)
      node.textContent = label
      parent.append(node)
      return node
    }
    function render() {
      if (editor.hidden) {
        preview.querySelector('[data-preview-screen]').hidden = true
        preview.querySelector('[data-preview-empty]').hidden = false
        preview.querySelector('[data-preview-empty]').textContent = source.selectedOptions[0].textContent + ' — ' + source.nextElementSibling.textContent
        preview.querySelector('[data-preview-off]').hidden = true
        return
      }
      preview.querySelector('[data-preview-empty]').textContent = emptyText
      if (!sections.contains(current)) current = sections.firstElementChild
      nav.replaceChildren()
      grid.replaceChildren()
      preview.querySelector('[data-preview-disabled]').hidden = status.checked
      preview.querySelector('[data-preview-empty]').hidden = !!current?.querySelector('[data-root]').value
      preview.querySelector('[data-preview-off]').hidden = !current || current.querySelector('[data-enabled]').checked
      preview.querySelector('[data-preview-screen]').hidden = !current
      for (const section of sections.children) {
        const select = section.querySelector('[data-root]')
        const tab = append(nav, 'button', select.value ? select.selectedOptions[0].textContent : nav.dataset.untitled)
        tab.type = 'button'
        tab.setAttribute('aria-pressed', String(section === current))
        tab.addEventListener('click', () => {
          current = section
          render()
          nav.querySelector('[aria-pressed="true"]').focus({preventScroll:true})
        })
      }
      if (!current) return
      for (const group of rows(current,'groups')) {
        const card = append(grid,'div','')
        if (group.querySelector('[data-image]').value) {
          const image = group.querySelector('[data-thumb]').cloneNode()
          image.removeAttribute('id')
          image.removeAttribute('class')
          card.append(image)
        }
        const title = translations(group,'heading')[language.value]?.trim()
        if (title) append(card,'strong',title)
        for (const category of rows(group,'categories')) append(card,'span',category.dataset.title)
        for (const link of rows(group,'links')) {
          const label = translations(link,'name')[language.value]?.trim()
          if (label) append(card,'b',label + ' →')
        }
      }
    }

    const emptyText = preview.querySelector('[data-preview-empty]').textContent
    editor.addEventListener('focusin', event => {
      const section = event.target.closest('[data-section]')
      if (section && current !== section) {
        current = section
        render()
      }
    })
    field.addEventListener('change', changed)
    return { render, sync, committed() { initial = serialize(); field.disabled = true } }
  }
  const instance = editor.hasAttribute('data-tree-editor') ? window.ocnMenuTree(form, preview, changed) : mountHeader()
  function changed() {
    if (!saving) message.hidden = true
    dirtyLabel.hidden = saved === snapshot()
    instance.render()
  }
  language.addEventListener('change', instance.render)
  status.addEventListener('change', changed)
  form.addEventListener('submit', async event => {
    event.preventDefault()
    if (saving) return
    if (instance.sync() === false) return
    const body = new FormData(form)
    const close = event.submitter?.name === 'close'
    if (close) body.set('close','1')
    saving = true
    form.inert = true
    container.querySelector('.menu_builder-actions').inert = true
    notify(text.saving,'info')
    let focus = message
    try {
      const response = await fetch(form.action, {
        method:'POST', body, headers:{'X-Requested-With':'XMLHttpRequest'}
      })
      if (!response.ok) throw new Error()
      const data = await response.json()
      if (data.error?.menu_builder) {
        showTab(tabs[0])
        message.hidden = true
        focus = editor.querySelector('#error-menu-builder')
        focus.hidden = false
        focus.textContent = data.error.menu_builder
        return
      }
      if (data.error || !data.success) {
        notify(data.error?.warning || (typeof data.error === 'string' && data.error) || text.errorSave,'danger')
        return
      }
      if (close || (data.module_id && !historyPanel.dataset.id)) {
        leaving = true
        location.assign(data.redirect || container.querySelector('[data-cancel]').href)
        return
      }
      instance.committed()
      saved = snapshot()
      dirtyLabel.hidden = true
      historyPanel.dispatchEvent(new Event('ocn:settings-saved'))
      notify(data.success,'success')
    } catch {
      notify(text.errorSave,'danger')
    } finally {
      form.inert = false
      container.querySelector('.menu_builder-actions').inert = false
      saving = false
      focus.focus({preventScroll:true})
      focus.scrollIntoView({block:'nearest'})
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
  instance.render()
})()
