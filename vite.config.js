import fs from 'node:fs'
import http from 'node:http'
import path from 'node:path'
import zlib from 'node:zlib'
import { fileURLToPath } from 'node:url'
import { defineConfig } from 'vite'
import liveReload from 'vite-plugin-live-reload'
import { devAssets } from './dev-assets.js'

const themeRoot = path.dirname(fileURLToPath(import.meta.url))
const packageRoot = path.join(themeRoot, 'ocn_theme_ai_simple.ocmod')
const uploadRoot = path.resolve(themeRoot, '../../upload/extension/ocn_theme_ai_simple')
const port = Number(process.env.OCN_DEV_PORT || 5173)
// Use the effective server port even when the CLI overrides server.port.
function frontendOrigin(server) {
  return 'http://localhost:' + server.config.server.port
}
const bootstrapModule = 'bootstrap/dist/js/bootstrap.bundle.min.js'
const hotFile = path.join(packageRoot, 'hot')
const uploadHotFile = path.join(uploadRoot, 'hot')
const assetsFile = path.join(packageRoot, 'assets.json')
const devFile = path.join(packageRoot, 'dev.json')
const mainCss = path.join(themeRoot, 'src', 'main.css')
const mainJs = path.join(themeRoot, 'src', 'main.js')

const splitFiles = [
  'assets.json',
  'palettes.json',
  'admin/view/javascript/palette.js',
  'catalog/view/javascript/appearance.js',
  'catalog/view/stylesheet/bootstrap.min.css',
  'catalog/view/stylesheet/fontawesome.min.css',
  'catalog/view/stylesheet/photoswipe.css',
  'catalog/view/stylesheet/theme.css',
  'catalog/view/stylesheet/typefaces.css',
  'catalog/view/javascript/bootstrap.bundle.min.js',
  'catalog/view/javascript/photoswipe.umd.min.js',
  'catalog/view/javascript/photoswipe-lightbox.umd.min.js',
  'catalog/view/javascript/theme.js',
  'catalog/view/javascript/store.js',
]

const combinedFiles = [
  'catalog/view/stylesheet/combined.css',
  'catalog/view/javascript/combined.js',
]

function readPackageVersions() {
  const pkg = JSON.parse(fs.readFileSync(path.join(themeRoot, 'package.json'), 'utf8'))

  return {
    bootstrap: String(pkg.dependencies.bootstrap),
    fontawesome: String(pkg.dependencies['@fortawesome/fontawesome-free']),
    photoswipe: String(pkg.dependencies.photoswipe),
  }
}

function linkTree(sourceDir, destDir) {
  if (!fs.existsSync(sourceDir)) {
    return
  }

  for (const entry of fs.readdirSync(sourceDir, { withFileTypes: true })) {
    const source = path.join(sourceDir, entry.name)
    const dest = path.join(destDir, entry.name)

    if (entry.isDirectory()) {
      linkTree(source, dest)
      continue
    }

    ensureHardlink(source, dest)
  }
}

function copyTree(sourceDir, destDir) {
  fs.mkdirSync(destDir, { recursive: true })

  for (const entry of fs.readdirSync(sourceDir, { withFileTypes: true })) {
    const source = path.join(sourceDir, entry.name)
    const dest = path.join(destDir, entry.name)

    if (entry.isDirectory()) {
      copyTree(source, dest)
      continue
    }

    if (entry.name.endsWith('.map')) {
      continue
    }

    fs.copyFileSync(source, dest)
  }
}

function ensureHardlink(source, dest) {
  if (!fs.existsSync(source) || !fs.existsSync(path.dirname(uploadRoot))) {
    return
  }

  fs.mkdirSync(path.dirname(dest), { recursive: true })

  if (fs.existsSync(dest)) {
    const left = fs.statSync(source)
    const right = fs.statSync(dest)

    if (left.ino === right.ino && left.dev === right.dev) {
      return
    }

    fs.rmSync(dest, { force: true })
  }

  fs.linkSync(source, dest)
}

function writeJson(file, data) {
  fs.writeFileSync(file, JSON.stringify(data))
  ensureHardlink(file, path.join(uploadRoot, path.basename(file)))
}

function writeAssetsJson() {
  writeJson(assetsFile, readPackageVersions())
}

function stamp(file) {
  return String(Math.trunc(fs.statSync(file).mtimeMs))
}

function writeDevJson() {
  writeJson(devFile, {
    css: stamp(mainCss),
    js: stamp(mainJs),
  })
}

