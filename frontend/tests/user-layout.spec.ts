import { test, expect, screenshot, captures, fixture, serveOriginal, originalPage } from './user-mocks'
import fs from 'node:fs'
const shots = captures + '/u02'
const user = { id: 1, full_name: 'Example User', username: 'example.user', email: 'example@example.test', email_verified: false }
test('unverified navigation, preferences, account menu, logout and expiration', async ({ page }) => {
  await fixture(page)
  let authenticated = true, logout = false
  await page.route('**/api/v1/user/auth/**', route => {
    const url = route.request().url()
    if (url.endsWith('/csrf-token')) return route.fulfill({ json: { data: { csrf_token: 'profile-proof' } } })
    if (url.endsWith('/logout')) { logout = true; authenticated = false; return route.fulfill({ json: {} }) }
    if (url.endsWith('/verification-status')) return route.fulfill({ json: { data: { verified: false, resend_after: 15 } } })
    return route.fulfill({ status: authenticated ? 200 : 401, json: { data: user } })
  })
  await page.goto('/app')
  await expect(page.getByRole('heading', { name: 'Good', exact: false })).toBeVisible()
  await expect(page.getByText('You can use your account now.', { exact: false })).toBeVisible()
  for (const destination of ['community-feed', 'messages', 'insights-and-recap', 'notifications']) {
    await page.goto('/app/' + destination)
    await expect(page.getByRole('heading', { name: 'Not available yet' })).toBeVisible()
  }
  for (const [route, content] of Object.entries({
    'my-trackers': 'No journeys found', settings: 'Account Settings',
    profile: 'No journeys to show.', 'add-entry': 'Create or reopen a Journey to record progress.',
    unknown: 'Page not found',
  })) {
    await page.goto('/app/' + route)
    await expect(page.locator('main')).toContainText(content)
  }
  await page.getByRole('button', { name: 'Switch language' }).click()
  await expect(page.locator('html')).toHaveAttribute('dir', 'rtl')
  await page.getByRole('button', { name: 'تبديل المظهر' }).click()
  await page.getByRole('button', { name: 'قائمة الحساب' }).click()
  await page.getByRole('button', { name: 'تسجيل الخروج', exact: true }).click()
  await expect(page).toHaveURL(/\/login$/)
  expect(logout).toBe(true)
  await page.goto('/app/messages')
  await expect(page).toHaveURL(/\/login$/)
  authenticated = true
  await page.goto('/app')
  await expect(page.locator('.sidebar')).toBeVisible()
  authenticated = false
  await page.goto('/app/my-trackers')
  await expect(page).toHaveURL(/\/login$/)
})
for (const [name, width, height, dark, ar] of [
  ['compact-ar-dark', 320, 844, true, true], ['tablet-light', 768, 1000, false, false],
  ['desktop-light', 1440, 1000, false, false], ['desktop-dark', 1440, 1000, true, false],
  ['mobile-light', 390, 844, false, false], ['mobile-dark', 390, 844, true, false], ['mobile-ar-dark', 390, 844, true, true],
] as const) test(name + ' reference comparison', async ({ page, context }) => {
  const { settings } = await fixture(page, ar ? 'ar' : 'en', dark ? 'dark' : 'light')
  settings.onboarding_state.completed = true
  fs.mkdirSync(shots, { recursive: true })
  await page.setViewportSize({ width, height })
  await page.route('**/api/v1/user/auth/**', route => route.fulfill({ json: { data: route.request().url().endsWith('/verification-status') ? { verified: true } : { ...user, email_verified: true } } }))
  await page.route('**/dashboard/focus', route => route.fulfill({ json: { data: {
    has_journeys: true, rows: [{ journey: focusJourney, logged_today: 2 }], next_midnight: '2026-12-13T00:00:00+03:00',
  } } }))
  await page.route('**/dashboard/week', route => route.fulfill({ json: { data: weekData(2) } }))
  await page.goto('/app')
  await expect(page.locator('.today-tracker-copy')).toContainText(focusJourney.title)
  await expect(page.locator('.week-day.has-activity')).toHaveCount(1)
  await page.evaluate(() => document.fonts.ready)
  await expect(page.locator('.user-app-root')).toBeVisible()
  expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true)
  await screenshot(page, { path: `${shots}/${name}-implementation.png`, fullPage: true })
  const original = await context.newPage()
  await original.setViewportSize({ width, height })
  await serveOriginal(original)
  await originalPage(original, 'dashboard', ar ? 'ar' : 'en', dark ? 'dark' : 'light')
  await screenshot(original, { path: `${shots}/${name}-reference.png`, fullPage: true })
  const pair = await context.newPage()
  await pair.setViewportSize({ width: width * 2, height })
  await pair.setContent(`<style>body{margin:0;display:flex}img{width:50%;align-self:start}</style><img alt="Original" src="data:image/png;base64,${fs.readFileSync(`${shots}/${name}-reference.png`).toString('base64')}"><img alt="Implementation" src="data:image/png;base64,${fs.readFileSync(`${shots}/${name}-implementation.png`).toString('base64')}">`)
  await screenshot(pair, { path: `${shots}/${name}-comparison.png`, fullPage: true })
  await pair.close(); await original.close()
})

