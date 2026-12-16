// Keep the original OpenCart controls as the only successful form fields.
// Each enhancement owns its listeners and is disposed before an AJAX replacement.
const controls = new WeakMap()
const selector = 'form[data-bs-validate], .ocn-password, [data-ocn-otp], input[data-ocn-date], select[data-ocn-combobox]'

function labels() {
  return document.documentElement.lang.startsWith('ru') ? {
    show: 'Показать пароль', hide: 'Скрыть пароль', calendar: 'Открыть календарь',
    search: 'Поиск по списку', empty: 'Ничего не найдено',
    email: 'Введите адрес электронной почты.', required: 'Заполните поле.',
    agreement: 'Чтобы продолжить регистрацию, подтвердите согласие.',
    consent: 'Подтвердите согласие.', choose: 'Выберите вариант.', check: 'Установите флажок.',
    upload: 'Загрузите файл.', invalid: 'Проверьте значение поля.',
    short: 'Минимальное число символов — ', long: 'Максимальное число символов — ',
    minimum: 'Минимальное значение — ', maximum: 'Максимальное значение — ',
    firstname: 'Введите имя.', lastname: 'Введите фамилию.', telephone: 'Введите номер телефона.', password: 'Введите пароль.',
    mismatch: 'Пароли не совпадают.', code: 'Введите все шесть символов кода.',
    strength: { weak: 'Слабый пароль', fair: 'Средний пароль', good: 'Хороший пароль', strong: 'Надёжный пароль' },
  } : {
    show: 'Show password', hide: 'Hide password', calendar: 'Open calendar',
    search: 'Search options', empty: 'No matches',
    email: 'Enter a valid email address.', required: 'Fill in this field.',
    agreement: 'Please confirm your agreement to continue registration.',
    consent: 'Please confirm your agreement.', choose: 'Select an option.', check: 'Check this box.',
    upload: 'Upload a file.', invalid: 'Check the value of this field.',
    short: 'Minimum number of characters — ', long: 'Maximum number of characters — ',
    minimum: 'Minimum value — ', maximum: 'Maximum value — ',
    firstname: 'Enter your first name.', lastname: 'Enter your last name.', telephone: 'Enter your phone number.', password: 'Enter your password.',
    mismatch: 'Passwords do not match.', code: 'Enter all six characters of the code.',
    strength: { weak: 'Weak password', fair: 'Fair password', good: 'Good password', strong: 'Strong password' },
  }
}

// The user can switch address modes and customer groups without reloading the
// form. Resolve visibility and group membership when validation actually runs.
function activeField(field) {
  if (field.matches(':disabled') || field.readOnly) return false
  if (!field.willValidate && !field.hasAttribute('data-ocn-required-upload')) return false
  const target = formFocusTarget(field)
  return target.getClientRects().length > 0 && getComputedStyle(target).visibility === 'visible'
}

function choiceGroup(field) {
  if (!['checkbox', 'radio'].includes(field.type)) return null
  return field.parentElement.closest('[data-ocn-required-group], [role="radiogroup"], [role="group"][id^="input-"], div[id^="input-"]')
}

function errorNode(field, group) {
  for (const node of [field, group]) {
    if (!node) continue
    const ids = (node.getAttribute('aria-describedby') || '').split(/\s+/)
    if (node.id) ids.push(node.id.replace(/^input-/, 'error-'))
    for (const id of ids) {
      const error = id && document.getElementById(id)
      if (error && error.classList.contains('invalid-feedback')) return error
    }
  }
  return null
}

function messageFor(field, group, text) {
  const explicit = field.dataset.ocnRequiredMessage || group?.dataset.ocnRequiredMessage
  if (field.hasAttribute('data-ocn-required-upload')) return field.value ? '' : explicit || text.upload
  if (group?.hasAttribute('data-ocn-required-group')) {
    const selected = [...group.querySelectorAll('input:checked')].some(activeField)
    return selected ? '' : explicit || text.choose
  }
  if (field.validity.valid) return ''
  if (field.validity.customError) return field.validationMessage
  if (field.type === 'email') return text.email
  if (field.matches('[autocomplete="one-time-code"]')) return text.code
  if (field.validity.valueMissing) {
    if (explicit) return explicit
    if (field.name === 'ocn_consent') return text.consent
    if (field.name === 'agree') return field.closest('#account-register') ? text.agreement : text.consent
    if (field.type === 'checkbox') return text.check
    if (field.type === 'radio' || field.tagName === 'SELECT') return text.choose
    if (['firstname', 'lastname', 'telephone', 'password'].includes(field.name)) return text[field.name]
    return text.required
  }
  if (field.validity.tooShort) return text.short + field.minLength
  if (field.validity.tooLong) return text.long + field.maxLength
  if (field.validity.rangeUnderflow) return text.minimum + field.min
  if (field.validity.rangeOverflow) return text.maximum + field.max
  return field.title || text.invalid
}

