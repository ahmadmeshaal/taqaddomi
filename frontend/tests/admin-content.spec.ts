import { expect, test } from '@playwright/test'
import type { Page } from '@playwright/test'
import { action, ids, lifecycle, media, metadata, publicDetail, reactions, rule, statistics } from './fixtures/content-contracts'
import type { Kind } from './fixtures/content-contracts'
import { contentMessages } from '../src/features/admin/content/messages'

const origin = 'http://127.0.0.1:5175'
const kinds: Kind[] = ['trackers', 'entries', 'posts', 'comments']
const allGrants = [...kinds.flatMap((kind) => [kind + '.view_moderation', kind + '.moderate']), 'moderation.actions.view', 'moderation.actions.reverse_temporary', 'moderation.actions.reverse_permanent', 'reports.view', 'reports.review']
async function backend(page: Page, grants = allGrants, role = 'admin') {
  const calls: { path: string; method: string; params: URLSearchParams; body: Record<string, unknown>; key?: string; csrf?: string }[] = []
  const state = { restricted: false, inherited: false, private: false, deleted: false, reply: false, issuer: 'admin' as string | null, fail: 0,
    reportKind: 'entries' as Kind, reportId: 45, delay: null as Promise<void> | null, release: () => {} }
  let proof = false
  await page.route('**/api/v1/admin/**', async (route) => {
    const request = route.request(), url = new URL(request.url()), path = url.pathname.replace('/api/v1/admin', ''), method = request.method()
    const body = request.postDataJSON() ?? {}
    calls.push({ path, method, params: url.searchParams, body, key: request.headers()['idempotency-key'], csrf: request.headers()['x-csrf-token'] })
    const ok = (data: unknown) => route.fulfill({ json: { success: true, data } })
    const fail = (status: number) => route.fulfill({ status, json: { success: false, message: 'PRIVATE_SERVER_ERROR', errors: { reason: ['PRIVATE_ERROR'] } } })
    if (path === '/auth/me') return ok({ authenticated: true, admin: { id: 1, full_name: 'Synthetic Admin', role } })
    if (path === '/auth/permissions') return ok({ permissions: grants })
    if (path === '/csrf-token') return ok({ csrf_token: 'fixture-csrf' })
    if (path === '/auth/reauth') { proof = true; return ok({ reauthenticated: true }) }
    const [, kind, id, resource] = path.split('/') as [string, Kind, string | undefined, string | undefined]
    if (!kinds.includes(kind)) return fail(404)
    const report = method === 'GET' ? url.searchParams.get('report_id') : body.report_id
    if (report && (String(report) !== String(state.reportId) || kind !== state.reportKind || id !== String(ids[kind]))) return fail(404)
    if (method === 'POST') {
      if (resource === 'restore' && state.issuer === 'super_admin') { if (!proof) return fail(403); proof = false }
      if (state.delay) await state.delay
      if (state.fail) { const status = state.fail; state.fail = 0; return fail(status) }
      if (state.deleted && kind === 'comments') return fail(409)
      state.restricted = resource === 'restrict'
      return ok({ moderation_action_id: action.id, restricted: state.restricted || state.inherited,
        ...(['posts', 'comments'].includes(kind) ? { directly_restricted: state.restricted, distribution_eligible: !state.restricted && !state.inherited } : {}) })
    }
    if (id === 'statistics') return ok(statistics(kind))
    const pageNumber = Number(url.searchParams.get('page') ?? 1), perPage = Number(url.searchParams.get('per_page') ?? 20)
    const paged = (items: unknown[]) => ({ items, pagination: { current_page: pageNumber, per_page: perPage, total: items.length, last_page: 1 } })
    if (!id) {
      let items = Array.from({ length: 24 }, (_, i) => ({ ...metadata(kind, ids[kind] + i), content: 'ROGUE_LIST_EVIDENCE', title: 'ROGUE_LIST_TITLE' }))
      const search = url.searchParams.get('search')
      if (search) items = items.filter((item) => String(item.id) === search)
      return ok({ items: items.slice((pageNumber - 1) * perPage, pageNumber * perPage), pagination: { current_page: pageNumber, per_page: perPage, total: items.length, last_page: Math.max(1, Math.ceil(items.length / perPage)) } })
    }
    if (resource === 'moderation-history') return ok(paged([{ ...action, issuer_role: state.issuer, status: state.restricted || state.inherited ? 'active' : 'revoked', revoked_at: state.restricted || state.inherited ? null : new Date().toISOString(), reason: 'PRIVATE_HISTORY_TEXT' }]))
    if (resource === 'media') return ok(paged([{ ...media, storage_path: '/private/forbidden.jpg', external_url: 'https://secret.invalid/media', asset: { ...media.asset, original_filename: 'PRIVATE_FILENAME' } }]))
    if (resource === 'reactions') return ok({ ...reactions, reacting_users: ['PRIVATE_REACTOR'] })
    if (resource === 'lifecycle-history') return ok(paged([lifecycle]))
    if (resource === 'habit-rules') return ok(paged([rule]))
    if (resource === 'entries') return ok(paged([metadata('entries')]))
    if (resource === 'comments' || resource === 'replies') return ok(paged([metadata('comments', 401)]))
    const allowed = !state.private && !state.restricted && !state.inherited && !state.deleted
    const scoped = Boolean(report) && !state.deleted
    const level = scoped ? 'report_scoped_content' : allowed ? 'public_content' : 'metadata_only'
    const item = structuredClone(publicDetail[kind]) as Record<string, unknown>
    item.content_access = level
    item.content = scoped ? 'REPORT_EVIDENCE_' + kind : allowed ? item.content : state.deleted ? 'DELETED_POISON' : 'PRIVATE_POISON'
    if (['trackers', 'entries'].includes(kind)) {
      item.moderation_status = state.restricted || state.inherited ? 'restricted' : 'unrestricted'
      if (level === 'metadata_only') for (const key of ['start_date', 'timezone', 'category_id', 'activity_date', 'created_at', 'streak_eligible']) delete item[key]
    } else {
      item.directly_restricted = state.restricted; item.effectively_restricted = state.restricted || state.inherited; item.distribution_eligible = allowed
      if (kind === 'comments') { item.is_deleted = state.deleted; item.comment_type = state.reply ? 'reply' : 'top_level' }
    }
    item.private_source_entry = 'PRIVATE_LINKED_SOURCE'
    item.owner_email = 'PRIVATE_OWNER'
    return ok(item)
  })
  return { calls, state, delay: () => { state.delay = new Promise<void>((resolve) => { state.release = resolve }) }, release: () => { state.release(); state.delay = null } }
}

