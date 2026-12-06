import { useState } from 'react'
import type { FormEvent, ReactNode } from 'react'
import { Link, Navigate } from 'react-router'
import { LockKeyhole, TrendingUp } from 'lucide-react'
import { Button } from '@/components/ui/button'
import { Input } from '@/components/ui/input'
import { FormField, ErrorState, LoadingState } from '@/components/shared/admin-components'
import { PreferenceMenus } from '@/components/shared/PreferenceMenus'
import { usePreferences } from '@/providers/preferences-context'
import { useAdminAuth } from './context'
import { authMessages } from './messages'
import { CodeField, PasswordField } from './credentials'
import { safeAuthError } from './errors'

export function SessionGate({ children }: { children: ReactNode }) {
  const auth = useAdminAuth()
  const { language } = usePreferences()
  const m = authMessages(language)
  if (auth.state === 'initializing') return <LoadingState label={m.loading} />
  if (auth.state === 'unavailable') return <ErrorState message={m.failed} retryLabel={m.retry} retry={() => void auth.restore()} />
  return children
}

export function AuthPage({ secondFactor = false }: { secondFactor?: boolean }) {
  const auth = useAdminAuth()
  const { t, language } = usePreferences()
  const m = authMessages(language)
  const [email, setEmail] = useState('')
  const [password, setPassword] = useState('')
  const [code, setCode] = useState('')
  const [busy, setBusy] = useState(false)
  const [error, setError] = useState('')
  if (auth.state === 'authenticated') return <Navigate to="/admin/dashboard" replace />
  if (secondFactor && auth.state !== 'pending') return <Navigate to="/admin/login" replace />
  if (!secondFactor && auth.state === 'pending') return <Navigate to="/admin/2fa" replace />

  async function submit(event: FormEvent) {
    event.preventDefault()
    if (busy) return
    setBusy(true)
    setError('')
    try {
      if (secondFactor) await auth.verify(code)
      else await auth.login(email.trim(), password)
    } catch (failure) { setError(safeAuthError(failure, language)) }
    finally { setPassword(''); setCode(''); setBusy(false) }
  }

  return <div className="grid min-h-dvh place-items-center bg-background p-5">
    <div className="fixed end-5 top-5 flex gap-2"><PreferenceMenus /></div>
    <main className="my-16 w-full max-w-md rounded-2xl border bg-card p-7 shadow-sm">
      <div className="mb-8 flex items-center gap-2 font-bold"><span className="brand-mark"><TrendingUp size={21} /></span>{t('brand')}</div>
      <LockKeyhole className="mb-3 text-muted-foreground" size={22} />
      <h1 className="text-xl font-semibold">{t(secondFactor ? 'twoFactor' : 'login')}</h1>
      <p className="mb-6 mt-2 text-sm text-muted-foreground">{secondFactor ? m.second : m.intro}</p>
      {auth.state === 'expired' && <p role="alert" className="mb-4 text-sm text-destructive">{m.expired}</p>}
      <form onSubmit={submit} className="grid gap-4">
        {secondFactor ? <CodeField value={code} onChange={setCode} disabled={busy} /> : <>
          <FormField id="email" label={m.email}>{(props) => <Input {...props} type="email" autoComplete="username" required maxLength={255} dir="ltr"
            value={email} onChange={(event) => setEmail(event.target.value)} disabled={busy} />}</FormField>
          <PasswordField value={password} onChange={setPassword} disabled={busy} />
        </>}
        {error && <p role="alert" className="text-sm text-destructive">{error}</p>}
        <Button type="submit" disabled={busy} aria-busy={busy}>{busy ? m.loading : secondFactor ? m.verify : m.signIn}</Button>
        {secondFactor && <Button variant="outline" type="button" disabled={busy} onClick={() => { setCode(''); auth.cancel() }}>{m.cancel}</Button>}
      </form>
      {import.meta.env.DEV && <Button variant="link" className="mt-5 px-0" render={<Link to="/admin-preview/dashboard" />} nativeButton={false}>{t('openPreview')}</Button>}
    </main>
  </div>
}
