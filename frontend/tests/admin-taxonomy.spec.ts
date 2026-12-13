import { expect, test } from '@playwright/test'
import type { Page } from '@playwright/test'
import { category, categoryStatistics, distribution, tag, tagStatistics } from './fixtures/taxonomy-contracts'
import { taxonomyMessages } from '../src/features/admin/taxonomy/messages'

const origin = 'http://127.0.0.1:5175'
type Kind = 'categories' | 'tags'
type Item = typeof category | typeof tag
const grants = ['categories.view', 'categories.manage', 'tags.view', 'tags.manage']

async function backend(page: Page, permissions = grants) {
  const calls: { path: string; method: string; params: URLSearchParams; body: Record<string, unknown>; csrf?: string }[] = []
  const data: Record<Kind, Item[]> = { categories: [structuredClone(category)], tags: [structuredClone(tag)] }
  for (const kind of ['categories', 'tags'] as const) for (let i = 2; i <= 24; i++) {
    const base = kind === 'categories' ? category : tag
    data[kind].push({ ...base, id: base.id + i - 1, slug: kind + '-' + i, is_active: i % 2 === 1, trackers_count: 0,
      ...(kind === 'categories' ? { name_en: 'Category ' + i, name_ar: 'تصنيف ' + i, interested_users_count: 0 } : { name: 'Tag ' + i }) })
  }
  let fail: { status: number; fields?: Record<string, string[]>; code?: string } | null = null
  let hold: Promise<void> | null = null
  let release = () => {}
  await page.route('**/api/v1/admin/**', async (route) => {
    const req = route.request(), url = new URL(req.url()), path = url.pathname.replace('/api/v1/admin', ''), method = req.method()
    const body = req.postDataJSON() ?? {}
    calls.push({ path, method, body, params: url.searchParams, csrf: req.headers()['x-csrf-token'] })
    const ok = (value: unknown, status = 200) => route.fulfill({ status, json: { success: true, data: value } })
    if (path === '/auth/me') return ok({ authenticated: true, admin: { id: 1, full_name: 'Synthetic Admin', role: 'admin' } })
    if (path === '/auth/permissions') return ok({ permissions })
    if (path === '/csrf-token') return ok({ csrf_token: 'fixture-csrf' })
    const [, kind, id, action] = path.split('/') as [string, Kind, string | undefined, string | undefined]
    if (!data[kind]) return route.fulfill({ status: 404, json: { success: false } })
    if (method !== 'GET') {
      if (hold) await hold
      if (fail) { const failure = fail; fail = null; return route.fulfill({ status: failure.status, json: { success: false, message: 'PRIVATE_SERVER_DIAGNOSTIC', errors: failure.fields, code: failure.code } }) }
      if (!permissions.includes(kind + '.manage')) return route.fulfill({ status: 403, json: { success: false } })
      const item = data[kind].find((row) => row.id === Number(id))
      const normalize = (value: unknown) => String(value ?? '').trim().replace(/\s+/gu, ' ')
      if (!id) {
        const name = normalize(body.name_en ?? body.name)
        const slug = String(body.slug ?? name.toLowerCase().replace(/[^a-z0-9]+/g, '-').replace(/^-|-$/g, ''))
        if (!slug || data[kind].some((row) => row.slug === slug)) return route.fulfill({ status: 422, json: { success: false, errors: { slug: ['PRIVATE_DUPLICATE_SLUG'] } } })
        const row = { ...(kind === 'categories' ? category : tag), id: 100, slug, trackers_count: 0,
          ...(kind === 'categories' ? { name_en: normalize(body.name_en), name_ar: normalize(body.name_ar), icon: body.icon as string, interested_users_count: 0 } : { name: normalize(body.name) }) }
        data[kind].unshift(row); return ok(row, 201)
      }
      if (!item) return route.fulfill({ status: 404, json: { success: false } })
      if (method === 'PATCH') for (const [key, value] of Object.entries(body)) Object.assign(item, { [key]: key === 'icon' ? value : normalize(value) })
      if (action === 'activate' || action === 'deactivate') item.is_active = action === 'activate'
      return ok(item)
    }
    if (id === 'statistics') return ok(kind === 'categories' ? categoryStatistics(data.categories as typeof category[]) : tagStatistics(data.tags as typeof tag[]))
    if (id) {
      const item = data[kind].find((row) => row.id === Number(id))
      return item ? ok({ ...item, ...distribution(item.trackers_count) }) : route.fulfill({ status: 404, json: { success: false } })
    }
    let rows = [...data[kind]]
    const search = url.searchParams.get('search')?.toLowerCase()
    if (search) rows = rows.filter((row) => [row.slug, ...('name_en' in row ? [row.name_en, row.name_ar] : [row.name])].some((value) => value.toLowerCase().includes(search)))
    if (url.searchParams.has('is_active')) rows = rows.filter((row) => row.is_active === (url.searchParams.get('is_active') === '1'))
    const perPage = Number(url.searchParams.get('per_page') ?? 20), currentPage = Number(url.searchParams.get('page') ?? 1)
    return ok({ items: rows.slice((currentPage - 1) * perPage, currentPage * perPage), pagination: { current_page: currentPage, per_page: perPage, total: rows.length, last_page: Math.max(1, Math.ceil(rows.length / perPage)) } })
  })
  return { calls, data, fail: (status: number, fields?: Record<string, string[]>, code?: string) => { fail = { status, fields, code } },
    delay: () => { hold = new Promise<void>((resolve) => { release = resolve }) }, release: () => { release(); hold = null } }
}

