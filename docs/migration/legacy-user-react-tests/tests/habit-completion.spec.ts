import { expect, test, type BrowserContext } from '@playwright/test'
import fs from 'node:fs'
import path from 'node:path'

const screenshots = '../docs/frontend/user/05-screenshots/completion'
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
  await original.locator('.details-stats').evaluate(element => element.scrollIntoView({ block: 'center' }))
  await original.screenshot({ path: screenshots + '/' + variant.name + '-reference-progress.png', animations: 'disabled' })
  await original.close()
}

for (const variant of variants) {
  test('live Habit check-in, streak and history in ' + variant.name, async ({ page, context }) => {
    await page.setViewportSize({ width: variant.width, height: variant.height })
    const csrf = await page.request.get('/api/v1/user/auth/csrf-token')
    expect(csrf.ok(), await csrf.text()).toBeTruthy()
    const login = await page.request.post('/api/v1/user/auth/login', {
      data: { identity: 'u052-' + variant.locale + '@example.test', password: 'IsolatedFixture!123' },
      headers: { Accept: 'application/json', 'X-CSRF-TOKEN': (await csrf.json()).data.csrf_token },
    })
    expect(login.ok(), await login.text()).toBeTruthy()
    const ar = variant.locale === 'ar'
    const title = ar ? 'عادة القراءة' : 'Reading Habit'
    await page.goto('/app/my-trackers')
    await expect(page.locator('html')).toHaveAttribute('dir', ar ? 'rtl' : 'ltr')
    const card = page.locator('.tracker-card').filter({ has: page.getByRole('link', { name: title }) })
    await expect(card.getByRole('button', { name: ar ? 'تسجيل محاولة' : 'Check in', exact: true })).toBeVisible()
    await card.getByRole('link', { name: title }).click()
    const progress = page.locator('.habit-progress-panel')
    await expect(progress).toContainText('0 / 1')
    const checkIn = page.waitForResponse(response => response.url().endsWith('/check-in') && response.request().method() === 'POST')
    await progress.getByRole('button', { name: ar ? 'تسجيل محاولة' : 'Check in', exact: true }).click()
    const saved = await checkIn
    expect(saved.status(), await saved.text()).toBe(201)
    await expect(progress).toContainText('1 / 1')
    await expect(progress).toContainText(ar ? 'مكتمل' : 'Completed')
    await expect(progress.locator('.habit-streaks article strong')).toHaveText([ar ? 'يوم' : '1 day', ar ? 'يوم' : '1 day'])
    await expect(progress.getByRole('status')).toContainText(ar ? 'تم تسجيل محاولة خاصة.' : 'Private check-in saved.')
    await page.evaluate(() => document.fonts.ready)
    await progress.evaluate(element => element.scrollIntoView({ block: 'center' }))
    await page.screenshot({ path: screenshots + '/' + variant.name + '-progress.png', animations: 'disabled' })

    const record = page.locator('.entry-history-item')
    await expect(record).toContainText(ar ? 'محاولة عادة' : 'Habit check-in')
    await expect(record).toContainText(ar ? 'خاص' : 'Private')
    await record.getByRole('button', { name: ar ? 'تعديل' : 'Edit', exact: true }).click()
    const dialog = page.getByRole('dialog')
    const edited = ar ? 'قرأت عشرين دقيقة' : 'Read twenty minutes'
    await dialog.locator('input[name="title"]').fill(edited)
    await dialog.getByRole('button', { name: ar ? 'حفظ التقدم' : 'Save Entry' }).click()
    await expect(record).toContainText(edited)
    await expect(progress).toContainText('1 / 1')
    page.once('dialog', confirm => void confirm.accept())
    await record.getByRole('button', { name: ar ? 'إزالة' : 'Remove', exact: true }).click()
    await expect(record).toHaveCount(0)
    await expect(progress).toContainText('0 / 1')
    await expect(progress.locator('.habit-streaks article strong')).toHaveText([ar ? '0 يوم' : '0 days', ar ? '0 يوم' : '0 days'])
    await captureReference(context, variant, title)
  })
}
