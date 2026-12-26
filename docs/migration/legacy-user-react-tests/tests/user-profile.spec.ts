import { test, expect } from '@playwright/test'
import type { Page } from '@playwright/test'
import fs from 'node:fs'
import path from 'node:path'
const directory = '../docs/frontend/user/03-screenshots/u03'
const reference =
  'C:/Users/Orange/Projects/repo/-Msterpiece-idea-/Taqaddomi/ui design'
async function fixture(page: Page, language = 'en', theme = 'light') {
  const profile = {
    id: 1,
    full_name: 'Example User',
    username: 'example.user',
    bio: 'Building better habits, one day at a time.',
    occupation: '',
    country: '',
    city: '',
    external_links: [],
    interests: [],
    avatar_url: null,
    cover_url: null,
    account_visibility: 'private',
    profile_preferences: {},
    can_publish_profile: true,
    can_add_links: true,
  }
  const settings = {
    locale: language,
    theme,
    timezone: 'Asia/Amman',
    messaging_privacy: 'nobody',
    notification_preferences: {
      social: true,
      messages: true,
      security: true,
      reminders: false,
      marketing: false,
    },
    onboarding_state: { completed: false, skipped: false, current_step: 0 },
  }
  await page.addInitScript(
    ({ language, theme }) => {
      localStorage.setItem('taqaddomi.language', language)
      localStorage.setItem('taqaddomi.theme', theme)
    },
    { language, theme },
  )
  await page.route('**/api/v1/user/**', async (route) => {
    const url = new URL(route.request().url()).pathname
    if (url.endsWith('/csrf-token'))
      return route.fulfill({ json: { data: { csrf_token: 'profile-proof' } } })
    if (url.endsWith('/auth/me'))
      return route.fulfill({
        status: page.url().includes('/account/recover') ? 401 : 200,
        json: {
          data: {
            id: 1,
            full_name: profile.full_name,
            username: profile.username,
            email: 'example@example.test',
            email_verified: true,
          },
        },
      })
    if (url.endsWith('/lifecycle/status')) return route.fulfill({ status: 401, json: {} })
    if (route.request().method() !== 'GET')
      expect(route.request().headers()['x-csrf-token']).toBe('profile-proof')
    if (url.endsWith('/categories'))
      return route.fulfill({
        json: {
          data: [
            { id: 1, name_en: 'Reading', name_ar: 'القراءة', icon: 'book' },
          ],
        },
      })
    if (url.endsWith('/onboarding')) {
      const body = route.request().postDataJSON()
      settings.onboarding_state.completed = body.action === 'complete'
      settings.onboarding_state.skipped = body.action === 'skip'
      return route.fulfill({ json: { data: settings } })
    }
    if (url.endsWith('/settings')) {
      if (route.request().method() === 'PATCH')
        Object.assign(settings, route.request().postDataJSON())
      return route.fulfill({ json: { data: settings } })
    }
    if (url.endsWith('/exports')) return route.fulfill({ json: { data: [] } })
    if (url.endsWith('/profile')) {
      if (route.request().method() === 'PATCH')
        Object.assign(profile, route.request().postDataJSON())
      return route.fulfill({ json: { data: profile } })
    }
    if (url.includes('/profiles/'))
      return route.fulfill({
        json: {
          data: {
            ...profile,
            account_visibility: undefined,
            profile_preferences: undefined,
          },
        },
      })
    if (url.endsWith('/lifecycle'))
      return route.fulfill({
        status: 422,
        json: { errors: { current_password: ['Confirm identity'] } },
      })
    return route.fulfill({ json: { data: {} } })
  })
  return { profile, settings }
}

