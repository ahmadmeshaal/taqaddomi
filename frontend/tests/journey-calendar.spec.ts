import { expect, test, type BrowserContext } from '@playwright/test'
import fs from 'node:fs'
import path from 'node:path'

const screenshots = '../docs/frontend/user/04-screenshots/calendar'
const reference = process.env.TAQADDOMI_UI_REFERENCE
const png = Buffer.from('iVBORw0KGgoAAAANSUhEUgAAABAAAAAQCAIAAACQkWg2AAAACXBIWXMAAA7EAAAOxAGVKw4bAAAAEElEQVQokWNgGAWjYBTAAAADEAABC3uRhAAAAABJRU5ErkJggg==', 'base64')

function localDate(offset: number) {
  const today = new Intl.DateTimeFormat('en-CA', { dateStyle: 'short', timeZone: 'Asia/Amman' }).format(new Date())
  const date = new Date(today + 'T00:00:00Z')
  date.setUTCDate(date.getUTCDate() + offset)
  return date.toISOString().slice(0, 10)
}

async function captureReference(context: BrowserContext, variant: { name: string; locale: string; theme: string; width: number; height: number }, title: string) {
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
  await original.addInitScript(({ theme, title, today, yesterday }) => {
    localStorage.setItem('taqaddomi.theme', theme)
    localStorage.setItem('taqaddomi-my-trackers', JSON.stringify([{
      id: 'comparison', name: title, category: 'Reading', privacy: 'Public', status: 'active', format: 'Daily',
      startDate: yesterday, entries: [
        { id: 'a', createdAt: today + 'T12:00:00', description: 'Read a chapter.', published: true, attachments: [] },
        { id: 'b', createdAt: yesterday + 'T12:00:00', description: 'Personal notes.', published: false, attachments: [] },
      ],
    }]))
  }, { theme: variant.theme, title, today: localDate(0), yesterday: localDate(-1) })
  await original.goto('http://reference.test/pages/tracker-details/index.html?id=comparison')
  const latin = fs.readFileSync('node_modules/@fontsource-variable/plus-jakarta-sans/files/plus-jakarta-sans-latin-wght-normal.woff2').toString('base64')
  const icons = fs.readFileSync('node_modules/material-symbols/material-symbols-outlined.woff2').toString('base64')
  const arabic = fs.readFileSync('node_modules/@fontsource/tajawal/files/tajawal-arabic-700-normal.woff2').toString('base64')
  await original.addStyleTag({ content: "@font-face{font-family:'Plus Jakarta Sans';font-weight:200 800;src:url(data:font/woff2;base64," + latin
    + ")} @font-face{font-family:'Material Symbols Outlined';src:url(data:font/woff2;base64," + icons
    + ")} @font-face{font-family:'Tajawal';font-weight:100 900;src:url(data:font/woff2;base64," + arabic + ")}" })
  await original.evaluate(({ theme, locale }) => {
    document.documentElement.classList.toggle('dark', theme === 'dark')
    document.documentElement.dir = locale === 'ar' ? 'rtl' : 'ltr'
    if (locale === 'ar') document.body.style.fontFamily = 'Tajawal, sans-serif'
  }, variant)
  await original.evaluate(() => document.fonts.ready)
  const panel = original.locator('.calendar-panel')
  await panel.evaluate(element => element.scrollIntoView({ block: 'center' }))
  await original.screenshot({ path: screenshots + '/' + variant.name + '-reference-calendar.png' })
  await original.close()
}

