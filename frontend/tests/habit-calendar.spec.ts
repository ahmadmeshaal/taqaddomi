import { expect, test, type BrowserContext, type Page } from '@playwright/test'
import fs from 'node:fs'
import path from 'node:path'

const screenshots = '../docs/frontend/user/05-screenshots/calendar'
const reference = process.env.TAQADDOMI_UI_REFERENCE
const variants = [
  { name: 'desktop-light', locale: 'en', theme: 'light', width: 1440, height: 1000 },
  { name: 'mobile-ar-dark', locale: 'ar', theme: 'dark', width: 390, height: 844 },
]

async function captureReference(context: BrowserContext, variant: typeof variants[number], title: string) {
  if (!reference) return
  const root = path.resolve(reference)
  const original = await context.newPage()
  await original.setViewportSize({ width: variant.width, height: variant.height })
  await original.route('**/*', route => {
    const url = new URL(route.request().url())
    const file = path.resolve(root, '.' + decodeURIComponent(url.pathname))
    if (url.hostname !== 'reference.test' || !file.startsWith(root + path.sep)
      || !fs.existsSync(file) || !fs.statSync(file).isFile()) return route.abort()
    const type = file.endsWith('.css') ? 'text/css' : file.endsWith('.js') ? 'text/javascript' : file.endsWith('.html') ? 'text/html' : 'application/octet-stream'
    return route.fulfill({ body: fs.readFileSync(file), contentType: type })
  })
  await original.addInitScript(({ title, theme }) => {
    localStorage.setItem('taqaddomi.theme', theme)
    localStorage.setItem('taqaddomi-my-trackers', JSON.stringify([{
      id: 'comparison', name: title, category: 'Habits', privacy: 'Private', status: 'active',
      format: 'Daily', startDate: '2026-12-01', entries: [],
    }]))
  }, { title, theme: variant.theme })
  await original.goto('http://reference.test/pages/tracker-details/index.html?id=comparison')
  const fonts = [
    ['Plus Jakarta Sans', '200 800', 'node_modules/@fontsource-variable/plus-jakarta-sans/files/plus-jakarta-sans-latin-wght-normal.woff2'],
    ['Material Symbols Outlined', '400', 'node_modules/material-symbols/material-symbols-outlined.woff2'],
    ['Tajawal', '700', 'node_modules/@fontsource/tajawal/files/tajawal-arabic-700-normal.woff2'],
  ]
  await original.addStyleTag({ content: fonts.map(([family, weight, file]) =>
    "@font-face{font-family:'" + family + "';font-weight:" + weight + ";src:url(data:font/woff2;base64," + fs.readFileSync(file).toString('base64') + ")}").join('\n') })
  await original.evaluate(({ theme, locale }) => {
    document.documentElement.classList.toggle('dark', theme === 'dark')
    document.documentElement.dir = locale === 'ar' ? 'rtl' : 'ltr'
    if (locale === 'ar') document.body.style.fontFamily = 'Tajawal, sans-serif'
  }, variant)
  await original.evaluate(() => document.fonts.ready)
  await expect(original.locator('#tracker-title')).toHaveText(title)
  await original.locator('.calendar-panel').evaluate(element => element.scrollIntoView({ block: 'center' }))
  await original.screenshot({ path: screenshots + '/' + variant.name + '-reference-calendar.png', animations: 'disabled' })
  await original.close()
}


async function login(page: Page, locale: string) {
  const csrf = await page.request.get('/api/v1/user/auth/csrf-token')
  expect(csrf.ok(), await csrf.text()).toBeTruthy()
  const response = await page.request.post('/api/v1/user/auth/login', {
    data: { identity: 'u053-' + locale + '@example.test', password: 'IsolatedFixture!123' },
    headers: { Accept: 'application/json', 'X-CSRF-TOKEN': (await csrf.json()).data.csrf_token },
  })
  expect(response.ok(), await response.text()).toBeTruthy()
}

async function captureLive(page: Page, variant: typeof variants[number]) {
  await page.evaluate(() => document.fonts.ready)
  await page.locator('.calendar-panel').evaluate((element, mobile) => {
    element.scrollIntoView({ block: mobile ? 'start' : 'center' })
    if (mobile) window.scrollBy(0, -76)
  }, variant.locale === 'ar')
  await page.screenshot({ path: screenshots + '/' + variant.name + '-calendar.png', animations: 'disabled' })
  if (variant.locale === 'ar') {
    await page.locator('.habit-calendar-period').evaluate(element => element.scrollIntoView({ block: 'center' }))
    await page.screenshot({ path: screenshots + '/' + variant.name + '-statistics.png', animations: 'disabled' })
  }
}

