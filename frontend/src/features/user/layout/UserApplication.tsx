import { useEffect, useLayoutEffect, useRef, useState } from 'react'
import { Link, NavLink, useLocation } from 'react-router'
import { usePreferences } from '@/providers/preferences-context'
import { JourneyDetails, MyJourneys } from '../trackers/JourneyPages'
import { DashboardEntry } from '../trackers/JourneyEntryPanels'
import { userApi, userMutation } from '../auth/user-api'
import { VerificationBanner } from '../auth/UserRecovery'
import { ProfilePage } from '../profile/ProfilePage'
import { AccountSettings } from '../profile/AccountSettings'
import { OnboardingPage } from '../profile/OnboardingPage'
import { profileApi, profileMutation } from '../profile/profile-api'
import './theme.css'
import './components.css'
import './buttons.css'
import './dashboard.css'
import './dark-mode.css'
import './integration.css'

export type ApplicationUser = {
  id: number
  full_name: string
  username: string
  email_verified: boolean
  profile_image_url?: string | null
}
const destinations = [
  [
    'dashboard',
    'space_dashboard',
    'Dashboard',
    'لوحة التحكم',
    'Home',
    'الرئيسية',
  ],
  [
    'community-feed',
    'explore',
    'Community & Discover',
    'المجتمع والاكتشاف',
    'Community',
    'المجتمع',
  ],
  ['messages', 'chat', 'Messages', 'الرسائل', 'Messages', 'الرسائل'],
  [
    'my-trackers',
    'track_changes',
    'My Trackers',
    'متتبعاتي',
    'Trackers',
    'المتتبعات',
  ],
  ['insights-and-recap', 'insights', 'Insights & Recap', 'الرؤى والملخص'],
  ['notifications', 'notifications', 'Notifications', 'الإشعارات'],
  ['settings', 'settings', 'Settings', 'الإعدادات'],
]
function Icon({ children }: { children: string }) {
  return (
    <span className="icon" aria-hidden="true">
      {children}
    </span>
  )
}

