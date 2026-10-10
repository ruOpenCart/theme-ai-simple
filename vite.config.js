import fs from 'node:fs'
import http from 'node:http'
import path from 'node:path'
import zlib from 'node:zlib'
import { fileURLToPath } from 'node:url'
import { defineConfig } from 'vite'
import liveReload from 'vite-plugin-live-reload'

const themeRoot = path.dirname(fileURLToPath(import.meta.url))
const packageRoot = path.join(themeRoot, 'ocn_theme_ai_simple.ocmod')
const uploadRoot = path.resolve(themeRoot, '../../upload/extension/ocn_theme_ai_simple')
const origin = 'http://localhost:5173'
const storeOrigin = 'http://localhost:8088'
const hotFile = path.join(packageRoot, 'hot')
const uploadHotFile = path.join(uploadRoot, 'hot')
const assetsFile = path.join(packageRoot, 'assets.json')
const devFile = path.join(packageRoot, 'dev.json')
const mainCss = path.join(themeRoot, 'src', 'main.css')
const mainJs = path.join(themeRoot, 'src', 'main.js')

const splitFiles = [
  'assets.json',
  'catalog/view/stylesheet/bootstrap.min.css',
  'catalog/view/stylesheet/fontawesome.min.css',
  'catalog/view/stylesheet/photoswipe.css',
  'catalog/view/stylesheet/theme.css',
  'catalog/view/javascript/bootstrap.bundle.min.js',
  'catalog/view/javascript/photoswipe.umd.min.js',
  'catalog/view/javascript/photoswipe-lightbox.umd.min.js',
  'catalog/view/javascript/theme.js',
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
  fs.copyFileSync(mainCss, path.join(packageRoot, 'catalog/view/stylesheet/theme.css'))
  copyTree(
    path.join(modules, '@fortawesome/fontawesome-free/webfonts'),
    path.join(packageRoot, 'catalog/view/webfonts'),
  )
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

  const writeHot = () => {
    hotRemoved = false
    fs.writeFileSync(hotFile, origin)
    ensureHardlink(hotFile, uploadHotFile)
    writeAssetsJson()
    writeDevJson()
  }

  return {
    name: 'ocn-theme-files',
    configureServer(server) {
      writeHot()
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

function themeCssHmr() {
  return {
    name: 'plain-theme-css-hmr',
    apply: 'serve',
    handleHotUpdate(ctx) {
      const file = path.normalize(ctx.file)

      if (file === path.normalize(mainJs)) {
        writeDevJson()
        return
      }

      if (file !== path.normalize(mainCss)) {
        return
      }

      writeDevJson()
      ctx.server.ws.send({
        type: 'custom',
        event: 'plain:theme-css',
        data: { v: stamp(mainCss) },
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

function phpProxy() {
  return {
    name: 'ocn-php-proxy',
    configureServer(server) {
      server.middlewares.use((req, res, next) => {
        const url = req.url || '/'

        if (isViteAsset(url)) {
          next()
          return
        }

        proxyStore(req, res)
      })
    },
  }
}

function proxyStore(req, res) {
  const headers = { ...req.headers, host: 'localhost:8088' }
  delete headers['accept-encoding']

  const proxyReq = http.request({
    hostname: '127.0.0.1',
    port: 8088,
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

      if (type.includes('text/html')) {
        body = decodeBody(body, responseHeaders)
        let html = body.toString('utf8')
        html = html.replaceAll(storeOrigin, origin)

        if (!html.includes('plain-scripts') && !html.includes('/@vite/client') && html.includes('</body>')) {
          const tags = `<script type="module" src="${origin}/@vite/client"></script>\n<script type="module" src="${origin}/src/main.js"></script>\n`
          html = html.replace('</body>', tags + '</body>')
        }

        body = Buffer.from(html)
        delete responseHeaders['content-encoding']
        delete responseHeaders['transfer-encoding']
        responseHeaders['content-length'] = String(body.length)
      }

      res.writeHead(status, responseHeaders)
      res.end(body)
    })
  })

  proxyReq.setTimeout(30000, () => {
    proxyReq.destroy()

    if (!res.headersSent) {
      res.statusCode = 504
      res.setHeader('content-type', 'text/plain; charset=utf-8')
      res.end('Витрина http://localhost:8088 не ответила')
    }
  })

  proxyReq.on('error', () => {
    if (res.headersSent) {
      return
    }

    res.statusCode = 502
    res.setHeader('content-type', 'text/plain; charset=utf-8')
    res.end('Витрина http://localhost:8088 недоступна')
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

export default defineConfig(({ mode }) => {
  const combined = mode === 'combined'

  return {
    appType: 'custom',
    publicDir: false,
    plugins: [
      cssCharset(),
      liveReload([
        'ocn_theme_ai_simple.ocmod/**/*.twig',
        'ocn_theme_ai_simple.ocmod/**/*.php',
      ], { alwaysReload: true }),
      vendorFiles(),
      themeCssHmr(),
      themeFiles(),
      phpProxy(),
    ],
    server: {
      host: 'localhost',
      port: 5173,
      strictPort: true,
      origin,
      cors: true,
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
      assetsInlineLimit: 0,
      sourcemap: false,
      rollupOptions: {
        input: combined
          ? path.join(themeRoot, 'src/combined.js')
          : path.join(themeRoot, 'src/main.js'),
        output: {
          entryFileNames: combined ? 'javascript/combined.js' : 'javascript/theme.js',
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
