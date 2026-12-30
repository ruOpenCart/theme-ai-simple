(() => {
  const panel = document.querySelector('[data-integration-panel]')
  if (!panel) return
  const input = panel.querySelector('[data-integration-search]')
  const category = panel.querySelector('[data-integration-category]')
  const state = panel.querySelector('[data-integration-state]')
  const result = panel.querySelector('[data-integration-result]')
  const cards = [...panel.querySelectorAll('[data-integration-row]')]
  const filter = () => {
    const terms = input.value.trim().toLocaleLowerCase().split(/\s+/)
    let visible = 0
    for (const card of cards) {
      const text = (card.dataset.package + ' ' + card.querySelector('[data-integration-name]').textContent).toLocaleLowerCase()
      card.hidden = !terms.every(term => text.includes(term)) ||
        (category.value !== 'all' && category.value !== card.dataset.kind) ||
        (state.value !== 'all' && state.value !== card.dataset.state)
      if (!card.hidden) visible++
    }
    result.textContent = visible ? visible + ' / ' + cards.length : result.dataset.empty
  }
  input.addEventListener('input', filter)
  input.addEventListener('keydown', event => {
    if (event.key === 'Enter') event.preventDefault()
  })
  category.addEventListener('change', filter)
  state.addEventListener('change', filter)
  filter()
})()
