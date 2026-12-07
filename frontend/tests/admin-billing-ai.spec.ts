import { expect, test } from '@playwright/test'
import type { Page } from '@playwright/test'
import { plans, subscription, terms, entitlement, settings, providers, usage, analytics, quota, freeLimits, period } from './fixtures/billing-contracts'
import accountFixture from './fixtures/accounts-contracts.json' with { type: 'json' }
import { billingMessages } from '../src/features/admin/billing/messages'

const origin = 'http://127.0.0.1:5175'
const grants = ['plans.view', 'plans.manage', 'subscriptions.view', 'subscriptions.manage', 'ai.analytics.view', 'ai.usage.view', 'ai.settings.manage', 'users.view']
type Call = { path: string; method: string; params: URLSearchParams; body: Record<string, unknown>; key?: string; csrf?: string }
async function backend(page: Page, permissions = grants, role = 'super_admin') {
  const calls: Call[] = []
  const state = { plans: structuredClone(plans) as Record<string, unknown>[], subscription: structuredClone(subscription) as Record<string, unknown>, config: structuredClone(settings) as Record<string, unknown>, models: ['gemini-fixture-v1'], fail: 0, proof: false, count: 24, delay: null as Promise<void> | null, release: () => {}, resolution: structuredClone(entitlement) as Record<string, unknown> }
  await page.route('**/api/v1/admin/**', async (route) => {
    const request = route.request(), url = new URL(request.url()), path = url.pathname.replace('/api/v1/admin', ''), method = request.method(), body = request.postDataJSON() ?? {}
    calls.push({ path, method, params: url.searchParams, body, key: request.headers()['idempotency-key'], csrf: request.headers()['x-csrf-token'] })
    const ok = (data: unknown) => route.fulfill({ json: { success: true, data } })
    const fail = (status: number) => route.fulfill({ status, json: { success: false, code: status === 401 ? 'SESSION_EXPIRED' : undefined, message: 'POISON_SERVER_MESSAGE', errors: { reason: ['POISON_ERROR'] } } })
    if (path === '/auth/me') return ok({ authenticated: true, admin: { id: 1, full_name: 'Synthetic plan administrator', role } })
    if (path === '/auth/permissions') return ok({ permissions })
    if (path === '/csrf-token') return ok({ csrf_token: 'synthetic-csrf' })
    if (path === '/auth/reauth') { state.proof = true; return ok({ reauthenticated: true }) }
    const pageNumber = Number(url.searchParams.get('page') ?? 1), perPage = Number(url.searchParams.get('per_page') ?? 20)
    const paged = (items: unknown[], total = items.length) => ({ items, pagination: { total, current_page: pageNumber, per_page: perPage, last_page: Math.max(1, Math.ceil(total / perPage)) } })
    if (method !== 'GET') {
      if (!state.proof) return fail(403)
      state.proof = false
      if (state.delay) await state.delay
      if (state.fail) { const value = state.fail; state.fail = 0; return fail(value) }
      if (path.startsWith('/ai/')) {
        if (body.expected_revision !== state.config.revision) return fail(409)
        const feature = path.startsWith('/ai/features/') ? path.split('/').at(-1)! : null
        const next = Object.fromEntries(Object.entries(body).filter(([key]) => !['reason', 'expected_revision'].includes(key)))
        if (feature) ((state.config.features as Record<string, Record<string, unknown>>)[feature]).enabled = body.enabled
        else Object.assign(state.config.settings as object, next)
        state.config.revision = Number(state.config.revision) + 1
        return ok(state.config)
      }
      if (path === '/plans' && method === 'POST') {
        if (state.plans.some((item) => item.slug === body.slug)) return fail(409)
        const value = { ...body, id: 3 }; delete value.reason; state.plans.push(value); return ok(value)
      }
      if (path.startsWith('/plans/')) {
        const item = state.plans.find((item) => String(item.id) === path.split('/')[2])!
        if (method === 'PATCH') { if (body.slug !== undefined) return fail(422); Object.assign(item, Object.fromEntries(Object.entries(body).filter(([key]) => key !== 'reason'))) }
        else { if (item.slug === 'free' && path.endsWith('/deactivate')) return fail(409); item.is_active = path.endsWith('/activate') }
        return ok(item)
      }
      if (path === '/subscriptions') {
        state.subscription = { ...subscription, id: 102, user_id: body.user_id, plan_id: body.plan_id, terms_snapshot: { schema: 1, plan_id: body.plan_id, ...Object.fromEntries(Object.entries(state.plans.find((item) => item.id === body.plan_id) ?? {}).filter(([key]) => ['name', 'slug', 'price', 'currency', 'billing_period', 'feature_limits'].includes(key))) } }
      } else if (path.endsWith('/cancel')) { state.subscription.status = 'cancelled'; state.subscription.temporal_status = 'cancelled'; state.subscription.effective_entitlement = false; state.subscription.cancelled_at = '2026-12-07T09:00:00Z' }
      else if (path.endsWith('/extend')) state.subscription.ends_at = '2027-01-08T08:00:00Z'
      return ok(state.subscription)
    }
    if (path === '/users/11/subscription') return ok({ ...state.resolution, prompt: 'POISON_PROMPT' })
    if (path === '/users/11') return ok({ ...accountFixture.userDetail, account: { ...accountFixture.userDetail.account, id: 11 } })
    if (path === '/users/11/activity-summary') return ok({})
    if (path === '/plans/statistics') return ok({ total: 2, active: 2, inactive: 0, fallback_available: true, free_fallback_users: 8, effective_paid_distribution: { effective_subscriptions: 1, unique_effective_users: 1, by_plan: { 'premium-monthly': 1 } } })
    if (path === '/subscriptions/statistics') return ok({ total: 24, total_retained: 24, by_stored_status: { active: 20, expired: 2, cancelled: 2 }, by_temporal_status: { current: 16, expired: 2, cancelled: 2, scheduled: 4 }, effective: { effective_subscriptions: 12, unique_effective_users: 12, by_plan: { 'premium-monthly': 12 } }, unique_subscribed_users: 24, demo_records: 24, expiring_next_7_days: 1 })
    if (path === '/plans') {
      const query = url.searchParams.get('search'), items = state.plans.filter((item) => !query || String(item.id) === query)
      return ok(paged(items))
    }
    if (/^\/plans\/\d+$/.test(path)) return ok(state.plans.find((item) => String(item.id) === path.split('/')[2]))
    if (path === '/subscriptions') {
      let items = Array.from({ length: state.count }, (_, index) => ({ ...state.subscription, id: Number(state.subscription.id) + index }))
      const search = url.searchParams.get('search'); if (search) items = items.filter((row) => String(row.id) === search)
      return ok(paged(items.slice((pageNumber - 1) * perPage, pageNumber * perPage), items.length))
    }
    if (path.endsWith('/history')) return ok(paged([{ id: 301, event: 'subscription.extended', actor_id: 1, before: { status: 'active', ends_at: subscription.ends_at, prompt: 'POISON_HISTORY' }, after: { status: 'active', ends_at: state.subscription.ends_at }, occurred_at: '2026-12-07T08:00:00Z', reason: 'POISON_REASON' }]))
    if (/^\/subscriptions\/\d+$/.test(path)) return ok({ ...state.subscription, private_notes: 'POISON_NOTES' })
    if (path === '/ai/settings') return ok({ ...state.config, api_key: 'POISON_SECRET' })
    if (path === '/ai/providers') return ok({ ...providers, providers: [{ ...providers.providers[0], allowed_models: state.models }], api_key: 'POISON_SECRET' })
    if (path === '/ai/features') return ok({ revision: state.config.revision, features: state.config.features, unavailable_capabilities: [{ name: 'Journey to Book', usage_identifier: null, quota: null, available: false, reason: 'NO_APPROVED_USAGE_IDENTIFIER_OR_QUOTA' }] })
    if (path.startsWith('/ai/features/')) return ok({ revision: state.config.revision, feature: path.split('/').at(-1), ...(state.config.features as Record<string, object>)[path.split('/').at(-1)!] })
    if (path === '/ai/overview' || path === '/ai/statistics') return ok({ ...analytics, prompt: 'POISON_PROMPT', response: 'POISON_RESPONSE' })
    if (path === '/ai/errors') return ok({ period, categories: [{ value: 'timeout', count: 2 }], error_message: 'POISON_RAW_ERROR' })
    if (path === '/ai/usage' || /^\/ai\/users\/\d+\/usage$/.test(path)) {
      const items = Array.from({ length: state.count }, (_, index) => ({ ...usage, id: 201 + index, prompt: 'POISON_PROMPT', response: 'POISON_RESPONSE', error_message: 'POISON_RAW_ERROR' }))
      return ok({ ...paged(items.slice((pageNumber - 1) * perPage, pageNumber * perPage), items.length), period, ...(path.startsWith('/ai/users/') ? { user_id: Number(path.split('/')[3]), summary: analytics.summary, quota_resolution: quota } : {}) })
    }
    if (/^\/ai\/usage\/\d+$/.test(path)) return ok({ ...usage, prompt: 'POISON_PROMPT', response: 'POISON_RESPONSE', error_message: 'POISON_RAW_ERROR', user_id: 11 })
    return fail(404)
  })
  return { calls, state, delay: () => { state.delay = new Promise<void>((resolve) => { state.release = resolve }) }, release: () => { state.release(); state.delay = null } }
}
async function confirm(page: Page) {
  await page.getByLabel('Reason', { exact: true }).fill('Verified synthetic administrative change with sufficient explanation.')
  await page.getByRole('button', { name: 'Review action', exact: true }).click()
  await page.getByRole('button', { name: 'Confirm action', exact: true }).click()
}
async function proof(page: Page) {
  await page.getByLabel('Password', { exact: true }).fill('synthetic-password')
  await page.getByLabel('Authentication code', { exact: true }).fill('123456')
  await page.getByRole('button', { name: 'Confirm and continue', exact: true }).click()
}
for (const kind of ['plans', 'subscriptions']) test(kind + ' list filters sorting pagination preserve backend contracts', async ({ page }) => {
  const mock = await backend(page)
  await page.goto(origin + '/admin/' + kind); await expect(page.getByRole('table')).toBeVisible()
  await expect(page.locator('select:visible')).toHaveCount(0)
  await page.getByRole('button', { name: 'Sort', exact: true }).click()
  await page.getByRole('menuitemradio', { name: kind === 'plans' ? 'Current plan price' : 'Expires at', exact: true }).click()
  await page.getByRole('menuitemradio', { name: 'Ascending', exact: true }).click(); await page.keyboard.press('Escape')
  if (kind === 'subscriptions') {
    await page.getByRole('combobox', { name: 'Rows per page', exact: true }).click(); await page.getByRole('option', { name: '10', exact: true }).click()
    await page.getByRole('button', { name: 'Next', exact: true }).click(); await expect(page.getByText('Page 2 of 3', { exact: true })).toBeVisible()
  }
  await page.getByLabel('Search by ID', { exact: true }).fill(kind === 'plans' ? '2' : '101')
  await expect.poll(() => mock.calls.some((call) => call.path === '/' + kind && call.params.get('search') === (kind === 'plans' ? '2' : '101') && call.params.get('page') === '1' && call.params.get('sort_direction') === 'asc')).toBe(true)
  await page.getByRole('button', { name: 'Details #' + (kind === 'plans' ? 2 : 101), exact: true }).click()
  await expect(page.getByText(kind === 'plans' ? 'JOD 9.990' : 'JOD 4.990', { exact: true })).toBeVisible()
  await expect(page.locator('main')).not.toContainText('POISON_')
})