async function reviewAndConfirm(page: Page) {
  await page.getByLabel('Reason', { exact: true }).fill('Verified synthetic community guideline violation.')
  await page.getByRole('button', { name: 'Review action', exact: true }).click()
  await page.getByRole('button', { name: 'Confirm action', exact: true }).click()
}
for (const kind of kinds) {
  test(kind + ' list, detail and authorized subresources follow current contracts', async ({ page }) => {
    const mock = await backend(page)
    const m = contentMessages('en')
    await page.goto(origin + '/admin/' + kind)
    await expect(page.getByRole('heading', { name: m[kind], exact: true })).toBeVisible()
    await expect(page.getByRole('table')).toBeVisible()
    await expect(page.getByText('ROGUE_LIST_EVIDENCE', { exact: true })).toHaveCount(0)
    await expect(page.locator('select:visible')).toHaveCount(0)
    await page.getByRole('combobox', { name: 'Rows per page', exact: true }).click()
    await page.getByRole('option', { name: '10', exact: true }).click()
    await page.getByRole('button', { name: 'Next', exact: true }).click()
    await expect(page.getByText('Page 2 of 3', { exact: true })).toBeVisible()
    await page.getByRole('button', { name: 'Sort', exact: true }).click()
    await page.getByRole('menuitemradio', { name: 'ID', exact: true }).click()
    await page.getByRole('menuitemradio', { name: 'Ascending', exact: true }).click()
    await page.keyboard.press('Escape')
    await page.getByLabel('Search by ID', { exact: true }).fill('journal text')
    await expect(page.getByText('Enter a numeric ID only.', { exact: true })).toBeVisible()
    expect(mock.calls.some((call) => call.params.get('search') === 'journal text')).toBe(false)
    if (kind === 'entries') {
      await page.getByLabel('Search by ID', { exact: true }).fill('999999')
      await expect(page.getByText('No eligible results.', { exact: true })).toBeVisible()
      await expect(page.getByRole('button', { name: 'Next', exact: true })).toBeDisabled()
    }
    await page.getByLabel('Search by ID', { exact: true }).fill(String(ids[kind]))
    await expect.poll(() => mock.calls.some((call) => call.path === '/' + kind && call.params.get('search') === String(ids[kind]) && call.params.get('page') === '1' && call.params.get('sort_by') === 'id')).toBe(true)
    await page.getByRole('button', { name: 'Details #' + ids[kind], exact: true }).click()
    await expect(page.getByText(String(publicDetail[kind].content), { exact: true })).toBeVisible()
    await expect(page.getByText('PRIVATE_LINKED_SOURCE', { exact: true })).toHaveCount(0)
    const tabs = kind === 'trackers' ? ['Lifecycle history', 'Habit rule history', 'Entries', 'Moderation history'] : kind === 'entries' ? ['Media metadata', 'Moderation history']
      : kind === 'posts' ? ['Comments', 'Reaction summary', 'Media metadata', 'Moderation history'] : ['Replies', 'Moderation history']
    for (const tab of tabs) {
      await page.getByRole('tab', { name: tab, exact: true }).click()
      await expect(page.getByRole('tabpanel').getByRole('status')).toHaveCount(0)
      await expect(page.getByRole('tabpanel')).not.toContainText('PRIVATE_')
      await expect(page.getByRole('tabpanel')).not.toContainText('secret.invalid')
      await expect(page.getByRole('tabpanel')).not.toContainText('/private/forbidden')
    }
    const subpaths = kind === 'trackers' ? ['entries', 'lifecycle-history', 'habit-rules', 'moderation-history'] : kind === 'entries' ? ['media', 'moderation-history']
      : kind === 'posts' ? ['comments', 'reactions', 'media', 'moderation-history'] : ['replies', 'moderation-history']
    for (const path of subpaths) expect(mock.calls.some((call) => call.path === '/' + kind + '/' + ids[kind] + '/' + path)).toBe(true)
  })

  test(kind + ' exact restriction and restoration preserve independent lifecycle', async ({ page }) => {
    const mock = await backend(page)
    await page.goto(origin + '/admin/' + kind + '/' + ids[kind])
    await page.getByRole('button', { name: 'Restrict distribution', exact: true }).click()
    if (kind === 'trackers') mock.delay()
    await reviewAndConfirm(page)
    if (kind === 'trackers') {
      await expect(page.getByRole('button', { name: 'Confirm action', exact: true })).toBeDisabled()
      await expect.poll(() => mock.calls.filter((call) => call.method === 'POST' && call.path.endsWith('/restrict')).length).toBe(1)
      mock.release()
    }
    await expect(page.getByRole('dialog')).toHaveCount(0)
    await expect(page.getByText('PRIVATE_POISON', { exact: true })).toHaveCount(0)
    await page.getByRole('tab', { name: 'Moderation history', exact: true }).click()
    await page.getByRole('button', { name: 'Restore selected action #901', exact: true }).click()
    await reviewAndConfirm(page)
    await expect(page.getByRole('dialog')).toHaveCount(0)
    await expect(page.getByText(String(publicDetail[kind].content), { exact: true })).toBeVisible()
    const restore = mock.calls.find((call) => call.path.endsWith('/restore'))
    expect(restore?.body.moderation_action_id).toBe(901)
    expect(restore?.key).toMatch(/^[a-z0-9-]{36}$/)
    expect(restore?.csrf).toBe('fixture-csrf')
    expect(Object.keys(restore?.body ?? {}).sort()).toEqual(['moderation_action_id', 'reason'])
    expect(mock.calls.some((call) => call.path === '/auth/reauth')).toBe(false)
    expect(mock.calls.some((call) => ['PATCH', 'DELETE'].includes(call.method))).toBe(false)
  })
}

