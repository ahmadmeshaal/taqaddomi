import { expect, test } from '@playwright/test'
import type { Page } from '@playwright/test'
import { rows, stats, activity, event, restriction } from './fixtures/economy-contracts'
import { economyMessages } from '../src/features/admin/economy/messages'

const origin = 'http://127.0.0.1:5175'
const paths: Record<string, string> = { applications: '/creator-applications', creators: '/creators', books: '/books', products: '/marketplace/products', versions: '/marketplace/versions', purchases: '/marketplace/purchases' }
const routes: Record<string, string> = { ...paths, applications: '/creator-applications' }
const grants = ['creators.view', 'creators.applications.review', 'creators.applications.resolve', 'creators.manage', 'books.view', 'books.moderate',
  'marketplace.products.view', 'marketplace.products.manage', 'marketplace.products.review', 'marketplace.purchases.view', 'marketplace.purchases.revoke', 'moderation.actions.reverse_permanent']
type Call = { path: string; method: string; params: URLSearchParams; body: Record<string, unknown>; key?: string; csrf?: string }
async function backend(page: Page, permissions = grants, role = 'super_admin') {
  const calls: Call[] = [], data = structuredClone(rows)
  const state = { data, fail: 0, proof: false, count: 24, delay: null as Promise<void> | null, release: () => {}, chapterEligible: true }
  await page.route('**/api/v1/admin/**', async (route) => {
    const request = route.request(), url = new URL(request.url()), path = url.pathname.replace('/api/v1/admin', ''), method = request.method(), body = request.postDataJSON() ?? {}
    calls.push({ path, method, params: url.searchParams, body, key: request.headers()['idempotency-key'], csrf: request.headers()['x-csrf-token'] })
    const ok = (value: unknown) => route.fulfill({ json: { success: true, data: value } })
    const fail = (status: number) => route.fulfill({ status, json: { success: false, code: status === 401 ? 'SESSION_EXPIRED' : undefined, message: 'POISON_SERVER_MESSAGE', errors: { reason: ['POISON_ERROR'] } } })
    if (path === '/auth/me') return ok({ authenticated: true, admin: { id: 1, full_name: 'Synthetic commerce reviewer', role } })
    if (path === '/auth/permissions') return ok({ permissions })
    if (path === '/csrf-token') return ok({ csrf_token: 'synthetic-csrf' })
    if (path === '/auth/reauth') { state.proof = true; return ok({ reauthenticated: true }) }
    const kind = Object.keys(paths).find((key) => path === paths[key] || path.startsWith(paths[key] + '/'))
    if (!kind || (kind === 'versions' && path === paths.versions)) return fail(404)
    const [id, resource] = path.slice(paths[kind].length + 1).split('/'), item = data[kind]
    const pageNumber = Number(url.searchParams.get('page') ?? 1), perPage = Number(url.searchParams.get('per_page') ?? 20)
    const paged = (items: unknown[], total = items.length) => ({ items, pagination: { total, current_page: pageNumber, per_page: perPage, last_page: Math.max(1, Math.ceil(total / perPage)) } })
    if (method === 'POST') {
      const sensitive = resource === 'revoke' || (['books', 'products'].includes(kind) && resource === 'restore')
      if (sensitive) { if (!state.proof) return fail(403); state.proof = false }
      if (state.delay) await state.delay
      if (state.fail) { const status = state.fail; state.fail = 0; return fail(status) }
      if (kind === 'applications') {
        if (resource === 'review') { item.assigned_to_admin_id = 1; item.review_state = 'under_review' }
        else { if (resource === 'approve' && item.account_eligible !== true) return fail(409); item.status = resource === 'approve' ? 'approved' : 'rejected'; item.reviewed_at = '2026-12-07T09:00:00Z' }
      }
      if (kind === 'creators') {
        if (resource === 'restore' && item.account_eligible !== true) return fail(409)
        item.status = resource === 'suspend' ? 'suspended' : resource === 'restore' ? 'active' : 'revoked'; item.commercially_eligible = item.status === 'active' && item.account_eligible === true
      }
      if (kind === 'books' || kind === 'products') {
        if (resource === 'restore' && body.moderation_action_id !== 901) return fail(404)
        const restricted = resource !== 'restore'
        item.active_restrictions = restricted ? [restriction] : []
        if (kind === 'books') item.directly_restricted = restricted
        else item.status = restricted ? 'suspended' : 'unpublished'
      }
      if (kind === 'versions') {
        if (resource === 'review') item.assigned_to_admin_id = 1
        else { item.status = resource === 'approve' ? 'approved' : 'rejected'; item.reviewed_at = '2026-12-07T09:00:00Z' }
      }
      if (kind === 'purchases') { if (!item.is_demo) return fail(409); item.status = 'revoked'; item.revoked_at = '2026-12-07T09:00:00Z' }
      return ok({ id: item.id, status: item.status, ...(kind === 'applications' && resource === 'approve' ? { creator_profile_id: 201 } : {}) })
    }
    if (id === 'statistics') return ok({ ...stats[kind], evidence: 'POISON_STATS', source_manifest: 'POISON_MANIFEST' })
    if (resource === 'activity-summary') return ok({ ...activity, buyers: 'POISON_BUYERS' })
    if (resource === 'history') return ok(paged([{ ...event, before_data: 'POISON_AUDIT', reason: 'POISON_REASON' }]))
    if (resource === 'chapters') {
      const scoped = url.searchParams.get('version_id')
      if (state.delay) await state.delay
      if (state.fail) { const status = state.fail; state.fail = 0; return fail(status) }
      if (scoped && (id !== '301' || scoped !== '501')) return fail(404)
      if (scoped && (!state.chapterEligible || data.versions.status !== 'pending_review' || data.versions.assigned_to_admin_id !== 1)) return fail(403)
      return ok(paged([{ id: 701, sort_order: 1, title: scoped ? 'AUTHORIZED_CHAPTER_TITLE' : 'POISON_CHAPTER_TITLE', content: scoped ? 'AUTHORIZED_CHAPTER_BODY' : 'POISON_CHAPTER_BODY', source_manifest: 'POISON_MANIFEST' }]))
    }
    if (resource === 'versions') return ok(paged([{ ...data.versions, title_snapshot: 'POISON_LIST_EDITION' }, { ...data.versions, id: 500, version_number: 1, status: 'approved', price: '1.234' }]))
    if (id && /^[1-9][0-9]*$/.test(id)) {
      const response = { ...item, source_tracker: 'POISON_SOURCE', source_manifest: 'POISON_MANIFEST', evidence: 'POISON_RAW_EVIDENCE', buyer_email: 'POISON_BUYER', storage_path: 'POISON_STORAGE' }
      if (kind === 'applications' && (item.status !== 'pending' || item.assigned_to_admin_id !== 1 || !permissions.includes('creators.applications.review'))) {
        response.experience = 'POISON_UNAUTHORIZED_EXPERIENCE'; response.available_decisions = []; response.evidence_available = null
      }
      if (kind === 'versions' && (item.status !== 'pending_review' || item.assigned_to_admin_id !== 1 || !permissions.includes('marketplace.products.review'))) {
        response.title_snapshot = 'POISON_UNAUTHORIZED_EDITION'; response.description_snapshot = 'POISON_UNAUTHORIZED_EDITION'
      }
      if (kind === 'versions') response.file = { ...(item.file as Record<string, unknown>), storage_path: 'POISON_STORAGE', external_url: 'https://poison.invalid/file.pdf' }
      return ok(response)
    }
    const allowed = ['search', 'status', 'from', 'to', 'page', 'per_page', 'sort_by', 'sort_direction', ...(['applications', 'creators'].includes(kind) ? ['expertise', kind === 'applications' ? 'review_state' : 'eligibility'] : ['creator_id', 'type', 'product_id', 'version_id', 'currency', 'is_demo'])]
    if ([...url.searchParams.keys()].some((key) => !allowed.includes(key))) return fail(422)
    const search = url.searchParams.get('search')
    const items = Array.from({ length: state.count }, (_, index) => ({ ...item, id: Number(item.id) + index, experience: 'POISON_LIST_EXPERIENCE', description_snapshot: 'POISON_LIST_DESCRIPTION' })).filter((row) => !search || String(row.id) === search)
    return ok(paged(items.slice((pageNumber - 1) * perPage, pageNumber * perPage), items.length))
  })
  return { calls, state, delay: () => { state.delay = new Promise<void>((resolve) => { state.release = resolve }) }, release: () => { state.release(); state.delay = null } }
}
async function confirm(page: Page) {
  await page.getByLabel('Reason', { exact: true }).fill('Verified synthetic administrative decision with adequate explanation.')
  await page.getByRole('button', { name: 'Review action', exact: true }).click()
  await page.getByRole('button', { name: 'Confirm action', exact: true }).click()
}
async function proof(page: Page) {
  await page.getByLabel('Password', { exact: true }).fill('synthetic-password')
  await page.getByLabel('Authentication code', { exact: true }).fill('123456')
  await page.getByRole('button', { name: 'Confirm and continue', exact: true }).click()
}
for (const kind of ['applications', 'creators', 'books', 'products', 'purchases']) test(kind + ' listing filters sorting pagination and detail contracts', async ({ page }) => {
  const mock = await backend(page), m = economyMessages('en')
  await page.goto(origin + '/admin' + routes[kind])
  await expect(page.getByRole('table')).toBeVisible()
  await expect(page.locator('select:visible')).toHaveCount(0)
  await expect(page.locator('main')).not.toContainText('POISON_')
  await page.getByRole('combobox', { name: 'Rows per page', exact: true }).click()
  await page.getByRole('option', { name: '10', exact: true }).click()
  await page.getByRole('button', { name: 'Next', exact: true }).click()
  await expect(page.getByText('Page 2 of 3', { exact: true })).toBeVisible()
  await page.getByRole('button', { name: 'Sort', exact: true }).click()
  await page.getByRole('menuitemradio', { name: 'ID', exact: true }).click()
  await page.getByRole('menuitemradio', { name: 'Ascending', exact: true }).click()
  await page.keyboard.press('Escape')
  await page.getByLabel('Search by ID', { exact: true }).fill(String(rows[kind].id))
  await expect.poll(() => mock.calls.some((call) => call.path === paths[kind] && call.params.get('page') === '1' && call.params.get('search') === String(rows[kind].id) && call.params.get('sort_direction') === 'asc')).toBe(true)
  await page.getByRole('button', { name: 'Status', exact: true }).click()
  await page.getByRole('menuitemradio', { name: m[String(rows[kind].status)], exact: true }).click()
  await expect.poll(() => mock.calls.some((call) => call.path === paths[kind] + '/statistics' && call.params.get('status') === rows[kind].status)).toBe(true)
  await page.getByRole('button', { name: 'Add filter', exact: true }).click()
  await page.getByRole('menuitem', { name: 'Date range', exact: true }).click()
  await expect(page.getByRole('grid')).toBeVisible()
  await page.keyboard.press('Escape')
  await page.getByRole('button', { name: 'Details #' + rows[kind].id, exact: true }).click()
  await expect(page.getByRole('tabpanel')).toBeVisible()
  await expect(page.locator('main')).not.toContainText('POISON_')
  const tabs = kind === 'creators' ? ['history', 'activity'] : kind === 'books' ? ['history', 'chapters'] : kind === 'products' ? ['history', 'versions'] : kind === 'applications' ? ['history'] : []
  for (const tab of tabs) {
    await page.getByRole('tab', { name: m[tab], exact: true }).click()
    if (tab === 'versions') {
      await expect(page.getByRole('table')).toBeVisible()
      await page.getByRole('button', { name: 'Details #501', exact: true }).click()
      await expect(page.getByRole('tabpanel')).toBeVisible()
    } else await expect(page.getByRole('tabpanel').getByRole('status')).toHaveCount(0)
    await expect(page.locator('main')).not.toContainText('POISON_')
  }
})