async function size(page: Page, value: string) {
  await page.getByRole('combobox', { name: 'Rows per page', exact: true }).click()
  await page.getByRole('option', { name: value, exact: true }).click()
}

for (const kind of ['categories', 'tags'] as const) {
  const categoryMode = kind === 'categories'
  const first = categoryMode ? category : tag
  const title = categoryMode ? 'Categories' : 'Tags'
  const create = categoryMode ? 'Create category' : 'Create tag'
  const edit = categoryMode ? 'Edit category' : 'Edit tag'

  test(kind + ' listing uses supported search, status, sorting and pagination', async ({ page }) => {
    const mock = await backend(page)
    await page.goto(origin + '/admin/' + kind)
    await expect(page.getByRole('heading', { name: title, exact: true })).toBeVisible()
    await expect(page.getByRole('cell', { name: new RegExp(first.slug) })).toBeVisible()
    if (categoryMode) {
      await page.getByRole('row').filter({ hasText: first.slug }).getByRole('button', { name: 'Details', exact: true }).click()
      await expect(page.getByRole('dialog').getByText('code', { exact: true })).toBeVisible()
      await expect(page.getByRole('dialog').getByText('programming', { exact: true })).toBeVisible()
      await page.getByRole('button', { name: 'Close', exact: true }).click()
    }
    await expect(page.locator('select:visible')).toHaveCount(0)
    await expect(page.getByRole('button', { name: 'Add filter', exact: true })).toHaveCount(0)
    await size(page, '10')
    await page.getByRole('button', { name: 'Next', exact: true }).click()
    await expect(page.getByText('Page 2 of 3', { exact: true })).toBeVisible()
    await page.getByRole('button', { name: 'Status', exact: true }).click()
    await page.getByRole('menuitemradio', { name: 'Inactive', exact: true }).click()
    await expect(page.getByText('Page 1 of 2', { exact: true })).toBeVisible()
    await page.getByRole('button', { name: 'Sort', exact: true }).click()
    await page.getByRole('menuitemradio', { name: categoryMode ? 'Arabic name' : 'Name', exact: true }).click()
    await page.getByRole('menuitemradio', { name: 'Ascending', exact: true }).click()
    await page.keyboard.press('Escape')
    await expect.poll(() => mock.calls.some((call) => call.path === '/' + kind && call.params.get('is_active') === '0' && call.params.get('sort_by') === (categoryMode ? 'name_ar' : 'name') && call.params.get('sort_direction') === 'asc' && call.params.get('per_page') === '10')).toBe(true)
    await page.getByRole('button', { name: 'Edit filter: Status: Inactive', exact: true }).click()
    await expect(page.getByRole('menuitemradio', { name: 'Inactive', exact: true })).toHaveAttribute('aria-checked', 'true')
    await page.getByRole('menuitemradio', { name: 'Active', exact: true }).click()
    await page.getByLabel('Search', { exact: true }).fill(first.slug)
    await expect.poll(() => mock.calls.some((call) => call.params.get('search') === first.slug && call.params.get('page') === '1')).toBe(true)
    await page.getByRole('button', { name: 'Clear filters', exact: true }).click()
    await expect(page.getByLabel('Search', { exact: true })).toHaveValue('')
    expect(mock.calls.filter((call) => call.path === '/' + kind + '/statistics')).toHaveLength(1)
  })

  test(kind + ' creates, reads, edits and toggles availability with stable slugs', async ({ page }) => {
    const mock = await backend(page)
    await page.goto(origin + '/admin/' + kind)
    await page.getByRole('button', { name: create, exact: true }).click()
    if (categoryMode) {
      await page.getByLabel('English name', { exact: true }).fill('New Category')
      await page.getByLabel('Arabic name', { exact: true }).fill('تصنيف جديد')
      await page.getByRole('button', { name: 'Category icon', exact: true }).click()
      await expect(page.getByRole('menuitemradio')).toHaveCount(13)
      await page.getByRole('menuitemradio', { name: 'book-open', exact: true }).click()
    } else await page.getByLabel('Name', { exact: true }).fill('  New   Practice  ')
    await page.getByRole('button', { name: 'Create', exact: true }).click()
    await expect(page.getByRole('dialog')).toHaveCount(0)
    await expect(page.getByRole('status')).toContainText('Changes saved')
    const created = mock.calls.find((call) => call.method === 'POST' && call.path === '/' + kind)
    expect(created?.csrf).toBe('fixture-csrf')
    expect(created?.body).not.toHaveProperty('slug')
    const row = page.getByRole('row').filter({ hasText: categoryMode ? 'new-category' : 'new-practice' })
    await row.getByRole('button', { name: 'Details', exact: true }).click()
    await expect(page.getByRole('dialog')).toContainText('Active trackers')
    await expect(page.getByRole('dialog')).toContainText('The slug is permanent')
    await page.getByRole('dialog').getByRole('button', { name: 'Edit', exact: true }).click()
    await expect(page.getByRole('heading', { name: edit, exact: true })).toBeVisible()
    await expect(page.getByLabel('Slug', { exact: true })).toHaveAttribute('readonly', '')
    await page.getByLabel(categoryMode ? 'English name' : 'Name', { exact: true }).fill('Renamed Resource')
    await page.getByRole('button', { name: 'Save changes', exact: true }).click()
    await expect(page.getByRole('dialog')).toHaveCount(0)
    const patch = mock.calls.find((call) => call.method === 'PATCH')
    expect(patch?.body).not.toHaveProperty('slug')
    expect(patch?.body).not.toHaveProperty('is_active')
    for (const action of ['Deactivate', 'Activate']) {
      await row.getByRole('button', { name: action, exact: true }).click()
      await expect(page.getByRole('dialog')).toContainText('Existing tracker relationships and interests are retained')
      await page.getByLabel('Reason (optional)').fill('Synthetic lifecycle review')
      await page.getByRole('button', { name: 'Confirm action', exact: true }).click()
      await expect(page.getByRole('dialog')).toHaveCount(0)
    }
    expect(mock.data[kind][0].slug).toBe(categoryMode ? 'new-category' : 'new-practice')
    expect(mock.calls.filter((call) => call.path === '/auth/reauth')).toHaveLength(0)
    expect(mock.calls.filter((call) => call.method === 'DELETE')).toHaveLength(0)
    expect(mock.calls.filter((call) => call.path === '/' + kind + '/statistics').length).toBeGreaterThanOrEqual(5)
    expect(mock.calls.filter((call) => call.method !== 'GET').every((call) => call.csrf === 'fixture-csrf')).toBe(true)
  })

  test(kind + ' duplicate slug validation is safe and repeated names may use a distinct slug', async ({ page }) => {
    await backend(page)
    await page.goto(origin + '/admin/' + kind)
    await page.getByRole('button', { name: create, exact: true }).click()
    if (categoryMode) {
      await page.getByLabel('English name', { exact: true }).fill(category.name_en)
      await page.getByLabel('Arabic name', { exact: true }).fill(category.name_ar)
    } else await page.getByLabel('Name', { exact: true }).fill(tag.name)
    await page.getByRole('button', { name: 'Create', exact: true }).click()
    await expect(page.getByRole('alert')).toContainText('Review the indicated fields')
    await expect(page.getByText('Use a unique slug with lowercase letters, digits and single hyphens.', { exact: true })).toBeVisible()
    await expect(page.getByRole('dialog')).not.toContainText('PRIVATE_')
    await page.getByLabel('Slug', { exact: true }).fill('distinct-identity')
    await page.getByRole('button', { name: 'Create', exact: true }).click()
    await expect(page.getByRole('dialog')).toHaveCount(0)
    await expect(page.getByRole('cell', { name: /distinct-identity/ })).toBeVisible()
  })
}

