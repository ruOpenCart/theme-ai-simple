try {
  if (localStorage.getItem('ocn-theme') === 'dark') document.documentElement.dataset.bsTheme = 'dark'
} catch {}

document.addEventListener('submit', event => {
  event.preventDefault()
  if (!event.target.matches('form[role="search"]')) return
  const query = event.target.elements.search.value.trim()
  document.querySelector('#search-result').textContent = query ? 'Запрос «' + query + '»' : 'Введите запрос'
})

document.addEventListener('input', event => {
  if (event.target.id !== 'input-email') return
  const invalid = !event.target.validity.valid
  event.target.classList.toggle('is-invalid', invalid)
  event.target.setAttribute('aria-invalid', String(invalid))
  document.querySelector('#error-email').classList.toggle('d-block', invalid)
})
