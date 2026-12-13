import { expect, test } from '@playwright/test'
import type { Page } from '@playwright/test'
import fs from 'node:fs'
import path from 'node:path'

const reference = process.env.TAQADDOMI_UI_REFERENCE
const screenshots = '../docs/frontend/user/04-screenshots/journeys'
const identity = { id: 1, full_name: 'Example User', username: 'example.user', email_verified: true, avatar_url: null, cover_url: null }

async function fixtures(page: Page, locale: string, theme: string, initial = true) {
  const category = { id: 1, name_en: 'Reading', name_ar: 'القراءة' }
  const tag = { id: 1, name: 'Books' }
  let journey = { id: 1, title: locale === 'ar' ? 'رحلة القراءة' : 'Reading journey', description: null, category,
    tags: [tag], visibility: 'private', archived: false, status: 'active', start_date: '2026-12-12', target_date: null, day: 1, owner: true }
  await page.addInitScript(({ locale, theme }) => {
    localStorage.setItem('taqaddomi.language', locale)
    localStorage.setItem('taqaddomi.theme', theme)
  }, { locale, theme })
  await page.route('**/api/v1/user/**', async route => {
    const request = route.request()
    const { pathname } = new URL(request.url())
    const wrap = (data: unknown) => route.fulfill({ json: { data } })
    if (pathname.endsWith('/auth/me') || pathname.endsWith('/me/profile')) return wrap(identity)
    if (pathname.endsWith('/me/settings')) return wrap({ locale, theme, onboarding_state: { completed: true, skipped: false } })
    if (pathname.endsWith('/csrf-token')) return wrap({ csrf_token: 'test-proof' })
    if (pathname.endsWith('/categories')) return wrap([category])
    if (pathname.endsWith('/tracker-tags')) return wrap([tag])
    if (request.method() !== 'GET') {
      expect(request.headers()['x-csrf-token']).toBe('test-proof')
      if (pathname.endsWith('/archive')) {
        journey = { ...journey, archived: true }
      } else {
        const data = request.postDataJSON()
        journey = { ...journey, title: data.title, visibility: data.visibility ?? journey.visibility }
        initial = true
      }
      return wrap(journey)
    }
    if (pathname.endsWith('/trackers/1')) return wrap(journey)
    if (pathname.endsWith('/trackers/404')) return route.fulfill({ status: 404, json: {} })
    if (pathname.endsWith('/trackers')) return route.fulfill({ json: {
      data: initial ? [journey] : [], meta: { current_page: 1, last_page: 1 },
      counts: { all: Number(initial), active: Number(initial), completed: 0, archived: 0 },
    } })
    return route.fulfill({ status: 404, json: {} })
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
    await page.screenshot({ path: screenshots + '/' + variant.name + '-list.png' })
    await page.getByRole('button', { name: variant.locale === 'ar' ? 'إنشاء متتبع جديد' : 'Create New Tracker' }).click()
    await expect(page.getByRole('button', { name: variant.locale === 'ar' ? 'حفظ' : 'Save', exact: true })).toBeEnabled()
    await page.screenshot({ path: screenshots + '/' + variant.name + '-editor.png' })
    await page.keyboard.press('Escape')
    await page.getByRole('link', { name: title }).click()
    await expect(page.getByRole('heading', { name: title })).toBeVisible()
    await page.screenshot({ path: screenshots + '/' + variant.name + '-details.png' })
    if (!reference) return
    const original = await context.newPage()
    await original.setViewportSize({ width: variant.width, height: variant.height })
    await original.addInitScript(({ theme, locale }) => {
      localStorage.setItem('taqaddomi-my-trackers', JSON.stringify([{ id: 'comparison', name: locale === 'ar' ? 'رحلة القراءة' : 'Reading journey', category: 'Reading', privacy: 'Private', status: 'active', format: 'Daily', startDate: '2026-12-12', entries: [] }]))
      localStorage.setItem('taqaddomi.theme', theme)
    }, variant)
    await original.route('**/*', route => {
      const url = new URL(route.request().url())
      const file = path.resolve(reference, '.' + decodeURIComponent(url.pathname))
      if (url.hostname !== 'reference.test' || !file.startsWith(path.resolve(reference) + path.sep)
        || !fs.existsSync(file) || !fs.statSync(file).isFile()) return route.abort()
      const contentType = file.endsWith('.css') ? 'text/css' : file.endsWith('.js') ? 'text/javascript'
        : file.endsWith('.html') ? 'text/html' : 'application/octet-stream'
      return route.fulfill({ body: fs.readFileSync(file), contentType })
    })
    for (const screen of ['my-trackers', 'tracker-details']) {
      await original.goto('http://reference.test/pages/' + screen + '/index.html?id=comparison')
      const fonts = fs.readFileSync('node_modules/@fontsource-variable/plus-jakarta-sans/files/plus-jakarta-sans-latin-wght-normal.woff2').toString('base64')
      const icons = fs.readFileSync('node_modules/material-symbols/material-symbols-outlined.woff2').toString('base64')
      await original.addStyleTag({ content: `@font-face{font-family:'Plus Jakarta Sans';font-weight:200 800;src:url(data:font/woff2;base64,${fonts})} @font-face{font-family:'Material Symbols Outlined';src:url(data:font/woff2;base64,${icons})}` })
      await original.evaluate(({ theme, locale }) => {
        document.documentElement.classList.toggle('dark', theme === 'dark')
        document.documentElement.dir = locale === 'ar' ? 'rtl' : 'ltr'
      }, variant)
      await original.evaluate(() => document.fonts.ready)
      await original.screenshot({ path: screenshots + '/' + variant.name + '-reference-' + screen + '.png' })
    }
    await original.close()
  })
}
