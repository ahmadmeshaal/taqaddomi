import { test, expect, screenshot, captures, fixture, serveOriginal, originalPage } from './user-mocks'
import fs from 'node:fs'
const directory = captures + '/u03'
test('profile editing, preferences, optional onboarding and guarded lifecycle', async ({
  page,
}) => {
  const { profile, settings } = await fixture(page, 'en', 'light', true)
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
  await fixture(page, 'en', 'light', true)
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
  ['compact-ar-dark', 320, 844, 'ar', 'dark'], ['tablet-light', 768, 1000, 'en', 'light'],
  ['desktop-light', 1440, 1000, 'en', 'light'],
  ['desktop-dark', 1440, 1000, 'en', 'dark'],
  ['mobile-light', 390, 844, 'en', 'light'],
  ['mobile-dark', 390, 844, 'en', 'dark'],
  ['mobile-ar-light', 390, 844, 'ar', 'light'],
  ['mobile-ar-dark', 390, 844, 'ar', 'dark'],
] as const)
  test(name + ' profile reference comparison', async ({ page, context }) => {
    fs.mkdirSync(directory, { recursive: true })
    const { settings } = await fixture(page, language, theme, true)
    settings.onboarding_state.completed = true
    await page.setViewportSize({ width, height })
    await page.route('**/me/progress', route => route.fulfill({ json: { data: {
      journeys: 3, active: 0, entries: 8, last_activity: '2026-12-12',
    } } }))
    await page.goto('/app/profile')
    await expect(page.locator('.profile-stat strong')).toHaveText(['3', '8'].map(n => new Intl.NumberFormat(language).format(+n)))
    await expect(page.locator('.profile-hero')).toBeVisible()
    await expect(page.getByText(language === 'ar' ? 'لا توجد رحلات لعرضها.' : 'No journeys to show.')).toBeVisible()
    await page.evaluate(() => document.fonts.ready)
    expect(
      await page.evaluate(
        () => document.documentElement.scrollWidth <= innerWidth,
      ),
    ).toBe(true)
    await screenshot(page, {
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
    await screenshot(page, {
      path: `${directory}/${name}-editor.png`,
      fullPage: true,
    })
    await page.goto('/app/settings')
    await expect(
      page.getByRole('heading', {
        name: language === 'ar' ? 'إعدادات الحساب' : 'Account Settings',
      }),
    ).toBeVisible()
    await screenshot(page, {
      path: `${directory}/${name}-settings.png`,
      fullPage: true,
    })
    await page.goto('/app/onboarding')
    await expect(
      page.getByRole('heading', {
        name: language === 'ar' ? 'اختر اهتماماتك' : 'Choose your interests',
      }),
    ).toBeVisible()
    await screenshot(page, {
      path: `${directory}/${name}-onboarding.png`,
      fullPage: true,
    })
    await page.goto('/account/recover')
    await expect(page.getByRole('heading', { name: language === 'ar' ? 'استعادة حالة الحساب' : 'Restore account access' })).toBeVisible()
    await screenshot(page, { path: `${directory}/${name}-recovery.png`, fullPage: true })
    const original = await context.newPage()
    await original.setViewportSize({ width, height })
    await serveOriginal(original)
    await originalPage(original, 'profile', language, theme)
    await screenshot(original, {
      path: `${directory}/${name}-profile-reference.png`,
      fullPage: true,
    })
    const pair = await context.newPage()
    await pair.setViewportSize({ width: width * 2, height })
    await pair.setContent(
      `<style>body{margin:0;display:flex}img{width:50%;align-self:start}</style><img alt="Original" src="data:image/png;base64,${fs.readFileSync(`${directory}/${name}-profile-reference.png`).toString('base64')}"><img alt="Implementation" src="data:image/png;base64,${fs.readFileSync(`${directory}/${name}-profile-implementation.png`).toString('base64')}">`,
    )
    await screenshot(pair, {
      path: `${directory}/${name}-profile-comparison.png`,
      fullPage: true,
    })
    await pair.close()
    await original.close()
  })

test('revoked public progress clears visible counts on focus and supports retry', async ({ page }) => {
  await fixture(page, 'en', 'light', true)
  let denied = false
  await page.route('**/profiles/example.user/progress', route => denied
    ? route.fulfill({ status: 404, json: {} })
    : route.fulfill({ json: { data: { journeys: 1, active: 1, entries: 9, last_activity: '2026-12-08' } } }))
  await page.goto('/users/example.user')
  await expect(page.locator('.profile-stat strong')).toHaveText(['1', '9'])
  denied = true
  await page.evaluate(() => window.dispatchEvent(new Event('focus')))
  await expect(page.locator('.profile-stats')).toContainText('Could not load statistics.')
  await expect(page.locator('.profile-stat')).toHaveCount(0)
  await expect(page.locator('.progress-summary')).toHaveCount(0)
  denied = false
  await page.getByRole('button', { name: 'Retry' }).click()
  await expect(page.locator('.profile-stat strong')).toHaveText(['1', '9'])
})
