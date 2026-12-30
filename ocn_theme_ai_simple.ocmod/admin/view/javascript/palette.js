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
  const confirmRisk = message => window.ocnRiskText && message && window.confirm(message + '\n\n' + window.ocnRiskText)
  const status = document.getElementById('input-status')
  const primary = document.getElementById('input-default')
  const topLinks = form.querySelector('[data-top-links]')
  const addLink = form.querySelector('[data-add-top-link]')
  let linkIndex = topLinks.childElementCount
  addLink.addEventListener('click', () => {
    const row = document.getElementById('top-link-template').content.firstElementChild.cloneNode(true)
    for (const node of row.querySelectorAll('label, input, [id]')) {
      for (const attr of ['id', 'for', 'name', 'data-link-field', 'aria-describedby']) {
        if (node.hasAttribute(attr)) node.setAttribute(attr, node.getAttribute(attr).replace('__INDEX__', linkIndex))
      }
    }
    linkIndex++
    topLinks.append(row)
    row.querySelector('input').focus()
    changed()
  })
  topLinks.addEventListener('click', event => {
    const button = event.target.closest('[data-remove-top-link]')
    if (!button) return
    const row = button.closest('[data-top-link]')
    const next = row.nextElementSibling || row.previousElementSibling
    row.remove()
    ;(next?.querySelector('input') || addLink).focus()
    changed()
  })
  topLinks.addEventListener('input', event => {
    if (event.target.matches('[data-link-field]')) fieldError(event.target, '')
  })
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
  const widthChoice = styleTab.querySelector('[data-style-value="width"]')
  const widthInput = styleTab.querySelector('[data-style-field="max_width"]')
  const typeSample = styleTab.querySelector('.ai-type-sample')
  const fontSource = styleTab.querySelector('[data-font-source]')
  const downloadFonts = styleTab.querySelector('[data-font-download]')
  downloadFonts.addEventListener('click', async () => {
    downloadFonts.disabled = true
    try {
      const response = await fetch(downloadFonts.dataset.fontDownload, { mode: 'same-origin', cache: 'no-store' })
      if (!response.ok || !response.headers.get('content-type')?.startsWith('application/zip')) throw new Error()
      const link = document.createElement('a')
      link.href = URL.createObjectURL(await response.blob())
      link.download = 'ai-simple-fonts.zip'
      link.click()
      setTimeout(() => URL.revokeObjectURL(link.href), 30000)
    } catch {
      notify(downloadFonts.dataset.error, 'danger')
    } finally {
      downloadFonts.disabled = false
    }
  })
  function previewStyle() {
    const selected = styleTab.querySelector('[data-style]:checked')
    if (!selected) return
    const preset = JSON.parse(selected.dataset.style)
    sample.dataset.preset = selected.value
    widthInput.disabled = widthChoice.value !== 'custom'
    widthInput.closest('label').hidden = widthInput.disabled
    if (widthInput.disabled) fieldError(widthInput, '')
    sample.style.setProperty('--ai-max-width', (widthInput.validity.valid ? widthInput.valueAsNumber : 1440) + 'px')
    for (const select of styleTab.querySelectorAll('[data-style-value]')) {
      const key = select.dataset.styleValue
      if (key === 'typeface') {
        typeSample.dataset.ocnTypeface = sample.dataset.ocnTypeface = select.value
        fontSource.disabled = select.value === 'system'
        const source = fontSource.disabled ? 'system' : fontSource.value
        for (const hint of styleTab.querySelectorAll('[data-source-help]')) hint.hidden = hint.dataset.sourceHelp !== source
      } else if (key !== 'mode') {
        sample.dataset[key] = select.value === 'auto' ? preset[key] : select.value
      }
    }
    typeSample.dataset.font = sample.dataset.font
  }
  widthInput.addEventListener('input', previewStyle)
  styleTab.addEventListener('change', event => {
    previewStyle()
    if (event.target.dataset.styleValue === 'mode') {
      const mode = event.target.value === 'auto' ? (systemDark.matches ? 'dark' : 'light') : event.target.value
      sample.querySelector('[data-preview-mode="' + mode + '"]').click()
      preview()
    }
  })
  styleTab.querySelector('[data-style-reset]').addEventListener('click', () => {
    if (!confirmRisk(form.dataset.riskReset)) return
    widthChoice.value = 'auto'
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
  const backTop = form.querySelector('[data-back-top]')
  const backSample = backTop.querySelector('[data-back-top-preview]')
  const backImage = backTop.querySelector('#input-back-top-image')
  const backThumb = backTop.querySelector('#thumb-back-top')
  const backPicker = backTop.querySelector('[data-back-top-pick]')
  const backClear = backTop.querySelector('[data-back-top-clear]')
  function previewBackTop() {
    const imageMode = backTop.querySelector('#input-back-top-type-image').checked
    const icon = backTop.querySelector('[data-back-top-icons] input:checked')
    const hasImage = imageMode && !!backImage.value
    backTop.querySelector('[data-back-top-icons]').hidden = imageMode
    backTop.querySelector('[data-back-top-image]').hidden = !imageMode
    backTop.querySelector('[data-back-top-file]').textContent = backImage.value.split('/').pop()
    backClear.disabled = !backImage.value
    backSample.parentElement.dataset.side = backTop.querySelector('#input-back-top-side').value
    backSample.style.setProperty('--back-top-size', backTop.querySelector('#input-back-top-size').value + 'px')
    backSample.querySelector('i').className = 'fa-solid fa-' + icon.value
    backSample.querySelector('i').hidden = hasImage
    backThumb.hidden = !hasImage
    if (!imageMode || hasImage) fieldError(backPicker, '')
  }
  backTop.addEventListener('change', previewBackTop)
  backClear.addEventListener('click', () => {
    backImage.value = ''
    backThumb.src = backThumb.dataset.ocPlaceholder
    const radio = backTop.querySelector('#input-back-top-type-icon')
    radio.checked = true
    radio.focus()
    previewBackTop()
    changed()
  })
  // The OpenCart file manager changes the field and thumbnail without input events.
  const backObserver = new MutationObserver(() => {
    previewBackTop()
    changed()
  })
  backObserver.observe(backThumb, { attributes: true, attributeFilter: ['src'] })
  backObserver.observe(backImage, { attributes: true, attributeFilter: ['value'] })
  previewBackTop()
  function preview() {
    const selected = palette.querySelector('[data-accent]:checked')
    const accent = selected.value === 'custom' ? colors.accent : selected.dataset.accent
    styleTab.style.setProperty('--sample-accent', accent)
    backSample.style.setProperty('--sample-accent', accent)
    backSample.style.setProperty('--sample-ink', luminance(accent) > 0.179 ? '#000' : '#fff')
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
    if (!confirmRisk(form.dataset.riskReset)) return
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
    if (saving || (!unsaved.hidden && !confirmRisk(form.dataset.discard))) {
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
  const filterMode = document.getElementById('input-catalog-filter-mode')
  const badgeOrder = document.getElementById('input-badge-order')
  const badgeExample = form.querySelector('[data-badge-example]')
  const badgeSwitches = new Map([...badgeExample.querySelectorAll('[data-badge]')].map(item =>
    [item.dataset.badge, { item, toggle: document.getElementById('input-product-' + item.dataset.badge) }]))
  function previewBadges() {
    let count = 0
    for (const key of badgeOrder.value.split(',')) {
      const { item, toggle } = badgeSwitches.get(key)
      item.hidden = !toggle.checked || count >= 2
      if (!item.hidden) count++
      badgeExample.append(item)
    }
    badgeExample.querySelector('small').hidden = count !== 0
  }
  badgeOrder.addEventListener('change', previewBadges)
  for (const { toggle } of badgeSwitches.values()) toggle.addEventListener('change', previewBadges)
  previewBadges()

  const progressColor = document.getElementById('input-product-progress-color')
  const progressPicker = document.getElementById('product-progress-picker')
  const progressReset = document.getElementById('product-progress-reset')
  function setProgressColor(value) {
    progressColor.value = value
    progressColor.dispatchEvent(new Event('input', { bubbles: true }))
  }
  progressPicker.addEventListener('input', () => setProgressColor(progressPicker.value))
  progressReset.addEventListener('click', () => {
    if (confirmRisk(form.dataset.riskReset)) setProgressColor(progressReset.dataset.default)
  })
  progressColor.addEventListener('input', () => {
    if (progressColor.validity.valid) progressPicker.value = progressColor.value
  })
  const settingFields = form.querySelectorAll('[data-notice-field], [data-loading-field], [data-product-field], [data-back-top-field], [data-style-field]')
  const errorKey = input => input.dataset.noticeField || input.dataset.loadingField || input.dataset.productField || input.dataset.backTopField || input.dataset.styleField
  for (const input of settingFields) {
    input.addEventListener('input', () => fieldError(input, ''))
  }
  filterMode.addEventListener('change', () => fieldError(filterMode, ''))
  const videoInput = document.getElementById('input-product-video')
  videoInput?.addEventListener('input', () => fieldError(videoInput, ''))

  function showErrors(errors) {
    if (errors.product_video) {
      const input = document.getElementById('input-product-video')
      activate(document.getElementById('ai-tab-product'))
      fieldError(input, errors.product_video)
      notify(errors.product_video, 'danger')
      input.focus()
      return
    }
    if (errors.product_tabs || errors.variants || errors.bundles) {
      activate(document.getElementById('ai-tab-product'))
      const alert = document.getElementById(errors.product_tabs ? 'error-product-tabs' : errors.bundles ? 'error-bundles' : 'error-variants')
      alert.textContent = errors.product_tabs || errors.bundles || errors.variants
      alert.hidden = false
      message.hidden = true
      alert.focus()
      alert.scrollIntoView({block:'center'})
      return
    }
    if (errors.back_top_image) backTop.querySelector('[data-back-top-image]').hidden = false
    let linkError
    for (const input of topLinks.querySelectorAll('[data-link-field]')) {
      const text = errors[input.dataset.linkField]
      fieldError(input, text || '')
      if (text && !linkError) linkError = input
    }
    if (linkError) {
      notify(errors[linkError.dataset.linkField], 'danger')
      activate(document.getElementById('ai-tab-menu'))
      linkError.focus()
      return
    }
    const settingError = Array.from(settingFields).find(input => errors[errorKey(input)])
    notify(typeof errors === 'string' ? errors : errors.loading_spinner_style || errors.loading_bar_style || errors.catalog_filter_mode || errors.warning || (settingError && errors[errorKey(settingError)]) || form.dataset.errorPalette, 'danger')
    fieldError(filterMode, errors.catalog_filter_mode || '')
    for (const input of settingFields) fieldError(input, errors[errorKey(input)] || '')
    for (const input of fields) fieldError(input, errors['palette_' + input.dataset.color] || '')
    const first = errors.catalog_filter_mode ? filterMode : settingError || palette.querySelector('.is-invalid')
    if (first) {
      activate(document.getElementById(first.closest('[role="tabpanel"]').getAttribute('aria-labelledby')))
      const details = first.closest('details')
      if (details) details.open = true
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
    report.className = type === 'danger' ? 'text-danger' : type === 'success' ? 'text-success' : ''
    report.textContent = text
  }

  function lockActions(busy) {
    document.getElementById('ai-designs').disabled = busy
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

  const number = /0|[1-9]\d*/
  const identifier = /0|[1-9]\d*|\d*[a-zA-Z-][a-zA-Z0-9-]*/
  const semver = new RegExp(String.raw`^(${number.source})\.(${number.source})\.(${number.source})(?:-(?:${identifier.source})(?:\.(?:${identifier.source}))*)?(?:\+[a-zA-Z0-9-]+(?:\.[a-zA-Z0-9-]+)*)?$`)

  function showReleases(json) {
    if (!Array.isArray(json.releases) || !json.releases.every(item => typeof item?.version === 'string' && semver.test(item.version))) {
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
    let message = stable ? release.dataset.loaded : release.dataset.noStable
    if (json.limited) message = release.dataset.limited
    else if (!json.releases.length) message = release.dataset.empty
    else if (json.has_newer === false) message = release.dataset.current
    else if (json.has_newer === true) message = release.dataset.newer
    releaseMessage(message, 'info')
  }

  async function requestRelease(item) {
    if (updating || saving) return
    let body
    if (item) {
      const warnings = [release.dataset.confirm.replace('%s', item.version)]
      if (item.beta === true) warnings.push(release.dataset.confirmBeta)
      if (item.downgrade === true) warnings.push(release.dataset.confirmDowngrade)
      if (!confirmRisk(warnings.join('\n\n'))) return
      body = new URLSearchParams({ version: item.version, ocn_risk_ack: '1' })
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
        release.querySelector('[data-release-prerelease]').hidden = !installed.textContent.split('+')[0].includes('-')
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
    for (const input of settingFields) {
      if (!input.validity.valid) errors[errorKey(input)] = input.dataset.error
    }
    if (backTop.querySelector('#input-back-top-type-image').checked && !backImage.value) {
      errors.back_top_image = backPicker.dataset.error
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
      const body = new URLSearchParams(submitted)
      // A design also carries the inactive custom width and font source.
      if (form.dataset.designPreview) {
        for (const field of [widthInput, fontSource]) body.set(field.name, field.value)
      }
      const save = async () => {
        const response = await fetch(form.action, { method: 'POST', body })
        if (!response.ok) throw new Error()
        return response.json()
      }
      let json = await save()
      if (json.confirm) {
        if (!confirmRisk(json.confirm)) return notify(json.error, 'warning')
        body.set('ocn_risk_ack', '1')
        json = await save()
      }
      if (json.error) return showErrors(json.error)
      if (!json.success) throw new Error()
      saved = submitted
      form.dispatchEvent(new CustomEvent('ocn:design-saved', { detail: json.previous_design }))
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
