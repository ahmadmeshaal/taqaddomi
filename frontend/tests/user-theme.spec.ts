import { test, expect } from '@playwright/test'
import fs from 'node:fs'
const phase = process.env.THEME_PHASE ?? 'after'
const directory = '../docs/frontend/user/03-screenshots/u02-theme'
const identity = { id: 1, full_name: 'Example User', username: 'example.user', email: 'example@example.test', email_verified: false }
for (const [name, width, height, language, theme] of [
  ['desktop-light', 1440, 1000, 'en', 'light'], ['desktop-dark', 1440, 1000, 'en', 'dark'],
  ['mobile-light', 390, 844, 'en', 'light'], ['mobile-dark', 390, 844, 'en', 'dark'],
  ['mobile-ar-light', 390, 844, 'ar', 'light'], ['mobile-ar-dark', 390, 844, 'ar', 'dark'],
] as const) test(name, async ({ page }) => {
  fs.mkdirSync(directory, { recursive: true })
  await page.setViewportSize({ width, height })
  await page.addInitScript(({ theme, language }) => { localStorage.setItem('taqaddomi.theme', theme); localStorage.setItem('taqaddomi.language', language) }, { theme, language })
  let authenticated = false
  await page.route('**/api/v1/user/auth/**', route => {
    const url = route.request().url()
    const data = url.endsWith('/verification-status') ? { verified: false, resend_after: 15 }
      : url.endsWith('/google/connection') ? { connected: true, has_password: true }
      : url.endsWith('/sessions') ? { items: [{ id: '00000000-0000-4000-8000-000000000001', device: 'Edge · Windows', is_current: true, last_active_at: '2026-12-12T10:00:00Z', expires_at: '2026-12-19T10:00:00Z', remembered: true }] }
      : url.endsWith('/google/pending') ? { full_name: 'Example User', email: identity.email } : identity
    return route.fulfill({ status: url.endsWith('/me') && !authenticated ? 401 : 200, json: { data } })
  })
  for (const route of ['login', 'register', 'forgot-password', 'reset-password', 'verify-email', 'google/error', 'google/complete', 'app', 'app/settings', 'change-password', 'account/security']) {
    authenticated = ['app', 'app/settings', 'change-password', 'account/security'].includes(route)
    await page.goto('/' + route)
    await expect(page.locator('.user-auth-root, .user-app-root')).toBeVisible()
    await page.evaluate(() => document.fonts.ready)
    await page.waitForTimeout(150)
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true)
    const file = `${directory}/${name}-${route.replaceAll('/', '-')}`
    const shot = await page.screenshot({ path: `${file}-${phase}.png`, fullPage: true })
    if (phase === 'after' && theme === 'light') expect(shot.equals(fs.readFileSync(`${file}-before.png`)), 'light appearance remains byte-identical: ' + route).toBe(true)
    if (route === 'app' && theme === 'dark' && phase === 'after') {
      for (const selector of ['.week-day', '.community-nudge', '.week-summary', '.today-progress-badge']) {
        expect(await page.locator(selector).first().evaluate(element => getComputedStyle(element).backgroundColor)).not.toBe('rgb(255, 255, 255)')
      }
    }
    if (phase === 'after' && theme === 'dark') {
      const pairs = route === 'app' ? [['.week-day', '.week-day'], ['.community-nudge strong', '.community-nudge'], ['.week-summary', '.week-summary'], ['.welcome-add-button', '.welcome-add-button']]
        : route === 'login' ? [['.auth-card h1', '.auth-card'], ['.demo-login-note', '.demo-login-note'], ['.tactile-button-white', '.tactile-button-white'], ['.btn-tactile-green[type="submit"]', '.btn-tactile-green[type="submit"]']] : []
      for (const [foreground, background] of pairs) {
        const ratio = await page.evaluate(([fg, bg]) => {
          const luminance = (color: string) => { const rgb = color.match(/[\d.]+/g)!.slice(0, 3).map(Number).map(v => v / 255).map(v => v <= .04045 ? v / 12.92 : ((v + .055) / 1.055) ** 2.4); return rgb[0] * .2126 + rgb[1] * .7152 + rgb[2] * .0722 }
          const a = luminance(getComputedStyle(document.querySelector(fg)!).color), b = luminance(getComputedStyle(document.querySelector(bg)!).backgroundColor)
          return (Math.max(a, b) + .05) / (Math.min(a, b) + .05)
        }, [foreground, background])
        expect(ratio, foreground + ' contrast').toBeGreaterThanOrEqual(4.5)
      }
    }
    if (route === 'app') {
      await page.locator('.small-avatar').click()
      await page.screenshot({ path: `${file}-menu-${phase}.png`, fullPage: true })
    }
  }
  if (phase === 'after') {
    for (let i = 0; i < (theme === 'dark' ? 3 : 1); i++) await page.locator('.theme-toggle-public').click()
    await expect(page.locator('html')).toHaveClass(/dark/)
    expect(await page.locator('.user-auth-card').evaluate(element => getComputedStyle(element).backgroundColor)).toBe('rgb(32, 37, 29)')
  }
})

test('dark before and after comparisons', async ({ page }) => {
  if (phase === 'before') return
  for (const name of ['desktop-dark', 'mobile-dark', 'mobile-ar-dark']) for (const route of ['login', 'app', 'account-security', 'app-menu']) {
    const file = `${directory}/${name}-${route}`
    const width = name.startsWith('desktop') ? 1440 : 390
    await page.setViewportSize({ width: width * 2, height: 1000 })
    const left = fs.readFileSync(file + '-before.png').toString('base64'), right = fs.readFileSync(file + '-after.png').toString('base64')
    await page.setContent(`<style>body{margin:0;display:flex;background:#151812}img{width:50%;align-self:start}</style><img alt="Before" src="data:image/png;base64,${left}"><img alt="After" src="data:image/png;base64,${right}">`)
    await page.screenshot({ path: file + '-comparison.png', fullPage: true })
  }
})
