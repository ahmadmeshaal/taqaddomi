import { test, expect } from '@playwright/test'
import fs from 'node:fs'
import path from 'node:path'
const shots = '../docs/frontend/user/03-screenshots/u02'
const reference = 'C:/Users/Orange/Projects/repo/-Msterpiece-idea-/Taqaddomi/ui design'
const user = { id: 1, full_name: 'Example User', username: 'example.user', email: 'example@example.test', email_verified: false }
test('unverified navigation, preferences, account menu, logout and expiration', async ({ page }) => {
  let authenticated = true, logout = false
  await page.route('**/api/v1/user/auth/**', route => {
    const url = route.request().url()
    if (url.endsWith('/csrf-token')) return route.fulfill({ json: { data: { csrf_token: 'proof' } } })
    if (url.endsWith('/logout')) { logout = true; authenticated = false; return route.fulfill({ json: {} }) }
    if (url.endsWith('/verification-status')) return route.fulfill({ json: { data: { verified: false, resend_after: 15 } } })
    return route.fulfill({ status: authenticated ? 200 : 401, json: { data: user } })
  })
  await page.goto('/app')
  await expect(page.getByRole('heading', { name: 'Good', exact: false })).toBeVisible()
  await expect(page.getByText('You can use your account now.', { exact: false })).toBeVisible()
  for (const destination of ['community-feed', 'messages', 'my-trackers', 'insights-and-recap', 'notifications', 'settings', 'profile', 'add-entry']) {
    await page.goto('/app/' + destination)
    await expect(page.getByRole('heading', { name: 'Not available yet' })).toBeVisible()
  }
  await page.getByRole('button', { name: 'Switch language' }).click()
  await expect(page.locator('html')).toHaveAttribute('dir', 'rtl')
  await page.getByRole('button', { name: 'تبديل المظهر' }).click()
  await page.getByRole('button', { name: 'قائمة الحساب' }).click()
  await page.getByRole('button', { name: 'تسجيل الخروج', exact: true }).click()
  await expect(page).toHaveURL(/\/login$/)
  expect(logout).toBe(true)
  await page.goto('/app/messages')
  await expect(page).toHaveURL(/\/login$/)
  authenticated = true
  await page.goto('/app')
  await expect(page.locator('.sidebar')).toBeVisible()
  authenticated = false
  await page.goto('/app/my-trackers')
  await expect(page).toHaveURL(/\/login$/)
})
for (const [name, width, height, dark, ar] of [
  ['desktop-light', 1440, 1000, false, false], ['desktop-dark', 1440, 1000, true, false],
  ['mobile-light', 390, 844, false, false], ['mobile-dark', 390, 844, true, false], ['mobile-ar-dark', 390, 844, true, true],
] as const) test(name + ' reference comparison', async ({ page, context }) => {
  fs.mkdirSync(shots, { recursive: true })
  await page.setViewportSize({ width, height })
  await page.addInitScript(({ dark, ar }) => { localStorage.setItem('taqaddomi.theme', dark ? 'dark' : 'light'); localStorage.setItem('taqaddomi.language', ar ? 'ar' : 'en') }, { dark, ar })
  await page.route('**/api/v1/user/auth/**', route => route.fulfill({ json: { data: route.request().url().endsWith('/verification-status') ? { verified: true } : { ...user, email_verified: true } } }))
  await page.goto('/app')
  await page.evaluate(() => document.fonts.ready)
  await expect(page.locator('.user-app-root')).toBeVisible()
  expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true)
  await page.screenshot({ path: `${shots}/${name}-implementation.png`, fullPage: true })
  const original = await context.newPage()
  await original.setViewportSize({ width, height })
  await original.route('**/*', async route => {
    const url = new URL(route.request().url())
    if (url.hostname !== 'reference.test') return route.abort()
    const file = path.resolve(reference, '.' + decodeURIComponent(url.pathname))
    if (!file.startsWith(path.resolve(reference) + path.sep) || !fs.existsSync(file)) return route.abort()
    const ext = path.extname(file)
    return route.fulfill({ body: fs.readFileSync(file), contentType: ext === '.css' ? 'text/css' : ext === '.js' ? 'text/javascript' : ext === '.html' ? 'text/html' : 'application/octet-stream' })
  })
  await original.goto('http://reference.test/pages/dashboard/index.html')
  await original.evaluate(({ dark, ar }) => { document.documentElement.classList.toggle('dark', dark); document.documentElement.dir = ar ? 'rtl' : 'ltr'; document.documentElement.lang = ar ? 'ar' : 'en' }, { dark, ar })
  const fonts = fs.readFileSync('node_modules/@fontsource-variable/plus-jakarta-sans/files/plus-jakarta-sans-latin-wght-normal.woff2').toString('base64')
  const icons = fs.readFileSync('node_modules/material-symbols/material-symbols-outlined.woff2').toString('base64')
  await original.addStyleTag({ content: `@font-face{font-family:'Plus Jakarta Sans';font-weight:200 800;src:url(data:font/woff2;base64,${fonts})} @font-face{font-family:'Material Symbols Outlined';src:url(data:font/woff2;base64,${icons})}` })
  await original.evaluate(() => document.fonts.ready)
  await original.screenshot({ path: `${shots}/${name}-reference.png`, fullPage: true })
  const pair = await context.newPage()
  await pair.setViewportSize({ width: width * 2, height })
  await pair.setContent(`<style>body{margin:0;display:flex}img{width:50%;align-self:start}</style><img alt="Original" src="data:image/png;base64,${fs.readFileSync(`${shots}/${name}-reference.png`).toString('base64')}"><img alt="Implementation" src="data:image/png;base64,${fs.readFileSync(`${shots}/${name}-implementation.png`).toString('base64')}">`)
  await pair.screenshot({ path: `${shots}/${name}-comparison.png`, fullPage: true })
  await pair.close(); await original.close()
})