test('version navigation uses product-scoped listing with no invented global API', async ({ page }) => {
  const mock = await backend(page)
  await page.goto(origin + '/admin/product-review')
  await page.getByLabel('Version ID', { exact: true }).fill('501')
  await page.getByRole('button', { name: 'Open version', exact: true }).click()
  await expect(page.getByRole('tabpanel')).toBeVisible()
  expect(mock.calls.some((call) => call.path === '/marketplace/versions' || call.path === '/marketplace/versions/statistics')).toBe(false)
})

for (const operation of ['approve', 'reject']) test('application review and ' + operation + ' preserve pending lifecycle and eligibility', async ({ page }) => {
  const mock = await backend(page), m = economyMessages('en')
  mock.state.data.applications.assigned_to_admin_id = null; mock.state.data.applications.review_state = 'unassigned'
  await page.goto(origin + '/admin/creator-applications/101')
  await page.getByRole('button', { name: 'Begin review', exact: true }).click(); await confirm(page)
  await expect(page.getByRole('dialog')).toHaveCount(0)
  expect(mock.state.data.applications.status).toBe('pending')
  await page.getByRole('button', { name: 'Show authorized experience', exact: true }).click()
  await expect(page.getByText('AUTHORIZED_APPLICATION_EXPERIENCE', { exact: true })).toBeVisible()
  await page.getByRole('button', { name: m[operation], exact: true }).click(); await confirm(page)
  await expect(page.getByRole('dialog')).toHaveCount(0)
  await expect(page.getByText('AUTHORIZED_APPLICATION_EXPERIENCE')).toHaveCount(0)
  const post = mock.calls.find((call) => call.path.endsWith('/' + operation) && call.method === 'POST')!
  expect(Object.keys(post.body)).toEqual(['reason']); expect(post.key).toMatch(/^[a-f0-9-]{36}$/); expect(post.csrf).toBe('synthetic-csrf')
  expect(mock.calls.some((call) => call.path === '/auth/reauth')).toBe(false)
})

