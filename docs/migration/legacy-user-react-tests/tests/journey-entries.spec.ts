import { expect, test, type BrowserContext } from '@playwright/test'
import fs from 'node:fs'
import path from 'node:path'

const screenshots = '../docs/frontend/user/04-screenshots/entries'
const reference = process.env.TAQADDOMI_UI_REFERENCE
const tinyPng = Buffer.from('iVBORw0KGgoAAAANSUhEUgAAABAAAAAQCAIAAACQkWg2AAAACXBIWXMAAA7EAAAOxAGVKw4bAAAAEElEQVQokWNgGAWjYBTAAAADEAABC3uRhAAAAABJRU5ErkJggg==', 'base64')

async function captureReference(context: BrowserContext, variant: { name: string; locale: string; theme: string; width: number; height: number }) {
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
  await original.addInitScript(({ theme, locale }) => {
    localStorage.setItem('taqaddomi.theme', theme)
    localStorage.setItem('taqaddomi-my-trackers', JSON.stringify([{
      id: 'comparison', name: locale === 'ar' ? 'رحلة القراءة' : 'Reading Journey',
      category: 'Reading', privacy: 'Private', status: 'active', format: 'Daily', startDate: '2026-12-10',
      entries: [{ id: 'entry', title: 'One chapter', createdAt: '2026-12-12', description: locale === 'ar' ? 'انتهيت من قراءة الفصل الأول.' : 'Finished the first chapter.', visibility: 'private', attachments: [] }],
    }]))
  }, variant)
  for (const screen of ['my-trackers', 'tracker-details']) {
    await original.goto('http://reference.test/pages/' + screen + '/index.html?id=comparison')
    const fonts = fs.readFileSync('node_modules/@fontsource-variable/plus-jakarta-sans/files/plus-jakarta-sans-latin-wght-normal.woff2').toString('base64')
    const icons = fs.readFileSync('node_modules/material-symbols/material-symbols-outlined.woff2').toString('base64')
    const tajawal = fs.readFileSync('node_modules/@fontsource/tajawal/files/tajawal-arabic-700-normal.woff2').toString('base64')
    await original.addStyleTag({ content: "@font-face{font-family:'Plus Jakarta Sans';font-weight:200 800;src:url(data:font/woff2;base64," + fonts
      + ")} @font-face{font-family:'Material Symbols Outlined';src:url(data:font/woff2;base64," + icons
      + ")} @font-face{font-family:'Tajawal';font-weight:100 900;src:url(data:font/woff2;base64," + tajawal + ")}" })
    await original.evaluate(({ locale, theme, screen }) => {
      document.documentElement.classList.toggle('dark', theme === 'dark')
      document.documentElement.dir = locale === 'ar' ? 'rtl' : 'ltr'
      if (locale === 'ar') document.body.style.fontFamily = 'Tajawal, sans-serif'
      if (screen === 'my-trackers') {
        const dialog = document.querySelector<HTMLDialogElement>('#entry-dialog')
        if (dialog && !dialog.open) dialog.showModal()
        const tracker = document.querySelector('#entry-tracker-label')
        if (tracker) tracker.textContent = locale === 'ar' ? 'رحلة القراءة' : 'Reading Journey'
      }
    }, { ...variant, screen })
    await original.evaluate(() => document.fonts.ready)
    if (screen === 'tracker-details') await original.locator('#entry-history').scrollIntoViewIfNeeded()
    await original.screenshot({ path: screenshots + '/' + variant.name + '-reference-' + (screen === 'my-trackers' ? 'composer' : 'history') + '.png' })
  }
  await original.close()
}