for (const variant of [
  { name: 'desktop-light', locale: 'en', theme: 'light', width: 1440, height: 1000 },
  { name: 'mobile-ar-dark', locale: 'ar', theme: 'dark', width: 390, height: 844 },
]) {
  test('live Journey lifecycle and calendar in ' + variant.name, async ({ page, context, playwright, baseURL }) => {
    const ar = variant.locale === 'ar'
    const journey = ar ? 'رحلة القراءة' : 'Reading Journey'
    const privateTitle = ar ? 'ملاحظات خاصة' : 'Private notes'
    const publicTitle = ar ? 'الفصل الأول' : 'First chapter'
    const today = localDate(0)
    const yesterday = localDate(-1)
    const todayMonth = today.slice(0, 7)
    const lastMonth = yesterday.slice(0, 7)
    await page.setViewportSize({ width: variant.width, height: variant.height })
    const csrf = await page.request.get('/api/v1/user/auth/csrf-token')
    expect(csrf.ok()).toBeTruthy()
    const login = await page.request.post('/api/v1/user/auth/login', {
      data: { identity: 'u043-' + variant.locale + '@example.test', password: 'IsolatedFixture!123' },
      headers: { Accept: 'application/json', 'X-CSRF-TOKEN': (await csrf.json()).data.csrf_token },
    })
    expect(login.ok(), await login.text()).toBeTruthy()

    await page.goto('/app/my-trackers')
    await expect(page.locator('html')).toHaveAttribute('dir', ar ? 'rtl' : 'ltr')
    await page.getByRole('button', { name: ar ? 'إنشاء متتبع جديد' : 'Create New Tracker' }).click()
    const editor = page.getByRole('dialog')
    await editor.locator('input[name="title"]').fill(journey)
    await editor.locator('input[name="start_date"]').fill(localDate(-35))
    await editor.locator('select[name="visibility"]').selectOption('public')
    await editor.getByRole('button', { name: ar ? 'حفظ' : 'Save', exact: true }).click()
    await expect(page).toHaveURL(/\/app\/my-trackers\/\d+$/)
    await expect(page.getByRole('heading', { name: journey, level: 1 })).toBeVisible()
    const id = new URL(page.url()).pathname.split('/').at(-1)
    const api = '/api/v1/user/trackers/' + id
    const calendar = page.locator('.calendar-panel')
    const summary = page.locator('.details-stats .detail-stat').first().locator('strong')
    const history = page.locator('#entry-history')
    const dateCell = (date: string) => calendar.locator('[data-date="' + date + '"]')
    const monthButton = (previous: boolean) => calendar.getByRole('button', {
      name: previous ? (ar ? 'الشهر السابق' : 'Previous month') : (ar ? 'الشهر التالي' : 'Next month'),
    })

    await expect(summary).toHaveText('0')
    await expect(dateCell(today)).toHaveAttribute('aria-current', 'date')
    await expect(monthButton(false)).toBeDisabled()
    if (localDate(1).slice(0, 7) === todayMonth) await expect(dateCell(localDate(1))).toBeDisabled()
    await monthButton(true).click()
    const previous = calendar.locator('.calendar-day').first()
    await expect(previous).toBeVisible()
    await expect(calendar.locator('.has-entries')).toHaveCount(0)
    await monthButton(false).click()
    await dateCell(today).click()
    await expect(dateCell(today)).toHaveAttribute('aria-pressed', 'true')

    async function add(title: string, share: boolean) {
      await history.getByRole('button', { name: ar ? 'إضافة تقدم' : 'Add Entry', exact: true }).click()
      const dialog = page.getByRole('dialog')
      await expect(dialog.locator('input[name="activity_date"]')).toHaveValue(today)
      await dialog.locator('input[name="title"]').fill(title)
      await dialog.locator('textarea[name="content"]').fill(ar ? 'قرأت فصلًا.' : 'Read a chapter.')
      await dialog.locator('input[name="duration_minutes"]').fill(share ? '5' : '15')
      if (share) await dialog.locator('select[name="visibility"]').selectOption('public')
      else await dialog.getByLabel(ar ? 'اختيار الصور' : 'Choose photos').setInputFiles({ name: 'progress.png', mimeType: 'image/png', buffer: png })
      const created = page.waitForResponse(result => result.url().endsWith('/entries') && result.request().method() === 'POST')
      await dialog.getByRole('button', { name: ar ? 'حفظ التقدم' : 'Save Entry' }).click()
      const response = await created
      expect(response.status(), await response.text()).toBe(201)
      await expect(history.getByRole('heading', { name: title })).toBeVisible()
    }

    await add(privateTitle, false)
    await add(publicTitle, true)
    await expect(summary).toHaveText('2')
    await expect(dateCell(today).locator('.calendar-day-count')).toHaveText('2')
    await expect(dateCell(today).locator('.calendar-day-lock')).toBeVisible()
    const entries = page.locator('.information-grid > div')
    await expect(entries.filter({ hasText: ar ? 'أيام النشاط المسجل' : 'Recorded activity days' }).locator('dd')).toHaveText('1')

    const privateCard = history.locator('article').filter({ has: page.getByRole('heading', { name: privateTitle }) })
    const photo = privateCard.getByRole('img')
    await expect.poll(() => photo.evaluate((element: HTMLImageElement) => element.naturalWidth)).toBeGreaterThan(0)
    const mediaUrl = await photo.getAttribute('src')
    await privateCard.getByRole('button', { name: ar ? 'تعديل' : 'Edit', exact: true }).click()
    await page.getByRole('dialog').locator('input[name="activity_date"]').fill(yesterday)
    await page.getByRole('dialog').getByRole('button', { name: ar ? 'حفظ التقدم' : 'Save Entry' }).click()
    await expect(history.getByRole('heading', { name: privateTitle })).toHaveCount(0)
    await expect(dateCell(today).locator('.calendar-day-count')).toHaveText('1')
    await expect(dateCell(today).locator('.calendar-day-lock')).toHaveCount(0)
    await expect(entries.filter({ hasText: ar ? 'أيام النشاط المسجل' : 'Recorded activity days' }).locator('dd')).toHaveText('2')
    if (lastMonth !== todayMonth) await monthButton(true).click()
    await expect(dateCell(yesterday).locator('.calendar-day-count')).toHaveText('1')
    await dateCell(yesterday).click()
    await expect(history.getByRole('heading', { name: privateTitle })).toBeVisible()
    await expect(history.getByRole('heading', { name: publicTitle })).toHaveCount(0)
    await calendar.evaluate(element => element.scrollIntoView({ block: 'center' }))
    await page.screenshot({ path: screenshots + '/' + variant.name + '-calendar.png' })

    const guest = await playwright.request.newContext({ baseURL })
    const publicCalendar = await guest.get(api + '/calendar?month=' + todayMonth)
    expect(publicCalendar.status()).toBe(200)
    const publicData = (await publicCalendar.json()).data
    expect(publicData.days).toEqual([{ date: today, entry_count: 1, eligible_entry_count: 1 }])
    expect(publicData.statistics).toMatchObject({ entry_count: 1, activity_days: 1, duration_minutes: 5, latest_activity_date: today })
    expect(mediaUrl).toBeTruthy()
    expect((await guest.get(mediaUrl!)).status()).toBe(404)
    await guest.dispose()
    const preview = await context.newPage()
    await preview.goto('/trackers/' + id)
    await expect(preview.locator('.details-stats .detail-stat').first().locator('strong')).toHaveText('1')
    await expect(preview.getByRole('heading', { name: publicTitle })).toBeVisible()
    await expect(preview.getByRole('heading', { name: privateTitle })).toHaveCount(0)
    await preview.close()

    page.once('dialog', dialog => dialog.accept())
    await privateCard.getByRole('button', { name: ar ? 'إزالة' : 'Remove', exact: true }).click()
    await expect(summary).toHaveText('1')
    await expect(dateCell(yesterday).locator('.calendar-day-count')).toHaveCount(0)
    await expect(history.getByRole('heading', { name: privateTitle })).toHaveCount(0)
    page.once('dialog', dialog => dialog.accept())
    await page.getByRole('button', { name: ar ? 'إكمال' : 'Complete', exact: true }).click()
    await expect(page.getByRole('button', { name: ar ? 'إعادة فتح' : 'Reopen', exact: true })).toBeVisible()
    await expect(history.getByRole('button', { name: ar ? 'إضافة تقدم' : 'Add Entry', exact: true })).toHaveCount(0)
    await expect(summary).toHaveText('1')
    const token = (await (await page.request.get('/api/v1/user/auth/csrf-token')).json()).data.csrf_token
    expect((await page.request.post(api + '/entries', {
      data: { content: 'Completed Journeys cannot accept entries.' },
      headers: { Accept: 'application/json', 'X-CSRF-TOKEN': token },
    })).status()).toBe(409)
    await captureReference(context, variant, journey)
  })
}
