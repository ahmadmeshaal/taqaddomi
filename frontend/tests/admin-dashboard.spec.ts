import { expect, test } from '@playwright/test'
import type { Page } from '@playwright/test'
import contracts from './fixtures/dashboard-contracts.json' with { type: 'json' }

const origin = 'http://127.0.0.1:5175'
const analyticsGrants = ['dashboard.view', 'dashboard.analytics.view', 'reports.view', 'creators.view',
  'marketplace.products.view', 'marketplace.purchases.view', 'plans.view', 'subscriptions.view', 'ai.analytics.view', 'ai.usage.view']
type Endpoint = keyof typeof contracts

async function backend(page: Page, ordinary = false) {
  const requests: { endpoint: string; params: URLSearchParams }[] = []
  let fail = ''
  let expired = false
  let gate: Promise<void> | null = null
  let release = () => {}
  let overview = structuredClone(contracts.overview)
  const emptyEndpoints = new Set<string>()
  await page.route('**/api/v1/admin/**', async (route) => {
    const url = new URL(route.request().url())
    const path = url.pathname.replace('/api/v1/admin', '')
    const ok = (data: unknown) => route.fulfill({ json: { success: true, data } })
    if (path === '/auth/me') return ok({ authenticated: true, admin: { id: 71, full_name: 'Fixture Administrator', role: ordinary ? 'admin' : 'super_admin' } })
    if (path === '/auth/permissions') return ok({ permissions: ordinary ? ['dashboard.view', 'reports.view', 'users.view'] : analyticsGrants })
    if (path === '/csrf-token') return ok({ csrf_token: 'test-csrf' })
    if (path === '/auth/logout') return ok({ authenticated: false })
    if (path === '/auth/login') return ok({ authenticated: false, two_factor_required: true, csrf_token: 'pending-test' })
    if (path === '/auth/2fa/verify') return ok({ authenticated: true, csrf_token: 'verified-test' })
    if (path.startsWith('/dashboard/')) {
      const endpoint = path.slice('/dashboard/'.length) as Endpoint
      requests.push({ endpoint, params: url.searchParams })
      if (expired) return route.fulfill({ status: 401, json: { success: false, code: 'UNAUTHENTICATED' } })
      if (gate) await gate
      if (fail === endpoint) return route.fulfill({ status: 500, json: { success: false } })
      const data = endpoint === 'overview' ? structuredClone(overview) : structuredClone(contracts[endpoint])
      if (emptyEndpoints.has(endpoint)) {
        if ('items' in data) data.items = []
        if ('entries_series' in data) data.entries_series = []
      }
      if (!data) return route.fulfill({ status: 404, json: { success: false } })
      return ok(data)
    }
    return route.fulfill({ status: 401, json: { success: false, code: 'UNAUTHENTICATED' } })
  })
  return { requests, fail: (value: string) => { fail = value }, expire: () => { expired = true },
    delay: () => { gate = new Promise<void>((resolve) => { release = resolve }) },
    release: () => { release(); gate = null }, overview: (value: typeof overview) => { overview = value },
    empty: (endpoint: string) => { emptyEndpoints.add(endpoint) } }
}

test('real Laravel response fixtures render overview and all authorized analytics modules', async ({ page }, info) => {
  const mock = await backend(page)
  await page.setViewportSize({ width: 1440, height: 1100 })
  await page.goto(origin + '/admin/dashboard')
  await expect(page.getByRole('heading', { name: 'Weekly Active Progress Makers', exact: true })).toBeVisible()
  await expect(page.getByText('Welcome, Fixture Administrator')).toBeVisible()
  await expect(page.getByTestId('dashboard-chart')).toHaveCount(3)
  await expect(page.getByText('Reporting timezone:')).toContainText('Asia/Amman')
  await page.screenshot({ path: info.outputPath('dashboard-desktop.png'), fullPage: true })
  await page.getByRole('link', { name: 'Analytics', exact: true }).click()
  for (const [endpoint, label] of [
    ['user-growth', 'Users & growth'], ['progress-activity', 'Progress activity'], ['trackers', 'Trackers'],
    ['engagement', 'Social engagement'], ['moderation', 'Moderation'], ['creators', 'Creators'],
    ['marketplace', 'Marketplace'], ['subscriptions', 'Subscriptions'], ['ai-usage', 'AI usage'],
  ]) {
    await page.getByLabel('Analytics section', { exact: true }).selectOption(endpoint)
    await expect(page.getByRole('heading', { name: label, exact: true })).toBeVisible()
    await expect(page.getByTestId('dashboard-chart').first()).toBeVisible()
    if (endpoint === 'marketplace') await expect(page.getByText('Real revenue is unavailable', { exact: false })).toBeVisible()
    if (endpoint === 'ai-usage') {
      await expect(page.locator('.metric-card').filter({ hasText: 'Recorded input tokens' })).toContainText('Unavailable')
    }
  }
  expect(new Set(mock.requests.map((request) => request.endpoint)).size).toBe(12)
  expect(mock.requests.filter((request) => request.endpoint === 'user-growth')).toHaveLength(1)
})

test('ordinary Admin requests only the three authorized overview endpoints', async ({ page }) => {
  const mock = await backend(page, true)
  await page.goto(origin + '/admin/dashboard')
  await expect(page.getByText('Detailed analytics require additional permissions.')).toBeVisible()
  expect(mock.requests.map((request) => request.endpoint).sort()).toEqual(['attention-required', 'overview', 'recent-activity'])
  await expect(page.getByRole('link', { name: 'Analytics', exact: true })).toHaveCount(0)
  await page.goto(origin + '/admin/analytics')
  await expect(page.getByText('Access denied', { exact: true })).toBeVisible()
  expect(mock.requests).toHaveLength(3)
})