test('read-only grants hide mutations and denied routes make no taxonomy requests', async ({ page }) => {
  const mock = await backend(page, ['categories.view', 'tags.view'])
  for (const kind of ['categories', 'tags']) {
    await page.goto(origin + '/admin/' + kind)
    await expect(page.getByRole('table')).toBeVisible()
    await expect(page.getByRole('button', { name: /^Create (category|tag)$/ })).toHaveCount(0)
    await expect(page.getByRole('button', { name: 'Edit', exact: true })).toHaveCount(0)
    await expect(page.getByRole('button', { name: 'Deactivate', exact: true })).toHaveCount(0)
    await page.getByRole('button', { name: 'Details', exact: true }).first().click()
    await expect(page.getByRole('dialog')).toContainText('The slug is permanent')
    await expect(page.getByRole('dialog').getByRole('button', { name: 'Edit', exact: true })).toHaveCount(0)
  }
  expect(mock.calls.filter((call) => call.method !== 'GET')).toHaveLength(0)
  await page.unrouteAll({ behavior: 'wait' })
  const denied = await backend(page, [])
  await page.goto(origin + '/admin/categories')
  await expect(page.getByText('Access denied', { exact: true })).toBeVisible()
  await page.goto(origin + '/admin/tags')
  await expect(page.getByText('Access denied', { exact: true })).toBeVisible()
  expect(denied.calls.filter((call) => /^\/(categories|tags)/.test(call.path))).toHaveLength(0)
})