export function UserApplication({
  user,
  signedOut,
}: {
  user: ApplicationUser
  signedOut: () => void
}) {
  const { language, theme, setLanguage, setTheme } = usePreferences(),
    ar = language === 'ar'
  const { pathname } = useLocation()
  const [menu, setMenu] = useState(false),
    [busy, setBusy] = useState(false),
    [error, setError] = useState('')
  const [, , section, detail, extra] = pathname.split('/')
  const current = extra || (detail && (section !== 'my-trackers' || !/^\d+$/.test(detail)))
    ? 'unknown'
    : section || 'dashboard'
  const trigger = useRef<HTMLButtonElement>(null)
  const previousPath = useRef(pathname)
  const pageLoadsSettings = current === 'settings' || current === 'onboarding'
  const pageLoadsProfile = pageLoadsSettings || current === 'profile'
  const label = destinations.find((item) => item[0] === current)
  const [avatarUrl, setAvatarUrl] = useState<string | null>(null)
  const [showOnboarding, setShowOnboarding] = useState(false)
  useEffect(() => {
    if (pageLoadsSettings) return
    const controller = new AbortController()
    profileApi.get('/me/settings', { signal: controller.signal })
      .then(({ data: { data } }) => {
        setLanguage(data.locale)
        setTheme(data.theme)
        setShowOnboarding(!data.onboarding_state.completed && !data.onboarding_state.skipped)
      })
      .catch(() => {})
    return () => controller.abort()
  }, [user.id, pageLoadsSettings, setLanguage, setTheme])

  useEffect(() => {
    const controller = new AbortController()
    const refreshAvatar = () => {
      profileApi.get('/me/profile', { signal: controller.signal })
        .then((result) => setAvatarUrl(result.data.data.avatar_url))
        .catch(() => {})
    }
    if (!pageLoadsProfile) refreshAvatar()
    window.addEventListener('user-profile-updated', refreshAvatar)
    return () => {
      controller.abort()
      window.removeEventListener('user-profile-updated', refreshAvatar)
    }
  }, [user.id, pageLoadsProfile])

  useEffect(() => {
    if (!menu) return
    function dismiss(event: KeyboardEvent) {
      if (event.key === 'Escape') {
        setMenu(false)
        trigger.current?.focus()
      }
    }
    document.addEventListener('keydown', dismiss)
    return () => document.removeEventListener('keydown', dismiss)
  }, [menu])

  useEffect(() => {
    const controller = new AbortController()
    const check = () => {
      userApi.get('/me', { signal: controller.signal }).catch(() => {})
    }
    // UserAuth has already resolved the initial identity.
    if (previousPath.current !== pathname) {
      previousPath.current = pathname
      setMenu(false)
      check()
    }
    window.addEventListener('focus', check)
    return () => {
      controller.abort()
      window.removeEventListener('focus', check)
    }
  }, [pathname])

  useLayoutEffect(() => {
    const interceptor = userApi.interceptors.response.use(
      (response) => response,
      (failure) => {
        if ([401, 403].includes(failure.response?.status)) signedOut()
        return Promise.reject(failure)
      },
    )
    const profileInterceptor = profileApi.interceptors.response.use(
      (response) => response,
      (failure) => {
        if ([401, 403].includes(failure.response?.status)) signedOut()
        return Promise.reject(failure)
      },
    )
    return () => {
      userApi.interceptors.response.eject(interceptor)
      profileApi.interceptors.response.eject(profileInterceptor)
    }
  }, [signedOut])
  const avatar = avatarUrl ? (
    <img src={avatarUrl} alt="" />
  ) : (
    user.full_name.trim().charAt(0).toUpperCase()
  )
  function changeLanguage() {
    const next = ar ? 'en' : 'ar'
    setLanguage(next)
    profileMutation('/me/settings', { locale: next }, 'PATCH').catch(() =>
      setError(ar ? 'تعذر حفظ اللغة.' : 'Language could not be saved.'),
    )
  }
  function changeTheme() {
    const next =
      theme === 'light' ? 'dark' : theme === 'dark' ? 'system' : 'light'
    setTheme(next)
    profileMutation('/me/settings', { theme: next }, 'PATCH').catch(() =>
      setError(ar ? 'تعذر حفظ المظهر.' : 'Theme could not be saved.'),
    )
  }
  async function logout() {
    if (busy) return
    setBusy(true)
    setError('')
    try {
      await userMutation('/logout')
      signedOut()
    } catch {
      setError(
        ar
          ? 'تعذر تسجيل الخروج. حاول مجدداً.'
          : 'Unable to log out. Please try again.',
      )
    } finally {
      setBusy(false)
    }
  }
  return (
    <div className="user-app-root">
      <aside className="sidebar">
        <div className="sidebar-top">
          <Link className="brand" to="/app" aria-label="Taqaddomi home">
            <span className="brand-icon icon">verified</span>
            <span>
              <strong>Taqaddomi</strong>
            </span>
          </Link>
          <div className="sidebar-add-wrap">
            <Link className="sidebar-add btn-tactile-green" to="/app/add-entry">
              <Icon>add_circle</Icon>
              <span>{ar ? 'إضافة تقدم' : 'Add Entry'}</span>
            </Link>
          </div>
          <nav
            className="navigation"
            aria-label={ar ? 'التنقل الرئيسي' : 'Main navigation'}
          >
            {destinations.map((item) => (
              <NavLink
                key={item[0]}
                to={item[0] === 'dashboard' ? '/app' : '/app/' + item[0]}
                end
                className={() => (current === item[0] ? 'selected' : '')}
                aria-current={current === item[0] ? 'page' : undefined}
              >
                <span className="nav-label">
                  <Icon>{item[1]}</Icon>
                  {item[ar ? 3 : 2]}
                </span>
                {item[0] === 'my-trackers' && <i className="active-dot" />}
              </NavLink>
            ))}
          </nav>
        </div>
        <Link
          className={'profile' + (current === 'profile' ? ' is-current' : '')}
          to="/app/profile"
        >
          <span className="avatar">{avatar}</span>
          <span className="profile-copy">
            <strong>{user.full_name}</strong>
            <small dir="ltr">@{user.username}</small>
          </span>
          <i className="icon profile-arrow">expand_more</i>
        </Link>
      </aside>
      <div className="main-area">
        <header className="topbar">
          <label className="search">
            <Icon>search</Icon>
            <input
              type="search"
              disabled
              placeholder={
                ar
                  ? 'البحث غير متاح بعد'
                  : 'Search trackers, habits, streaks...'
              }
              aria-label={
                ar ? 'البحث غير متاح بعد' : 'Search is not available yet'
              }
            />
          </label>
          <div className="top-actions">
            <button
              className="top-button language"
              aria-label="Switch language"
              onClick={() => changeLanguage()}
            >
              <Icon>translate</Icon>
              <span>العربية / EN</span>
            </button>
            <button
              className="top-button icon-button"
              aria-label={ar ? 'تبديل المظهر' : 'Switch theme'}
              title={theme}
              onClick={() => changeTheme()}
            >
              <Icon>
                {theme === 'dark'
                  ? 'dark_mode'
                  : theme === 'system'
                    ? 'brightness_auto'
                    : 'wb_sunny'}
              </Icon>
            </button>
            <Link
              className="top-button icon-button"
              to="/app/notifications"
              aria-label={ar ? 'الإشعارات' : 'View notifications'}
            >
              <Icon>notifications</Icon>
            </Link>
            <button
              ref={trigger}
              className="small-avatar"
              aria-label={ar ? 'قائمة الحساب' : 'Account menu'}
              aria-expanded={menu}
              onClick={() => setMenu(!menu)}
            >
              {avatar}
            </button>
          </div>
          {menu && (
            <div className="account-menu">
              <Link to="/app/profile">{ar ? 'الملف الشخصي' : 'Profile'}</Link>
              <Link className="mobile-settings" to="/app/settings">
                {ar ? 'الإعدادات' : 'Settings'}
              </Link>
              <Link to="/account/security">
                {ar ? 'أمان الحساب والجلسات' : 'Account security and sessions'}
              </Link>
              <Link to="/change-password">
                {ar ? 'تغيير كلمة المرور' : 'Change password'}
              </Link>
              <button disabled={busy} onClick={logout}>
                {ar ? 'تسجيل الخروج' : 'Log out'}
              </button>
              {error && <p role="alert">{error}</p>}
            </div>
          )}
        </header>
        <main
          className={current === 'profile' ? 'profile-page' : 'dashboard-page'}
        >
          <div className="dashboard-content">
            {!user.email_verified && <VerificationBanner />}
            {error && (
              <p role="alert" className="profile-feedback">
                {error}
              </p>
            )}
            {current === 'dashboard' && showOnboarding && (
              <p className="profile-feedback">
                <Link to="/app/onboarding">
                  {ar
                    ? 'أكمل إعداد حسابك (اختياري)'
                    : 'Finish setting up your account (optional)'}
                </Link>
              </p>
            )}
            {current === 'profile' ? (
              <ProfilePage onAvatar={setAvatarUrl} />
            ) : current === 'settings' ? (
              <AccountSettings onAvatar={setAvatarUrl} signedOut={signedOut} />
            ) : current === 'onboarding' ? (
              <OnboardingPage onAvatar={setAvatarUrl} />
            ) : current === 'my-trackers' ? (
              detail ? <JourneyDetails key={pathname} id={detail} /> : <MyJourneys />
            ) : current === 'add-entry' ? (
              <DashboardEntry ar={ar} />
            ) : current === 'dashboard' ? (
              <Dashboard name={user.full_name} ar={ar} />
            ) : (
              <section className="today-panel">
                <h1>
                  {label?.[ar ? 3 : 2] ?? (ar ? 'الصفحة غير موجودة' : 'Page not found')}
                </h1>
                <div className="today-empty">
                  <Icon>construction</Icon>
                  <h3>{ar ? 'غير متاح بعد' : 'Not available yet'}</h3>
                  <p>
                    {ar
                      ? 'ستتوفر هذه الميزة في تحديث قادم.'
                      : 'This feature will be available in a future update.'}
                  </p>
                  <Link className="btn-tactile-green" to="/app">
                    {ar ? 'العودة للرئيسية' : 'Back to Dashboard'}
                  </Link>
                </div>
              </section>
            )}
          </div>
        </main>
        <nav
          className="bottom-nav"
          aria-label={ar ? 'التنقل للهاتف' : 'Mobile navigation'}
        >
          {[
            ...destinations.slice(0, 4),
            [
              'profile',
              'person',
              'Profile',
              'الملف الشخصي',
              'Profile',
              'الملف',
            ],
          ].map((item) => (
            <Link
              key={item[0]}
              to={item[0] === 'dashboard' ? '/app' : '/app/' + item[0]}
              className={current === item[0] ? 'selected' : ''}
              aria-current={current === item[0] ? 'page' : undefined}
            >
              <Icon>{item[1]}</Icon>
              <span>{item[ar ? 5 : 4]}</span>
            </Link>
          ))}
        </nav>
      </div>
    </div>
  )
}

