import { test, expect, screenshot, captures, fixture, serveOriginal, originalPage, collection } from './user-mocks'
import type { Locator, Page } from '@playwright/test'

const screenshots = captures + '/journeys'

function calendarData(start: string, today: string, month: string, dates: string[]) {
  const first = new Date(month + '-01T00:00:00Z')
  const counts = new Map<string, number>()
  for (const date of dates.filter(day => day.startsWith(month)).sort()) counts.set(date, (counts.get(date) ?? 0) + 1)
  return {
    month, minimum_month: start.slice(0, 7), maximum_month: today.slice(0, 7), start_date: start,
    local_today: today, timezone: 'Asia/Amman', first_weekday: first.getUTCDay(),
    days_in_month: new Date(Date.UTC(first.getUTCFullYear(), first.getUTCMonth() + 1, 0)).getUTCDate(),
    days: Array.from(counts, ([date, entry_count]) => ({ date, entry_count })),
  }
}

async function checkContrast(target: Locator) {
  const contrast = await target.evaluate(element => {
    function luminance(color: string) {
      const rgb = color.match(/[\d.]+/g)!.slice(0, 3).map(Number).map(n => n / 255)
        .map(v => v <= .04045 ? v / 12.92 : ((v + .055) / 1.055) ** 2.4)
      return rgb[0] * .2126 + rgb[1] * .7152 + rgb[2] * .0722
    }
    const bg = element.closest('.tracker-card-footer') ?? element
    const a = luminance(getComputedStyle(element).color)
    const b = luminance(getComputedStyle(bg).backgroundColor)
    return (Math.max(a, b) + .05) / (Math.min(a, b) + .05)
  })
  expect(contrast, target.toString()).toBeGreaterThanOrEqual(4.5)
}

async function captureCalendar(page: Page, name: string) {
  await page.locator('.calendar-day.is-today').waitFor()
  await page.evaluate(async () => { await document.fonts.ready })
  await page.locator('.calendar-panel').evaluate(panel => panel.scrollIntoView({ block: 'center' }))
  await screenshot(page, { path: screenshots + '/' + name + '-calendar.png' })
}

