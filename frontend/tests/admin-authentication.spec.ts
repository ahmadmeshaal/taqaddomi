import { expect, test } from '@playwright/test'
import type { Page } from '@playwright/test'
const origin = 'http://127.0.0.1:5175'
const admin = { id: 7, full_name: 'Synthetic Admin', username: 'synthetic', email: 'synthetic@example.test', role: 'admin' }
const grants = ['dashboard.view', 'users.view', 'auth.sessions.view', 'auth.sessions.revoke', 'auth.2fa.status', 'auth.2fa.recovery_codes.regenerate']

async function backend(page: Page, initial = false) {
  let authenticated = initial
  let pending = false
  let proof = false
  let bootstrap = 0
  let token = ''
  let failCode = ''
  let failureStatus = 401
  let sensitiveFailure = ''
  const calls: string[] = []
  const codes = Array.from({ length: 10 }, (_, i) => String(i).padStart(20, 'a'))
  await page.route('**/api/v1/admin/**', async (route) => {
    const request = route.request()
    const path = new URL(request.url()).pathname.replace('/api/v1/admin', '')
    calls.push(request.method() + ' ' + path)
    const ok = (data: unknown) => route.fulfill({ json: { success: true, data } })
    const error = (status: number, code: string) => route.fulfill({ status, json: { success: false, code } })
    if (path === '/csrf-token') {
      token = 'bootstrap-' + ++bootstrap
      return ok({ csrf_token: token })
    }
    if (request.method() !== 'GET' && request.headers()['x-csrf-token'] !== token) return error(419, 'CSRF_TOKEN_MISMATCH')
    if (path === '/auth/login') {
      if (failCode) return error(failureStatus, failCode)
      pending = true
      token = 'pending-rotation'
      return ok({ authenticated: false, two_factor_required: true, csrf_token: token })
    }
    if (path === '/auth/2fa/verify') {
      if (failCode) return error(failureStatus, failCode)
      if (!pending) return error(401, 'AUTHENTICATION_SESSION_EXPIRED')
      authenticated = true
      pending = false
      token = 'authenticated-rotation'
      return ok({ authenticated: true, admin, csrf_token: token })
    }
    if (!authenticated) return error(401, 'UNAUTHENTICATED')
    if (path === '/auth/me') return ok({ authenticated: true, admin })
    if (path === '/auth/permissions') return ok({ role: admin.role, permissions: grants })
    if (path === '/auth/logout') { authenticated = false; return ok({ authenticated: false }) }
    if (path === '/auth/2fa/status') return ok({ enabled: true, mandatory: true, recovery_codes_remaining: 5 })
    if (path === '/auth/sessions') return ok({ items: [
      { session_ref: 'a'.repeat(64), is_current: true, device: { browser: 'Edge' }, ip_address: '192.0.2.1', last_active_at: new Date().toISOString() },
      { session_ref: 'b'.repeat(64), is_current: false, device: { browser: 'Chrome' }, ip_address: '192.0.2.2', last_active_at: new Date().toISOString() },
    ], pagination: { current_page: 1, last_page: 1, per_page: 10, total: 2 } })
    if (path === '/auth/reauth') { proof = true; return ok({ reauthenticated: true, valid_for_seconds: 300 }) }
    if (path.startsWith('/auth/sessions/') || path === '/auth/2fa/recovery-codes/regenerate') {
      if (sensitiveFailure) { proof = false; return error(403, sensitiveFailure) }
      if (!proof) return error(403, 'REAUTHENTICATION_REQUIRED')
      proof = false
      return ok(path.includes('recovery-codes') ? { recovery_codes: codes } : { revoked: true })
    }
    return error(404, 'NOT_FOUND')
  })
  return {
    calls, codes,
    expire: () => { authenticated = false },
    failure: (code: string, status = 401) => { failCode = code; failureStatus = status },
    sensitiveFailure: (code: string) => { sensitiveFailure = code },
  }
}