for (const kind of kinds) test(kind + ' private or minor metadata never displays unauthorized evidence', async ({ page }) => {
  const mock = await backend(page)
  mock.state.private = true
  await page.goto(origin + '/admin/' + kind + '/' + ids[kind])
  await expect(page.getByText('Private, minor or restricted content is unavailable without exact report authorization. No role bypass applies.', { exact: true })).toBeVisible()
  await expect(page.getByText('PRIVATE_POISON', { exact: true })).toHaveCount(0)
  await expect(page.getByRole('button', { name: 'Restrict distribution', exact: true })).toHaveCount(0)
  for (const label of ['Media metadata', 'Reaction summary', 'Entries', 'Replies', 'Comments', 'Lifecycle history', 'Habit rule history']) {
    await expect(page.getByRole('tab', { name: label, exact: true })).toHaveCount(0)
  }
  expect(mock.calls.filter((call) => call.path.startsWith('/' + kind + '/' + ids[kind] + '/'))).toHaveLength(0)
})

test('exact tracker report scope does not grant private child access', async ({ page }) => {
  const mock = await backend(page)
  mock.state.private = true; mock.state.reportKind = 'trackers'
  await page.goto(origin + '/admin/trackers/100?report_id=45')
  await expect(page.getByText('REPORT_EVIDENCE_trackers', { exact: true })).toBeVisible()
  await page.getByRole('tab', { name: 'Entries', exact: true }).click()
  await page.getByRole('button', { name: 'Details #200', exact: true }).click()
  await expect(page).toHaveURL(origin + '/admin/entries/200')
  await expect(page.getByText('Private, minor or restricted content is unavailable without exact report authorization. No role bypass applies.', { exact: true })).toBeVisible()
  await expect(page.getByText('PRIVATE_POISON', { exact: true })).toHaveCount(0)
  await expect(page.getByText('REPORT_EVIDENCE_trackers', { exact: true })).toHaveCount(0)
  await expect(page.getByRole('tab', { name: 'Media metadata', exact: true })).toHaveCount(0)
  expect(mock.calls.find((call) => call.path === '/trackers/100/entries')?.params.get('report_id')).toBe('45')
  expect(mock.calls.find((call) => call.path === '/entries/200')?.params.has('report_id')).toBe(false)
})