test('plan creation edit lifecycle exact six-key schema and stable slug use fresh proofs', async ({ page }) => {
  const mock = await backend(page)
  await page.goto(origin + '/admin/plans'); await page.getByRole('button', { name: 'Create plan', exact: true }).click()
  await page.getByLabel('Plan name', { exact: true }).fill('Premium Yearly')
  await page.getByRole('combobox', { name: 'Stable slug', exact: true }).click(); await page.getByRole('option', { name: 'Premium Yearly', exact: true }).click()
  await page.getByLabel('Current plan price', { exact: true }).fill('49.990')
  await page.getByLabel('AI writing', { exact: true }).fill('100001')
  await page.getByRole('button', { name: 'Review changes', exact: true }).click()
  expect(mock.calls.some((call) => call.method === 'POST' && call.path === '/plans')).toBe(false)
  await page.getByLabel('AI writing', { exact: true }).fill('50')
  await page.getByRole('button', { name: 'Review changes', exact: true }).click(); await confirm(page); await proof(page)
  await expect(page.getByRole('dialog')).toHaveCount(0)
  const created = mock.calls.find((call) => call.path === '/plans' && call.method === 'POST')!
  expect(created.body.price).toBe('49.990'); expect(Object.keys(created.body.feature_limits as object)).toHaveLength(6)
  expect(created.body.billing_period).toBe('yearly'); expect(created.body.currency).toBe('JOD')
  await page.goto(origin + '/admin/plans/2'); await page.getByRole('button', { name: 'Edit plan', exact: true }).click()
  await expect(page.getByRole('combobox', { name: 'Stable slug', exact: true })).toHaveCount(0)
  await page.getByLabel('Current plan price', { exact: true }).fill('10.123')
  await page.getByRole('button', { name: 'Review changes', exact: true }).click(); await confirm(page); await proof(page)
  await expect(page.getByRole('dialog')).toHaveCount(0)
  expect(mock.calls.find((call) => call.path === '/plans/2' && call.method === 'PATCH')?.body.slug).toBeUndefined()
  for (const label of ['Deactivate plan', 'Activate plan']) { await page.getByRole('button', { name: label, exact: true }).click(); await confirm(page); await proof(page); await expect(page.getByRole('dialog')).toHaveCount(0) }
  expect(mock.calls.filter((call) => call.path === '/auth/reauth')).toHaveLength(4)
  expect(mock.state.subscription.terms_snapshot).toEqual(terms)
})