test('application eligibility ownership terminal states and raw evidence remain protected', async ({ page }) => {
  const mock = await backend(page)
  mock.state.data.applications.account_eligible = false; mock.state.data.applications.available_decisions = ['reject']
  await page.goto(origin + '/admin/creator-applications/101')
  await expect(page.getByRole('tabpanel')).toBeVisible()
  await expect(page.getByRole('button', { name: 'Approve application', exact: true })).toHaveCount(0)
  await page.getByRole('button', { name: 'Show authorized experience', exact: true }).click()
  await expect(page.getByText('AUTHORIZED_APPLICATION_EXPERIENCE')).toBeVisible()
  mock.state.data.applications.assigned_to_admin_id = 2
  await page.getByRole('button', { name: 'Refresh workspace', exact: true }).click()
  await expect(page.getByRole('tabpanel')).toBeVisible()
  await expect(page.getByText('AUTHORIZED_APPLICATION_EXPERIENCE')).toHaveCount(0)
  await expect(page.getByRole('button', { name: 'Show authorized experience', exact: true })).toHaveCount(0)
  mock.state.data.applications.status = 'withdrawn'
  await page.reload(); await expect(page.getByRole('tabpanel')).toBeVisible()
  await expect(page.getByRole('button', { name: 'Begin review', exact: true })).toHaveCount(0)
  await expect(page.locator('main')).not.toContainText('POISON_')
})

