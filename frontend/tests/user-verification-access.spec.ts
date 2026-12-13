import { test, expect } from '@playwright/test'

for (const verified of [false, true]) {
  test(`${verified ? 'verified' : 'unverified'} account can enter the application and account settings`, async ({ page }) => {
    await page.route('**/api/v1/user/auth/**', route => {
      const path = new URL(route.request().url()).pathname
      return route.fulfill({ json: { success: true, data: path.endsWith('/verification-status')
        ? { verified, resend_after: verified ? 0 : 30 }
        : { id: 1, full_name: 'Access Test', username: 'access.test', email: 'access@example.test', email_verified: verified } } })
    })
    await page.goto('http://127.0.0.1:5175/login')
    await expect(page).toHaveURL('http://127.0.0.1:5175/app')
    await expect(page.getByRole('heading', { name: 'Access Test' })).toBeVisible()
    await expect(page.getByText('This is a temporary account screen', { exact: false })).toBeVisible()
    if (verified) await expect(page.getByText('You can use your account now.', { exact: false })).toHaveCount(0)
    else {
      await expect(page.getByText('You can use your account now.', { exact: false })).toBeVisible()
      await expect(page.getByRole('button', { name: /\d+s/ })).toBeDisabled()
    }
    await page.getByRole('link', { name: 'Change password' }).click()
    await expect(page.getByRole('heading', { name: 'Change password' })).toBeVisible()
    await expect(page.getByLabel('Current password', { exact: true })).toBeEnabled()
  })
}
