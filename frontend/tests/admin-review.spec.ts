import { expect, test } from '@playwright/test'
import type { Page } from '@playwright/test'
import { report, appeal, action, history, statistics } from './fixtures/review-contracts'
import { reviewMessages } from '../src/features/admin/review/messages'

const origin = 'http://127.0.0.1:5175'
const grants = ['reports.view', 'reports.review', 'reports.resolve', 'reports.dismiss', 'moderation.actions.view', 'moderation.actions.reverse_temporary', 'moderation.actions.reverse_permanent',
  'appeals.view', 'appeals.review', 'appeals.resolve_temporary', 'appeals.resolve_permanent', 'users.warn', 'users.suspend', 'users.ban', 'users.restore_temporary', 'users.restore_permanent', 'marketplace.products.view',
  ...['trackers', 'entries', 'posts', 'comments'].map((type) => type + '.moderate')]
type Call = { path: string; method: string; params: URLSearchParams; body: Record<string, unknown>; key?: string; csrf?: string }
async function backend(page: Page, permissions = grants, role = 'admin') {
  const calls: Call[] = []
  const state = { report: structuredClone(report) as Record<string, unknown>, appeal: structuredClone(appeal) as Record<string, unknown>, action: structuredClone(action) as Record<string, unknown>,
    fail: 0, proof: false, delay: null as Promise<void> | null, release: () => {}, evidenceTarget: 200, listCount: 24 }
  await page.route('**/api/v1/admin/**', async (route) => {
    const request = route.request(), url = new URL(request.url()), path = url.pathname.replace('/api/v1/admin', ''), method = request.method(), body = request.postDataJSON() ?? {}
    calls.push({ path, method, params: url.searchParams, body, key: request.headers()['idempotency-key'], csrf: request.headers()['x-csrf-token'] })
    const ok = (data: unknown) => route.fulfill({ json: { success: true, data } })
    const fail = (status: number) => route.fulfill({ status, json: { success: false, code: status === 401 ? 'SESSION_EXPIRED' : undefined, message: 'PRIVATE_SERVER_ERROR', errors: { reason: ['PRIVATE_REASON'] } } })
    if (path === '/auth/me') return ok({ authenticated: true, admin: { id: 1, full_name: 'Synthetic reviewer', role } })
    if (path === '/auth/permissions') return ok({ permissions })
    if (path === '/csrf-token') return ok({ csrf_token: 'fixture-csrf' })
    if (path === '/auth/reauth') { state.proof = true; return ok({ reauthenticated: true }) }
    const isAction = path.startsWith('/moderation/actions'), isAppeal = path.startsWith('/appeals'), item = isAction ? state.action : isAppeal ? state.appeal : state.report
    const parts = path.split('/'), resource = isAction ? parts[4] : parts[3]
    const pageNumber = Number(url.searchParams.get('page') ?? 1), perPage = Number(url.searchParams.get('per_page') ?? 20)
    const paged = (items: unknown[], total = items.length) => ({ items, pagination: { total, current_page: pageNumber, per_page: perPage, last_page: Math.max(1, Math.ceil(total / perPage)) } })
    if (method === 'POST') {
      const needsProof = resource === 'reopen' || (resource === 'actions' && body.action_type === 'permanent_ban') || (resource === 'approve' && item.approval_requires_reauthentication) || (resource === 'reverse' && (item.reversal as Record<string, unknown>).requires_reauthentication)
      if (needsProof) { if (!state.proof) return fail(403); state.proof = false }
      if (state.delay) await state.delay
      if (state.fail) { const status = state.fail; state.fail = 0; return fail(status) }
      if (resource === 'claim' || resource === 'assign') { item.status = 'under_review'; item.assigned_to_admin_id = body.admin_id ?? 1 }
      if (resource === 'release' || resource === 'escalate' || resource === 'reopen') { item.status = 'pending'; item.assigned_to_admin_id = null; item.resolved_at = null }
      if (resource === 'escalate') item.escalated = true
      if (resource === 'priority') item.priority = body.priority
      if (['resolve', 'dismiss', 'approve', 'reject'].includes(resource)) { item.status = ({ resolve: 'resolved', dismiss: 'dismissed', approve: 'approved', reject: 'rejected' } as Record<string, string>)[resource]; item.resolved_at = '2026-12-07T09:00:00Z' }
      if (resource === 'reverse') { item.status = 'revoked'; item.effective = false; item.revoked_at = '2026-12-07T09:00:00Z' }
      return ok(resource === 'actions' ? { moderation_action_id: 901, created: true } : { ...item, statement: undefined })
    }
    if (path.endsWith('/statistics')) return ok({ ...statistics, evidence: { raw: 'POISON_STATS' }, content: 'POISON_STATS', by_target_type: { entry: 24, raw: 'POISON_STATS' } })
    if (resource === 'evidence') {
      if (state.delay) await state.delay
      if (state.fail) { const status = state.fail; state.fail = 0; return fail(status) }
      return ok({ report_id: 45, target_type: item.target_type, target_id: state.evidenceTarget, access: ['message', 'product'].includes(String(item.target_type)) ? 'metadata_only' : 'exact_target_content',
        content: { title: 'EXACT_TARGET_TITLE', content: 'EXACT_TARGET_EVIDENCE', storage_path: 'POISON_STORAGE', private_source: 'POISON_SOURCE' }, stored_evidence_available: true, evidence: 'POISON_RAW_EVIDENCE' })
    }
    if (resource === 'history') return ok(paged([{ ...history, event: isAppeal ? 'appeal.claimed' : history.event, ...(isAppeal ? { reason: undefined } : {}), before_data: 'POISON_AUDIT' }]))
    if (resource === 'actions') return ok(paged([state.action]))
    if (/\/[0-9]+$/.test(path)) {
      const result = { ...item, evidence: 'POISON_RAW_EVIDENCE', reporter_email: 'POISON_REPORTER' }
      if (!isAction && (item.status !== 'under_review' || item.assigned_to_admin_id !== 1)) { result.statement = null; result.evidence_access = false; result.available_decisions = []; result.available_actions = item.status === 'pending' ? ['claim', ...(role === 'super_admin' ? ['assign'] : [])] : role === 'super_admin' ? ['reopen'] : [] }
      if (isAction && (item.reversal as Record<string, unknown>).requires_reauthentication && !state.proof) result.available_actions = []
      return ok(result)
    }
    const search = url.searchParams.get('search')
    const rows = Array.from({ length: state.listCount }, (_, index) => ({ ...item, id: Number(item.id) + index, statement: 'POISON_LIST_STATEMENT', content: 'POISON_LIST_CONTENT' }))
      .filter((row) => !search || String(row.id) === search)
    return ok(paged(rows.slice((pageNumber - 1) * perPage, pageNumber * perPage), rows.length))
  })
  return { calls, state, delay: () => { state.delay = new Promise<void>((resolve) => { state.release = resolve }) }, release: () => { state.release(); state.delay = null } }
}
async function confirm(page: Page, reason = true) {
  if (reason) await page.getByLabel('Reason', { exact: true }).fill('Verified synthetic decision with sufficient explanation.')
  await page.getByRole('button', { name: 'Review action', exact: true }).click()
  await page.getByRole('button', { name: 'Confirm action', exact: true }).click()
}
async function proof(page: Page) {
  await page.getByLabel('Password', { exact: true }).fill('synthetic-password')
  await page.getByLabel('Authentication code', { exact: true }).fill('123456')
  await page.getByRole('button', { name: 'Confirm and continue', exact: true }).click()
}

