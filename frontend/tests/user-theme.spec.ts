import { test, expect, screenshot, captures, fixture } from './user-mocks'
import fs from 'node:fs'
const baseline = '../docs/frontend/user/03-screenshots/u02-theme'
const directory = captures + '/u02-theme'
const identity = { id: 1, full_name: 'Example User', username: 'example.user', email: 'example@example.test', email_verified: false }
for (const [name, width, height, language, theme] of [
  ['desktop-light', 1440, 1000, 'en', 'light'], ['desktop-dark', 1440, 1000, 'en', 'dark'],
  ['mobile-light', 390, 844, 'en', 'light'], ['mobile-dark', 390, 844, 'en', 'dark'],
  ['mobile-ar-light', 390, 844, 'ar', 'light'], ['mobile-ar-dark', 390, 844, 'ar', 'dark'],
] as const) test(name, async ({ page }) => {
  fs.mkdirSync(directory, { recursive: true })
  await page.setViewportSize({ width, height })
  const { settings } = await fixture(page, language, theme)
  settings.onboarding_state.completed = true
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
    await expect(page.locator('h1')).toBeVisible()
    if (route === 'app' || route === 'app/settings') {
      await expect(page.getByRole('button', { name: '15s' })).toBeDisabled()
    }
    if (route === 'google/complete') await expect(page.locator('#google-full_name')).toHaveValue('Example User')
    if (route === 'account/security') await expect(page.getByText('Edge · Windows')).toBeVisible()
    await page.evaluate(async () => { await document.fonts.ready })
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true)
    const key = name + '-' + route.replaceAll('/', '-')
    const file = directory + '/' + key
    const shot = await screenshot(page, { path: file + '-after.png', fullPage: true })
    if (theme === 'light') {
      // U03 recovery and settings, plus the U04.2 dashboard entry action.
      const expected = ['google/error', 'app', 'app/settings'].includes(route)
        ? 'tests/user-baselines/' + key + '.png'
        : baseline + '/' + key + '-before.png'
      expect.soft(shot.equals(fs.readFileSync(expected)), 'Exact light screenshot: ' + key).toBe(true)
    }
    if (route === 'app' && theme === 'dark') {
      for (const selector of ['.week-day', '.community-nudge', '.week-summary', '.today-progress-badge']) {
        expect(await page.locator(selector).first().evaluate(element => getComputedStyle(element).backgroundColor)).not.toBe('rgb(255, 255, 255)')
      }
    }
    if (theme === 'dark') {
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
      await screenshot(page, { path: `${file}-menu-after.png`, fullPage: true })
    }
  }
  for (let i = 0; i < (theme === 'dark' ? 3 : 1); i++) await page.locator('.theme-toggle-public').click()
  await expect(page.locator('html')).toHaveClass(/dark/)
  expect(await page.locator('.user-auth-card').evaluate(element => getComputedStyle(element).backgroundColor)).toBe('rgb(32, 37, 29)')

  if (theme !== 'dark') return
  const comparison = await page.context().newPage()
  for (const route of ['login', 'app', 'account-security', 'app-menu']) {
    const file = `${directory}/${name}-${route}`
    await comparison.setViewportSize({ width: width * 2, height: 1000 })
    const left = fs.readFileSync(baseline + '/' + name + '-' + route + '-before.png').toString('base64'), right = fs.readFileSync(file + '-after.png').toString('base64')
    await comparison.setContent(`<style>body{margin:0;display:flex;background:#151812}img{width:50%;align-self:start}</style><img alt="Before" src="data:image/png;base64,${left}"><img alt="After" src="data:image/png;base64,${right}">`)
    await screenshot(comparison, { path: file + '-comparison.png', fullPage: true })
  }
  await comparison.close()
})

test('mobile settings focus and text remain legible across system theme changes', async ({ page }) => {
  await fixture(page, 'ar', 'system', true)
  await page.setViewportSize({ width: 320, height: 844 })
  await page.goto('/app/unknown')
  await expect(page.getByRole('heading', { name: 'الصفحة غير موجودة' })).toBeVisible()
  await page.getByRole('button', { name: 'قائمة الحساب' }).click()
  await page.keyboard.press('Tab')
  await page.keyboard.press('Tab')
  const settings = page.getByRole('link', { name: 'الإعدادات', exact: true })
  for (const colorScheme of ['light', 'dark'] as const) {
    await page.emulateMedia({ colorScheme })
    await expect.poll(() => page.locator('html').evaluate(root => root.classList.contains('dark'))).toBe(colorScheme === 'dark')
    await expect(settings).toBeFocused()
    const contrast = await settings.evaluate(link => {
      function luminance(color: string) {
        const rgb = color.match(/[\d.]+/g)!.slice(0, 3).map(Number).map(n => n / 255)
          .map(v => v <= .04045 ? v / 12.92 : ((v + .055) / 1.055) ** 2.4)
        return rgb[0] * .2126 + rgb[1] * .7152 + rgb[2] * .0722
      }
      const background = luminance(getComputedStyle(link.parentElement!).backgroundColor)
      const style = getComputedStyle(link)
      const ratio = (value: number) => (Math.max(value, background) + .05) / (Math.min(value, background) + .05)
      return { text: ratio(luminance(style.color)), outline: ratio(luminance(style.outlineColor)), width: parseFloat(style.outlineWidth) }
    })
    expect(contrast.text).toBeGreaterThanOrEqual(4.5)
    expect(contrast.outline).toBeGreaterThanOrEqual(3)
    expect(contrast.width).toBeGreaterThanOrEqual(2)
  }
})
