import { Link } from 'react-router'
import { useState } from 'react'
import { usePreferences } from '@/providers/preferences-context'
import { userMutation } from './user-api'

export function ReferenceHeader() {
  const { language, setLanguage, theme, setTheme } = usePreferences()
  const ar = language === 'ar'
  const unavailable = ar ? 'هذه الصفحة لم تُنفّذ بعد' : 'This page is not implemented yet'
  return <header className="public-navbar sticky top-0 z-50 bg-[#FAF8F5]/90 backdrop-blur-md border-b border-[#ECE6D9]">
    <div className="max-w-7xl mx-auto px-6 py-4 flex items-center justify-between gap-4">
      <Link className="flex items-center gap-3 group shrink-0" to="/login" aria-label="Taqaddomi home">
        <div className="w-10 h-10 rounded-2xl bg-[#58cc02] flex items-center justify-center text-white border-2 border-[#46a302] border-b-4 border-b-[#347a01] shadow-sm group-hover:scale-105 transition-transform"><span className="material-symbols-outlined text-2xl font-black">bolt</span></div>
        <span className="text-xl font-black text-[#22221b] tracking-tight">Taqaddomi</span>
      </Link>
      <nav className="hidden md:flex items-center gap-1.5 text-sm font-bold text-[#525046]" aria-label="Main navigation">
        {['Features', 'Community', 'Pricing', 'FAQ'].map((label, index) => <a key={label} href={'/#' + ['tracker-types', 'community-feed', 'pricing-faq', 'faq'][index]} aria-disabled="true" title={unavailable} onClick={event => event.preventDefault()} className="px-4 py-1.5 rounded-full hover:text-[#22221b] hover:bg-[#ede7d8]/60 transition-all">{ar ? ['الميزات', 'المجتمع', 'الأسعار', 'الأسئلة'][index] : label}</a>)}
      </nav>
      <div className="flex items-center gap-3 shrink-0">
        <button className="theme-toggle-public" type="button" onClick={() => setTheme(theme === 'light' ? 'dark' : theme === 'dark' ? 'system' : 'light')} aria-label={ar ? 'المظهر' : 'Theme'} title={theme}><span className="material-symbols-outlined">{theme === 'dark' ? 'dark_mode' : 'wb_sunny'}</span></button>
        <div className="hidden sm:flex items-center bg-[#ede7d8] rounded-full p-1 border border-[#dfd7c4]">
          {(['en', 'ar'] as const).map(value => <button key={value} type="button" onClick={() => setLanguage(value)} aria-pressed={language === value} className={language === value ? 'px-3 py-1 rounded-full text-xs font-black bg-white text-[#2b2b24] shadow-sm border border-[#ded5c2]' : 'px-3 py-1 rounded-full text-xs font-black text-[#757264] hover:text-[#2b2b24] transition-colors'}>{value === 'en' ? 'EN' : 'العربية'}</button>)}
        </div>
        <Link className="hidden sm:inline-block text-xs font-bold text-[#525046] hover:text-[#22221b] px-3 py-2 transition-colors" to="/login">{ar ? 'دخول' : 'Sign In'}</Link>
        <Link className="btn-tactile-green font-black px-5 py-2.5 rounded-xl text-xs sm:text-sm flex items-center gap-1.5 cursor-pointer shadow-sm" to="/register"><span>{ar ? 'ابدأ مجانًا' : 'Start Free'}</span><span className="material-symbols-outlined text-base font-black">arrow_forward</span></Link>
      </div>
    </div>
  </header>
}

