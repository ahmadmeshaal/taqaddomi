import { test, expect } from '@playwright/test'
import fs from 'node:fs'

test('registration validation, actual response shape and protected identity', async ({ page }) => {
  let authenticated = false, registrations = 0
  await page.route('**/api/v1/user/auth/**', async route => {
    const path = new URL(route.request().url()).pathname.split('/').pop()
    if (path === 'csrf-token') return route.fulfill({ json: { data: { csrf_token: 'test-proof' } } })
    if (path === 'register') { registrations++; authenticated = true; expect(route.request().headers()['x-csrf-token']).toBe('test-proof'); return route.fulfill({ status: 201, json: { success: true, data: { id: 1, full_name: 'Test User', username: 'test.user', email: 'user@example.test', email_verified: false } } }) }
    if (path === 'logout') { authenticated = false; return route.fulfill({ json: { success: true } }) }
    return route.fulfill({ status: authenticated ? 200 : 401, json: authenticated ? { data: { id: 1, full_name: 'Test User' } } : { success: false } })
  })
  await page.goto('http://127.0.0.1:5175/register')
  await page.getByLabel('Full name', { exact: true }).fill('Test User')
  await page.getByLabel('Username', { exact: true }).fill('test.user')
  await page.getByLabel('Email address').fill('user@example.test')
  await page.getByLabel('Date of birth').fill('2000-01-01')
  await page.getByLabel('Password', { exact: true }).fill('weak')
  await page.getByLabel('Confirm password').fill('weak')
  await page.getByRole('button', { name: 'Create account', exact: true }).click()
  await expect(page.getByRole('alert')).toBeVisible()
  expect(registrations).toBe(0)
  await page.getByLabel('Password', { exact: true }).fill('Safe!Password123')
  await page.getByLabel('Confirm password').fill('Safe!Password123')
  await page.getByRole('button', { name: 'Create account', exact: true }).click()
  await expect(page.getByRole('heading', { name: 'Test User' })).toBeVisible()
  await page.getByRole('button', { name: 'Log out' }).click()
  await expect(page.getByRole('heading', { name: 'Welcome back' })).toBeVisible()
})

test('desktop and Arabic dark mobile authentication layouts', async ({ page }) => {
  await page.route('**/api/v1/user/auth/me', route => route.fulfill({ status: 401, json: { success: false } }))
  fs.mkdirSync('artifacts/user-auth', { recursive: true })
  await page.setViewportSize({ width: 1440, height: 1000 })
  await page.goto('http://127.0.0.1:5175/login')
  await expect(page.getByRole('heading', { name: 'Welcome back' })).toBeVisible()
  await page.screenshot({ path: 'artifacts/user-auth/login-desktop.png', fullPage: true })
  await page.goto('http://127.0.0.1:5175/register')
  await expect(page.getByText('8–128 characters', { exact: false })).toBeVisible()
  await page.screenshot({ path: 'artifacts/user-auth/register-desktop.png', fullPage: true })
  await page.getByRole('button', { name: 'العربية' }).click()
  await page.evaluate(() => localStorage.setItem('taqaddomi.theme', 'dark'))
  await page.reload()
  await page.setViewportSize({ width: 390, height: 844 })
  await expect(page.locator('html')).toHaveAttribute('dir', 'rtl')
  await expect(page.locator('html')).toHaveClass(/dark/)
  await expect(page.getByRole('heading', { name: 'إنشاء حساب' })).toBeVisible()
  expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true)
  await page.screenshot({ path: 'artifacts/user-auth/register-mobile-ar-dark.png', fullPage: true })
})