function removeOldBundle() {
  const relatives = [
    'catalog/view/stylesheet/plain.css',
    'catalog/view/javascript/plain.js',
    'catalog/view/stylesheet/fonts',
  ]

  for (const relative of relatives) {
    fs.rmSync(path.join(packageRoot, relative), { recursive: true, force: true })
    fs.rmSync(path.join(uploadRoot, relative), { recursive: true, force: true })
  }
}

// Ship local variable fonts with their OFL notices. Keep Fontsource's unicode ranges
// so an English storefront does not download every available subset.
function publishTypefaces(modules) {
  const fonts = path.join(packageRoot, 'catalog/view/webfonts')
  const styles = []
  for (const family of ['golos-text', 'manrope', 'lora']) {
    const source = path.join(modules, '@fontsource-variable', family)
    const license = fs.readFileSync(path.join(source, 'LICENSE'), 'utf8')
    fs.writeFileSync(path.join(fonts, family + '-OFL.txt'), license.replace(/[ \t]+$/gm, ''))
    const css = fs.readFileSync(path.join(source, 'index.css'), 'utf8')
    for (const face of css.match(/@font-face\s*\{[^}]+\}/g)) {
      const name = face.match(/\.\/files\/([\w-]+\.woff2)/)[1]
      fs.copyFileSync(path.join(source, 'files', name), path.join(fonts, name))
      styles.push(face.replace('./files/', '../webfonts/'))
    }
  }
  styles.push(fs.readFileSync(path.join(themeRoot, 'src/typefaces.css'), 'utf8'))
  fs.writeFileSync(path.join(packageRoot, 'catalog/view/stylesheet/typefaces.css'), styles.join('\n'))
}

function publishPackages() {
  const modules = path.join(themeRoot, 'node_modules')

  fs.copyFileSync(
    path.join(modules, 'bootstrap/dist/css/bootstrap.min.css'),
    path.join(packageRoot, 'catalog/view/stylesheet/bootstrap.min.css'),
  )
  fs.copyFileSync(
    path.join(modules, 'bootstrap/dist/js/bootstrap.bundle.min.js'),
    path.join(packageRoot, 'catalog/view/javascript/bootstrap.bundle.min.js'),
  )
  fs.copyFileSync(
    path.join(modules, '@fortawesome/fontawesome-free/css/all.min.css'),
    path.join(packageRoot, 'catalog/view/stylesheet/fontawesome.min.css'),
  )
  fs.copyFileSync(
    path.join(modules, 'photoswipe/dist/photoswipe.css'),
    path.join(packageRoot, 'catalog/view/stylesheet/photoswipe.css'),
  )
  fs.copyFileSync(
    path.join(modules, 'photoswipe/dist/umd/photoswipe.umd.min.js'),
    path.join(packageRoot, 'catalog/view/javascript/photoswipe.umd.min.js'),
  )
  fs.copyFileSync(
    path.join(modules, 'photoswipe/dist/umd/photoswipe-lightbox.umd.min.js'),
    path.join(packageRoot, 'catalog/view/javascript/photoswipe-lightbox.umd.min.js'),
  )
  copyTree(
    path.join(modules, '@fortawesome/fontawesome-free/webfonts'),
    path.join(packageRoot, 'catalog/view/webfonts'),
  )
  publishTypefaces(modules)
  writeAssetsJson()
  removeOldBundle()

  for (const relative of [...splitFiles, ...combinedFiles]) {
    ensureHardlink(path.join(packageRoot, relative), path.join(uploadRoot, relative))
  }

  linkTree(
    path.join(packageRoot, 'catalog/view/webfonts'),
    path.join(uploadRoot, 'catalog/view/webfonts'),
  )
}

function themeFiles() {
  let hotRemoved = false

  const removeHot = () => {
    if (hotRemoved) {
      return
    }

    hotRemoved = true
    fs.rmSync(hotFile, { force: true })
    fs.rmSync(uploadHotFile, { force: true })
  }

  const writeHot = (server) => {
    hotRemoved = false
    fs.writeFileSync(hotFile, frontendOrigin(server))
    ensureHardlink(hotFile, uploadHotFile)
    writeAssetsJson()
    writeDevJson()
  }

  return {
    name: 'ocn-theme-files',
    configureServer(server) {
      writeHot(server)
      const attach = () => {
        server.httpServer?.on('close', removeHot)
      }
      attach()
      process.on('exit', removeHot)
      process.on('SIGINT', () => {
        removeHot()
        process.exit(0)
      })
      process.on('SIGTERM', () => {
        removeHot()
        process.exit(0)
      })
      return attach
    },
    closeBundle() {
      publishPackages()
    },
  }
}