for (const [route, kind] of [['reports', 'reports'], ['moderation-actions', 'moderation-actions'], ['account-appeals', 'appeals']] as const) {
  test(kind + ' list filters queues pagination use exact supported contracts', async ({ page }) => {
    const mock = await backend(page, grants, 'super_admin'), m = reviewMessages('en')
    await page.goto(origin + '/admin/' + route)
    await expect(page.getByRole('table')).toBeVisible()
    await expect(page.locator('select:visible')).toHaveCount(0)
    await expect(page.locator('main')).not.toContainText('POISON_')
    await page.getByRole('combobox', { name: 'Rows per page', exact: true }).click()
    await page.getByRole('option', { name: '10', exact: true }).click()
    await page.getByRole('button', { name: 'Next', exact: true }).click()
    await expect(page.getByText('Page 2 of 3', { exact: true })).toBeVisible()
    if (kind !== 'moderation-actions') {
      for (const view of ['queue', 'unassigned', 'assigned_to_me', 'escalated']) {
        await page.getByRole('button', { name: m[view], exact: true }).click()
        await expect.poll(() => mock.calls.some((call) => call.path === '/' + kind + '/queue' && (view === 'queue' || call.params.get('scope') === view))).toBe(true)
      }
      await page.getByLabel('Search by ID', { exact: true }).fill('999')
      await expect(page.getByText(m.empty, { exact: true })).toBeVisible()
      await expect(page.getByRole('button', { name: 'Next', exact: true })).toBeDisabled()
      await page.getByLabel('Search by ID', { exact: true }).fill('private')
      await expect(page.getByText(m.numeric, { exact: true })).toBeVisible()
      expect(mock.calls.some((call) => call.params.get('search') === 'private')).toBe(false)
    }
    if (kind === 'appeals') {
      await page.getByRole('button', { name: 'Sort', exact: true }).click()
      await expect(page.getByRole('menuitemradio', { name: 'Ascending', exact: true })).toHaveAttribute('aria-checked', 'true')
      await page.getByRole('menuitemradio', { name: 'ID', exact: true }).click()
      await page.getByRole('menuitemradio', { name: 'Ascending', exact: true }).click()
      await page.keyboard.press('Escape')
      await expect.poll(() => mock.calls.some((call) => call.params.get('sort_by') === 'id' && call.params.get('sort_direction') === 'asc')).toBe(true)
    } else expect(mock.calls.every((call) => !call.params.has('sort_by'))).toBe(true)
    if (await page.getByRole('button', { name: 'Clear filters', exact: true }).count()) await page.getByRole('button', { name: 'Clear filters', exact: true }).click()
    await page.getByRole('button', { name: m.status, exact: true }).click()
    await page.getByRole('menuitemradio', { name: kind === 'moderation-actions' ? 'Revoked' : 'Pending', exact: true }).click()
    await expect.poll(() => mock.calls.some((call) => call.params.get('status') === (kind === 'moderation-actions' ? 'revoked' : 'pending') && call.params.get('page') === '1')).toBe(true)
    await page.getByRole('button', { name: 'Add filter', exact: true }).click()
    await page.getByRole('menuitem', { name: 'Creation dates', exact: true }).click()
    await expect(page.getByRole('grid')).toBeVisible()
  })
}