test('post report exposes only authorized post-owned metadata and never source or thread evidence', async ({ page }) => {
  const mock = await backend(page)
  mock.state.private = true; mock.state.reportKind = 'posts'
  await page.goto(origin + '/admin/posts/300?report_id=45')
  await expect(page.getByText('REPORT_EVIDENCE_posts', { exact: true })).toBeVisible()
  await expect(page.getByText('PRIVATE_LINKED_SOURCE', { exact: true })).toHaveCount(0)
  await expect(page.getByRole('tab', { name: 'Comments', exact: true })).toHaveCount(0)
  await page.getByRole('tab', { name: 'Media metadata', exact: true }).click()
  await expect(page.getByText('image/jpeg', { exact: true })).toBeVisible()
  await expect(page.getByRole('tabpanel')).not.toContainText('PRIVATE_FILENAME')
  await expect(page.locator('img, video, audio')).toHaveCount(0)
  expect(mock.calls.find((call) => call.path === '/posts/300/media')?.params.get('report_id')).toBe('45')
  expect(mock.calls.some((call) => call.path.startsWith('/entries'))).toBe(false)
  expect(await page.evaluate(() => JSON.stringify({ ...localStorage, ...sessionStorage }))).not.toContain('REPORT_EVIDENCE')
})

test('invalid, unrelated and unauthorized report contexts fail closed', async ({ page }) => {
  const mock = await backend(page)
  mock.state.private = true
  for (const search of ['?report_id=999', '?report_id=45&report_id=46', '?report_id=']) {
    await page.goto(origin + '/admin/entries/200' + search)
    await expect(page.getByRole('alert')).toBeVisible()
    await expect(page.getByText('PRIVATE_POISON', { exact: true })).toHaveCount(0)
  }
  await page.goto(origin + '/admin/entries/201?report_id=45')
  await expect(page.getByRole('alert')).toContainText('unavailable')
  await page.unrouteAll({ behavior: 'wait' })
  const denied = await backend(page, ['entries.view_moderation', 'entries.moderate'])
  await page.goto(origin + '/admin/entries/200?report_id=45')
  await expect(page.getByRole('alert')).toContainText('Access denied')
  expect(denied.calls.some((call) => call.path === '/entries/200')).toBe(false)
})

