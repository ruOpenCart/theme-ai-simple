const bound = new WeakSet()

export function initRestock({ browserUrl, request, showAlert }) {
  const form = document.getElementById('form-restock')
  if (!form || bound.has(form)) return
  bound.add(form)
  const panel = form.closest('details')
  const purchase = document.getElementById('form-product')
  const button = form.querySelector('button[type=submit]')
  const groups = [...form.querySelectorAll('[data-restock-group]')]
  const available = form.querySelector('.ocn-restock-available')
  const result = panel.querySelector('[data-restock-result]')
  const soldOut = form.dataset.sold === '1'
  let pending = false

  function sync() {
    const chosen = form.querySelector('[data-out]:checked')
    const incomplete = groups.some(group => group.querySelector('select:required:invalid') ||
      (group.querySelector('[data-ocn-required-group]') && !group.querySelector('input:checked')))
    available.hidden = soldOut || !!chosen || incomplete
    button.disabled = pending || !available.hidden
  }

  // Carry over the buyer's selections, but keep sold-out values confined
  // to the alert form so they cannot enter the purchase request.
  function copyChoices() {
    for (const group of groups) {
      const fields = group.querySelectorAll('select,input')
      if (group.dataset.touched) continue
      for (const field of fields) {
        const original = purchase?.elements.namedItem(field.name)
        if (!original) continue
        const selected = original instanceof RadioNodeList ? [...original] : [original]
        if (field.tagName === 'SELECT') {
          if (!field.value) field.value = selected[0].value
        } else if (selected.some(node => node.checked && node.value === field.value)) {
          field.checked = true
        }
      }
      const missing = group.querySelectorAll('[data-out]')
      if (!soldOut && groups.length === 1 && missing.length === 1 && !group.querySelector('input:checked,option:checked:not([value=""])')) {
        if (missing[0].tagName === 'OPTION') missing[0].selected = true
        else missing[0].checked = true
      }
    }
    sync()
  }

  panel.addEventListener('toggle', () => { if (panel.open) copyChoices() })
  form.addEventListener('change', event => {
    const group = event.target.closest('[data-restock-group]')
    if (group) group.dataset.touched = '1'
    sync()
  })
  result.querySelector('button')?.addEventListener('click', () => {
    result.hidden = true
    form.hidden = false
    form.reset()
    for (const group of groups) delete group.dataset.touched
    copyChoices()
    form.querySelector('select,input:not([type=hidden])')?.focus()
  })
  form.addEventListener('submit', async event => {
    if (event.defaultPrevented) return
    event.preventDefault()
    if (pending || button.disabled) return
    pending = true
    const body = new FormData(form)
    form.inert = true
    try {
      const { json } = await request(browserUrl(form.action), { method:'POST', body, button })
      if (!form.isConnected) return
      if (json?.success) {
        form.hidden = true
        result.querySelector('p').textContent = json.success
        result.hidden = false
        form.reset()
        result.focus()
      } else {
        const errors = json?.error || {}
        showAlert('danger', errors.warning || errors.option || errors.email || errors.agree || form.dataset.failure)
      }
    } finally {
      pending = false
      form.inert = false
      sync()
    }
  })
  if (panel.open) copyChoices()
  else sync()
}
