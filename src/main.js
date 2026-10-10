globalThis.plainTheme = globalThis.plainTheme || {}

if (import.meta.hot) {
  import.meta.hot.on('plain:theme-css', (data) => {
    const link = document.querySelector('link[data-plain-theme]')

    if (!(link instanceof HTMLLinkElement) || !data || data.v == null) {
      return
    }

    const url = new URL(link.href, window.location.href)
    url.searchParams.set('v', String(data.v))
    link.href = url.toString()
  })
}