test('Free fallback cannot be disabled charged or assigned a paid billing period', async ({ page }) => {
  await backend(page)
  await page.goto(origin + '/admin/plans/1'); await expect(page.getByText('JOD 0.000', { exact: true })).toBeVisible()
  await expect(page.getByRole('button', { name: 'Deactivate plan', exact: true })).toHaveCount(0)
  await page.getByRole('button', { name: 'Edit plan', exact: true }).click()
  await expect(page.getByLabel('Current plan price', { exact: true })).toBeDisabled()
  await expect(page.getByRole('combobox', { name: 'Active', exact: true })).toHaveCount(0)
  await expect(page.getByRole('combobox', { name: 'Billing period', exact: true })).toHaveCount(0)
})

test('demo grant cancellation and extension preserve original frozen terms and require proof', async ({ page }) => {
  const mock = await backend(page)
  await page.goto(origin + '/admin/subscriptions'); await page.getByRole('button', { name: 'Grant demo subscription', exact: true }).click()
  await page.getByLabel('Regular-user ID', { exact: true }).fill('11'); await page.getByLabel('Plan ID', { exact: true }).fill('2')
  await confirm(page); await proof(page); await expect(page.getByRole('dialog')).toHaveCount(0)
  expect(Object.keys(mock.calls.find((call) => call.path === '/subscriptions' && call.method === 'POST')!.body).sort()).toEqual(['plan_id', 'reason', 'user_id'])
  mock.state.subscription = structuredClone(subscription)
  await page.goto(origin + '/admin/subscriptions/101')
  await page.getByRole('button', { name: 'Extend demo subscription', exact: true }).click()
  await page.getByLabel('Extend demo subscription (1–90)', { exact: true }).fill('7')
  await confirm(page); await proof(page); await expect(page.getByRole('dialog')).toHaveCount(0)
  expect(mock.state.subscription.terms_snapshot).toEqual(terms)
  await page.getByRole('button', { name: 'Decision and lifecycle history', exact: true }).click()
  await expect(page.getByText('subscription.extended', { exact: true })).toBeVisible()
  await expect(page.locator('main')).not.toContainText('POISON_')
  await page.getByRole('button', { name: 'Overview', exact: true }).click()
  await page.getByRole('button', { name: 'Cancel demo subscription', exact: true }).click(); await confirm(page); await proof(page)
  await expect(page.getByRole('dialog')).toHaveCount(0)
  expect(mock.state.subscription.status).toBe('cancelled'); expect(mock.state.subscription.terms_snapshot).toEqual(terms)
  expect(mock.calls.filter((call) => call.path === '/auth/reauth')).toHaveLength(3)
})

