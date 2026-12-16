(() => {
  'use strict'

  const link = document.querySelector('#menu-ocn a[href*="route=extension/ocn_privacy/privacy/privacy"]')
  if (link) {
    try {
      sessionStorage.setItem('menu', link.getAttribute('href'))
    } catch { /* The editor also works without browser storage. */ }
  }

  const root = document.getElementById('privacy-editor')
  if (!root) return
  const form = root.querySelector('#form-privacy')
  const tabs = [...form.querySelectorAll('[role="tab"]')]
  const back = root.querySelector('[data-cancel]')
  const unsaved = root.querySelector('[data-unsaved]')
  const notice = root.querySelector('[data-message]')
  const consent = form.querySelector('#input-consent-status')
  const page = form.querySelector('#input-consent-information')
  const error = form.querySelector('#error-consent-information')
  const snapshot = () => new URLSearchParams(new FormData(form)).toString()
  let saved = snapshot()

  tabs.forEach(tab => {
    tab.addEventListener('click', () => {
      for (const item of tabs) {
        item.setAttribute('aria-selected', String(item === tab))
        item.tabIndex = item === tab ? 0 : -1
        document.getElementById(item.getAttribute('aria-controls')).hidden = item !== tab
      }
    })
    tab.addEventListener('keydown', event => {
      const visible = tabs.filter(button => !button.hidden)
      const index = visible.indexOf(event.currentTarget)
      const target = {
        ArrowLeft: (index + visible.length - 1) % visible.length,
        ArrowRight: (index + 1) % visible.length,
        Home: 0,
        End: visible.length - 1,
      }[event.key]
      if (target === undefined) return
      event.preventDefault()
      visible[target].click()
      visible[target].focus()
    })
  })

  function validation(message = '') {
    error.textContent = message
    page.setAttribute('aria-required', String(consent.checked))
    page.setAttribute('aria-invalid', String(!!message))
    page.classList.toggle('is-invalid', !!message)
    if (message) {
      form.querySelector('#privacy-tab-consent').click()
      page.focus()
    }
  }

  validation()
  root.addEventListener('change', event => {
    if (event.target.form !== form || !event.target.name) return
    unsaved.hidden = snapshot() === saved
    notice.hidden = true
    if (event.target === page || event.target === consent) validation()
  })
  back.addEventListener('click', event => {
    if (!unsaved.hidden && !window.confirm(form.dataset.textDiscard)) event.preventDefault()
  })

  form.addEventListener('submit', async event => {
    event.preventDefault()
    if (form.getAttribute('aria-busy') === 'true') return
    notice.hidden = true
    if (consent.checked && !Number(page.value)) return validation(form.dataset.errorConsent)
    const body = new FormData(form)
    const buttons = root.querySelectorAll('.privacy-actions [type="submit"], [data-settings-reset]')
    form.setAttribute('aria-busy', 'true')
    for (const button of buttons) button.disabled = true
    try {
      const response = await fetch(form.action, {
        method: 'POST',
        body,
        headers: { 'X-Requested-With': 'XMLHttpRequest' },
      })
      const result = await response.json()
      if (result.error?.consent_information) return validation(result.error.consent_information)
      if (response.ok && result.success) {
        saved = new URLSearchParams(body).toString()
        form.querySelector('[data-settings-history]').dispatchEvent(new Event('ocn:settings-saved'))
        unsaved.hidden = snapshot() === saved
        if (event.submitter?.name === 'close' && unsaved.hidden) {
          window.location.assign(back.href)
          return
        }
        notice.className = 'alert alert-success'
        notice.textContent = result.success
      } else {
        notice.className = 'alert alert-danger'
        notice.textContent = result.error?.warning || form.dataset.errorSave
      }
    } catch {
      notice.className = 'alert alert-danger'
      notice.textContent = form.dataset.errorSave
    } finally {
      form.removeAttribute('aria-busy')
      for (const button of buttons) button.disabled = false
    }
    notice.hidden = false
    notice.focus()
  })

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
