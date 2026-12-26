import { test, expect } from '@playwright/test'
import fs from 'node:fs'

const identity = { id: 1, full_name: 'Example User', username: 'example.user', email: 'example@gmail.com', email_verified: false }
const screenshots = '../docs/frontend/user/03-screenshots'

test.beforeEach(async ({ page }) => {
  await page.route('**/api/v1/user/me/**', route => route.fulfill({ json: { data: route.request().url().endsWith('/settings')
    ? { locale: 'en', theme: 'light', timezone: 'Asia/Amman', messaging_privacy: 'nobody', notification_preferences: { security: true }, onboarding_state: { completed: false, skipped: false, current_step: 0 } }
    : { ...identity, interests: [], avatar_url: null, cover_url: null } } }))
  await page.route('**/api/v1/user/categories', route => route.fulfill({ json: { data: [] } }))
})

test('Google buttons preserve corrected visuals and fail safely when configuration is unavailable', async ({ page }) => {
  await page.addInitScript(() => { localStorage.setItem('taqaddomi.language', 'en'); localStorage.setItem('taqaddomi.theme', 'light') })
  await page.route('**/api/v1/user/auth/**', route => {
    if (route.request().url().endsWith('/csrf-token')) return route.fulfill({ json: { data: { csrf_token: 'test-proof' } } })
    return route.fulfill({ status: route.request().url().endsWith('/google/redirect') ? 503 : 401, json: {} })
  })
  await page.setViewportSize({ width: 1440, height: 1000 })
  fs.mkdirSync(screenshots, { recursive: true })
  for (const screen of ['login', 'register']) {
    await page.goto('/' + screen)
    await expect(page.locator('h1')).toBeVisible()
    await page.evaluate(() => document.fonts.ready)
    const image = await page.screenshot({ path: `${screenshots}/${screen}-unchanged.png`, fullPage: true })
    expect(image.equals(fs.readFileSync(`../docs/frontend/user/screenshots/reference-correction/${screen}-desktop-light-corrected.png`))).toBe(true)
  }
  await page.getByRole('button', { name: 'Continue with Google' }).click()
  await expect(page.getByRole('alert')).toContainText('could not start')
  await expect(page.getByRole('button', { name: 'Continue with Google' })).toBeEnabled()
})

test('Google button sends CSRF and Remember Me, then uses the Google authorization destination', async ({ page }) => {
  let starts = 0
  await page.route('https://accounts.google.com/**', route => route.fulfill({ contentType: 'text/html', body: '<h1>Mock Google authorization</h1>' }))
  await page.route('**/api/v1/user/auth/**', async route => {
    const path = new URL(route.request().url()).pathname
    if (path.endsWith('/csrf-token')) return route.fulfill({ json: { data: { csrf_token: 'test-proof' } } })
    if (path.endsWith('/google/redirect')) {
      starts++; expect(route.request().headers()['x-csrf-token']).toBe('test-proof')
      expect(route.request().postDataJSON()).toEqual({ intent: 'login', remember: true })
      return route.fulfill({ json: { data: { url: 'https://accounts.google.com/o/oauth2/v2/auth?state=mock-state' } } })
    }
    return route.fulfill({ status: 401, json: {} })
  })
  await page.goto('/login')
  await page.getByText('Remember me', { exact: true }).click()
  await expect(page.getByLabel('Remember me', { exact: true })).toBeChecked()
  await page.getByRole('button', { name: 'Continue with Google' }).click()
  await expect(page.getByRole('heading')).toHaveText('Mock Google authorization')
  expect(starts).toBe(1)
})

test('Google registration completion validates required fields and uses actual completion response shape', async ({ page }) => {
  let authenticated = false, submissions = 0
  await page.route('**/api/v1/user/auth/**', async route => {
    const path = new URL(route.request().url()).pathname
    if (path.endsWith('/csrf-token')) return route.fulfill({ json: { data: { csrf_token: 'test-proof' } } })
    if (path.endsWith('/google/pending')) return route.fulfill({ json: { data: { full_name: 'Example User', email: identity.email } } })
    if (path.endsWith('/google/complete')) {
      submissions++; expect(route.request().postDataJSON()).toEqual({ full_name: 'Example User', username: 'example.user', date_of_birth: '2000-01-01' })
      authenticated = true; return route.fulfill({ json: { success: true } })
    }
    if (path.endsWith('/verification-status')) return route.fulfill({ json: { data: { verified: false, resend_after: 15 } } })
    return route.fulfill({ status: authenticated ? 200 : 401, json: authenticated ? { data: identity } : {} })
  })
  await page.goto('/google/complete')
  await expect(page.getByLabel('Full Name')).toHaveValue('Example User')
  await page.getByRole('button', { name: 'Create Account', exact: true }).click()
  expect(submissions).toBe(0)
  await page.getByLabel('Username', { exact: true }).fill('example.user')
  await page.getByLabel('Date of birth').fill('2000-01-01')
  await page.screenshot({ path: `${screenshots}/google-completion-desktop.png`, fullPage: true })
  await page.getByRole('button', { name: 'Create Account', exact: true }).click()
  await expect(page.getByRole('heading', { name: 'Choose your interests' })).toBeVisible()
  await expect(page.getByText('You can use your account now.', { exact: false })).toBeVisible()
  expect(submissions).toBe(1)
})

