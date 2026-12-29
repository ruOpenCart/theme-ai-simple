(() => {
  'use strict'
  const root = document.querySelector('[data-product-tabs]')
  if (!root) return
  const field = root.querySelector('[name="theme_ai_simple_tabs"]')
  const list = root.querySelector('[data-extra-list]')
  const add = root.querySelector('[data-add-product-tab]')
  const text = root.dataset
  const names = JSON.parse(text.names)
  const originalTranslations = new WeakMap()
  const requests = new WeakMap()
  const clone = id => root.querySelector(id).content.firstElementChild.cloneNode(true)
  const find = (node, key) => node.querySelector('[data-' + key + ']')
  const selected = tab => [...find(tab,'tab-targets').children].map(button => Number(button.dataset.id))

  function read(tab) {
    // Keep translations for languages no longer available in this editor.
    const description = {...originalTranslations.get(tab)}
    for (const lang of tab.querySelectorAll('[data-tab-language]')) {
      const documents = [...find(lang,'tab-documents').children].map(row => ({
        label: find(row,'document-label').value,
        url: find(row,'document-url').value,
        file: row.dataset.file
      }))
      description[lang.dataset.tabLanguage] = {
        title: find(lang,'tab-title').value,
        text: find(lang,'tab-text').value,
        documents
      }
    }
    return {
      id: tab.dataset.id,
      status: Number(find(tab,'tab-status').checked),
      shortcut: Number(find(tab,'tab-shortcut').checked),
      size_chart: Number(find(tab,'tab-chart').checked),
      sort_order: find(tab,'tab-sort').valueAsNumber,
      scope: find(tab,'tab-scope').value,
      ids: selected(tab), description
    }
  }

  const serialize = () => JSON.stringify([...list.children].map(read))
  function sync(tab) {
    if (tab) caption(tab)
    root.querySelector('#error-product-tabs').hidden = true
    field.value = serialize()
    field.disabled = field.value === initial
    field.dispatchEvent(new Event('change', {bubbles:true}))
  }

  function caption(tab) {
    const title = tab.querySelector(`[data-tab-language="${text.language}"] [data-tab-title]`)?.value.trim()
      || [...tab.querySelectorAll('[data-tab-title]')].map(input => input.value.trim()).find(Boolean)
    const scope = find(tab,'tab-scope')
    find(tab,'tab-caption').textContent = title || text.untitled
    find(tab,'tab-note').textContent = ' · ' + scope.selectedOptions[0].textContent + ' · ' + find(tab,'tab-sort').value
    find(tab,'tab-picker').hidden = scope.value === 'all'
  }

  async function request(url, options) {
    let response, data
    try {
      response = await fetch(url, options)
      data = await response.json()
    } catch {
      throw new Error(text.failed)
    }
    if (typeof data.error === 'string') throw new Error(data.error)
    if (!response.ok) throw new Error(text.failed)
    return data
  }

  function update(tab, search = false) {
    const output = find(tab, search ? 'tab-results' : 'tab-matches')
    requests.get(output)?.abort()
    output.replaceChildren()
    const scope = find(tab,'tab-scope').value
    const ids = selected(tab)
    const q = find(tab,'tab-search').value.trim()
    if (search && !q) return
    if (!search && scope !== 'all' && !ids.length) {
      output.textContent = text.count + ' · 0'
      return
    }
    const controller = new AbortController()
    requests.set(output, controller)
    output.textContent = text.loading
    const timer = setTimeout(async () => {
      if (!tab.isConnected) return
      const url = new URL(search ? text.search : text.matches, document.baseURI)
      const options = {signal:controller.signal}
      if (search) {
        url.searchParams.set('scope', scope)
        url.searchParams.set('q', q)
      } else {
        options.method = 'POST'
        options.body = new URLSearchParams({scope})
        for (const id of ids) options.body.append('ids[]', id)
      }
      try {
        const data = await request(url, options)
        if (controller.signal.aborted) return
        output.replaceChildren()
        if (!search) {
          output.textContent = [text.count + ' · ' + data.total, ...data.items.map(item => item.name)].join(' · ')
          return
        }
        for (const item of data.items) {
          if (ids.includes(Number(item.id))) continue
          const button = target(item.id, item.name, true)
          output.append(button)
        }
        if (!output.childElementCount) output.textContent = text.empty
      } catch (error) {
        if (!controller.signal.aborted) output.textContent = error.message || text.failed
      }
    }, search ? 250 : 100)
    controller.signal.addEventListener('abort', () => clearTimeout(timer))
  }

  function target(id, name, result = false) {
    const button = document.createElement('button')
    button.type = 'button'
    button.className = result ? 'list-group-item list-group-item-action' : 'btn btn-light'
    button.dataset.id = id
    button.dataset.name = name || ''
    button.textContent = (name ? name + ' · ' : '') + '#' + id + (result ? '' : ' ×')
    return button
  }

  function setFile(row, key, name) {
    row.dataset.file = key
    const url = find(row,'document-url')
    url.disabled = !!key
    if (key) url.value = ''
    find(row,'clear-file').hidden = !key
    find(row,'document-message').textContent = key ? name || text.file : ''
  }

  function documentRow(lang, item = {}) {
    const row = clone('#ai-extra-document')
    find(row,'document-label').value = item.label || ''
    find(row,'document-url').value = item.url || ''
    setFile(row, item.file || '')
    find(lang,'tab-documents').append(row)
    return row
  }

  async function upload(input) {
    const file = input.files[0]
    if (!file) return
    const row = input.closest('[data-document]')
    const message = find(row,'document-message')
    const body = new FormData()
    body.append('file',file)
    row.inert = true
    row.setAttribute('aria-busy','true')
    message.textContent = text.uploading
    try {
      const data = await request(text.upload,{method:'POST', body})
      if (!data.file) throw new Error(text.invalid)
      if (!row.isConnected) return
      setFile(row,data.file,data.name)
      const label = find(row,'document-label')
      if (!label.value) label.value = data.name.slice(0,120)
      sync()
    } catch (error) {
      message.textContent = (row.dataset.file ? text.file + ' · ' : '') + (error.message || text.failed)
    } finally {
      input.value = ''
      row.inert = false
      row.removeAttribute('aria-busy')
      const alert = root.querySelector('#error-product-tabs')
      if (alert.textContent === text.uploading && !list.querySelector('[aria-busy="true"]')) alert.hidden = true
    }
  }

  function preview(tab) {
    for (const lang of tab.querySelectorAll('[data-tab-language]')) {
      const host = find(lang,'tab-preview')
      host.replaceChildren()
      if (!find(tab,'tab-chart').checked) continue
      const lines = find(lang,'tab-text').value.trim().split(/\r?\n/).filter(Boolean)
      if (!lines.length) continue
      const delimiter = lines[0].includes('\t') ? '\t' : '|'
      const rows = lines.map(line => line.split(delimiter).map(cell => cell.trim()))
      const width = rows[0].length
      if (width < 2 || width > 16 || rows.length < 2 || rows[0].includes('') ||
          rows.some(row => !row[0] || row.length !== width)) {
        host.textContent = host.dataset.tabPreview
        return
      }
      const table = document.createElement('table')
      table.className = 'table table-sm table-bordered table-striped'
      for (const [y, cells] of rows.entries()) {
        const tr = table.insertRow()
        for (const [x, value] of cells.entries()) {
          const el = document.createElement(y && x ? 'td' : 'th')
          if (!y || !x) el.scope = y ? 'row' : 'col'
          el.textContent = value
          tr.append(el)
        }
      }
      host.append(table)
    }
  }

  function append(item) {
    const tab = clone('#ai-extra-tab')
    tab.dataset.id = item.id
    originalTranslations.set(tab,item.description)
    find(tab,'tab-status').checked = Number(item.status) === 1
    find(tab,'tab-shortcut').checked = Number(item.shortcut) === 1
    find(tab,'tab-chart').checked = Number(item.size_chart) === 1
    find(tab,'tab-sort').value = item.sort_order
    find(tab,'tab-scope').value = item.scope
    for (const id of item.ids || []) find(tab,'tab-targets').append(target(id,names[item.scope]?.[id]))
    for (const lang of tab.querySelectorAll('[data-tab-language]')) {
      const copy = item.description?.[lang.dataset.tabLanguage] || {}
      find(lang,'tab-title').value = copy.title || ''
      find(lang,'tab-text').value = copy.text || ''
      for (const doc of copy.documents || []) documentRow(lang,doc)
    }
    caption(tab)
    preview(tab)
    tab.addEventListener('toggle', () => { if (tab.open) update(tab) })
    list.append(tab)
    return tab
  }

  add.addEventListener('click', () => {
    const id = 'extra' + [...crypto.getRandomValues(new Uint8Array(9))].map(n => n.toString(16).padStart(2,'0')).join('')
    const tab = append({id,status:1,scope:'all',sort_order:Math.min(999,40 + list.childElementCount * 10)})
    tab.open = true
    sync(tab)
    find(tab,'tab-title')?.focus()
  })
  list.addEventListener('click', event => {
    const button = event.target.closest('button')
    if (!button) return
    const tab = button.closest('[data-extra-tab]')
    if (button.matches('[data-remove-tab]')) {
      if (!confirm(text.confirm)) return
      tab.remove()
      add.focus()
    } else if (button.matches('[data-add-document]')) {
      find(documentRow(button.closest('[data-tab-language]')),'document-label').focus()
    } else if (button.matches('[data-remove-document]')) {
      const lang = button.closest('[data-tab-language]')
      button.closest('[data-document]').remove()
      find(lang,'add-document').focus()
    } else if (button.matches('[data-clear-file]')) {
      setFile(button.closest('[data-document]'),'')
    } else if (button.dataset.id) {
      if (button.closest('[data-tab-results]')) find(tab,'tab-targets').append(target(button.dataset.id,button.dataset.name))
      else button.remove()
      const input = find(tab,'tab-search')
      input.value = ''
      input.focus()
      update(tab,true)
      update(tab)
    }
    sync(tab)
  })
  list.addEventListener('keydown', event => {
    if (!event.target.matches('[data-tab-search]') || !['Enter','ArrowDown'].includes(event.key)) return
    event.preventDefault()
    event.target.closest('[data-tab-picker]').querySelector('[data-tab-results] button')?.focus()
  })
  list.addEventListener('input', ({target}) => {
    const tab = target.closest('[data-extra-tab]')
    if (target.matches('[data-tab-chart], [data-tab-text]')) preview(tab)
    if (target.matches('[data-tab-search]')) return update(tab,true)
    if (target.matches('[data-document-file]')) return upload(target)
    if (target.matches('[data-tab-scope]')) {
      find(tab,'tab-targets').replaceChildren()
      find(tab,'tab-search').value = ''
      update(tab,true)
      update(tab)
    }
    sync(tab)
  })
  field.form.addEventListener('submit', event => {
    if (!list.querySelector('[aria-busy="true"]')) return
    event.preventDefault()
    event.stopImmediatePropagation()
    document.getElementById('ai-tab-product').click()
    const alert = root.querySelector('#error-product-tabs')
    alert.textContent = text.uploading
    alert.hidden = false
    alert.focus()
  })
  JSON.parse(field.value).forEach(append)
  let initial = serialize()
  field.form.querySelector('[data-settings-history]').addEventListener('ocn:settings-saved', () => {
    if (!field.disabled) initial = null
  })
  add.disabled = false
})()