test('legacy future expired non-demo and account-ineligible subscriptions never invent entitlements', async ({ page }) => {
  const mock = await backend(page)
  for (const temporal of ['scheduled', 'expired', 'cancelled']) {
    mock.state.subscription = { ...subscription, temporal_status: temporal, effective_entitlement: false, ...(temporal === 'cancelled' ? { status: 'cancelled' } : {}) }
    await page.goto(origin + '/admin/subscriptions/101'); await expect(page.getByText('JOD 4.990', { exact: true })).toBeVisible()
    await expect(page.getByRole('button', { name: 'Extend demo subscription', exact: true })).toHaveCount(0)
    await expect(page.getByRole('button', { name: 'Cancel demo subscription', exact: true })).toHaveCount(temporal === 'scheduled' ? 1 : 0)
  }
  mock.state.subscription = { ...subscription, terms_snapshot: null, effective_entitlement: false }
  await page.reload(); await expect(page.getByRole('heading', { name: 'Historical terms unavailable', exact: true })).toBeVisible()
  await expect(page.getByText('JOD 9.990', { exact: true })).toHaveCount(0)
  mock.state.subscription = { ...subscription, is_demo: false }; await page.reload()
  await expect(page.getByText('Non-demo record', { exact: true })).toBeVisible()
  await expect(page.getByRole('button', { name: 'Cancel demo subscription', exact: true })).toHaveCount(0)
})

