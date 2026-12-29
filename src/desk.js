import { repeatOrder } from './account130.js'

export function initDesk(api) {
  const root = document.querySelector('[data-desk]')
  if (!root || root.dataset.ready) return
  root.dataset.ready = '1'
  const ru = root.lang === 'ru'
  const tr = (a, b) => ru ? a : b
  const el = name => root.querySelector('[data-' + name + ']')
  const status = root.querySelector('[role=status]')
  const rows = [...root.querySelectorAll('[data-id]')]
  const storage = 'ocn-desk-1-' + root.dataset.desk
  const currency = root.dataset.currency
  let state
  try { state = JSON.parse(localStorage.getItem(storage)) } catch {}
  if (!Array.isArray(state?.lists) || !Array.isArray(state?.seen) || !state?.items) {
    state = { lists: [], seen: [], items: {} }
  }
  function save() {
    try { localStorage.setItem(storage, JSON.stringify(state)) }
    catch { status.textContent = tr('Браузер не сохраняет изменения.', 'Changes cannot be saved in this browser.') }
  }
  for (const tab of root.querySelectorAll('.desk-nav button')) {
    tab.onclick = () => {
      for (const other of root.querySelectorAll('.desk-nav button')) {
        other.setAttribute('aria-pressed', String(tab === other))
        document.getElementById(other.getAttribute('aria-controls')).hidden = other !== tab
      }
    }
  }

  const select = el('list')
  const field = el('create').querySelector('input')
  const current = () => state.lists[Number(select.value)]
  let picking = false
  function filter() {
    const list = current()
    const query = el('find').value.trim().toLocaleLowerCase()
    el('delete').hidden = el('pick').hidden = !list
    el('pick').textContent = picking ? tr('Готово', 'Done') : tr('Выбрать товары', 'Choose items')
    let shown = 0
    for (const row of rows) {
      const chosen = list?.ids.includes(row.dataset.id)
      const link = row.querySelector('a')
      row.hidden = !!((list && !picking && !chosen) || (el('stock').checked && row.dataset.in !== '1') ||
        !link.textContent.toLocaleLowerCase().includes(query))
      if (!row.hidden) shown++
      const toggle = row.querySelector('button')
      toggle.hidden = !list
      toggle.textContent = chosen ? tr('Убрать', 'Remove') : tr('Добавить', 'Add')
      toggle.setAttribute('aria-label', toggle.textContent + ' · ' + link.textContent)
      toggle.onclick = () => {
        list.ids = chosen ? list.ids.filter(id => id !== row.dataset.id) : [...list.ids, row.dataset.id]
        save()
        filter()
      }
    }
    el('empty').hidden = shown > 0
    const pending = rows.filter(row => !row.hidden && !row.dataset.repeatRow)
    el('buy').hidden = !list || picking || !pending.length
    el('buy').textContent = tr('В корзину', 'Add to cart') + ' · ' + pending.length
    el('buy').disabled = !rows.some(row => !row.hidden && row.dataset.in === '1' && !row.dataset.repeatRow)
  }
  function choose(index) {
    select.replaceChildren(new Option(tr('Всё избранное', 'All favorites') + ' · ' + rows.length, '-1'))
    state.lists.forEach((list, i) => select.add(new Option(list.name, String(i))))
    select.value = String(index)
    el('find').value = ''
    el('stock').checked = false
    picking = index >= 0 && !current().ids.length
    filter()
  }
  select.onchange = () => choose(Number(select.value))
  el('new').onclick = () => {
    el('create').hidden = !el('create').hidden
    if (!el('create').hidden) field.focus()
  }
  field.oninput = () => field.setCustomValidity('')
  field.onkeydown = e => { if (e.key === 'Enter') el('create').querySelector('button').click() }
  el('create').querySelector('button').onclick = () => {
    const name = field.value.trim()
    if (!name || state.lists.some(list => list.name.toLowerCase() === name.toLowerCase())) {
      field.setCustomValidity(tr('Введите новое название.', 'Enter a unique name.'))
      field.reportValidity()
      return
    }
    state.lists.push({ name, ids: [] })
    save()
    field.value = ''
    el('create').hidden = true
    choose(state.lists.length - 1)
  }
  el('delete').onclick = () => {
    if (!current() || !confirm(tr('Удалить список? Избранное сохранится.', 'Delete list? Favorites will be kept.'))) return
    state.lists.splice(Number(select.value), 1)
    save()
    choose(-1)
  }
  el('pick').onclick = () => { picking = !picking; filter() }
  el('find').oninput = el('stock').onchange = filter
  choose(-1)

  el('buy').onclick = () => {
    const selection = rows.filter(row => !row.hidden && !row.dataset.repeatRow)
    if (!selection.length) return
    api.chain(async () => {
      for (const row of selection) row.dataset.repeatRow = row.dataset.in === '1' ? 'auto' : 'manual'
      const added = await repeatOrder(selection, async row => {
        const result = await api.request(api.route('checkout/cart.add'), {
          method: 'POST', silent: true,
          body: new URLSearchParams({ product_id: row.dataset.id, quantity: row.dataset.minimum })
        })
        return result.json
      })
      for (const row of selection) {
        row.querySelector('[data-cart-note]').textContent = row.dataset.repeatRow === 'added'
          ? tr('В корзине', 'In cart')
          : tr('Проверьте наличие и опции', 'Check stock and options')
        if (row.dataset.repeatRow === 'auto') delete row.dataset.repeatRow
      }
      status.textContent = selection.some(row => row.dataset.repeatRow === 'uncertain')
        ? tr('Проверьте корзину. Связь прервалась.', 'Connection lost. Check your cart.')
        : tr('Добавлено позиций: ', 'Items added: ') + added + ' / ' + selection.length
      await api.refreshCart(null, true)
      filter()
    }, el('buy'))
  }

  const events = []
  const now = Date.now()
  function append(parent, tag, text) {
    const node = document.createElement(tag)
    node.textContent = text
    parent.append(node)
    return node
  }
  for (const detail of root.querySelectorAll('[data-order]')) {
    events.push({ key: detail.dataset.order, text: detail.querySelector('summary').textContent, href: detail.querySelector('a').href })
  }
  const formatDate = time => new Date(time).toLocaleDateString(ru ? 'ru-RU' : 'en-GB')
  const money = amount => new Intl.NumberFormat(ru ? 'ru-RU' : 'en-GB', { style: 'currency', currency }).format(amount)
  const items = {}
  for (const row of rows) {
    const id = row.dataset.id
    const link = row.querySelector('a')
    const item = items[id] = state.items[id] || { prices: {} }
    const samples = item.prices[currency] ||= []
    const price = Number(row.dataset.value)
    const previous = samples.at(-1)
    if (item.stock !== undefined && item.stock !== row.dataset.in) item.changed = now
    item.stock = row.dataset.in
    if (item.changed) events.push({ key: 'stock-' + id + '-' + item.changed, text: link.textContent + (item.stock === '1' ? tr(' снова в наличии', ' back in stock') : tr(' закончился', ' out of stock')), href: link.href })
    if (previous?.price !== price) {
      samples.push({ price, time: now })
      if (samples.length > 12) samples.shift()
    }
    const last = samples.at(-1)
    const before = samples.at(-2)
    if (before) events.push({
      key: currency + '-' + id + '-' + last.time, href: link.href,
      text: link.textContent + ' · ' + money(before.price) + ' → ' + money(price)
    })
    const card = append(el('chart'), 'article', '')
    append(card, 'a', link.textContent).href = link.href
    if (before) {
      const diff = price - before.price
      const badge = append(card, 'strong', (diff > 0 ? '+' : '') + money(diff))
      badge.className = diff < 0 ? 'desk-down' : 'desk-up'
    }
    const max = Math.max(1, ...samples.map(sample => sample.price))
    for (const sample of samples) {
      const line = append(card, 'div', '')
      append(line, 'small', formatDate(sample.time))
      const bar = append(line, 'span', '')
      bar.style.width = (100 * sample.price / max) + '%'
      append(line, 'b', money(sample.price))
    }
  }
  state.items = items
  if (!rows.length) el('chart').textContent = tr('Добавьте товары в избранное.', 'Add products to your favorites.')
  function notices() {
    el('events').replaceChildren()
    let count = 0
    for (const event of events) {
      const link = append(el('events'), 'a', event.text)
      link.href = event.href
      if (!state.seen.includes(event.key)) {
        link.className = 'desk-unread'
        count++
      }
    }
    el('count').textContent = count || ''
    el('read').disabled = !count
    if (!events.length) el('events').textContent = tr('Новых событий пока нет.', 'No updates yet.')
  }
  el('read').onclick = () => {
    state.seen = [...new Set([...state.seen, ...events.map(event => event.key)])].slice(-300)
    save()
    notices()
  }
  save()
  notices()
}