function themeCssHmr(publish) {
  return {
    name: 'plain-theme-css-hmr',
    apply: 'serve',
    configureServer(server) {
      // A failed @import can stay unresolved even after the new file appears.
      // Recreate the CSS resolver on additions only, keeping HMR for edits.
      let timer
      server.watcher.on('add', source => {
        const file = path.normalize(source)
        if (path.dirname(file) !== path.dirname(mainCss) || !file.endsWith('.css')) return
        clearTimeout(timer)
        timer = setTimeout(() => server.restart(), 150)
      })
      server.httpServer?.once('close', () => clearTimeout(timer))
    },
    handleHotUpdate(ctx) {
      const file = path.normalize(ctx.file)

      if (file === path.normalize(mainJs)) {
        if (publish) writeDevJson()
        return
      }

      if (path.dirname(file) !== path.dirname(mainCss) || !file.endsWith('.css')) {
        return
      }

      if (publish) writeDevJson()
      ctx.server.ws.send({
        type: 'custom',
        event: 'plain:theme-css',
        data: { v: stamp(file) },
      })

      return []
    },
  }
}

function vendorPath(pathname) {
  const modules = path.join(themeRoot, 'node_modules')
  const map = {
    '/node_modules/bootstrap/dist/css/bootstrap.min.css': path.join(modules, 'bootstrap/dist/css/bootstrap.min.css'),
    '/node_modules/bootstrap/dist/js/bootstrap.bundle.min.js': path.join(modules, 'bootstrap/dist/js/bootstrap.bundle.min.js'),
    '/node_modules/@fortawesome/fontawesome-free/css/all.min.css': path.join(modules, '@fortawesome/fontawesome-free/css/all.min.css'),
    '/node_modules/photoswipe/dist/photoswipe.css': path.join(modules, 'photoswipe/dist/photoswipe.css'),
    '/node_modules/photoswipe/dist/umd/photoswipe.umd.min.js': path.join(modules, 'photoswipe/dist/umd/photoswipe.umd.min.js'),
    '/node_modules/photoswipe/dist/umd/photoswipe-lightbox.umd.min.js': path.join(modules, 'photoswipe/dist/umd/photoswipe-lightbox.umd.min.js'),
  }

  if (map[pathname]) {
    return map[pathname]
  }

  const prefix = '/node_modules/@fortawesome/fontawesome-free/webfonts/'

  if (!pathname.startsWith(prefix)) {
    return ''
  }

  const name = pathname.slice(prefix.length)

  if (name === '' || name.includes('..') || name.includes('/') || name.includes('\\')) {
    return ''
  }

  return path.join(modules, '@fortawesome/fontawesome-free/webfonts', name)
}

function cssContentType(value) {
  const text = Array.isArray(value) ? value.map(String).join(', ') : String(value)
  const trimmed = text.trim()

  if (!/^text\/css\b/i.test(trimmed) || /charset\s*=/i.test(trimmed)) {
    return value
  }

  const next = trimmed + '; charset=utf-8'

  return Array.isArray(value) ? [next] : next
}

function patchCssCharset(res) {
  const setHeader = res.setHeader
  const writeHead = res.writeHead

  res.setHeader = function (name, value) {
    if (String(name).toLowerCase() === 'content-type') {
      return setHeader.call(this, name, cssContentType(value))
    }

    return setHeader.apply(this, arguments)
  }

  res.writeHead = function (statusCode, statusMessage, headers) {
    if (statusMessage !== undefined && typeof statusMessage === 'object') {
      headers = statusMessage
      statusMessage = undefined
    }

    if (headers) {
      for (const key of Object.keys(headers)) {
        if (key.toLowerCase() === 'content-type') {
          headers[key] = cssContentType(headers[key])
        }
      }
    }

    if (statusMessage === undefined) {
      return writeHead.call(this, statusCode, headers)
    }

    return writeHead.call(this, statusCode, statusMessage, headers)
  }
}

function cssCharset() {
  return {
    name: 'plain-css-charset',
    apply: 'serve',
    configureServer(server) {
      server.middlewares.use((req, res, next) => {
        const pathname = (req.url || '/').split('?')[0]

        if (pathname.endsWith('.css')) {
          patchCssCharset(res)
        }

        next()
      })
    },
  }
}

function contentType(file) {
  if (file.endsWith('.css')) {
    return 'text/css; charset=utf-8'
  }

  if (file.endsWith('.js')) {
    return 'text/javascript; charset=utf-8'
  }

  if (file.endsWith('.woff2')) {
    return 'font/woff2'
  }

  return 'application/octet-stream'
}

