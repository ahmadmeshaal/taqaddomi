// Render original files read-only, resolving their CDN dependencies locally.
const fs = require('node:fs')
const path = require('node:path')
const { chromium } = require('@playwright/test')
const { compile } = require('./build-user-reference.cjs')
const reference = process.env.USER_REFERENCE_DIR || 'C:/Users/Orange/Projects/repo/-Msterpiece-idea-/Taqaddomi/ui design'
const output = path.resolve(__dirname, '../../docs/frontend/user/screenshots/reference-correction')
async function main() {
  fs.mkdirSync(output, { recursive: true })
  const browser = await chromium.launch({ channel: 'msedge' })
  const font = fs.readFileSync(require.resolve('@fontsource-variable/plus-jakarta-sans/files/plus-jakarta-sans-latin-wght-normal.woff2')).toString('base64')
  const symbols = fs.readFileSync(require.resolve('material-symbols/material-symbols-outlined.woff2')).toString('base64')
  const fonts = `@font-face{font-family:'Plus Jakarta Sans';font-weight:200 800;src:url(data:font/woff2;base64,${font})} @font-face{font-family:'Material Symbols Outlined';font-weight:100 700;src:url(data:font/woff2;base64,${symbols})}.material-symbols-outlined{font-family:'Material Symbols Outlined';font-weight:normal;font-style:normal;font-size:24px;line-height:1;letter-spacing:normal;text-transform:none;display:inline-block;white-space:nowrap;word-wrap:normal;direction:ltr;-webkit-font-smoothing:antialiased}`
  const measurements = []
  for (const screen of ['login', 'register']) for (const mobile of [false, true]) for (const dark of [false, true]) {
    const viewport = mobile ? { width: 390, height: 844 } : { width: 1440, height: 1000 }
    const label = `${screen}-${mobile ? 'mobile' : 'desktop'}-${dark ? 'dark' : 'light'}`
    const images = []
    for (const original of [true, false]) {
      const context = await browser.newContext({ viewport, colorScheme: dark ? 'dark' : 'light' })
      await context.addInitScript(dark => { localStorage.setItem('taqaddomi.theme', dark ? 'dark' : 'light'); localStorage.setItem('taqaddomi-theme', dark ? 'dark' : 'light'); localStorage.setItem('taqaddomi.language', 'en') }, dark)
      await context.route('**/api/v1/user/auth/**', route => route.fulfill({ status: 401, json: { success: false } }))
      if (original) {
        const css = await compile(screen, false)
        await context.route('**/*', async route => {
          const url = new URL(route.request().url())
          if (url.hostname !== 'reference.local') return route.fulfill({ body: '' })
          const filename = path.resolve(reference, '.' + decodeURIComponent(url.pathname))
          if (!filename.startsWith(path.resolve(reference) + path.sep)) throw new Error('Outside reference')
          if (filename.endsWith('index.html')) {
            let html = fs.readFileSync(filename, 'utf8').replace(/<script src="https:\/\/cdn.tailwindcss.com[^"]*"><\/script>/g, '<script>window.tailwind={}</script>').replace(/<script[^>]*src="(?:\.\/)?script.js"[^>]*><\/script>/g, '')
            html = html.replace('</head>', `<style>${fonts}\n${css}</style></head>`)
            return route.fulfill({ contentType: 'text/html', body: html })
          }
          if (filename.endsWith('.css')) return route.fulfill({ body: '' })
          if (filename.endsWith('.js') && !filename.includes('components')) return route.fulfill({ body: '' })
          return route.fulfill({ path: filename })
        })
      }
      const page = await context.newPage()
      await page.goto(original ? `http://reference.local/pages/${screen === 'register' ? 'create-account' : 'login'}/index.html` : `http://127.0.0.1:5177/${screen}`)
      await page.locator('h1').waitFor()
      await page.evaluate(async dark => { document.documentElement.classList.toggle('dark', dark); await document.fonts.ready }, dark)
      await page.waitForTimeout(150)
      measurements.push({ label, original, metrics: await page.locator('.auth-card').evaluate(element => { const r = element.getBoundingClientRect(); const s = getComputedStyle(element); return { x: r.x, y: r.y, width: r.width, height: r.height, padding: s.padding, font: s.fontFamily, background: s.backgroundColor, overflow: document.documentElement.scrollWidth > innerWidth } }) })
      const image = await page.screenshot({ path: path.join(output, `${label}-${original ? 'original' : 'corrected'}.png`), fullPage: true })
      images.push(image.toString('base64'))
      await context.close()
    }
    const page = await browser.newPage({ viewport: { width: viewport.width * 2, height: viewport.height } })
    await page.setContent(`<style>body{margin:0;display:flex}img{width:50%;height:auto;align-self:flex-start}</style>${images.map(data => `<img src="data:image/png;base64,${data}">`).join('')}`)
    await page.locator('img').evaluateAll(images => Promise.all(images.map(image => image.decode())))
    const changedPixels = await page.locator('img').evaluateAll(images => {
      const width = images[0].naturalWidth, height = Math.max(...images.map(image => image.naturalHeight))
      const canvas = document.createElement('canvas'); canvas.width = width; canvas.height = height
      const context = canvas.getContext('2d')
      context.drawImage(images[0], 0, 0); const first = context.getImageData(0, 0, width, height).data
      context.clearRect(0, 0, width, height); context.drawImage(images[1], 0, 0); const second = context.getImageData(0, 0, width, height).data
      let changed = 0
      for (let i = 0; i < first.length; i += 4) if (Math.max(...[0, 1, 2, 3].map(channel => Math.abs(first[i + channel] - second[i + channel]))) > 16) changed++
      return { changed, total: width * height, ratio: changed / (width * height) }
    })
    measurements.push({label, pixelDifference: changedPixels})
    await page.screenshot({ path: path.join(output, label + '-comparison.png'), fullPage: true })
    await page.close()
  }
  fs.writeFileSync(path.join(output, 'measurements.json'), JSON.stringify(measurements, null, 2))
  for (const record of measurements.filter(record => record.metrics)) {
    if (record.metrics.overflow) throw new Error('Horizontal overflow: ' + record.label)
    if (!record.metrics.font.includes('Plus Jakarta Sans')) throw new Error('Missing source font: ' + record.label)
    if (!record.original && record.label.startsWith('login')) {
      const original = measurements.find(other => other.original && other.label === record.label).metrics
      for (const key of ['x', 'y', 'width', 'height', 'padding', 'background']) if (record.metrics[key] !== original[key]) throw new Error('Login differs: ' + record.label + ' ' + key)
    }
  }
  await browser.close()
  console.log('Captured 8 original/corrected comparisons in Microsoft Edge; no authentication mutations.')
}
main().catch(error => { console.error(error); process.exit(1) })
