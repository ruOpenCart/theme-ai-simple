(() => {
  const root = document.querySelector('[data-bundles]')
  if (!root) return
  const list = root.querySelector('[data-bundle-list]')
  const field = root.querySelector('[name="theme_ai_simple_bundles"]')
  const add = root.querySelector('[data-add-bundle]')
  const names = JSON.parse(root.dataset.names)
  const clone = selector => root.querySelector(selector).content.firstElementChild.cloneNode(true)
  const requests = new WeakMap()

  function serialize() {
    return JSON.stringify([...list.children].map(group => {
      const [product_id, ...items] = [...group.querySelectorAll('[data-bundle-item]')].map(row => Number(row.dataset.id || 0))
      return {status:Number(group.querySelector('[data-enabled]').checked), product_id, items,
        discount:Number(group.querySelector('[data-percent]').value)}
    }))
  }

  function sync() {
    root.querySelector('#error-bundles').hidden = true
    field.value = serialize()
    field.disabled = field.value === initial
    add.disabled = list.children.length >= 100
    field.dispatchEvent(new Event('change', {bubbles:true}))
  }

  function product(group, id, main = false) {
    const row = clone('[data-item-template]')
    const input = row.querySelector('input')
    const results = row.querySelector('[data-results]')
    row.querySelector(main ? '[data-extra-label]' : '[data-main-label]').remove()
    if (main) row.querySelector('[data-delete-item]').remove()
    const entries = group.querySelector('[data-bundle-items]')
    const more = group.querySelector('[data-add-item]')
    if (id) {
      row.dataset.id = id
      input.value = (names[id] ?? root.dataset.missing) + ' · #' + id
    }
    ;(main ? group.querySelector('[data-bundle-main]') : entries).append(row)
    more.disabled = entries.children.length >= 5
    row.querySelector('[data-delete-item]')?.addEventListener('click', () => {
      row.remove()
      more.disabled = false
      more.focus()
      sync()
    })
    input.addEventListener('keydown', e => {
      if (e.key === 'Enter' || e.key === 'ArrowDown') {
        e.preventDefault()
        results.querySelector('button')?.focus()
      }
    })
    input.addEventListener('input', () => {
      delete row.dataset.id
      requests.get(input)?.abort()
      results.replaceChildren()
      const term = input.value.trim()
      if (!term) return
      const request = new AbortController()
      requests.set(input, request)
      const timer = setTimeout(async () => {
        if (!row.isConnected) return
        const url = new URL(root.dataset.url, document.baseURI)
        url.searchParams.set('scope','product')
        url.searchParams.set('q',term)
        try {
          const response = await fetch(url, {signal:request.signal})
          const {items} = await response.json()
          if (request.signal.aborted) return
          for (const item of items) {
            const button = document.createElement('button')
            button.type = 'button'
            button.className = 'list-group-item list-group-item-action'
            button.textContent = item.name + ' · #' + item.id
            button.onclick = () => {
              row.dataset.id = item.id
              input.value = button.textContent
              results.replaceChildren()
              input.focus()
              sync()
            }
            results.append(button)
          }
          if (!items.length) results.textContent = root.dataset.empty
        } catch {
          if (!request.signal.aborted) results.textContent = root.dataset.failed
        }
      }, 250)
      request.signal.addEventListener('abort', () => clearTimeout(timer))
    })
    return input
  }

  function bundle(data = {status:1,items:[0],discount:10}) {
    const group = clone('[data-bundle-template]')
    group.querySelector('[data-enabled]').checked = !!data.status
    group.querySelector('[data-percent]').value = data.discount
    const main = product(group, data.product_id, true)
    data.items.forEach(id => product(group, id))
    group.querySelector('[data-add-item]').onclick = () => { product(group).focus(); sync() }
    group.querySelector('[data-delete-bundle]').onclick = () => { group.remove(); sync(); add.focus() }
    list.append(group)
    return main
  }

  JSON.parse(field.value).forEach(bundle)
  let initial = serialize()
  root.addEventListener('input', sync)
  add.disabled = list.children.length >= 100
  add.onclick = () => { bundle().focus(); sync() }
  field.form.querySelector('[data-settings-history]').addEventListener('ocn:settings-saved', () => {
    if (!field.disabled) initial = null
  })
})()