test('authorized user details resolve subscription and Free fallback without fabricating legacy terms', async ({ page }) => {
  const mock = await backend(page)
  mock.state.resolution = { ...entitlement, effective_plan: { id: 1, slug: 'free', name: 'Free' }, subscription_id: null, source: 'free_fallback', resolution: 'terms_unavailable', configured_limits: freeLimits, feature_limits: freeLimits }
  await page.goto(origin + '/admin/users/11')
  await page.getByRole('button', { name: 'Resolve subscription', exact: true }).click()
  await expect(page.getByText('Free fallback', { exact: true })).toBeVisible()
  expect(mock.calls.some((call) => call.path === '/users/11/subscription')).toBe(true)
  await expect(page.locator('main')).not.toContainText('POISON_')
})

test('AI overview analytics errors records and exact details use safe projected fields', async ({ page }) => {
  const mock = await backend(page)
  await page.goto(origin + '/admin/ai')
  await expect(page.getByRole('tabpanel').getByText('USD 0.000001', { exact: false })).toBeVisible()
  await expect(page.getByText(/JOD 1\.234567/)).toBeVisible()
  const token = page.getByText('Recorded output tokens', { exact: true }).locator('..')
  await expect(token).toContainText('Unavailable')
  await page.getByRole('tab', { name: 'Usage analytics', exact: true }).click(); await expect(page.getByRole('figure', { name: 'Recorded requests over time', exact: true })).toBeVisible()
  await page.getByRole('tab', { name: 'Error categories', exact: true }).click(); await expect(page.getByText('Timeout: 2', { exact: true })).toBeVisible()
  await page.getByRole('tab', { name: 'Usage records', exact: true }).click(); await expect(page.getByRole('table')).toBeVisible()
  await page.getByRole('combobox', { name: 'Rows per page', exact: true }).click(); await page.getByRole('option', { name: '10', exact: true }).click()
  await page.getByRole('button', { name: 'Next', exact: true }).click(); await expect(page.getByText('Page 2 of 3', { exact: true })).toBeVisible()
  await page.getByRole('button', { name: 'Previous', exact: true }).click(); await page.getByRole('button', { name: 'Details #201', exact: true }).click()
  await expect(page.getByText('USD 0.000001', { exact: true })).toBeVisible()
  await expect(page.locator('main')).not.toContainText('POISON_')
  for (const path of ['/ai/overview', '/ai/statistics', '/ai/errors', '/ai/usage', '/ai/usage/201']) expect(mock.calls.some((call) => call.path === path)).toBe(true)
})

test('AI scoped user quotas preserve unknown remaining and shared recap observations', async ({ page }) => {
  const mock = await backend(page)
  await page.goto(origin + '/admin/ai'); await page.getByRole('tab', { name: 'User usage and quotas', exact: true }).click()
  await page.getByLabel('Regular-user ID', { exact: true }).fill('11'); await page.getByRole('button', { name: 'Load authorized user usage', exact: true }).click()
  await expect(page.getByText('Remaining enforceable quota is unknown. Usage is observational; no quota consumption or reservation is implemented.', { exact: true })).toBeVisible()
  await expect(page.getByRole('heading', { name: 'Quota observation period (calendar month)', exact: true })).toBeVisible()
  await expect(page.getByText('Shared AI recap pool', { exact: true })).toHaveCount(2)
  const remaining = page.getByText('Remaining enforceable quota', { exact: true })
  await expect(remaining).toHaveCount(4)
  for (const item of await remaining.all()) await expect(item.locator('..')).toContainText('Unavailable')
  expect(mock.calls.some((call) => call.path === '/ai/users/11/usage')).toBe(true)
})