test('creator suspend restore revoke preserve independent account and commercial state', async ({ page }) => {
  const mock = await backend(page), m = economyMessages('en'), book = structuredClone(mock.state.data.books)
  await page.goto(origin + '/admin/creators/201')
  for (const operation of ['suspend', 'restore', 'revoke']) {
    await page.getByRole('button', { name: m[operation], exact: true }).click(); await confirm(page)
    if (operation === 'revoke') await proof(page)
    await expect(page.getByRole('dialog')).toHaveCount(0)
  }
  expect(mock.state.data.creators.account_eligible).toBe(true)
  expect(mock.state.data.books).toEqual(book)
  await expect(page.getByRole('button', { name: 'Restore creator', exact: true })).toHaveCount(0)
  expect(mock.calls.filter((call) => call.path === '/auth/reauth')).toHaveLength(1)
})

test('ineligible account blocks profile restoration without changing account restrictions', async ({ page }) => {
  const mock = await backend(page)
  mock.state.data.creators.status = 'suspended'; mock.state.data.creators.account_eligible = false; mock.state.data.creators.commercially_eligible = false
  await page.goto(origin + '/admin/creators/201'); await expect(page.getByRole('tabpanel')).toBeVisible()
  await expect(page.getByRole('button', { name: 'Restore creator', exact: true })).toHaveCount(0)
  await expect(page.getByText('Creator profile status, account eligibility and effective commercial eligibility are independent. Restoring a profile cannot override account restrictions.', { exact: true })).toBeVisible()
})

