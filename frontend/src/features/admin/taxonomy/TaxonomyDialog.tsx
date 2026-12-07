import { useState } from 'react'
import { useAdminAuth } from '../auth/context'
import { useManagementQuery } from '../management/data'
import { Fields } from '../management/shared'
import { ConfirmationDialog, ErrorState, FormField, LoadingState } from '@/components/shared/admin-components'
import { Button } from '@/components/ui/button'
import { Input } from '@/components/ui/input'
import { Dialog, DialogContent, DialogDescription, DialogTitle } from '@/components/ui/dialog'
import { usePreferences } from '@/providers/preferences-context'
import { IconPicker } from './CategoryIcon'
import { taxonomyMessages } from './messages'
import { itemName, taxonomyError } from './data'
import type { Operation, TaxonomyItem, TaxonomyKind } from './data'
import { useTaxonomyMutation } from './useTaxonomyMutation'

type Props = { kind: TaxonomyKind; operation: Operation; close: () => void; saved: () => void }

function LifecycleDialog({ kind, operation, item, close, saved }: Props & { item: TaxonomyItem }) {
  const { language } = usePreferences()
  const m = taxonomyMessages(language)
  const [reason, setReason] = useState('')
  const mutation = useTaxonomyMutation(kind, operation, saved)
  return <ConfirmationDialog open title={operation.action === 'activate' ? m.activate : m.deactivate} description={itemName(item, language) + ' · ' + item.slug + '. ' + m.retain}
    cancel={m.cancel} confirm={m.confirm} busy={mutation.busy} onOpenChange={(open) => { if (!open && !mutation.busy) close() }}
    onConfirm={() => { void mutation.submit(reason.trim() ? { reason } : {}) }}>
    <FormField id="taxonomy-reason" label={m.reasonOptional} error={mutation.fields.reason}>{(props) => <Input {...props} maxLength={1000} disabled={mutation.busy} value={reason} onChange={(event) => setReason(event.target.value)} />}</FormField>
    {mutation.error && <p role="alert" className="text-sm text-destructive">{mutation.error}</p>}
  </ConfirmationDialog>
}

function EditorDialog({ kind, operation, item, close, saved }: Props & { item?: TaxonomyItem }) {
  const { language } = usePreferences()
  const m = taxonomyMessages(language)
  const category = kind === 'categories'
  const creating = operation.action === 'create'
  const mutation = useTaxonomyMutation(kind, operation, saved)
  const [values, setValues] = useState<Record<string, string>>(() => ({ name_en: item?.name_en ?? '', name_ar: item?.name_ar ?? '', name: item?.name ?? '', icon: item?.icon ?? '', slug: item?.slug ?? '' }))
  const nameFields = category ? ['name_en', 'name_ar'] as const : ['name'] as const
  const title = creating ? (category ? m.createCategory : m.createTag) : (category ? m.editCategory : m.editTag)
  return <Dialog open onOpenChange={(open) => { if (!open && !mutation.busy) close() }}><DialogContent showCloseButton={false} className="max-h-[calc(100dvh-2rem)] overflow-y-auto sm:max-w-lg">
    <DialogTitle>{title}</DialogTitle><DialogDescription>{m.normalization}</DialogDescription>
    <form className="grid gap-4" onSubmit={(event) => {
      event.preventDefault()
      const payload: Record<string, unknown> = Object.fromEntries(nameFields.map((key) => [key, values[key]]))
      if (category && (creating || values.icon !== (item?.icon ?? ''))) payload.icon = values.icon || null
      if (creating && values.slug.trim()) payload.slug = values.slug.trim()
      void mutation.submit(payload)
    }}>
      {nameFields.map((key) => <FormField key={key} id={'taxonomy-' + key} label={m[key]} error={mutation.fields[key]}>{(props) => <Input {...props} dir={key === 'name_ar' ? 'rtl' : key === 'name_en' ? 'ltr' : 'auto'}
        required maxLength={category ? 100 : 80} disabled={mutation.busy} value={values[key]} onChange={(event) => setValues({ ...values, [key]: event.target.value })} />}</FormField>)}
      {category && <FormField id="taxonomy-icon" label={m.icon} error={mutation.fields.icon}>{(props) => <IconPicker id={props.id} invalid={props['aria-invalid']} describedBy={props['aria-describedby']} value={values.icon} original={item?.icon} disabled={mutation.busy} change={(icon) => setValues({ ...values, icon })} />}</FormField>}
      <FormField id="taxonomy-slug" label={m.slug} error={mutation.fields.slug}>{(props) => <Input {...props} dir="ltr" readOnly={!creating} disabled={mutation.busy} maxLength={category ? 120 : 100}
        pattern="[a-z0-9]+(?:-[a-z0-9]+)*" value={values.slug} onChange={(event) => setValues({ ...values, slug: event.target.value })} />}</FormField>
      <p className="text-xs text-muted-foreground">{creating ? m.slugHelp : m.stableSlug}</p>
      {mutation.error && <p role="alert" className="text-sm text-destructive">{mutation.error}</p>}
      <div className="flex justify-end gap-2"><Button variant="outline" type="button" disabled={mutation.busy} onClick={close}>{m.cancel}</Button><Button type="submit" disabled={mutation.busy} aria-busy={mutation.busy}>{creating ? m.create : m.save}</Button></div>
    </form>
  </DialogContent></Dialog>
}