test('desktop daily Habit records and refreshes activity while the public calendar stays unchanged', async ({ browser, page, context }) => {
  const variant = variants[0]
  await page.setViewportSize(variant)
  await login(page, 'en')
  await page.goto('/app/my-trackers')
  const title = 'Calendar Reading ' + Date.now()
  await page.getByRole('button', { name: 'Create New Tracker' }).click()
  const editor = page.getByRole('dialog')
  await editor.getByRole('button', { name: /^Habit/ }).click()
  await editor.locator('input[name="title"]').fill(title)
  await editor.locator('select[name="category_id"]').selectOption({ label: 'Habits' })
  await editor.locator('select[name="visibility"]').selectOption('public')
  const today = new Intl.DateTimeFormat('en-CA', { timeZone: 'Asia/Amman', year: 'numeric', month: '2-digit', day: '2-digit' }).format(new Date())
  const start = new Date(today + 'T00:00:00Z')
  start.setUTCDate(start.getUTCDate() - 2)
  if (start.toISOString().slice(0, 7) !== today.slice(0, 7)) start.setTime(new Date(today + 'T00:00:00Z').getTime())
  await editor.locator('input[name="start_date"]').fill(start.toISOString().slice(0, 10))
  const created = page.waitForResponse(response => response.url().endsWith('/trackers') && response.request().method() === 'POST')
  await editor.getByRole('button', { name: 'Save', exact: true }).click()
  const response = await created
  expect(response.status(), await response.text()).toBe(201)
  const tracker = (await response.json()).data
  const calendar = page.locator('.calendar-panel')
  const todayCell = calendar.locator('[data-date="' + tracker.local_today + '"]')
  const history = page.locator('#entry-history')
  const progress = page.locator('.habit-progress-panel')
  await expect(todayCell).toHaveAttribute('data-state', 'in_progress')

  const guest = await browser.newContext({ baseURL: 'http://127.0.0.1:5191' })
  const api = '/api/v1/user/trackers/' + tracker.id + '/calendar'
  const beforeResponse = await guest.request.get(api)
  expect(beforeResponse.ok()).toBeTruthy()
  const before = await beforeResponse.json()
  await progress.getByRole('button', { name: 'Check in', exact: true }).click()
  await expect(todayCell).toHaveAttribute('data-state', 'completed')
  await expect(progress.locator('.habit-streaks article strong')).toHaveText(['1 day', '1 day'])
  await todayCell.click()
  await expect(history.locator('.entry-history-item')).toContainText('Habit check-in')
  expect(await (await guest.request.get(api)).json()).toEqual(before)
  const publicPage = await guest.newPage()
  await publicPage.goto('/trackers/' + tracker.id)
  await expect(publicPage.locator('.calendar-day[data-date="' + tracker.local_today + '"]')).not.toHaveClass(/has-entries/)
  await expect(publicPage.locator('.habit-progress-panel, .habit-calendar-statistics')).toHaveCount(0)
  await guest.close()

  await captureLive(page, variant)
  await history.getByRole('button', { name: 'Add Entry', exact: true }).click()
  const entry = page.getByRole('dialog')
  await expect(entry.locator('input[name="activity_date"]')).toHaveValue(tracker.local_today)
  await entry.locator('textarea[name="content"]').fill('Logged another reading attempt.')
  await entry.locator('input[name="duration_minutes"]').fill('15')
  await entry.getByRole('button', { name: 'Save Entry' }).click()
  await expect(calendar.locator('.habit-calendar-statistics')).toContainText('15 min')
  await expect(todayCell.locator('.calendar-day-count')).toHaveText('2')

  if (start.toISOString().slice(0, 10) !== today) {
    await history.locator('.entry-history-item').filter({ hasText: 'Logged another reading attempt.' }).getByRole('button', { name: 'Edit', exact: true }).click()
    await entry.locator('input[name="activity_date"]').fill(start.toISOString().slice(0, 10))
    await entry.getByRole('button', { name: 'Save Entry' }).click()
    await expect(todayCell.locator('.calendar-day-count')).toHaveText('1')
    await calendar.locator('[data-date="' + start.toISOString().slice(0, 10) + '"]').click()
    await expect(history.locator('.entry-history-item')).toContainText('Backdated')
    await todayCell.click()
  }

  const quick = history.locator('.entry-history-item').filter({ hasText: 'Habit check-in' })
  page.once('dialog', confirm => void confirm.accept())
  await quick.getByRole('button', { name: 'Remove', exact: true }).click()
  await expect(quick).toHaveCount(0)
  await expect(todayCell).toHaveAttribute('data-state', start.toISOString().slice(0, 10) === today ? 'completed' : 'in_progress')
  await page.goto('/app/my-trackers')
  await expect(page.locator('.tracker-card').filter({ hasText: title }).locator('.habit-card-progress')).toContainText('Current streak')
  await page.goto('/app')
  await expect(page.locator('.today-tracker-row').filter({ hasText: title }).locator('.habit-card-progress')).toContainText('Current streak')
  const pickerLoaded = page.waitForResponse(result => result.url().includes('/trackers?') && result.url().includes('include_habit_progress'), { timeout: 8000 })
  await page.getByRole('link', { name: 'Add Entry', exact: true }).click()
  const pickerResponse = await pickerLoaded
  expect(pickerResponse.ok(), await pickerResponse.text()).toBeTruthy()
  const choice = page.locator('.tracker-picker').filter({ hasText: title })
  await expect(choice).toBeEnabled()
  await choice.click()
  const sharedComposer = page.getByRole('dialog')
  await sharedComposer.locator('textarea[name="content"]').fill('Recorded from the shared Add Entry screen.')
  const sharedSave = page.waitForResponse(result => result.url().endsWith('/entries') && result.request().method() === 'POST')
  await sharedComposer.getByRole('button', { name: 'Save Entry' }).click()
  const recorded = await sharedSave
  expect(recorded.status(), await recorded.text()).toBe(201)
  await expect(page.locator('#entry-history')).toContainText('Recorded from the shared Add Entry screen.', { timeout: 15000 })
  await captureReference(context, variant, 'Reading Habit')
})