for (const kind of ['books', 'products']) test(kind + ' exact restriction restoration retains generation publication and previous editions', async ({ page }) => {
  const mock = await backend(page), m = economyMessages('en'), version = structuredClone(mock.state.data.versions), purchase = structuredClone(mock.state.data.purchases)
  await page.goto(origin + '/admin' + routes[kind] + '/' + rows[kind].id)
  await page.getByRole('button', { name: kind === 'books' ? m.restrictBook : m.suspendProduct, exact: true }).click(); await confirm(page)
  await expect(page.getByRole('dialog')).toHaveCount(0)
  await page.getByRole('button', { name: 'Restore exact restriction #901', exact: true }).click(); await confirm(page); await proof(page)
  await expect(page.getByRole('dialog')).toHaveCount(0)
  expect(mock.calls.find((call) => call.path.endsWith('/restore') && call.method === 'POST')?.body.moderation_action_id).toBe(901)
  expect(mock.state.data.versions).toEqual(version); expect(mock.state.data.purchases).toEqual(purchase)
  if (kind === 'books') { expect(mock.state.data.books.status).toBe('ready'); expect(mock.state.data.books.export_state).toBe('completed'); expect(mock.state.data.books.revision).toBe(3) }
  else expect(mock.state.data.products.status).toBe('unpublished')
})

for (const operation of ['approve', 'reject']) test('submitted version review and ' + operation + ' preserve immutable snapshots and purchase references', async ({ page }) => {
  const mock = await backend(page), before = structuredClone(mock.state.data.versions), purchase = structuredClone(mock.state.data.purchases)
  mock.state.data.versions.assigned_to_admin_id = null
  await page.goto(origin + '/admin/marketplace/versions/501')
  await page.getByRole('button', { name: 'Begin review', exact: true }).click(); await confirm(page)
  await expect(page.getByRole('dialog')).toHaveCount(0)
  expect(mock.state.data.versions.status).toBe('pending_review')
  await page.getByRole('button', { name: 'Inspect exact evidence', exact: true }).click()
  await expect(page.getByText('AUTHORIZED_EDITION_TITLE')).toBeVisible()
  await page.getByRole('button', { name: operation === 'approve' ? 'Approve edition' : 'Reject edition', exact: true }).click(); await confirm(page)
  await expect(page.getByRole('dialog')).toHaveCount(0)
  await expect(page.getByText('AUTHORIZED_EDITION_TITLE')).toHaveCount(0)
  for (const key of ['price', 'currency', 'title_snapshot', 'description_snapshot', 'version_number', 'file']) expect(mock.state.data.versions[key]).toEqual(before[key])
  expect(mock.state.data.purchases).toEqual(purchase); expect(mock.state.data.products.status).toBe('unpublished')
  await expect(page.getByRole('button', { name: 'Begin review', exact: true })).toHaveCount(0)
  await expect(page.locator('main')).not.toContainText('POISON_')
})

