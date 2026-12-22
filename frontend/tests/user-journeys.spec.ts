import { test, expect, screenshot, captures, fixture, serveOriginal, originalPage, collection } from './user-mocks'
import type { Page } from '@playwright/test'

const screenshots = captures + '/journeys'

async function fixtures(page: Page, locale: string, theme: string, initial = true) {
  const category = { id: 1, name_en: 'Reading', name_ar: 'القراءة' }
  const tag = { id: 1, name: 'Books' }
  let journey = { id: 1, title: locale === 'ar' ? 'رحلة القراءة' : 'Reading journey', description: null, category,
    local_today: '2026-12-12', type: 'journey', can_share_entries: false, tags: [tag], visibility: 'private', archived: false, status: 'active', start_date: '2026-12-12', target_date: null, day: 1, owner: true }
  const { settings } = await fixture(page, locale, theme, true)
  settings.onboarding_state.completed = true
  await page.route('**/api/v1/user/**', async route => {
    const request = route.request()
    const { pathname } = new URL(request.url())
    const wrap = (data: unknown) => route.fulfill({ json: { data } })
    if (pathname.endsWith('/csrf-token')) return wrap({ csrf_token: 'test-proof' })
    if (pathname.endsWith('/categories')) return wrap([category])
    if (pathname.endsWith('/tracker-tags')) return wrap([tag])
    if (request.method() !== 'GET' && ['/trackers', '/trackers/1', '/trackers/1/archive', '/trackers/1/restore'].some(path => pathname.endsWith(path))) {
      expect(request.headers()['x-csrf-token']).toBe('test-proof')
      if (pathname.endsWith('/archive') || pathname.endsWith('/restore')) {
        journey = { ...journey, archived: pathname.endsWith('/archive') }
      } else {
        const data = request.postDataJSON()
        journey = { ...journey, title: data.title, visibility: data.visibility ?? journey.visibility }
        initial = true
      }
      return wrap(journey)
    }
    if (pathname.endsWith('/trackers/1/entries')) return route.fulfill({ json: {
      ...collection(new URL(request.url()), [], 10), entry_count: 0,
    } })
    if (pathname.endsWith('/trackers/1')) return wrap(journey)
    if (pathname.endsWith('/trackers/404')) return route.fulfill({ status: 404, json: {} })
    if (pathname.endsWith('/trackers')) return route.fulfill({ json: {
      ...collection(new URL(request.url()), initial && !journey.archived ? [journey] : []),
      counts: { all: Number(initial && !journey.archived), active: Number(initial && !journey.archived), completed: 0, archived: Number(journey.archived) },
    } })
    return route.fallback()
  })
}

test('creates, edits and archives a Journey through the API contract', async ({ page }) => {
  await fixtures(page, 'en', 'light', false)
  await page.goto('/app/my-trackers')
  await expect(page.getByText('No journeys found')).toBeVisible()
  await page.getByRole('button', { name: 'Create New Tracker' }).click()
  await page.getByLabel('Tracker title').fill('My new journey')
  await page.getByRole('dialog').locator('select[name="category_id"]').selectOption('1')
  await page.getByRole('dialog').getByRole('checkbox', { name: 'Books' }).check()
  await page.getByRole('button', { name: 'Save', exact: true }).click()
  await expect(page.getByRole('heading', { name: 'My new journey' })).toBeVisible()
  await page.getByRole('button', { name: 'Edit Tracker' }).click()
  await page.getByLabel('Tracker title').fill('Updated journey')
  await page.getByRole('button', { name: 'Save', exact: true }).click()
  await expect(page.getByRole('heading', { name: 'Updated journey' })).toBeVisible()
  page.once('dialog', dialog => dialog.accept())
  await page.getByRole('button', { name: 'Archive', exact: true }).click()
  await expect(page.getByRole('button', { name: 'Restore' })).toBeVisible()
  page.once('dialog', dialog => {
    expect(dialog.message()).toContain('Confirm this lifecycle change')
    return dialog.accept()
  })
  await page.getByRole('button', { name: 'Restore', exact: true }).click()
  await expect(page.getByRole('button', { name: 'Archive', exact: true })).toBeVisible()
  await page.goto('/app/profile')
  await expect(page.getByRole('link', { name: 'Updated journey' })).toBeVisible()
  await page.goto('/trackers/404')
  await expect(page.getByRole('alert')).toHaveText(/permission/)
})