test('sensitive responses are discarded on context changes and late completion', async ({ page }) => {
  const mock = await backend(page)
  mock.state.private = true
  await page.goto(origin + '/admin/entries/200?report_id=45')
  await expect(page.getByText('REPORT_EVIDENCE_entries', { exact: true })).toBeVisible()
  let release = () => {}, arrived = false, completed = false
  const delayed = new Promise<void>((resolve) => { release = resolve })
  await page.route('**/api/v1/admin/entries/200?report_id=45', async (route) => {
    arrived = true; await delayed
    try { await route.fulfill({ json: { success: true, data: { ...publicDetail.entries, content_access: 'report_scoped_content', content: 'LATE_EVIDENCE' } } }) } finally { completed = true }
  })
  await page.getByRole('button', { name: 'Try again', exact: true }).click()
  await expect.poll(() => arrived).toBe(true)
  await expect(page.getByText('REPORT_EVIDENCE_entries', { exact: true })).toHaveCount(0)
  await page.getByRole('button', { name: 'Leave report context', exact: true }).click()
  await expect(page.getByText('Private, minor or restricted content is unavailable without exact report authorization. No role bypass applies.', { exact: true })).toBeVisible()
  release(); await expect.poll(() => completed).toBe(true)
  await expect(page.getByText('LATE_EVIDENCE', { exact: true })).toHaveCount(0)
  expect(await page.evaluate(() => JSON.stringify({ ...localStorage, ...sessionStorage }))).not.toContain('EVIDENCE')
})

test('deleted tombstones and replies cannot expose text or unsupported mutations', async ({ page }) => {
  const mock = await backend(page)
  mock.state.deleted = true; mock.state.restricted = true
  await page.goto(origin + '/admin/comments/400')
  await expect(page.getByText(/Deleted text cannot be recovered/)).toBeVisible()
  await expect(page.getByText('DELETED_POISON', { exact: true })).toHaveCount(0)
  await expect(page.getByRole('tab', { name: 'Replies', exact: true })).toHaveCount(0)
  await expect(page.getByRole('button', { name: 'Restrict distribution', exact: true })).toHaveCount(0)
  await page.getByRole('tab', { name: 'Moderation history', exact: true }).click()
  await expect(page.getByRole('tabpanel').getByRole('status')).toHaveCount(0)
  await expect(page.getByRole('button', { name: /Restore selected action/ })).toHaveCount(0)
  mock.state.deleted = false; mock.state.restricted = false; mock.state.reply = true
  await page.goto(origin + '/admin/comments/400')
  await expect(page.getByText('Public root comment.', { exact: true })).toBeVisible()
  await expect(page.getByRole('tab', { name: 'Replies', exact: true })).toHaveCount(0)
  await page.route('**/api/v1/admin/comments/400', (route) => route.fulfill({ json: { success: true, data: { ...publicDetail.comments, is_deleted: undefined, content: 'UNKNOWN_DELETION_POISON' } } }))
  await page.goto(origin + '/admin/comments/400')
  await expect(page.getByText('Private, minor or restricted content is unavailable without exact report authorization. No role bypass applies.', { exact: true })).toBeVisible()
  await expect(page.getByText('UNKNOWN_DELETION_POISON', { exact: true })).toHaveCount(0)
  await expect(page.getByRole('button', { name: 'Restrict distribution', exact: true })).toHaveCount(0)
})

test('restoration leaves inherited source restrictions effective', async ({ page }) => {
  const mock = await backend(page)
  mock.state.restricted = true; mock.state.inherited = true
  await page.goto(origin + '/admin/posts/300')
  await page.getByRole('tab', { name: 'Moderation history', exact: true }).click()
  await page.getByRole('button', { name: 'Restore selected action #901', exact: true }).click()
  await expect(page.getByRole('dialog')).toContainText('Other restrictions can remain effective')
  await reviewAndConfirm(page)
  await expect(page.getByRole('dialog')).toHaveCount(0)
  await expect(page.getByText('Public post caption.', { exact: true })).toHaveCount(0)
  await expect(page.getByRole('tab', { name: 'Comments', exact: true })).toHaveCount(0)
  await expect(page.getByText('Effective restriction', { exact: true })).toBeVisible()
})

