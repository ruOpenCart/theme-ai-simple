// Load before the first stylesheet. Reuse the same resolver after AJAX navigation.
(() => {
  const root = document.documentElement
  const system = matchMedia('(prefers-color-scheme: dark)')
  const memory = new Map()

  function init(config) {
    const { store, styles, presets, defaults, colors, permissions } = config
    const prefix = 'ocn:store:' + store + ':'
    const choices = {
      style: styles,
      mode: ['light', 'dark', 'auto'],
      density: ['compact', 'normal', 'airy'],
      font: ['small', 'normal', 'large'],
      palette: colors,
      menu_sticky: ['0', '1'],
      menu_full_width: ['0', '1'],
    }
    const enabled = key => key === 'palette' ? colors.length > 0 : permissions.includes(key)
    function save(key, value) {
      const id = prefix + key
      try {
        if (value == null) localStorage.removeItem(id)
        else localStorage.setItem(id, value)
      } catch {
        if (value == null) memory.delete(id)
        else memory.set(id, value)
      }
    }
    // Earlier versions used one light/dark choice for the main store.
    if (String(store) === '0' && enabled('mode')) {
      try {
        const legacy = localStorage.getItem('ocn-theme')
        if (legacy && choices.mode.includes(legacy) && !localStorage.getItem(prefix + 'mode')) save('mode', legacy)
        if (legacy) localStorage.removeItem('ocn-theme')
      } catch { /* Private browsing can block local storage. */ }
    }
    function read(key) {
      if (!enabled(key)) return
      const id = prefix + key
      let value
      try { value = localStorage.getItem(id) } catch { value = memory.get(id) }
      if (choices[key].includes(value)) return value
    }
    function base(style) {
      const preset = presets[style]
      const result = { ...defaults, style, palette: config.palette, menu_full_width: config.full ? '1' : '0', menu_sticky: config.sticky ? '1' : '0' }
      for (const key of Object.keys(preset)) {
        if (key === 'width' && ['custom', 'fluid'].includes(defaults.width)) continue
        if (style !== config.style || defaults[key] === 'auto') result[key] = preset[key]
      }
      return result
    }
    function apply() {
      const value = base(read('style') || config.style)
      let modified = value.style !== config.style
      for (const key of ['mode', 'density', 'font', 'palette', 'menu_sticky', 'menu_full_width']) {
        const choice = read(key)
        if (choice && choice !== value[key]) {
          value[key] = choice
          modified = true
        }
      }
      for (const key of ['style', 'width', 'radius', 'shadow', 'density', 'font']) {
        root.setAttribute('data-ocn-' + key, value[key])
      }
      root.dataset.ocnTypeface = value.typeface || 'system'
      root.dataset.ocnFontSource = value.font_source || 'local'
      root.style.setProperty('--ocn-max-width', value.max_width + 'px')
      root.dataset.bsTheme = value.mode === 'auto' ? (system.matches ? 'dark' : 'light') : value.mode
      if (value.palette !== config.palette) root.dataset.ocnAccent = value.palette
      else if (config.accent) root.dataset.ocnAccent = ''
      else delete root.dataset.ocnAccent
      return { value, modified }
    }
    function select(key, value) {
      if (!enabled(key) || !choices[key]?.includes(value)) return
      const initial = key === 'style' ? config.style : base(read('style') || config.style)[key]
      save(key, value === initial ? null : value)
      // A newly chosen style starts at its own density.
      if (key === 'style') save('density', null)
    }
    function reset() {
      for (const key of Object.keys(choices)) save(key, null)
    }
    function dismissNotice() {
      save('notice', config.notice)
      root.setAttribute('data-ocn-notice-hidden', '')
    }
    let dismissed = memory.get(prefix + 'notice')
    try { dismissed = localStorage.getItem(prefix + 'notice') ?? dismissed } catch {}
    root.toggleAttribute('data-ocn-notice-hidden', Boolean(config.notice && dismissed === config.notice))
    apply()
    return { prefix, apply, select, reset, system, dismissNotice }
  }

  window.ocnAppearance = init
  init(JSON.parse(document.currentScript.dataset.config))

  // The deferred bundle may arrive well after the first chunk of HTML.
  // Hand the start time to loading.js so it can share one indicator with AJAX.
  const bodyObserver = new MutationObserver(startPage)
  bodyObserver.observe(root, { childList: true })
  startPage()
  function startPage() {
    if (!document.body) return
    bodyObserver.disconnect()
    const mode = document.body.dataset.ocnLoadingMode || 'block'
    if (mode === 'none' || document.readyState === 'complete') return
    const features = (mode === 'block' ? 'bar section' : mode === 'overlay' ? 'dim spinner' : mode).split(/\s+/)
    const indicators = []
    let main
    const sections = new MutationObserver(dimMain)
    function dimMain() {
      main = document.querySelector('main')
      if (main) {
        main.dataset.ocnUpdating = ''
        sections.disconnect()
      }
    }
    function addIndicator(id) {
      const node = document.createElement('div')
      node.id = id
      node.dataset.ocnPageLoading = 'initial'
      node.setAttribute('aria-hidden', 'true')
      if (id === 'ocn-progress') {
        const style = document.body.dataset.ocnBarStyle
        const bar = document.createElement('div')
        node.className = 'progress'
        bar.className = 'progress-bar'
        if (style === 'striped' || style === 'animated') bar.classList.add('progress-bar-striped')
        if (style === 'animated') bar.classList.add('progress-bar-animated')
        node.append(bar)
      } else {
        if (features.includes('spinner')) {
          const center = document.createElement('span')
          center.className = 'ocn-loading-center ' + (document.body.dataset.ocnSpinnerStyle === 'grow' ? 'spinner-grow' : 'spinner-border')
          node.append(center)
        }
        const text = document.body.dataset.ocnLoadingText?.trim()
        if (features.includes('text') && text) {
          const label = document.createElement('span')
          label.className = 'ocn-loading-text'
          label.textContent = text
          node.append(label)
        }
        if (!node.childElementCount && !features.includes('dim')) return
      }
      indicators.push(node)
      document.body.append(node)
    }
    const timer = setTimeout(() => {
      if (features.some(key => ['dim', 'spinner', 'text'].includes(key))) addIndicator('ocn-loading-overlay')
      if (features.includes('bar')) addIndicator('ocn-progress')
      if (features.includes('section')) {
        sections.observe(document.body, { childList: true, subtree: true })
        dimMain()
      }
    }, 200)
    function finish() {
      clearTimeout(timer)
      sections.disconnect()
      for (const node of indicators) node.remove()
      if (main) delete main.dataset.ocnUpdating
      window.removeEventListener('load', finish)
      window.removeEventListener('pagehide', finish)
      delete window.ocnInitialLoading
    }
    window.ocnInitialLoading = { start: performance.now(), finish }
    window.addEventListener('load', finish)
    window.addEventListener('pagehide', finish)
  }
})()
