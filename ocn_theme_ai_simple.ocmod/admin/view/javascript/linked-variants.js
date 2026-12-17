(() => {
  const root = document.querySelector('[data-variants]')
  if (!root) return
  const list = root.querySelector('[data-series-list]')
  const field = root.querySelector('[name="theme_ai_simple_variants"]')
  const alert = root.querySelector('#error-variants')
  const names = JSON.parse(root.dataset.names)
  const clone = id => root.querySelector(id).content.firstElementChild.cloneNode(true)
  const first = row => row.querySelector('[data-variant-search]')
  const requests = new WeakMap()

  function values(row) {
    const color = {}
    for (const input of row.querySelectorAll('[data-variant-color]')) color[input.dataset.variantColor] = input.value
    return {
      product_id: Number(row.dataset.productId || 0),
      color,
      hex: row.querySelector('[data-variant-hex]').value,
      size: row.querySelector('[data-variant-size]').value
    }
  }

  function serialize() {
    return JSON.stringify([...list.children].map(group => ({
      name: group.querySelector('[data-series-name]').value,
      items: [...group.querySelectorAll('[data-variant]')].map(values)
    })))
  }

  function sync() {
    alert.hidden = true
    field.value = serialize()
    field.disabled = field.value === initial
    field.dispatchEvent(new Event('change', {bubbles:true}))
  }

  function variant(item = {}) {
    const row = clone('#ai-variant')
    if (item.product_id) {
      row.dataset.productId = item.product_id
      first(row).value = (names[item.product_id] ?? root.dataset.missing) + ' · #' + item.product_id
    }
    for (const input of row.querySelectorAll('[data-variant-color]')) input.value = item.color?.[input.dataset.variantColor] || ''
    row.querySelector('[data-swatch]').value = row.querySelector('[data-variant-hex]').value = item.hex || '#000000'
    row.querySelector('[data-variant-size]').value = item.size || ''
    return row
  }

  function series(group = {name:'', items:[{}, {}]}) {
    const block = clone('#ai-series')
    block.querySelector('[data-series-name]').value = group.name
    block.querySelector('[data-variant-list]').append(...group.items.map(variant))
    list.append(block)
    return block
  }

  function search(row, input) {
    const results = row.querySelector('[data-variant-results]')
    requests.get(input)?.abort()
    results.replaceChildren()
    const term = input.value.trim()
    if (!term) return
    const request = new AbortController()
    requests.set(input, request)
    const timer = setTimeout(async () => {
      if (!row.isConnected) return
      const url = new URL(root.dataset.url, document.baseURI)
      url.searchParams.set('filter_name', term)
      try {
        const response = await fetch(url, {signal:request.signal})
        if (!response.ok) throw new Error()
        const products = await response.json()
        if (request.signal.aborted) return
        for (const product of products) {
          const button = document.createElement('button')
          button.type = 'button'
          button.className = 'list-group-item list-group-item-action'
          button.textContent = product.name + ' · #' + product.product_id
          button.addEventListener('click', () => {
            row.dataset.productId = product.product_id
            input.value = button.textContent
            results.replaceChildren()
            input.focus()
            sync()
          })
          results.append(button)
        }
        if (!products.length) results.textContent = root.dataset.empty
      } catch {
        if (!request.signal.aborted) results.textContent = root.dataset.failed
      }
    }, 250)
    request.signal.addEventListener('abort', () => clearTimeout(timer))
  }

  root.addEventListener('keydown', event => {
    if (!event.target.matches('[data-variant-search]') || !['Enter','ArrowDown'].includes(event.key)) return
    event.preventDefault()
    event.target.closest('[data-variant]').querySelector('[data-variant-results] button')?.focus()
  })
  root.addEventListener('input', ({target}) => {
    const row = target.closest('[data-variant]')
    if (target.matches('[data-variant-search]')) {
      delete row.dataset.productId
      search(row, target)
    }
    if (target.matches('[data-swatch]')) row.querySelector('[data-variant-hex]').value = target.value
    if (target.matches('[data-variant-hex]') && /^#[a-f\d]{6}$/i.test(target.value)) row.querySelector('[data-swatch]').value = target.value
    sync()
  })
  const add = root.querySelector('[data-add-series]')
  root.addEventListener('click', event => {
    const button = event.target.closest('button')
    if (!button) return
    const group = button.closest('[data-series]')
    const row = button.closest('[data-variant]')
    if (button === add) {
      series().querySelector('[data-series-name]').focus()
    } else if (button.matches('[data-remove-series]')) {
      group.remove()
      add.focus()
    } else if (button.matches('[data-remove-variant]')) {
      row.remove()
      group.querySelector('[data-add-variant]').focus()
    } else if (button.matches('[data-add-variant], [data-copy-variant]')) {
      const next = variant(row ? {...values(row), product_id:0, size:''} : {})
      if (row) row.after(next)
      else group.querySelector('[data-variant-list]').append(next)
      first(next).focus()
    } else return
    sync()
  })

  JSON.parse(field.value).forEach(series)
  let initial = serialize()
  // Once a changed series has been saved, reverting to its original value must also be submitted.
  field.form.querySelector('[data-settings-history]').addEventListener('ocn:settings-saved', () => {
    if (!field.disabled) initial = null
  })
  add.disabled = false
})()