test('book chapter bodies load only on explicit exact assigned version inspection', async ({ page }) => {
  const mock = await backend(page)
  await page.goto(origin + '/admin/marketplace/versions/501')
  await page.getByLabel('Known linked book ID', { exact: true }).fill('301')
  await page.getByRole('button', { name: 'Open book review context', exact: true }).click()
  await expect(page).toHaveURL(/\/books\/301\?version_id=501$/)
  expect(mock.calls.some((call) => call.path.endsWith('/chapters'))).toBe(false)
  await page.getByRole('tab', { name: 'Chapter metadata', exact: true }).click()
  await expect(page.getByRole('tabpanel').getByRole('status')).toHaveCount(0)
  expect(mock.calls.findLast((call) => call.path.endsWith('/chapters'))?.params.has('version_id')).toBe(false)
  await expect(page.locator('main')).not.toContainText('POISON_CHAPTER')
  await page.getByRole('button', { name: 'Inspect authorized chapter text', exact: true }).click()
  await expect(page.getByText('AUTHORIZED_CHAPTER_BODY')).toBeVisible()
  expect(mock.calls.findLast((call) => call.path.endsWith('/chapters'))?.params.get('version_id')).toBe('501')
  mock.state.data.versions.assigned_to_admin_id = 2
  await page.getByRole('button', { name: 'Refresh workspace', exact: true }).click()
  await expect(page.getByRole('tabpanel')).toBeVisible()
  await expect(page.getByText('AUTHORIZED_CHAPTER_BODY')).toHaveCount(0)
  await page.getByRole('tab', { name: 'Chapter metadata', exact: true }).click()
  await page.getByRole('button', { name: 'Inspect authorized chapter text', exact: true }).click()
  await expect(page.getByRole('alert')).toBeVisible()
  await expect(page.getByText('AUTHORIZED_CHAPTER_BODY')).toHaveCount(0)
})

test('book wrong version duplicate context and late chapter responses fail closed', async ({ page }) => {
  const mock = await backend(page)
  await page.goto(origin + '/admin/books/301?version_id=999')
  await page.getByRole('tab', { name: 'Chapter metadata', exact: true }).click()
  await page.getByRole('button', { name: 'Inspect authorized chapter text', exact: true }).click()
  await expect(page.getByRole('alert')).toBeVisible()
  await page.goto(origin + '/admin/books/301?version_id=501&version_id=999')
  await expect(page.getByRole('alert')).toBeVisible()
  const previous = mock.calls.filter((call) => call.path.endsWith('/chapters')).length
  await page.goto(origin + '/admin/books/301?version_id=501')
  await page.getByRole('tab', { name: 'Chapter metadata', exact: true }).click()
  await expect.poll(() => mock.calls.filter((call) => call.path.endsWith('/chapters')).length > previous).toBe(true)
  mock.delay()
  await page.getByRole('button', { name: 'Inspect authorized chapter text', exact: true }).click()
  await page.getByRole('tab', { name: 'Overview', exact: true }).click()
  mock.release()
  await expect(page.getByText('AUTHORIZED_CHAPTER_BODY')).toHaveCount(0)
})

test('purchase values preserve exact decimal strings separate currencies and demo labels', async ({ page }) => {
  const mock = await backend(page)
  await page.goto(origin + '/admin/marketplace/purchases')
  await page.getByText('Statistics details', { exact: true }).click()
  await expect(page.getByText(/USD 11999999989\.476/).first()).toBeVisible()
  await expect(page.getByText(/JOD 0\.300/)).toBeVisible()
  await expect(page.getByText(/JOD 0\.100/)).toBeVisible()
  await page.getByRole('button', { name: 'Details #601', exact: true }).click()
  await expect(page.getByRole('tabpanel')).toBeVisible()
  await expect(page.getByRole('tabpanel').getByText('USD 999999999.123', { exact: true })).toBeVisible()
  await expect(page.getByText('Demo transaction', { exact: true })).toBeVisible()
  expect(mock.state.data.purchases.product_version_id).toBe(500)
})

test('demo purchase revocation consumes new proof per intentional retry with stable receipt', async ({ page }) => {
  const mock = await backend(page), before = structuredClone(mock.state.data.purchases)
  await page.goto(origin + '/admin/marketplace/purchases/601')
  mock.state.fail = 409
  await page.getByRole('button', { name: 'Revoke demo entitlement', exact: true }).click(); await confirm(page); await proof(page)
  await expect(page.getByRole('alert')).toBeVisible()
  await proof(page); await expect(page.getByRole('dialog')).toHaveCount(0)
  const posts = mock.calls.filter((call) => call.path.endsWith('/revoke') && call.method === 'POST')
  expect(posts).toHaveLength(2); expect(posts[0].key).toBe(posts[1].key)
  expect(mock.calls.filter((call) => call.path === '/auth/reauth')).toHaveLength(2)
  for (const key of ['product_version_id', 'price_at_purchase', 'currency', 'is_demo', 'purchased_at']) expect(mock.state.data.purchases[key]).toEqual(before[key])
})

