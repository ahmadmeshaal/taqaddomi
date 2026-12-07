import { test, expect } from '@playwright/test'
import type { Page } from '@playwright/test'
const grants = ['notifications.view', 'notifications.broadcast', 'notifications.manage', 'audit_logs.view', 'security_events.view', 'security.settings.manage', 'system_settings.view', 'system_settings.manage']
async function mock(page: Page, permissions = grants) {
  const calls: string[] = []
  await page.route('**/api/v1/admin/**', async (route) => {
    const path = new URL(route.request().url()).pathname.replace('/api/v1/admin', ''); calls.push(path)
    const ok = (data: unknown) => route.fulfill({ json: { success: true, data } })
    if (path === '/auth/me') return ok({ authenticated: true, admin: { id: 1, full_name: 'Synthetic operations administrator', role: 'super_admin' } })
    if (path === '/auth/permissions') return ok({ permissions })
    if (path === '/csrf-token') return ok({ csrf_token: 'synthetic-csrf' })
    if (path.endsWith('/statistics')) return ok({ total: 1, retained_records: 1, read_records: 0, unread_records: 1, broadcast_records: 1, created_today: 1, active: 1, inactive: 0, due: 0, upcoming: 0, recorded_sent: 0, total_recorded: 1, recorded_authentication_failures: 1, administrative_events: 1, account_security_changes: 0, trend: [{ date: '2026-12-07', count: 1 }] })
    if (path === '/security/settings') return ok({ admin_totp_required: true, csrf_required: true, reauthentication_single_use: true, session_idle_minutes: 30, metadata: 'POISON_SECRET' })
    if (path === '/security/overview') return ok({ recorded_audit_logs: 1, recorded_security_events: 1, recorded_authentication_failures: 0, ip_address: 'POISON_IP' })
    if (path === '/notifications/broadcasts/preview') return ok({ eligible_recipients: 3, audience: 'adult_users', membership: 'evaluated_at_delivery' })
    if (path === '/settings/groups') return ok({ groups: { localization: ['dashboard.timezone', 'dashboard.week_start'] } })
    const setting = { key: 'dashboard.timezone', group: 'localization', editable: true, effective_value: 'Asia/Amman', persisted_value: null, persisted_state: 'missing' }
    if (path === '/settings') return ok({ revision: 0, items: [setting] })
    if (path === '/settings/dashboard.timezone') return ok({ revision: 0, ...setting })
    if (path === '/system/status') return ok({ admin_api: 'responding', database: 'verified', queue: { mode: 'database', worker_status: 'unknown' }, secret: 'POISON_SECRET' })
    if (path === '/system/capabilities') return ok({ reporting_timezone: 'Asia/Amman', real_payments: 'unavailable', external_ai_execution: 'unavailable', messaging_runtime: 'unverified', demo_subscription_grants: { implemented: true, enabled: false } })
    const row = { id: 1, type: 'system_broadcast', recipient_id: 11, user_id: 11, actor_id: null, admin_id: 1, action: 'settings.updated', event_type: 'admin_login_failed', audience: 'adult_users', status: 'pending', created_at: '2026-12-07T08:00:00Z', occurred_at: '2026-12-07T08:00:00Z', read_at: null, is_active: true, schedule_type: 'daily', due: false, next_run_at: null, last_sent_at: null, body: 'POISON_BODY', metadata: 'POISON_METADATA', ip_address: 'POISON_IP' }
    if (/\/1$/.test(path)) return ok(row)
    return ok({ items: [row], pagination: { total: 1, current_page: 1, per_page: 20, last_page: 1 } })
  })
  return calls
}
for (const name of ['notifications', 'broadcasts', 'reminders', 'audit-logs', 'security-events', 'settings']) for (const mobile of [false, true]) test(name + (mobile ? ' Arabic mobile dark' : ' desktop'), async ({ page }, info) => {
  await mock(page)
  await page.setViewportSize(mobile ? { width: 390, height: 844 } : { width: 1440, height: 1000 })
  if (mobile) await page.addInitScript(() => { localStorage.setItem('taqaddomi.language', 'ar'); localStorage.setItem('taqaddomi.theme', 'dark') })
  await page.goto('http://127.0.0.1:5175/admin/' + name)
  await expect(page.getByRole('heading', { level: 1 })).toBeVisible()
  await expect(page.locator('main')).toContainText(name === 'settings' ? 'Asia/Amman' : name === 'audit-logs' ? 'settings.updated' : name === 'security-events' ? mobile ? 'admin login failed' : 'admin login failed' : name === 'broadcasts' ? mobile ? 'البالغون المؤهلون' : 'adult users' : name === 'reminders' ? mobile ? 'يومي' : 'Daily' : mobile ? 'بث النظام' : 'system broadcast')
  await expect(page.locator('body')).not.toContainText('POISON_')
  expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBeTruthy()
  await page.screenshot({ path: info.outputPath('screen.png'), fullPage: true })
})

