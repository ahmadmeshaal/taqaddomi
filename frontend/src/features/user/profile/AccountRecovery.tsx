import { useEffect, useState } from 'react'
import { Link } from 'react-router'
import { usePreferences } from '@/providers/preferences-context'
import { profileApi, profileMutation, googleProof } from './profile-api'

export function AccountRecovery() {
  const { language } = usePreferences(),
    ar = language === 'ar'
  const [status, setStatus] = useState<{
      status: string
      cancellation_deadline: string | null
      visibility: string
      can_restore: boolean
    } | null>(null),
    [error, setError] = useState(''),
    [busy, setBusy] = useState(false),
    [done, setDone] = useState(false)
  useEffect(() => {
    const controller = new AbortController()
    profileApi
      .get('/lifecycle/status', { signal: controller.signal })
      .then((result) => setStatus(result.data.data))
      .catch(() => {})
    return () => controller.abort()
  }, [])
  return (
    <section className="user-auth-card account-recovery-card">
      <h1>{ar ? 'استعادة حالة الحساب' : 'Restore account access'}</h1>
      <p className="user-auth-intro">
        {ar
          ? 'أكد هويتك ثم اختر إعادة التفعيل أو إلغاء طلب الحذف ضمن المهلة. الحذف النهائي معلّق لحين تحديد سياسة الاحتفاظ.'
          : 'Confirm your identity, then explicitly reactivate or cancel deletion within the grace period. Permanent removal is pending a defined retention policy.'}
      </p>
      {error && (
        <p role="alert" className="user-form-error">
          {error}
        </p>
      )}
      {done ? (
        <p role="status">
          {ar
            ? 'استُعيد الحساب كحساب خاص. سجل الدخول مجدداً.'
            : 'Account restored as private. Sign in again.'}
        </p>
      ) : status ? (
        <form
          onSubmit={async (event) => {
            event.preventDefault()
            if (busy) return
            setBusy(true)
            setError('')
            try {
              await profileMutation('/lifecycle/restore', {
                confirmation:
                  status.status === 'deactivated'
                    ? 'REACTIVATE'
                    : 'CANCEL DELETION',
                reviewed_visibility: new FormData(event.currentTarget).has(
                  'reviewed',
                ),
              })
              setDone(true)
            } catch {
              setError(
                ar
                  ? 'تعذرت الاستعادة. قد تكون المهلة منتهية أو توجد قيود إدارية.'
                  : 'Restore failed. The grace period may have ended or administrative restrictions may apply.',
              )
            } finally {
              setBusy(false)
            }
          }}
        >
          <p>
            {ar ? 'الحالة' : 'Status'}: {status.status}
          </p>
          {status.cancellation_deadline && (
            <p>
              {ar ? 'موعد انتهاء الإلغاء' : 'Cancellation deadline'}:{' '}
              <time>
                {new Date(status.cancellation_deadline).toLocaleString(
                  language,
                )}
              </time>
            </p>
          )}
          <label>
            <input type="checkbox" name="reviewed" required />
            {ar
              ? 'راجعت إعدادات الظهور وأوافق على الاستعادة كحساب خاص. لا تُستعاد الاشتراكات أو التذكيرات تلقائياً.'
              : 'I reviewed visibility and confirm restoring as private. Subscriptions and reminders are not automatically restarted.'}
          </label>
          <button
            className="user-tactile-primary"
            disabled={busy || status.can_restore === false}
          >
            {status.status === 'deactivated'
              ? ar
                ? 'تأكيد إعادة التفعيل'
                : 'Confirm reactivation'
              : ar
                ? 'تأكيد إلغاء الحذف'
                : 'Confirm cancellation'}
          </button>
        </form>
      ) : (
        <>
          <form
            onSubmit={async (event) => {
              event.preventDefault()
              if (busy) return
              setBusy(true)
              setError('')
              try {
                const result = await profileMutation(
                  '/lifecycle/prove',
                  Object.fromEntries(new FormData(event.currentTarget)),
                )
                setStatus(result.data.data)
              } catch {
                setError(
                  ar
                    ? 'تعذر تأكيد الحساب. راجع بيانات الدخول.'
                    : 'Account could not be confirmed. Check your credentials.',
                )
              } finally {
                setBusy(false)
              }
            }}
          >
            <div className="user-form-field">
              <label htmlFor="restore-identity">
                {ar ? 'البريد أو اسم المستخدم' : 'Email or username'}
              </label>
              <input
                id="restore-identity"
                name="identity"
                required
                autoComplete="username"
              />
            </div>
            <div className="user-form-field">
              <label htmlFor="restore-password">
                {ar ? 'كلمة المرور' : 'Password'}
              </label>
              <input
                id="restore-password"
                name="password"
                type="password"
                required
                autoComplete="current-password"
              />
            </div>
            <button className="user-tactile-primary" disabled={busy}>
              {ar ? 'تأكيد الهوية' : 'Confirm identity'}
            </button>
          </form>
          <button
            className="tactile-button-white user-security-action"
            disabled={busy}
            onClick={async () => {
              setBusy(true)
              try {
                await googleProof('recover')
              } catch {
                setError(ar ? 'تعذر بدء Google.' : 'Google could not start.')
                setBusy(false)
              }
            }}
          >
            {ar ? 'التأكيد باستخدام Google' : 'Confirm with Google'}
          </button>
        </>
      )}
      <p className="user-auth-switch">
        <Link to="/login">{ar ? 'تسجيل الدخول' : 'Sign in'}</Link> ·{' '}
        <Link to="/forgot-password">
          {ar ? 'استعادة كلمة المرور' : 'Password recovery'}
        </Link>
      </p>
    </section>
  )
}
