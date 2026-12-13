import { useCallback, useEffect, useState } from 'react'
import api from '../api/adminApi'
import type { AdminPage } from '../api/adminApi'
import { useAdminAuth } from './context'
import { usePreferences } from '@/providers/preferences-context'
import { authMessages } from './messages'
import { safeAuthError } from './errors'
import { ReauthenticationDialog } from './ReauthenticationDialog'
import type { ProtectedOperation } from './ReauthenticationDialog'
import { ErrorState, LoadingState, PageHeader, Pagination, StatusBadge } from '@/components/shared/admin-components'
import { Button } from '@/components/ui/button'
import { Card } from '@/components/ui/card'
import { Dialog, DialogContent, DialogDescription, DialogTitle } from '@/components/ui/dialog'

type Session = { session_ref: string; is_current: boolean; device: { browser: string | null }; ip_address: string | null; last_active_at: string; expires_at: string }
type Status = { enabled: boolean; mandatory: boolean; recovery_codes_remaining: number }

export function SecurityPage() {
  const { permissions } = useAdminAuth()
  const { language } = usePreferences()
  const m = authMessages(language)
  const [page, setPage] = useState(1)
  const [sessions, setSessions] = useState<AdminPage<Session> | null>(null)
  const [status, setStatus] = useState<Status | null>(null)
  const [error, setError] = useState('')
  const [message, setMessage] = useState('')
  const [busy, setBusy] = useState(true)
  const [operation, setOperation] = useState<ProtectedOperation | null>(null)
  const [codes, setCodes] = useState<string[]>([])
  const canSessions = permissions.has('auth.sessions.view')
  const canStatus = permissions.has('auth.2fa.status')
  const load = useCallback(async () => {
    setBusy(true)
    setError('')
    try {
      const [sessionResult, statusResult] = await Promise.all([
        canSessions ? api.get('/auth/sessions', { params: { page, per_page: 10 } }) : null,
        canStatus ? api.get('/auth/2fa/status') : null,
      ])
      setSessions(sessionResult?.data.data ?? null)
      setStatus(statusResult?.data.data ?? null)
    } catch (failure) { setError(safeAuthError(failure, language)) }
    finally { setBusy(false) }
  }, [page, language, canSessions, canStatus])
  useEffect(() => { void load() }, [load])
  function protect(label: string, execute: () => Promise<void>) {
    setMessage('')
    setOperation({ label, execute })
  }
  async function revoke(path: string, method: 'post' | 'delete') {
    await api[method](path)
    setMessage(m.done)
    await load()
  }
  return <>
    <PageHeader title={m.security} description={m.reauthHelp} />
    {message && <p role="status" className="mb-4 text-sm">{message}</p>}
    {busy ? <LoadingState label={m.loading} /> : error ? <ErrorState message={error} retryLabel={m.retry} retry={() => void load()} /> : <>
      {status && <Card className="mb-5 gap-3 p-5">
        <h2 className="font-semibold">{m.enabled}</h2><StatusBadge>{status.enabled ? m.enabled : m.failed}</StatusBadge>
        <p>{m.remaining}: {status.recovery_codes_remaining}</p>
        {permissions.has('auth.2fa.recovery_codes.regenerate') && <Button className="w-fit" variant="outline" onClick={() => protect(m.regenerate, async () => {
          const result = await api.post('/auth/2fa/recovery-codes/regenerate')
          setCodes(result.data.data.recovery_codes)
          await load()
        })}>{m.regenerate}</Button>}
      </Card>}
      {sessions && <Card className="gap-4 p-5">
        <div className="flex flex-wrap items-center justify-between gap-3"><h2 className="font-semibold">{m.sessions}</h2>
          {permissions.has('auth.sessions.revoke') && <Button variant="outline" onClick={() => protect(m.revokeOthers, () => revoke('/auth/sessions/revoke-others', 'post'))}>{m.revokeOthers}</Button>}
        </div>
        <ul className="divide-y">{sessions.items.map((session) => <li key={session.session_ref} className="flex flex-wrap items-center justify-between gap-3 py-4">
          <div className="min-w-0">
            <p className="font-medium">{session.device.browser ?? m.unknown} {session.is_current && <StatusBadge>{m.current}</StatusBadge>}</p>
            <p className="text-sm text-muted-foreground"><bdi>{session.ip_address}</bdi> · {new Date(session.last_active_at).toLocaleString(language)}</p>
          </div>
          {!session.is_current && permissions.has('auth.sessions.revoke') && <Button variant="outline" onClick={() => protect(m.revoke, () => revoke('/auth/sessions/' + encodeURIComponent(session.session_ref), 'delete'))}>{m.revoke}</Button>}
        </li>)}</ul>
        <Pagination page={sessions.pagination.current_page} lastPage={sessions.pagination.last_page} onPage={setPage}
          previous={m.previous} next={m.next} label={m.sessions} summary={m.page + ' ' + sessions.pagination.current_page} />
      </Card>}
    </>}
    {operation && <ReauthenticationDialog operation={operation} close={() => setOperation(null)} />}
    <Dialog open={codes.length > 0} onOpenChange={(open) => { if (!open) setCodes([]) }}>
      <DialogContent showCloseButton={false}>
        <DialogTitle>{m.codes}</DialogTitle><DialogDescription>{m.codesHelp}</DialogDescription>
        <ul dir="ltr" className="grid grid-cols-1 gap-2 text-center font-mono sm:grid-cols-2">{codes.map((code) => <li key={code}>{code}</li>)}</ul>
        <Button onClick={() => setCodes([])}>{m.saved}</Button>
      </DialogContent>
    </Dialog>
  </>
}
