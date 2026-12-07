import { useState } from 'react'
import type { FormEvent } from 'react'
import api, { getCsrfToken } from '../api/adminApi'
import { Dialog, DialogContent, DialogDescription, DialogTitle } from '@/components/ui/dialog'
import { Button } from '@/components/ui/button'
import { usePreferences } from '@/providers/preferences-context'
import { CodeField, PasswordField } from './credentials'
import { safeAuthError } from './errors'
import { authMessages } from './messages'

export type ProtectedOperation = { label: string; execute: () => Promise<void>; formatError?: (error: unknown) => string }
export function ReauthenticationDialog({ operation, close }: { operation: ProtectedOperation; close: () => void }) {
  const { language } = usePreferences()
  const m = authMessages(language)
  const [password, setPassword] = useState('')
  const [code, setCode] = useState('')
  const [busy, setBusy] = useState(false)
  const [error, setError] = useState('')
  async function submit(event: FormEvent) {
    event.preventDefault()
    if (busy) return
    setBusy(true)
    setError('')
    try {
      await getCsrfToken()
      const result = await api.post('/auth/reauth', { password, code })
      setPassword('')
      setCode('')
      if (result.data.data?.reauthenticated !== true) throw new Error('Confirmation incomplete')
      await operation.execute()
      close()
    } catch (failure) { setError(operation.formatError ? operation.formatError(failure) : safeAuthError(failure, language)) }
    finally { setPassword(''); setCode(''); setBusy(false) }
  }
  return <Dialog open onOpenChange={(open) => { if (!open && !busy) close() }}>
    <DialogContent showCloseButton={false}>
      <DialogTitle>{m.reauth}</DialogTitle>
      <DialogDescription>{operation.label}. {m.reauthHelp}</DialogDescription>
      <form className="grid gap-4" onSubmit={submit}>
        <PasswordField value={password} onChange={setPassword} disabled={busy} />
        <CodeField value={code} onChange={setCode} disabled={busy} />
        {error && <p role="alert" className="text-sm text-destructive">{error}</p>}
        <div className="flex flex-wrap justify-end gap-2">
          <Button type="button" variant="outline" disabled={busy} onClick={close}>{m.dismiss}</Button>
          <Button type="submit" disabled={busy} aria-busy={busy}>{m.confirm}</Button>
        </div>
      </form>
    </DialogContent>
  </Dialog>
}