for (const variant of [
  { name: 'desktop-light', locale: 'en', theme: 'light', width: 1440, height: 1000 },
  { name: 'mobile-ar-dark', locale: 'ar', theme: 'dark', width: 390, height: 844 },
]) {
  test('live entry and protected media in ' + variant.name, async ({ page, context, playwright, baseURL }) => {
    await page.setViewportSize({ width: variant.width, height: variant.height })
    const csrf = await page.request.get('/api/v1/user/auth/csrf-token')
    expect(csrf.ok()).toBeTruthy()
    const auth = await page.request.post('/api/v1/user/auth/login', {
      data: { identity: 'u042-' + variant.locale + '@example.test', password: 'IsolatedFixture!123' },
      headers: { Accept: 'application/json', 'X-CSRF-TOKEN': (await csrf.json()).data.csrf_token },
    })
    expect(auth.ok()).toBeTruthy()
    const ar = variant.locale === 'ar'
    const tracker = ar ? 'رحلة القراءة' : 'Reading Journey'
    await page.goto('/app/add-entry')
    await expect(page.getByRole('button', { name: tracker })).toBeVisible()
    await expect(page.locator('html')).toHaveAttribute('dir', ar ? 'rtl' : 'ltr')
    await page.getByRole('button', { name: tracker }).click()
    await expect(page.getByRole('dialog').getByRole('heading', { name: ar ? 'إضافة تقدم' : 'Add Entry', exact: true })).toBeVisible()
    await page.screenshot({ path: screenshots + '/' + variant.name + '-composer.png' })
    const title = ar ? 'الفصل الأول' : 'One chapter'
    await page.getByLabel(ar ? 'العنوان (اختياري)' : 'Title (optional)').fill(title)
    await page.getByLabel(ar ? 'الوصف' : 'Description').fill(ar ? 'انتهيت من قراءة الفصل الأول.' : 'Finished the first chapter.')
    await page.getByLabel(ar ? 'اختيار الصور' : 'Choose photos').setInputFiles({ name: 'progress.png', mimeType: 'image/png', buffer: tinyPng })
    const created = page.waitForResponse(response => response.url().endsWith('/entries') && response.request().method() === 'POST')
    await page.getByRole('button', { name: ar ? 'حفظ التقدم' : 'Save Entry' }).click()
    const result = await created
    expect(result.status(), await result.text()).toBe(201)
    await expect(page.getByRole('heading', { name: title })).toBeVisible()
    const attachment = (await result.json()).data.attachments[0]
    const stored = await page.request.get(attachment.url)
    expect(stored.status()).toBe(200)
    expect(stored.headers()['content-type']).toBe('image/webp')
    expect((await stored.body()).subarray(0, 4).toString()).toBe('RIFF')
    const guest = await playwright.request.newContext({ baseURL })
    expect((await guest.get(attachment.url)).status()).toBe(404)
    await guest.dispose()
    await expect.poll(() => page.getByRole('img', { name: ar ? 'صورة التقدم المرفقة' : 'Attached progress photo' }).evaluate((image: HTMLImageElement) => image.naturalWidth)).toBeGreaterThan(0)
    const history = page.locator('#entry-history')
    await history.scrollIntoViewIfNeeded()
    await page.screenshot({ path: screenshots + '/' + variant.name + '-history.png' })
    await history.getByRole('button', { name: ar ? 'تعديل' : 'Edit', exact: true }).click()
    const dialog = page.getByRole('dialog')
    await expect(dialog).toBeVisible()
    await dialog.getByLabel(ar ? 'الوصف' : 'Description').fill(ar ? 'تمت مراجعة الفصل الأول.' : 'Reviewed the first chapter.')
    await dialog.getByRole('button', { name: ar ? 'حفظ التقدم' : 'Save Entry' }).click()
    await expect(page.getByText(ar ? 'تمت مراجعة الفصل الأول.' : 'Reviewed the first chapter.')).toBeVisible()
    page.once('dialog', confirmation => confirmation.accept())
    await history.getByRole('button', { name: ar ? 'إزالة' : 'Remove', exact: true }).click()
    await expect(page.getByRole('heading', { name: title })).toHaveCount(0)
    expect((await page.request.get(attachment.url)).status()).toBe(404)
    await captureReference(context, variant)
  })
}