test('AI global and feature changes use approved values expected revision and fresh proofs', async ({ page }) => {
  const mock = await backend(page)
  await page.goto(origin + '/admin/ai'); await page.getByRole('tab', { name: 'AI configuration', exact: true }).click()
  await page.getByRole('combobox', { name: 'Model', exact: true }).click(); await page.getByRole('option', { name: 'gemini-fixture-v1', exact: true }).click()
  await page.getByRole('combobox', { name: 'Timeout cap (seconds)', exact: true }).click(); await page.getByRole('option', { name: 'Set value', exact: true }).click()
  await page.getByRole('spinbutton', { name: 'Timeout cap (seconds)', exact: true }).fill('120')
  await page.getByRole('button', { name: 'Review changes', exact: true }).click(); await confirm(page); await proof(page)
  await expect(page.getByRole('dialog')).toHaveCount(0)
  const update = mock.calls.find((call) => call.path === '/ai/settings' && call.method === 'PATCH')!
  expect(update.body).toEqual({ expected_revision: 4, model: 'gemini-fixture-v1', timeout_seconds: 120, reason: 'Verified synthetic administrative change with sufficient explanation.' })
  await page.getByRole('button', { name: 'Configure feature: Writing assistant', exact: true }).click()
  await page.getByRole('combobox', { name: 'Configure feature', exact: true }).click(); await page.getByRole('option', { name: 'Enabled', exact: true }).click()
  await page.getByRole('dialog').getByRole('button', { name: 'Review changes', exact: true }).click(); await confirm(page); await proof(page)
  await expect(page.getByRole('dialog')).toHaveCount(0)
  const feature = mock.calls.find((call) => call.path === '/ai/features/writing_assistant' && call.method === 'PATCH')!
  expect(feature.body.expected_revision).toBe(5); expect(feature.body.enabled).toBe(true)
  expect(mock.calls.some((call) => call.path === '/ai/features/writing_assistant' && call.method === 'GET')).toBe(true)
  await expect(page.locator('main')).not.toContainText('POISON_')
})

test('AI revision conflicts never rebase or retry automatically and protected retry gets new proof', async ({ page }) => {
  const mock = await backend(page)
  await page.goto(origin + '/admin/ai'); await page.getByRole('tab', { name: 'AI configuration', exact: true }).click()
  await page.getByRole('combobox', { name: 'Global AI availability', exact: true }).click(); await page.getByRole('option', { name: 'Disabled', exact: true }).click()
  await page.getByRole('button', { name: 'Review changes', exact: true }).click()
  mock.state.config.revision = 5
  await confirm(page); await proof(page)
  await expect(page.getByRole('alert')).toHaveText('Configuration changed. Close this confirmation and refresh before reviewing a new change.')
  expect(mock.calls.filter((call) => call.path === '/ai/settings' && call.method === 'PATCH')).toHaveLength(1)
  await proof(page)
  await expect(page.getByRole('alert')).toBeVisible()
  const updates = mock.calls.filter((call) => call.path === '/ai/settings' && call.method === 'PATCH')
  expect(updates[0].key).toBe(updates[1].key); expect(updates[1].body.expected_revision).toBe(4)
  expect(mock.calls.filter((call) => call.path === '/auth/reauth')).toHaveLength(2)
})

test('empty model catalog unknown revision null clearing and Journey to Book fail closed', async ({ page }) => {
  const mock = await backend(page); mock.state.models = []
  await page.goto(origin + '/admin/ai'); await page.getByRole('tab', { name: 'AI configuration', exact: true }).click()
  await expect(page.getByText('Journey to Book is unavailable: no approved usage identifier or quota policy exists.', { exact: true })).toBeVisible()
  await page.getByRole('combobox', { name: 'Model', exact: true }).click()
  await expect(page.getByRole('option', { name: /^gemini-/ })).toHaveCount(0)
  await page.getByRole('option', { name: 'Clear to unknown', exact: true }).click()
  await page.getByRole('button', { name: 'Review changes', exact: true }).click(); await confirm(page); await proof(page)
  await expect(page.getByRole('dialog')).toHaveCount(0)
  expect(mock.calls.find((call) => call.path === '/ai/settings' && call.method === 'PATCH')?.body.model).toBeNull()
  expect(mock.calls.some((call) => call.path.includes('journey_to_book'))).toBe(false)
  mock.state.config.revision = null
  await page.reload(); await page.getByRole('tab', { name: 'AI configuration', exact: true }).click()
  await expect(page.getByRole('button', { name: 'Review changes', exact: true })).toBeDisabled()
})

for (const permissions of [['ai.usage.view'], ['ai.settings.manage'], ['ai.analytics.view']]) test('AI least-privilege views ' + permissions[0], async ({ page }) => {
  const mock = await backend(page, permissions)
  await page.goto(origin + '/admin/ai'); await expect(page.getByRole('tabpanel')).toBeVisible()
  await expect(page.getByRole('link', { name: 'AI management', exact: true })).toBeVisible()
  expect(mock.calls.some((call) => call.path === '/ai/users/11/usage')).toBe(false)
  if (!permissions.includes('ai.analytics.view')) expect(mock.calls.some((call) => ['/ai/overview', '/ai/providers', '/ai/features'].includes(call.path))).toBe(false)
  if (!permissions.includes('ai.settings.manage')) expect(mock.calls.some((call) => call.path === '/ai/settings')).toBe(false)
  await expect(page.locator('main')).not.toContainText('POISON_')
})