test('higher-authority reversal needs a fresh proof for every attempt', async ({ page }) => {
  const mock = await backend(page, allGrants, 'super_admin')
  mock.state.restricted = true; mock.state.issuer = 'super_admin'
  await page.goto(origin + '/admin/entries/200')
  await page.getByRole('tab', { name: 'Moderation history', exact: true }).click()
  await page.getByRole('button', { name: 'Restore selected action #901', exact: true }).click()
  await reviewAndConfirm(page)
  expect(mock.calls.some((call) => call.path.endsWith('/restore'))).toBe(false)
  async function proof() {
    await page.getByLabel('Password', { exact: true }).fill('SyntheticPassword!42')
    await page.getByLabel('Authentication code', { exact: true }).fill('123456')
    await page.getByRole('button', { name: 'Confirm and continue', exact: true }).click()
  }
  mock.state.fail = 409
  await proof()
  await expect(page.getByRole('alert')).toContainText('target or action changed')
  await expect(page.getByLabel('Password', { exact: true })).toHaveValue('')
  await expect(page.getByRole('alert')).not.toContainText('PRIVATE_')
  await proof()
  await expect(page.getByRole('dialog')).toHaveCount(0)
  const writes = mock.calls.filter((call) => call.path.endsWith('/restore'))
  expect(writes).toHaveLength(2)
  expect(writes[0].key).toBe(writes[1].key)
  expect(mock.calls.filter((call) => call.path === '/auth/reauth')).toHaveLength(2)
})

test('ordinary or unknown issuer authority never offers higher reversal', async ({ page }) => {
  const mock = await backend(page)
  mock.state.restricted = true; mock.state.issuer = 'super_admin'
  await page.goto(origin + '/admin/trackers/100')
  await page.getByRole('tab', { name: 'Moderation history', exact: true }).click()
  await expect(page.getByRole('tabpanel').getByRole('status')).toHaveCount(0)
  await expect(page.getByRole('button', { name: /Restore selected action/ })).toHaveCount(0)
  mock.state.issuer = null
  await page.goto(origin + '/admin/trackers/100')
  await page.getByRole('tab', { name: 'Moderation history', exact: true }).click()
  await expect(page.getByRole('tabpanel').getByRole('status')).toHaveCount(0)
  await expect(page.getByRole('button', { name: /Restore selected action/ })).toHaveCount(0)
})

test('permission gates prevent unauthorized module and subresource requests', async ({ page }) => {
  const mock = await backend(page, ['trackers.view_moderation'])
  await page.goto(origin + '/admin/posts')
  await expect(page.getByText('Access denied', { exact: true })).toBeVisible()
  expect(mock.calls.some((call) => call.path.startsWith('/posts'))).toBe(false)
  await page.goto(origin + '/admin/trackers/100')
  await expect(page.getByText('Public tracker description.', { exact: true })).toBeVisible()
  for (const label of ['Entries', 'Moderation history']) await expect(page.getByRole('tab', { name: label, exact: true })).toHaveCount(0)
  await expect(page.getByRole('button', { name: 'Restrict distribution', exact: true })).toHaveCount(0)
  expect(mock.calls.some((call) => call.path.endsWith('/entries') || call.path.endsWith('/moderation-history'))).toBe(false)
})