async function fixtures(page: Page, locale: string, theme: string, initial = true) {
  const category = { id: 1, name_en: 'Reading', name_ar: 'القراءة', icon: 'menu_book' }
  const tag = { id: 1, name: 'Books' }
  let journey = { id: 1, title: locale === 'ar' ? 'رحلة القراءة' : 'Reading journey', description: null, category,
    local_today: '2026-12-12', type: 'journey', can_add_entry: true, entry_count: 0, last_activity_date: null, can_share_entries: false, tags: [tag], visibility: 'private', archived: false, status: 'active', start_date: '2026-12-12', target_date: null, day: 1, owner: true }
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
    if (pathname.endsWith('/trackers/1/calendar')) return wrap(calendarData(journey.start_date, journey.local_today, '2026-12', []))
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
  { name: 'desktop-ar-dark', width: 1440, height: 1000, locale: 'ar', theme: 'dark' },
  { name: 'mobile-light', width: 390, height: 844, locale: 'en', theme: 'light' },
  { name: 'compact-ar-light', width: 320, height: 844, locale: 'ar', theme: 'light' },
  { name: 'tablet-dark', width: 768, height: 1000, locale: 'en', theme: 'dark' },
  { name: 'mobile-ar-dark', width: 390, height: 844, locale: 'ar', theme: 'dark' },
]) {
  test('renders ' + variant.name, async ({ page, context }) => {
    await page.setViewportSize({ width: variant.width, height: variant.height })
    await fixtures(page, variant.locale, variant.theme)
    await page.goto('/app/my-trackers')
    const title = variant.locale === 'ar' ? 'رحلة القراءة' : 'Reading journey'
    await expect(page.getByRole('link', { name: title })).toBeVisible()
    await expect(page.locator('html')).toHaveAttribute('dir', variant.locale === 'ar' ? 'rtl' : 'ltr')
    await page.evaluate(async () => { await document.fonts.ready })
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth)).toBe(true)
    const card = page.locator('.tracker-card')
    await expect(card.locator('.tracker-card-cover .icon')).toHaveText('menu_book')
    await expect(card).toContainText(variant.locale === 'ar' ? 'لا توجد سجلات بعد' : 'No entries yet')
    await screenshot(page, { path: screenshots + '/' + variant.name + '-list.png' })
    const add = card.getByRole('button', { name: variant.locale === 'ar' ? 'إضافة تقدم' : 'Add Entry' })
    await card.evaluate(element => element.scrollIntoView({ block: 'center' }))
    await screenshot(page, { path: screenshots + '/' + variant.name + '-card.png' })
    for (const selector of ['.tracker-card-add-entry', '.tracker-view-details', '.tracker-status-button']) {
      await checkContrast(card.locator(selector))
    }
    await add.focus()
    await page.keyboard.press('Enter')
    await expect(page.getByRole('dialog').locator('.tracker-picker')).toContainText(title)
    expect(await page.getByRole('dialog').evaluate(element => element.scrollWidth <= element.clientWidth)).toBe(true)
    await screenshot(page, { path: screenshots + '/' + variant.name + '-composer.png' })
    await page.keyboard.press('Escape')
    await expect(add).toBeFocused()
    await page.getByRole('button', { name: variant.locale === 'ar' ? 'إنشاء متتبع جديد' : 'Create New Tracker' }).click()
    await expect(page.getByRole('button', { name: variant.locale === 'ar' ? 'حفظ' : 'Save', exact: true })).toBeEnabled()
    await screenshot(page, { path: screenshots + '/' + variant.name + '-editor.png' })
    await page.keyboard.press('Escape')
    await card.getByRole('link', { name: variant.locale === 'ar' ? 'عرض التفاصيل' : 'View Details' }).click()
    await expect(page.locator('.details-hero-cover .icon')).toHaveText('menu_book')
    await expect(page.locator('.details-hero')).toBeInViewport({ ratio: 1 })
    const cover = await page.locator('.details-hero-cover .icon').boundingBox()
    const category = await page.locator('.details-category').boundingBox()
    expect(cover && category && (cover.y + cover.height <= category.y ||
      cover.x + cover.width <= category.x || category.x + category.width <= cover.x)).toBe(true)
    await expect(page.getByRole('heading', { name: title })).toBeVisible()
    await expect(page.locator('.empty-entry-history')).toHaveText(variant.locale === 'ar' ? 'لا توجد سجلات تقدم.' : 'No entries to show.')
    await screenshot(page, { path: screenshots + '/' + variant.name + '-details.png' })
    await captureCalendar(page, variant.name)
    const today = page.locator('.calendar-day.is-today')
    await expect(today).toHaveAccessibleName(variant.locale === 'ar' ? /لا سجلات.*اليوم/ : /0 entries.*today/)
    await expect(page.locator('.calendar-day:enabled')).toHaveCount(1)
    await expect(page.locator('.calendar-empty-cell')).toHaveCount(2)
    await checkContrast(today.locator('.calendar-day-number'))
    await today.focus()
    await page.keyboard.press('Enter')
    await expect(today).toBeFocused()
    await expect(today).toHaveAttribute('aria-pressed', 'true')
    await expect(page.locator('.entry-history-controls input[type=date]')).toHaveValue('2026-12-12')
    await page.locator('.calendar-selection button').click()
    await expect(today).toBeFocused()
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true)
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
      if (screen === 'tracker-details') await captureCalendar(original, variant.name + '-reference')
      if (screen === 'my-trackers') {
        const originalCard = original.locator('.tracker-card').first()
        await originalCard.evaluate(element => element.scrollIntoView({ block: 'center' }))
        await screenshot(original, { path: screenshots + '/' + variant.name + '-reference-card.png' })
        await originalCard.locator('.tracker-card-add-entry').click()
        await expect(original.locator('#entry-dialog')).toBeVisible()
        await screenshot(original, { path: screenshots + '/' + variant.name + '-reference-composer.png' })
      }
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
  await page.route('**/trackers/1/calendar*', route => route.fulfill({ json: {
    data: calendarData('2026-12-11', '2026-12-12', '2026-12', ['2026-12-11', '2026-12-12']),
  } }))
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