for (const [width, language, theme] of [
  [320, 'ar', 'dark'], [360, 'en', 'light'], [390, 'ar', 'light'], [390, 'en', 'dark'],
  [768, 'ar', 'dark'], [768, 'en', 'light'],
] as const) {
  test('keyboard settings ' + width + ' ' + language + ' ' + theme, async ({ page }) => {
    const ar = language === 'ar'
    const { settings } = await fixture(page, language, theme, true)
    settings.onboarding_state.completed = true
    await page.setViewportSize({ width, height: 844 })
    await page.goto('/app')
    const trigger = page.getByRole('button', { name: ar ? 'قائمة الحساب' : 'Account menu' })
    await expect(page.locator('html')).toHaveAttribute('dir', ar ? 'rtl' : 'ltr')
    await trigger.focus()
    await page.keyboard.press('Enter')
    await page.keyboard.press('Tab')
    await expect(page.locator('.account-menu a').first()).toBeFocused()
    await page.keyboard.press('Escape')
    await expect(trigger).toBeFocused()
    await expect(trigger).toHaveAttribute('aria-expanded', 'false')
    const link = page.getByRole('link', { name: ar ? 'الإعدادات' : 'Settings', exact: true })
    if (width < 681) {
      await expect(page.locator('.bottom-nav a:visible')).toHaveCount(5)
      await page.keyboard.press('Enter')
      await page.keyboard.press('Tab')
      await page.keyboard.press('Tab')
      await expect(link).toBeFocused()
      await expect(link).toBeInViewport({ ratio: 1 })
      await screenshot(page, { path: captures + '/menu-' + width + '-' + language + '.png' })
    } else {
      await expect(page.locator('.bottom-nav')).toBeHidden()
      await link.focus()
    }
    await page.keyboard.press('Enter')
    await expect(page).toHaveURL('/app/settings')
    await expect(page.getByRole('heading', { name: ar ? 'إعدادات الحساب' : 'Account Settings' })).toBeVisible()
    await expect(trigger).toHaveAttribute('aria-expanded', 'false')
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true)
  })
}

for (const [path, status] of [['/app', 401], ['/app/settings', 403]] as const) {
  test('one initial read and focus revalidation ' + status, async ({ page }) => {
    const { settings } = await fixture(page, 'en', 'light', true)
    if (status === 403) settings.locale = 'ar'
    let denied = false
    const reads = { identity: 0, settings: 0, profile: 0 }
    await page.route('**/api/v1/user/me/profile', route => {
      reads.profile++
      return route.fallback()
    })
    await page.route('**/api/v1/user/auth/me', route => {
      reads.identity++
      if (denied) return route.fulfill({ status, json: {} })
      return route.fallback()
    })
    await page.route('**/api/v1/user/me/settings', route => {
      reads.settings++
      return route.fallback()
    })
    await page.goto(path)
    await expect(page.getByText(path === '/app' ? 'Finish setting up your account (optional)' : 'إعدادات الحساب', { exact: true })).toBeVisible()
    expect(reads).toEqual({ identity: 1, settings: 1, profile: 1 })
    denied = true
    await page.evaluate(() => window.dispatchEvent(new Event('focus')))
    await expect(page).toHaveURL('/login')
    await expect(page.locator('.auth-card h1')).toBeVisible()
    expect(reads.identity).toBe(2)
  })
}