function Dashboard({ name, ar }: { name: string; ar: boolean }) {
  const [today] = useState(() => new Date()),
    locale = ar ? 'ar' : 'en'
  const days = Array.from({ length: 7 }, (_, i) => {
    const day = new Date(today)
    day.setDate(today.getDate() - ((today.getDay() + 6) % 7) + i)
    return day
  })
  return (
    <>
      <section className="dashboard-welcome">
        <div>
          <span className="dashboard-date">
            {today.toLocaleDateString(locale, {
              weekday: 'long',
              month: 'long',
              day: 'numeric',
            })}
          </span>
          <h1>
            {ar
              ? 'مرحباً'
              : today.getHours() < 12
                ? 'Good morning'
                : today.getHours() < 18
                  ? 'Good afternoon'
                  : 'Good evening'}
            , <span id="greeting-name">{name.split(' ')[0]}</span>{' '}
            <span className="wave">✦</span>
          </h1>
          <p>
            {ar
              ? 'يوم جديد وفرصة جديدة لتقدمك.'
              : 'A fresh day is a fresh chance to show up for yourself.'}
          </p>
        </div>
        <Link
          className="btn-tactile-green welcome-add-button"
          to="/app/add-entry"
        >
          <Icon>add</Icon>
          {ar ? 'سجّل تقدم اليوم' : 'Log today’s progress'}
        </Link>
      </section>
      <section className="week-panel" aria-labelledby="week-title">
        <div className="week-heading">
          <div>
            <span className="dashboard-eyebrow">
              {ar ? 'أسبوعك، يوماً بيوم' : 'YOUR WEEK, ONE DAY AT A TIME'}
            </span>
            <h2 id="week-title">{ar ? 'إيقاع الأسبوع' : 'Weekly rhythm'}</h2>
          </div>
          <span className="week-summary">
            {ar ? 'البيانات غير متاحة' : 'Data unavailable'}
          </span>
        </div>
        <div className="week-strip">
          {days.map((day) => (
            <div
              key={day.toISOString()}
              className={
                'week-day' +
                (day.toDateString() === today.toDateString() ? ' is-today' : '')
              }
            >
              <span className="week-day-name">
                {day.toLocaleDateString(locale, { weekday: 'short' })}
              </span>
              <span className="week-day-number">{day.getDate()}</span>
              <span
                className="week-day-check"
                aria-label={ar ? 'النشاط غير متاح' : 'Activity unavailable'}
              >
                —
              </span>
            </div>
          ))}
        </div>
      </section>
      <div className="dashboard-workspace">
        <section className="today-panel">
          <div className="today-panel-heading">
            <div>
              <span className="dashboard-eyebrow">
                {ar ? 'اجعل لليوم معنى' : 'MAKE TODAY COUNT'}
              </span>
              <h2>{ar ? 'تركيزك اليوم' : 'Your focus for today'}</h2>
            </div>
            <span className="today-progress-badge">—</span>
          </div>
          <div className="today-progress-track" />
          <div className="today-tracker-list">
            <div className="today-empty">
              <Icon>track_changes</Icon>
              <h3>
                {ar
                  ? 'بيانات التقدم غير متاحة بعد'
                  : 'Progress data is not available yet'}
              </h3>
              <p>
                {ar
                  ? 'سجّل تقدمك في رحلة نشطة.'
                  : 'Record progress in an active Journey.'}
              </p>
              <Link className="btn-tactile-green" to="/app/add-entry">
                {ar ? 'إضافة تقدم' : 'Add Entry'}
              </Link>
            </div>
          </div>
        </section>
        <aside className="dashboard-aside">
          <section className="daily-note">
            <span className="daily-note-icon icon">wb_sunny</span>
            <span className="dashboard-eyebrow">
              {ar ? 'فكرة اليوم' : 'A THOUGHT FOR TODAY'}
            </span>
            <blockquote>
              {ar
                ? '«خطوات صغيرة كل يوم تصنع تغييراً كبيراً.»'
                : '“Small steps every day add up to big change.”'}
            </blockquote>
            <p>
              {ar
                ? 'لا تحتاج إلى يوم مثالي. خطوة صغيرة تكفي.'
                : 'You don’t need a perfect day. Just one small step.'}
            </p>
          </section>
          <Link className="community-nudge" to="/app/community-feed">
            <span className="community-nudge-icon icon">diversity_3</span>
            <span>
              <strong>
                {ar
                  ? 'القليل من الدعم يصنع فرقاً'
                  : 'A little support goes a long way'}
              </strong>
              <small>
                {ar
                  ? 'شاهد ما يفعله المجتمع'
                  : 'See what the community is up to'}
              </small>
            </span>
            <span className="icon nudge-arrow">arrow_forward</span>
          </Link>
        </aside>
      </div>
    </>
  )
}
