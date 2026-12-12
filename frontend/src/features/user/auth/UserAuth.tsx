import { useEffect, useState } from 'react'
import { Link, Navigate, Route, Routes, useLocation } from 'react-router'
import axios from 'axios'
import { usePreferences } from '@/providers/preferences-context'
import './user-auth.css'
import '@fontsource-variable/plus-jakarta-sans'
import { userApi as api, userMutation as mutate } from './user-api'
import { validNewPassword, passwordRequirements } from './password-policy'
import { RecoveryPage, VerificationBanner } from './UserRecovery'

type User = { id: number; full_name: string; username: string; email: string; email_verified: boolean }
const en = {
  login: 'Welcome back', register: 'Create an account', intro: 'Start building daily habits that stick.',
  full_name: 'Full name', username: 'Username', email: 'Email address', identity: 'Email or username', date_of_birth: 'Date of birth',
  password: 'Password', password_confirmation: 'Confirm password', remember: 'Remember me', submitLogin: 'Log in', submitRegister: 'Create account',
  switchLogin: 'Already have an account? Log in', switchRegister: 'New here? Create an account', busy: 'Please wait…',
  policy: passwordRequirements.en,
  age: 'You must be at least 13. New accounts are private.', error: 'Please check your details and try again.',
  unavailable: 'Sign-in service is temporarily unavailable. Please try again.', logout: 'Log out', retry: 'Try again',
  validation: 'Check the required fields, password requirements and confirmation.', private: 'You are signed in. This is a temporary account screen; dashboard, tracking and profile pages have not been implemented yet.',
}
const ar: typeof en = {
  login: 'مرحبًا بعودتك', register: 'إنشاء حساب', intro: 'ابدأ بناء عادات يومية تدوم.', full_name: 'الاسم الكامل', username: 'اسم المستخدم',
  email: 'البريد الإلكتروني', identity: 'البريد الإلكتروني أو اسم المستخدم', date_of_birth: 'تاريخ الميلاد', password: 'كلمة المرور',
  password_confirmation: 'تأكيد كلمة المرور', remember: 'تذكرني', submitLogin: 'تسجيل الدخول', submitRegister: 'إنشاء حساب',
  switchLogin: 'لديك حساب؟ سجل الدخول', switchRegister: 'مستخدم جديد؟ أنشئ حسابًا', busy: 'يرجى الانتظار…',
  policy: passwordRequirements.ar,
  age: 'يجب ألا يقل عمرك عن 13 عامًا. الحسابات الجديدة خاصة.', error: 'تحقق من بياناتك وحاول مجددًا.',
  unavailable: 'الخدمة غير متاحة مؤقتًا. يرجى المحاولة مجددًا.', logout: 'تسجيل الخروج', retry: 'إعادة المحاولة',
  validation: 'راجع الحقول المطلوبة وشروط كلمة المرور وتأكيدها.', private: 'أنت مسجّل الدخول. هذه شاشة حساب مؤقتة؛ صفحات لوحة المستخدم والتتبع والملف الشخصي لم تُنفّذ بعد.',
}
export function UserAuth() {
  const { pathname } = useLocation()
  const publicRecovery = ['/forgot-password', '/reset-password', '/verify-email'].includes(pathname)
  const { language, setLanguage, theme, setTheme } = usePreferences(), m = language === 'ar' ? ar : en
  const [user, setUser] = useState<User | null>(null), [loading, setLoading] = useState(true), [unavailable, setUnavailable] = useState(false)
  const [revision, setRevision] = useState(0)
  useEffect(() => {
    const controller = new AbortController()
    api.get('/me', { signal: controller.signal }).then(response => setUser(response.data.data)).catch(error => {
      if (!controller.signal.aborted && error.response?.status !== 401) setUnavailable(true)
    }).finally(() => { if (!controller.signal.aborted) setLoading(false) })
    return () => controller.abort()
  }, [revision])
  return <div className="user-auth-root">
    <header className="user-public-header"><Link to="/login" className="user-wordmark">Taqaddomi</Link><nav aria-label={language === 'ar' ? 'المظهر واللغة' : 'Appearance and language'}>
      <button onClick={() => setLanguage(language === 'ar' ? 'en' : 'ar')}>{language === 'ar' ? 'English' : 'العربية'}</button>
      <button onClick={() => setTheme(theme === 'light' ? 'dark' : theme === 'dark' ? 'system' : 'light')}>{theme === 'light' ? '☀' : theme === 'dark' ? '☾' : '◐'}<span className="sr-only">{theme}</span></button>
    </nav></header>
    <main className="user-auth-main">{loading ? <p role="status">{m.busy}</p> : unavailable && !publicRecovery ? <div role="alert"><p>{m.unavailable}</p><button onClick={() => { setLoading(true); setUnavailable(false); setRevision(v => v + 1) }}>{m.retry}</button></div> : <Routes>
      <Route path="forgot-password" element={<RecoveryPage mode="forgot" />} />
      <Route path="reset-password" element={<RecoveryPage mode="reset" resetComplete={email => { if (user?.email.toLowerCase() === email.toLowerCase()) setUser(null); setUnavailable(false) }} />} />
      <Route path="verify-email" element={<RecoveryPage mode="verify" />} />
      <Route path="change-password" element={user ? <RecoveryPage mode="change" /> : <Navigate to="/login" replace />} />
      <Route path="login" element={user ? <Navigate to="/app" replace /> : <AuthForm key="login" register={false} saved={setUser} />} />
      <Route path="register" element={user ? <Navigate to="/app" replace /> : <AuthForm key="register" register saved={setUser} />} />
      <Route path="app" element={user ? <UserHome user={user} loggedOut={() => setUser(null)} /> : <Navigate to="/login" replace />} />
      <Route path="*" element={<Navigate to={user ? '/app' : '/login'} replace />} />
    </Routes>}</main><footer className="user-public-footer">Taqaddomi · {language === 'ar' ? 'خطوة صغيرة كل يوم' : 'A little progress every day'}</footer>
  </div>
}
function AuthForm({ register, saved }: { register: boolean; saved: (user: User) => void }) {
  const { language } = usePreferences(), m = language === 'ar' ? ar : en
  const [busy, setBusy] = useState(false), [error, setError] = useState(''), [fields, setFields] = useState<Record<string, string[]>>({})
  const inputs = register ? ['full_name', 'username', 'email', 'date_of_birth', 'password', 'password_confirmation'] as const : ['identity', 'password'] as const
  const [today] = useState(() => new Date().toISOString().slice(0, 10))
  const ageLimit = String(Number(today.slice(0, 4)) - 13) + today.slice(4)
  return <section className="user-auth-card"><h1>{register ? m.register : m.login}</h1><p className="user-auth-intro">{m.intro}</p>
    <form onSubmit={async event => {
      event.preventDefault(); if (busy) return
      const form = new FormData(event.currentTarget), data = Object.fromEntries(form.entries())
      const password = String(data.password)
      if (register && !validNewPassword(password, String(data.password_confirmation))) { setError(m.validation); return }
      setBusy(true); setError(''); setFields({})
      try { const result = await mutate(register ? '/register' : '/login', { ...data, remember: form.has('remember') }); saved(result.data.data) }
      catch (failure) { if (axios.isAxiosError(failure)) { setFields(failure.response?.data.errors ?? {}); setError(failure.response?.status === 503 ? m.unavailable : m.error) } else setError(m.unavailable) }
      finally { setBusy(false) }
    }}>
      {error && <p role="alert" className="user-form-error">{error}</p>}
      {inputs.map(name => <div className="user-form-field" key={name}><label htmlFor={'user-' + name}>{m[name]}</label><input id={'user-' + name} name={name} required disabled={busy}
        type={name.includes('password') ? 'password' : name === 'date_of_birth' ? 'date' : name === 'email' ? 'email' : 'text'}
        autoComplete={name.includes('password') ? register ? 'new-password' : 'current-password' : name === 'identity' || name === 'username' ? 'username' : name === 'full_name' ? 'name' : name === 'date_of_birth' ? 'bday' : 'email'}
        minLength={name === 'full_name' ? 2 : name === 'username' ? 3 : undefined} pattern={name === 'username' ? '[a-zA-Z0-9._]{3,24}' : undefined}
        max={name === 'date_of_birth' ? ageLimit : undefined}
        maxLength={name.includes('password') ? undefined : name === 'full_name' ? 80 : name === 'username' ? 24 : 254}
        aria-invalid={!!fields[name]} aria-describedby={fields[name] ? 'user-' + name + '-error' : name === 'password' && register ? 'user-password-policy' : undefined} />
        {fields[name] && <p id={'user-' + name + '-error'} className="user-form-error">{language === 'ar' ? m.validation : fields[name].join(' ')}</p>}
      </div>)}
      {register ? <><p id="user-password-policy" className="user-password-policy">{m.policy}</p><p>{m.age}</p></> : <label className="user-remember"><input type="checkbox" name="remember" disabled={busy} />{m.remember}</label>}
      <button className="user-tactile-primary" disabled={busy} type="submit">{busy ? m.busy : register ? m.submitRegister : m.submitLogin}</button>
    </form><p className="user-auth-switch"><Link to={register ? '/login' : '/register'}>{register ? m.switchLogin : m.switchRegister}</Link></p>
    {!register && <p className="user-auth-switch"><Link to="/forgot-password">{language === 'ar' ? 'نسيت كلمة المرور؟' : 'Forgot password?'}</Link></p>}
  </section>
}
function UserHome({ user, loggedOut }: { user: User; loggedOut: () => void }) {
  const { language } = usePreferences(), m = language === 'ar' ? ar : en, [busy, setBusy] = useState(false), [error, setError] = useState('')
  return <section className="user-auth-card"><h1>{user.full_name}</h1><VerificationBanner /><p>{m.private}</p><p className="user-auth-switch"><Link to="/change-password">{language === 'ar' ? 'تغيير كلمة المرور' : 'Change password'}</Link></p>{error && <p role="alert">{error}</p>}<button className="user-tactile-primary" disabled={busy} onClick={async () => { setBusy(true); try { await mutate('/logout'); loggedOut() } catch { setError(m.unavailable) } finally { setBusy(false) } }}>{m.logout}</button></section>
}