test('Arabic mobile frequency calendar shows historical weekly and monthly rules and the paused state', async ({ page, context }) => {
  const variant = variants[1]
  await page.setViewportSize(variant)
  await login(page, 'ar')
  await page.goto('/app/my-trackers')
  await expect(page.locator('html')).toHaveAttribute('dir', 'rtl')
  await page.getByRole('link', { name: 'عادة القراءة' }).click()
  const calendar = page.locator('.calendar-panel')
  const requestedMonth = page.waitForResponse(response => response.url().includes('/calendar?month='))
  await calendar.getByRole('button', { name: 'الشهر السابق' }).click()
  const historical = await requestedMonth
  expect(historical.ok(), await historical.text()).toBeTruthy()
  const periods = (await historical.json()).data.periods as { unit: 'week' | 'month'; effective_start: string; effective_end_exclusive: string; status: string }[]
  const monthly = periods.find(period => period.unit === 'month')!
  const weekly = periods.findLast(period => period.unit === 'week')!
  expect(weekly.status).toBe('completed')
  expect(monthly.status).toBe('completed')
  const before = new Date(weekly.effective_end_exclusive + 'T00:00:00Z')
  before.setUTCDate(before.getUTCDate() - 1)
  await calendar.locator('[data-date="' + before.toISOString().slice(0, 10) + '"]').click()
  await expect(calendar.locator('.habit-calendar-period')).toContainText('الهدف الأسبوعي')
  await calendar.locator('[data-date="' + monthly.effective_start + '"]').click()
  await expect(calendar.locator('.habit-calendar-period')).toContainText('الهدف الشهري')
  await expect(calendar.locator('.habit-calendar-period')).toContainText('2 / 2')
  await expect(page.locator('#entry-history .entry-history-item')).toHaveCount(2)
  await captureLive(page, variant)

  await calendar.getByRole('button', { name: 'الشهر التالي' }).click()
  const progress = page.locator('.habit-progress-panel')
  await progress.getByRole('button', { name: 'تسجيل محاولة', exact: true }).click()
  await expect(progress).toContainText('1 / 2')
  page.once('dialog', confirm => void confirm.accept())
  await page.getByRole('button', { name: 'إكمال المتتبع' }).click()
  await expect(progress).toContainText('التسجيل والحساب متوقفان مؤقتًا.')
  await expect(progress.getByRole('button', { name: /^تسجيل محاولة/ })).toHaveCount(0)
  await expect(calendar.locator('.habit-calendar-period')).toContainText('فترة مستثناة')
  await expect(page.locator('#entry-history').getByRole('button', { name: 'إضافة تقدم' })).toHaveCount(0)
  await captureReference(context, variant, 'عادة القراءة')
})
