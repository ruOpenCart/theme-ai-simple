import { removeComparison, removedText } from './lists.js'
import './compare-order.css'

function setupOrder(panel) {
  const headers = [...panel.querySelectorAll('[data-compare-product]')]
  const storageKey = 'ocn.compare.order.' + new URL(document.baseURI).pathname
  let saved = []
  try {
    const ids = JSON.parse(sessionStorage.getItem(storageKey))
    if (Array.isArray(ids)) saved = ids
  } catch { /* Storage is optional. */ }

  const ids = headers.map(header => header.dataset.compareProduct)
  if (ids.some(id => !id) || new Set(ids).size !== ids.length) return
  // Keep surviving products in the chosen order, then append new ones in server order.
  const order = [...new Set([...saved.filter(id => ids.includes(id)), ...ids])]
  const rows = [...panel.querySelectorAll('[data-compare-row]')].map(row =>
    [...row.querySelectorAll('[data-compare-value]')])
  const scroller = panel.querySelector('[data-compare-scroll]')
  const rtl = getComputedStyle(panel).direction === 'rtl'
  const step = button => Number(button.dataset.compareMove) * (rtl ? -1 : 1)
  const visibleOrder = () => order.filter(id => !headers[ids.indexOf(id)].hidden)

  function render() {
    const indices = order.map(id => ids.indexOf(id))
    for (const cells of [headers, ...rows]) {
      if (cells.length !== order.length || !cells.length) continue
      const row = cells[0].parentElement
      if (indices.some((index, i) => row.children[i + 1] !== cells[index])) {
        row.append(...indices.map(index => cells[index]))
      }
    }
    const visible = visibleOrder()
    indices.forEach(index => {
      const i = visible.indexOf(ids[index])
      const controls = headers[index].querySelector('[data-compare-reorder]')
      if (!controls) return
      controls.hidden = visible.length < 2 || i < 0
      for (const button of controls.querySelectorAll('[data-compare-move]')) {
        button.disabled = !visible[i + step(button)]
      }
    })
    try {
      if (order.length > 1) sessionStorage.setItem(storageKey, JSON.stringify(order))
      else sessionStorage.removeItem(storageKey)
    } catch { /* The controls still work without session storage. */ }
  }
  render()
  if (order.length < 2 || !scroller) return

  function move(header, target, button) {
    const id = header.dataset.compareProduct
    const visible = visibleOrder()
    const from = visible.indexOf(id)
    if (from < 0 || from === target || !visible[target] || panel.hasAttribute('aria-busy')) return
    const positions = visible.map(item => order.indexOf(item))
    visible.splice(from, 1)
    visible.splice(target, 0, id)
    positions.forEach((pos, i) => { order[pos] = visible[i] })
    render()
    if (button) {
      const focus = button.disabled ? header.querySelector('[data-compare-move]:enabled') : button
      focus.focus({ preventScroll: true })
    }
    // Allow for the sticky label column on wide screens.
    const box = scroller.getBoundingClientRect()
    const rect = header.getBoundingClientRect()
    const settings = panel.querySelector('.ocn-compare-settings').getBoundingClientRect()
    const inset = settings.bottom <= rect.top ? 0 : settings.width
    const left = box.left + (rtl ? 0 : inset)
    const right = box.right - (rtl ? inset : 0)
    if (rect.left < left) scroller.scrollLeft += rect.left - left
    else if (rect.right > right) scroller.scrollLeft += rect.right - right
  }

  let dragged
  let target
  function clearDrag() {
    dragged?.classList.remove('is-dragging')
    target?.classList.remove('is-drop-target')
    dragged = target = null
  }
  for (const header of headers) {
    header.addEventListener('click', event => {
      const button = event.target.closest('[data-compare-move]')
      if (button) move(header, visibleOrder().indexOf(header.dataset.compareProduct) + step(button), button)
    })
    header.querySelector('[data-compare-drag]')?.addEventListener('dragstart', event => {
      dragged = header
      event.dataTransfer.effectAllowed = 'move'
      event.dataTransfer.setData('text/plain', header.dataset.compareProduct)
      header.classList.add('is-dragging')
    })
    header.addEventListener('dragover', event => {
      if (!dragged || dragged === header) return
      event.preventDefault()
      event.dataTransfer.dropEffect = 'move'
      target?.classList.remove('is-drop-target')
      target = header
      target.classList.add('is-drop-target')
    })
    header.addEventListener('dragleave', event => {
      if (!header.contains(event.relatedTarget)) header.classList.remove('is-drop-target')
    })
    header.addEventListener('drop', event => {
      if (!dragged) return
      event.preventDefault()
      const source = dragged
      clearDrag()
      move(source, visibleOrder().indexOf(header.dataset.compareProduct))
    })
    header.addEventListener('dragend', clearDrag)
  }
  return render
}

