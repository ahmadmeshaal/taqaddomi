import { useEffect, useEffectEvent, useRef, useState } from 'react'
import { Link } from 'react-router'
import { usePreferences } from '@/providers/preferences-context'
import { profileApi, profileMutation, googleProof } from './profile-api'
import type { Profile } from './profile-api'
import type { Language, Theme } from '@/providers/preferences-context'

type Settings = {
  locale: Language
  theme: Theme
  timezone: string
  messaging_privacy: string
  notification_preferences: Record<string, boolean>
  onboarding_state: {
    current_step: number
    completed: boolean
    skipped: boolean
  }
  identity_confirmation_expires_at?: string | null
  deletion_cancellation_days?: number
}
type ExportRecord = { id: number; status: string; expires_at: string | null }

export function AccountSettings({ signedOut, onAvatar }: { signedOut: () => void; onAvatar: (url: string | null) => void }) {
  const { language, setLanguage, setTheme } = usePreferences(),
    ar = language === 'ar'
  const [settings, setSettings] = useState<Settings | null>(null),
    [profile, setProfile] = useState<Profile | null>(null)
  const [exports, setExports] = useState<ExportRecord[]>([]),
    [error, setError] = useState(''),
    [success, setSuccess] = useState(''),
    [busy, setBusy] = useState(false)
  const [password, setPassword] = useState(''),
    [action, setAction] = useState<'deactivate' | 'delete'>('deactivate'),
    [revision, setRevision] = useState(0)
  const dialog = useRef<HTMLDialogElement>(null)
  const originalVisibility = useRef<string | null>(null)
  const reportLoadError = useEffectEvent(() => setError(ar ? 'تعذر تحميل الإعدادات.' : 'Settings could not load.'))
  useEffect(() => {
    const controller = new AbortController()
    Promise.all([
      profileApi.get('/me/settings', { signal: controller.signal }),
      profileApi.get('/me/profile', { signal: controller.signal }),
      profileApi.get('/me/exports', { signal: controller.signal }),
    ])
      .then(([preferences, own, records]) => {
        if (controller.signal.aborted) return
        onAvatar(own.data.data.avatar_url)
        setLanguage(preferences.data.data.locale)
        setTheme(preferences.data.data.theme)
        setSettings(preferences.data.data)
        setProfile(own.data.data)
        originalVisibility.current = own.data.data.account_visibility
        setExports(records.data.data)
      })
      .catch(() => {
        if (!controller.signal.aborted)
          reportLoadError()
      })
    return () => controller.abort()
  }, [revision, onAvatar, setLanguage, setTheme])
  async function perform(task: () => Promise<void>) {
    if (busy) return
    setBusy(true)
    setError('')
    setSuccess('')
    try {
      await task()
      setSuccess(ar ? 'حُفظ التغيير.' : 'Change saved.')
    } catch {
      setError(
        ar
          ? 'تعذر تنفيذ الطلب. راجع البيانات وأكد هويتك وحاول مجدداً.'
          : 'Request could not complete. Check your details, confirm your identity and try again.',
      )
    } finally {
      setBusy(false)
      setPassword('')
    }
  }
  if (!settings || !profile)
    return (
      <section className="profile-panel">
        <p role={error ? 'alert' : 'status'}>
          {error || (ar ? 'جارٍ التحميل…' : 'Loading settings…')}
        </p>
        <button onClick={() => setRevision((value) => value + 1)}>
          {ar ? 'إعادة المحاولة' : 'Try again'}
        </button>
      </section>
    )
  return (
    <div className="settings-stack">
      <h1>{ar ? 'إعدادات الحساب' : 'Account Settings'}</h1>
      <nav className="settings-links">
        <Link to="/app/profile">{ar ? 'ملفي الشخصي' : 'My Profile'}</Link>
        <Link to="/account/security">
          {ar ? 'Google والجلسات' : 'Google and sessions'}
        </Link>
        <Link to="/change-password">
          {ar ? 'تغيير كلمة المرور' : 'Change password'}
        </Link>
        <Link to="/app/onboarding">{ar ? 'الاهتمامات' : 'Interests'}</Link>
      </nav>
      {settings.identity_confirmation_expires_at && (
        <p role="status" className="profile-feedback">
          {ar
            ? 'تأكيد Google صالح لإجراء واحد حتى: '
            : 'Google confirmation allows one action until: '}
          {new Date(settings.identity_confirmation_expires_at).toLocaleString(
            language,
          )}
        </p>
      )}
      {error && (
        <p role="alert" className="profile-feedback">
          {error}
        </p>
      )}
      {success && (
        <p role="status" className="profile-feedback">
          {success}
        </p>
      )}
      <section className="profile-panel">
        <h2>{ar ? 'التفضيلات' : 'Preferences'}</h2>
        <form
          onSubmit={(event) => {
            event.preventDefault()
            void perform(async () => {
              const result = await profileMutation(
                '/me/settings',
                settings,
                'PATCH',
              )
              setSettings(result.data.data)
              setLanguage(result.data.data.locale)
              setTheme(result.data.data.theme)
            })
          }}
        >
          <label>
            {ar ? 'اللغة' : 'Language'}
            <select
              value={settings.locale}
              onChange={(event) =>
                setSettings({
                  ...settings,
                  locale: event.target.value as Language,
                })
              }
            >
              <option value="ar">العربية</option>
              <option value="en">English</option>
            </select>
          </label>
          <label>
            {ar ? 'المظهر' : 'Theme'}
            <select
              value={settings.theme}
              onChange={(event) =>
                setSettings({ ...settings, theme: event.target.value as Theme })
              }
            >
              <option value="light">{ar ? 'فاتح' : 'Light'}</option>
              <option value="dark">{ar ? 'داكن' : 'Dark'}</option>
              <option value="system">{ar ? 'النظام' : 'System'}</option>
            </select>
          </label>
          <label>
            {ar ? 'المنطقة الزمنية' : 'Timezone'}
            <input
              required
              value={settings.timezone}
              onChange={(event) =>
                setSettings({ ...settings, timezone: event.target.value })
              }
            />
          </label>
          <label>
            {ar ? 'من يمكنه طلب مراسلتي' : 'Who may request messages'}
            <select
              value={settings.messaging_privacy}
              onChange={(event) =>
                setSettings({
                  ...settings,
                  messaging_privacy: event.target.value,
                })
              }
            >
              <option value="nobody">{ar ? 'لا أحد' : 'Nobody'}</option>
              <option value="followers" disabled={!profile.can_add_links}>
                {ar ? 'المتابعون' : 'Followers'}
              </option>
              <option value="everyone" disabled={!profile.can_add_links}>
                {ar ? 'الجميع' : 'Everyone'}
              </option>
            </select>
          </label>
          <p>
            {ar
              ? 'تُحفظ هذه التفضيلات؛ المراسلة تخضع لقيود العمر والتحقق ولن تتاح قبل مرحلتها.'
              : 'This preference is saved; messaging remains subject to age and verification rules and its future checkpoint.'}
          </p>
          {Object.keys(settings.notification_preferences).map((key) => (
            <label className="checkbox-row" key={key}>
              <input
                type="checkbox"
                checked={settings.notification_preferences[key]}
                disabled={key === 'security'}
                onChange={(event) =>
                  setSettings({
                    ...settings,
                    notification_preferences: {
                      ...settings.notification_preferences,
                      [key]: event.target.checked,
                    },
                  })
                }
              />
              {ar
                ? ({
                    security: 'الأمان (إلزامي)',
                    social: 'المجتمع',
                    messages: 'الرسائل',
                    reminders: 'التذكيرات',
                    marketing: 'التسويق',
                  }[key] ?? key)
                : key === 'security'
                  ? 'Security (required)'
                  : key}
            </label>
          ))}
          <button className="btn-tactile-green" disabled={busy}>
            {ar ? 'حفظ التفضيلات' : 'Save preferences'}
          </button>
        </form>
      </section>
      <section className="profile-panel">
        <h2>{ar ? 'الخصوصية' : 'Privacy'}</h2>
        <form
          onSubmit={(event) => {
            event.preventDefault()
            if (
              originalVisibility.current === 'public' &&
              profile.account_visibility === 'private' &&
              !window.confirm(
                ar
                  ? 'سيصبح المحتوى المشترك خاصاً ولن يُنشر تلقائياً عند إعادة الحساب إلى العام. هل تريد المتابعة؟'
                  : 'Shared trackers, entries and posts will become private. They will not be republished automatically. Continue?',
              )
            )
              return
            void perform(async () => {
              const result = await profileMutation(
                '/me/profile',
                {
                  account_visibility: profile.account_visibility,
                  profile_preferences: profile.profile_preferences,
                },
                'PATCH',
              )
              setProfile(result.data.data)
              originalVisibility.current = result.data.data.account_visibility
            })
          }}
        >
          <label>
            {ar ? 'ظهور الحساب' : 'Account visibility'}
            <select
              value={profile.account_visibility}
              onChange={(event) =>
                setProfile({
                  ...profile,
                  account_visibility: event.target.value as
                    | 'private'
                    | 'public',
                })
              }
            >
              <option value="private">{ar ? 'خاص' : 'Private'}</option>
              <option value="public" disabled={!profile.can_publish_profile}>
                {ar
                  ? 'عام (للبالغين المؤكد بريدهم)'
                  : 'Public (verified adults)'}
              </option>
            </select>
          </label>
          <p>
            {ar
              ? 'تغيير الخصوصية يخفي المحتوى دون حذفه. لا تُنشر الإدخالات الخاصة تلقائياً.'
              : 'Privacy changes hide content without deleting it. Private entries are never automatically published.'}
          </p>
          {['bio', 'occupation', 'country', 'city', 'links', 'interests'].map(
            (field) => (
              <label className="checkbox-row" key={field}>
                <input
                  type="checkbox"
                  checked={
                    profile.profile_preferences?.['show_' + field] ?? false
                  }
                  onChange={(event) =>
                    setProfile({
                      ...profile,
                      profile_preferences: {
                        ...profile.profile_preferences,
                        ['show_' + field]: event.target.checked,
                      },
                    })
                  }
                />
                {ar
                  ? 'مشاركة ' +
                    {
                      bio: 'النبذة',
                      occupation: 'المهنة',
                      country: 'الدولة',
                      city: 'المدينة',
                      links: 'الروابط',
                      interests: 'الاهتمامات',
                    }[field]
                  : 'Share ' + field}
              </label>
            ),
          )}
          <button className="btn-tactile-green" disabled={busy}>
            {ar ? 'حفظ الخصوصية' : 'Save privacy'}
          </button>
        </form>
      </section>
      <section className="profile-panel">
        <h2>
          {ar
            ? 'تأكيد الهوية للإجراءات الحساسة'
            : 'Confirm identity for sensitive actions'}
        </h2>
        <label>
          {ar ? 'كلمة المرور الحالية' : 'Current password'}
          <input
            type="password"
            autoComplete="current-password"
            value={password}
            onChange={(event) => setPassword(event.target.value)}
          />
        </label>
        <p>
          {ar
            ? 'إذا كان Google طريقة الدخول الوحيدة، أكد هويتك باستخدامه. التأكيد صالح لإجراء واحد خلال 5 دقائق.'
            : 'For Google-only accounts, confirm with Google. Google confirmation allows one action within 5 minutes.'}
        </p>
        <button
          className="btn-tactile-white"
          disabled={busy}
          onClick={() => void perform(() => googleProof('prove'))}
        >
          {ar ? 'تأكيد باستخدام Google' : 'Confirm with Google'}
        </button>
        <form
          onSubmit={(event) => {
            event.preventDefault()
            const form = new FormData(event.currentTarget)
            void perform(async () => {
              await profileMutation('/me/username', {
                username: form.get('username'),
                current_password: password,
              })
              window.dispatchEvent(new Event('user-profile-updated'))
              setRevision((value) => value + 1)
            })
          }}
        >
          <label>
            {ar ? 'اسم المستخدم الجديد' : 'New username'}
            <input
              name="username"
              required
              minLength={3}
              maxLength={24}
              pattern="[A-Za-z0-9._]{3,24}"
            />
          </label>
          <p>
            {ar
              ? 'مرة كل 30 يوماً، مع حجز الاسم القديم 90 يوماً.'
              : 'Change once every 30 days; the old username is reserved for 90 days.'}
          </p>
          <button className="btn-tactile-white" disabled={busy}>
            {ar ? 'تغيير اسم المستخدم' : 'Change username'}
          </button>
        </form>
      </section>
      <section className="profile-panel">
        <h2>{ar ? 'تصدير بياناتي مجاناً' : 'Free personal data export'}</h2>
        <p>
          {ar
            ? 'ملف ZIP خاص يتضمن JSON وCSV والوسائط المصرح بها، متاح 7 أيام. طلب روتيني واحد كل 7 أيام. الرسائل المصدرة هي رسائلك المؤلفة فقط.'
            : 'Private ZIP with JSON, CSV and authorized media, available for 7 days. One routine request every 7 days. Message export currently includes your authored messages only.'}
        </p>
        <form
          onSubmit={(event) => {
            event.preventDefault()
            const form = new FormData(event.currentTarget)
            void perform(async () => {
              await profileMutation('/me/exports', {
                selection: form.getAll('selection'),
                current_password: password,
              })
              setRevision((value) => value + 1)
            })
          }}
        >
          {[
            'account',
            'settings',
            'tracking',
            'community',
            'messages',
            'ai',
            'transactions',
            'media',
          ].map((key) => (
            <label className="checkbox-row" key={key}>
              <input
                name="selection"
                type="checkbox"
                value={key}
                defaultChecked={key === 'account' || key === 'settings'}
              />
              {ar
                ? {
                    account: 'الحساب',
                    settings: 'الإعدادات',
                    tracking: 'التقدم',
                    community: 'نشاط المجتمع',
                    messages: 'رسائلي المؤلفة',
                    ai: 'الرؤى',
                    transactions: 'مشترياتي',
                    media: 'الوسائط',
                  }[key]
                : key}
            </label>
          ))}
          <button className="btn-tactile-white" disabled={busy}>
            {ar ? 'طلب التصدير' : 'Request export'}
          </button>
        </form>
        <button
          className="btn-tactile-white"
          disabled={busy}
          onClick={() => setRevision((value) => value + 1)}
        >
          {ar ? 'تحديث الحالة' : 'Refresh status'}
        </button>
        {exports.map((record) => (
          <div className="export-row" key={record.id}>
            <span>
              #{record.id} · {record.status}
              {record.expires_at && (
                <>
                  {' '}
                  ·{' '}
                  <time>
                    {new Date(record.expires_at).toLocaleString(language)}
                  </time>
                </>
              )}
            </span>
            {record.status === 'completed' && (
              <button
                className="btn-tactile-white"
                disabled={busy}
                onClick={() =>
                  void perform(async () => {
                    const result = await profileMutation(
                      '/me/exports/' + record.id + '/download',
                      { current_password: password },
                      'POST',
                      'blob',
                    )
                    const url = URL.createObjectURL(result.data)
                    const link = document.createElement('a')
                    link.href = url
                    link.download = 'taqaddomi-personal-data.zip'
                    link.click()
                    setTimeout(() => URL.revokeObjectURL(url), 1000)
                  })
                }
              >
                {ar
                  ? 'تنزيل بعد تأكيد الهوية'
                  : 'Download after identity confirmation'}
              </button>
            )}
          </div>
        ))}
      </section>
      <section className="profile-panel">
        <h2>{ar ? 'حالة الحساب' : 'Account lifecycle'}</h2>
        <p>
          {ar
            ? `التعطيل قابل للتراجع. طلب الحذف يخفي الحساب فوراً ويلغي الجلسات، ويمكن إلغاؤه خلال ${settings.deletion_cancellation_days ?? 30} يوماً. الحذف النهائي معلّق لحين تحديد سياسة الاحتفاظ. صدّر بياناتك أولاً.`
            : `Deactivation is reversible. A deletion request hides the account and revokes sessions immediately; cancellation is available for ${settings.deletion_cancellation_days ?? 30} days. Permanent removal remains pending a defined retention policy. Export your data first.`}
        </p>
        {(['deactivate', 'delete'] as const).map((value) => (
          <button
            className="btn-tactile-white"
            key={value}
            disabled={busy}
            onClick={() => {
              setAction(value)
              dialog.current?.showModal()
            }}
          >
            {value === 'delete'
              ? ar
                ? 'طلب حذف الحساب'
                : 'Request account deletion'
              : ar
                ? 'تعطيل الحساب'
                : 'Deactivate account'}
          </button>
        ))}
      </section>
      <dialog
        ref={dialog}
        className="profile-editor-dialog"
        aria-labelledby="lifecycle-title"
      >
        <form
          onSubmit={(event) => {
            event.preventDefault()
            const form = new FormData(event.currentTarget)
            void perform(async () => {
              await profileMutation('/me/lifecycle', {
                action,
                confirmation: form.get('confirmation'),
                acknowledged: form.has('acknowledged'),
                current_password: password,
              })
              dialog.current?.close()
              signedOut()
            })
          }}
        >
          <h2 id="lifecycle-title">
            {ar
              ? 'تأكيد تغيير حالة الحساب'
              : 'Confirm account lifecycle change'}
          </h2>
          <p>
            {ar
              ? 'سيُخفى الحساب وتُلغى جلسات الدخول. الحذف النهائي معلّق.'
              : 'Your account will be hidden and login sessions revoked. Permanent deletion is pending.'}
          </p>
          {error && <p role="alert">{error}</p>}
          <label>
            {ar ? 'اكتب عبارة التأكيد' : 'Type confirmation'}:{' '}
            {action === 'delete' ? 'DELETE' : 'DEACTIVATE'}
            <input name="confirmation" required />
          </label>
          <label className="checkbox-row">
            <input type="checkbox" name="acknowledged" required />
            {ar
              ? 'أفهم النتائج وفرصة التصدير وسياسة الحذف المعلّق.'
              : 'I understand the consequences, export opportunity and pending deletion policy.'}
          </label>
          <div className="editor-actions">
            <button
              type="button"
              className="btn-tactile-white"
              onClick={() => dialog.current?.close()}
            >
              {ar ? 'إلغاء' : 'Cancel'}
            </button>
            <button className="btn-tactile-green" disabled={busy}>
              {ar ? 'تأكيد' : 'Confirm'}
            </button>
          </div>
        </form>
      </dialog>
    </div>
  )
}
