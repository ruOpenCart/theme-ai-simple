(() => {
  const panel = document.getElementById('ai-designs')
  if (!panel) return
  const form = panel.form
  const config = JSON.parse(panel.dataset.config)
  const ui = JSON.parse(panel.dataset.ui)
  const result = panel.querySelector('[data-design-result]')
  const list = panel.querySelector('#design-list')
  const name = panel.querySelector('#design-name')
  const file = panel.querySelector('#design-file')
  const buttons = Object.fromEntries([...panel.querySelectorAll('[data-design]')].map(el => [el.dataset.design, el]))
  const keys = Object.keys(config.rules)
  const fields = Object.fromEntries(keys.map(key => [key, []]))
  for (const el of form.elements) {
    if (el.name?.startsWith('theme_ai_simple_') && el.type !== 'hidden') {
      fields[el.name.slice('theme_ai_simple_'.length)]?.push(el)
    }
  }
  let previous = config.previous
  let undo
  let pending = false

  function message(text, type = 'info') {
    result.textContent = text
    result.className = 'alert mt-2 mb-0 alert-' + type
    result.hidden = false
  }
  function confirmChange(text) {
    return window.ocnRiskText && window.confirm(text + '\n\n' + window.ocnRiskText)
  }
  function valid(values) {
    if (!values || typeof values !== 'object' || Array.isArray(values) || Object.keys(values).length !== keys.length) return false
    return keys.every(key => {
      const rule = config.rules[key]
      const value = values[key]
      if (!Object.hasOwn(values, key) || typeof value !== 'string') return false
      if (rule === 'color') return /^#[0-9a-f]{6}$/.test(value)
      if (Array.isArray(rule)) return rule.includes(value)
      return /^(0|[1-9]\d{0,3})$/.test(value) && +value >= rule.min && +value <= rule.max
    })
  }
  function read() {
    const values = {}
    for (const key of keys) {
      const group = fields[key]
      const el = group[0]
      if (!el) throw new Error(ui.invalid)
      let value = el.value
      if (el.type === 'radio') value = group.find(item => item.checked)?.value
      if (el.type === 'checkbox') value = el.checked ? '1' : '0'
      if (config.rules[key] === 'color') value = value.toLowerCase()
      values[key] = value
    }
    if (!valid(values)) throw new Error(ui.valid)
    return values
  }
  function apply(values) {
    for (const key of keys) {
      for (const el of fields[key]) {
        if (el.type === 'radio') el.checked = el.value === values[key]
        else if (el.type === 'checkbox') el.checked = values[key] === '1'
        else el.value = values[key]
      }
    }
    // Editing the custom accent selects it. Restore the actual choice last.
    const event = type => new Event(type, { bubbles: true })
    for (const el of form.querySelectorAll('[data-color], #input-product-progress-color')) el.dispatchEvent(event('input'))
    const accent = fields.palette_default.find(item => item.value === values.palette_default)
    accent.checked = true
    accent.dispatchEvent(event('change'))
    fields['style_values[mode]'][0].dispatchEvent(event('change'))
    fields['product[badge_order]'][0].dispatchEvent(event('change'))
  }
  function preview(values) {
    if (!valid(values)) throw new Error(ui.invalid)
    const current = read()
    const count = keys.filter(key => values[key] !== current[key]).length
    if (!count) return message(ui.same)
    const google = values['style_values[font_source]'] === 'google' && values['style_values[typeface]'] !== 'system'
    const summary = ui.changes + ' — ' + count + (google ? '\n' + ui.google : '')
    if (!confirmChange(summary + '\n\n' + ui.confirm)) return
    undo ??= current
    form.dataset.designPreview = '1'
    apply(values)
    buttons.undo.hidden = false
    message(ui.preview + ' ' + summary)
  }
  function load(doc) {
    if (!doc || doc.format !== config.format || typeof doc.version !== 'string' ||
      !/^\d+\.\d+\.\d+(?:-[\w.-]+)?(?:\+[\w.-]+)?$/.test(doc.version) ||
      doc.version.split('.')[0] !== config.version.split('.')[0]) throw new Error(ui.version)
    preview(doc.values)
  }
  function describe() {
    const summary = panel.querySelector('.ai-design-summary')
    const values = config.library[list.value]?.values
    summary.hidden = !valid(values)
    if (summary.hidden) return
    const accent = fields.palette_default.find(el => el.value === values.palette_default)
    const colors = [values.palette_default === 'custom' ? values['palette[accent]'] : accent.dataset.accent,
      ...['light_bg', 'light_text', 'dark_bg', 'dark_text'].map(key => values['palette[' + key + ']'])]
    panel.querySelectorAll('.ai-design-swatches i').forEach((el, i) => { el.style.backgroundColor = colors[i] })
    const choice = key => [...fields[key][0].options].find(el => el.value === values[key])?.text
    const style = fields.style.find(el => el.value === values.style)?.closest('label').querySelector('strong').textContent
    const width = values['style_values[width]'] === 'custom' ? values['style_values[max_width]'] + ' px' : choice('style_values[width]')
    panel.querySelector('[data-design-summary]').textContent = [style, choice('style_values[typeface]'), width].join(' · ')
  }
  const storefront = panel.querySelector('#design-storefront')
  const diagram = panel.querySelector('[data-storefront-preview]')

  function showStorefront() {
    const values = config.storefronts[storefront.value]
    diagram.dataset.header = values.header_layout
    diagram.dataset.footer = values.footer_layout
    diagram.dataset.radius = values['style_values[radius]']
    diagram.style.setProperty('--design-accent', values['palette[accent]'])
    diagram.style.setProperty('--design-bg', values['palette[light_bg]'])
    diagram.style.setProperty('--design-ink', values['palette[light_text]'])
    const columns = Number(values['catalog_columns[xl]'])
    const cards = diagram.querySelector('.ai-storefront-cards')
    cards.style.setProperty('--design-columns', columns)
    cards.replaceChildren(...Array.from({ length: columns }, () => document.createElement('i')))
  }

  storefront.addEventListener('change', showStorefront)
  buttons.storefront.onclick = () => run(() => preview({ ...read(), ...config.storefronts[storefront.value] }))
  showStorefront()

  list.addEventListener('change', describe)
  function refresh(selected) {
    list.replaceChildren()
    for (const [id, item] of Object.entries(config.library)) list.add(new Option(item.name, id))
    const empty = !list.length
    if (empty) list.add(new Option(ui.empty, ''))
    if (selected) list.value = selected
    list.disabled = buttons.apply.disabled = buttons.remove.disabled = empty
    describe()
    buttons.previous.hidden = !valid(previous)
  }
  async function store(remove) {
    if (pending) return
    if (remove && !confirmChange(list.selectedOptions[0].text + '\n\n' + ui.del)) return
    const body = new URLSearchParams(remove ? { remove: list.value, ocn_risk_ack: '1' } :
      { name: name.value.trim(), values: JSON.stringify(read()) })
    pending = true
    buttons.create.disabled = buttons.remove.disabled = true
    try {
      const response = await fetch(panel.dataset.url, { method: 'POST', body, mode: 'same-origin' })
      if (!response.ok) throw new Error(ui.error)
      const json = await response.json()
      if (!json.library) throw new Error(json.error || ui.error)
      config.library = json.library
      if (!remove) name.value = ''
      refresh(json.id)
      message(remove ? ui.removed : ui.created, 'success')
    } finally {
      pending = false
      buttons.create.disabled = false
      buttons.remove.disabled = list.disabled
    }
  }
  function run(action) {
    Promise.resolve().then(action).catch(error => message(error instanceof SyntaxError || error instanceof TypeError ? ui.invalid : error.message, 'danger'))
  }
  name.addEventListener('keydown', event => {
    if (event.key === 'Enter') {
      event.preventDefault()
      buttons.create.click()
    }
  })
  buttons.create.onclick = () => run(() => store(false))
  buttons.remove.onclick = () => run(() => store(true))
  buttons.apply.onclick = () => run(() => load(config.library[list.value]))
  buttons.previous.onclick = () => run(() => preview(previous))
  buttons.undo.onclick = () => {
    if (!undo) return
    apply(undo)
    undo = null
    delete form.dataset.designPreview
    buttons.undo.hidden = true
    message(ui.undone)
  }
  const copy = panel.querySelector('[data-design-copy]')
  if (copy) {
    const source = copy.querySelector('[data-design-source]')
    const review = copy.querySelector('[data-design-review]')
    const groups = {
      style: /^(style(?:$|_values)|palette)/,
      frame: /^(header|footer)_layout$/,
      catalog: /^(catalog_columns|card)\[/,
      product: /^product\[/,
      mobile: /^mobile\[/
    }
    let incoming
    let revision = 0
    function resetComparison() {
      revision++
      incoming = null
      review.hidden = true
    }
    copy.addEventListener('change', resetComparison)
    form.addEventListener('change', event => {
      if (event.target.name?.startsWith('theme_ai_simple_')) resetComparison()
    })
    buttons['compare-copy'].onclick = () => run(async () => {
      resetComparison()
      const groupNames = Array.from(copy.querySelectorAll('[data-design-group]:checked'), input => input.value)
      if (!source.value || !groupNames.length) throw new Error(ui.copy_choose)
      const request = revision
      buttons['compare-copy'].disabled = true
      try {
        const body = new URLSearchParams({ source_store: source.value })
        const response = await fetch(panel.dataset.url, { method: 'POST', body, mode: 'same-origin' })
        if (!response.ok) throw new Error(ui.error)
        const json = await response.json()
        if (request !== revision) return
        if (!valid(json.source)) throw new Error(json.error || ui.invalid)
        const current = read()
        const changes = keys.filter(key => current[key] !== json.source[key] && groupNames.some(group => groups[group].test(key)))
        if (!changes.length) return message(ui.same)
        incoming = Object.fromEntries(changes.map(key => [key, json.source[key]]))
        review.querySelector('[data-design-diff]').replaceChildren(...changes.map(key => {
          const controls = fields[key]
          const control = controls[0]
          const label = control.type === 'radio'
            ? control.closest('fieldset')?.querySelector(':scope > legend')?.textContent.trim()
            : control.labels?.[0]?.textContent.trim()
          const describeValue = value => {
            if (control.type === 'radio') {
              const option = controls.find(input => input.value === value)
              return option?.labels?.[0]?.querySelector('strong')?.textContent.trim() || value
            }
            if (control.type === 'checkbox') return value === '1' ? ui.copy_enabled : ui.copy_disabled
            return Array.from(control.options || []).find(option => option.value === value)?.text || value
          }
          const item = document.createElement('li')
          item.textContent = (label || key) + ' · ' + describeValue(current[key]) + ' → ' + describeValue(json.source[key])
          return item
        }))
        review.hidden = false
        review.querySelector('h4').focus()
      } finally {
        buttons['compare-copy'].disabled = false
      }
    })
    buttons['apply-copy'].onclick = () => run(() => {
      if (!incoming) return
      preview({ ...read(), ...incoming })
      if (form.dataset.designPreview) resetComparison()
    })
  }
  buttons.export.onclick = () => run(() => {
    const doc = { theme: 'ocn_theme_ai_simple', format: config.format, version: config.version, values: read() }
    const link = document.createElement('a')
    link.href = URL.createObjectURL(new Blob([JSON.stringify(doc, null, 2)], { type: 'application/json' }))
    link.download = 'ai-simple-design-' + config.version + '.json'
    link.click()
    setTimeout(() => URL.revokeObjectURL(link.href), 30000)
  })
  buttons.import.onclick = () => file.click()
  file.onchange = () => run(async () => {
    const item = file.files[0]
    file.value = ''
    if (!item) return
    if (!/\.json$/i.test(item.name) || item.size > 65536) throw new Error(ui.size)
    const doc = JSON.parse(await item.text())
    if (doc?.theme !== 'ocn_theme_ai_simple' || Object.keys(doc).length !== 4 || panel.disabled) throw new Error(ui.invalid)
    load(doc)
  })
  form.addEventListener('ocn:design-saved', event => {
    previous = event.detail
    buttons.previous.hidden = !valid(previous)
    if (undo) message(ui.saved, 'success')
    undo = null
    delete form.dataset.designPreview
    buttons.undo.hidden = true
  })
  refresh()
})()
