// Prefer the merchant's image. Only add a dot for a recognised colour or a hex code.
const tones = new Map([
  ['#20232b', 'чёрный', 'black'], ['#fff', 'белый', 'white'],
  ['#858b94', 'серый', 'grey', 'gray'], ['#b6becb', 'серебристый', 'серебро', 'silver'],
  ['#d5333f', 'красный', 'red'], ['#86233e', 'бордовый', 'burgundy'],
  ['#e38caa', 'розовый', 'pink'], ['#e87e24', 'оранжевый', 'orange'],
  ['#f9cb29', 'жёлтый', 'yellow'], ['#cca34f', 'золотой', 'золото', 'gold'],
  ['#e3d3b7', 'бежевый', 'beige'], ['#805038', 'коричневый', 'brown'],
  ['#269358', 'зелёный', 'green'], ['#12b4b3', 'бирюзовый', 'turquoise'],
  ['#68bdeb', 'голубой', 'light blue'], ['#245bce', 'синий', 'blue'],
  ['#172e58', 'тёмно-синий', 'navy', 'dark blue'], ['#8744c0', 'фиолетовый', 'purple']
].flatMap(([tone, ...names]) => names.map(name => [name.replaceAll('ё', 'е'), tone])))

function addTone(label) {
  if (label.querySelector('img')) return
  const name = label.querySelector('[data-ocn-option-label]').textContent.trim().toLowerCase().replaceAll('ё', 'е')
  const tone = tones.get(name) || (/^#(?:[a-f\d]{3}|[a-f\d]{6})$/.test(name) && name)
  if (!tone) return
  const dot = document.createElement('span')
  dot.className = 'ocn-choice-tone'
  dot.setAttribute('aria-hidden', 'true')
  dot.style.backgroundColor = tone
  label.prepend(dot)
}

export function initItemOptions() {
  const ru = document.documentElement.lang.startsWith('ru')
  for (const group of document.querySelectorAll('#product-info #form-product [data-choice-kind]')) {
    if (group.querySelector('.ocn-choice-clear')) continue
    if (group.dataset.choiceKind === 'color') {
      group.querySelectorAll('.ocn-option-choices label').forEach(addTone)
    }

    const clear = document.createElement('button')
    clear.type = 'button'
    clear.className = 'ocn-choice-clear'
    clear.textContent = ru ? 'Сбросить' : 'Clear'
    const heading = group.querySelector('.ocn-choice-heading')
    clear.setAttribute('aria-label', clear.textContent + ' · ' + heading.querySelector('.form-label').textContent)
    heading.append(clear)
    clear.addEventListener('click', () => {
      const selected = group.querySelector('input:checked')
      if (!selected) return
      selected.checked = false
      selected.focus({ preventScroll: true })
      // Keep the quote, sticky purchase bar and validation in sync with native changes.
      selected.dispatchEvent(new Event('input', { bubbles: true }))
      selected.dispatchEvent(new Event('change', { bubbles: true }))
    })
  }
}