test('report explicit evidence is exact allowlisted and not prefetched; history/actions lazy', async ({ page }) => {
  const mock = await backend(page)
  await page.goto(origin + '/admin/reports/45')
  await page.getByRole('tab', { name: 'Evidence', exact: true }).click()
  expect(mock.calls.some((call) => call.path.endsWith('/evidence'))).toBe(false)
  await page.getByRole('button', { name: 'Inspect exact evidence', exact: true }).click()
  await expect(page.getByText('EXACT_TARGET_EVIDENCE', { exact: true })).toBeVisible()
  await expect(page.locator('main')).not.toContainText('POISON_')
  await page.getByRole('tab', { name: 'Activity history', exact: true }).click()
  await expect(page.getByText('EXACT_TARGET_EVIDENCE')).toHaveCount(0)
  await expect(page.getByText('Authorized workflow decision.', { exact: true })).toBeVisible()
  await page.getByRole('tab', { name: 'Moderation actions', exact: true }).click()
  await expect(page.getByRole('table')).toBeVisible()
  expect(mock.calls.some((call) => call.path === '/reports/45/actions')).toBe(true)
})

test('statistics use an explicit numeric allowlist without raw evidence fields', async ({ page }) => {
  await backend(page)
  await page.goto(origin + '/admin/reports')
  await page.getByText('Statistics details', { exact: true }).click()
  await expect(page.getByText('Recorded closures in period', { exact: true })).toBeVisible()
  await expect(page.locator('main')).not.toContainText('POISON_STATS')
})

for (const target of ['message', 'product', 'mismatch']) test('report evidence boundary ' + target, async ({ page }) => {
  const mock = await backend(page)
  if (target === 'mismatch') mock.state.evidenceTarget = 201
  else mock.state.report.target_type = target
  await page.goto(origin + '/admin/reports/45')
  await expect(page.getByRole('tabpanel')).toBeVisible()
  await page.getByRole('tab', { name: 'Evidence', exact: true }).click()
  await page.getByRole('button', { name: 'Inspect exact evidence', exact: true }).click()
  await expect(page.getByText(reviewMessages('en').metadata, { exact: true })).toBeVisible()
  await expect(page.getByText('EXACT_TARGET_EVIDENCE')).toHaveCount(0)
})

