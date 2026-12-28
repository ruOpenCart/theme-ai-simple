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
    let dragged
    function render() {
      const phone = panel.querySelector('[data-phone]').checked
      preview.style.maxWidth = phone ? '245px' : '100%'
      preview.replaceChildren()
      for (const el of rows()) {
        const device = field(el, 'device').value
        if (!['all', phone ? 'phone' : 'desktop'].includes(device)) continue
        const card = document.createElement('div')
        card.style.gridColumn = 'span ' + (phone ? 12 : field(el, 'width').value)
        card.style.padding = (6 + Number(field(el, 'space').value) / 2) + 'px'
        card.className = 'border rounded text-center text-break ' + ({none:'bg-body',muted:'bg-body-secondary',accent:'bg-primary-subtle'})[field(el,'tone').value]
        card.textContent = el.querySelector('strong').textContent
        preview.append(card)
      }
    }
    list.addEventListener('dragstart', e => {
      dragged = e.target.closest('[data-block]')
      if (dragged) e.dataTransfer.setData('text/plain', dragged.dataset.block)
    })
    list.addEventListener('dragend', () => { dragged = null })
    list.addEventListener('dragover', e => { if (dragged) e.preventDefault() })
    list.addEventListener('drop', e => {
      const dest = e.target.closest('[data-block]')
      if (!dest || !dragged || dest === dragged) return
      e.preventDefault()
      dest[rows().indexOf(dest) > rows().indexOf(dragged) ? 'after' : 'before'](dragged)
      render()
    })
    panel.addEventListener('change', render)
    panel.addEventListener('click', e => {
      const btn = e.target.closest('button')
      if (!btn) return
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
      render()
    })
    render()
  }
})()

