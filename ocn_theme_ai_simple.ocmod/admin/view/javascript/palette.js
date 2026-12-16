(() => {
  const palette = document.getElementById('theme-palette')
  if (!palette) return

  // OpenCart restores the last clicked href on DOM ready, even on direct visits.
  const settingsLink = document.querySelector('#menu-ocn a[href*="route=extension/ocn_theme_ai_simple/theme/ai_simple"]')
  if (settingsLink) {
    try {
      sessionStorage.setItem('menu', settingsLink.getAttribute('href'))
    } catch { /* Storage may be unavailable in private browsing. */ }
  }

  const editor = document.getElementById('ai-editor')
  const form = document.getElementById('form-theme')
  const status = document.getElementById('input-status')
  const primary = document.getElementById('input-default')
  const tabs = [...editor.querySelectorAll('[role="tab"]')]
  function activate(tab) {
    for (const button of tabs) {
      const active = button === tab
      button.tabIndex = active ? 0 : -1
      button.setAttribute('aria-selected', String(active))
      document.getElementById(button.getAttribute('aria-controls')).hidden = !active
    }
  }
  tabs.forEach(tab => {
    tab.addEventListener('click', () => activate(tab))
    tab.addEventListener('keydown', event => {
      const visible = tabs.filter(button => !button.hidden)
      const index = visible.indexOf(event.currentTarget)
      const next = { ArrowLeft: index - 1, ArrowRight: index + 1, Home: 0, End: visible.length - 1 }[event.key]
      if (next === undefined) return
      event.preventDefault()
      const target = visible[(next + visible.length) % visible.length]
      activate(target)
      target.focus()
    })
  })

  primary.addEventListener('change', () => {
    if (primary.checked) status.checked = true
  })
  status.addEventListener('change', () => {
    if (!status.checked) primary.checked = false
    changed()
  })

  const colors = {}
  const custom = palette.querySelector('[data-accent][value="custom"]')
  const permission = document.getElementById('input-user-palette')
  const allowed = document.getElementById('palette-allowed')
  const customSwatches = document.querySelectorAll('#form-theme [data-custom-swatch]')

  function showChoices() {
    allowed.hidden = !permission.checked
  }
  permission.addEventListener('change', showChoices)
  showChoices()

  const stylePermission = document.getElementById('input-user-style')
  const allowedStyles = document.getElementById('style-allowed')
  function showStyles() {
    allowedStyles.hidden = !stylePermission.checked
  }
  stylePermission.addEventListener('change', showStyles)
  showStyles()

  const styleTab = document.getElementById('theme-style')
  const sample = editor.querySelector('.ai-preview')
  const systemDark = matchMedia('(prefers-color-scheme: dark)')
  function previewStyle() {
    const selected = styleTab.querySelector('[data-style]:checked')
    if (!selected) return
    const preset = JSON.parse(selected.dataset.style)
    sample.dataset.preset = selected.value
    for (const select of styleTab.querySelectorAll('[data-style-value]')) {
      const key = select.dataset.styleValue
      if (key !== 'mode') {
        sample.dataset[key] = select.value === 'auto' ? preset[key] : select.value
      }
    }
  }
  styleTab.addEventListener('change', event => {
    previewStyle()
    if (event.target.dataset.styleValue === 'mode') {
      const mode = event.target.value === 'auto' ? (systemDark.matches ? 'dark' : 'light') : event.target.value
      sample.querySelector('[data-preview-mode="' + mode + '"]').click()
      preview()
    }
  })
  styleTab.querySelector('[data-style-reset]').addEventListener('click', () => {
    for (const select of styleTab.querySelectorAll('details select')) select.value = 'auto'
    previewStyle()
    changed()
  })

  previewStyle()

  function luminance(hex) {
    const [r, g, b] = hex.slice(1).match(/../g).map(pair => {
      const channel = parseInt(pair, 16) / 255
      return channel <= 0.04045 ? channel / 12.92 : ((channel + 0.055) / 1.055) ** 2.4
    })
    return 0.2126 * r + 0.7152 * g + 0.0722 * b
  }

  const loadingColors = ['color', 'spinner_color'].map(key => {
    const input = document.getElementById('input-loading-' + key)
    const picker = document.getElementById('loading-picker-' + key)
    picker.addEventListener('input', () => {
      input.value = picker.value
      input.dispatchEvent(new Event('input', { bubbles: true }))
    })
    input.addEventListener('input', syncLoadingPicker)
    document.getElementById('loading-auto-' + key).addEventListener('click', () => {
      input.value = ''
      input.dispatchEvent(new Event('input', { bubbles: true }))
    })
    return { input, picker, key }
  })
  function syncLoadingPicker() {
    let color = styleTab.style.getPropertyValue('--sample-accent')
    for (const { input, picker, key } of loadingColors) {
      if (input.validity.valid) picker.value = input.value || color
      color = picker.value
      editor.style.setProperty('--loading-' + key, color)
    }
  }
  function preview() {
    const selected = palette.querySelector('[data-accent]:checked')
    const accent = selected.value === 'custom' ? colors.accent : selected.dataset.accent
    styleTab.style.setProperty('--sample-accent', accent)
    syncLoadingPicker()
    for (const swatch of customSwatches) swatch.style.backgroundColor = colors.accent

    for (const page of editor.querySelectorAll('[data-preview]')) {
      const prefix = page.dataset.preview + '_'
      const bg = colors[prefix + 'bg']
      const surface = colors[prefix + 'surface']
      const text = colors[prefix + 'text']
      page.style.backgroundColor = bg
      page.style.color = text
      page.style.setProperty('--sample-surface', surface)
      page.style.setProperty('--sample-accent', accent)
      page.style.setProperty('--sample-ink', luminance(accent) > 0.179 ? '#000' : '#fff')

      const foreground = luminance(text) + 0.05
      page.nextElementSibling.hidden = [bg, surface].every(color => {
        const background = luminance(color) + 0.05
        return Math.max(foreground, background) / Math.min(foreground, background) >= 4.5
      })
    }
  }

  for (const radio of palette.querySelectorAll('[data-accent]')) {
    radio.addEventListener('change', preview)
  }

  const fields = palette.querySelectorAll('[data-color]')
  for (const input of fields) {
    const picker = input.previousElementSibling
    const key = input.dataset.color
    colors[key] = input.value
    function update(value) {
      fieldError(input, '')
      colors[key] = value
      if (key === 'accent') custom.checked = true
      preview()
    }
    picker.addEventListener('input', () => {
      input.value = picker.value
      update(picker.value)
    })
    input.addEventListener('input', () => {
      if (!input.validity.valid) return
      picker.value = input.value
      update(input.value)
    })
  }

  document.getElementById('palette-reset').addEventListener('click', () => {
    custom.checked = true
    for (const input of fields) {
      input.value = input.dataset.default
      input.previousElementSibling.value = input.value
      colors[input.dataset.color] = input.value
      fieldError(input, '')
    }
    preview()
    changed()
  })
  preview()

  const unsaved = editor.querySelector('[data-unsaved]')
  const message = editor.querySelector('[data-message]')
  const cancel = editor.querySelector('[data-cancel]')
  const historyPanel = editor.querySelector('[data-settings-history]')
  historyPanel.addEventListener('ocn:settings-reload', () => { unsaved.hidden = true })
  const snapshot = () => new URLSearchParams(new FormData(form)).toString()
  let saved = snapshot()
  let saving = false
  function changed() {
    unsaved.hidden = snapshot() === saved
    if (!saving) message.hidden = true
  }
  form.addEventListener('input', changed)
  form.addEventListener('change', changed)
  window.addEventListener('beforeunload', event => {
    if (!unsaved.hidden) {
      event.preventDefault()
      event.returnValue = true
    }
  })
  cancel.addEventListener('click', event => {
    if (saving || (!unsaved.hidden && !window.confirm(form.dataset.discard))) {
      event.preventDefault()
      return
    }
    if (!event.ctrlKey && !event.metaKey && !event.shiftKey) unsaved.hidden = true
  })
  function notify(text, type) {
    message.className = 'alert alert-' + type
    message.textContent = text
    message.hidden = false
  }
  function fieldError(input, text) {
    input.classList.toggle('is-invalid', Boolean(text))
    input.setAttribute('aria-invalid', String(Boolean(text)))
    document.getElementById(input.getAttribute('aria-errormessage') || input.getAttribute('aria-describedby')).textContent = text
  }
  const searchLimit = document.getElementById('input-search-limit')
  const filterMode = document.getElementById('input-catalog-filter-mode')
  const settingFields = form.querySelectorAll('[data-notice-field], [data-loading-field]')
  const errorKey = input => input.dataset.noticeField || input.dataset.loadingField
  for (const input of settingFields) {
    input.addEventListener('input', () => fieldError(input, ''))
  }
  searchLimit.addEventListener('change', () => fieldError(searchLimit, ''))
  filterMode.addEventListener('change', () => fieldError(filterMode, ''))
  function showErrors(errors) {
    const settingError = Array.from(settingFields).find(input => errors[errorKey(input)])
    notify(typeof errors === 'string' ? errors : errors.loading_spinner_style || errors.loading_bar_style || errors.catalog_filter_mode || errors.search_limit || errors.warning || (settingError && errors[errorKey(settingError)]) || form.dataset.errorPalette, 'danger')
    fieldError(filterMode, errors.catalog_filter_mode || '')
    for (const input of settingFields) fieldError(input, errors[errorKey(input)] || '')
    fieldError(searchLimit, errors.search_limit || '')
    for (const input of fields) fieldError(input, errors['palette_' + input.dataset.color] || '')
    const first = errors.catalog_filter_mode ? filterMode : errors.search_limit ? searchLimit : settingError || palette.querySelector('.is-invalid')
    if (first) {
      activate(document.getElementById(first.closest('[role="tabpanel"]').getAttribute('aria-labelledby')))
      first.focus()
    } else {
      message.focus()
    }
  }
  const release = document.getElementById('theme-version')
  const check = release.querySelector('[data-release-check]')
  const report = release.querySelector('[data-release-status]')
  const result = release.querySelector('[data-release-result]')
  const template = release.querySelector('[data-release-template]')
  const installed = release.querySelector('[data-release-installed]')
  const latest = release.querySelector('[data-release-latest]')
  const others = release.querySelector('[data-release-others]')
  const list = release.querySelector('[data-release-list]')
  let updating = false

  function releaseMessage(text, type) {
    report.className = 'alert alert-' + type
    report.textContent = text
  }

  function lockActions(busy) {
    check.disabled = busy
    for (const button of editor.querySelectorAll('button[type="submit"], [data-settings-reset], [data-release-apply]')) {
      button.disabled = busy
    }
  }

  function releaseRow(item, featured) {
    const row = template.content.firstElementChild.cloneNode(true)
    const channel = row.querySelector('[data-release-channel]')
    const type = item.beta === true ? 'beta' : item.beta === false ? 'stable' : 'unknown'
    channel.textContent = channel.dataset[type]
    channel.dataset.releaseChannel = type
    row.querySelector('[data-release-version]').textContent = item.version
    const link = row.querySelector('[data-release-link]')
    if (typeof item.url === 'string' && item.url.startsWith('https://github.com/')) {
      link.href = item.url
      link.setAttribute('aria-label', link.textContent.trim() + ' ' + item.version)
      link.hidden = false
    }
    if (item.can_update === true && !item.reason && release.dataset.apply) {
      const apply = row.querySelector('[data-release-apply]')
      if (featured) apply.classList.replace('btn-outline-primary', 'btn-primary')
      apply.dataset.version = item.version
      apply.setAttribute('aria-label', apply.textContent.trim() + ' ' + item.version + ' · ' + channel.textContent)
      apply.hidden = false
      row.querySelector('[data-release-downgrade]').hidden = !item.downgrade
      apply.addEventListener('click', () => requestRelease(item))
    } else {
      const reason = row.querySelector('[data-release-reason]')
      const code = ['current', 'older', 'missing', 'permissions', 'installation', 'limited'].includes(item.reason) ? item.reason : 'manual'
      reason.textContent = reason.dataset[code]
      reason.dataset.releaseReason = code
      reason.hidden = false
      row.querySelector('[data-release-apply]').remove()
    }
    return row
  }

  function showReleases(json) {
    if (!Array.isArray(json.releases) || !json.releases.every(item => typeof item?.version === 'string' && /^\d+\.\d+\.\d+\.\d+$/.test(item.version))) {
      throw new Error(release.dataset.error)
    }
    const stable = json.releases.find(item => item.beta === false)
    if (stable) latest.append(releaseRow(stable, true))
    latest.parentElement.hidden = !stable
    for (const item of json.releases) {
      if (item === stable) continue
      const li = document.createElement('li')
      li.append(releaseRow(item, false))
      list.append(li)
    }
    const heading = others.querySelector('h2')
    heading.textContent = stable ? heading.dataset.others : heading.dataset.all
    others.hidden = !list.childElementCount
    result.querySelector('[data-release-limited]').hidden = !json.limited
    result.querySelector('[data-release-action]').hidden = !result.querySelector('[data-release-apply]')
    result.hidden = !json.releases.length && !json.limited
    const message = stable ? release.dataset.loaded : release.dataset.noStable
    releaseMessage(json.releases.length ? message : release.dataset.empty, 'info')
  }

  async function requestRelease(item) {
    if (updating || saving) return
    let body
    if (item) {
      const warnings = [release.dataset.confirm.replace('%s', item.version)]
      if (item.beta === true) warnings.push(release.dataset.confirmBeta)
      if (item.downgrade === true) warnings.push(release.dataset.confirmDowngrade)
      if (!window.confirm(warnings.join('\n\n'))) return
      body = new URLSearchParams({ version: item.version })
      if (item.downgrade === true) body.set('downgrade', '1')
    }
    updating = true
    lockActions(true)
    check.querySelector('i').classList.add('fa-spin')
    releaseMessage(item ? release.dataset.updating : release.dataset.checking, 'info')
    result.hidden = true
    latest.replaceChildren()
    list.replaceChildren()
    try {
      const response = await fetch(item ? release.dataset.apply : release.dataset.check, {
        method: 'POST', body, headers: { Accept: 'application/json' }
      })
      const json = await response.json()
      if (typeof json.error === 'string' && json.error) {
        releaseMessage(json.error, 'danger')
      } else if (!response.ok) {
        throw new Error(release.dataset.error)
      } else if (!item) {
        showReleases(json)
      } else if (typeof json.success === 'string' && json.success) {
        installed.textContent = json.version || item.version
        releaseMessage(json.success, 'success')
      } else {
        throw new Error(release.dataset.error)
      }
    } catch {
      releaseMessage(release.dataset.error, 'danger')
    } finally {
      updating = false
      lockActions(false)
      check.querySelector('i').classList.remove('fa-spin')
      if (!release.hidden && document.activeElement === document.body) check.focus({ preventScroll: true })
    }
  }
  check.addEventListener('click', () => requestRelease())

  form.addEventListener('submit', async event => {
    event.preventDefault()
    if (saving || updating) return
    const errors = {}
    if (!filterMode.validity.valid) errors.catalog_filter_mode = filterMode.dataset.error
    if (!searchLimit.validity.valid) errors.search_limit = searchLimit.dataset.error
    for (const input of settingFields) {
      if (!input.validity.valid) errors[errorKey(input)] = input.dataset.error
    }
    for (const input of fields) {
      if (!input.validity.valid) errors['palette_' + input.dataset.color] = form.dataset.errorColor
    }
    if (Object.keys(errors).length) return showErrors(errors)
    const close = event.submitter?.name === 'close'
    const submitted = snapshot()
    saving = true
    lockActions(true)
    notify(form.dataset.saving, 'info')
    try {
      const response = await fetch(form.action, { method: 'POST', body: new URLSearchParams(submitted) })
      if (!response.ok) throw new Error()
      const json = await response.json()
      if (json.error) return showErrors(json.error)
      if (!json.success) throw new Error()
      saved = submitted
      historyPanel.dispatchEvent(new Event('ocn:settings-saved'))
      changed()
      if (close && unsaved.hidden) window.location.assign(cancel.href)
      else notify(json.success, 'success')
    } catch {
      notify(form.dataset.errorSave, 'danger')
      message.focus()
    } finally {
      saving = false
      lockActions(false)
    }
  })
})()