const reading = {
  id: 1, title: 'Reading journey', category: { id: 1, name_en: 'Books', name_ar: 'الكتب', icon: 'menu_book' },
  description: 'A chapter each morning.', tags: [], type: 'journey', owner: true, status: 'active',
  visibility: 'private', archived: false, start_date: '2026-12-01', local_today: '2026-12-12',
  target_date: null, day: 12, entry_count: 0, last_activity_date: null, can_add_entry: true, can_share_entries: false,
}

test('card composer retains a failed upload and saves exactly once to the selected Journey', async ({ page }) => {
  await fixture(page, 'en', 'light', true)
  const path = '/api/v1/user/trackers'
  let attempts = 0
  let saved = false
  const selected = { ...reading, id: 2, title: 'Weekend reading' }
  const entry = {
    id: 9, tracker_id: 2, title: 'Second chapter', content: 'Finished the chapter.', duration_minutes: null,
    visibility: 'private', activity_date: '2026-12-10', activity_timezone: 'Asia/Amman', editable: true,
    created_at: '2026-12-12T10:00:00Z', updated_at: '2026-12-12T10:00:00Z', attachments: [],
  }
  await page.route(url => url.pathname === path, route => {
    const updated = saved ? { ...selected, entry_count: 1, last_activity_date: entry.activity_date } : selected
    return route.fulfill({ json: { ...collection(new URL(route.request().url()), [reading, updated]),
      counts: { all: 2, active: 2, completed: 0, archived: 0 } } })
  })
  await page.route(url => url.pathname === path + '/2', route => route.fulfill({ json: { data: selected } }))
  await page.route(url => url.pathname === path + '/2/calendar', route => route.fulfill({ json: {
    data: calendarData(selected.start_date, selected.local_today, '2026-12', saved ? [entry.activity_date] : []),
  } }))
  await page.route(url => url.pathname === path + '/2/entries', async route => {
    const request = route.request()
    if (request.method() === 'GET') return route.fulfill({ json: {
      ...collection(new URL(request.url()), saved ? [entry] : [], 10), entry_count: Number(saved),
    } })
    expect(request.method()).toBe('POST')
    expect(request.headers()['x-csrf-token']).toBe('profile-proof')
    const body = request.postDataBuffer()!.toString('latin1')
    expect(body).toContain('filename="reading.png"')
    expect(body).toContain(entry.content)
    expect(body).toContain(entry.activity_date)
    expect(body).toContain('private')
    attempts++
    if (attempts === 1) return route.fulfill({ status: 413, json: {} })
    saved = true
    return route.fulfill({ status: 201, json: { data: entry } })
  })
  await page.goto('/app/my-trackers')
  const card = page.getByRole('article', { name: selected.title })
  const add = card.getByRole('button', { name: 'Add Entry' })
  await add.click()
  const dialog = page.getByRole('dialog')
  await expect(dialog.locator('.tracker-picker')).toContainText(selected.title)
  await expect(dialog.locator('select option')).toHaveCount(1)
  await dialog.getByLabel('Title (optional)').fill(entry.title)
  await dialog.getByLabel('Description').fill(entry.content)
  const date = dialog.getByLabel('Entry date')
  await expect(date).toHaveValue(reading.local_today)
  await date.fill('2026-12-13')
  const save = dialog.getByRole('button', { name: 'Save Entry' })
  await save.click()
  expect(await date.evaluate(input => (input as HTMLInputElement).validity.rangeOverflow)).toBe(true)
  expect(attempts).toBe(0)
  await date.fill(entry.activity_date)
  const png = Buffer.from('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jRZkAAAAASUVORK5CYII=', 'base64')
  await dialog.getByLabel('Choose photos').setInputFiles({ name: 'reading.png', mimeType: 'image/png', buffer: png })
  await save.click()
  await expect(dialog.getByRole('alert')).toContainText('upload limit')
  await expect(dialog.getByLabel('Description')).toHaveValue(entry.content)
  await expect(date).toHaveValue(entry.activity_date)
  await expect(dialog.getByText('reading.png')).toBeVisible()
  await dialog.locator('form').evaluate(form => {
    const element = form as HTMLFormElement
    element.requestSubmit()
    element.requestSubmit()
  })
  await expect(dialog).toHaveCount(0)
  await expect(add).toBeFocused()
  await expect(card).toContainText('1 entry')
  await expect(card).toContainText(entry.activity_date)
  await expect(page.getByRole('article', { name: reading.title })).toContainText('No entries yet')
  await card.getByRole('link', { name: 'View Details' }).click()
  await expect(page.locator('.details-hero-cover .icon')).toHaveText('menu_book')
  await expect(page.locator('.entry-history-item')).toContainText(entry.content)
  expect(attempts).toBe(2)
})