test('fresh edit reads preserve unknown valid icon identifiers and immutable slugs', async ({ page }) => {
  const mock = await backend(page)
  const record = mock.data.categories[0] as typeof category
  record.icon = 'legacy-token'
  await page.goto(origin + '/admin/categories')
  const row = page.getByRole('row').filter({ hasText: category.slug })
  await expect(row).toBeVisible()
  record.name_en = 'Fresh server name'
  await row.getByRole('button', { name: 'Edit', exact: true }).click()
  await expect(page.getByLabel('English name', { exact: true })).toHaveValue('Fresh server name')
  await page.getByRole('button', { name: 'Category icon', exact: true }).click()
  await expect(page.getByRole('menuitemradio', { name: 'Current icon: legacy-token', exact: true })).toHaveAttribute('aria-checked', 'true')
  await expect(page.getByRole('menuitemradio')).toHaveCount(14)
  await page.keyboard.press('Escape')
  await page.getByLabel('English name', { exact: true }).fill('Edited display name')
  await page.getByRole('button', { name: 'Save changes', exact: true }).click()
  await expect(page.getByRole('dialog')).toHaveCount(0)
  expect(mock.calls.find((call) => call.method === 'PATCH')?.body).toEqual({ name_en: 'Edited display name', name_ar: category.name_ar })
  expect(record.icon).toBe('legacy-token')
  record.name_en = 'A newer server name'
  await row.getByRole('button', { name: 'Edit', exact: true }).click()
  await expect(page.getByLabel('English name', { exact: true })).toHaveValue('A newer server name')
  await page.getByRole('button', { name: 'Category icon', exact: true }).click()
  await page.getByRole('menuitemradio', { name: 'No icon', exact: true }).click()
  await page.getByRole('button', { name: 'Save changes', exact: true }).click()
  await expect(page.getByRole('dialog')).toHaveCount(0)
  expect(mock.calls.filter((call) => call.method === 'PATCH').at(-1)?.body.icon).toBeNull()
})