test('ordinary Admin and missing cross-permissions cannot read protected subscription or AI data', async ({ page }) => {
  const mock = await backend(page, grants, 'admin')
  await page.goto(origin + '/admin/plans'); await expect(page.getByText('Access denied', { exact: true })).toBeVisible()
  expect(mock.calls.some((call) => call.path === '/plans')).toBe(false)
  await page.goto(origin + '/admin/ai'); await expect(page.getByText('Access denied', { exact: true })).toBeVisible()
  expect(mock.calls.some((call) => call.path === '/ai/overview')).toBe(false)
})

for (const status of [403, 409, 401]) test('failed subscription operation ' + status + ' is not optimistic and exposes no private errors', async ({ page }) => {
  const mock = await backend(page); mock.state.fail = status
  await page.goto(origin + '/admin/subscriptions/101'); await page.getByRole('button', { name: 'Cancel demo subscription', exact: true }).click()
  await confirm(page); await proof(page)
  if (status === 401) await expect(page).toHaveURL(/\/admin\/login/)
  else await expect(page.getByRole('alert')).toBeVisible()
  expect(mock.state.subscription.status).toBe('active')
  await expect(page.locator('body')).not.toContainText('POISON_SERVER_MESSAGE')
})

test('subscription confirmation prevents duplicate submissions while a sensitive request is pending', async ({ page }) => {
  const mock = await backend(page)
  await page.goto(origin + '/admin/subscriptions/101'); await page.getByRole('button', { name: 'Cancel demo subscription', exact: true }).click(); await confirm(page)
  mock.delay(); await proof(page)
  await expect(page.getByRole('button', { name: 'Confirm and continue', exact: true })).toBeDisabled()
  await expect.poll(() => mock.calls.filter((call) => call.path.endsWith('/cancel') && call.method === 'POST').length).toBe(1)
  mock.release(); await expect(page.getByRole('dialog')).toHaveCount(0)
})

test('contextual subscription filters preserve expiry dates and independent temporal status', async ({ page }) => {
  const mock = await backend(page)
  await page.goto(origin + '/admin/subscriptions')
  await page.getByRole('button', { name: 'Add filter', exact: true }).click(); await page.getByRole('menuitem', { name: 'Time-based state', exact: true }).click()
  await page.getByRole('menuitemradio', { name: 'Future', exact: true }).click()
  await page.getByRole('button', { name: 'Add filter', exact: true }).click(); await page.getByRole('menuitem', { name: 'Expiration dates', exact: true }).click()
  const days = page.locator('button[data-date]'), from = await days.nth(0).getAttribute('data-date'), to = await days.nth(3).getAttribute('data-date')
  await days.nth(0).click(); await days.nth(3).click(); await page.getByRole('button', { name: 'Apply', exact: true }).click()
  await expect.poll(() => mock.calls.some((call) => call.path === '/subscriptions' && call.params.get('temporal_status') === 'scheduled' && call.params.get('expires_from') === from && call.params.get('expires_to') === to && call.params.get('page') === '1')).toBe(true)
})

test('contextual AI filters use safe model catalog and custom period semantics', async ({ page }) => {
  const mock = await backend(page)
  await page.goto(origin + '/admin/ai'); await page.getByRole('tab', { name: 'Usage records', exact: true }).click()
  await page.getByRole('button', { name: 'Add filter', exact: true }).click(); await page.getByRole('menuitem', { name: 'Model', exact: true }).click()
  await page.getByRole('menuitemradio', { name: 'gemini-fixture-v1', exact: true }).click()
  await page.getByRole('button', { name: 'Sort', exact: true }).click(); await page.getByRole('menuitemradio', { name: 'Duration (ms)', exact: true }).click(); await page.keyboard.press('Escape')
  await expect.poll(() => mock.calls.some((call) => call.path === '/ai/usage' && call.params.get('model') === 'gemini-fixture-v1' && call.params.get('sort_by') === 'duration_ms')).toBe(true)
  await page.getByRole('button', { name: 'Custom dates', exact: true }).click()
  const days = page.locator('button[data-date]'), from = await days.nth(0).getAttribute('data-date'), to = await days.nth(1).getAttribute('data-date')
  await days.nth(0).click(); await days.nth(1).click(); await page.getByRole('button', { name: 'Apply', exact: true }).click()
  await expect.poll(() => mock.calls.some((call) => call.path === '/ai/usage' && call.params.get('period') === 'custom' && call.params.get('from') === from && call.params.get('to') === to)).toBe(true)
  await page.getByRole('combobox', { name: 'Reporting period', exact: true }).click(); await page.getByRole('option', { name: 'Last 7 days', exact: true }).click()
  await expect.poll(() => mock.calls.findLast((call) => call.path === '/ai/usage')?.params.has('from')).toBe(false)
})

