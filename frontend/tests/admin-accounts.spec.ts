import { expect, test } from '@playwright/test'
import type { Page } from '@playwright/test'
import fixture from './fixtures/accounts-contracts.json' with { type: 'json' }

const origin = 'http://127.0.0.1:5175'
const userId = fixture.userDetail.account.id
const administratorId = fixture.administratorDetail.account.id
const permissions = ['users.view', 'users.warn', 'users.suspend', 'users.restore_temporary', 'users.ban', 'users.restore_permanent',
  'moderation.actions.view', 'creators.view', 'plans.view', 'subscriptions.view', 'reports.view',
  'admins.view', 'admins.create', 'admins.update', 'admins.deactivate', 'admins.reactivate', 'admins.sessions.view',
  'admins.sessions.revoke', 'audit_logs.view', 'security_events.view']

async function backend(page: Page, ordinary = false) {
  const calls: { path: string; method: string; body: Record<string, unknown>; key?: string; params: URLSearchParams }[] = []
  let active = false
  let proof = false
  let failPath = ''
  let gate: Promise<void> | null = null
  let release = () => {}
  let forbiddenHistory = false
  let administratorActive = true
  let administratorPending = false
  await page.route('**/api/v1/admin/**', async (route) => {
    const request = route.request()
    const url = new URL(request.url())
    const path = url.pathname.replace('/api/v1/admin', '')
    const method = request.method()
    const body = request.postDataJSON() ?? {}
    calls.push({ path, method, body, key: request.headers()['idempotency-key'], params: url.searchParams })
    const ok = (data: unknown, status = 200) => route.fulfill({ status, json: { success: true, data } })
    if (path === '/auth/me') return ok({ authenticated: true, admin: { id: 1, full_name: 'Fixture Admin', role: ordinary ? 'admin' : 'super_admin' } })
    if (path === '/auth/permissions') return ok({ permissions: ordinary ? permissions.filter((permission) => !permission.startsWith('admins.') && !['users.ban', 'users.restore_permanent', 'audit_logs.view', 'security_events.view'].includes(permission)) : permissions })
    if (path === '/csrf-token') return ok({ csrf_token: 'test-csrf' })
    if (path === '/auth/reauth') { proof = true; return ok({ reauthenticated: true }) }
    if (method !== 'GET') {
      if (path.startsWith('/admins') || path.endsWith('/ban') || path.endsWith('/unban')) {
        if (!proof) return route.fulfill({ status: 403, json: { success: false, code: 'REAUTHENTICATION_REQUIRED' } })
        proof = false
      }
      if (gate) await gate
      if (path === failPath) return route.fulfill({ status: 409, json: { success: false, message: 'private server diagnostic' } })
      if (path.endsWith('/restore')) active = true
      if (path.endsWith('/suspend')) active = false
      if (path.endsWith('/deactivate')) administratorActive = false
      if (path.endsWith('/reactivate')) administratorActive = true
      if (path === '/admins') { administratorPending = true; return ok({ id: administratorId, invitation: { delivery_status: 'captured' } }, 201) }
      return ok(path.startsWith('/admins')
        ? { invitation: { delivery_status: 'captured' } }
        : { user_id: userId, account_status: active ? 'active' : 'suspended' })
    }
    if (path === '/users') {
      const pageNumber = Number(url.searchParams.get('page') ?? 1)
      const perPage = Number(url.searchParams.get('per_page') ?? 20)
      return ok({ ...fixture.users, items: fixture.users.items.map((item) => ({ ...item, id: pageNumber === 1 ? item.id : 25, account_status: active ? 'active' : item.account_status })),
        pagination: { current_page: pageNumber, per_page: perPage, last_page: Math.ceil(21 / perPage), total: 21 } })
    }
    if (path === '/users/statistics') return ok(fixture.userStatistics)
    if (path === '/users/' + userId) return ok({ ...fixture.userDetail,
      account: { ...fixture.userDetail.account, account_status: active ? 'active' : 'suspended', effective_account_status: active ? 'active' : 'suspended' } })
    if (path.endsWith('/activity-summary')) return ok(fixture.userActivity)
    if (path.endsWith('/moderation-history')) {
      if (forbiddenHistory) return route.fulfill({ status: 403, json: { success: false } })
      return ok({ ...fixture.userHistory, items: fixture.userHistory.items.map((action) => ({ ...action, ends_at: new Date(Date.now() + 3 * 86400000).toISOString(), status: active ? 'revoked' : 'active', revoked_at: active ? new Date().toISOString() : null })) })
    }
    if (path === '/admins') return ok({ ...fixture.administrators, pagination: { ...fixture.administrators.pagination, per_page: Number(url.searchParams.get('per_page') ?? 20) } })
    if (path === '/admins/statistics') return ok(fixture.administratorStatistics)
    if (path === '/admins/' + administratorId) return ok({ ...fixture.administratorDetail, account: {
      ...fixture.administratorDetail.account, is_active: administratorActive, two_factor_enabled: !administratorPending,
      enrollment_status: !administratorActive ? 'inactive' : administratorPending ? 'pending_enrollment' : 'active',
    } })
    if (path === '/admins/1') return ok({ ...fixture.administratorDetail, account: fixture.administrators.items.find((account) => account.role === 'super_admin') })
    if (path.endsWith('/activity-history')) return ok(fixture.administratorHistory)
    if (path.endsWith('/sessions')) return ok({ ...fixture.administratorSessions,
      items: [{ session_ref: 'b'.repeat(64), device: { browser: 'Edge' }, ip_address: '192.0.2.2', last_active_at: '2026-12-07T12:00:00Z' }],
      pagination: { current_page: 1, per_page: 20, last_page: 1, total: 1 } })
    return route.fulfill({ status: 404, json: { success: false } })
  })
  return { calls, active: () => { active = true }, fail: (path: string) => { failPath = path },
    delay: () => { gate = new Promise<void>((resolve) => { release = resolve }) }, release: () => { release(); gate = null },
    forbiddenHistory: () => { forbiddenHistory = true } }
}