test('unverified users can manage connections and revoke devices without duplicate submissions', async ({ page }) => {
  let disconnected = false, revocations = 0
  const current = { id: '00000000-0000-4000-8000-000000000001', device: 'Edge · Windows', is_current: true, last_active_at: '2026-12-12T10:00:00Z', expires_at: '2026-12-19T10:00:00Z', remembered: false }
  let items = [current, { ...current, id: '00000000-0000-4000-8000-000000000002', device: 'Chrome · Android', is_current: false }, { ...current, id: '00000000-0000-4000-8000-000000000003', device: 'Safari · iOS', is_current: false }]
  await page.route('**/api/v1/user/auth/**', async route => {
    const path = new URL(route.request().url()).pathname
    if (path.endsWith('/csrf-token')) return route.fulfill({ json: { data: { csrf_token: 'test-proof' } } })
    if (path.endsWith('/google/connection')) return route.fulfill({ json: { data: { connected: !disconnected, has_password: true } } })
    if (path.endsWith('/sessions')) return route.fulfill({ json: { data: { items } } })
    if (path.endsWith('/revoke') || path.endsWith('/revoke-others')) {
      revocations++; await new Promise(resolve => setTimeout(resolve, 100))
      items = path.endsWith('/revoke-others') ? [current] : items.filter(item => item.id !== '00000000-0000-4000-8000-000000000002')
      return route.fulfill({ json: { data: { signed_out: false } } })
    }
    if (path.endsWith('/google/disconnect')) {
      expect(route.request().postDataJSON()).toEqual({ current_password: 'Test!Password123' }); disconnected = true
      return route.fulfill({ json: { success: true } })
    }
    return route.fulfill({ json: { data: identity } })
  })
  await page.goto('/account/security')
  await expect(page.getByRole('heading', { name: 'Active sessions' })).toBeVisible()
  await page.setViewportSize({ width: 1440, height: 1000 })
  await page.evaluate(() => document.fonts.ready)
  await page.screenshot({ path: `${screenshots}/account-security-desktop.png`, fullPage: true })
  await page.getByRole('button', { name: 'Revoke session', exact: true }).first().click()
  await expect(page.getByText('Chrome · Android')).toHaveCount(0)
  expect(revocations).toBe(1)
  await page.getByRole('button', { name: 'Revoke all other sessions' }).click()
  await expect(page.getByText('Safari · iOS')).toHaveCount(0)
  await page.getByLabel('Current password').fill('Test!Password123')
  await page.getByRole('button', { name: 'Disconnect Google' }).click()
  await expect(page.getByRole('button', { name: 'Connect Google' })).toBeVisible()
  await page.getByRole('button', { name: 'العربية', exact: true }).click()
  await expect(page.getByText('أُلغي ربط Google والجلسات الأخرى.', { exact: true })).toBeVisible()
})

test('Google-only account safety, Arabic RTL dark mobile, completion expiry and OAuth failure are usable', async ({ page }) => {
  await page.addInitScript(() => { localStorage.setItem('taqaddomi.language', 'ar'); localStorage.setItem('taqaddomi.theme', 'dark') })
  await page.setViewportSize({ width: 390, height: 844 })
  await page.route('**/api/v1/user/auth/**', route => {
    const path = new URL(route.request().url()).pathname
    if (path.endsWith('/google/connection')) return route.fulfill({ json: { data: { connected: true, has_password: false } } })
    if (path.endsWith('/sessions')) return route.fulfill({ json: { data: { items: [{ id: '00000000-0000-4000-8000-000000000001', device: 'Edge · Windows', is_current: true, last_active_at: '2026-12-12T10:00:00Z', expires_at: '2026-12-19T10:00:00Z', remembered: true }] } } })
    return route.fulfill({ json: { data: identity } })
  })
  await page.goto('/account/security')
  await expect(page.getByRole('link', { name: 'إنشاء كلمة مرور' })).toBeVisible()
  await expect(page.getByRole('button', { name: 'إلغاء ربط Google' })).toHaveCount(0)
  await expect(page.locator('html')).toHaveAttribute('dir', 'rtl')
  await expect(page.locator('html')).toHaveClass(/dark/)
  expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true)
  await page.evaluate(() => document.fonts.ready)
  await page.screenshot({ path: `${screenshots}/account-security-mobile-ar-dark.png`, fullPage: true })
  await page.unroute('**/api/v1/user/auth/**')
  await page.route('**/api/v1/user/auth/**', route => route.fulfill({ status: route.request().url().endsWith('/google/pending') ? 410 : 401, json: {} }))
  await page.goto('/google/complete')
  await expect(page.getByRole('alert')).toBeVisible()
  await page.goto('/google/error')
  await expect(page.getByRole('link', { name: 'العودة لتسجيل الدخول' })).toBeVisible()
})
