const selector = '#form-product [data-ocn-remove-product]'

// Options and subscriptions can put the same product on several cart lines.
function productLines(button) {
  return [...document.querySelectorAll('#cart form[data-ocn-cart-product]')]
    .filter(form => form.dataset.ocnCartProduct === button.dataset.ocnRemoveProduct)
}

function isRussian() {
  return document.documentElement.lang.startsWith('ru')
}

export function syncCartProduct() {
  const button = document.querySelector(selector)
  if (!button) return

  const lines = productLines(button)
  button.hidden = !lines.length
  if (button.hidden) return

  const quantity = lines.reduce((sum, line) => sum + Number(line.dataset.ocnCartQuantity), 0)
  const variants = lines.length > 1
  const label = isRussian()
    ? (variants ? 'Удалить все варианты из корзины' : 'Удалить из корзины')
    : (variants ? 'Remove all variants from cart' : 'Remove from cart')
  button.title = label + ' (' + quantity + ')'
  button.setAttribute('aria-label', button.title)
  button.querySelector('.ocn-cart-product-label').textContent = isRussian() ? 'Удалить' : 'Remove'
  button.querySelector('.ocn-cart-product-count').textContent = quantity
}

export function initCartProduct({ chain, request, refreshCart, showAlert }) {
  document.addEventListener('click', event => {
    const button = event.target.closest(selector)
    if (!button || button.disabled) return

    const restoreFocus = document.activeElement === button
    button.disabled = true
    button.setAttribute('aria-busy', 'true')
    chain(async () => {
      try {
        // Re-read keys after previous queued edits have refreshed the drawer.
        if (!button.isConnected) return
        const lines = productLines(button)
        if (!lines.length) return

        let success
        let failed = false
        for (const form of lines) {
          const key = form.elements.namedItem('key').value
          const { json } = await request(form.action, {
            method: 'POST',
            body: new URLSearchParams({ key }),
          })
          if (json?.success) success = json.success
          else failed = true
        }

        await refreshCart()
        if (failed || !button.hidden) {
          showAlert('danger', isRussian()
            ? 'Не удалось удалить все позиции этого товара. Проверьте корзину.'
            : 'Some items could not be removed. Please check your cart.')
        } else {
          showAlert('success', success)
        }
      } finally {
        button.disabled = false
        button.removeAttribute('aria-busy')
        if (restoreFocus && button.isConnected && document.activeElement === document.body) {
          const target = button.hidden ? document.getElementById('button-cart') : button
          target?.focus({ preventScroll: true })
        }
      }
    })
  })
}
