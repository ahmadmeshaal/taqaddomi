import { useEffect, useState } from 'react'
import { Link } from 'react-router'
import axios from 'axios'
import { usePreferences } from '@/providers/preferences-context'
import { userApi, userMutation } from './user-api'

export function GoogleError() {
  const { language } = usePreferences(), ar = language === 'ar'
  return <section className="user-auth-card"><h1>{ar ? 'تعذر تسجيل Google' : 'Google sign-in incomplete'}</h1><p className="user-auth-intro">{ar ? 'قد يكون الطلب منتهيًا أو الحساب مرتبطًا بطريقة دخول أخرى. أعد المحاولة، أو ادخل بالطريقة الحالية ثم اربط Google من أمان الحساب.' : 'The request may have expired or the account may use another sign-in method. Try again, or sign in with your existing method and connect Google in account security.'}</p><p className="user-auth-switch"><Link to="/login">{ar ? 'العودة لتسجيل الدخول' : 'Back to login'}</Link> · <Link to="/account/recover">{ar ? 'إعادة التفعيل أو إلغاء الحذف' : 'Reactivate or cancel deletion'}</Link></p></section>
}

export function GoogleComplete() {
  const { language } = usePreferences(), ar = language === 'ar'
  const [profile, setProfile] = useState<{ full_name: string; email: string } | null>(null)
  const [error, setError] = useState(''), [fields, setFields] = useState<Record<string, string[]>>({}), [busy, setBusy] = useState(false)
  useEffect(() => {
    const controller = new AbortController()
    userApi.get('/google/pending', { signal: controller.signal }).then(result => setProfile(result.data.data)).catch(() => {
      if (!controller.signal.aborted) setError(ar ? 'انتهى طلب التسجيل. ابدأ تسجيل Google مجددًا.' : 'This registration request expired. Start Google sign-in again.')
    })
    return () => controller.abort()
  }, [ar])
  const [today] = useState(() => new Date().toISOString().slice(0, 10))
  const ageLimit = String(Number(today.slice(0, 4)) - 13) + today.slice(4)
  return <section className="user-auth-card"><h1>{ar ? 'أكمل حسابك' : 'Complete your account'}</h1><p className="user-auth-intro">{ar ? 'اختر اسم المستخدم وتاريخ الميلاد. يجب ألا يقل عمرك عن 13 عامًا. حسابك خاص افتراضيًا.' : 'Choose your username and date of birth. You must be at least 13. Your account is private by default.'}</p>
    {error && <p role="alert" className="user-form-error">{error}</p>}{!profile && !error && <p role="status">{ar ? 'جارٍ التحميل…' : 'Loading…'}</p>}
    {profile && <form onSubmit={async event => {
      event.preventDefault(); if (busy) return
      const data = Object.fromEntries(new FormData(event.currentTarget)); setBusy(true); setError(''); setFields({})
      try { await userMutation('/google/complete', data); location.assign('/app/onboarding') }
      catch (failure) {
        setFields(axios.isAxiosError(failure) ? failure.response?.data.errors ?? {} : {})
        setError(ar ? 'راجع بياناتك. إن انتهى الطلب، ابدأ تسجيل Google مجددًا.' : 'Check your details. If the request expired, start Google sign-in again.'); setBusy(false)
      }
    }}><div className="user-form-field"><label htmlFor="google-email">{ar ? 'البريد الإلكتروني' : 'Email address'}</label><input id="google-email" value={profile.email} readOnly /></div>
      {(['full_name', 'username', 'date_of_birth'] as const).map(name => <div className="user-form-field" key={name}><label htmlFor={'google-' + name}>{ar ? { full_name: 'الاسم الكامل', username: 'اسم المستخدم', date_of_birth: 'تاريخ الميلاد' }[name] : { full_name: 'Full Name', username: 'Username', date_of_birth: 'Date of birth' }[name]}</label><input id={'google-' + name} name={name} required disabled={busy} type={name === 'date_of_birth' ? 'date' : 'text'} defaultValue={name === 'full_name' ? profile.full_name : undefined} autoComplete={name === 'full_name' ? 'name' : name === 'username' ? 'username' : 'bday'} maxLength={name === 'full_name' ? 80 : name === 'username' ? 24 : undefined} minLength={name === 'full_name' ? 2 : name === 'username' ? 3 : undefined} pattern={name === 'username' ? '[a-zA-Z0-9._]{3,24}' : undefined} max={name === 'date_of_birth' ? ageLimit : undefined} aria-invalid={!!fields[name]} aria-describedby={fields[name] ? 'google-' + name + '-error' : undefined} />{fields[name] && <p id={'google-' + name + '-error'} className="user-form-error">{ar ? 'راجع هذا الحقل.' : fields[name].join(' ')}</p>}</div>)}
      <button className="user-tactile-primary" disabled={busy}>{busy ? ar ? 'يرجى الانتظار…' : 'Please wait…' : ar ? 'إنشاء حساب' : 'Create Account'}</button></form>}
    <p className="user-auth-switch"><Link to="/login">{ar ? 'العودة لتسجيل الدخول' : 'Back to login'}</Link></p>
  </section>
}