async function login(page: Page) {
  await page.goto(origin + '/admin/login')
  await page.getByLabel('Email address').fill('synthetic@example.test')
  await page.getByLabel('Password', { exact: true }).fill('SyntheticPassword!42')
  await page.getByRole('button', { name: 'Sign in', exact: true }).click()
  await expect(page).toHaveURL(origin + '/admin/2fa')
}

test('login validation, TOTP, refresh, permissions and logout use session identity', async ({ page }) => {
  const mock = await backend(page)
  await page.goto(origin + '/admin/login')
  await page.getByRole('button', { name: 'Sign in', exact: true }).click()
  expect(mock.calls.filter((call) => call === 'POST /auth/login')).toHaveLength(0)
  await login(page)
  await page.getByLabel('Authentication code', { exact: true }).fill('123456')
  await page.getByRole('button', { name: 'Verify identity' }).click()
  await expect(page).toHaveURL(origin + '/admin/dashboard')
  await expect(page.getByRole('link', { name: 'Users', exact: true })).toBeVisible()
  await expect(page.getByRole('link', { name: 'Administrators', exact: true })).toHaveCount(0)
  await page.reload()
  await expect(page.getByRole('heading', { name: 'Dashboard', exact: true })).toBeVisible()
  await page.goto(origin + '/admin/administrators')
  await expect(page.getByText('Access denied', { exact: true })).toBeVisible()
  await page.getByRole('button', { name: 'Account', exact: true }).click()
  await expect(page.getByText('Synthetic Admin')).toBeVisible()
  await page.getByRole('menuitem', { name: 'Sign out' }).click()
  await expect(page).toHaveURL(origin + '/admin/login')
  const storage = await page.evaluate(() => [Object.keys(localStorage), Object.keys(sessionStorage)].flat())
  expect(storage.every((key) => ['taqaddomi.theme', 'taqaddomi.language'].includes(key))).toBe(true)
})

test('invalid credentials, throttling, recovery codes and pending expiry are safe', async ({ page }) => {
  const mock = await backend(page)
  mock.failure('INVALID_CREDENTIALS')
  await page.goto(origin + '/admin/login')
  await page.getByLabel('Email address').fill('synthetic@example.test')
  await page.getByLabel('Password', { exact: true }).fill('SyntheticPassword!42')
  await page.getByRole('button', { name: 'Sign in', exact: true }).click()
  await expect(page.getByRole('alert')).toContainText('could not be verified')
  mock.failure('RATE_LIMITED', 429)
  await page.getByLabel('Password', { exact: true }).fill('SyntheticPassword!42')
  await page.getByRole('button', { name: 'Sign in', exact: true }).click()
  await expect(page.getByRole('alert')).toContainText('Too many attempts')
  mock.failure('')
  await login(page)
  await page.getByRole('button', { name: 'Use a recovery code' }).click()
  await page.getByLabel('Authentication code', { exact: true }).fill('a'.repeat(20))
  mock.failure('INVALID_AUTHENTICATION_CODE')
  await page.getByRole('button', { name: 'Verify identity' }).click()
  await expect(page).toHaveURL(origin + '/admin/2fa')
  await expect(page.getByLabel('Authentication code', { exact: true })).toHaveValue('')
  mock.failure('AUTHENTICATION_SESSION_EXPIRED')
  await page.getByLabel('Authentication code', { exact: true }).fill('b'.repeat(20))
  await page.getByRole('button', { name: 'Verify identity' }).click()
  await expect(page).toHaveURL(origin + '/admin/login')
})