test('inactive and public cards expose details without write controls', async ({ page }) => {
  await fixture(page, 'en', 'light', true)
  const rows = [
    { ...reading, status: 'completed', can_add_entry: false },
    { ...reading, id: 2, title: 'Restricted', can_add_entry: false, entry_count: null },
  ]
  await page.route(url => url.pathname === '/api/v1/user/trackers', route => {
    const url = new URL(route.request().url())
    const data = url.searchParams.get('status') === 'archived'
      ? [{ ...reading, archived: true, can_add_entry: false }] : rows
    return route.fulfill({ json: { ...collection(url, data), counts: { all: 2, active: 1, completed: 1, archived: 1 } } })
  })
  await page.goto('/app/my-trackers')
  const cards = page.locator('.tracker-card')
  await expect(cards.first()).toContainText('Journey · Completed')
  await expect(cards.last()).toContainText('Activity unavailable')
  await expect(cards.getByRole('button')).toHaveCount(0)
  await page.getByRole('button', { name: /Archived/ }).click()
  await expect(cards).toContainText('Journey · Archived')
  await expect(cards.getByRole('button')).toHaveCount(0)
  await expect(cards.getByRole('link', { name: 'View Details' })).toHaveAttribute('href', '/app/my-trackers/1')
  await page.route(url => url.pathname === '/api/v1/user/profiles/example.user/trackers', route =>
    route.fulfill({ json: collection(new URL(route.request().url()), [
      { ...reading, owner: false, visibility: 'public', can_add_entry: false },
    ]) }))
  await page.goto('/users/example.user')
  await expect(cards.getByRole('link', { name: 'View Details' })).toHaveAttribute('href', '/trackers/1')
  await expect(cards).toContainText('No entries yet')
  await expect(cards.getByRole('button')).toHaveCount(0)
})

test('global picker pages through writable owned Journeys', async ({ page }) => {
  await fixture(page, 'en', 'light', true)
  await page.route(url => url.pathname === '/api/v1/user/trackers', route => {
    const url = new URL(route.request().url())
    expect(url.searchParams.get('status')).toBe('active')
    const current = Number(url.searchParams.get('page'))
    const row = current === 1 ? reading : { ...reading, id: 2, title: 'Second journey' }
    const result = collection(url, [row], 1)
    return route.fulfill({ json: { ...result, meta: { ...result.meta, current_page: current, last_page: 2, total: 2 },
      counts: { all: 2, active: 2, completed: 0, archived: 0 } } })
  })
  await page.goto('/app/add-entry')
  await expect(page.getByRole('button', { name: reading.title })).toBeVisible()
  await page.getByRole('button', { name: 'Next' }).click()
  const pick = page.getByRole('button', { name: 'Second journey' })
  await pick.click()
  await expect(page.getByRole('dialog').locator('.tracker-picker')).toContainText('Second journey')
  await page.keyboard.press('Escape')
  await expect(pick).toBeFocused()
  await page.getByRole('button', { name: 'Previous' }).click()
  await expect(page.getByRole('button', { name: reading.title })).toBeVisible()
})

