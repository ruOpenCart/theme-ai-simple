// Keep a single notification so repeated cart updates never cover the screen.
export function clearNotices() {
  const toast = document.querySelector('#ocn-notices .toast')
  if (!toast) return
  toast.remove()
  // Let Bootstrap finish any pending show/hide transition before disposal.
  if (toast.classList.contains('show')) bootstrap.Toast.getInstance(toast)?.hide()
}

export function notifyStore(kind, message, closeLabel) {
  const host = document.getElementById('ocn-notices')
  if (!host) return
  clearNotices()
  const ru = document.documentElement.lang.startsWith('ru')
  const toast = document.createElement('div')
  toast.className = 'toast ocn-notice'
  const body = document.createElement('div')
  body.className = 'ocn-notice-body'
  body.innerHTML = message

  // OpenCart's guest wishlist response includes login and registration links,
  // even when SEO URLs are enabled. Preserve the URLs supplied by the store.
  const links = body.querySelectorAll('a[href]')
  const guest = kind === 'wishlist' && links.length >= 2
  const error = !guest && kind !== 'success'
  if (guest || error) toast.classList.add('ocn-notice-danger')
  toast.setAttribute('role', error ? 'alert' : 'status')
  const icon = document.createElement('i')
  icon.className = guest ? 'fa-regular fa-heart' : error ? 'fa-solid fa-circle-exclamation' : 'fa-solid fa-circle-check'
  icon.setAttribute('aria-hidden', 'true')
  if (guest) {
    const title = document.createElement('strong')
    title.textContent = ru ? 'Войдите, чтобы сохранить товар' : 'Sign in to save this item'
    const actions = document.createElement('div')
    actions.className = 'ocn-notice-actions'
    const [login, register] = links
    login.textContent = ru ? 'Войти' : 'Sign in'
    register.textContent = ru ? 'Создать аккаунт' : 'Create account'
    actions.append(login, register)
    body.replaceChildren(title, actions)
  }
  const close = document.createElement('button')
  close.type = 'button'
  close.className = 'btn-close'
  close.dataset.bsDismiss = 'toast'
  close.setAttribute('aria-label', closeLabel)
  toast.append(icon, body, close)
  host.append(toast)
  const instance = new bootstrap.Toast(toast, { delay: guest ? 12000 : error ? 9000 : 5000 })
  toast.addEventListener('hidden.bs.toast', () => {
    toast.remove()
    instance.dispose()
  }, { once: true })
  instance.show()
}
