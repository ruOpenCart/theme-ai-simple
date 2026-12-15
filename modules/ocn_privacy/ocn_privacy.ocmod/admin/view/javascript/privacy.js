(() => {
  'use strict'

  const link = document.querySelector('#menu-ocn a[href*="route=extension/ocn_privacy/privacy/privacy"]')
  if (link) {
    try {
      sessionStorage.setItem('menu', link.getAttribute('href'))
    } catch { /* The editor also works without browser storage. */ }
  }

  const list = document.getElementById('consent-list')
  if (!list) return
  const log = document.getElementById('tab-log')
  const warning = document.getElementById('privacy-log-error')
  let pending

  function filtered(base) {
    const url = new URL(base, document.baseURI)
    for (const input of log.querySelectorAll('[id^="input-filter-"]')) {
      if (input.value) url.searchParams.set(input.id.slice(6).replaceAll('-', '_'), input.value)
    }
    return url
  }

  async function update(url) {
    pending?.abort()
    const request = new AbortController()
    pending = request
    warning.hidden = true
    list.setAttribute('aria-busy', 'true')
    try {
      const response = await fetch(url, {
        signal: request.signal,
        headers: { 'X-Requested-With': 'XMLHttpRequest' },
      })
      const html = await response.text()
      if (!response.ok || !html.includes('table-responsive') || html.includes('<html')) throw new Error()
      if (pending === request) list.innerHTML = html
    } catch {
      if (pending === request) warning.hidden = false
    } finally {
      if (pending === request) list.removeAttribute('aria-busy')
    }
  }

  const filter = () => update(filtered(list.dataset.consent))
  document.getElementById('button-filter').addEventListener('click', filter)
  log.addEventListener('keydown', event => {
    if (event.key === 'Enter' && event.target.matches('input') && !event.isComposing) {
      event.preventDefault()
      filter()
    }
  })
  document.getElementById('button-export').addEventListener('click', () => {
    window.location.assign(filtered(list.dataset.export))
  })
  list.addEventListener('click', event => {
    const page = event.target.closest('.pagination a[href]')
    if (!page) return
    event.preventDefault()
    update(page.href)
  })
})()
