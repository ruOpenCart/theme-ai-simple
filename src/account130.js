// Repeat sequentially so that two cart writes never race in a customer's session.
// Files and personalised options cannot be recovered from OpenCart's truncated history.
export async function repeatOrder(forms, add) {
  let added = 0
  for (const form of forms) {
    if (form.dataset.repeatRow !== 'auto') continue
    const result = await add(form)
    // An interrupted request may already have added the line. Never retry silently.
    if (!result) {
      form.dataset.repeatRow = 'uncertain'
      break
    }
    if (result.success && !result.error) {
      form.dataset.repeatRow = 'added'
      added++
    } else {
      form.dataset.repeatRow = 'manual'
    }
  }
  return added
}

const russian = () => document.documentElement.lang.startsWith('ru')

export function initAccountTools(api) {
  // Disabled controls are omitted from FormData during an asynchronous zone refresh.
  document.addEventListener('submit', event => {
    const form = event.target
    if (form.id !== 'form-address' || !form.querySelector('#input-country:disabled, #input-zone:disabled')) return
    event.preventDefault()
    api.showAlert('danger', russian()
      ? 'Дождитесь загрузки регионов, проверьте выбранный регион и отправьте форму ещё раз.'
      : 'Wait for the regions to load, check your selection and submit again.')
  }, true)

  document.addEventListener('input', ({ target }) => {
    if (target.matches('[data-order-filter]')) {
      for (const row of target.closest('#account-order').querySelectorAll('[data-order-status]')) {
        row.hidden = !!target.value && row.dataset.orderStatus !== target.value
      }
    }
    if (target.matches('[data-address-filter]')) {
      const list = target.closest('#address')
      const term = target.value.trim().toLowerCase()
      for (const row of list.querySelectorAll('.ocn-address-card')) {
        row.hidden = !row.querySelector('address').innerText.toLowerCase().includes(term)
      }
      list.querySelector('[data-address-empty]').hidden = !!list.querySelector('.ocn-address-card:not([hidden])')
    }
  })
  document.addEventListener('click', event => {
    const remove = event.target.closest('[data-address-delete]')
    if (remove && !window.confirm(remove.dataset.addressDelete)) {
      event.preventDefault()
      event.stopImmediatePropagation()
    }
  }, true)
  document.addEventListener('click', event => {
    const button = event.target.closest('[data-repeat-order]')
    if (!button) return
    const panel = button.closest('#account-order')
    const forms = [...panel.querySelectorAll('form[data-repeat-row]')]
    api.chain(async () => {
      const ru = russian()
      const total = await repeatOrder(forms, async form => {
        const response = await api.request(api.route('checkout/cart.add'), {
          method: 'POST', body: new URLSearchParams(new FormData(form)), silent: true
        })
        return response.json
      })
      for (const form of forms) {
        const added = form.dataset.repeatRow === 'added'
        const result = form.parentElement.querySelector('[data-repeat-result]')
        result.classList.add(added ? 'text-success' : 'text-danger')
        result.textContent = added ? (ru ? 'В корзине' : 'In cart') : (ru ? 'Проверьте товар и опции' : 'Check product and options')
      }
      const uncertain = forms.some(form => form.dataset.repeatRow === 'uncertain')
      const message = uncertain
        ? (ru ? 'Связь прервалась. Проверьте состав корзины.' : 'Connection interrupted. Check your cart.')
        : (ru ? 'Добавлено позиций' : 'Lines added') + ' ' + total + ' / ' + forms.length
      const summary = panel.querySelector('[data-repeat-summary]')
      summary.textContent = message
      summary.tabIndex = -1
      summary.focus()
      button.hidden = true
      api.showAlert(total === forms.length ? 'success' : 'danger', message)
      await api.refreshCart(null, true)
    }, button, panel.querySelector('.ocn-record-table'))
  })
}