for (const change of ['reassignment', 'closure', 'late-response']) test('report clears evidence after ' + change, async ({ page }) => {
  const mock = await backend(page)
  await page.goto(origin + '/admin/reports/45')
  await page.getByRole('tab', { name: 'Evidence', exact: true }).click()
  if (change === 'late-response') mock.delay()
  await page.getByRole('button', { name: 'Inspect exact evidence', exact: true }).click()
  if (change !== 'late-response') await expect(page.getByText('EXACT_TARGET_EVIDENCE')).toBeVisible()
  if (change === 'closure') { mock.state.report.status = 'resolved'; mock.state.report.resolved_at = '2026-12-07T09:00:00Z' }
  else mock.state.report.assigned_to_admin_id = 2
  await page.getByRole('button', { name: 'Refresh workspace', exact: true }).click()
  await expect(page.getByRole('tab', { name: 'Evidence', exact: true })).toHaveCount(0)
  mock.release()
  await expect(page.getByText('EXACT_TARGET_EVIDENCE')).toHaveCount(0)
})

test('report workflow claim assign priority release escalate resolve dismiss and reopen contracts', async ({ page }) => {
  const mock = await backend(page, grants, 'super_admin')
  for (const operation of ['claim', 'assign', 'priority', 'release', 'escalate', 'resolve', 'dismiss', 'reopen']) {
    mock.state.report = { ...report, ...(operation === 'claim' ? { status: 'pending', assigned_to_admin_id: null } : {}), ...(operation === 'reopen' ? { status: 'resolved', resolved_at: '2026-12-07T09:00:00Z' } : {}), available_actions: [operation] }
    await page.goto(origin + '/admin/reports/45')
    const m = reviewMessages('en')
    if (operation === 'priority') {
      await page.getByRole('tab', { name: m.assignment, exact: true }).click()
      await page.getByRole('combobox', { name: 'Priority', exact: true }).click()
      await page.getByRole('option', { name: 'Urgent', exact: true }).click()
    }
    await page.getByRole('button', { name: operation === 'priority' ? m.priorityAction : m[operation], exact: true }).click()
    if (operation === 'assign') await page.getByLabel('Recipient administrator ID', { exact: true }).fill('2')
    await confirm(page)
    if (operation === 'reopen') await proof(page)
    await expect(page.getByRole('dialog')).toHaveCount(0)
    const call = mock.calls.findLast((call) => call.path === '/reports/45/' + operation && call.method === 'POST')!
    expect(call).toBeDefined(); expect(call.key).toMatch(/^[a-f0-9-]{36}$/); expect(call.csrf).toBe('fixture-csrf')
    if (operation === 'resolve') expect(Object.keys(call.body)).toEqual(['resolution_notes'])
    if (operation === 'priority') expect(call.body.priority).toBe('urgent')
    if (operation === 'assign') expect(call.body.admin_id).toBe(2)
  }
})

for (const operation of ['warning', 'temporary_suspension', 'permanent_ban', 'restrict_content']) test('report domain moderation ' + operation, async ({ page }) => {
  const mock = await backend(page, grants, 'super_admin')
  mock.state.report.target_type = operation === 'restrict_content' ? 'entry' : 'user'
  mock.state.report.available_actions = [operation]
  await page.goto(origin + '/admin/reports/45')
  const m = reviewMessages('en')
  await page.getByRole('button', { name: operation === 'warning' ? m.warningAction : m[operation], exact: true }).click()
  if (operation === 'temporary_suspension') {
    await page.getByRole('combobox', { name: 'Suspension duration (days)', exact: true }).click()
    await page.getByRole('option', { name: '7', exact: true }).click()
  }
  await confirm(page)
  if (operation === 'permanent_ban') await proof(page)
  await expect(page.getByRole('dialog')).toHaveCount(0)
  const call = mock.calls.find((call) => call.path === '/reports/45/actions' && call.method === 'POST')!
  expect(call.body.action_type).toBe(operation)
  expect(Object.hasOwn(call.body, 'target_id')).toBe(false)
  expect(Object.hasOwn(call.body, 'duration_days')).toBe(operation === 'temporary_suspension')
  expect(mock.calls.filter((call) => call.path === '/auth/reauth')).toHaveLength(operation === 'permanent_ban' ? 1 : 0)
})