test('category submission is gated and conflicts require a fresh review', async ({ page }) => {
  const mock = await backend(page)
  await page.goto(origin + '/admin/categories')
  await page.getByRole('button', { name: 'Create category', exact: true }).click()
  await page.getByLabel('English name', { exact: true }).fill('Concurrent Category')
  await page.getByLabel('Arabic name', { exact: true }).fill('تصنيف متزامن')
  mock.delay()
  await page.getByRole('button', { name: 'Create', exact: true }).click()
  await expect.poll(() => mock.calls.filter((call) => call.method === 'POST').length).toBe(1)
  await expect(page.getByRole('button', { name: 'Create', exact: true })).toBeDisabled()
  await page.keyboard.press('Escape')
  await expect(page.getByRole('dialog')).toBeVisible()
  mock.release()
  await expect(page.getByRole('dialog')).toHaveCount(0)
  const row = page.getByRole('row').filter({ hasText: 'concurrent-category' })
  await row.getByRole('button', { name: 'Edit', exact: true }).click()
  mock.fail(409)
  await page.getByLabel('English name', { exact: true }).fill('Unconfirmed edit')
  await page.getByRole('button', { name: 'Save changes', exact: true }).click()
  await expect(page.getByRole('alert')).toContainText('Close and reopen')
  await expect(page.getByRole('alert')).not.toContainText('PRIVATE_')
  expect(mock.calls.filter((call) => call.method === 'PATCH')).toHaveLength(1)
  ;(mock.data.categories[0] as typeof category).name_en = 'Current committed name'
  await page.getByRole('button', { name: 'Cancel', exact: true }).click()
  await row.getByRole('button', { name: 'Edit', exact: true }).click()
  await expect(page.getByLabel('English name', { exact: true })).toHaveValue('Current committed name')
})

test('validation, permission, CSRF, throttling and session expiry fail safely', async ({ page }) => {
  const mock = await backend(page)
  await page.goto(origin + '/admin/tags')
  await page.getByRole('button', { name: 'Create tag', exact: true }).click()
  await page.getByLabel('Name', { exact: true }).fill('Failure fixture')
  for (const [status, expected] of [[422, 'Review the indicated fields'], [403, 'Access denied'], [419, 'security token expired'], [429, 'Too many'], [500, 'could not be completed']] as const) {
    mock.fail(status, status === 422 ? { name: ['PRIVATE_FIELD_DIAGNOSTIC'] } : undefined)
    const before = mock.calls.filter((call) => call.method !== 'GET').length
    await page.getByRole('button', { name: 'Create', exact: true }).click()
    await expect(page.getByRole('alert')).toContainText(expected, { ignoreCase: true })
    await expect(page.getByRole('dialog')).not.toContainText('PRIVATE_')
    expect(mock.calls.filter((call) => call.method !== 'GET')).toHaveLength(before + 1)
    if (status === 422) await expect(page.getByLabel('Name', { exact: true })).toHaveAttribute('aria-invalid', 'true')
  }
  mock.fail(401, undefined, 'SESSION_INVALIDATED')
  await page.getByRole('button', { name: 'Create', exact: true }).click()
  await expect(page.getByRole('heading', { name: 'Tags', exact: true })).toHaveCount(0)
  await expect(page.getByRole('cell', { name: /daily-practice/ })).toHaveCount(0)
})

