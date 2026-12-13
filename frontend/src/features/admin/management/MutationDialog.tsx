import { useRef, useState } from 'react'
import { useQueryClient } from '@tanstack/react-query'
import api, { AdminApiError, getCsrfToken } from '../api/adminApi'
import { ReauthenticationDialog } from '../auth/ReauthenticationDialog'
import { ConfirmationDialog, FormField } from '@/components/shared/admin-components'
import { Dialog, DialogContent, DialogDescription, DialogTitle } from '@/components/ui/dialog'
import { Input } from '@/components/ui/input'
import { Button } from '@/components/ui/button'
import { Select } from '@/components/ui/select'
import { usePreferences } from '@/providers/preferences-context'
import { managementMessages } from './messages'
import type { ManagementMessage } from './messages'
import { managementError } from './data'

export type MutationField = { key: string; label: ManagementMessage; labelText?: string; type?: 'email' | 'number' | 'text'; required?: boolean;
  min?: number; max?: number; options?: readonly number[]; initial?: string }
export type MutationSpec = { title: string; target: string; path: string; method?: 'post' | 'patch' | 'delete';
  proof?: boolean; idempotent?: boolean; fields?: MutationField[]; body?: Record<string, unknown>; restriction?: boolean; formatError?: (error: unknown) => string; authorize?: () => Promise<void> }

export function MutationDialog({ spec, close, success }: {
  spec: MutationSpec; close: () => void; success: (response: Record<string, unknown>) => void
}) {
  const { language } = usePreferences()
  const m = managementMessages(language)
  const cache = useQueryClient()
  const [stage, setStage] = useState<'fields' | 'confirm' | 'proof'>('fields')
  const [values, setValues] = useState<Record<string, string>>(() => Object.fromEntries((spec.fields ?? []).map((field) => [field.key, field.initial ?? (field.options ? String(field.options[0]) : '')])))
  const [error, setError] = useState('')
  const [busy, setBusy] = useState(false)
  const inFlight = useRef(false)
  const [receipt] = useState(() => crypto.randomUUID())
  const payload = { ...spec.body }
  for (const field of spec.fields ?? []) {
    const value = values[field.key]?.trim()
    if (value) payload[field.key] = field.type === 'number' || field.options ? Number(value) : value
  }
  async function execute() {
    if (inFlight.current) return
    inFlight.current = true
    setBusy(true)
    try {
      await getCsrfToken()
      await spec.authorize?.()
      const response = await api.request({ method: spec.method ?? 'post', url: spec.path, data: payload,
        headers: spec.idempotent ? { 'Idempotency-Key': receipt } : undefined })
      // The mutation is already committed. Refetch failures must not cause it to be replayed.
      await Promise.all([cache.invalidateQueries({ queryKey: ['management'] }), cache.invalidateQueries({ queryKey: ['admin-dashboard'] })])
      success(response.data.data ?? {})
      close()
    } catch (failure) {
      if (failure instanceof AdminApiError && failure.status === 409) await cache.invalidateQueries({ queryKey: ['management'] })
      throw failure
    } finally { inFlight.current = false; setBusy(false) }
  }
  if (stage === 'proof') return <ReauthenticationDialog operation={{ label: spec.title + ' · ' + spec.target,
    execute, formatError: (failure) => spec.formatError?.(failure) ?? managementError(failure, language) }} close={close} />
  if (stage === 'confirm') return <>
    <ConfirmationDialog open title={spec.title} description={m.selected + ': ' + spec.target + '. ' + (values.reason ?? values.resolution ?? values.resolution_notes ?? '') + ' ' + (spec.restriction ? m.restrictionHelp : m.confirmHelp)}
      cancel={m.cancel} confirm={m.confirm} busy={busy} onOpenChange={(open) => { if (!open && !busy) close() }}
      onConfirm={async () => {
        if (spec.proof) { setStage('proof'); return }
        setError('')
        try { await execute() } catch (failure) { setError(spec.formatError?.(failure) ?? managementError(failure, language)) }
      }}>
      {error && <p role="alert" className="text-sm text-destructive">{error}</p>}
    </ConfirmationDialog>
  </>
  return <Dialog open onOpenChange={(open) => { if (!open && !busy) close() }}>
    <DialogContent showCloseButton={false}>
      <DialogTitle>{spec.title}</DialogTitle><DialogDescription>{m.selected}: {spec.target}</DialogDescription>
      <form className="grid gap-4" onSubmit={(event) => { event.preventDefault(); setStage('confirm') }}>
        {(spec.fields ?? []).map((field) => <FormField id={'mutation-' + field.key} key={field.key} label={field.labelText ?? m[field.label]}>{(props) =>
          field.options ? <Select {...props} label={field.labelText ?? m[field.label]} value={values[field.key]} onValueChange={(value) => setValues({ ...values, [field.key]: value })}
            options={field.options.map((option) => ({ value: String(option), label: String(option) }))} /> : <Input {...props} type={field.type ?? 'text'} required={field.required !== false}
            min={field.type === 'number' ? field.min : undefined} max={field.type === 'number' ? field.max : undefined}
            minLength={field.type !== 'number' ? field.min : undefined} maxLength={field.type !== 'number' ? field.max : undefined}
            value={values[field.key]} onChange={(event) => setValues({ ...values, [field.key]: event.target.value })} />
        }</FormField>)}
        {spec.restriction && <p className="text-sm text-muted-foreground">{m.restrictionHelp}</p>}
        <div className="flex justify-end gap-2"><Button type="button" variant="outline" onClick={close}>{m.cancel}</Button><Button type="submit">{m.continue}</Button></div>
      </form>
    </DialogContent>
  </Dialog>
}