test('non-demo purchases and terminal editions have no unsupported mutation controls', async ({ page }) => {
  const mock = await backend(page)
  mock.state.data.purchases.is_demo = false
  await page.goto(origin + '/admin/marketplace/purchases/601'); await expect(page.getByRole('tabpanel')).toBeVisible()
  await expect(page.getByRole('button', { name: 'Revoke demo entitlement', exact: true })).toHaveCount(0)
  mock.state.data.versions.status = 'approved'
  await page.goto(origin + '/admin/marketplace/versions/501'); await expect(page.getByRole('tabpanel')).toBeVisible()
  await expect(page.getByRole('button', { name: 'Approve edition', exact: true })).toHaveCount(0)
  await expect(page.getByRole('button', { name: 'Begin review', exact: true })).toHaveCount(0)
  await expect(page.locator('input')).toHaveCount(0)
  await expect(page.locator('main')).not.toContainText('POISON_')
})

test('read-only grants permit safe details without review evidence or mutation authority', async ({ page }) => {
  await backend(page, ['creators.view', 'books.view', 'marketplace.products.view', 'marketplace.purchases.view'])
  for (const kind of Object.keys(paths)) {
    await page.goto(origin + '/admin' + paths[kind] + '/' + rows[kind].id)
    await expect(page.getByRole('tabpanel')).toBeVisible()
    await expect(page.locator('main')).not.toContainText('POISON_')
    await expect(page.getByRole('button', { name: 'Begin review', exact: true })).toHaveCount(0)
    await expect(page.getByRole('button', { name: 'Inspect exact evidence', exact: true })).toHaveCount(0)
    await expect(page.getByRole('button', { name: 'Revoke demo entitlement', exact: true })).toHaveCount(0)
  }
})

test('ordinary Admin cannot enter Super Admin economy sections even with stale grants', async ({ page }) => {
  const mock = await backend(page, grants, 'admin')
  await page.goto(origin + '/admin/books/301')
  await expect(page.getByText('Access denied', { exact: true })).toBeVisible()
  expect(mock.calls.some((call) => call.path.startsWith('/books'))).toBe(false)
})

for (const status of [403, 409, 401]) test('failed edition decision ' + status + ' clears inspection without optimistic success', async ({ page }) => {
  const mock = await backend(page)
  await page.goto(origin + '/admin/marketplace/versions/501')
  await page.getByRole('button', { name: 'Inspect exact evidence', exact: true }).click()
  await expect(page.getByText('AUTHORIZED_EDITION_TITLE')).toBeVisible()
  mock.state.fail = status
  await page.getByRole('button', { name: 'Approve edition', exact: true }).click(); await confirm(page)
  if (status === 401) await expect(page).toHaveURL(/\/admin\/login/)
  else await expect(page.getByRole('alert')).toBeVisible()
  await expect(page.getByText('AUTHORIZED_EDITION_TITLE')).toHaveCount(0)
  expect(mock.state.data.versions.status).toBe('pending_review')
})

test('creator confirmation prevents duplicate in-flight submission', async ({ page }) => {
  const mock = await backend(page)
  await page.goto(origin + '/admin/creators/201')
  await page.getByRole('button', { name: 'Suspend creator', exact: true }).click()
  mock.delay(); await confirm(page)
  await expect(page.getByRole('button', { name: 'Confirm action', exact: true })).toBeDisabled()
  await expect.poll(() => mock.calls.filter((call) => call.path.endsWith('/suspend') && call.method === 'POST').length).toBe(1)
  mock.release(); await expect(page.getByRole('dialog')).toHaveCount(0)
})