test('supported contextual filters and statistics periods remain separate', async ({ page }) => {
  const mock = await backend(page)
  await page.clock.setFixedTime(new Date('2026-12-07T12:00:00Z'))
  await page.goto(origin + '/admin/entries')
  await page.getByRole('button', { name: 'Add filter', exact: true }).click()
  await expect(page.getByRole('menuitem', { name: 'Creation dates', exact: true })).toHaveCount(0)
  await page.getByRole('menuitem', { name: 'Tracker ID', exact: true }).click()
  await page.getByLabel('Tracker ID', { exact: true }).fill('100')
  await page.getByRole('button', { name: 'Apply', exact: true }).click()
  await expect.poll(() => mock.calls.some((call) => call.path === '/entries' && call.params.get('tracker_id') === '100')).toBe(true)
  await page.goto(origin + '/admin/posts')
  await page.getByRole('button', { name: 'Add filter', exact: true }).click()
  await page.getByRole('menuitem', { name: 'Creation dates', exact: true }).click()
  await page.locator('[data-date="2026-12-01"]').click()
  await page.locator('[data-date="2026-12-07"]').click()
  await page.getByRole('button', { name: 'Apply', exact: true }).click()
  await expect.poll(() => mock.calls.some((call) => call.path === '/posts' && call.params.get('created_from') === '2026-12-01')).toBe(true)
  expect(mock.calls.filter((call) => call.path === '/posts/statistics')).toHaveLength(1)
  await page.getByRole('button', { name: 'Statistics period', exact: true }).click()
  await page.locator('[data-date="2026-12-02"]').click()
  await page.getByRole('button', { name: 'Apply', exact: true }).click()
  await expect.poll(() => mock.calls.some((call) => call.path === '/posts/statistics' && call.params.get('created_from') === '2026-12-02' && !call.params.has('search'))).toBe(true)
})

test('failed moderation is sanitized, never replayed automatically and preserves its receipt key', async ({ page }) => {
  const mock = await backend(page)
  await page.goto(origin + '/admin/posts/300')
  await page.getByRole('button', { name: 'Restrict distribution', exact: true }).click()
  mock.state.fail = 422
  await reviewAndConfirm(page)
  await expect(page.getByRole('alert')).toContainText('Check the reason, target and report context')
  await expect(page.getByRole('alert')).not.toContainText('PRIVATE_')
  expect(mock.calls.filter((call) => call.path.endsWith('/restrict'))).toHaveLength(1)
  mock.state.fail = 429
  await page.getByRole('button', { name: 'Confirm action', exact: true }).click()
  await expect(page.getByRole('alert')).toContainText('Too many attempts')
  const writes = mock.calls.filter((call) => call.path.endsWith('/restrict'))
  expect(writes).toHaveLength(2)
  expect(writes[0].key).toBe(writes[1].key)
})

test('session expiration discards inspected content', async ({ page }) => {
  await backend(page)
  await page.goto(origin + '/admin/posts/300')
  await expect(page.getByText('Public post caption.', { exact: true })).toBeVisible()
  await page.route('**/api/v1/admin/posts/300', (route) => route.fulfill({ status: 401, json: { success: false, code: 'SESSION_EXPIRED' } }))
  await page.getByRole('button', { name: 'Try again', exact: true }).click()
  await expect(page.getByText('Public post caption.', { exact: true })).toHaveCount(0)
  await expect(page.getByRole('heading', { name: 'Posts #300', exact: true })).toHaveCount(0)
})

for (const kind of kinds) for (const mobile of [false, true]) test(kind + ' renders ' + (mobile ? 'Arabic dark mobile' : 'English desktop'), async ({ page }, info) => {
  await backend(page)
  const m = contentMessages(mobile ? 'ar' : 'en')
  if (mobile) await page.addInitScript(() => { localStorage.setItem('taqaddomi.language', 'ar'); localStorage.setItem('taqaddomi.theme', 'dark') })
  await page.setViewportSize(mobile ? { width: 390, height: 844 } : { width: 1440, height: 960 })
  await page.goto(origin + '/admin/' + kind)
  await expect(page.getByRole('table')).toBeVisible()
  await page.evaluate(() => document.fonts.ready)
  expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true)
  expect(await page.getByRole('table').evaluate((table) => table.getBoundingClientRect().top < innerHeight)).toBe(true)
  await page.screenshot({ path: info.outputPath('list.png'), animations: 'disabled' })
  await page.goto(origin + '/admin/' + kind + '/' + ids[kind])
  await expect(page.getByText(String(publicDetail[kind].content), { exact: true })).toBeVisible()
  await expect(page.getByRole('tab', { name: m.overview, exact: true })).toHaveAttribute('aria-selected', 'true')
  expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true)
  await page.screenshot({ path: info.outputPath('detail.png'), fullPage: true, animations: 'disabled' })
})