async function review(page: Page, title: string) {
  await page.getByRole('button', { name: title, exact: true }).click()
  await page.getByLabel('Reason', { exact: true }).fill('Repeated synthetic community policy violations.')
  await page.getByRole('button', { name: 'Review action', exact: true }).click()
}
async function confirmProof(page: Page) {
  await page.getByLabel('Password', { exact: true }).fill('SyntheticPassword!42')
  await page.getByLabel('Authentication code', { exact: true }).fill('123456')
  await page.getByRole('button', { name: 'Confirm and continue', exact: true }).click()
}

test('user lists send server filters and pagination and preserve safe minor details', async ({ page }, info) => {
  const mock = await backend(page)
  await page.goto(origin + '/admin/users')
  await expect(page.getByRole('cell', { name: /Synthetic User/ })).toBeVisible()
  await page.getByLabel('Search', { exact: true }).fill('synthetic')
  await page.getByLabel('Stored status', { exact: true }).selectOption('suspended')
  await page.getByRole('button', { name: 'Advanced filters', exact: true }).click()
  await page.getByLabel('Age group', { exact: true }).selectOption('minor')
  await page.getByRole('button', { name: 'Apply filters' }).click()
  await page.getByLabel('Rows per page').selectOption('10')
  await expect.poll(() => mock.calls.some((call) => call.path === '/users' && call.params.get('search') === 'synthetic' && call.params.get('age_group') === 'minor')).toBe(true)
  await page.getByRole('button', { name: 'Next', exact: true }).click()
  await expect.poll(() => mock.calls.some((call) => call.path === '/users' && call.params.get('page') === '2')).toBe(true)
  await expect(page.getByRole('cell', { name: /#25/ })).toBeVisible()
  await page.evaluate(() => window.scrollTo(0, 0))
  await page.screenshot({ path: info.outputPath('users-desktop.png'), fullPage: true })
  await page.goto(origin + '/admin/users/' + userId)
  await expect(page.getByText('Detailed period and social activity is restricted by the account age policy.')).toBeVisible()
  await expect(page.getByText('Effective account status', { exact: true })).toBeVisible()
  await expect(page.getByText('Synthetic policy violation for a contract fixture.')).toBeVisible()
  await expect(page.getByText(fixture.administratorDetail.account.email)).toHaveCount(0)
})

test('ordinary Admin restores only a selected restriction without reauthentication', async ({ page }) => {
  const mock = await backend(page, true)
  await page.goto(origin + '/admin/users/' + userId)
  await expect(page.getByRole('button', { name: 'Ban user', exact: true })).toHaveCount(0)
  await review(page, 'Restore temporary restriction')
  await expect(page.getByRole('dialog')).toContainText('Other restrictions can remain effective')
  await page.getByRole('button', { name: 'Confirm action', exact: true }).click()
  await expect(page.getByRole('status')).toContainText('Action completed')
  const mutation = mock.calls.find((call) => call.path.endsWith('/restore'))
  expect(mutation?.body.moderation_action_id).toBe(fixture.userHistory.items[0].id)
  expect(mutation?.key).toBeTruthy()
  expect(mock.calls.some((call) => call.path === '/auth/reauth')).toBe(false)
})

test('suspension prevents double submission and permanent actions require fresh proof', async ({ page }) => {
  const mock = await backend(page)
  mock.active()
  await page.goto(origin + '/admin/users/' + userId)
  await page.getByRole('button', { name: 'Suspend user', exact: true }).click()
  const duration = page.getByLabel('Suspension duration (days)')
  await expect(duration.locator('option')).toHaveCount(5)
  await duration.selectOption('7')
  await page.getByLabel('Reason', { exact: true }).fill('Repeated synthetic community policy violations.')
  await page.getByRole('button', { name: 'Review action' }).click()
  mock.delay()
  await page.getByRole('button', { name: 'Confirm action', exact: true }).click()
  await expect(page.getByRole('button', { name: 'Confirm action', exact: true })).toBeDisabled()
  expect(mock.calls.filter((call) => call.path.endsWith('/suspend'))).toHaveLength(1)
  mock.release()
  await expect(page.getByRole('dialog')).toHaveCount(0)
  expect(mock.calls.find((call) => call.path.endsWith('/suspend'))?.body.duration_days).toBe(7)
  mock.fail('/users/' + userId + '/ban')
  await review(page, 'Ban user')
  await page.getByRole('button', { name: 'Confirm action', exact: true }).click()
  expect(mock.calls.filter((call) => call.path.endsWith('/ban'))).toHaveLength(0)
  await confirmProof(page)
  await expect(page.getByRole('alert')).toContainText('account state changed')
  await expect(page.getByRole('alert')).not.toContainText('private server diagnostic')
  await expect(page.getByLabel('Password', { exact: true })).toHaveValue('')
})

test('administrator mutation and session controls require Super Admin and proof', async ({ page }) => {
  const mock = await backend(page)
  await page.goto(origin + '/admin/administrators/' + administratorId)
  await expect(page.getByText(fixture.administratorDetail.account.email, { exact: true })).toBeVisible()
  await page.getByRole('button', { name: 'Edit administrator', exact: true }).click()
  await page.getByLabel('Full name').fill('Updated Synthetic Admin')
  await page.getByRole('button', { name: 'Review action' }).click()
  await page.getByRole('button', { name: 'Confirm action', exact: true }).click()
  await confirmProof(page)
  await expect(page.getByRole('dialog')).toHaveCount(0)
  expect(mock.calls.some((call) => call.method === 'PATCH' && call.body.full_name === 'Updated Synthetic Admin')).toBe(true)
  await page.getByRole('button', { name: 'Revoke session', exact: true }).click()
  await page.getByRole('button', { name: 'Review action' }).click()
  await page.getByRole('button', { name: 'Confirm action', exact: true }).click()
  await confirmProof(page)
  await expect(page.getByRole('dialog')).toHaveCount(0)
  expect(mock.calls.some((call) => call.method === 'DELETE' && call.path === '/admins/' + administratorId + '/sessions/' + 'b'.repeat(64))).toBe(true)
  expect(mock.calls.filter((call) => call.path === '/auth/reauth')).toHaveLength(2)
  await expect(page.getByText('Remote two-factor recovery is unavailable.')).toBeVisible()
})

test('ordinary Admin cannot enter administrator management', async ({ page }) => {
  const mock = await backend(page, true)
  await page.goto(origin + '/admin/administrators')
  await expect(page.getByText('Access denied', { exact: true })).toBeVisible()
  expect(mock.calls.some((call) => call.path.startsWith('/admins'))).toBe(false)
})

test('validation failures keep the moderation dialog open without exposing server text', async ({ page }) => {
  const mock = await backend(page)
  mock.active()
  await page.route('**/api/v1/admin/users/' + userId + '/warn', (route) => route.fulfill({
    status: 422, json: { success: false, message: 'private diagnostic', errors: { reason: ['private reason diagnostic'] } },
  }))
  await page.goto(origin + '/admin/users/' + userId)
  await review(page, 'Warn user')
  await page.getByRole('button', { name: 'Confirm action', exact: true }).click()
  await expect(page.getByRole('alert')).toContainText('Review the indicated fields')
  await expect(page.getByRole('alert')).toContainText('Reason')
  await expect(page.getByRole('alert')).not.toContainText('private')
  await expect(page.getByRole('dialog')).toBeVisible()
  await expect(page.getByRole('status')).toHaveCount(0)
})

test('administrator invitations and activation follow confirmed backend transitions', async ({ page }) => {
  const mock = await backend(page)
  await page.goto(origin + '/admin/administrators')
  await page.getByRole('button', { name: 'Invite administrator', exact: true }).click()
  await page.getByLabel('Full name').fill('New Synthetic Admin')
  await page.getByLabel('Username', { exact: true }).fill('synthetic_admin')
  await page.getByLabel('Email address', { exact: true }).fill('fixture@example.test')
  await page.getByRole('button', { name: 'Review action' }).click()
  await page.getByRole('button', { name: 'Confirm action', exact: true }).click()
  await confirmProof(page)
  await expect(page).toHaveURL(origin + '/admin/administrators/' + administratorId)
  await expect(page.getByText('Invitation delivery: Captured by test transport', { exact: true })).toBeVisible()
  const create = mock.calls.find((call) => call.method === 'POST' && call.path === '/admins')
  expect(Object.keys(create?.body ?? {}).sort()).toEqual(['email', 'full_name', 'username'])
  for (const title of ['Resend invitation', 'Deactivate administrator', 'Reactivate administrator']) {
    await review(page, title)
    await page.getByRole('button', { name: 'Confirm action', exact: true }).click()
    await confirmProof(page)
    await expect(page.getByRole('dialog')).toHaveCount(0)
  }
  expect(mock.calls.filter((call) => call.path === '/auth/reauth')).toHaveLength(4)
})

test('Super Admin detail offers no cross-account mutations or session requests', async ({ page }) => {
  const mock = await backend(page)
  await page.goto(origin + '/admin/administrators/1')
  await expect(page.getByRole('heading', { name: 'Administrators #1' })).toBeVisible()
  await expect(page.getByRole('button', { name: 'Deactivate administrator', exact: true })).toHaveCount(0)
  await expect(page.getByRole('button', { name: 'Edit administrator', exact: true })).toHaveCount(0)
  expect(mock.calls.some((call) => call.path === '/admins/1/sessions')).toBe(false)
})

test('Arabic dark users page fits mobile', async ({ page }, info) => {
  await backend(page, true)
  await page.addInitScript(() => { localStorage.setItem('taqaddomi.language', 'ar'); localStorage.setItem('taqaddomi.theme', 'dark') })
  await page.setViewportSize({ width: 390, height: 844 })
  await page.goto(origin + '/admin/users')
  await expect(page.getByRole('heading', { name: 'المستخدمون', exact: true })).toBeVisible()
  await expect(page.getByRole('cell', { name: /Synthetic User/ })).toBeVisible()
  expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true)
  await page.screenshot({ path: info.outputPath('users-mobile-ar.png'), fullPage: true })
})

test('advanced filters are staged, retained as chips, and reset pagination independently', async ({ page }) => {
  const mock = await backend(page)
  await page.goto(origin + '/admin/users')
  await expect(page.getByRole('cell', { name: /Synthetic User/ })).toBeVisible()
  await expect(page.getByLabel('Email verified', { exact: true })).toHaveCount(0)
  await expect(page.getByRole('button', { name: /Remove filter:/ })).toHaveCount(0)
  await page.getByRole('button', { name: 'Advanced filters', exact: true }).click()
  const baseline = mock.calls.filter((call) => call.path === '/users').length
  for (const [label, value] of [['Email verified', '1'], ['Visibility', 'private'], ['Age group', 'adult'], ['Active creator', '0'], ['Plan', 'premium']]) {
    await page.getByLabel(label, { exact: true }).selectOption(value)
  }
  await page.getByLabel('Registered from').fill('2026-01-01')
  await page.getByLabel('Registered to').fill('2026-12-07')
  expect(mock.calls.filter((call) => call.path === '/users')).toHaveLength(baseline)
  await page.getByRole('button', { name: 'Apply filters', exact: true }).click()
  await expect(page.getByRole('button', { name: 'Advanced filters 7' })).toBeVisible()
  await expect(page.getByRole('button', { name: /Remove filter:/ })).toHaveCount(7)
  await expect.poll(() => mock.calls.some((call) => call.params.get('email_verified') === '1' && call.params.get('is_creator') === '0'
    && call.params.get('plan') === 'premium' && call.params.get('registered_from') === '2026-01-01' && call.params.get('registered_to') === '2026-12-07')).toBe(true)
  await page.getByRole('button', { name: 'Next', exact: true }).click()
  await expect(page.getByText('Page 2 of 2', { exact: true })).toBeVisible()
  await page.getByRole('button', { name: 'Remove filter: Age group: Adult', exact: true }).click()
  await expect(page.getByText('Page 1 of 2', { exact: true })).toBeVisible()
  await page.getByRole('button', { name: /Advanced filters/ }).click()
  await expect(page.getByLabel('Age group', { exact: true })).toHaveValue('')
  await expect(page.getByLabel('Plan', { exact: true })).toHaveValue('premium')
  await page.getByLabel('Plan', { exact: true }).selectOption('free')
  await page.keyboard.press('Escape')
  await expect(page.getByRole('button', { name: 'Remove filter: Plan: Premium', exact: true })).toBeVisible()
  await expect(page.getByRole('button', { name: /Advanced filters/ })).toBeFocused()
  await page.getByRole('button', { name: 'Clear filters', exact: true }).click()
  await expect(page.getByRole('button', { name: /Remove filter:/ })).toHaveCount(0)
  expect(mock.calls.filter((call) => call.path === '/users/statistics')).toHaveLength(1)
})

test('administrator sorting, page size and advanced filters preserve supported parameters', async ({ page }) => {
  const mock = await backend(page)
  await page.goto(origin + '/admin/administrators')
  await expect(page.getByRole('cell', { name: /super_admin/ })).toHaveCount(0)
  await page.getByLabel('Sort by', { exact: true }).selectOption('last_login_at:asc')
  await page.getByLabel('Rows per page').selectOption('50')
  await page.getByRole('button', { name: 'Advanced filters', exact: true }).click()
  await page.getByLabel('Role', { exact: true }).selectOption('admin')
  await page.getByLabel('Active', { exact: true }).selectOption('0')
  await page.getByRole('button', { name: 'Apply filters', exact: true }).click()
  await expect.poll(() => mock.calls.some((call) => call.path === '/admins' && call.params.get('sort_by') === 'last_login_at'
    && call.params.get('sort_direction') === 'asc' && call.params.get('per_page') === '50' && call.params.get('is_active') === '0' && call.params.get('role') === 'admin')).toBe(true)
  await page.getByRole('button', { name: /Advanced filters/ }).click()
  await page.getByRole('button', { name: 'Reset', exact: true }).click()
  await expect(page.getByRole('button', { name: /Remove filter:/ })).toHaveCount(0)
  await expect(page.getByLabel('Sort by', { exact: true })).toHaveValue('last_login_at:asc')
})

test('search debounces, cancels stale reads and renders empty pagination', async ({ page }) => {
  await backend(page)
  let release = () => {}
  const pending = new Promise<void>((resolve) => { release = resolve })
  let oldStarted = false
  let oldFinished = false
  const searches: string[] = []
  await page.route('**/api/v1/admin/users?**', async (route) => {
    const search = new URL(route.request().url()).searchParams.get('search')
    if (!search) return route.fallback()
    searches.push(search)
    if (search === 'old') { oldStarted = true; await pending }
    await route.fulfill({ json: { success: true, data: { ...fixture.users,
      items: search === 'none' ? [] : fixture.users.items.map((item) => ({ ...item, full_name: search })),
      pagination: { current_page: 1, per_page: 20, total: search === 'none' ? 0 : 1, last_page: 1 } } } })
    if (search === 'old') oldFinished = true
  })
  await page.goto(origin + '/admin/users')
  await expect(page.getByRole('cell', { name: /Synthetic User/ })).toBeVisible()
  await page.getByLabel('Search', { exact: true }).fill('o')
  await page.getByLabel('Search', { exact: true }).fill('ol')
  await page.getByLabel('Search', { exact: true }).fill('old')
  await expect.poll(() => oldStarted).toBe(true)
  expect(searches).toEqual(['old'])
  await page.getByLabel('Search', { exact: true }).fill('new')
  await expect(page.getByRole('cell', { name: /new/ })).toBeVisible()
  release()
  await expect.poll(() => oldFinished).toBe(true)
  await expect(page.getByRole('cell', { name: /old/ })).toHaveCount(0)
  await page.getByLabel('Search', { exact: true }).fill('none')
  await expect(page.getByText('No matching accounts.', { exact: true })).toBeVisible()
  await expect(page.getByText('Showing 0–0 of 0 results', { exact: true })).toBeVisible()
  await expect(page.getByRole('button', { name: 'Previous', exact: true })).toBeDisabled()
  await expect(page.getByRole('button', { name: 'Next', exact: true })).toBeDisabled()
})

for (const administrators of [false, true]) {
  for (const mobile of [false, true]) {
    test(`compact ${administrators ? 'administrators' : 'users'} layout at ${mobile ? 'Arabic dark mobile' : 'English desktop'}`, async ({ page }, info) => {
      await backend(page)
      await page.setViewportSize(mobile ? { width: 390, height: 844 } : { width: 1440, height: 960 })
      if (mobile) await page.addInitScript(() => { localStorage.setItem('taqaddomi.language', 'ar'); localStorage.setItem('taqaddomi.theme', 'dark') })
      await page.goto(origin + (administrators ? '/admin/administrators' : '/admin/users'))
      await expect(page.getByRole('table')).toBeVisible()
      expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true)
      expect(await page.getByRole('table').evaluate((table) => table.getBoundingClientRect().top < innerHeight)).toBe(true)
      expect(await page.locator('[data-slot="table-container"]').evaluate((container) => container.scrollWidth <= container.clientWidth)).toBe(true)
      await page.screenshot({ path: info.outputPath('table.png'), fullPage: true, animations: 'disabled' })
      await page.getByRole('button', { name: mobile ? 'مرشحات متقدمة' : 'Advanced filters', exact: true }).click()
      await expect(page.getByRole('dialog')).toBeVisible()
      expect(await page.getByRole('dialog').evaluate((panel) => panel.scrollWidth <= panel.clientWidth)).toBe(true)
      await page.screenshot({ path: info.outputPath('advanced-filters.png'), fullPage: true, animations: 'disabled' })
    })
  }
}
