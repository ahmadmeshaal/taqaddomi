import { expect, test, type BrowserContext, type Page } from '@playwright/test'
import fs from 'node:fs'
import path from 'node:path'

const screenshots = '../docs/frontend/user/06-screenshots'
const reference = process.env.TAQADDOMI_UI_REFERENCE
const variants = {
  en: { name: 'desktop-light', theme: 'light', locale: 'en', width: 1440, height: 1000 },
  ar: { name: 'mobile-ar-dark', theme: 'dark', locale: 'ar', width: 390, height: 844 },
}

async function captureReference(context: BrowserContext, variant: typeof variants.en, today: string) {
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
  await original.addInitScript(({ locale, theme, today }) => {
    localStorage.setItem('taqaddomi-theme', theme)
    localStorage.setItem('taqaddomi-profile', JSON.stringify({ name: locale === 'ar' ? 'سارة محمود' : 'Ahmad Saleh' }))
    localStorage.setItem('taqaddomi-my-trackers', JSON.stringify([{
      id: 'comparison', name: locale === 'ar' ? 'عادة المساء' : 'Reading Journey',
      category: 'Reading', privacy: 'Private', status: 'active', entries: [{ createdAt: today + 'T12:00:00' }],
    }]))
  }, { ...variant, today })
  await original.goto('http://reference.test/pages/dashboard/index.html')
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
  await expect(original.locator('.week-day')).toHaveCount(7)
  await expect(original.locator('.today-tracker-row')).toHaveCount(1)
  await original.screenshot({ path: screenshots + '/' + variant.name + '-reference.png', animations: 'disabled' })
  await original.close()
}

async function openDashboard(page: Page, locale: 'en' | 'ar') {
  const csrf = await page.request.get('/api/v1/user/auth/csrf-token')
  expect(csrf.ok(), await csrf.text()).toBeTruthy()
  const login = await page.request.post('/api/v1/user/auth/login', {
    data: { identity: 'u061-' + locale + '@example.test', password: 'IsolatedFixture!123' },
    headers: { Accept: 'application/json', 'X-CSRF-TOKEN': (await csrf.json()).data.csrf_token },
  })
  expect(login.ok(), await login.text()).toBeTruthy()
  const response = page.waitForResponse(result => result.url().endsWith('/api/v1/user/dashboard'))
  await page.goto('/app')
  const dashboard = await response
  expect(dashboard.ok(), await dashboard.text()).toBeTruthy()
  return (await dashboard.json()).data.activity.local_today as string
}

async function captureLive(page: Page, variant: typeof variants.en) {
  await page.evaluate(() => { window.scrollTo(0, 0); return document.fonts.ready })
  await page.screenshot({ path: screenshots + '/' + variant.name + '-dashboard.png', animations: 'disabled' })
  await page.locator('.dashboard-activity').evaluate(element => {
    element.scrollIntoView({ block: 'start' })
    window.scrollBy(0, -76)
  })
  await page.screenshot({ path: screenshots + '/' + variant.name + '-activity.png', animations: 'disabled' })
}

