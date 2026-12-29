export function initBasket(refreshCart) {
  const root = document.querySelector('#shopping-cart')
  if (!root || root.dataset.basketReady) return
  root.dataset.basketReady = '1'
  const init = () => {
    const box = root.querySelector('[data-basket]')
    if (!box || box.dataset.ready) return
    box.dataset.ready = '1'
    const find = name => box.querySelector('[data-' + name + ']')
    const items = JSON.parse(box.dataset.items)
    const ru = box.lang === 'ru'
    const key = 'ai-basket-v1-' + box.dataset.store
    const feedback = find('feedback')
    const failed = ru ? 'Проверьте наличие, количество и опции товаров.' : 'Check availability, quantity and options.'
    const post = async (mode, fields = {}) => {
      const response = await fetch(box.dataset.basket, {
        method: 'POST', body: new URLSearchParams({ mode, token: box.dataset.key, ...fields })
      })
      return response.json()
    }
    let busy = false
    async function update(mode, lines, button, status, id = '') {
      if (busy) return
      busy = button.disabled = true
      try {
        const data = await post(mode, { items: JSON.stringify(lines), key: id })
        if (!data.lines?.length) throw Error()
        if (mode === 'restore') history.replaceState(history.state, '', location.pathname + location.search)
        await refreshCart(null, true)
        root.querySelector('h1')?.scrollIntoView({ block: 'center' })
      } catch {
        status.textContent = failed
      } finally {
        busy = button.disabled = false
      }
    }
    for (const form of root.querySelectorAll('[data-options]')) {
      form.onsubmit = event => {
        event.preventDefault()
        const id = form.dataset.options
        const options = {}
        const values = new FormData(form)
        for (const input of form.querySelectorAll('select')) {
          if (input.value) options[input.name] = input.multiple ? values.getAll(input.name) : input.value
        }
        update('edit', [[...items[id].slice(0, 2), options]], form.querySelector('button'), form.querySelector('[role=status]'), id)
      }
    }
    const clear = find('clear')
    const storageError = ru ? 'Хранилище браузера недоступно.' : 'Browser storage unavailable.'
    clear.onclick = () => {
      try {
        localStorage.removeItem(key)
        clear.hidden = true
        if (!location.hash.startsWith('#basket=')) {
          find('restore').hidden = true
          find('preview').textContent = ''
        }
        feedback.textContent = ru ? 'Копия удалена.' : 'Copy deleted.'
      } catch { feedback.textContent = storageError }
    }
    if (find('save')) find('save').onclick = () => {
      try {
        localStorage.setItem(key, JSON.stringify({ expires: Date.now() + 604800000, lines: Object.values(items) }))
        clear.hidden = false
        feedback.textContent = ru ? 'Сохранено в этом браузере. Восстановить можно в пустой корзине.' : 'Saved in this browser. Restore in an empty cart.'
      } catch { feedback.textContent = storageError }
    }
    if (find('share')) find('share').onclick = async () => {
      const link = find('link')
      const url = new URL(box.dataset.cartUrl, location.href)
      url.searchParams.delete('customer_token')
      url.hash = 'basket=' + btoa(JSON.stringify(Object.values(items)))
      link.value = url.href
      link.hidden = false
      link.select()
      try {
        await navigator.clipboard.writeText(link.value)
        feedback.textContent = ru ? 'Ссылка скопирована.' : 'Link copied.'
      } catch { feedback.textContent = ru ? 'Скопируйте ссылку из поля.' : 'Copy the link above.' }
    }
    async function preview() {
      const shared = location.hash.startsWith('#basket=')
      let lines
      try {
        if (box.dataset.guest) {
          const copy = JSON.parse(localStorage.getItem(key))
          if (copy?.expires > Date.now()) {
            clear.hidden = false
            lines = copy.lines
          } else if (copy) localStorage.removeItem(key)
        }
      } catch { /* Sharing also works without storage. */ }
      if (!shared && !lines) return
      if (root.querySelector('#output-cart') || find('share') || Object.keys(items).length) {
        if (shared) feedback.textContent = ru ? 'Для восстановления нужна пустая корзина.' : 'Restore requires an empty cart.'
        return
      }
      try {
        if (shared) {
          if (location.hash.length > 8100) throw Error()
          lines = JSON.parse(atob(location.hash.slice(8)))
        }
        const data = await post('preview', { items: JSON.stringify(lines) })
        if (!data.lines?.length) throw Error()
        find('preview').textContent = data.lines.join('\n')
        const button = find('restore')
        button.hidden = false
        button.onclick = () => update('restore', lines, button, feedback)
      } catch { feedback.textContent = failed }
    }
    preview()
    const form = find('estimate')
    if (!form) return
    const button = form.querySelector('button')
    const rates = find('rates')
    const zone = form.elements.zone_id
    const country = form.elements.country_id
    const unavailable = ru ? 'Нет тарифов. Проверьте адрес.' : 'No rates. Check the address.'
    let revision = 0
    form.oninput = () => { revision++; rates.textContent = '' }
    let zoneRequest = 0
    country.onchange = async () => {
      const version = ++zoneRequest
      zone.replaceChildren()
      button.disabled = true
      const id = country.value
      try {
        const { zones } = await post('zones', { country_id: id })
        if (version !== zoneRequest) return
        zone.add(new Option('—', zones.length ? '' : '0'))
        for (const z of zones) zone.add(new Option(z.name, z.zone_id))
        button.disabled = false
      } catch { if (version === zoneRequest) rates.textContent = unavailable }
    }
    form.closest('details').ontoggle = event => {
      if (event.target.open && !zone.options.length) country.onchange()
    }
    form.onsubmit = async event => {
      event.preventDefault()
      const current = ++revision
      button.disabled = true
      rates.textContent = ru ? 'Расчёт…' : 'Calculating…'
      try {
        const data = await post('estimate', Object.fromEntries(new FormData(form)))
        if (current !== revision) return
        rates.textContent = data.rates?.length ? '' : unavailable
        for (const rate of data.rates || []) {
          const row = document.createElement('div')
          const amount = document.createElement('span')
          const at = rate.lastIndexOf(' · ')
          amount.textContent = rate.slice(at + 3)
          row.append(rate.slice(0, at), amount)
          rates.append(row)
        }
      } catch { if (current === revision) rates.textContent = unavailable }
      finally { button.disabled = !zone.options.length }
    }
  }
  new MutationObserver(init).observe(root, { childList: true })
  init()
}
