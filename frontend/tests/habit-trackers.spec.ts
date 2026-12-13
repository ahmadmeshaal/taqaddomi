import { expect, test, type BrowserContext } from '@playwright/test'
import fs from 'node:fs'
import path from 'node:path'

const screenshots = process.env.TAQADDOMI_SCREENSHOT_DIR ?? '../docs/frontend/user/05-screenshots/habits'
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
      id: 'comparison', name: title, category: 'Habits', privacy: 'Public', status: 'active',
      format: 'Flexible', startDate: '2026-12-01', entries: [],
    }]))
  }, { title, theme: variant.theme })
  await original.goto('http://reference.test/pages/my-trackers/index.html')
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
  await expect(original.locator('.tracker-grid')).toBeVisible()
  await original.screenshot({ path: screenshots + '/' + variant.name + '-reference-card.png' })
  await original.evaluate(() => {
    const dialog = document.querySelector<HTMLDialogElement>('#tracker-dialog')
    if (dialog && !dialog.open) dialog.showModal()
    dialog?.querySelector<HTMLButtonElement>('[data-format="Flexible"]')?.click()
  })
  await original.locator('[data-format="Flexible"]').scrollIntoViewIfNeeded()
  await original.screenshot({ path: screenshots + '/' + variant.name + '-reference-form.png' })
  await original.close()
}

for (const variant of variants) {
  test('live Habit creation and scheduling in ' + variant.name, async ({ page, context }) => {
    await page.setViewportSize({ width: variant.width, height: variant.height })
    const csrf = await page.request.get('/api/v1/user/auth/csrf-token')
    expect(csrf.ok()).toBeTruthy()
    const login = await page.request.post('/api/v1/user/auth/login', {
      data: { identity: 'u051-' + variant.locale + '@example.test', password: 'IsolatedFixture!123' },
      headers: { Accept: 'application/json', 'X-CSRF-TOKEN': (await csrf.json()).data.csrf_token },
    })
    expect(login.ok(), await login.text()).toBeTruthy()
    const username = (await login.json()).data.username
    const ar = variant.locale === 'ar'
    const title = ar ? 'عادة القراءة' : 'Reading Habit'
    await page.goto('/app/my-trackers')
    await expect(page.locator('html')).toHaveAttribute('dir', ar ? 'rtl' : 'ltr')
    await page.getByRole('button', { name: ar ? 'إنشاء متتبع جديد' : 'Create New Tracker' }).click()
    const form = page.getByRole('dialog')
    await form.getByRole('button', { name: ar ? /^عادة/ : /^Habit/ }).click()
    await form.locator('input[name="title"]').fill(title)
    await form.locator('textarea[name="description"]').fill(ar ? 'أقرأ لمدة عشرين دقيقة.' : 'Read for twenty minutes.')
    await form.locator('select[name="category_id"]').selectOption({ label: ar ? 'عادات' : 'Habits' })
    await form.locator('select[name="visibility"]').selectOption('public')
    await form.getByLabel(ar ? 'نوع الجدول' : 'Schedule type').selectOption('week')
    await form.getByLabel(ar ? 'المرات في الأسبوع' : 'Times per week').fill('3')
    await form.evaluate(element => { element.scrollTop = 0 })
    await page.screenshot({ path: screenshots + '/' + variant.name + '-form.png' })
    const created = page.waitForResponse(response => response.url().endsWith('/trackers') && response.request().method() === 'POST')
    await form.getByRole('button', { name: ar ? 'حفظ' : 'Save', exact: true }).click()
    const result = await created
    expect(result.status(), await result.text()).toBe(201)
    await expect(page).toHaveURL(/\/app\/my-trackers\/\d+$/)
    const id = (await result.json()).data.id
    await expect(page.getByRole('heading', { name: title, level: 1 })).toBeVisible()
    await expect(page.locator('.details-stats').getByText(ar ? /أسبوعيًا/ : '3 times per week')).toBeVisible()
    await expect(page.getByRole('heading', { name: ar ? 'تقدّم العادة' : 'Habit progress' })).toBeVisible()
    await expect(page.getByRole('heading', { name: ar ? 'سجل التقدم' : 'Entry history' })).toBeVisible()

    await page.getByRole('button', { name: ar ? 'تعديل المتتبع' : 'Edit Tracker' }).click()
    await expect(form.getByLabel(ar ? 'نوع الجدول' : 'Schedule type')).toHaveValue('week')
    await form.getByLabel(ar ? 'نوع الجدول' : 'Schedule type').selectOption('month')
    await form.getByLabel(ar ? 'المرات في الشهر' : 'Times per month').fill('6')
    await form.getByRole('button', { name: ar ? 'حفظ' : 'Save', exact: true }).click()
    await expect(page.locator('.information-grid').getByText(ar ? /شهريًا/ : /6 times per month/)).toBeVisible()
    await expect(page.locator('.details-stats').getByText(ar ? /أسبوعيًا/ : '3 times per week')).toBeVisible()
    const profile = await page.request.get('/api/v1/user/profiles/' + username + '/trackers?type=habit')
    const card = (await profile.json()).data.find((item: { id: number }) => item.id === id)
    expect(card.schedule).toMatchObject({ rule_type: 'frequency', frequency_period: 'week', target_count: 3 })
    expect(card).not.toHaveProperty('pending_schedule')
    expect(card.entry_count).toBeNull()

    await page.goto('/app/my-trackers')
    await page.getByText(ar ? 'البحث والتصفية والترتيب' : 'Search, filter and sort').click()
    await page.getByRole('combobox', { name: ar ? 'نوع المتتبع' : 'Tracker type', exact: true }).selectOption('habit')
    const cardLink = page.locator('.tracker-card a[href="/app/my-trackers/' + id + '"]')
    await expect(cardLink).toHaveText(title)
    await expect(cardLink.locator('xpath=ancestor::article').getByText(ar ? /أسبوعيًا/ : '3 times per week')).toBeVisible()
    await page.getByText(ar ? 'البحث والتصفية والترتيب' : 'Search, filter and sort').click()
    await page.screenshot({ path: screenshots + '/' + variant.name + '-card.png' })
    await captureReference(context, variant, title)
  })
}