test('English desktop shows real tracker and calendar activity and refreshes after writes', async ({ page, context }) => {
  const variant = variants.en
  await page.setViewportSize(variant)
  const today = await openDashboard(page, 'en')
  await expect(page.getByRole('heading', { name: /Ahmad/ })).toBeVisible()
  await expect(page.locator('.week-day')).toHaveCount(7)
  await expect(page.locator('.today-tracker-row').filter({ hasText: 'Reading Journey' })).toContainText('1 entry')
  await expect(page.locator('.today-tracker-row').filter({ hasText: 'Weekly Reading' })).toContainText('0 / 3')
  const daily = page.locator('.today-tracker-row').filter({ hasText: 'Morning Reading' })
  await daily.getByRole('button', { name: 'Check in', exact: true }).click()
  await expect(daily).toContainText('1 / 1')
  await expect(daily).toContainText('Current streak 1 day')
  await expect(page.locator('#dashboard-recent')).toContainText('Private Habit check-in')

  const title = 'Dashboard Journal'
  await page.getByRole('button', { name: 'Create Journey', exact: true }).click()
  const trackerEditor = page.getByRole('dialog')
  await expect(trackerEditor.getByRole('button', { name: /^Journey/ })).toHaveAttribute('aria-pressed', 'true')
  await trackerEditor.locator('input[name="title"]').fill(title)
  await trackerEditor.getByRole('button', { name: 'Save', exact: true }).click()
  const newJourney = page.locator('.today-tracker-row').filter({ hasText: title })
  await expect(newJourney).toHaveCount(1)
  await expect(page).toHaveURL(/\/app$/)
  await newJourney.getByRole('button', { name: 'Add entry', exact: true }).click()
  const composer = page.getByRole('dialog')
  await composer.locator('textarea[name="content"]').fill('Recorded from the personal dashboard.')
  await composer.locator('input[name="duration_minutes"]').fill('15')
  await composer.getByRole('button', { name: 'Save Entry', exact: true }).click()
  await expect(newJourney).toContainText('1 entry')
  await expect(page.locator('#dashboard-recent')).toContainText('Recorded from the personal dashboard.')

  const calendar = page.locator('.dashboard-activity .calendar-panel')
  await calendar.getByRole('button', { name: 'Previous month' }).click()
  await expect(calendar.getByRole('button', { name: 'Next month' })).toBeEnabled()
  await calendar.getByRole('button', { name: 'Next month' }).click()
  const todayCell = calendar.locator('[data-date="' + today + '"]')
  await expect(todayCell).toHaveClass(/has-entries/)
  await todayCell.click()
  await expect(todayCell).toHaveAttribute('aria-pressed', 'true')
  await expect(page.locator('#dashboard-recent')).toContainText('Recorded from the personal dashboard.')

  await captureLive(page, variant)

  await newJourney.getByRole('link', { name: title }).click()
  await expect(page.getByRole('heading', { name: title, level: 1 })).toBeVisible()
  const entry = page.locator('.entry-history-item').filter({ hasText: 'Recorded from the personal dashboard.' })
  page.once('dialog', dialog => void dialog.accept())
  await entry.getByRole('button', { name: 'Remove' }).click()
  await expect(entry).toHaveCount(0)
  await page.goBack()
  await expect(page.locator('#dashboard-recent')).not.toContainText('Recorded from the personal dashboard.')
  await expect(page.locator('.today-tracker-row').filter({ hasText: title })).toContainText('0 entries')
  await captureReference(context, variant, today)
})

test('Arabic mobile starts empty and opens the shared Habit form and check-in flow', async ({ page, context }) => {
  const variant = variants.ar
  await page.setViewportSize(variant)
  const today = await openDashboard(page, 'ar')
  await expect(page.locator('html')).toHaveAttribute('dir', 'rtl')
  await expect(page.locator('html')).toHaveClass(/dark/)
  await expect(page.getByRole('heading', { name: 'لا توجد متتبعات نشطة' })).toBeVisible()
  await expect(page.locator('#dashboard-recent')).toContainText('لم تسجّل أي تقدم بعد.')
  await page.getByRole('button', { name: 'إنشاء عادة' }).click()
  const trackerEditor = page.getByRole('dialog')
  await expect(trackerEditor.getByRole('button', { name: /^عادة/ })).toHaveAttribute('aria-pressed', 'true')
  await trackerEditor.locator('input[name="title"]').fill('عادة المساء')
  await trackerEditor.getByLabel('نوع الجدول').selectOption('week')
  await trackerEditor.getByLabel('المرات في الأسبوع').fill('2')
  await trackerEditor.getByRole('button', { name: 'حفظ', exact: true }).click()
  const tracker = page.locator('.today-tracker-row').filter({ hasText: 'عادة المساء' })
  await expect(tracker).toContainText('0 / 2')
  await tracker.getByRole('button', { name: 'تسجيل محاولة', exact: true }).click()
  await expect(tracker).toContainText('1 / 2')
  await expect(page.locator('#dashboard-recent')).toContainText('محاولة عادة خاصة')
  const todayCell = page.locator('.dashboard-activity .calendar-day[data-date="' + today + '"]')
  await expect(todayCell).toHaveClass(/has-entries/)
  await expect(todayCell).toHaveAccessibleName(/المحاولات المؤهلة/)
  await captureLive(page, variant)
  await captureReference(context, variant, today)
})
