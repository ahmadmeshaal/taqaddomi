import { useCallback, useEffect, useState } from 'react'
import { Link, Navigate, Route, Routes, useLocation, useNavigate } from 'react-router'
import axios from 'axios'
import { usePreferences } from '@/providers/preferences-context'
import './user-auth.css'
import '@fontsource-variable/plus-jakarta-sans'
import 'material-symbols/outlined.css'
import './reference/compiled.css'
import { ReferenceHeader, ReferenceGoogle } from './ReferenceChrome'
import { userApi as api, userMutation as mutate } from './user-api'
import { validNewPassword, passwordRequirements } from './password-policy'
import { RecoveryPage } from './UserRecovery'
import { UserApplication } from '../layout/UserApplication'
import { AccountSecurity, GoogleComplete, GoogleError } from './GoogleAndSessions'
import '../user-theme.css'
import { PublicProfilePage } from '../profile/ProfilePage'
import { PublicJourney } from '../trackers/JourneyPages'
import { AccountRecovery } from '../profile/AccountRecovery'

type User = { id: number; full_name: string; username: string; email: string; email_verified: boolean }
const en = {
  login: 'Welcome back', register: 'Create an account', intro: 'Start building daily habits that stick.',
  full_name: 'Full Name', username: 'Username', email: 'Email address', identity: 'Email or username', date_of_birth: 'Date of birth',
  password: 'Password', password_confirmation: 'Confirm Password', remember: 'Remember me', submitLogin: 'Log in', submitRegister: 'Create Account',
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
  const publicRecovery = pathname.startsWith('/users/') || pathname.startsWith('/trackers/') || ['/forgot-password', '/reset-password', '/verify-email', '/google/complete', '/google/error', '/account/recover'].includes(pathname)
  const { language } = usePreferences(), m = language === 'ar' ? ar : en
  const [user, setUser] = useState<User | null>(null), [loading, setLoading] = useState(true), [unavailable, setUnavailable] = useState(false)
  const [revision, setRevision] = useState(0)
  const signedOut = useCallback(() => setUser(null), [])
  useEffect(() => {
    const refresh = () => setRevision(value => value + 1)
    window.addEventListener('user-profile-updated', refresh)
    return () => window.removeEventListener('user-profile-updated', refresh)
  }, [])
  useEffect(() => {
    const controller = new AbortController()
    api.get('/me', { signal: controller.signal }).then(response => setUser(response.data.data)).catch(error => {
      if (controller.signal.aborted) return
      if ([401, 403].includes(error.response?.status)) setUser(null)
      else setUnavailable(true)
    }).finally(() => { if (!controller.signal.aborted) setLoading(false) })
    return () => controller.abort()
  }, [revision])
  if (pathname === '/app' || pathname.startsWith('/app/')) {
    if (loading) return <p role="status">{m.busy}</p>
    if (unavailable) return <p role="alert">{m.unavailable}<button onClick={() => { setUnavailable(false); setLoading(true); setRevision(v => v + 1) }}>{m.retry}</button></p>
    return user ? <UserApplication user={user} signedOut={signedOut} /> : <Navigate to="/login" replace />
  }
  const register = pathname === '/register'
  return <div className={'user-auth-root reference-' + (register ? 'register bg-[#FAF8F5] text-stone-800 min-h-screen flex flex-col justify-between' : 'login bg-[#FAF8F5] font-body-md text-body-md text-on-surface min-h-screen flex flex-col')}>
    <ReferenceHeader />
    <main className={register ? 'auth-page-signup flex flex-col items-center justify-center w-full' : 'auth-page-login flex-1 flex flex-col items-center justify-center w-full px-4 sm:px-6 py-8 sm:py-10'}>{loading ? <p role="status">{m.busy}</p> : unavailable && !publicRecovery ? <div role="alert"><p>{m.unavailable}</p><button onClick={() => { setLoading(true); setUnavailable(false); setRevision(v => v + 1) }}>{m.retry}</button></div> : <Routes>
      <Route path="forgot-password" element={<RecoveryPage mode="forgot" />} />
      <Route path="users/:username" element={<PublicProfilePage />} />
      <Route path="trackers/:id" element={<PublicJourney />} />
      <Route path="account/recover" element={user ? <Navigate to="/app/settings" replace /> : <AccountRecovery />} />
      <Route path="reset-password" element={<RecoveryPage mode="reset" resetComplete={email => { if (user?.email.toLowerCase() === email.toLowerCase()) setUser(null); setUnavailable(false) }} />} />
      <Route path="verify-email" element={<RecoveryPage mode="verify" />} />
      <Route path="change-password" element={user ? <RecoveryPage mode="change" /> : <Navigate to="/login" replace />} />
      <Route path="google/complete" element={user ? <Navigate to="/app" replace /> : <GoogleComplete />} />
      <Route path="google/error" element={<GoogleError />} />
      <Route path="account/security" element={user ? <AccountSecurity signedOut={signedOut} /> : <Navigate to="/login" replace />} />
      <Route path="login" element={user ? <Navigate to="/app" replace /> : <AuthForm key="login" register={false} saved={setUser} />} />
      <Route path="register" element={user ? <Navigate to="/app" replace /> : <AuthForm key="register" register saved={setUser} />} />
      <Route path="*" element={<Navigate to={user ? '/app' : '/login'} replace />} />
    </Routes>}</main>{!register && <footer className="w-full max-w-[1140px] mx-auto px-4 sm:px-6 py-5 text-center border-t border-[#ECE6D9]/60"><p className="text-xs text-stone-500 font-medium">{language === 'ar' ? '© 2025 تقدّمي. لنحتفل بالتقدم اليومي 🚀' : '© 2025 Taqaddomi. Built to celebrate daily momentum 🚀'}</p></footer>}
  </div>
}
function AuthForm({ register, saved }: { register: boolean; saved: (user: User) => void }) {
  const navigate = useNavigate()
  const { language } = usePreferences(), m = language === 'ar' ? ar : en
  const [busy, setBusy] = useState(false), [error, setError] = useState(''), [fields, setFields] = useState<Record<string, string[]>>({})
  const [visible, setVisible] = useState<Record<string, boolean>>({})
  const inputs = register ? ['full_name', 'username', 'email', 'date_of_birth', 'password', 'password_confirmation'] as const : ['identity', 'password'] as const
  const [today] = useState(() => new Date().toISOString().slice(0, 10))
  const ageLimit = String(Number(today.slice(0, 4)) - 13) + today.slice(4)
  return <div className="auth-card-wrap"><section className="auth-card bg-white rounded-3xl border border-[#ECE6D9] shadow-[0_4px_24px_rgba(0,0,0,0.03)]">
    <div className={(register ? 'auth-card-heading ' : '') + 'text-center mb-6'}><h1 className="text-2xl sm:text-3xl font-extrabold text-stone-900 tracking-tight">{register ? m.register : m.login}</h1><p className="text-sm sm:text-base text-stone-500 font-medium mt-1.5">{register ? m.intro : language === 'ar' ? 'سجّل الدخول لتحافظ على حماسك وتقدمك.' : 'Log in to keep your momentum burning.'}</p></div>
    <ReferenceGoogle register={register} />
    <form className={(register ? 'auth-signup-form ' : '') + 'flex flex-col gap-4'} onSubmit={async event => {
      event.preventDefault(); if (busy) return
      const form = new FormData(event.currentTarget), data = Object.fromEntries(form.entries())
      const password = String(data.password)
      if (register && !validNewPassword(password, String(data.password_confirmation))) { setError(m.validation); return }
      setBusy(true); setError(''); setFields({})
      try { const result = await mutate(register ? '/register' : '/login', { ...data, remember: form.has('remember') }); saved(result.data.data); if (register) navigate("/app/onboarding") }
      catch (failure) { if (axios.isAxiosError(failure)) { setFields(failure.response?.data.errors ?? {}); setError(failure.response?.status === 503 ? m.unavailable : m.error) } else setError(m.unavailable) }
      finally { setBusy(false) }
    }}>
      <p className="demo-login-note" role="note">{register ? language === 'ar' ? 'حسابك خاص افتراضيًا.' : 'Your account is private by default.' : language === 'ar' ? 'استخدم بريدك الإلكتروني أو اسم المستخدم للدخول.' : 'Use your email or username to log in securely.'}</p>
      {error && <p role="alert" className="user-form-error">{error} {!register && <Link to="/account/recover">{language === 'ar' ? 'إعادة التفعيل أو إلغاء الحذف' : 'Reactivate or cancel deletion'}</Link>}</p>}
      {inputs.map(name => <div className={register ? '' : 'flex flex-col gap-1.5'} key={name}><div className={register ? undefined : 'flex items-center justify-between'}><label className={'text-xs font-bold text-stone-700' + (register ? ' mb-1.5' : '')} htmlFor={'user-' + name}>{m[name]}</label>{!register && name === 'password' && <Link className="text-xs font-bold text-[#58cc02] hover:text-[#46a302] transition-colors" to="/forgot-password">{language === 'ar' ? 'نسيت كلمة المرور؟' : 'Forgot password?'}</Link>}</div>
        <div className="auth-field relative flex items-center"><span aria-hidden="true" className="auth-field-icon material-symbols-outlined absolute left-3.5 text-stone-400 text-[20px] pointer-events-none">{name.includes('password') ? 'lock' : name === 'full_name' ? 'person' : name === 'date_of_birth' ? 'calendar_month' : name === 'username' ? 'alternate_email' : 'mail'}</span>
        <input className={'w-full pl-11 ' + (name.includes('password') ? 'pr-11' : 'pr-4') + ' py-3 rounded-xl bg-[#FCF9F2] border-0 auth-input text-stone-800 placeholder:text-stone-400 focus:bg-white focus:outline-none focus:ring-2 focus:ring-[#58cc02]/20 font-medium text-sm transition-all'} id={'user-' + name} name={name} required disabled={busy}
        placeholder={name === 'full_name' ? 'Alex Morgan' : name === 'identity' || name === 'email' ? 'name@example.com' : name === 'password' ? language === 'ar' ? '8 أحرف على الأقل' : 'At least 8 characters' : name === 'password_confirmation' ? language === 'ar' ? 'أعد إدخال كلمة المرور' : 'Re-enter your password' : undefined}
        type={name.includes('password') ? visible[name] ? 'text' : 'password' : name === 'date_of_birth' ? 'date' : name === 'email' ? 'email' : 'text'}
        autoComplete={name.includes('password') ? register ? 'new-password' : 'current-password' : name === 'identity' || name === 'username' ? 'username' : name === 'full_name' ? 'name' : name === 'date_of_birth' ? 'bday' : 'email'}
        minLength={name === 'full_name' ? 2 : name === 'username' ? 3 : undefined} pattern={name === 'username' ? '[a-zA-Z0-9._]{3,24}' : undefined}
        max={name === 'date_of_birth' ? ageLimit : undefined}
        maxLength={name.includes('password') ? undefined : name === 'full_name' ? 80 : name === 'username' ? 24 : 254}
        aria-invalid={!!fields[name]} aria-describedby={fields[name] ? 'user-' + name + '-error' : name === 'password' && register ? 'user-password-policy' : undefined} />
        {name.includes('password') && <button type="button" className="password-toggle absolute right-3.5 text-stone-400 hover:text-stone-700 transition-colors focus:outline-none cursor-pointer" aria-label={language === 'ar' ? 'إظهار كلمة المرور أو إخفاؤها' : 'Toggle password visibility'} aria-pressed={!!visible[name]} onClick={() => setVisible(previous => ({ ...previous, [name]: !previous[name] }))}><span className="material-symbols-outlined text-[20px]">{visible[name] ? 'visibility_off' : 'visibility'}</span></button>}</div>
        {fields[name] && <p id={'user-' + name + '-error'} className="user-form-error">{language === 'ar' ? m.validation : fields[name].join(' ')}</p>}
      </div>)}
      {register ? <><p id="user-password-policy" className="demo-login-note">{m.policy}</p><p className="text-xs text-stone-500">{m.age}</p><label className="flex items-center gap-2.5 pt-1 text-sm font-medium text-stone-600"><input type="checkbox" disabled aria-label={language === 'ar' ? 'المستندات القانونية غير متاحة بعد' : 'Legal documents are not configured yet'} className="w-5 h-5 rounded-md text-[#58cc02] bg-[#F6F3EC] border-[#ECE6D9] accent-[#58cc02]" /><span>{language === 'ar' ? 'أوافق على شروط الخدمة وسياسة الخصوصية' : <>I agree to the <span className="underline">Terms of Service</span> &amp; <span className="underline">Privacy Policy</span></>}</span></label></> : <div className="flex items-center gap-2.5 pt-1"><label className="relative flex items-center cursor-pointer shrink-0"><input className="sr-only peer" id="remember" type="checkbox" name="remember" disabled={busy} /><span className="w-5 h-5 rounded-lg bg-[#FCF9F2] border border-[#ECE6D9] peer-checked:bg-[#58cc02] peer-checked:border-[#46a302] flex items-center justify-center text-transparent peer-checked:text-white transition-all shadow-xs"><span aria-hidden="true" className="material-symbols-outlined text-[16px] font-bold">check</span></span></label><label className="text-xs text-stone-600 cursor-pointer select-none" htmlFor="remember">{m.remember}</label></div>}
      <div className="pt-2"><button className="btn-tactile-green w-full py-3.5 px-6 font-bold text-base flex items-center justify-center gap-2 cursor-pointer" disabled={busy} type="submit"><span>{busy ? m.busy : register ? m.submitRegister : m.submitLogin}</span><span aria-hidden="true" className="material-symbols-outlined text-[18px]">arrow_forward</span></button></div>
    </form><div className={register ? 'mt-8 text-center pt-2' : 'mt-6 pt-4 text-center border-t border-[#ECE6D9]/70'}><p className={register ? 'text-sm text-stone-500' : 'text-xs text-stone-500 font-medium'}><span>{register ? language === 'ar' ? 'لديك حساب؟' : 'Already have an account?' : language === 'ar' ? 'ليس لديك حساب؟' : "Don't have an account?"}</span><Link className={register ? 'font-semibold text-[#46a302] hover:text-[#58cc02] ml-1 transition-colors' : 'font-bold text-[#58cc02] hover:text-[#46a302] underline underline-offset-4 ml-1 transition-colors'} to={register ? '/login' : '/register'}>{register ? m.submitLogin : language === 'ar' ? 'إنشاء حساب' : 'Sign up'}</Link></p></div>
  </section>{register && <div className="flex items-center justify-center gap-6 mt-6 text-gray-500 text-sm"><div className="flex items-center gap-1.5"><span className="material-symbols-outlined text-[18px] text-[#58cc02]">verified_user</span><span>{location.protocol === 'https:' ? 'SSL Encrypted' : language === 'ar' ? 'معاينة محلية' : 'Local preview'}</span></div><span>•</span><div className="flex items-center gap-1.5"><span className="material-symbols-outlined text-[18px] text-[#58cc02]">sync</span><span>{language === 'ar' ? 'مزامنة عبر الأجهزة' : 'Syncs Across Devices'}</span></div></div>}</div>
}
