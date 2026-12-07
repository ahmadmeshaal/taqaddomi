import { useEffect, useState } from 'react'
import { Link, useNavigate } from 'react-router'
import { TrendingUp } from 'lucide-react'
import api, { clearAdminCsrf, getCsrfToken } from '../api/adminApi'
import { Input } from '@/components/ui/input'
import { Button } from '@/components/ui/button'
import { FormField } from '@/components/shared/admin-components'
import { PreferenceMenus } from '@/components/shared/PreferenceMenus'
import { usePreferences } from '@/providers/preferences-context'
import { managementMessages } from './messages'
import { managementError } from './data'

export default function EnrollmentPage({ secret }: { secret: { read: () => string; clear: () => void } }) {
  const { language, t } = usePreferences()
  const m = managementMessages(language)
  const navigate = useNavigate()
  const [token, setToken] = useState(() => secret.read())
  useEffect(() => { secret.clear() }, [secret])
  const [stage, setStage] = useState<'validate' | 'password' | 'confirm' | 'codes'>('validate')
  const [password, setPassword] = useState('')
  const [confirmation, setConfirmation] = useState('')
  const [key, setKey] = useState('')
  const [code, setCode] = useState('')
  const [codes, setCodes] = useState<string[]>([])
  const [busy, setBusy] = useState(false)
  const [error, setError] = useState('')
  async function submit() {
    if (busy) return
    setBusy(true)
    setError('')
    try {
      await getCsrfToken()
      if (stage === 'validate') {
        const result = await api.post('/auth/enrollment/validate', { token })
        if (result.data.data?.enrollment_required !== true) throw new Error('Invalid enrollment')
        secret.clear()
        setToken('')
        setStage('password')
      } else if (stage === 'password') {
        if (password !== confirmation || password.length < 12 || new TextEncoder().encode(password).length > 72
          || !/\p{Ll}/u.test(password) || !/\p{Lu}/u.test(password) || !/\p{N}/u.test(password) || !/[\p{Z}\p{S}\p{P}]/u.test(password)) {
          setError(m.passwordInvalid)
          return
        }
        const result = await api.post('/auth/enrollment/setup', { password, password_confirmation: confirmation })
        setKey(result.data.data.setup_key)
        setStage('confirm')
      } else if (stage === 'confirm') {
        const result = await api.post('/auth/enrollment/confirm', { code })
        if (result.data.data?.enrollment_completed !== true) throw new Error('Enrollment incomplete')
        setKey('')
        setCodes(result.data.data.recovery_codes)
        clearAdminCsrf()
        setStage('codes')
      }
    } catch (failure) { setError(managementError(failure, language)) }
    finally { setPassword(''); setConfirmation(''); setCode(''); setBusy(false) }
  }
  function clear() {
    secret.clear()
    setToken(''); setKey(''); setCodes([]); setPassword(''); setConfirmation(''); setCode('')
    clearAdminCsrf()
  }
  return <div className="grid min-h-dvh place-items-center bg-background p-5">
    <div className="fixed end-5 top-5 flex"><PreferenceMenus /></div>
    <main className="my-16 w-full max-w-lg rounded-2xl border bg-card p-7 shadow-sm">
      <div className="mb-6 flex items-center gap-2 font-bold"><span className="brand-mark"><TrendingUp size={21} /></span>{t('brand')}</div>
      <h1 className="mb-5 text-xl font-semibold">{m.enrollmentTitle}</h1>
      {stage === 'codes' ? <div className="grid gap-4">
        <h2 className="font-semibold">{m.codesTitle}</h2><p className="text-sm text-muted-foreground">{m.codesHelp}</p>
        <ul className="grid gap-2 text-center font-mono sm:grid-cols-2" dir="ltr">{codes.map((value) => <li key={value}>{value}</li>)}</ul>
        <Button onClick={() => { clear(); navigate('/admin/login', { replace: true }) }}>{m.saved}</Button>
      </div> : <form className="grid gap-4" onSubmit={(event) => { event.preventDefault(); void submit() }}>
        {stage === 'validate' && <FormField id="invitation-token" label={m.token}>{(props) => <Input {...props} autoComplete="off" type="password" required maxLength={256}
          value={token} disabled={busy} onChange={(event) => setToken(event.target.value)} />}</FormField>}
        {stage === 'password' && <>
          <p className="text-sm text-muted-foreground">{m.passwordHelp}</p>
          <FormField id="new-password" label={m.password}>{(props) => <Input {...props} type="password" required minLength={12} maxLength={72} autoComplete="new-password" value={password} disabled={busy} onChange={(event) => setPassword(event.target.value)} />}</FormField>
          <FormField id="password-confirmation" label={m.passwordConfirmation}>{(props) => <Input {...props} type="password" required minLength={12} maxLength={72} autoComplete="new-password" value={confirmation} disabled={busy} onChange={(event) => setConfirmation(event.target.value)} />}</FormField>
        </>}
        {stage === 'confirm' && <>
          <p className="text-sm text-muted-foreground">{m.setupHelp}</p><p className="text-sm font-medium">{m.setupKey}</p><code dir="ltr" className="break-all rounded border p-3 text-center">{key}</code>
          <FormField id="enrollment-code" label={m.code}>{(props) => <Input {...props} dir="ltr" required pattern="[0-9]{6}" maxLength={6} inputMode="numeric" autoComplete="one-time-code" value={code} disabled={busy} onChange={(event) => setCode(event.target.value.trim())} />}</FormField>
        </>}
        {error && <p role="alert" className="text-sm text-destructive">{error}</p>}
        <Button type="submit" disabled={busy} aria-busy={busy}>{stage === 'validate' ? m.validate : stage === 'password' ? m.setup : m.verify}</Button>
        <Button variant="outline" type="button" disabled={busy} nativeButton={false} render={<Link to="/admin/login" onClick={clear} replace />}>{m.login}</Button>
      </form>}
    </main>
  </div>
}
