import { test, expect, fixture } from './user-mocks'

for (const verified of [false, true]) {
  test(`${verified ? 'verified' : 'unverified'} account can enter the application and account settings`, async ({ page }) => {
    await fixture(page)
    await page.route('**/api/v1/user/auth/**', route => {
      const path = new URL(route.request().url()).pathname
      return route.fulfill({ json: { success: true, data: path.endsWith('/verification-status')
        ? { verified, resend_after: verified ? 0 : 30 }
        : { id: 1, full_name: 'Access Test', username: 'access.test', email: 'access@example.test', email_verified: verified } } })
    })
    await page.goto('/login')
    await expect(page).toHaveURL('/app')
    await expect(page.locator('.profile-copy strong')).toHaveText('Access Test')
    await expect(page.locator('#greeting-name')).toHaveText('Access')
    await expect(page.getByRole('heading', { name: 'Weekly rhythm' })).toBeVisible()
    if (verified) await expect(page.getByText('You can use your account now.', { exact: false })).toHaveCount(0)
    else {
      await expect(page.getByText('You can use your account now.', { exact: false })).toBeVisible()
      await expect(page.getByRole('button', { name: /\d+s/ })).toBeDisabled()
    }
    await page.getByRole('button', { name: 'Account menu' }).click()
    await page.getByRole('link', { name: 'Change password' }).click()
    await expect(page.getByRole('heading', { name: 'Change password' })).toBeVisible()
    await expect(page.getByLabel('Current password', { exact: true })).toBeEnabled()
  })
}