let errorIndex = 0

function feedback(field, group, message) {
  let error = errorNode(field, group)
  const target = formFocusTarget(field)
  if (!error && message) {
    error = document.createElement('div')
    error.className = 'invalid-feedback'
    error.id = 'ocn-error-' + ++errorIndex
    const anchor = group || target.closest('.ocn-combobox, .ocn-password, .ocn-date-field, .input-group, label') || target
    anchor.after(error)
  }
  const invalid = Boolean(message)
  if (error) {
    error.textContent = message
    error.classList.toggle('d-block', invalid)
  }
  const fields = group ? [group, ...group.querySelectorAll('input[type="radio"], input[type="checkbox"]')] : [field]
  if (target !== field) fields.push(target)
  for (const node of fields) {
    node.classList.toggle('is-invalid', invalid)
    node.setAttribute('aria-invalid', String(invalid))
    if (error && invalid) {
      const ids = new Set((node.getAttribute('aria-describedby') || '').split(/\s+/).filter(Boolean))
      ids.add(error.id)
      node.setAttribute('aria-describedby', [...ids].join(' '))
    }
  }
  if (group && !invalid) group.querySelectorAll('.form-label.is-invalid').forEach(label => label.classList.remove('is-invalid'))
}

function validation(form, text, signal) {
  // Keep the native constraints and validity state. Native submit validation
  // would block conditional hidden sections before we can skip their controls.
  const previous = form.noValidate
  form.noValidate = true
  const password = form.querySelector('#input-password')
  const confirm = form.querySelector('#input-confirm')
  const guest = form.querySelector('#input-guest')
  const agreement = form.querySelector('#input-register-agree')
  // The address form has the complete country list. After a language switch
  // the restored selection can differ from the address saved on the server.
  if (form.hasAttribute('data-postcode-countries')) {
    const required = new Set(form.dataset.postcodeCountries.split(' ').filter(Boolean))
    const country = form.elements.namedItem('country_id')
    const postcode = form.elements.namedItem('postcode')
    const updatePostcode = () => {
      postcode.required = required.has(country.value)
      postcode.closest('.mb-3').classList.toggle('required', postcode.required)
      if (!postcode.required && !postcode.value) feedback(postcode, null, '')
    }
    country.addEventListener('change', updatePostcode, { signal })
    updatePostcode()
  }
  const sync = () => {
    if (guest && password) password.required = !guest.checked
    if (guest && agreement) agreement.required = !guest.checked
    if (confirm && password) {
      confirm.setCustomValidity(confirm.value && confirm.value !== password.value ? text.mismatch : '')
    }
  }
  const fields = () => [...form.elements].filter(node =>
    node.matches('textarea, select, input:not([type="hidden"]), input[data-ocn-required-upload]') && (node.name || node.id))
  const validate = () => {
    sync()
    const groups = new Set()
    let first
    for (const field of fields()) {
      const group = choiceGroup(field)
      if (groups.has(group)) continue
      const active = activeField(field)
      if (group && active) groups.add(group)
      const message = active ? messageFor(field, group, text) : ''
      if (message || field.classList.contains('is-invalid')) feedback(field, group, message)
      if (!first && message) first = formFocusTarget(field)
    }
    if (!first) return true
    first.focus({ preventScroll: true })
    first.scrollIntoView({ block: 'center' })
    return false
  }
  const update = event => {
    const field = event.target
    if (!field.matches('input, select, textarea') || !field.name && !field.id) return
    sync()
    const group = choiceGroup(field)
    const marked = field.classList.contains('is-invalid') || group?.classList.contains('is-invalid')
    if (marked || (event.type === 'focusout' && field.value && !group && field.type !== 'checkbox' && !field.validity.valid)) {
      if (event.type !== 'focusout' || !marked) feedback(field, group, activeField(field) ? messageFor(field, group, text) : '')
    }
    if (field === password && confirm?.value) feedback(confirm, null, messageFor(confirm, null, text))
    if (event.type === 'change' && (field.type === 'radio' || field.type === 'checkbox')) {
      requestAnimationFrame(() => {
        if (signal.aborted) return
        for (const node of fields()) {
          if (node.classList.contains('is-invalid') && !activeField(node)) feedback(node, choiceGroup(node), '')
        }
      })
    }
  }
  sync()
  for (const field of fields()) {
    if (field.classList.contains('is-invalid') && activeField(field)) {
      const group = choiceGroup(field)
      const message = messageFor(field, group, text)
      if (message) feedback(field, group, message)
    }
  }
  for (const type of ['input', 'change', 'focusout']) form.addEventListener(type, update, { signal })
  form.addEventListener('invalid', event => {
    event.preventDefault()
    const field = event.target
    if (activeField(field)) {
      const group = choiceGroup(field)
      feedback(field, group, messageFor(field, group, text))
    }
  }, { signal, capture: true })
  form.addEventListener('submit', event => {
    if (!event.submitter?.formNoValidate && !validate()) event.preventDefault()
  }, { signal })
  return {
    reset() {
      sync()
      for (const field of fields()) {
        if (field.classList.contains('is-invalid')) feedback(field, choiceGroup(field), '')
      }
    },
    dispose() {
      form.noValidate = previous
      confirm?.setCustomValidity('')
    },
  }
}