export function ReferenceGoogle({ register }: { register: boolean }) {
  const { language } = usePreferences()
  const [busy, setBusy] = useState(false), [error, setError] = useState(false)
  const paths = register ? [
    'M22.56 12.25c0-.78-.07-1.53-.2-2.25H12v4.26h5.92c-.26 1.37-1.04 2.53-2.21 3.31v2.77h3.57c2.08-1.92 3.28-4.74 3.28-8.09z',
    'M12 23c2.97 0 5.46-.98 7.28-2.66l-3.57-2.77c-.98.66-2.23 1.06-3.71 1.06-2.86 0-5.29-1.93-6.16-4.53H2.18v2.84C3.99 20.53 7.7 23 12 23z',
    'M5.84 14.09c-.22-.66-.35-1.36-.35-2.09s.13-1.43.35-2.09V7.06H2.18C1.43 8.55 1 10.22 1 12s.43 3.45 1.18 4.94l2.85-2.22.81-.63z',
    'M12 5.38c1.62 0 3.06.56 4.21 1.64l3.15-3.15C17.45 2.09 14.97 1 12 1 7.7 1 3.99 3.47 2.18 7.06l3.66 2.84c.87-2.6 3.3-4.52 6.16-4.52z',
  ] : [
    'M23.745 12.27c0-.7-.06-1.4-.19-2.07H12v4.51h6.6c-.29 1.52-1.14 2.82-2.4 3.68v3.05h3.88c2.27-2.09 3.66-5.17 3.66-9.17z',
    'M12 24c3.24 0 5.95-1.08 7.93-2.91l-3.88-3.05c-1.08.72-2.45 1.16-4.05 1.16-3.12 0-5.77-2.1-6.72-4.93H1.25v3.15C3.26 21.36 7.33 24 12 24z',
    'M5.28 14.27c-.25-.72-.38-1.49-.38-2.27s.13-1.55.38-2.27V6.58H1.25C.45 8.18 0 9.97 0 12s.45 3.82 1.25 5.42l4.03-3.15z',
    'M12 4.75c1.77 0 3.35.61 4.6 1.8l3.42-3.42C17.95 1.19 15.24 0 12 0 7.33 0 3.26 2.64 1.25 6.58l4.03 3.15c.95-2.83 3.6-4.98 6.72-4.98z',
  ]
  return <><div className={register ? undefined : 'mb-5'}><button type="button" disabled={busy} aria-busy={busy} onClick={async () => {
    if (busy) return
    setBusy(true); setError(false)
    try {
      const remember = !register && (document.getElementById('remember') as HTMLInputElement | null)?.checked === true
      const result = await userMutation('/google/redirect', { intent: 'login', remember })
      const url = new URL(result.data.data.url)
      if (url.protocol !== 'https:' || url.hostname !== 'accounts.google.com') throw new Error('Invalid authorization destination')
      location.assign(url.href)
    } catch { setError(true); setBusy(false) }
  }} className="tactile-button-white w-full py-3 px-4 rounded-2xl bg-white border border-[#ECE6D9] hover:bg-[#FAF8F5] text-stone-700 font-semibold text-sm flex items-center justify-center gap-2.5 shadow-xs transition-all active:translate-y-0.5 cursor-pointer">
    <svg className="w-5 h-5 shrink-0" viewBox="0 0 24 24" aria-hidden="true">{paths.map((d, index) => <path key={d} d={d} fill={['#4285F4', '#34A853', '#FBBC05', '#EA4335'][index]} />)}</svg><span>{language === 'ar' ? 'المتابعة باستخدام Google' : 'Continue with Google'}</span>
  </button>{error && <p role="alert" className="user-form-error">{language === 'ar' ? 'تعذر بدء تسجيل Google. حاول لاحقًا أو استخدم كلمة المرور.' : 'Google sign-in could not start. Try later or use your password.'}</p>}</div><div className={register ? 'auth-divider relative flex items-center justify-center my-5' : 'relative flex items-center justify-center my-5'}><div className="w-full h-px bg-[#ECE6D9]" /><span className="absolute bg-white px-3 text-xs font-medium text-stone-400">{language === 'ar' ? 'أو باستخدام البريد الإلكتروني' : 'or continue with email'}</span></div></>
}