test('appeal statement history workflows and exact temporary approval/rejection', async ({ page }) => {
  const mock = await backend(page, grants, 'super_admin')
  for (const operation of ['claim', 'assign', 'release', 'escalate', 'approve', 'reject']) {
    mock.state.appeal = { ...appeal, ...(operation === 'claim' ? { status: 'pending', assigned_to_admin_id: null } : {}) }
    await page.goto(origin + '/admin/account-appeals/55')
    if (operation === 'approve') {
      await expect(page.getByText('AUTHORIZED_APPEAL_STATEMENT')).toHaveCount(0)
      await page.getByRole('button', { name: 'Show authorized statement', exact: true }).click()
      await expect(page.getByText('AUTHORIZED_APPEAL_STATEMENT')).toBeVisible()
      await page.getByRole('tab', { name: 'Activity history', exact: true }).click()
      await expect(page.getByText('appeal.claimed', { exact: true })).toBeVisible()
      await expect(page.getByText('AUTHORIZED_APPEAL_STATEMENT')).toHaveCount(0)
      await page.getByRole('tab', { name: 'Overview', exact: true }).click()
    }
    await page.getByRole('button', { name: reviewMessages('en')[operation], exact: true }).click()
    if (operation === 'assign') await page.getByLabel('Recipient administrator ID', { exact: true }).fill('2')
    await confirm(page)
    await expect(page.getByRole('dialog')).toHaveCount(0)
    const call = mock.calls.findLast((call) => call.path === '/appeals/55/' + operation && call.method === 'POST')!
    expect(call).toBeDefined(); expect(call.key).toBeTruthy()
    if (['approve', 'reject'].includes(operation)) expect(Object.keys(call.body)).toEqual(['resolution'])
  }
  expect(mock.calls.some((call) => call.path.includes('/reports/'))).toBe(false)
})

test('permanent appeal approval retries consume fresh proof with stable exact receipt', async ({ page }) => {
  const mock = await backend(page, grants, 'super_admin')
  mock.state.appeal.action_type = 'ban_account'; mock.state.appeal.approval_requires_reauthentication = true; mock.state.fail = 409
  await page.goto(origin + '/admin/account-appeals/55')
  await page.getByRole('button', { name: 'Approve appeal', exact: true }).click()
  await confirm(page); await proof(page)
  await expect(page.getByRole('alert')).toBeVisible()
  await proof(page)
  await expect(page.getByRole('dialog')).toHaveCount(0)
  const posts = mock.calls.filter((call) => call.path.endsWith('/approve') && call.method === 'POST')
  expect(posts).toHaveLength(2); expect(posts[0].key).toBe(posts[1].key)
  expect(mock.calls.filter((call) => call.path === '/auth/reauth')).toHaveLength(2)
})

for (const status of [403, 409, 422, 401]) test('failed report mutation ' + status + ' is safe and never optimistic', async ({ page }) => {
  const mock = await backend(page)
  await page.goto(origin + '/admin/reports/45')
  mock.state.fail = status
  await page.getByRole('button', { name: 'Resolve report', exact: true }).click()
  await confirm(page)
  if (status === 401) await expect(page).toHaveURL(/\/admin\/login/)
  else await expect(page.getByRole('alert')).toBeVisible()
  await expect(page.locator('body')).not.toContainText('PRIVATE_SERVER_ERROR')
  expect(mock.state.report.status).toBe('under_review')
})

test('duplicate confirmation sends one request while in flight', async ({ page }) => {
  const mock = await backend(page)
  await page.goto(origin + '/admin/reports/45')
  await page.getByRole('button', { name: 'Resolve report', exact: true }).click()
  mock.delay(); await confirm(page)
  await expect(page.getByRole('button', { name: 'Confirm action', exact: true })).toBeDisabled()
  expect(mock.calls.filter((call) => call.path.endsWith('/resolve'))).toHaveLength(1)
  mock.release(); await expect(page.getByRole('dialog')).toHaveCount(0)
})

