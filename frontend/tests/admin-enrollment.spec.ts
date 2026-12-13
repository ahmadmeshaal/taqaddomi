import { expect, test } from '@playwright/test'
const origin = 'http://127.0.0.1:5175'
const invitation = 'synthetic-invitation-token-for-f04'
const setupKey = 'SYNTHETICSETUPKEY'
const codes = Array.from({ length: 10 }, (_, index) => 'fixture-code-' + index)

test('invitation fragment is stripped, setup completes, and secrets stay out of storage', async ({ page }, info) => {
  const urls: string[] = []
  const calls: string[] = []
  await page.route('**/api/v1/admin/**', async (route) => {
    const path = new URL(route.request().url()).pathname.replace('/api/v1/admin', '')
    urls.push(route.request().url())
    calls.push(path)
    if (path === '/auth/me') return route.fulfill({ status: 401, json: { code: 'UNAUTHENTICATED' } })
    if (path === '/csrf-token') return route.fulfill({ json: { success: true, data: { csrf_token: 'fixture-csrf' } } })
    const body = route.request().postDataJSON()
    if (path === '/auth/enrollment/validate') {
      expect(body.token === invitation).toBe(true)
      return route.fulfill({ json: { success: true, data: { enrollment_required: true, csrf_token: 'validation-rotation' } } })
    }
    if (path === '/auth/enrollment/setup') {
      expect(body.password === body.password_confirmation).toBe(true)
      return route.fulfill({ json: { success: true, data: { setup_key: setupKey, otp_auth_uri: 'otpauth://synthetic' } } })
    }
    return route.fulfill({ json: { success: true, data: { enrollment_completed: true, authenticated: false, recovery_codes: codes } } })
  })
  await page.goto(origin + '/admin/enrollment#token=' + invitation)
  await expect(page).toHaveURL(origin + '/admin/enrollment')
  await expect(page.getByLabel('Invitation token')).toHaveValue(invitation)
  expect(calls).toHaveLength(0)
  await page.getByRole('button', { name: 'Validate invitation', exact: true }).click()
  await page.getByLabel('New password', { exact: true }).fill('SyntheticPassword!42')
  await page.getByLabel('Confirm new password', { exact: true }).fill('SyntheticPassword!42')
  await page.getByRole('button', { name: 'Set up authenticator', exact: true }).click()
  await expect(page.getByText(setupKey, { exact: true })).toBeVisible()
  await page.getByLabel('Six-digit authentication code').fill('123456')
  await page.getByRole('button', { name: 'Complete enrollment', exact: true }).click()
  await expect(page.getByText(codes[0], { exact: true })).toBeVisible()
  await expect(page.getByText(setupKey, { exact: true })).toHaveCount(0)
  const stored = await page.evaluate(() => JSON.stringify({ ...localStorage, ...sessionStorage }))
  expect([invitation, setupKey, ...codes, 'SyntheticPassword!42'].some((value) => stored.includes(value))).toBe(false)
  expect(urls.every((url) => !url.includes(invitation) && !url.includes(setupKey))).toBe(true)
  // Screenshot the public screen after clearing the one-time disclosure.
  await page.getByRole('button', { name: 'I saved the codes. Go to sign-in' }).click()
  await expect(page).toHaveURL(origin + '/admin/login')
  await expect(page.getByText(codes[0], { exact: true })).toHaveCount(0)
  await page.screenshot({ path: info.outputPath('enrollment-finished.png'), fullPage: true })
})

test('expired invitation shows a safe error and never enters protected administration', async ({ page }) => {
  await page.route('**/api/v1/admin/**', async (route) => {
    const path = new URL(route.request().url()).pathname
    if (path.endsWith('/csrf-token')) return route.fulfill({ json: { success: true, data: { csrf_token: 'test-csrf' } } })
    return route.fulfill({ status: 401, json: { success: false, code: 'INVALID_ENROLLMENT_INVITATION', message: 'private backend fixture' } })
  })
  await page.goto(origin + '/admin/enrollment#token=' + invitation)
  await page.getByRole('button', { name: 'Validate invitation', exact: true }).click()
  await expect(page.getByRole('alert')).toContainText('invalid or expired')
  await expect(page.getByRole('alert')).not.toContainText('private backend fixture')
  await expect(page).toHaveURL(origin + '/admin/enrollment')
})