function vendorFiles() {
  return {
    name: 'plain-vendor-files',
    apply: 'serve',
    configureServer(server) {
      server.middlewares.use((req, res, next) => {
        let pathname = (req.url || '/').split('?')[0]

        try {
          pathname = decodeURIComponent(pathname)
        } catch {
          next()
          return
        }

        const file = vendorPath(pathname)

        if (file === '' || !fs.existsSync(file) || !fs.statSync(file).isFile()) {
          next()
          return
        }

        const body = fs.readFileSync(file)
        res.setHeader('Content-Type', contentType(file))
        res.setHeader('Cache-Control', 'no-cache')
        res.setHeader('Content-Length', String(body.length))
        res.end(body)
      })
    },
  }
}

function isViteAsset(url) {
  const pathname = url.split('?')[0]

  return pathname.startsWith('/@')
    || pathname.startsWith('/__vite')
    || pathname === '/src'
    || pathname.startsWith('/src/')
    || pathname === '/node_modules'
    || pathname.startsWith('/node_modules/')
}

function phpProxy({ upstream = 'http://localhost:8088', transform } = {}) {
  if (process.env.OCN_DOCKER_SERVICE && !['opencart', 'theme-shop'].includes(process.env.OCN_DOCKER_SERVICE)) {
    throw new Error('Unknown local Docker storefront')
  }
  const store = new URL(upstream)
  if (store.protocol !== 'http:' || !['localhost', '127.0.0.1'].includes(store.hostname)) {
    throw new Error('OCN_STORE_ORIGIN must point to a local HTTP store')
  }
  return {
    name: 'ocn-php-proxy',
    configureServer(server) {
      server.middlewares.use((req, res, next) => {
        const url = req.url || '/'

        if (url === '/__ocn-loading-demo.svg' && fs.existsSync(path.join(themeRoot, 'build', 'slow-catalog'))) {
          setTimeout(() => {
            if (res.destroyed) return
            res.writeHead(200, { 'Content-Type': 'image/svg+xml', 'Cache-Control': 'no-store' })
            res.end('<svg xmlns="http://www.w3.org/2000/svg" width="1" height="1"/>')
          }, 2000)
          return
        }

        if (isViteAsset(url)) {
          next()
          return
        }

        proxyStore(req, res, store, frontendOrigin(server), transform)
      })
    },
  }
}