test('contextual application filters preserve exact expertise review assignment and UTC date keys', async ({ page }) => {
  const mock = await backend(page)
  await page.goto(origin + '/admin/creator-applications')
  await page.getByRole('button', { name: 'Add filter', exact: true }).click()
  await page.getByRole('menuitem', { name: 'Date range', exact: true }).click()
  const days = page.locator('button[data-date]'), from = await days.nth(0).getAttribute('data-date'), to = await days.nth(3).getAttribute('data-date')
  await days.nth(0).click(); await days.nth(3).click()
  await page.getByRole('button', { name: 'Apply', exact: true }).click()
  await expect.poll(() => mock.calls.some((call) => call.path === '/creator-applications' && call.params.get('from') === from && call.params.get('to') === to)).toBe(true)
  await page.getByRole('button', { name: 'Add filter', exact: true }).click()
  await page.getByRole('menuitem', { name: 'Expertise', exact: true }).click()
  await page.getByLabel('Expertise', { exact: true }).fill('Habit education')
  await page.getByRole('button', { name: 'Apply', exact: true }).click()
  await page.getByRole('button', { name: 'Add filter', exact: true }).click()
  await page.getByRole('menuitem', { name: 'Review assignment', exact: true }).click()
  await page.getByRole('menuitemradio', { name: 'Assigned to me', exact: true }).click()
  await expect.poll(() => mock.calls.some((call) => call.path === '/creator-applications' && call.params.get('expertise') === 'Habit education' && call.params.get('review_state') === 'assigned_to_me' && call.params.get('page') === '1')).toBe(true)
  expect(mock.calls.some((call) => call.params.has('created_from') || call.params.get('status') === 'under_review')).toBe(false)
})

test('contextual purchase filters keep demo classification single-valued and currency separate', async ({ page }) => {
  const mock = await backend(page)
  await page.goto(origin + '/admin/marketplace/purchases')
  await page.getByRole('button', { name: 'Add filter', exact: true }).click()
  await page.getByRole('menuitem', { name: 'Currency', exact: true }).click()
  await page.getByLabel('Currency', { exact: true }).fill('JOD')
  await page.getByRole('button', { name: 'Apply', exact: true }).click()
  await page.getByRole('button', { name: 'Add filter', exact: true }).click()
  await page.getByRole('menuitem', { name: 'Demo classification', exact: true }).click()
  await page.getByRole('menuitemradio', { name: 'Demo transaction', exact: true }).click()
  await expect.poll(() => mock.calls.some((call) => call.path === '/marketplace/purchases' && call.params.get('currency') === 'JOD' && call.params.get('is_demo') === '1')).toBe(true)
  await page.getByRole('button', { name: 'Remove filter: Demo classification: Demo transaction', exact: true }).click()
  await expect.poll(() => mock.calls.findLast((call) => call.path === '/marketplace/purchases')?.params.has('is_demo')).toBe(false)
})

for (const mobile of [false, true]) for (const kind of Object.keys(paths)) test(kind + ' renders ' + (mobile ? 'Arabic dark mobile' : 'English desktop'), async ({ page }, info) => {
  const mock = await backend(page); mock.state.count = 3
  await page.setViewportSize(mobile ? { width: 390, height: 844 } : { width: 1440, height: 1000 })
  if (mobile) await page.addInitScript(() => { localStorage.setItem('taqaddomi.language', 'ar'); localStorage.setItem('taqaddomi.theme', 'dark') })
  else await page.emulateMedia({ colorScheme: 'light' })
  await page.goto(origin + '/admin' + routes[kind] + (kind === 'versions' ? '/501' : ''))
  if (kind !== 'versions') await expect(page.getByRole('table')).toBeVisible()
  else await expect(page.getByRole('tabpanel')).toBeVisible()
  await expect(page.locator('html')).toHaveAttribute('dir', mobile ? 'rtl' : 'ltr')
  expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1)).toBe(true)
  await page.screenshot({ path: info.outputPath('screen.png'), fullPage: true })
  if (kind !== 'versions') {
    await page.getByRole('button', { name: economyMessages(mobile ? 'ar' : 'en').details + ' #' + rows[kind].id, exact: true }).click()
    await expect(page.getByRole('tabpanel')).toBeVisible()
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1)).toBe(true)
    await page.screenshot({ path: info.outputPath('detail.png'), fullPage: true })
  }
  expect(await page.evaluate(() => JSON.stringify({ ...localStorage, ...sessionStorage }))).not.toMatch(/EXPERIENCE|CHAPTER|EDITION|synthetic-password/)
})
