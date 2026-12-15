// The isolated store serves the installed theme without a Vite hot file.
// Keep its markup and load the same source modules on every storefront route.
export function devAssets(html) {
  if (!html.includes('plain-scripts')) return html

  return html
    .replace(/<link rel="modulepreload" href="[^"]*\/bootstrap\.bundle\.min\.js[^"]*"[^>]*>/, '')
    .replace(/<link href="[^"]*\/(?:fontawesome\.min|theme)\.css[^"]*"[^>]*>/g, '')
    .replace(/<link href="[^"]*\/(?:bootstrap\.min|combined)\.css[^"]*"[^>]*>/,
      '<link rel="stylesheet" href="/node_modules/bootstrap/dist/css/bootstrap.min.css?direct">' +
      '<link rel="stylesheet" href="/node_modules/@fortawesome/fontawesome-free/css/all.min.css?direct">' +
      '<link rel="stylesheet" data-plain-theme href="/src/main.css?direct">')
    .replace(/<script type="module" src="[^"]*\/(?:theme|combined)\.js[^"]*"><\/script>/,
      '<script type="module" src="/@vite/client"></script><script type="module" src="/src/main.js"></script>')
}