test('profile editing, preferences, optional onboarding and guarded lifecycle', async ({
  page,
}) => {
  const { profile, settings } = await fixture(page)
  await page.goto('/app/profile')
  await page.getByRole('button', { name: 'Edit Profile', exact: true }).click()
  await page.getByLabel('Full Name', { exact: true }).fill('Updated User')
  await page
    .getByRole('textbox', { name: 'About you', exact: true })
    .fill('My private biography')
  await page.getByRole('button', { name: 'Save Profile', exact: true }).click()
  await expect(
    page.getByRole('heading', { name: 'Updated User' }),
  ).toBeVisible()
  expect(profile.bio).toBe('My private biography')
  await page.goto('/app/onboarding')
  await page.getByLabel('Reading', { exact: true }).check()
  await page.getByRole('button', { name: 'Skip for now' }).click()
  await expect(page).toHaveURL(/\/app$/)
  expect(settings.onboarding_state.skipped).toBe(true)
  await page.goto('/app/settings')
  await page.getByLabel('Timezone', { exact: true }).fill('UTC')
  await page.getByRole('button', { name: 'Save preferences' }).click()
  await expect.poll(() => settings.timezone).toBe('UTC')
  await page
    .getByRole('button', { name: 'Request account deletion', exact: true })
    .click()
  await expect(page.getByRole('dialog')).toBeVisible()
  await page
    .getByRole('dialog')
    .getByRole('button', { name: 'Confirm', exact: true })
    .click()
  await expect(page.getByRole('dialog')).toBeVisible()
  await page.getByRole('dialog').getByRole('button', { name: 'Cancel' }).click()
  await page.goto('/users/example.user')
  await expect(
    page.getByRole('heading', { name: 'Updated User' }).first(),
  ).toBeVisible()
  await expect(page.getByRole('button', { name: 'Edit Profile' })).toHaveCount(
    0,
  )
})

test('voluntary-state recovery requires identity and explicit confirmation', async ({ page }) => {
  await fixture(page)
  let restores = 0
  await page.route('**/api/v1/user/lifecycle/**', route => {
    if (route.request().url().endsWith('/status')) return route.fulfill({ status: 401, json: {} })
    if (route.request().url().endsWith('/prove')) return route.fulfill({ json: { data: { status: 'deactivated', visibility: 'private', can_restore: true, cancellation_deadline: null } } })
    restores++
    expect(route.request().postDataJSON()).toEqual({ confirmation: 'REACTIVATE', reviewed_visibility: true })
    return route.fulfill({ json: { data: { restored: true, login_required: true } } })
  })
  await page.goto('/account/recover')
  await page.getByLabel('Email or username', { exact: true }).fill('example.user')
  await page.getByLabel('Password', { exact: true }).fill('Synthetic!Password123')
  await page.getByRole('button', { name: 'Confirm identity', exact: true }).click()
  await page.getByRole('button', { name: 'Confirm reactivation' }).click()
  expect(restores).toBe(0)
  await page.getByRole('checkbox').check()
  await page.getByRole('button', { name: 'Confirm reactivation' }).click()
  await expect(page.getByRole('status')).toContainText('Account restored as private')
  expect(restores).toBe(1)
})

