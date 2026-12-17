const bound = new WeakSet()

export function initProductQuestions(browserUrl, showAlert) {
  const form = document.getElementById('form-question')
  if (!form || bound.has(form)) return
  bound.add(form)
  const submit = form.querySelector('button[type="submit"]')
  const panel = form.closest('[data-ocn-questions]')
  const result = panel.querySelector('[data-question-result]')
  form.addEventListener('submit', async event => {
    if (event.defaultPrevented) return
    event.preventDefault()
    if (submit.disabled) return
    submit.disabled = true
    form.setAttribute('aria-busy', 'true')
    try {
      const response = await fetch(browserUrl(form.action), {
        method: 'POST',
        body: new FormData(form),
        headers: { 'X-Requested-With': 'XMLHttpRequest' }
      })
      if (!response.ok) throw new Error()
      const json = await response.json()
      if (!form.isConnected) return
      if (!json.success) {
        showAlert('danger', json.error || form.dataset.failure)
        form.elements.question.focus()
        return
      }
      form.closest('details').remove()
      panel.querySelector('.ocn-question-empty')?.remove()
      result.textContent = json.success
      result.hidden = false
      result.focus()
    } catch {
      if (form.isConnected) showAlert('danger', form.dataset.failure)
    } finally {
      form.removeAttribute('aria-busy')
      submit.disabled = false
    }
  })
}
