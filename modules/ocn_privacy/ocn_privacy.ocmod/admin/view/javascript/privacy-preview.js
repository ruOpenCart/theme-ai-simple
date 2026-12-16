(() => {
  'use strict'
  const panel = document.querySelector('[data-preview-panel="privacy"]')
  if (!panel) return
  const find = selector => panel.querySelector(selector)
  const form = find('[data-sample-form]')
  const language = find('[data-sample-lang]')
  const consent = document.getElementById('input-consent-information')
  const policy = document.getElementById('input-policy-information')
  const test = find('[data-sample-test]')
  const enabled = id => document.getElementById('input-' + id)?.checked
  const selected = () => enabled('consent-form-' + form.value)
  const copies = [...panel.querySelectorAll('[data-sample-copy]')]
  const active = () => copies[language.selectedIndex]
  const first = [...form.options].find(option => enabled('consent-form-' + option.value))
  if (first) form.value = first.value

  function validate(show) {
    const copy = active()
    if (!copy) return
    const input = copy.querySelector('input')
    test.disabled = input.checked
    const invalid = show && !input.checked
    input.setAttribute('aria-invalid', String(invalid))
    copy.querySelector('[role="alert"]').hidden = !invalid
  }

  function render(event) {
    const field = event?.target
    if (field?.id.startsWith('input-consent-form-')) form.value = field.value
    const state = !enabled('status') ? 'off'
      : !enabled('consent-status') ? 'disabled'
      : !Number(consent.value) ? 'missing'
      : !selected() ? 'excluded' : 'ready'
    const withPolicy = Number(policy.value) > 0 && policy.value !== consent.value
    find('[data-sample-heading]').textContent = form.selectedOptions[0]?.textContent || ''
    for (const element of panel.querySelectorAll('[data-sample-state]')) {
      element.hidden = element.dataset.sampleState !== state
    }
    for (const copy of copies) {
      copy.hidden = copy !== active()
      copy.querySelector('[data-plain]').hidden = withPolicy
      copy.querySelector('[data-policy]').hidden = !withPolicy
      copy.querySelector('input').checked = false
    }
    const links = find('[data-sample-links]')
    links.hidden = state !== 'ready'
    const list = links.querySelector('ul')
    list.replaceChildren()
    for (const page of withPolicy ? [consent, policy] : [consent]) {
      const item = document.createElement('li')
      item.textContent = page.selectedOptions[0]?.textContent || ''
      list.append(item)
    }
    validate(false)
  }
  for (const control of [form, language, consent, policy, ...document.querySelectorAll(
    '#input-status, #input-consent-status, [id^="input-consent-form-"]'
  )]) control.addEventListener('change', render)
  for (const copy of copies) copy.querySelector('input').addEventListener('change', () => validate(false))
  test.addEventListener('click', () => validate(true))
  render()
})()