for (const [name, width, height, language, theme] of [
  ['desktop-light', 1440, 1000, 'en', 'light'],
  ['desktop-dark', 1440, 1000, 'en', 'dark'],
  ['mobile-light', 390, 844, 'en', 'light'],
  ['mobile-dark', 390, 844, 'en', 'dark'],
  ['mobile-ar-light', 390, 844, 'ar', 'light'],
  ['mobile-ar-dark', 390, 844, 'ar', 'dark'],
] as const)
  test(name + ' profile reference comparison', async ({ page, context }) => {
    fs.mkdirSync(directory, { recursive: true })
    const { settings } = await fixture(page, language, theme)
    settings.onboarding_state.completed = true
    await page.setViewportSize({ width, height })
    await page.goto('/app/profile')
    await expect(page.locator('.profile-hero')).toBeVisible()
    await page.evaluate(() => document.fonts.ready)
    expect(
      await page.evaluate(
        () => document.documentElement.scrollWidth <= innerWidth,
      ),
    ).toBe(true)
    await page.screenshot({
      path: `${directory}/${name}-profile-implementation.png`,
      fullPage: true,
    })
    await page
      .getByRole('button', {
        name: language === 'ar' ? 'تعديل الملف' : 'Edit Profile',
        exact: true,
      })
      .click()
    const contrast = await page.getByRole('button', { name: language === 'ar' ? 'حفظ الملف' : 'Save Profile', exact: true }).evaluate(element => {
      const style = getComputedStyle(element)
      const luminance = (color: string) => { const rgb = color.match(/[\d.]+/g)!.slice(0, 3).map(Number).map(value => value / 255).map(value => value <= .04045 ? value / 12.92 : ((value + .055) / 1.055) ** 2.4); return rgb[0] * .2126 + rgb[1] * .7152 + rgb[2] * .0722 }
      const a = luminance(style.color), b = luminance(style.backgroundColor)
      return (Math.max(a, b) + .05) / (Math.min(a, b) + .05)
    })
    expect(contrast).toBeGreaterThanOrEqual(4.5)
    await page.screenshot({
      path: `${directory}/${name}-editor.png`,
      fullPage: true,
    })
    await page.goto('/app/settings')
    await expect(
      page.getByRole('heading', {
        name: language === 'ar' ? 'إعدادات الحساب' : 'Account Settings',
      }),
    ).toBeVisible()
    await page.screenshot({
      path: `${directory}/${name}-settings.png`,
      fullPage: true,
    })
    await page.goto('/app/onboarding')
    await expect(
      page.getByRole('heading', {
        name: language === 'ar' ? 'اختر اهتماماتك' : 'Choose your interests',
      }),
    ).toBeVisible()
    await page.screenshot({
      path: `${directory}/${name}-onboarding.png`,
      fullPage: true,
    })
    await page.goto('/account/recover')
    await expect(page.getByRole('heading', { name: language === 'ar' ? 'استعادة حالة الحساب' : 'Restore account access' })).toBeVisible()
    await page.screenshot({ path: `${directory}/${name}-recovery.png`, fullPage: true })
    const original = await context.newPage()
    await original.setViewportSize({ width, height })
    await original.route('**/*', (route) => {
      const url = new URL(route.request().url()),
        file = path.resolve(reference, '.' + decodeURIComponent(url.pathname))
      if (
        url.hostname !== 'reference.test' ||
        !file.startsWith(path.resolve(reference) + path.sep) ||
        !fs.existsSync(file)
      )
        return route.abort()
      return route.fulfill({
        body: fs.readFileSync(file),
        contentType: file.endsWith('.css')
          ? 'text/css'
          : file.endsWith('.js')
            ? 'text/javascript'
            : file.endsWith('.html')
              ? 'text/html'
              : 'application/octet-stream',
      })
    })
    await original.goto('http://reference.test/pages/profile/index.html')
    await original.evaluate(
      ({ theme, language }) => {
        document.documentElement.classList.toggle('dark', theme === 'dark')
        document.documentElement.dir = language === 'ar' ? 'rtl' : 'ltr'
      },
      { theme, language },
    )
    const fonts = fs
      .readFileSync(
        'node_modules/@fontsource-variable/plus-jakarta-sans/files/plus-jakarta-sans-latin-wght-normal.woff2',
      )
      .toString('base64')
    const icons = fs
      .readFileSync(
        'node_modules/material-symbols/material-symbols-outlined.woff2',
      )
      .toString('base64')
    await original.addStyleTag({
      content: `@font-face{font-family:'Plus Jakarta Sans';font-weight:200 800;src:url(data:font/woff2;base64,${fonts})} @font-face{font-family:'Material Symbols Outlined';src:url(data:font/woff2;base64,${icons})}`,
    })
    await original.evaluate(() => document.fonts.ready)
    await original.screenshot({
      path: `${directory}/${name}-profile-reference.png`,
      fullPage: true,
    })
    const pair = await context.newPage()
    await pair.setViewportSize({ width: width * 2, height })
    await pair.setContent(
      `<style>body{margin:0;display:flex}img{width:50%;align-self:start}</style><img alt="Original" src="data:image/png;base64,${fs.readFileSync(`${directory}/${name}-profile-reference.png`).toString('base64')}"><img alt="Implementation" src="data:image/png;base64,${fs.readFileSync(`${directory}/${name}-profile-implementation.png`).toString('base64')}">`,
    )
    await pair.screenshot({
      path: `${directory}/${name}-profile-comparison.png`,
      fullPage: true,
    })
    await pair.close()
    await original.close()
  })