test('global save opens and focuses the selected history, then detail save refreshes it', async ({ page }) => {
  await fixtures(page, 'en', 'light')
  const entries: { activity_date: string }[] = []
  await page.route('**/trackers/1/calendar*', route => route.fulfill({ json: {
    data: calendarData('2026-12-12', '2026-12-12', '2026-12', entries.map(entry => entry.activity_date)),
  } }))
  await page.route(url => url.pathname === '/api/v1/user/trackers/1/entries', route => {
    const request = route.request()
    if (request.method() === 'GET') return route.fulfill({ json: {
      ...collection(new URL(request.url()), entries, 10), entry_count: entries.length,
    } })
    expect(request.method()).toBe('POST')
    expect(request.headers()['x-csrf-token']).toBe('test-proof')
    const entry = {
      id: entries.length + 1, tracker_id: 1, title: null, content: 'Chapter ' + (entries.length + 1),
      activity_date: '2026-12-12', activity_timezone: 'Asia/Amman', duration_minutes: null,
      created_at: '2026-12-12T10:00:00Z', updated_at: '2026-12-12T10:00:00Z',
      visibility: 'private', editable: true, attachments: [],
    }
    expect(request.postDataBuffer()!.toString()).toContain(entry.content)
    entries.unshift(entry)
    return route.fulfill({ status: 201, json: { data: entry } })
  })
  await page.goto('/app/add-entry')
  await page.getByRole('button', { name: 'Reading journey' }).click()
  const history = page.locator('#entry-history')
  const add = history.getByRole('button', { name: 'Add Entry' })
  for (const number of [1, 2]) {
    if (number === 2) await add.click()
    await page.getByLabel('Description').fill('Chapter ' + number)
    await page.getByRole('button', { name: 'Save Entry' }).click()
    await expect(page).toHaveURL('/app/my-trackers/1#entry-history')
    await expect(history.locator('.entry-history-item')).toHaveCount(number)
    await expect(history.locator('.entry-history-item').first()).toContainText('Chapter ' + number)
    await expect(number === 1 ? history : add).toBeFocused()
    await expect(page.locator('.calendar-day-count')).toHaveText(String(number))
    expect(entries).toHaveLength(number)
  }
})

for (const locale of ['en', 'ar']) {
  test('calendar keyboard, history paging and cross-month edits ' + locale, async ({ page }) => {
    const ar = locale === 'ar'
    await fixtures(page, locale, ar ? 'dark' : 'light')
    await page.setViewportSize({ width: ar ? 390 : 1440, height: ar ? 844 : 1000 })
    const path = '/api/v1/user/trackers/1'
    const start = '2024-02-28'
    const today = '2024-03-02'
    const leap = '2024-02-29'
    const entries = Array.from({ length: 12 }, (_, i) => ({
      id: i + 1, tracker_id: 1, title: 'Chapter ' + (i + 1), content: 'Read a chapter.',
      activity_date: i < 10 ? today : leap, activity_timezone: 'Asia/Amman',
      duration_minutes: null, visibility: 'private', editable: true, attachments: [],
      created_at: '2024-03-02T09:00:00Z', updated_at: '2024-03-02T09:00:00Z',
    }))
    const refreshed = new Set<string>()
    let moved = false
    await page.route(url => url.pathname === path, route => route.fulfill({ json: { data: {
      ...reading, start_date: start, local_today: today, day: 4,
    } } }))
    await page.route(url => url.pathname === path + '/calendar', route => {
      const month = new URL(route.request().url()).searchParams.get('month')!
      expect(['2024-02', '2024-03']).toContain(month)
      if (moved) refreshed.add(month)
      return route.fulfill({ json: { data: calendarData(start, today, month, entries.map(e => e.activity_date)) } })
    })
    await page.route(url => url.pathname === path + '/entries', route => {
      const url = new URL(route.request().url())
      const date = url.searchParams.get('date')
      const current = Number(url.searchParams.get('page'))
      if (date) expect(current).toBe(1)
      const rows = entries.filter(entry => !date || entry.activity_date === date)
      const result = collection(url, rows.slice((current - 1) * 10, current * 10), 10)
      Object.assign(result.meta, { current_page: current, last_page: Math.max(1, Math.ceil(rows.length / 10)), total: rows.length })
      return route.fulfill({ json: { ...result, entry_count: entries.length } })
    })
    await page.route(url => url.pathname === path + '/entries/11', route => {
      expect(route.request().headers()['x-csrf-token']).toBe('test-proof')
      expect(route.request().postDataBuffer()!.toString()).toContain('2024-03-01')
      entries[10].activity_date = '2024-03-01'
      moved = true
      return route.fulfill({ json: { data: entries[10] } })
    })
    await page.goto('/app/my-trackers/1')
    const day = (date: string) => page.locator('[data-date="' + date + '"]')
    const selected = page.locator('.entry-history-controls input[type=date]')
    await page.locator('#entry-history .journey-pager button').last().click()
    await expect(page.locator('.entry-history-item')).toHaveCount(2)
    await checkContrast(day(today).locator('.calendar-day-number'))
    await checkContrast(day(today).locator('.calendar-day-count'))
    await day(today).focus()
    await page.keyboard.press(ar ? 'ArrowRight' : 'ArrowLeft')
    await expect(day('2024-03-01')).toBeFocused()
    await page.keyboard.press(ar ? 'ArrowRight' : 'ArrowLeft')
    await expect(day(leap)).toBeFocused()
    await expect(day(leap)).toHaveAccessibleName(ar ? /سجلان/ : /2 entries/)
    await expect(day('2024-02-27')).toBeDisabled()
    await page.keyboard.press('Enter')
    await expect(selected).toHaveValue(leap)
    await expect(page.locator('#entry-history .journey-pager')).toHaveCount(0)
    await expect(page.locator('.entry-history-item')).toHaveCount(2)
    await page.locator('.entry-actions button').first().click()
    await page.locator('dialog input[type=date]').fill('2024-03-01')
    await page.locator('dialog .save-button').click()
    await expect(page.getByRole('dialog')).toHaveCount(0)
    await expect(selected).toHaveValue('2024-03-01')
    await expect(day('2024-03-01')).toHaveAttribute('aria-pressed', 'true')
    await expect(page.locator('.entry-history-item')).toHaveCount(1)
    await expect.poll(() => refreshed.size).toBe(2)
    await expect(page.locator('#entry-history')).toBeFocused()
    await expect(page.locator('.calendar-selection')).toContainText(ar ? 'بعد النقل من' : 'After moving from')
    await page.locator('.calendar-nav-button').first().click()
    await expect(day(leap)).toBeFocused()
    await expect(day(leap)).toHaveAccessibleName(ar ? /سجل واحد/ : /1 entry/)
    await expect(selected).toHaveValue('')
    await page.locator('.calendar-nav-button').last().click()
    await expect(day('2024-03-01')).toBeFocused()
    await page.keyboard.press('PageUp')
    await expect(day(start)).toBeFocused()
    await page.locator('.calendar-today').click()
    await expect(day(today)).toBeFocused()
    await expect(selected).toHaveValue(today)
    await expect(page.locator('.entry-history-item')).toHaveCount(10)
  })
}