// Compare rendered values, including the numeric rating behind the star icons.
function setupDifferences(panel) {
  const toggle = panel.querySelector('[data-compare-differences]')
  if (!toggle) return

  const rows = [...panel.querySelectorAll('[data-compare-row]')]
  const count = panel.querySelector('[data-compare-count]')
  const find = panel.querySelector('[data-compare-find]')
  const shown = panel.querySelector('[data-compare-shown]')
  const empty = panel.querySelector('[data-compare-empty]')
  const same = empty?.textContent
  if (find) find.parentElement.hidden = false
  const normalize = value => value.normalize().toLocaleLowerCase().replace(/\s+/gu, ' ').trim()
  const update = () => {
    const needle = normalize(find?.value || '')
    let visible = 0
    const different = new Set()
    const missing = new Set()
    for (const row of rows) {
      const cells = [...row.querySelectorAll('[data-compare-value]:not([hidden])')]
      const values = cells.map(cell => cell.dataset.compareValue + ':' + cell.textContent.trim().replace(/\s+/gu, ' ').normalize())
      if (new Set(values).size > 1) different.add(row)
      if (cells.every(cell => cell.textContent.trim() === '—')) missing.add(row)
    }
    if (count) count.textContent = different.size
    const only = toggle.checked && !toggle.disabled
    let group
    for (const row of panel.querySelectorAll('[data-compare-group], [data-compare-row]')) {
      if (row.hasAttribute('data-compare-group')) {
        group = row
        group.hidden = true
      } else {
        const matches = !needle || normalize(group?.textContent || '').includes(needle) ||
          [...row.children].some(cell => !cell.hidden && normalize(cell.textContent).includes(needle))
        row.hidden = !matches || missing.has(row) || (only && !different.has(row))
        row.classList.toggle('ocn-different', different.has(row))
        if (!row.hidden) visible++
        if (group && !row.hidden) group.hidden = false
      }
    }
    if (shown) shown.textContent = String(visible)
    if (empty) {
      empty.textContent = needle ? empty.dataset.none : same
      empty.hidden = visible > 0 || (!needle && !only)
    }
  }
  find?.addEventListener('input', update)
  toggle.addEventListener('change', update)
  update()
  return update
}

function setupScroll(panel) {
  const scroller = panel.querySelector('[data-compare-scroll]')
  const controls = panel.querySelector('[data-compare-controls]')
  if (!scroller || !controls) return
  const prev = controls.querySelector('[data-compare-prev]')
  const next = controls.querySelector('[data-compare-next]')
  const direction = getComputedStyle(scroller).direction === 'rtl' ? -1 : 1
  const update = () => {
    const end = scroller.scrollWidth - scroller.clientWidth
    controls.hidden = end <= 1
    prev.disabled = Math.abs(scroller.scrollLeft) < 1
    next.disabled = Math.abs(scroller.scrollLeft) >= end - 1
  }
  const move = step => scroller.scrollBy({
    left: step * direction * scroller.querySelector('[data-compare-product]:not([hidden])').getBoundingClientRect().width,
    behavior: matchMedia('(prefers-reduced-motion: reduce)').matches ? 'instant' : 'smooth',
  })
  prev.addEventListener('click', () => move(-1))
  next.addEventListener('click', () => move(1))
  scroller.addEventListener('scroll', update, { passive: true })
  const observer = new ResizeObserver(update)
  observer.observe(scroller)
  observer.observe(scroller.querySelector('table'))
  update()
  return () => observer.disconnect()
}

let disposeScroll
export function initCompare({ browserUrl, chain, showAlert, switchError }, category = 'all') {
  disposeScroll?.()
  const panel = document.querySelector('[data-compare-panel]')
  if (!panel) return
  const render = setupOrder(panel)
  const update = setupDifferences(panel)
  const tabs = panel.querySelector('[data-compare-categories]')
  if (tabs) {
    tabs.hidden = false
    const buttons = [...tabs.querySelectorAll('[data-compare-category]')]
    const select = button => {
      category = button.dataset.compareCategory
      for (const tab of buttons) tab.setAttribute('aria-pressed', String(tab === button))
      const ids = button.dataset.products?.split(',')
      const headers = [...panel.querySelectorAll('[data-compare-product]')]
      for (const header of headers) header.hidden = !!ids && !ids.includes(header.dataset.compareProduct)
      for (const row of panel.querySelectorAll('[data-compare-row]')) {
        row.querySelectorAll('[data-compare-value]').forEach((cell, i) => { cell.hidden = headers[i].hidden })
      }
      const n = ids?.length ?? headers.length
      panel.querySelector('table').style.setProperty('--ocn-compare-n', n)
      for (const cell of panel.querySelectorAll('[data-compare-group] th')) cell.colSpan = n + 1
      panel.querySelector('[data-compare-differences]').disabled = n < 2
      panel.querySelector('[data-compare-scroll]').scrollLeft = 0
      render?.()
      update()
    }
    for (const button of buttons) button.addEventListener('click', () => select(button))
    select(buttons.find(button => button.dataset.compareCategory === category) || buttons[0])
  }
  disposeScroll = setupScroll(panel)
  panel.addEventListener('click', event => {
    const link = event.target.closest('a[data-compare-remove]')
    if (!link || event.defaultPrevented || event.button || event.ctrlKey || event.shiftKey || event.metaKey || event.altKey) return
    event.preventDefault()
    if (panel.hasAttribute('aria-busy')) return
    panel.setAttribute('aria-busy', 'true')
    chain(async () => {
      try {
        if (!panel.isConnected) return
        const fresh = await removeComparison(browserUrl(link.href))
        if (!panel.isConnected) return
        const toggle = fresh.querySelector('[data-compare-differences]')
        if (toggle && !toggle.disabled) toggle.checked = !!panel.querySelector('[data-compare-differences]:checked')
        const left = panel.querySelector('[data-compare-scroll]')?.scrollLeft || 0
        const visibleLinks = '[data-compare-product]:not([hidden]) [data-compare-remove]'
        const index = [...panel.querySelectorAll(visibleLinks)].indexOf(link)
        panel.replaceWith(fresh)
        initCompare({ browserUrl, chain, showAlert, switchError }, category)
        const scroller = fresh.querySelector('[data-compare-scroll]')
        if (scroller) scroller.scrollLeft = left
        const links = fresh.querySelectorAll(visibleLinks)
        const focus = links[index] || links[links.length - 1] || fresh.querySelector('a')
        focus?.focus({ preventScroll: true })
        showAlert('success', removedText('compare'))
      } catch {
        switchError()
      } finally {
        panel.removeAttribute('aria-busy')
      }
    }, link, panel)
  })
}