export function TaxonomyDialog(props: Props & { change: (operation: Operation) => void }) {
  const { kind, operation, close, change } = props
  const { language } = usePreferences()
  const { permissions } = useAdminAuth()
  const m = taxonomyMessages(language)
  const category = kind === 'categories'
  const query = useManagementQuery<TaxonomyItem>('/' + kind + '/' + operation.id, {}, operation.action !== 'create', true)
  if (operation.action === 'create') return <EditorDialog {...props} />
  const item = query.data
  if (!query.isFetching && !query.error && item) {
    if (operation.action === 'edit') return <EditorDialog {...props} item={item} />
    if (operation.action !== 'view') return <LifecycleDialog {...props} item={item} />
  }
  return <Dialog open onOpenChange={(open) => { if (!open) close() }}><DialogContent showCloseButton={false} className="max-h-[calc(100dvh-2rem)] overflow-y-auto sm:max-w-xl">
    <DialogTitle>{m.details}</DialogTitle><DialogDescription>{item ? itemName(item, language) : m.loading}</DialogDescription>
    {query.isFetching || query.isPending ? <LoadingState label={m.loading} /> : query.error ? <ErrorState message={taxonomyError(query.error, language)} retryLabel={m.retry} retry={() => { void query.refetch() }} /> : item && <>
      <Fields literalStrings values={[
        ...(category ? [[m.name_en, item.name_en], [m.name_ar, item.name_ar], [m.icon, item.icon]] as [string, unknown][] : [[m.name, item.name]] as [string, unknown][]),
        [m.slug, item.slug], [m.status, item.is_active ? m.active : m.inactive], [m.trackers, item.trackers_count],
        ...(category ? [[m.interests, item.interested_users_count]] as [string, unknown][] : []),
        ...(['active_trackers_count', 'completed_trackers_count', 'archived_trackers_count', 'journey_trackers_count', 'habit_trackers_count'] as const).map((key): [string, unknown] => [m[key], item[key]]),
        [m.created, item.created_at], [m.updated, item.updated_at],
      ]} />
      <p className="text-xs text-muted-foreground">{m.stableSlug} {m.retain}</p>
      {permissions.has(kind + '.manage') && <div className="flex flex-wrap gap-2"><Button variant="outline" onClick={() => change({ action: 'edit', id: item.id })}>{m.edit}</Button>
        <Button variant="outline" onClick={() => change({ action: item.is_active ? 'deactivate' : 'activate', id: item.id })}>{item.is_active ? m.deactivate : m.activate}</Button></div>}
    </>}
    <Button variant="outline" onClick={close}>{m.close}</Button>
  </DialogContent></Dialog>
}