for (const permanent of [false, true]) test('exact global reversal ' + (permanent ? 'permanent' : 'temporary'), async ({ page }) => {
  const mock = await backend(page, grants, permanent ? 'super_admin' : 'admin')
  if (permanent) { mock.state.action.action_type = 'ban_account'; mock.state.action.issuer_role = 'super_admin'; mock.state.action.reversal = { requires_reauthentication: true, report_context_id: null } }
  await page.goto(origin + '/admin/moderation-actions/901')
  await page.getByRole('button', { name: 'Reverse exact action', exact: true }).click()
  await confirm(page)
  if (permanent) await proof(page)
  await expect(page.getByRole('dialog')).toHaveCount(0)
  await expect(page.getByRole('button', { name: 'Reverse exact action', exact: true })).toHaveCount(0)
  const call = mock.calls.find((call) => call.path === '/moderation/actions/901/reverse' && call.method === 'POST')!
  expect(Object.keys(call.body)).toEqual(['reason'])
  expect(mock.calls.some((call) => call.path.endsWith('/reopen'))).toBe(false)
})

test('permissions terminal states issuer authority and unknown actions fail closed', async ({ page }) => {
  const mock = await backend(page, grants.filter((grant) => !['reports.review', 'appeals.resolve_permanent'].includes(grant)))
  await page.goto(origin + '/admin/reports/45')
  await expect(page.getByRole('tabpanel')).toBeVisible()
  await expect(page.getByRole('button', { name: 'Resolve report', exact: true })).toHaveCount(0)
  await expect(page.getByRole('tab', { name: 'Evidence', exact: true })).toHaveCount(0)
  mock.state.appeal.action_type = 'ban_account'; mock.state.appeal.approval_requires_reauthentication = true
  await page.goto(origin + '/admin/appeals/55')
  await expect(page).toHaveURL(/\/admin\/account-appeals\/55$/)
  await expect(page.getByRole('tabpanel')).toBeVisible()
  await expect(page.getByRole('button', { name: 'Approve appeal', exact: true })).toHaveCount(0)
  await expect(page.getByRole('button', { name: 'Reject appeal', exact: true })).toHaveCount(0)
  mock.state.appeal.status = 'withdrawn'
  await page.reload()
  await expect(page.getByRole('tabpanel')).toBeVisible()
  await expect(page.getByRole('button', { name: 'Claim case', exact: true })).toHaveCount(0)
  mock.state.action.issuer_role = null
  await page.goto(origin + '/admin/moderation-actions/901')
  await expect(page.getByRole('tabpanel')).toBeVisible()
  await expect(page.getByRole('button', { name: 'Reverse exact action', exact: true })).toHaveCount(0)
  mock.state.action.issuer_role = 'admin'; mock.state.action.action_type = 'unknown_legacy_action'
  await page.reload()
  await expect(page.getByRole('tabpanel')).toBeVisible()
  await expect(page.getByRole('button', { name: 'Reverse exact action', exact: true })).toHaveCount(0)
})

test('appeal statement is removed after reassignment and permanent rejection needs no proof', async ({ page }) => {
  const mock = await backend(page, grants, 'super_admin')
  await page.goto(origin + '/admin/account-appeals/55')
  await page.getByRole('button', { name: 'Show authorized statement', exact: true }).click()
  await expect(page.getByText('AUTHORIZED_APPEAL_STATEMENT')).toBeVisible()
  mock.state.appeal.assigned_to_admin_id = 2
  await page.getByRole('button', { name: 'Refresh workspace', exact: true }).click()
  await expect(page.getByRole('tabpanel')).toBeVisible()
  await expect(page.getByText('AUTHORIZED_APPEAL_STATEMENT')).toHaveCount(0)
  mock.state.appeal = { ...appeal, action_type: 'ban_account', approval_requires_reauthentication: true }
  await page.reload()
  await page.getByRole('button', { name: 'Reject appeal', exact: true }).click()
  await confirm(page)
  await expect(page.getByRole('dialog')).toHaveCount(0)
  expect(mock.calls.some((call) => call.path === '/auth/reauth')).toBe(false)
  expect(mock.calls.some((call) => call.path.endsWith('/reverse'))).toBe(false)
})