test('filters send supported parameters and partial failure preserves available sections', async ({ page }) => {
  const mock = await backend(page)
  mock.fail('user-growth')
  mock.delay()
  const overview = structuredClone(contracts.overview)
  overview.users.total = 0
  // Missing values must remain unknown rather than becoming zero.
  delete (overview.progress as Partial<typeof overview.progress>).active_trackers
  mock.overview(overview)
  await page.goto(origin + '/admin/dashboard')
  await expect(page.getByText('Loading dashboard…').first()).toBeVisible()
  mock.release()
  await expect(page.getByText('This section could not be refreshed.')).toBeVisible()
  await expect(page.locator('.metric-card').filter({ hasText: 'Active trackers' })).toContainText('Unavailable')
  await expect(page.locator('.metric-card').filter({ hasText: /^Users/ }).locator('.metric-value')).toHaveText('0')
  mock.fail('')
  await page.getByRole('button', { name: 'Try again' }).click()
  await expect(page.getByText('This section could not be refreshed.')).toHaveCount(0)
  await page.getByLabel('Reporting period', { exact: true }).selectOption('this_week')
  await expect.poll(() => mock.requests.some((request) => request.params.get('period') === 'this_week')).toBe(true)
  await page.getByLabel('Chart interval').selectOption('week')
  await expect.poll(() => mock.requests.some((request) => request.params.get('granularity') === 'week')).toBe(true)
  await page.getByLabel('Reporting period', { exact: true }).selectOption('custom')
  await page.getByLabel('From', { exact: true }).fill('2026-11-01')
  await page.getByLabel('To', { exact: true }).fill('2026-11-30')
  await page.getByRole('button', { name: 'Apply dates' }).click()
  await expect.poll(() => mock.requests.some((request) => request.params.get('period') === 'custom'
    && request.params.get('from') === '2026-11-01' && request.params.get('to') === '2026-11-30')).toBe(true)
})

test('refresh failure and session expiration clear protected dashboard data', async ({ page }) => {
  const mock = await backend(page)
  await page.goto(origin + '/admin/dashboard')
  await expect(page.getByTestId('dashboard-chart')).toHaveCount(3)
  mock.fail('overview')
  await page.getByRole('button', { name: 'Refresh', exact: true }).click()
  await expect(page.getByText(/Previously loaded data is shown/)).toBeVisible()
  mock.expire()
  await page.getByRole('button', { name: 'Refresh', exact: true }).click()
  await expect(page).toHaveURL(origin + '/admin/login')
  await expect(page.getByRole('heading', { name: 'Weekly Active Progress Makers', exact: true })).toHaveCount(0)
})

test('Arabic dark dashboard fits mobile and exposes accessible chart tables', async ({ page }, info) => {
  await backend(page)
  await page.addInitScript(() => { localStorage.setItem('taqaddomi.language', 'ar'); localStorage.setItem('taqaddomi.theme', 'dark') })
  await page.setViewportSize({ width: 390, height: 844 })
  await page.goto(origin + '/admin/dashboard')
  await expect(page.getByTestId('dashboard-chart')).toHaveCount(3)
  await expect(page.locator('html')).toHaveAttribute('dir', 'rtl')
  await expect(page.locator('html')).toHaveClass('dark')
  expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true)
  await page.getByText('عرض بيانات الرسم', { exact: true }).first().click()
  await expect(page.getByRole('table').first()).toBeVisible()
  await page.evaluate(() => window.scrollTo(0, 0))
  await page.screenshot({ path: info.outputPath('dashboard-mobile-ar.png'), fullPage: true })
})

test('empty feeds and chart datasets show explicit empty states', async ({ page }) => {
  const mock = await backend(page)
  mock.empty('recent-activity')
  mock.empty('progress-activity')
  await page.goto(origin + '/admin/dashboard')
  await expect(page.getByText('No records returned.')).toHaveCount(2)
  await expect(page.getByRole('heading', { name: 'Weekly Active Progress Makers', exact: true })).toBeVisible()
})

test('logout clears cached dashboard values before a new session renders', async ({ page }) => {
  const mock = await backend(page)
  await page.goto(origin + '/admin/dashboard')
  await expect(page.getByTestId('dashboard-chart')).toHaveCount(3)
  await page.getByRole('button', { name: 'Account', exact: true }).click()
  await page.getByRole('menuitem', { name: 'Sign out' }).click()
  await expect(page).toHaveURL(origin + '/admin/login')
  const overview = structuredClone(contracts.overview)
  overview.users.total = 99
  mock.overview(overview)
  mock.delay()
  await page.getByLabel('Email address').fill('fixture@example.test')
  await page.getByLabel('Password', { exact: true }).fill('SyntheticPassword!42')
  await page.getByRole('button', { name: 'Sign in', exact: true }).click()
  await page.getByLabel('Authentication code', { exact: true }).fill('123456')
  await page.getByRole('button', { name: 'Verify identity' }).click()
  await expect(page).toHaveURL(origin + '/admin/dashboard')
  await expect(page.getByText('Loading dashboard…').first()).toBeVisible()
  await expect(page.locator('.metric-card')).toHaveCount(0)
  mock.release()
  await expect(page.locator('.metric-card').filter({ hasText: /^Users/ }).locator('.metric-value')).toHaveText('99')
})
