import { beginLoading } from './loading.js'

const labels = {
  ru: ['Недавние запросы', 'Очистить историю', 'Категории', 'Производители', 'Все результаты', 'Ничего не найдено', 'Товары', 'Показаны результаты по запросу'],
  en: ['Recent searches', 'Clear history', 'Categories', 'Brands', 'All results', 'No matches', 'Products', 'Showing results for']
}

function element(tag, text, cls) {
  const node = document.createElement(tag)
  if (text) node.textContent = text
  if (cls) node.className = cls
  return node
}

let dispose
export function initSearch(route, browserUrl) {
  dispose?.()
  const drawer = document.querySelector('#ocn-search-offcanvas[data-quick-search]')
  if (!drawer) return
  const lifetime = new AbortController()
  const { signal } = lifetime
  dispose = () => lifetime.abort()
  const history = drawer.dataset.quickSearch === 'history'
  const advanced = document.getElementById('form-search')
  const forms = [drawer.previousElementSibling, drawer.querySelector('form'), advanced]
  forms.forEach((form, index) => {
    const input = form?.querySelector('input[type=search]')
    if (!input) return
    const box = element('div', '', 'ocn-suggestions')
    box.id = 'ocn-results-' + index
    box.hidden = true
    const anchor = form === advanced ? input.closest('.form-adorn') : form
    anchor.after(box)
    input.autocomplete = 'off'
    input.setAttribute('aria-controls', box.id)
    const language = () => document.documentElement.lang.toLowerCase().startsWith('ru') ? 'ru' : 'en'
    const key = () => 'ocn.search.' + new URL(document.baseURI).pathname + '.' + document.documentElement.lang
    function recent() {
      try {
        const list = JSON.parse(localStorage.getItem(key()))
        if (Array.isArray(list)) return list.filter(x => typeof x === 'string').slice(0, 5)
      } catch {}
      return []
    }
    function remember(q) {
      if (!history || q.length < 2 || q.length > 128) return
      try { localStorage.setItem(key(), JSON.stringify([q, ...recent().filter(x => x !== q)].slice(0, 5))) } catch {}
    }
    let timer, controller
    function hide() {
      clearTimeout(timer)
      controller?.abort()
      box.hidden = true
      box.replaceChildren()
    }
    signal.addEventListener('abort', () => { hide(); box.remove() })
    drawer.addEventListener('hidden.bs.drawer', hide, { signal })
    form.addEventListener('submit', () => { remember(input.value.trim()); hide() }, { signal })
    function params(search) {
      const query = { search }
      if (form === advanced) {
        const fields = new FormData(form)
        for (const key of ['category_id', 'sub_category', 'description']) {
          if (fields.has(key)) query[key] = fields.get(key)
        }
      }
      return query
    }
    const full = q => route('product/search', params(q))
    function link(text, href, q) {
      const a = element('a', text)
      a.href = browserUrl(href)
      a.addEventListener('click', () => remember(q))
      box.append(a)
      return a
    }
    function show() {
      hide()
      const q = input.value.trim()
      const [last, clear, categories, brands, all, empty, products, corrected] = labels[language()]
      if (!q && history) {
        const items = recent()
        if (!items.length) return
        box.append(element('strong', last))
        for (const item of items) link(item, full(item), item)
        const reset = element('button', clear)
        reset.type = 'button'
        reset.onclick = () => {
          try { localStorage.removeItem(key()) } catch {}
          input.focus()
          hide()
        }
        box.append(reset)
        box.hidden = false
      }
      if (q.length < 2 || q.length > 128) return
      controller = new AbortController()
      const request = controller.signal
      timer = setTimeout(async () => {
        const finish = beginLoading(null, box)
        try {
          const response = await fetch(route('extension/ocn_theme_ai_simple/module/ocn_search', params(q)), { signal: request, cache: 'no-store' })
          if (!response.ok) return
          const data = await response.json()
          if (request.aborted || input.value.trim() !== q || document.activeElement !== input) return
          if (data.correction) {
            const hint = element('div', '', 'ocn-search-correction')
            hint.setAttribute('role', 'status')
            const icon = element('i', '', 'fa-solid fa-wand-magic-sparkles')
            icon.setAttribute('aria-hidden', 'true')
            const text = element('span', corrected + ' ')
            text.append(element('bdi', data.correction))
            hint.append(icon, text)
            box.append(hint)
          }
          for (const [title, items] of [[products, data.products], [categories, data.categories], [brands, data.manufacturers]]) {
            if (!items?.length) continue
            box.append(element('strong', title))
            for (const item of items) {
              const a = link('', item.href, q)
              if (item.thumb) {
                const img = element('img')
                img.alt = ''
                img.src = browserUrl(item.thumb)
                a.append(img)
              }
              const name = element('span', item.name)
              const code = item.sku ? (language() === 'ru' ? 'Артикул ' : 'SKU ') + item.sku : item.model
              name.append(element('small', [code, item.stock].filter(Boolean).join(' · ')))
              a.append(name)
              if (item.price) {
                const price = element('b', item.special || item.price)
                if (item.special) price.append(element('del', item.price))
                a.append(price)
              }
            }
          }
          if (!box.childElementCount) box.append(element('strong', empty))
          link(all + ' →', full(q), q).className = 'ocn-search-all'
          box.hidden = false
        } catch {
          if (!request.aborted) hide()
        } finally {
          finish()
        }
      }, 220)
    }
    input.addEventListener('input', show, { signal })
    input.addEventListener('focus', event => { if (!box.contains(event.relatedTarget)) show() }, { signal })
    input.addEventListener('click', () => { if (box.hidden) show() }, { signal })
    const inside = target => anchor.contains(target) || box.contains(target)
    for (const type of ['pointerdown', 'focusin']) {
      document.addEventListener(type, e => { if (!inside(e.target)) hide() }, { signal })
    }
    document.addEventListener('keydown', event => {
      if (!inside(event.target) || box.hidden) return
      if (event.key === 'Escape') {
        event.preventDefault()
        input.focus()
        hide()
      } else if (['ArrowDown', 'ArrowUp'].includes(event.key)) {
        event.preventDefault()
        const targets = [input, ...box.querySelectorAll('a,button')]
        const next = targets.indexOf(event.target) + (event.key === 'ArrowDown' ? 1 : -1)
        targets[(next + targets.length) % targets.length].focus()
      }
    }, { signal })
  })
}