for (const variant of [
  { name: 'desktop-light', width: 1440, height: 1000, locale: 'en', theme: 'light' },
  { name: 'mobile-ar-dark', width: 390, height: 844, locale: 'ar', theme: 'dark' },
]) {
  test('renders ' + variant.name, async ({ page, context }) => {
    await page.setViewportSize({ width: variant.width, height: variant.height })
    await fixtures(page, variant.locale, variant.theme)
    await page.goto('/app/my-trackers')
    const title = variant.locale === 'ar' ? 'رحلة القراءة' : 'Reading journey'
    await expect(page.getByRole('link', { name: title })).toBeVisible()
    await expect(page.locator('html')).toHaveAttribute('dir', variant.locale === 'ar' ? 'rtl' : 'ltr')
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth)).toBe(true)
    await screenshot(page, { path: screenshots + '/' + variant.name + '-list.png' })
    await page.getByRole('button', { name: variant.locale === 'ar' ? 'إنشاء متتبع جديد' : 'Create New Tracker' }).click()
    await expect(page.getByRole('button', { name: variant.locale === 'ar' ? 'حفظ' : 'Save', exact: true })).toBeEnabled()
    await screenshot(page, { path: screenshots + '/' + variant.name + '-editor.png' })
    await page.keyboard.press('Escape')
    await page.getByRole('link', { name: title }).click()
    await expect(page.getByRole('heading', { name: title })).toBeVisible()
    await expect(page.locator('.empty-entry-history')).toHaveText(variant.locale === 'ar' ? 'لا توجد سجلات تقدم.' : 'No entries to show.')
    await screenshot(page, { path: screenshots + '/' + variant.name + '-details.png' })
    const original = await context.newPage()
    await original.setViewportSize({ width: variant.width, height: variant.height })
    await original.addInitScript(({ theme, locale }) => {
      localStorage.setItem('taqaddomi-my-trackers', JSON.stringify([{ id: 'comparison', name: locale === 'ar' ? 'رحلة القراءة' : 'Reading journey', category: 'Reading', privacy: 'Private', status: 'active', format: 'Daily', startDate: '2026-12-12', entries: [] }]))
      localStorage.setItem('taqaddomi.theme', theme)
    }, variant)
    await serveOriginal(original)
    for (const screen of ['my-trackers', 'tracker-details']) {
      await originalPage(original, screen, variant.locale, variant.theme, '?id=comparison')
      await screenshot(original, { path: screenshots + '/' + variant.name + '-reference-' + screen + '.png' })
    }
    await original.close()
  })
}

for (const [path, endpoint, expected] of [
  ['profile', 'trackers', 'Reading journey'],
  ['my-trackers', 'trackers', 'Reading journey'],
  ['add-entry', 'trackers', 'Reading journey'],
  ['my-trackers/1', 'trackers/1/entries', 'No entries to show.'],
]) {
  test('malformed pagination recovers on ' + path, async ({ page }) => {
    await fixtures(page, 'en', 'light')
    let malformed = true
    await page.route(url => url.pathname === '/api/v1/user/' + endpoint, route => {
      if (!malformed) return route.fallback()
      const meta = path === 'profile' ? undefined : { current_page: 1, last_page: 0 }
      return route.fulfill({ json: { data: [], meta } })
    })
    await page.goto('/app/' + path)
    await expect(page.getByRole('alert')).toBeVisible()
    malformed = false
    await page.getByRole('button', { name: 'Try again' }).click()
    await expect(page.locator('main')).toContainText(expected)
    await expect(page.getByRole('alert')).toHaveCount(0)
  })
}

test('filtered history keeps the total count and shows only matching entries', async ({ page }) => {
  await fixtures(page, 'en', 'light')
  const entry = {
    id: 7, tracker_id: 1, title: 'Chapter one', content: 'Finished the introduction.',
    activity_date: '2026-12-12', activity_timezone: 'Asia/Amman',
    created_at: '2026-12-12T09:30:00Z', updated_at: '2026-12-12T09:30:00Z',
    duration_minutes: 20, visibility: 'private', editable: true, attachments: [],
  }
  await page.route('**/api/v1/user/trackers/1/entries?**', route => {
    const url = new URL(route.request().url())
    const date = url.searchParams.get('date')
    const rows = date ? [entry] : [entry, { ...entry, id: 6, title: 'Preface', activity_date: '2026-12-11' }]
    if (date) expect(date).toBe('2026-12-12')
    return route.fulfill({ json: { ...collection(url, rows, 10), entry_count: 2 } })
  })
  await page.route('**/api/v1/user/trackers/1', route => route.fulfill({ json: { data: {
    id: 1, title: 'Reading journey', type: 'journey', description: null, category: null, tags: [],
    start_date: '2026-12-11', local_today: '2026-12-12', target_date: null, day: 2,
    visibility: 'private', status: 'active', archived: false, owner: true, can_share_entries: false,
  } } }))
  await page.goto('/app/my-trackers/1')
  await expect(page.locator('.entry-history-item')).toHaveCount(2)
  await page.getByLabel('Filter by date').fill('2026-12-12')
  await expect(page.locator('.entry-history-item')).toHaveCount(1)
  await expect(page.locator('.entry-history-item')).toContainText('Chapter one')
  await expect(page.locator('.entry-count-badge')).toHaveText('2 entries')
})