type DeviceSession = { id: string; device: string; is_current: boolean; last_active_at: string; expires_at: string; remembered: boolean }
type Connection = { connected: boolean; has_password: boolean }
export function AccountSecurity({ signedOut }: { signedOut: () => void }) {
  const { language } = usePreferences(), ar = language === 'ar'
  const [connection, setConnection] = useState<Connection | null>(null), [sessions, setSessions] = useState<DeviceSession[]>([])
  const [loading, setLoading] = useState(true), [error, setError] = useState(''), [busy, setBusy] = useState(false), [revision, setRevision] = useState(0)
  const [success, setSuccess] = useState<'revoked' | 'disconnected' | ''>('')
  const successMessage = success === 'revoked' ? ar ? 'أُلغيت الجلسات المحددة.' : 'Selected sessions revoked.' : ar ? 'أُلغي ربط Google والجلسات الأخرى.' : 'Google disconnected and other sessions revoked.'
  useEffect(() => {
    const controller = new AbortController()
    Promise.all([userApi.get('/google/connection', { signal: controller.signal }), userApi.get('/sessions', { signal: controller.signal })]).then(([google, devices]) => { setConnection(google.data.data); setSessions(devices.data.data.items) }).catch(failure => {
      if (!controller.signal.aborted) { if (axios.isAxiosError(failure) && failure.response?.status === 401) signedOut(); else setError(ar ? 'تعذر تحميل أمان الحساب. حاول مجددًا.' : 'Account security could not load. Please try again.') }
    }).finally(() => { if (!controller.signal.aborted) setLoading(false) })
    return () => controller.abort()
  }, [ar, revision, signedOut])
  function refresh() { setLoading(true); setRevision(value => value + 1) }
  async function revoke(id?: string) {
    if (busy) return
    setBusy(true); setError(''); setSuccess('')
    try {
      const result = await userMutation(id ? `/sessions/${id}/revoke` : '/sessions/revoke-others')
      if (result.data.data?.signed_out) signedOut()
      else { refresh(); setSuccess('revoked') }
    } catch { setError(ar ? 'تعذر إلغاء الجلسة. حدّث القائمة وحاول مجددًا.' : 'Session revocation failed. Refresh the list and try again.') }
    finally { setBusy(false) }
  }
  const format = (date: string) => new Intl.DateTimeFormat(ar ? 'ar' : 'en', { dateStyle: 'medium', timeStyle: 'short' }).format(new Date(date))
  return <section className="user-auth-card user-security-card"><h1>{ar ? 'أمان الحساب' : 'Account security'}</h1><p className="user-auth-intro">{ar ? 'طرق الدخول والأجهزة المتصلة بحسابك.' : 'Manage your sign-in methods and connected devices.'}</p>
    {error && <p role="alert" className="user-form-error">{error}</p>}{success && <p role="status" className="demo-login-note">{successMessage}</p>}
    {loading ? <p role="status">{ar ? 'جارٍ التحميل…' : 'Loading…'}</p> : !connection ? <button className="user-tactile-primary" onClick={() => { setError(''); setRevision(value => value + 1) }}>{ar ? 'حاول مجددًا' : 'Try again'}</button> : <>
      <section className="user-security-section"><h2>{ar ? 'حساب Google' : 'Google account'}</h2><p>{connection.connected ? ar ? 'مرتبط بحسابك.' : 'Connected to your account.' : ar ? 'غير مرتبط.' : 'Not connected.'}</p>
        {!connection.has_password ? <p>{ar ? 'Google هو طريقة دخولك الوحيدة. أنشئ كلمة مرور عبر رابط الاستعادة قبل إلغاء الربط.' : 'Google is your only sign-in method. Establish a password through recovery before disconnecting.'} <Link to="/forgot-password">{ar ? 'إنشاء كلمة مرور' : 'Set a password'}</Link></p> : <form onSubmit={async event => {
          event.preventDefault(); if (busy) return
          const form = event.currentTarget, password = String(new FormData(form).get('current_password'))
          setBusy(true); setError(''); setSuccess('')
          try {
            if (connection.connected) { await userMutation('/google/disconnect', { current_password: password }); form.reset(); setRevision(value => value + 1); setSuccess('disconnected') }
            else {
              const result = await userMutation('/google/redirect', { intent: 'link', current_password: password })
              const url = new URL(result.data.data.url)
              if (url.protocol !== 'https:' || url.hostname !== 'accounts.google.com') throw new Error('Invalid authorization destination')
              form.reset(); location.assign(url.href)
            }
          } catch { setError(ar ? 'تعذر تحديث الربط. تحقق من كلمة المرور وحالة الحساب وحاول مجددًا.' : 'Connection update failed. Check your password and account state, then try again.') }
          finally { setBusy(false) }
        }}><div className="user-form-field"><label htmlFor="google-current-password">{ar ? 'كلمة المرور الحالية' : 'Current password'}</label><input id="google-current-password" name="current_password" type="password" autoComplete="current-password" required disabled={busy} /></div><button className="user-tactile-primary" disabled={busy}>{connection.connected ? ar ? 'إلغاء ربط Google' : 'Disconnect Google' : ar ? 'ربط Google' : 'Connect Google'}</button></form>}
      </section>
      <section className="user-security-section"><h2>{ar ? 'الجلسات النشطة' : 'Active sessions'}</h2><p>{ar ? 'تنتهي الجلسة بعد 24 ساعة من الخمول أو 7 أيام كحد أقصى. تذكّر الدخول متاح لمدة 30 يومًا على هذا الجهاز.' : 'Sessions expire after 24 hours idle or 7 days total. Remember Me lasts 30 days on this device.'}</p>
        {!sessions.length && <p>{ar ? 'لا توجد جلسات نشطة.' : 'No active sessions.'}</p>}<ul>{sessions.map(session => <li key={session.id}><div><strong>{session.device}</strong>{session.is_current && <span> · {ar ? 'هذا الجهاز' : 'This device'}</span>}<p>{ar ? 'آخر نشاط: ' : 'Last active: '}<time dateTime={session.last_active_at}>{format(session.last_active_at)}</time></p><p>{ar ? 'تنتهي: ' : 'Expires: '}<time dateTime={session.expires_at}>{format(session.expires_at)}</time></p>{session.remembered && <p>{ar ? 'تذكّر الدخول مفعّل' : 'Remember Me enabled'}</p>}</div>{!session.is_current && <button className="tactile-button-white user-security-action" disabled={busy} onClick={() => void revoke(session.id)}>{ar ? 'إلغاء الجلسة' : 'Revoke session'}</button>}</li>)}</ul>
        {sessions.some(session => !session.is_current) && <button className="tactile-button-white user-security-action" disabled={busy} onClick={() => void revoke()}>{ar ? 'إلغاء جميع الجلسات الأخرى' : 'Revoke all other sessions'}</button>}
      </section></>}
    <p className="user-auth-switch"><Link to="/app">{ar ? 'العودة إلى الحساب' : 'Back to account'}</Link></p>
  </section>
}