async function secure(page: Page) {
  await mock(page)
  const state = { proof: false, writes: [] as { path: string; body: Record<string, unknown>; key?: string }[], conflict: false, revision: 0, status: 'pending' }
  await page.route('**/api/v1/admin/**', async (route) => {
    const request = route.request(), path = new URL(request.url()).pathname.replace('/api/v1/admin', '')
    const ok = (data: unknown) => route.fulfill({ json: { success: true, data } })
    if (path === '/auth/reauth') { state.proof = true; return ok({ reauthenticated: true }) }
    if (request.method() === 'GET') {
      if (path === '/settings/dashboard.timezone') return ok({ key: 'dashboard.timezone', effective_value: 'Asia/Amman', editable: true, revision: state.revision })
      if (path === '/notifications/broadcasts/1') return ok({ id: 1, status: state.status, delivered: 2, processed: 2, audience: 'adult_users' })
      return route.fallback()
    }
    if (path.endsWith('/preview')) return route.fallback()
    if (!state.proof) return route.fulfill({ status: 403, json: { success: false } })
    state.proof = false
    const body = request.postDataJSON() ?? {}
    state.writes.push({ path, body, key: request.headers()['idempotency-key'] })
    if (state.conflict) { state.conflict = false; state.revision++; return route.fulfill({ status: 409, json: { success: false, message: 'POISON_CONFLICT' } }) }
    if (path.startsWith('/settings')) { expect(body.expected_revision).toBe(state.revision); state.revision++ }
    if (path.endsWith('/cancel')) state.status = 'cancelled'
    await new Promise((resolve) => setTimeout(resolve, 150))
    return ok({ id: 1, revision: state.revision, status: state.status })
  })
  return state
}
async function authorize(page: Page) {
  await page.getByRole('button', { name: 'Review action', exact: true }).click()
  await page.getByRole('button', { name: 'Confirm action', exact: true }).click()
  await page.getByLabel('Password', { exact: true }).fill('synthetic-password')
  await page.getByLabel('Authentication code', { exact: true }).fill('123456')
  await page.getByRole('button', { name: 'Confirm and continue', exact: true }).dblclick()
}
test('broadcast create and cancellation require proof and preserve delivery meaning', async ({ page }) => {
  const state = await secure(page)
  await page.goto('http://127.0.0.1:5175/admin/broadcasts')
  await page.getByRole('textbox', { name: 'Title', exact: true }).fill('Synthetic announcement')
  await page.getByRole('textbox', { name: 'Message', exact: true }).fill('Synthetic announcement body')
  await page.getByRole('button', { name: 'Preview server audience' }).click()
  await page.getByRole('button', { name: 'Review and confirm' }).click()
  await authorize(page)
  await expect(page.getByRole('dialog')).toHaveCount(0)
  expect(state.writes).toHaveLength(1)
  expect(state.writes[0].body).toEqual({ audience: 'adult_users', title: 'Synthetic announcement', body: 'Synthetic announcement body', confirm: true })
  expect(state.writes[0].key).toBeTruthy()
  await page.goto('http://127.0.0.1:5175/admin/broadcasts/1')
  await page.getByRole('button', { name: 'Cancel broadcast', exact: true }).click()
  await expect(page.getByRole('dialog')).toContainText('cannot be recalled')
  await authorize(page)
  await expect(page.getByRole('dialog')).toHaveCount(0)
  expect(state.writes[1].body).toEqual({})
  await expect(page.getByRole('button', { name: 'Cancel broadcast', exact: true })).toHaveCount(0)
})
test('timezone conflict does not silently rebase or replay; reviewed retry uses fresh proof', async ({ page }) => {
  const state = await secure(page); state.conflict = true
  await page.goto('http://127.0.0.1:5175/admin/settings')
  await page.getByRole('textbox', { name: 'Search timezones' }).fill('Europe/Paris')
  await page.getByRole('button', { name: 'Europe/Paris', exact: true }).click()
  await page.getByRole('button', { name: 'Edit', exact: true }).click()
  await authorize(page)
  await expect(page.getByRole('alert')).toBeVisible()
  expect(state.writes).toHaveLength(1)
  expect(state.writes[0].body).toEqual({ value: 'Europe/Paris', expected_revision: 0 })
  await expect(page.locator('body')).not.toContainText('POISON_CONFLICT')
  await page.getByRole('button', { name: 'Cancel', exact: true }).click()
  await page.getByRole('button', { name: 'Edit', exact: true }).click()
  await authorize(page)
  await expect(page.getByRole('dialog')).toHaveCount(0)
  expect(state.writes).toHaveLength(2)
  expect(state.writes[1].body).toEqual({ value: 'Europe/Paris', expected_revision: 1 })
})
test('security policies independently authorized and read-only', async ({ page }) => {
  const calls = await mock(page, ['security.settings.manage'])
  await page.goto('http://127.0.0.1:5175/admin/security-events')
  await expect(page.locator('main')).toContainText('admin totp required')
  expect(calls).toContain('/security/settings')
  expect(calls).not.toContain('/security-events')
  expect(calls).not.toContain('/security/overview')
  await expect(page.locator('main input, main select, main textarea')).toHaveCount(0)
  await expect(page.locator('body')).not.toContainText('POISON_')
})
test('all read sections project safe details, status, history and capabilities', async ({ page }) => {
  const calls = await mock(page)
  for (const name of ['notifications', 'broadcasts', 'audit-logs', 'security-events']) {
    await page.goto('http://127.0.0.1:5175/admin/' + name + '/1')
    await expect(page.locator('main')).toContainText(name === 'notifications' ? 'system broadcast' : name === 'broadcasts' ? 'adult users' : name === 'audit-logs' ? 'settings.updated' : 'admin login failed')
    await expect(page.locator('main')).not.toContainText('POISON_')
  }
  await page.goto('http://127.0.0.1:5175/admin/security-events')
  await page.getByRole('button', { name: 'Overview', exact: true }).click()
  await expect(page.locator('main')).toContainText('recorded audit logs')
  await page.goto('http://127.0.0.1:5175/admin/settings')
  await page.getByRole('button', { name: 'History', exact: true }).click()
  await expect(page.getByRole('navigation', { name: 'Table pagination' })).toBeVisible()
  await page.getByRole('button', { name: 'Status', exact: true }).click()
  await expect(page.locator('main')).toContainText(/unknown/i)
  await expect(page.locator('main')).toContainText(/unverified/i)
  for (const path of ['/notifications/1', '/notifications/broadcasts/1', '/audit-logs/1', '/security-events/1', '/security/overview', '/settings/history', '/system/status', '/system/capabilities']) expect(calls).toContain(path)
  await expect(page.locator('body')).not.toContainText('POISON_')
})
test('filters use actual query keys; read-only actor cannot compose or edit timezone', async ({ page }) => {
  await mock(page, ['notifications.view', 'system_settings.view'])
  await page.goto('http://127.0.0.1:5175/admin/broadcasts')
  await expect(page.getByRole('textbox', { name: 'Title', exact: true })).toHaveCount(0)
  await page.getByRole('button', { name: 'Status', exact: true }).click()
  const response = page.waitForRequest((request) => new URL(request.url()).searchParams.get('status') === 'pending')
  await page.getByRole('menuitemradio', { name: 'Pending', exact: true }).click()
  await response
  await page.goto('http://127.0.0.1:5175/admin/settings')
  await expect(page.getByText('Asia/Amman', { exact: true }).first()).toBeVisible()
  await expect(page.getByRole('textbox', { name: 'Search timezones' })).toHaveCount(0)
})
test('preview is invalidated by composition edits and private reads remain read-only', async ({ page }) => {
  const calls = await mock(page)
  await page.goto('http://127.0.0.1:5175/admin/broadcasts')
  await page.getByRole('textbox', { name: 'Title', exact: true }).fill('Synthetic announcement')
  await page.getByRole('textbox', { name: 'Message', exact: true }).fill('Synthetic announcement body')
  await page.getByRole('button', { name: 'Preview server audience' }).click()
  await expect(page.getByRole('button', { name: 'Review and confirm' })).toBeVisible()
  await page.getByRole('textbox', { name: 'Title', exact: true }).fill('Changed title')
  await expect(page.getByRole('button', { name: 'Review and confirm' })).toHaveCount(0)
  expect(calls.filter((path) => path.endsWith('/preview'))).toHaveLength(1)
})
test('missing module permission prevents requests', async ({ page }) => {
  const calls = await mock(page, [])
  await page.goto('http://127.0.0.1:5175/admin/audit-logs')
  await expect(page.getByText('Access denied', { exact: true })).toBeVisible()
  expect(calls.some((path) => path.startsWith('/audit-logs'))).toBeFalsy()
})