test('sensitive operations require new confirmation and codes disappear after dismissal', async ({ page }) => {
  const mock = await backend(page, true)
  await page.goto(origin + '/admin/account-security')
  await expect(page.getByRole('heading', { name: 'Active sessions' })).toBeVisible()
  await page.getByRole('button', { name: 'Revoke session', exact: true }).click()
  await page.getByRole('button', { name: 'Cancel', exact: true }).click()
  expect(mock.calls.some((call) => call.startsWith('DELETE'))).toBe(false)
  for (const action of ['Revoke session', 'Revoke other sessions', 'Regenerate recovery codes']) {
    await page.getByRole('button', { name: action, exact: true }).click()
    await page.getByLabel('Password', { exact: true }).fill('SyntheticPassword!42')
    await page.getByLabel('Authentication code', { exact: true }).fill('123456')
    await page.getByRole('button', { name: 'Confirm and continue' }).click()
    await expect(page.getByRole('heading', { name: 'Confirm your identity', exact: true })).toHaveCount(0)
  }
  await expect(page.getByRole('heading', { name: 'Save your new recovery codes' })).toBeVisible()
  await expect(page.getByText(mock.codes[0], { exact: true })).toBeVisible()
  await page.getByRole('button', { name: 'I have saved these codes' }).click()
  await expect(page.getByText(mock.codes[0], { exact: true })).toHaveCount(0)
  expect(mock.calls.filter((call) => call === 'POST /auth/reauth')).toHaveLength(3)
  mock.expire()
  await page.reload()
  await expect(page).toHaveURL(origin + '/admin/login')
})

test('mobile Arabic authentication and recovery-code success', async ({ page }, info) => {
  await backend(page)
  await page.setViewportSize({ width: 390, height: 844 })
  await login(page)
  await page.getByRole('button', { name: 'Use a recovery code' }).click()
  await page.getByLabel('Authentication code', { exact: true }).fill('c'.repeat(20))
  await page.getByRole('button', { name: 'Verify identity' }).click()
  await expect(page).toHaveURL(origin + '/admin/dashboard')
  await page.getByRole('button', { name: 'Account', exact: true }).click()
  await page.getByRole('menuitem', { name: 'Sign out' }).click()
  await page.getByRole('button', { name: 'Language', exact: true }).click()
  await page.getByRole('menuitemradio', { name: 'العربية' }).click()
  await page.keyboard.press('Escape')
  await expect(page.getByRole('menuitemradio', { name: 'العربية' })).toBeHidden()
  await expect(page.locator('html')).toHaveAttribute('dir', 'rtl')
  await expect(page.getByLabel('البريد الإلكتروني')).toBeVisible()
  expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true)
  await page.screenshot({ path: info.outputPath('login-mobile-ar.png'), fullPage: true })
})

test('pending sessions cannot enter the dashboard and cancellation returns to login', async ({ page }) => {
  await backend(page)
  await login(page)
  await page.evaluate(() => {
    history.pushState({}, '', '/admin/dashboard')
    dispatchEvent(new PopStateEvent('popstate'))
  })
  await expect(page).toHaveURL(origin + '/admin/2fa')
  await expect(page.getByRole('heading', { name: 'Dashboard', exact: true })).toHaveCount(0)
  await page.getByRole('button', { name: 'Return to sign-in' }).click()
  await expect(page).toHaveURL(origin + '/admin/login')
})

test('rejected fresh proof is never replayed and session expiry removes protected content', async ({ page }) => {
  const mock = await backend(page, true)
  mock.sensitiveFailure('REAUTHENTICATION_REQUIRED')
  await page.goto(origin + '/admin/account-security')
  await page.getByRole('button', { name: 'Revoke other sessions', exact: true }).click()
  await page.getByLabel('Password', { exact: true }).fill('SyntheticPassword!42')
  await page.getByLabel('Authentication code', { exact: true }).fill('123456')
  await page.getByRole('button', { name: 'Confirm and continue' }).click()
  await expect(page.getByRole('alert')).toContainText('Access denied')
  await expect(page.getByLabel('Password', { exact: true })).toHaveValue('')
  expect(mock.calls.filter((call) => call === 'POST /auth/sessions/revoke-others')).toHaveLength(1)
  await page.getByRole('button', { name: 'Cancel', exact: true }).click()
  mock.expire()
  await page.getByRole('button', { name: 'Account', exact: true }).click()
  await page.getByRole('menuitem', { name: 'Sign out' }).click()
  await expect(page).toHaveURL(origin + '/admin/login')
})