test('client navigation rechecks a suspended account before further use', async ({ page }) => {
  await fixture(page, 'en', 'light', true)
  await page.goto('/app')
  await expect(page.locator('#greeting-name')).toHaveText('Example')
  await page.route('**/api/v1/user/auth/me', route => route.fulfill({ status: 403, json: {} }))
  await page.getByRole('link', { name: 'Messages', exact: true }).click()
  await expect(page).toHaveURL('/login')
  await expect(page.locator('.user-app-root')).toHaveCount(0)
})

const focusJourney = {
  id: 1, type: 'journey', title: 'Reading', description: null, category: null, tags: [], visibility: 'private',
  status: 'active', archived: false, start_date: '2026-12-01', local_today: '2026-12-12', target_date: null, day: 12,
  owner: true, can_share_entries: false, can_add_entry: true, entry_count: 2, last_activity_date: '2026-12-12',
}

function weekData(count: number) {
  return { today: '2026-12-12', hour: 20, timezone: 'Asia/Amman', next_midnight: '2026-12-13T00:00:00+03:00',
    days: Array.from({ length: 7 }, (_, i) => ({ date: '2026-12-' + String(i + 6).padStart(2, '0'), count: i === 6 ? count : 0 })),
  }
}

test('dashboard retry and composer refresh logging totals and restore focus', async ({ page }) => {
  await fixture(page, 'en', 'light', true)
  let count = 0
  let fail = true
  await page.route('**/dashboard/week', route => fail ? route.fulfill({ status: 503, json: {} })
    : route.fulfill({ json: { data: weekData(count) } }))
  await page.route('**/dashboard/focus', route => route.fulfill({ json: { data: {
    has_journeys: true, rows: [{ journey: focusJourney, logged_today: count }], next_midnight: weekData(count).next_midnight,
  } } }))
  await page.route('**/trackers/1/entries', route => {
    expect(route.request().headers()['x-csrf-token']).toBe('profile-proof')
    count++
    return route.fulfill({ status: 201, json: { data: { id: 1 } } })
  })
  await page.goto('/app')
  await expect(page.locator('.today-tracker-row')).toContainText('No entries logged today')
  fail = false
  await page.getByRole('button', { name: 'Retry' }).click()
  await expect(page.getByText('No activity logged this week.')).toBeVisible()
  const add = page.locator('.today-tracker-action')
  await add.focus()
  await page.keyboard.press('Enter')
  await page.getByLabel('Description').fill('Chapter one')
  await page.getByRole('button', { name: 'Save Entry' }).click()
  await expect(add).toBeFocused()
  await expect(page.locator('.today-tracker-row')).toContainText('Entries logged today · 1')
  await expect(page.locator('.week-day.has-activity')).toHaveCount(1)
})

test('dashboard revalidates at account midnight and when the window regains focus', async ({ page }) => {
  const start = new Date('2026-12-12T20:59:00Z')
  await page.clock.install({ time: start })
  await fixture(page, 'en', 'light', true)
  let reads = 0
  await page.route('**/dashboard/week', route => {
    reads++
    const data = weekData(0)
    if (reads > 1) {
      Object.assign(data, { today: '2026-12-13', hour: 0, next_midnight: '2026-12-14T00:00:00+03:00',
        days: Array.from({ length: 7 }, (_, i) => ({ date: '2026-12-' + (13 + i), count: 0 })) })
    }
    return route.fulfill({ json: { data } })
  })
  await page.goto('/app')
  await expect(page.locator('.week-day.is-today .week-day-number')).toHaveText('12')
  await page.clock.fastForward(61000)
  await expect(page.locator('.week-day.is-today .week-day-number')).toHaveText('13')
  const before = reads
  await page.evaluate(() => window.dispatchEvent(new Event('focus')))
  await expect.poll(() => reads).toBeGreaterThan(before)
})