function notify(field, value) {
  if (field.value === value) return
  field.value = value
  for (const type of ['input', 'change']) field.dispatchEvent(new Event(type, { bubbles: true }))
}

function password(box, bs, text, signal) {
  const input = box.querySelector('input')
  const button = box.querySelector('.ocn-reveal')
  const meter = box.querySelector('.strength')
  const reveal = visible => {
    input.type = visible ? 'text' : 'password'
    button.title = visible ? text.hide : text.show
    button.setAttribute('aria-label', button.title)
    button.firstElementChild.className = visible ? 'fa-regular fa-eye-slash' : 'fa-regular fa-eye'
  }
  reveal(false)
  button.hidden = false
  button.addEventListener('click', () => reveal(input.type === 'password'), { signal })
  const strength = meter && bs?.Strength?.getOrCreateInstance(meter, { input, messages: text.strength })
  if (strength) meter.hidden = false
  return {
    reset() {
      reveal(false)
      if (strength) input.dispatchEvent(new Event('input'))
    },
    dispose() {
      strength?.dispose()
      button.hidden = true
      reveal(false)
    },
  }
}

function calendar(field, bs, text, signal) {
  if (!bs?.Datepicker || !HTMLElement.prototype.showPopover || field.readOnly) return
  // A separate calendar button avoids Datepicker taking the name from the input.
  // The browser keeps parsing typed dates and serializing them as YYYY-MM-DD.
  const button = document.createElement('button')
  button.type = 'button'
  button.className = 'ocn-calendar'
  button.innerHTML = '<i class="fa-regular fa-calendar" aria-hidden="true"></i>'
  button.setAttribute('aria-label', text.calendar)
  const wrap = document.createElement('div')
  wrap.className = 'ocn-date-field'
  field.before(wrap)
  wrap.append(field, button)
  let picker
  const restore = () => wrap.replaceWith(field)
  try {
    picker = new bs.Datepicker(button, {
      locale: document.documentElement.lang || 'default',
      displayElement: false, placement: 'auto',
      dateMin: field.min || null, dateMax: field.max || null,
      selectedDates: field.value ? [field.value] : [],
    })
  } catch {
    restore()
    return
  }
  const sync = () => {
    button.disabled = field.disabled || field.readOnly
    if ((picker.getSelectedDates()[0] || '') !== field.value) picker.setSelectedDates(field.value ? [field.value] : [])
  }
  button.addEventListener('change.bs.datepicker', e => notify(field, e.dates[0] || ''), { signal })
  field.addEventListener('change', sync, { signal })
  const observer = new MutationObserver(sync)
  observer.observe(field, { attributes: true, attributeFilter: ['disabled', 'readonly', 'value'] })
  sync()
  return { reset: sync, dispose() { observer.disconnect(); picker.dispose(); restore() } }
}