test('calendar retry recovers, then denied reads clear activity', async ({ page }) => {
  await fixtures(page, 'en', 'light')
  let attempt = 0
  await page.route('**/trackers/1/calendar*', route => {
    attempt++
    if (attempt === 2) return route.fulfill({ json: { data: calendarData('2026-11-29', '2026-12-12', '2026-12', ['2026-12-09']) } })
    return route.fulfill({ status: attempt === 1 ? 503 : 404, json: {} })
  })
  await page.goto('/app/my-trackers/1')
  await page.getByRole('button', { name: 'Retry' }).click()
  await expect(page.locator('.calendar-day.has-entries')).toHaveCount(1)
  await page.getByRole('button', { name: 'Previous month' }).click()
  await expect(page.getByRole('alert')).toContainText('unavailable')
  await expect(page.locator('.calendar-day')).toHaveCount(0)
})

test('public calendar and day filter both request the public projection', async ({ page }) => {
  await fixtures(page, 'en', 'light')
  const path = '/api/v1/user/trackers/1'
  await page.route(url => url.pathname === path, route => route.fulfill({ json: { data: {
    ...reading, visibility: 'public',
  } } }))
  await page.route(url => url.pathname === path + '/calendar', route => {
    expect(new URL(route.request().url()).searchParams.get('audience')).toBe('public')
    return route.fulfill({ json: { data: calendarData(reading.start_date, reading.local_today, '2026-12', []) } })
  })
  const dates: (string | null)[] = []
  await page.route(url => url.pathname === path + '/entries', route => {
    const url = new URL(route.request().url())
    expect(url.searchParams.get('audience')).toBe('public')
    dates.push(url.searchParams.get('date'))
    return route.fulfill({ json: { ...collection(url, [], 10), entry_count: 0 } })
  })
  await page.goto('/trackers/1')
  await expect(page.locator('.empty-entry-history')).toBeVisible()
  await page.locator('.calendar-day.is-today').click()
  await expect.poll(() => dates).toEqual([null, reading.local_today])
  await expect(page.locator('#entry-history .btn-tactile-green')).toHaveCount(0)
  await expect(page.locator('.tracker-information button')).toHaveCount(0)
})