test('user-specific panels require both permissions and retain denied minor-account limits', async ({ page }) => {
  const allowed = ['users.view', 'subscriptions.view'], mock = await backend(page, allowed)
  mock.state.resolution = { ...entitlement, source: 'free_fallback', resolution: 'account_ineligible', effective_plan: { id: 1, slug: 'free', name: 'Free' }, subscription_id: null, features_enabled: false, configured_limits: freeLimits,
    feature_limits: { advanced_analytics: false, progress_pdf_reports: false, advanced_customization: false, ai_progress_analysis: { limit: 0, period: 'month' }, ai_writing: { limit: 0, period: 'month' }, ai_recaps: { limit: 0, period: 'month' } } }
  await page.goto(origin + '/admin/users/11'); await page.getByRole('button', { name: 'Resolve subscription', exact: true }).click()
  await expect(page.getByText('Account ineligible', { exact: true })).toBeVisible()
  await expect(page.getByText('Account features enabled', { exact: true }).locator('..')).toContainText('No')
  expect(mock.calls.some((call) => call.path.startsWith('/ai/'))).toBe(false)
  allowed.pop()
  const previous = mock.calls.filter((call) => call.path === '/users/11/subscription').length
  await page.reload(); await expect(page.getByRole('heading', { name: 'Users #11', exact: true })).toBeVisible()
  await expect(page.getByRole('button', { name: 'Resolve subscription', exact: true })).toHaveCount(0)
  expect(mock.calls.filter((call) => call.path === '/users/11/subscription')).toHaveLength(previous)
})

test('AI execution limit validation rejects unsupported bounds before confirmation', async ({ page }) => {
  const mock = await backend(page)
  await page.goto(origin + '/admin/ai'); await page.getByRole('tab', { name: 'AI configuration', exact: true }).click()
  await page.getByRole('combobox', { name: 'Output token cap', exact: true }).click(); await page.getByRole('option', { name: 'Set value', exact: true }).click()
  await page.getByRole('spinbutton', { name: 'Output token cap', exact: true }).fill('8193')
  await page.getByRole('button', { name: 'Review changes', exact: true }).click()
  await expect(page.getByRole('dialog')).toHaveCount(0)
  expect(mock.calls.some((call) => call.method === 'PATCH')).toBe(false)
})

for (const mobile of [false, true]) for (const kind of ['plans', 'subscriptions', 'overview', 'configuration']) test(kind + ' renders ' + (mobile ? 'Arabic dark mobile' : 'English desktop'), async ({ page }, info) => {
  const mock = await backend(page); mock.state.count = 3
  await page.setViewportSize(mobile ? { width: 390, height: 844 } : { width: 1440, height: 1000 })
  if (mobile) await page.addInitScript(() => { localStorage.setItem('taqaddomi.language', 'ar'); localStorage.setItem('taqaddomi.theme', 'dark') })
  else await page.emulateMedia({ colorScheme: 'light' })
  await page.goto(origin + '/admin/' + (kind === 'plans' || kind === 'subscriptions' ? kind : 'ai'))
  if (kind === 'configuration') await page.getByRole('tab', { name: billingMessages(mobile ? 'ar' : 'en').configuration, exact: true }).click()
  if (kind === 'plans' || kind === 'subscriptions') await expect(page.getByRole('table')).toBeVisible()
  else if (kind === 'overview') await expect(page.getByText(/USD 0\.000001/)).toBeVisible()
  else await expect(page.getByRole('combobox', { name: billingMessages(mobile ? 'ar' : 'en').model, exact: true })).toBeVisible()
  await expect(page.locator('html')).toHaveAttribute('dir', mobile ? 'rtl' : 'ltr')
  expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1)).toBe(true)
  await page.screenshot({ path: info.outputPath('screen.png'), fullPage: true })
  expect(await page.evaluate(() => JSON.stringify({ ...localStorage, ...sessionStorage }))).not.toMatch(/POISON_|synthetic-password/)
})
