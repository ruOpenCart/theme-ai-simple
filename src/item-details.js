export function initItemDetails() {
  const page = document.getElementById('product-info')
  if (!page) return

  for (const button of page.querySelectorAll('[data-buy-shortcut]')) {
    const link = document.getElementById('tab-' + button.dataset.buyShortcut + '-link')
    if (!link) continue
    button.hidden = false
    button.onclick = () => {
      link.click()
      if (!link.matches('[data-ocn-section]')) {
        link.focus({preventScroll:true})
        page.querySelector('.ocn-product-details').scrollIntoView({block:'start'})
      }
    }
  }
  const guide = page.querySelector('#ocn-guide')
  const heading = page.querySelector('[data-choice-kind="size"] .ocn-choice-heading, [data-variant-group="size"]')
  for (const button of page.querySelectorAll('[data-guide]')) {
    const table = document.getElementById('tab-' + button.dataset.guide)?.querySelector('.ocn-size-table')
    if (!table || !guide?.showModal) continue
    if (heading) heading.append(button)
    button.hidden = false
    button.onclick = () => {
      const copy = table.cloneNode(true)
      const selected = page.querySelector('[data-choice-kind="size"] input:checked + label [data-ocn-option-label], [data-variant-group="size"] [aria-current] span')
      for (const row of copy.querySelectorAll('tbody tr')) {
        if (row.cells[0].textContent.trim() === selected?.textContent.trim()) row.setAttribute('aria-current', 'true')
      }
      guide.querySelector('h2').textContent = button.textContent
      guide.querySelector('.ocn-guide-body').replaceChildren(copy)
      guide.showModal()
    }
    guide.querySelector('button').onclick = () => guide.close()
    guide.onclick = event => { if (event.target === guide) guide.close() }
  }

  const specs = page.querySelector('.ocn-specs')
  const jump = page.querySelector('.ocn-spec-jump')
  if (!specs) return
  const input = specs.querySelector('input')
  const groups = [...specs.querySelectorAll('table')]
  const selection = specs.querySelector('[data-spec-group]')
  if (selection) selection.hidden = false
  if (specs.querySelectorAll('tr').length > 4) input.hidden = false
  const filter = () => {
    const terms = input.value.trim().toLowerCase().split(/\s+/)
    for (const [index, group] of groups.entries()) {
      group.hidden = true
      if (selection?.value && selection.value !== String(index)) continue
      for (const row of group.rows) {
        const text = (group.caption.textContent + ' ' + row.textContent).toLowerCase()
        row.hidden = !terms.every(word => text.includes(word))
        if (!row.hidden) group.hidden = false
      }
    }
    specs.querySelector('[role=status]').hidden = groups.some(group => !group.hidden)
  }
  input.oninput = filter
  if (selection) selection.onchange = filter
  if (!jump) return
  jump.hidden = false
  jump.onclick = () => {
    const link = page.querySelector('#tab-specification-link')
    if (link.matches('[data-ocn-section]')) return link.click()
    link.click()
    link.focus({ preventScroll: true })
    page.querySelector('.ocn-product-details').scrollIntoView({ block: 'start' })
  }
}
