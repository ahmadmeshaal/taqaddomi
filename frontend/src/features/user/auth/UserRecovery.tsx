import { useEffect, useState } from 'react'
import { Link } from 'react-router'
import { usePreferences } from '@/providers/preferences-context'
import { userApi, userMutation } from './user-api'
import { passwordRequirements, validNewPassword } from './password-policy'
import axios from 'axios'

export function VerificationBanner() {
  const { language } = usePreferences(), ar = language === 'ar'
  const [verified, setVerified] = useState<boolean | null>(null), [remaining, setRemaining] = useState(0), [busy, setBusy] = useState(false), [error, setError] = useState(false)
  useEffect(() => {
    const controller = new AbortController()
    userApi.get('/verification-status', { signal: controller.signal }).then(response => { setVerified(response.data.data.verified); setRemaining(response.data.data.resend_after) }).catch(() => { if (!controller.signal.aborted) setError(true) })
    return () => controller.abort()
  }, [])
  useEffect(() => { if (remaining <= 0) return; const timer = setTimeout(() => setRemaining(value => value - 1), 1000); return () => clearTimeout(timer) }, [remaining])
  if (verified) return null
  return <aside className="user-password-policy"><p>{ar ? 'يمكنك استخدام حسابك الآن. يلزم تأكيد البريد فقط قبل النشر أو التعليق أو إرسال الرسائل.' : 'You can use your account now. Verify your email before publishing, commenting or sending messages.'}</p>
    {error && <p role="alert">{ar ? 'تعذر إرسال الطلب. حاول لاحقًا.' : 'Request unavailable. Please try later.'}</p>}
    <button disabled={busy || remaining > 0} onClick={async () => {
      setBusy(true); setError(false)
      try { const result = await userMutation('/verification-resend'); setRemaining(result.data.data.resend_after); if (!result.data.data.submitted) setVerified(true) }
      catch { setError(true) } finally { setBusy(false) }
    }}>{remaining > 0 ? `${remaining}s` : ar ? 'إرسال رابط التحقق' : 'Send verification link'}</button>
  </aside>
}

export function RecoveryPage({ mode, resetComplete }: { mode: 'forgot' | 'reset' | 'verify' | 'change'; resetComplete?: (email: string) => void }) {
  const { language } = usePreferences(), ar = language === 'ar'
  const [link] = useState(() => Object.fromEntries(new URLSearchParams(location.hash.slice(1))))
  const [state, setState] = useState<'ready' | 'checking' | 'invalid' | 'done'>(mode === 'reset' ? 'checking' : 'ready')
  const [busy, setBusy] = useState(false), [error, setError] = useState('')
  useEffect(() => { if (location.hash) history.replaceState(null, '', location.pathname + location.search) }, [])
  useEffect(() => {
    if (mode !== 'reset') return
    let current = true
    userMutation('/reset-password/validate', link).then(response => { if (current) setState(response.data.data.valid ? 'ready' : 'invalid') }).catch(() => { if (current) setState('invalid') })
    return () => { current = false }
  }, [link, mode])
  const title = mode === 'forgot' ? ar ? 'نسيت كلمة المرور' : 'Forgot password' : mode === 'reset' ? ar ? 'إعادة تعيين كلمة المرور' : 'Reset password' : mode === 'verify' ? ar ? 'تأكيد البريد الإلكتروني' : 'Verify email' : ar ? 'تغيير كلمة المرور' : 'Change password'
  const introduction = mode === 'forgot' ? ar ? 'أدخل بريد حسابك للعودة إلى تقدمك.' : 'Enter your account email to get back to your progress.' : mode === 'verify' ? ar ? 'أكد بريدك الإلكتروني لإكمال الخطوة التالية.' : 'Confirm your email to take the next step.' : ar ? 'اختر كلمة مرور جديدة وآمنة لحسابك.' : 'Choose a new, secure password for your account.'
  const passwordForm = mode === 'reset' || mode === 'change'
  return <section className="user-auth-card"><h1>{title}</h1><p className="user-auth-intro">{introduction}</p>
    {state === 'checking' ? <p role="status">{ar ? 'جارٍ التحقق…' : 'Checking link…'}</p> : state === 'invalid' ? <p role="alert">{ar ? 'الرابط غير صالح أو منتهي أو مستخدم مسبقًا.' : 'This link is invalid, expired or already used.'}</p> : state === 'done' ? <p role="status">{mode === 'forgot' ? ar ? 'إذا كان الحساب مؤهلًا وخدمة البريد متاحة فسيتم تقديم رسالة استعادة. لا يؤكد هذا وصول البريد.' : 'If eligible and mail is available, a reset email will be submitted. This does not confirm delivery.' : ar ? 'اكتملت العملية بنجاح.' : 'Completed successfully.'}</p> : <form onSubmit={async event => {
      event.preventDefault(); if (busy) return
      const data = Object.fromEntries(new FormData(event.currentTarget).entries())
      if (passwordForm && !validNewPassword(String(data.password), String(data.password_confirmation))) { setError(passwordRequirements[language]); return }
      setBusy(true); setError('')
      try {
        const path = { forgot: '/forgot-password', reset: '/reset-password', verify: '/verify-email', change: '/change-password' }[mode]
        await userMutation(path, { ...link, ...data })
        setState('done'); if (mode === 'reset') resetComplete?.(link.email ?? '')
      } catch (failure) { if (mode === 'verify' && axios.isAxiosError(failure) && failure.response?.status === 422) setState('invalid'); setError(ar ? 'تعذر إكمال الطلب. تحقق من البيانات أو اطلب رابطًا جديدًا، وقد يلزم الانتظار قبل المحاولة.' : 'Unable to complete the request. Check your details or request a new link; you may need to wait before retrying.') }
      finally { setBusy(false) }
    }}>
      {error && <p role="alert" className="user-form-error">{error}</p>}
      {mode === 'forgot' && <div className="user-form-field"><label htmlFor="recovery-email">{ar ? 'البريد الإلكتروني' : 'Email address'}</label><input id="recovery-email" type="email" name="email" required maxLength={254} autoComplete="email" disabled={busy} /></div>}
      {mode === 'change' && <div className="user-form-field"><label htmlFor="current-password">{ar ? 'كلمة المرور الحالية' : 'Current password'}</label><input id="current-password" type="password" name="current_password" required autoComplete="current-password" disabled={busy} /></div>}
      {passwordForm && <>{['password', 'password_confirmation'].map((name, index) => <div className="user-form-field" key={name}><label htmlFor={'recovery-' + name}>{index === 0 ? ar ? 'كلمة المرور الجديدة' : 'New password' : ar ? 'تأكيد كلمة المرور' : 'Confirm password'}</label><input id={'recovery-' + name} name={name} type="password" required disabled={busy} autoComplete="new-password" aria-describedby="recovery-policy" /></div>)}<p className="user-password-policy" id="recovery-policy">{passwordRequirements[language]}</p></>}
      <button className="user-tactile-primary" type="submit" disabled={busy}>{busy ? ar ? 'يرجى الانتظار…' : 'Please wait…' : mode === 'verify' ? ar ? 'تأكيد البريد' : 'Confirm email' : ar ? 'إرسال' : 'Submit'}</button>
    </form>}
    <p className="user-auth-switch"><Link to={state === 'invalid' ? mode === 'verify' ? '/app' : '/forgot-password' : '/login'}>{ar ? 'العودة أو طلب رابط جديد' : 'Back or request a new link'}</Link></p>
  </section>
}
