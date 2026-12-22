import { test, expect, screenshot, fixture } from './user-mocks'
import fs from 'node:fs'

test('forgot password has a generic response; reset and verification states use APIs', async ({ page }) => {
  await page.route('**/api/v1/user/auth/**', async route => {
    const path = new URL(route.request().url()).pathname
    if (path.endsWith('/me')) return route.fulfill({ status: 403, json: {} })
    if (path.endsWith('/csrf-token')) return route.fulfill({ json: { data: { csrf_token: 'test-token' } } })
    if (path.endsWith('/validate')) return route.fulfill({ json: { data: { valid: true } } })
    return route.fulfill({ json: { success: true, data: {} } })
  })
  fs.mkdirSync('test-results/user-recovery', { recursive: true })
  await page.setViewportSize({ width: 1440, height: 1000 })
  await page.goto('/forgot-password')
  await page.getByLabel('Email address').fill('user@example.test')
  await screenshot(page, { path: 'test-results/user-recovery/forgot-desktop.png', fullPage: true })
  await page.getByRole('button', { name: 'Submit', exact: true }).click()
  await expect(page.getByRole('status')).toContainText('does not confirm delivery')
  await page.goto('/reset-password#email=user%40example.test&token=' + 'a'.repeat(64))
  await page.getByLabel('New password').fill('New!Password123')
  await page.getByLabel('Confirm password').fill('New!Password123')
  expect(new URL(page.url()).hash).toBe('')
  await page.getByRole('button', { name: 'Submit', exact: true }).click()
  await expect(page.getByRole('status')).toContainText('Completed successfully')
  await page.goto('/verify-email#id=1&token=' + 'b'.repeat(64))
  await page.getByRole('button', { name: 'Confirm email' }).click()
  await expect(page.getByRole('status')).toContainText('Completed successfully')
})

test('Arabic dark mobile recovery is usable', async ({ page }) => {
  await page.addInitScript(() => { localStorage.setItem('taqaddomi.language', 'ar'); localStorage.setItem('taqaddomi.theme', 'dark') })
  await page.route('**/api/v1/user/auth/me', route => route.fulfill({ status: 401, json: {} }))
  await page.setViewportSize({ width: 390, height: 844 })
  await page.goto('/forgot-password')
  await expect(page.getByRole('heading', { name: 'نسيت كلمة المرور' })).toBeVisible()
  expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true)
  fs.mkdirSync('test-results/user-recovery', { recursive: true })
  await screenshot(page, { path: 'test-results/user-recovery/forgot-mobile-ar-dark.png', fullPage: true })
})

test('verification banner countdown and authenticated password change', async ({ page }) => {
  await fixture(page)
  await page.route('**/api/v1/user/auth/**', async route => {
    const path = new URL(route.request().url()).pathname
    if (path.endsWith('/me')) return route.fulfill({ json: { data: { id: 1, full_name: 'Test User', email_verified: false } } })
    if (path.endsWith('/csrf-token')) return route.fulfill({ json: { data: { csrf_token: 'test-token' } } })
    if (path.endsWith('/verification-status')) return route.fulfill({ json: { data: { verified: false, resend_after: 1 } } })
    if (path.endsWith('/verification-resend')) return route.fulfill({ json: { data: { submitted: true, resend_after: 60 } } })
    if (path.endsWith('/change-password')) expect(route.request().postDataJSON().current_password).toBe('Old!Password123')
    return route.fulfill({ json: { success: true, data: {} } })
  })
  await page.goto('/app')
  await expect(page.getByText('Verify your email before publishing', { exact: false })).toBeVisible()
  await expect(page.getByRole('button', { name: '1s', exact: true })).toBeDisabled()
  await page.getByRole('button', { name: 'Send verification link' }).click()
  await expect(page.getByRole('button', { name: '60s' })).toBeDisabled()
  await page.getByRole('button', { name: 'Account menu' }).click()
  await page.getByRole('link', { name: 'Change password' }).click()
  await page.getByLabel('Current password', { exact: true }).fill('Old!Password123')
  await page.getByLabel('New password', { exact: true }).fill('New!Password123')
  await page.getByLabel('Confirm password', { exact: true }).fill('New!Password123')
  await page.getByRole('button', { name: 'Submit', exact: true }).click()
  await expect(page.getByRole('status')).toContainText('Completed successfully')
})