function proxyStore(req, res, store, origin, transform) {
  const storeOrigin = store.origin
  const headers = { ...req.headers, host: store.host }
  delete headers['accept-encoding']

  const proxyReq = http.request({
    hostname: process.env.OCN_DOCKER_SERVICE || '127.0.0.1',
    port: process.env.OCN_DOCKER_SERVICE ? 80 : store.port || 80,
    method: req.method,
    path: req.url,
    headers,
  }, (proxyRes) => {
    const chunks = []

    proxyRes.on('data', (chunk) => {
      chunks.push(chunk)
    })

    proxyRes.on('end', () => {
      if (res.writableEnded) {
        return
      }

      const status = proxyRes.statusCode || 502
      const responseHeaders = { ...proxyRes.headers }
      let body = Buffer.concat(chunks)

      if (responseHeaders.location) {
        responseHeaders.location = String(responseHeaders.location).replaceAll(storeOrigin, origin)
      }

      const type = String(responseHeaders['content-type'] || '')
      const demo = req.method === 'GET' && status === 200 && type.includes('text/html') &&
        fs.existsSync(path.join(themeRoot, 'build', 'slow-catalog'))
      const url = demo && new URL(req.url, storeOrigin)
      const storefront = demo && req.headers['sec-fetch-dest'] === 'document' &&
        !url.pathname.startsWith('/admin/') && !responseHeaders['content-disposition']
      const preview = storefront && url.searchParams.get('ocn_preview')
      const navigation = storefront && !preview && req.headers.referer &&
        req.headers['sec-fetch-site'] === 'same-origin'

      if (type.includes('text/html')) {
        body = decodeBody(body, responseHeaders)
        let html = body.toString('utf8')
        html = html.replaceAll(storeOrigin, origin)

        if (transform) {
          html = transform(html)
        }

        if (['bar', 'block', 'overlay', 'none'].includes(preview)) {
          html = html.replace(/(<body\b[^>]*data-ocn-loading-mode=")[^"]*"/i, '$1' + preview + '"')
          responseHeaders['cache-control'] = 'no-store'
        }

        // Hold window.load without blocking rendering or delaying the document.
        if (storefront && !navigation && html.includes('data-ocn-loading-mode=')) {
          html = html.replace('</body>', '<img src="/__ocn-loading-demo.svg" alt="" width="1" height="1" hidden></body>')
        }

        body = Buffer.from(html)
        delete responseHeaders['content-encoding']
        delete responseHeaders['transfer-encoding']
        responseHeaders['content-length'] = String(body.length)
      }

      const send = () => {
        if (res.destroyed || res.writableEnded) return
        res.writeHead(status, responseHeaders)
        res.end(body)
      }
      // Vite only. Keep the old document visible on internal links.
      if ((navigation && body.includes('data-ocn-loading-mode=')) ||
          (demo && req.headers['sec-fetch-dest'] === 'empty' && url.searchParams.get('route') === 'product/category')) {
        setTimeout(send, 2000)
      } else {
        send()
      }
    })
  })

  proxyReq.setTimeout(30000, () => {
    proxyReq.destroy()

    if (!res.headersSent) {
      res.statusCode = 504
      res.setHeader('content-type', 'text/plain; charset=utf-8')
      res.end(`Витрина ${storeOrigin} не ответила`)
    }
  })

  proxyReq.on('error', () => {
    if (res.headersSent) {
      return
    }

    res.statusCode = 502
    res.setHeader('content-type', 'text/plain; charset=utf-8')
    res.end(`Витрина ${storeOrigin} недоступна`)
  })

  req.on('aborted', () => {
    proxyReq.destroy()
  })

  req.pipe(proxyReq)
}

function decodeBody(body, headers) {
  const encoding = String(headers['content-encoding'] || '')

  if (encoding === 'gzip') {
    return zlib.gunzipSync(body)
  }

  if (encoding === 'deflate') {
    return zlib.inflateSync(body)
  }

  if (encoding === 'br') {
    return zlib.brotliDecompressSync(body)
  }

  return body
}

export default defineConfig(({ mode, command }) => {
  const combined = mode === 'combined'
  const store = mode === 'store'
  const vanilla = command === 'serve' && mode === 'vanilla'
  const upstream = vanilla ? process.env.OCN_STORE_ORIGIN || 'http://localhost:8097' : 'http://localhost:8088'

  return {
    appType: 'custom',
    resolve: { alias: store ? { [bootstrapModule]: path.join(themeRoot, 'src/store-bootstrap.js') } : {} },
    publicDir: false,
    define: { __OCN_STORE_ORIGIN__: JSON.stringify(new URL(upstream).origin) },
    plugins: [
      cssCharset(),
      liveReload([
        'ocn_theme_ai_simple.ocmod/**/*.twig',
        'ocn_theme_ai_simple.ocmod/**/*.php',
      ], { alwaysReload: true }),
      vendorFiles(),
      themeCssHmr(!vanilla),
      !vanilla && themeFiles(),
      phpProxy({
        upstream,
        transform: vanilla ? devAssets : undefined,
      }),
    ],
    server: {
      host: 'localhost',
      port,
      strictPort: true,
      watch: process.env.OCN_DOCKER_SERVICE ? { usePolling: true, interval: 500 } : undefined,
    },
    preview: {
      host: 'localhost',
      port: 4173,
      strictPort: true,
    },
    experimental: {
      renderBuiltUrl(filename, { hostType }) {
        if (hostType === 'css') {
          return { relative: true }
        }
      },
    },
    build: {
      outDir: path.join(packageRoot, 'catalog/view'),
      emptyOutDir: false,
      cssCodeSplit: false,
      cssMinify: combined,
      assetsInlineLimit: 0,
      sourcemap: false,
      rollupOptions: {
        external: combined || store ? [] : [bootstrapModule],
        input: combined
          ? path.join(themeRoot, 'src/combined.js')
          : path.join(themeRoot, 'src/split.js'),
        output: {
          paths: { [bootstrapModule]: './bootstrap.bundle.min.js?v=' + readPackageVersions().bootstrap },
          entryFileNames: store ? 'javascript/store.js' : combined ? 'javascript/combined.js' : 'javascript/theme.js',
          chunkFileNames: 'javascript/[name].js',
          assetFileNames(assetInfo) {
            const names = assetInfo.names?.length ? assetInfo.names : [assetInfo.name || '']

            if (names.some((name) => name.endsWith('.css'))) {
              return combined ? 'stylesheet/combined.css' : 'stylesheet/theme.css'
            }

            if (names.some((name) => /\.(woff2?|ttf|eot|otf)$/i.test(name))) {
              return 'webfonts/[name][extname]'
            }

            return 'javascript/[name][extname]'
          },
        },
      },
    },
  }
})
