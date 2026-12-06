import { expect, test } from '@playwright/test'

const development = 'http://127.0.0.1:5175'
const production = 'http://127.0.0.1:4173'
test.beforeEach(async ({ page }) => {
  await page.route('**/api/v1/admin/auth/me', (route) => route.fulfill({ status: 401, json: { success: false, code: 'UNAUTHENTICATED' } }))
})

test('desktop preview supports navigation and theme without calling the admin API', async ({ page }, info) => {
  const calls: string[] = []
  page.on('request', (request) => {
    if (request.url().includes('/api/v1/admin')) calls.push(request.url())
  })
  await page.setViewportSize({ width: 1440, height: 1000 })
  await page.emulateMedia({ colorScheme: 'light' })
  await page.goto(`${development}/admin-preview/dashboard`)
  await expect(page.getByRole('heading', { name: 'Dashboard', exact: true })).toBeVisible()
  await expect(page.getByRole('link', { name: 'Dashboard', exact: true })).toHaveAttribute('aria-current', 'page')
  await expect(page.getByText('Unavailable', { exact: true })).toHaveCount(4)
  await page.screenshot({ path: info.outputPath('dashboard-desktop.png'), fullPage: true })
  await page.getByRole('button', { name: 'Toggle sidebar' }).click()
  await expect(page.getByRole('button', { name: 'Toggle sidebar' })).toHaveAttribute('aria-expanded', 'false')
  await page.getByRole('link', { name: 'Analytics', exact: true }).click()
  await expect(page.getByRole('heading', { name: 'Analytics' })).toBeVisible()
  await expect(page.getByText('Integration pending')).toBeVisible()
  await page.getByRole('button', { name: 'Theme', exact: true }).click()
  await page.getByRole('menuitemradio', { name: 'Dark' }).click()
  await expect(page.locator('html')).toHaveClass('dark')
  await page.reload()
  await expect(page.locator('html')).toHaveClass('dark')
  await page.getByRole('button', { name: 'Theme', exact: true }).click()
  await page.getByRole('menuitemradio', { name: 'System' }).click()
  await expect(page.locator('html')).not.toHaveClass('dark')
  await page.emulateMedia({ colorScheme: 'dark' })
  await expect(page.locator('html')).toHaveClass('dark')
  expect(calls).toEqual([])
})

test('tablet and mobile fit, and the Arabic drawer supports keyboard close', async ({ page }, info) => {
  await page.setViewportSize({ width: 768, height: 1024 })
  await page.goto(`${development}/admin-preview/dashboard`)
  await expect(page.getByRole('heading', { name: 'Dashboard', exact: true })).toBeVisible()
  const fits = () => page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)
  expect(await fits()).toBe(true)
  await page.setViewportSize({ width: 390, height: 844 })
  await page.getByRole('button', { name: 'Language' }).click()
  await page.getByRole('menuitemradio', { name: 'العربية' }).click()
  await expect(page.locator('html')).toHaveAttribute('lang', 'ar')
  await expect(page.locator('html')).toHaveAttribute('dir', 'rtl')
  await page.getByRole('button', { name: 'المظهر' }).click()
  await page.getByRole('menuitemradio', { name: 'داكن' }).click()
  await expect(page.locator('html')).toHaveClass('dark')
  await page.keyboard.press('Escape')
  await expect(page.getByRole('menuitemradio', { name: 'داكن' })).toBeHidden()
  expect(await fits()).toBe(true)
  await page.screenshot({ path: info.outputPath('dashboard-mobile-ar.png'), fullPage: true })
  await page.getByRole('button', { name: 'التنقّل', exact: true }).focus()
  await page.keyboard.press('Enter')
  const drawer = page.getByRole('dialog', { name: 'التنقّل' })
  await expect(drawer).toBeVisible()
  await expect(drawer).toHaveAttribute('data-side', 'right')
  await page.keyboard.press('Escape')
  await expect(drawer).toBeHidden()
  await expect(page.getByRole('button', { name: 'التنقّل', exact: true })).toBeFocused()
  await page.getByRole('button', { name: 'اللغة' }).click()
  await page.getByRole('menuitemradio', { name: 'English' }).click()
  await expect(page.locator('html')).toHaveAttribute('dir', 'ltr')
})

test('protected routes and the production preview URL fail closed', async ({ page }) => {
  for (const [origin, paths] of [[development, ['/admin/dashboard']], [production, ['/admin/dashboard', '/admin/users', '/admin-preview/dashboard']]] as const) {
    for (const path of paths) {
      await page.goto(origin + path)
      await expect(page).toHaveURL(origin + '/admin/login')
      await expect(page.getByRole('heading', { name: 'Admin sign-in' })).toBeVisible()
      await expect(page.getByLabel('Email address')).toBeVisible()
      if (origin === production) await expect(page.getByRole('link', { name: 'Open layout preview' })).toHaveCount(0)
    }
  }
  await page.goto(production + '/admin/2fa')
  await expect(page.getByRole('heading', { name: 'Admin sign-in' })).toBeVisible()
})

test('admin client uses rotated CSRF headers and maps backend errors', async ({ page }) => {
  const headers: (string | undefined)[] = []
  const failures = [
    [403, 'REAUTHENTICATION_REQUIRED'],
    [422, 'VALIDATION_ERROR'],
    [401, 'UNAUTHENTICATED'],
    [419, 'CSRF_TOKEN_MISMATCH'],
  ] as const
  let writes = 0
  await page.route('**/api/v1/admin/**', async (route) => {
    const request = route.request()
    if (request.url().endsWith('/auth/me')) {
      await route.fulfill({ status: 401, json: { success: false, code: 'UNAUTHENTICATED' } })
      return
    }
    if (request.url().endsWith('/csrf-token')) {
      await route.fulfill({ json: { success: true, data: { csrf_token: 'test-bootstrap' } } })
      return
    }
    headers.push(request.headers()['x-csrf-token'])
    if (writes++ === 0) {
      await route.fulfill({ json: { success: true, data: { csrf_token: 'test-rotation' } } })
      return
    }
    const [status, code] = failures[writes - 2]
    await route.fulfill({ status, json: { success: false, code, errors: status === 422 ? { value: ['Invalid value.'] } : undefined } })
  })
  await page.goto(development + '/admin/login')
  // Import the client directly so the visual preview never issues these requests.
  const errors = await page.evaluate(async (modulePath) => {
    const { default: api, getCsrfToken } = await import(modulePath)
    await getCsrfToken()
    await api.post('/auth/login', {})
    const result = []
    for (let i = 0; i < 4; i++) {
      try {
        await api.patch('/settings/dashboard.timezone', {})
      } catch (error) {
        const failure = error as { kind: string; fields?: Record<string, string[]> }
        result.push({ kind: failure.kind, fields: failure.fields ?? null })
      }
    }
    return result
  }, '/src/features/admin/api/adminApi.ts')
  expect(headers).toEqual(['test-bootstrap', 'test-rotation', 'test-rotation', 'test-rotation', undefined])
  expect(errors).toEqual([
    { kind: 'reauthentication', fields: null },
    { kind: 'validation', fields: { value: ['Invalid value.'] } },
    { kind: 'unauthorized', fields: null },
    { kind: 'csrf', fields: null },
  ])
})
