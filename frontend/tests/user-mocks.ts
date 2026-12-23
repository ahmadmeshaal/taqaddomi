import { test as base, expect, type Page } from '@playwright/test'
import fs from 'node:fs'
import path from 'node:path'

export { expect }
const reference = process.env.TAQADDOMI_UI_REFERENCE ||
  'C:/Users/Orange/Projects/repo/-Msterpiece-idea-/Taqaddomi/ui design'
export const captures = 'test-results/user-captures'

export async function screenshot(page: Page, options: Parameters<Page['screenshot']>[0]) {
  await page.evaluate(async () => { await document.fonts.ready })
  return page.screenshot({ ...options, animations: 'disabled', caret: 'hide' })
}

export function collection(url: URL, data: unknown[], perPage = 12) {
  const first = new URL(url)
  first.searchParams.set('page', '1')
  return {
    data,
    links: { first: first.href, last: first.href, prev: null, next: null },
    meta: {
      current_page: 1, last_page: 1, per_page: perPage, total: data.length,
      from: data.length ? 1 : null, to: data.length || null, path: url.origin + url.pathname,
      links: [
        { url: null, label: '&laquo; Previous', active: false },
        { url: first.href, label: '1', active: true },
        { url: null, label: 'Next &raquo;', active: false },
      ],
    },
  }
}

export const test = base.extend({
  page: async ({ page, context }, run) => {
    const failures: string[] = []
    context.on('weberror', error => failures.push(error.error().message))
    await context.route(url => url.pathname.startsWith('/api/'), route => {
      const request = route.request()
      failures.push(request.method() + ' ' + new URL(request.url()).pathname)
      return route.abort()
    })
    await page.clock.setFixedTime(new Date('2026-12-12T17:00:00Z'))
    await run(page)
    expect(failures, 'Page errors or unmocked API requests').toEqual([])
  },
})

export async function serveOriginal(original: Page) {
  const root = path.resolve(reference)
  await original.clock.setFixedTime(new Date('2026-12-12T17:00:00Z'))
  await original.route('**/*', route => {
    const url = new URL(route.request().url())
    const file = path.resolve(root, '.' + decodeURIComponent(url.pathname))
    if (url.hostname !== 'reference.test' || !file.startsWith(root + path.sep)
      || !fs.existsSync(file) || !fs.statSync(file).isFile()) return route.abort()
    return route.fulfill({ path: file })
  })
}

export async function originalPage(original: Page, screen: string, language: string, theme: string, query = '') {
  const file = path.join(reference, 'pages', screen, 'index.html')
  if (!fs.existsSync(file)) throw new Error('Set TAQADDOMI_UI_REFERENCE to the original UI directory. Missing ' + file)
  await original.goto('http://reference.test/pages/' + screen + '/index.html' + query)
  await original.evaluate(({ language, theme }) => {
    document.documentElement.classList.toggle('dark', theme === 'dark')
    document.documentElement.dir = language === 'ar' ? 'rtl' : 'ltr'
    document.documentElement.lang = language
  }, { language, theme })
  const fonts = fs.readFileSync('node_modules/@fontsource-variable/plus-jakarta-sans/files/plus-jakarta-sans-latin-wght-normal.woff2').toString('base64')
  const icons = fs.readFileSync('node_modules/material-symbols/material-symbols-outlined.woff2').toString('base64')
  await original.addStyleTag({ content: `@font-face{font-family:'Plus Jakarta Sans';font-weight:200 800;src:url(data:font/woff2;base64,${fonts})} @font-face{font-family:'Material Symbols Outlined';src:url(data:font/woff2;base64,${icons})}` })
}

export async function fixture(page: Page, language = 'en', theme = 'light', mockIdentity = false) {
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
    username_changed_at: null,
  }
  const settings = {
    deletion_cancellation_days: 30,
    identity_confirmation_expires_at: null,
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
    onboarding_state: { completed: false, skipped: false, dismissed: false, current_step: 0 },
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
    if (url.includes('/auth/') && !mockIdentity) return route.fallback()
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
    if (route.request().method() === 'GET') {
      const next_midnight = '2026-12-13T00:00:00+03:00'
      if (url.endsWith('/dashboard/focus')) return route.fulfill({ json: { data: { has_journeys: false, rows: [], next_midnight } } })
      if (url.endsWith('/dashboard/week')) return route.fulfill({ json: { data: {
        today: '2026-12-12', hour: 20, timezone: 'Asia/Amman', next_midnight,
        days: Array.from({ length: 7 }, (_, i) => ({ date: '2026-12-' + String(i + 6).padStart(2, '0'), count: 0 })),
      } } })
      if (/\/(me|profiles\/[^/]+)\/progress$/.test(url)) return route.fulfill({ json: { data: {
        journeys: 0, active: 0, entries: 0, last_activity: null,
      } } })
    }
    if (url.endsWith('/lifecycle/status')) return route.fulfill({ status: 401, json: {} })
    if (route.request().method() !== 'GET' && mockIdentity)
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
      settings.onboarding_state.dismissed = body.action !== 'save'
      settings.onboarding_state.current_step = body.current_step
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
    if (route.request().method() === 'GET' && url.endsWith('/trackers')) {
      const own = url === '/api/v1/user/trackers'
      return route.fulfill({ json: {
        ...collection(new URL(route.request().url()), []),
        ...(own && { counts: { all: 0, active: 0, completed: 0, archived: 0 } }),
      } })
    }
    if (url.endsWith('/tracker-tags')) return route.fulfill({ json: { data: [] } })
    if (url.includes('/profiles/'))
      return route.fulfill({
        json: {
          data: {
            id: profile.id, username: profile.username, full_name: profile.full_name,
            avatar_url: profile.avatar_url, cover_url: profile.cover_url,
          },
        },
      })
    if (url.endsWith('/lifecycle'))
      return route.fulfill({
        status: 422,
        json: { errors: { current_password: ['Confirm identity'] } },
      })
    return route.fallback()
  })
  return { profile, settings }
}