test('report evidence expired session clears the protected workspace', async ({ page }) => {
  const mock = await backend(page)
  await page.goto(origin + '/admin/reports/45')
  await page.getByRole('tab', { name: 'Evidence', exact: true }).click()
  mock.state.fail = 401
  await page.getByRole('button', { name: 'Inspect exact evidence', exact: true }).click()
  await expect(page).toHaveURL(/\/admin\/login/)
  await expect(page.getByText('EXACT_TARGET_EVIDENCE')).toHaveCount(0)
})

for (const matching of [true, false]) test('content reversal alternate report context exact match ' + matching, async ({ page }) => {
  const mock = await backend(page)
  mock.state.action = { ...action, target_type: 'entry', target_id: matching ? 200 : 201, action_type: 'restrict_distribution', available_actions: [] }
  await page.goto(origin + '/admin/moderation-actions/901')
  await page.getByText('Exact open report context ID (optional)', { exact: true }).click()
  await page.getByLabel('Exact open report context ID (optional)', { exact: true }).fill('45')
  await page.getByRole('button', { name: 'Reverse exact action', exact: true }).click()
  await confirm(page)
  if (matching) {
    await expect(page.getByRole('dialog')).toHaveCount(0)
    expect(mock.calls.find((call) => call.path.endsWith('/reverse'))?.body.report_id).toBe(45)
  } else {
    await expect(page.getByRole('alert')).toBeVisible()
    expect(mock.calls.some((call) => call.path.endsWith('/reverse'))).toBe(false)
  }
})

test('higher authority content reversal uses fresh proof and both registered reversal grants', async ({ page }) => {
  const mock = await backend(page, grants, 'super_admin')
  mock.state.action = { ...action, target_type: 'entry', target_id: 200, action_type: 'restrict_distribution', issuer_role: 'super_admin',
    available_actions: [], reversal: { requires_reauthentication: true, report_context_id: 45 } }
  await page.goto(origin + '/admin/moderation-actions/901')
  await page.getByRole('button', { name: 'Reverse exact action', exact: true }).click()
  await confirm(page); await proof(page)
  await expect(page.getByRole('dialog')).toHaveCount(0)
  expect(mock.calls.filter((call) => call.path === '/auth/reauth')).toHaveLength(1)
  expect(mock.calls.find((call) => call.path.endsWith('/reverse'))?.body).toEqual({ report_id: 45, reason: 'Verified synthetic decision with sufficient explanation.' })
})

for (const mobile of [false, true]) for (const [route, kind] of [['reports', 'reports'], ['moderation-actions', 'moderation-actions'], ['account-appeals', 'appeals']] as const) test(kind + ' renders ' + (mobile ? 'Arabic dark mobile' : 'English desktop'), async ({ page }, info) => {
  const mock = await backend(page, grants, 'super_admin'); mock.state.listCount = 3
  await page.setViewportSize(mobile ? { width: 390, height: 844 } : { width: 1440, height: 1000 })
  if (mobile) await page.addInitScript(() => { localStorage.setItem('taqaddomi.language', 'ar'); localStorage.setItem('taqaddomi.theme', 'dark') })
  else await page.emulateMedia({ colorScheme: 'light' })
  await page.goto(origin + '/admin/' + route)
  await expect(page.getByRole('table')).toBeVisible()
  if (kind === 'appeals') await expect(page.locator('a[aria-label="' + reviewMessages(mobile ? 'ar' : 'en').appeals + '"]').first()).toHaveAttribute('href', '/admin/account-appeals')
  await expect(page.locator('html')).toHaveAttribute('dir', mobile ? 'rtl' : 'ltr')
  expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1)).toBe(true)
  await page.screenshot({ path: info.outputPath('list.png'), fullPage: true })
  await page.getByRole('button', { name: reviewMessages(mobile ? 'ar' : 'en').details + ' #' + (kind === 'reports' ? 45 : kind === 'appeals' ? 55 : 901), exact: true }).click()
  await expect(page.getByRole('tabpanel')).toBeVisible()
  expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1)).toBe(true)
  await page.screenshot({ path: info.outputPath('detail.png'), fullPage: true })
  expect(await page.evaluate(() => JSON.stringify({ ...localStorage, ...sessionStorage }))).not.toMatch(/EVIDENCE|STATEMENT|synthetic-password/)
})
