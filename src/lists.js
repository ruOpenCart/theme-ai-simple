// Membership belongs to OpenCart. A new page (including a language swap)
// supplies both lists, and mutations return the current server snapshot.
function readLists(doc) {
  const top = doc.querySelector('#top[data-ocn-compare-ids]')
  if (!top) return
  return {
    compare: top.dataset.ocnCompareIds.split(',').filter(Boolean),
    wishlist: top.dataset.ocnWishlistIds.split(',').filter(Boolean),
  }
}

function updateCount(id, count) {
  const link = document.getElementById(id)
  const label = link?.querySelector('span')
  if (!label) return
  label.textContent = label.textContent.replace(/\(\s*\d+\s*\)/, '(' + count + ')')
  if (link.hasAttribute('title')) link.title = label.textContent
}

function renderButtons(root, lists) {
  const ru = document.documentElement.lang.startsWith('ru')
  const remove = {
    wishlist: ru ? 'Удалить из избранного' : 'Remove from wishlist',
    compare: ru ? 'Убрать из сравнения' : 'Remove from comparison',
  }
  const selector = 'button[data-ocn-list]'
  const buttons = Array.isArray(root) ? root.flatMap(card => Array.from(card.querySelectorAll(selector))) : root.querySelectorAll(selector)
  for (const button of buttons) {
    const list = button.dataset.ocnList
    const active = lists[list].has(button.form?.elements.namedItem('product_id')?.value)
    button.dataset.addLabel ??= button.getAttribute('aria-label')
    const label = active ? remove[list] : button.dataset.addLabel
    button.setAttribute('aria-pressed', String(active))
    button.setAttribute('aria-label', label)
    if (button.hasAttribute('data-bs-original-title')) button.setAttribute('data-bs-original-title', label)
    else button.title = label
    if (list === 'wishlist') {
      const icon = button.querySelector('.fa-heart')
      icon?.classList.toggle('fa-solid', active)
      icon?.classList.toggle('fa-regular', !active)
    }
  }
}

export function syncLists(data = readLists(document), root = document) {
  const top = document.getElementById('top')
  if (!top || !Array.isArray(data?.compare) || !Array.isArray(data?.wishlist)) return
  const compare = new Set(data.compare.map(String))
  const wishlist = new Set(data.wishlist.map(String))
  top.dataset.ocnCompareIds = [...compare].join(',')
  top.dataset.ocnWishlistIds = [...wishlist].join(',')
  for (const nav of document.querySelectorAll('.ocn-compare-nav')) nav.hidden = !nav.hasAttribute('data-always-visible') && compare.size === 0
  for (const nav of document.querySelectorAll('.ocn-wishlist-nav')) nav.hidden = !nav.hasAttribute('data-always-visible') && wishlist.size === 0
  for (const count of document.querySelectorAll('[data-ocn-compare-count]')) count.textContent = compare.size
  updateCount('compare-total', compare.size)
  updateCount('wishlist-total', wishlist.size)
  renderButtons(root, { compare, wishlist })
}

export async function removeComparison(url) {
  const response = await fetch(url, { cache: 'no-store', mode: 'same-origin' })
  if (!response.ok) throw new Error('Comparison update failed')
  const doc = new DOMParser().parseFromString(await response.text(), 'text/html')
  const data = readLists(doc)
  const fresh = doc.querySelector('[data-compare-panel]')
  if (!fresh || !data) throw new Error('Missing comparison')
  syncLists(data)
  return fresh
}

export function removedText(list) {
  const ru = document.documentElement.lang.startsWith('ru')
  if (list === 'wishlist') return ru ? 'Товар удалён из избранного.' : 'Product removed from your wishlist.'
  return ru ? 'Товар удалён из сравнения.' : 'Product removed from comparison.'
}

export async function toggleProduct({ form, button, action, body, request, browserUrl, showAlert, switchError }) {
  if (!form.isConnected) return
  const id = body.get('product_id')
  if (!/^[1-9]\d*$/.test(id)) return switchError()
  const list = button.dataset.ocnList
  const remove = button.getAttribute('aria-pressed') === 'true'
  const top = document.getElementById('top')
  if (remove && list === 'compare') {
    const url = new URL(browserUrl(top.querySelector('[data-ocn-compare-link]').href))
    url.searchParams.set('remove', id)
    try {
      await removeComparison(url)
      showAlert('success', removedText(list))
    } catch {
      switchError()
    }
    return
  }

  let url = browserUrl(action)
  if (remove) {
    if (!top.dataset.ocnWishlistRemove) return switchError()
    const target = new URL(browserUrl(top.dataset.ocnWishlistRemove), document.baseURI)
    target.searchParams.set('product_id', id)
    url = target.href
  }
  const { json } = await request(url, { method: 'POST', body, button })
  if (json?.redirect) {
    location.href = browserUrl(json.redirect)
    return
  }
  if (json?.ocn_lists) syncLists(json.ocn_lists)
  if (json?.error) showAlert(list === 'wishlist' ? 'wishlist' : 'danger', json.error)
  else if (json?.success) showAlert('success', remove ? removedText(list) : json.success)
  else switchError()
}