test('empty results and read failures retain usable modern controls', async ({ page }) => {
  await backend(page)
  let fail = true
  await page.route('**/api/v1/admin/tags?**', (route) => fail ? route.fulfill({ status: 503, json: { success: false, message: 'PRIVATE_READ_DIAGNOSTIC' } }) : route.fallback())
  await page.goto(origin + '/admin/tags')
  await expect(page.getByRole('alert')).not.toContainText('PRIVATE_')
  fail = false
  await page.getByRole('button', { name: 'Try again', exact: true }).click()
  await expect(page.getByRole('table')).toBeVisible()
  await page.getByLabel('Search', { exact: true }).fill('no-such-taxonomy')
  await expect(page.getByText('No matching results.', { exact: true })).toBeVisible()
  await expect(page.getByText('Showing 0–0 of 0 results', { exact: true })).toBeVisible()
  await expect(page.getByRole('button', { name: 'Next', exact: true })).toBeDisabled()
  await expect(page.getByRole('combobox', { name: 'Rows per page', exact: true })).toBeVisible()
})

for (const kind of ['categories', 'tags'] as const) for (const mobile of [false, true]) {
  test(`${kind} renders ${mobile ? 'Arabic dark mobile' : 'English light desktop'}`, async ({ page }, info) => {
    await backend(page)
    const m = taxonomyMessages(mobile ? 'ar' : 'en')
    if (mobile) await page.addInitScript(() => { localStorage.setItem('taqaddomi.language', 'ar'); localStorage.setItem('taqaddomi.theme', 'dark') })
    await page.setViewportSize(mobile ? { width: 390, height: 844 } : { width: 1440, height: 960 })
    await page.goto(origin + '/admin/' + kind)
    await expect(page.getByRole('table')).toBeVisible()
    await page.evaluate(() => document.fonts.ready)
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true)
    expect(await page.getByRole('table').evaluate((table) => table.getBoundingClientRect().top < innerHeight)).toBe(true)
    expect(await page.locator('[data-slot="table-container"]').evaluate((container) => container.scrollWidth <= container.clientWidth)).toBe(true)
    await page.screenshot({ path: info.outputPath('table.png'), animations: 'disabled' })
    await page.getByRole('navigation', { name: m.pagination }).locator('..').locator('..').screenshot({ path: info.outputPath('footer.png'), animations: 'disabled' })
    await page.getByRole('button', { name: kind === 'categories' ? m.createCategory : m.createTag, exact: true }).click()
    await expect(page.getByRole('dialog')).toBeVisible()
    const bounds = await page.getByRole('dialog').boundingBox()
    expect(bounds!.x).toBeGreaterThanOrEqual(0)
    expect(bounds!.x + bounds!.width).toBeLessThanOrEqual(mobile ? 390 : 1440)
    await page.screenshot({ path: info.outputPath('create-dialog.png'), animations: 'disabled' })
    if (kind === 'categories') {
      await page.getByRole('button', { name: m.icon, exact: true }).click()
      await expect(page.getByRole('menuitemradio')).toHaveCount(13)
      const menu = await page.locator('[data-slot="popover-content"]').boundingBox()
      expect(menu!.y).toBeGreaterThanOrEqual(0)
      expect(menu!.y + menu!.height).toBeLessThanOrEqual(mobile ? 844 : 960)
      await page.screenshot({ path: info.outputPath('icon-picker.png'), animations: 'disabled' })
    }
  })
}
