import { useState } from 'react'
import { Eye, EyeOff } from 'lucide-react'
import { Input } from '@/components/ui/input'
import { Button } from '@/components/ui/button'
import { FormField } from '@/components/shared/admin-components'
import { usePreferences } from '@/providers/preferences-context'
import { authMessages } from './messages'

export function PasswordField({ value, onChange, disabled = false }: { value: string; onChange: (value: string) => void; disabled?: boolean }) {
  const [visible, setVisible] = useState(false)
  const { language } = usePreferences()
  const m = authMessages(language)
  return <FormField id="password" label={m.password}>{(props) => <div className="relative">
    <Input {...props} required maxLength={72} type={visible ? 'text' : 'password'} autoComplete="current-password"
      value={value} onChange={(event) => onChange(event.target.value)} disabled={disabled} className="pe-12" />
    <Button type="button" size="icon" variant="ghost" className="absolute end-0 top-0" aria-label={visible ? m.hide : m.show}
      onClick={() => setVisible(!visible)}>{visible ? <EyeOff /> : <Eye />}</Button>
  </div>}</FormField>
}

export function CodeField({ value, onChange, disabled = false }: { value: string; onChange: (value: string) => void; disabled?: boolean }) {
  const [recovery, setRecovery] = useState(false)
  const { language } = usePreferences()
  const m = authMessages(language)
  return <div className="grid gap-2">
    <FormField id="code" label={m.code}>{(props) => <Input {...props} required type="text" dir="ltr"
      inputMode={recovery ? 'text' : 'numeric'} autoComplete="one-time-code" pattern={recovery ? '[a-fA-F0-9]{20}' : '[0-9]{6}'}
      minLength={recovery ? 20 : 6} maxLength={recovery ? 20 : 6} value={value} disabled={disabled}
      onChange={(event) => onChange(event.target.value.trim())} aria-describedby="code-help" />}</FormField>
    <p id="code-help" className="text-sm text-muted-foreground">{recovery ? m.recoveryHelp : m.codeHelp}</p>
    <Button type="button" variant="link" className="justify-start px-0" disabled={disabled} onClick={() => { setRecovery(!recovery); onChange('') }}>
      {recovery ? m.totp : m.recovery}
    </Button>
  </div>
}