function combobox(field, bs, text, signal) {
  if (!bs?.Combobox || !HTMLElement.prototype.showPopover || field.multiple) return
  const wrap = document.createElement('div')
  wrap.className = 'ocn-combobox'
  wrap.innerHTML = `<button type="button" class="form-control combobox-toggle" data-bs-toggle="combobox" aria-expanded="false">
      <span class="combobox-value"></span><i class="fa-solid fa-chevron-down combobox-caret" aria-hidden="true"></i>
    </button>
    <div class="menu">
      <div class="combobox-search"><input type="search" class="form-control combobox-search-input" autocomplete="off"/></div>
      <div class="combobox-no-results d-none"></div>
    </div>`
  const toggle = wrap.querySelector('button')
  const menu = wrap.querySelector('.menu')
  const search = menu.querySelector('input')
  search.placeholder = text.search
  search.setAttribute('aria-label', text.search)
  menu.lastElementChild.textContent = text.empty
  const label = field.labels?.[0]
  const title = field.getAttribute('aria-label') || label?.textContent.trim()
  field.after(wrap)
  const render = () => {
    menu.querySelectorAll('.menu-item').forEach(item => item.remove())
    const items = document.createDocumentFragment()
    for (const option of field.options) {
      const item = document.createElement('button')
      item.type = 'button'
      item.className = 'menu-item'
      item.classList.toggle('selected', option.selected)
      item.dataset.bsValue = option.value
      item.disabled = option.matches(':disabled')
      item.textContent = option.label
      items.append(item)
    }
    menu.append(items)
  }
  render()
  let combo
  try {
    combo = new bs.Combobox(toggle, { search: true, searchNormalize: true })
  } catch {
    wrap.remove()
    return
  }
  const sync = () => {
    toggle.disabled = field.disabled
    toggle.classList.toggle('is-invalid', field.classList.contains('is-invalid'))
    if (title) toggle.setAttribute('aria-label', [title, field.selectedOptions[0]?.label].filter(Boolean).join(' — '))
    for (const attr of ['aria-invalid', 'aria-describedby', 'aria-required']) {
      if (field.hasAttribute(attr)) toggle.setAttribute(attr, field.getAttribute(attr))
      else toggle.removeAttribute(attr)
    }
  }
  const update = () => {
    for (const [index, item] of menu.querySelectorAll('.menu-item').entries()) {
      item.classList.toggle('selected', index === field.selectedIndex)
    }
    combo.update()
    sync()
  }
  const observer = new MutationObserver(records => {
    if (records.some(record => record.type === 'childList' || record.target !== field)) {
      render()
      update()
    } else sync()
  })
  const oldTab = field.getAttribute('tabindex')
  field.classList.add('ocn-native-select')
  field.tabIndex = -1
  field.setAttribute('aria-hidden', 'true')
  field.addEventListener('focus', () => toggle.focus(), { signal })
  field.addEventListener('change', () => {
    // Calling update during Bootstrap's selection event would cancel its close and focus step.
    if (combo.getValues()[0] === field.value) sync()
    else update()
  }, { signal })
  search.addEventListener('keydown', event => {
    if (event.key !== 'Enter' || event.isComposing) return
    event.preventDefault()
    const first = [...menu.querySelectorAll('.menu-item:enabled')].find(item => item.getClientRects().length)
    first?.click()
  }, { signal })
  toggle.addEventListener('change.bs.combobox', e => notify(field, e.value), { signal })
  observer.observe(field, {
    childList: true, subtree: true, attributes: true,
    attributeFilter: ['disabled', 'class', 'aria-invalid', 'aria-describedby', 'aria-required', 'selected', 'value'],
  })
  sync()
  return {
    toggle, reset: update,
    dispose() {
      observer.disconnect()
      combo.dispose()
      wrap.remove()
      field.classList.remove('ocn-native-select')
      field.removeAttribute('aria-hidden')
      if (oldTab === null) field.removeAttribute('tabindex')
      else field.setAttribute('tabindex', oldTab)
    },
  }
}

export function uploadFeedback(field, message) {
  feedback(field, null, message)
}

export function formFocusTarget(field) {
  if (field.type === 'hidden' && field.id) {
    return field.form?.querySelector('[data-oc-target="#' + CSS.escape(field.id) + '"]') || field
  }
  return controls.get(field)?.toggle || field
}

export function initForms(root = document) {
  const bs = window.bootstrap
  const text = labels()
  for (const element of root.querySelectorAll(selector)) {
    if (controls.has(element)) continue
    const controller = new AbortController()
    const { signal } = controller
    let control
    if (element.matches('form')) control = validation(element, text, signal)
    else if (element.matches('.ocn-password')) control = password(element, bs, text, signal)
    else if (element.matches('[data-ocn-otp]')) control = bs?.OtpInput?.getOrCreateInstance(element, { type: element.dataset.ocnOtp })
    else if (element.matches('select')) control = combobox(element, bs, text, signal)
    else control = calendar(element, bs, text, signal)
    if (!control) continue
    controls.set(element, { toggle: control.toggle, dispose() { controller.abort(); control.dispose() } })
    const form = element.closest('form')
    if (form && control.reset) form.addEventListener('reset', () => {
      setTimeout(() => { if (!signal.aborted) control.reset() })
    }, { signal })
  }
}

export function disposeForms(root) {
  for (const element of root.querySelectorAll(selector)) {
    controls.get(element)?.dispose()
    controls.delete(element)
  }
}
