(() => {
  const picker = document.getElementById('ai-page-kind')
  picker?.addEventListener('change', () => {
    for (const panel of document.querySelectorAll('[data-page-editor]')) panel.hidden = panel.dataset.pageEditor !== picker.value
  })
  document.querySelectorAll('#theme-home, [data-page-editor]').forEach(setup)

  function setup(panel) {
    const list = panel.querySelector('[data-blocks]')
    const preview = panel.querySelector('[data-grid]')
    const rows = () => Array.from(list.children)
    const field = (el, name) => el.querySelector('[name$="[' + name + ']"]')
    const scope = panel.querySelector('[data-scope]')
    const custom = panel.querySelector('[data-custom]')
    const drafts = panel.querySelector('[data-drafts]')
    const enabled = panel.querySelector('input[type=checkbox][name$="[enabled]"]')
    const finish = [...panel.querySelectorAll('[data-finish]')]
    const items = {...JSON.parse(drafts?.dataset.drafts || '{}')}
    const samples = panel.querySelector('[data-samples]').content
    let active = rows()[0]
    let base = snapshot()
    let dragged

    function snapshot() {
      const blocks = {}
      for (const row of rows()) {
        blocks[row.dataset.block] = Object.fromEntries(['width','space','tone','device'].map(k => [k, field(row,k).value]))
      }
      return {enabled:Number(enabled.checked), blocks, finish:Object.fromEntries(finish.map(el => [el.dataset.finish,el.value]))}
    }
    function restore(layout) {
      enabled.checked = Boolean(Number(layout.enabled))
      for (const el of finish) el.value = layout.finish[el.dataset.finish]
      for (const [id, values] of Object.entries(layout.blocks)) {
        const row = rows().find(r => r.dataset.block === id)
        if (!row) continue
        for (const k of ['width','space','tone','device']) field(row,k).value = values[k]
        list.append(row)
      }
    }
    function sync() {
      if (!scope) return
      if (!scope.value) base = snapshot()
      else if (custom.checked) items[scope.value] = snapshot()
      else delete items[scope.value]
      drafts.value = JSON.stringify({base,items})
      for (const option of scope.options) {
        option.dataset.title ??= option.textContent
        const title = option.dataset.title + (items[option.value] ? ' •' : '')
        if (option.textContent !== title) option.textContent = title
      }
    }
    function changed() {
      if (scope?.value) custom.checked = true
      sync()
      render()
    }
    function select(row) {
      active = row
      for (const el of rows()) {
        el.querySelector('[data-controls]').hidden = el !== active
        el.querySelector('[data-edit]').setAttribute('aria-expanded',String(el === active))
        el.classList.toggle('border-primary',el === active)
      }
      for (const card of preview.children) card.setAttribute('aria-pressed',String(card.dataset.key === row?.dataset.block))
    }
    function render() {
      const phone = panel.querySelector('[data-phone]').checked
      const {gap, border, shadow, radius} = snapshot().finish
      preview.style.maxWidth = phone ? '265px' : '100%'
      preview.style.gap = gap === 'auto' ? '12px' : gap + 'px'
      preview.style.columnGap = 'min(' + (gap === 'auto' ? '12' : gap) + 'px, 5%)'
      preview.replaceChildren()
      for (const el of rows()) {
        const device = field(el,'device').value
        if (!['all',phone ? 'phone' : 'desktop'].includes(device)) continue
        const card = document.createElement('button')
        card.type = 'button'
        card.dataset.key = el.dataset.block
        card.draggable = true
        card.style.gridColumn = 'span ' + (phone ? 12 : field(el,'width').value)
        card.style.padding = (6 + Number(field(el,'space').value) / 2) + 'px'
        const tone = field(el,'tone').value
        card.className = ({none:'bg-body',muted:'bg-body-tertiary',accent:'bg-primary-subtle'})[tone]
        card.style.borderRadius = (radius === 'auto' ? (tone === 'none' ? 0 : 6) : radius) + 'px'
        if (border !== 'none') card.classList.add('border',border === 'accent' ? 'border-primary' : 'border-secondary-subtle')
        if (shadow !== 'none') card.classList.add(shadow === 'deep' ? 'shadow' : 'shadow-sm')
        card.textContent = el.querySelector('strong').textContent
        if (card.dataset.key === 'listing' || card.dataset.key.includes('featured')) {
          const products = document.createElement('span')
          products.className = 'ocn-samples'
          for (const image of [...samples.children].slice(0,phone ? 2 : 4)) products.append(image.cloneNode())
          card.append(products)
        } else if (['intro','article'].includes(card.dataset.key)) {
          const lines = document.createElement('span')
          lines.className = 'ocn-lines'
          card.append(lines)
        }
        card.onclick = () => {
          select(el)
          if (matchMedia('(max-width:1199px)').matches) el.scrollIntoView({block:'center'})
        }
        preview.append(card)
      }
      select(active)
    }
    const target = e => e.target.closest('[data-block]') || rows().find(r => r.dataset.block === e.target.closest('[data-key]')?.dataset.key)
    panel.addEventListener('dragstart', e => {
      dragged = target(e)
      if (dragged) e.dataTransfer.setData('text/plain', dragged.dataset.block)
    })
    panel.addEventListener('dragend', () => { dragged = null })
    panel.addEventListener('dragover', e => { if (dragged) e.preventDefault() })
    panel.addEventListener('drop', e => {
      const dest = target(e)
      if (!dest || !dragged || dest === dragged) return
      e.preventDefault()
      dest[rows().indexOf(dest) > rows().indexOf(dragged) ? 'after' : 'before'](dragged)
      active = dragged
      dragged = null
      changed()
    })
    panel.addEventListener('change', e => {
      if (e.target === scope) {
        custom.parentElement.hidden = !scope.value
        custom.checked = Boolean(items[scope.value])
        restore(items[scope.value] || base)
        render()
      } else if (e.target === custom) {
        if (!custom.checked) restore(base)
        sync()
        render()
      } else if (e.target.matches('[data-phone]')) render()
      else if (e.target === enabled || e.target.closest('.ocn-studio')) changed()
    })
    panel.addEventListener('click', e => {
      const btn = e.target.closest('button')
      if (!btn) return
      if (btn.hasAttribute('data-edit')) return select(btn.closest('[data-block]'))
      if (btn.dataset.skin) {
        const skin = btn.dataset.skin
        const values = {
          tech: {radius:'8',shadow:'none',border:'thin',gap:'8'},
          fashion: {radius:'0',shadow:'none',border:'none',gap:'32'},
          home: {radius:'24',shadow:'light',border:'none',gap:'16'}
        }[skin]
        for (const input of finish) input.value = values[input.dataset.finish]
        rows().forEach((el,i) => {
          const lead = panel.dataset.pageEditor ? ['intro','article'].includes(el.dataset.block) : i === 0
          field(el,'tone').value = lead ? (skin === 'tech' ? 'accent' : 'muted') : 'none'
          field(el,'space').value = skin === 'tech' ? '8' : lead ? '24' : '16'
        })
        enabled.checked = true
      } else if (!btn.dataset.move && !btn.dataset.preset) return
      if (btn.dataset.move) {
        const el = btn.closest('[data-block]')
        if (btn.dataset.move === 'up') el.previousElementSibling?.before(el)
        else el.nextElementSibling?.after(el)
        btn.focus()
      }
      if (btn.dataset.preset && panel.dataset.pageEditor) {
        const preset = btn.dataset.preset
        const sequence = preset === 'default'
          ? ['top', 'intro', 'children', 'listing', 'article', 'back', 'bottom']
          : ['intro', 'children', 'article', 'top', 'listing', 'bottom', 'back']
        for (const key of sequence) {
          const row = list.querySelector('[data-block="' + key + '"]')
          if (!row) continue
          const columns = preset === 'columns'
          const lead = ['intro', 'article'].includes(key)
          const side = key === (panel.dataset.pageEditor === 'category' ? 'children' : 'top')
          field(row, 'width').value = columns && lead ? '8' : columns && side ? '4' : '12'
          field(row, 'tone').value = preset !== 'default' && lead ? 'accent' : columns && side ? 'muted' : 'none'
          field(row, 'space').value = field(row, 'tone').value === 'none' ? '0' : '16'
          field(row, 'device').value = 'all'
          list.append(row)
        }
      } else if (btn.dataset.preset) rows().forEach((el, i) => {
        const split = btn.dataset.preset === 'split' && i > 0
        field(el,'width').value = split ? '6' : '12'
        field(el,'tone').value = split ? 'muted' : 'none'
        field(el,'space').value = split ? '16' : '0'
      })
      changed()
    })
    panel.querySelector('[data-phone]').checked = matchMedia('(max-width:767px)').matches
    sync()
    render()
  }
})()

