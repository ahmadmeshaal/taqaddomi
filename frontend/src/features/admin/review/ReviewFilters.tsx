import { useEffect, useRef, useState } from 'react'
import { CalendarDays, Circle, Hash } from 'lucide-react'
import { ActiveFilterChips, DataTableToolbar, SortControl } from '@/components/shared/data-table-controls'
import { AddFilter, FacetedFilter, FilterOptionList } from '@/components/shared/filter-menus'
import { DateRangeFilter } from '@/components/shared/date-range-filter'
import { Input } from '@/components/ui/input'
import { Button } from '@/components/ui/button'
import { usePreferences } from '@/providers/preferences-context'
import { useAdminAuth } from '../auth/context'
import type { Params } from '../management/data'
import type { ReviewKind } from './data'
import { reportTargetPermission } from './data'
import { reviewMessages } from './messages'

function TextFilter({ label, value, numeric, apply }: { label: string; value: string; numeric?: boolean; apply: (value: string) => void }) {
  const [draft, setDraft] = useState(value)
  const { language } = usePreferences(), m = reviewMessages(language)
  return <form className="grid gap-3 p-2" onSubmit={(event) => { event.preventDefault(); apply(draft.trim()) }}>
    <Input aria-label={label} autoFocus maxLength={numeric ? 18 : 50} inputMode={numeric ? 'numeric' : 'text'} pattern={numeric ? '[1-9][0-9]{0,17}' : undefined} value={draft} onChange={(event) => setDraft(event.target.value)} />
    <Button type="submit">{m.apply}</Button>
  </form>
}
export function ReviewFilters({ kind, params, apply, defaultDirection = 'desc' }: { kind: ReviewKind; params: Params; apply: (params: Params) => void; defaultDirection?: 'asc' | 'desc' }) {
  const { language } = usePreferences(), m = reviewMessages(language), { admin, permissions } = useAdminAuth()
  const [search, setSearch] = useState(String(params.search ?? ''))
  const timer = useRef<ReturnType<typeof setTimeout> | undefined>(undefined), latest = useRef({ params, apply })
  useEffect(() => { latest.current = { params, apply } }, [params, apply])
  useEffect(() => () => clearTimeout(timer.current), [])
  const valid = search === '' || /^[1-9][0-9]{0,17}$/.test(search)
  const statuses = kind === 'reports' ? ['pending', 'under_review', 'resolved', 'dismissed'] : kind === 'appeals' ? ['pending', 'under_review', 'approved', 'rejected', 'withdrawn'] : ['active', 'expired', 'revoked']
  const types = ['user', 'tracker', 'entry', 'post', 'comment', ...(kind === 'reports' ? ['message', 'creator_profile', 'product', 'product_version'] : [])]
    .filter((type) => permissions.has(reportTargetPermission(type)))
  const fields: { key: string; values?: string[]; dates?: boolean; numeric?: boolean }[] = [
    { key: 'status', values: statuses },
    ...(kind === 'reports' ? [{ key: 'priority', values: ['urgent', 'high', 'normal', 'low'] }, { key: 'reason' }] : [{ key: 'action_type', values: ['warning', 'suspend_account', 'ban_account', 'restrict_distribution'] }]),
    ...(kind !== 'appeals' ? [{ key: 'target_type', values: types }] : []),
    ...(kind === 'moderation-actions' ? [{ key: 'issuer_role', values: ['admin', 'super_admin'] }, { key: 'report_id', numeric: true }]
      : admin?.role === 'super_admin' ? [{ key: 'inactive_reviewer', values: ['1', '0'] }] : []),
    { key: 'created', dates: true },
  ]
  const options = (values: string[]) => [{ value: '', label: m.all, icon: <Circle size={14} /> }, ...values.map((value) => ({ value, label: value === '1' ? m.yes : value === '0' ? m.no : m[value] ?? value, icon: <Circle size={14} /> }))]
  function commit(changes: Params) {
    clearTimeout(timer.current)
    apply(Object.fromEntries(Object.entries({ ...params, ...(kind !== 'moderation-actions' ? { search: valid ? search || undefined : params.search } : {}), ...changes }).filter(([, value]) => value !== '' && value !== undefined)))
  }
  function editor(field: typeof fields[number], close: () => void) {
    if (field.values) return <FilterOptionList label={m[field.key]} options={options(field.values)} value={String(params[field.key] ?? '')} choose={(value) => { commit({ [field.key]: value }); close() }} />
    if (field.dates) return <DateRangeFilter from={String(params.created_from ?? '')} to={String(params.created_to ?? '')} labels={m} language={language} apply={(created_from, created_to) => { commit({ created_from, created_to }); close() }} />
    return <TextFilter label={m[field.key]} numeric={field.numeric} value={String(params[field.key] ?? '')} apply={(value) => { commit({ [field.key]: value }); close() }} />
  }
  const active = fields.filter((field) => field.dates ? params.created_from || params.created_to : params[field.key] !== undefined)
  return <div className="grid gap-3">
    {kind === 'moderation-actions' ? <div className="flex flex-wrap items-center gap-2">{controls()}</div> : <DataTableToolbar search={search} searchLabel={m.searchId} searchMaxLength={18} onSearch={(value) => {
      setSearch(value); clearTimeout(timer.current)
      if (value === '' || /^[1-9][0-9]{0,17}$/.test(value)) timer.current = setTimeout(() => latest.current.apply({ ...latest.current.params, search: value || undefined }), 350)
    }}>{controls()}</DataTableToolbar>}
    {!valid && <p role="alert" className="text-xs text-destructive">{m.numeric}</p>}
    <ActiveFilterChips editLabel={m.editFilter} removeLabel={m.removeFilter} clearLabel={m.clearFilters} clear={() => { setSearch(''); commit(Object.fromEntries(Object.keys(params).filter((key) => !['sort_by', 'sort_direction', 'per_page'].includes(key)).map((key) => [key, undefined]))) }} chips={[
      ...(params.search ? [{ key: 'search', label: m.searchId + ': ' + params.search, remove: () => { setSearch(''); commit({ search: undefined }) } }] : []),
      ...active.map((field) => ({ key: field.key, label: m[field.key] + ': ' + (field.dates ? (params.created_from || '…') + ' – ' + (params.created_to || '…') : m[String(params[field.key])] ?? String(params[field.key])),
        editor: (close: () => void) => editor(field, close), remove: () => commit(field.dates ? { created_from: undefined, created_to: undefined } : { [field.key]: undefined }) })),
    ]} />
  </div>
  function controls() {
    return <><FacetedFilter label={m.status} value={String(params.status ?? '')} options={options(statuses)} change={(value) => commit({ status: value })} />
      <AddFilter label={m.addFilter} backLabel={m.back} fields={fields.filter((field) => field.key !== 'status' && !active.includes(field)).map((field) => ({ key: field.key, label: m[field.key], icon: field.dates ? <CalendarDays size={14} /> : <Hash size={14} />, editor: (close) => editor(field, close) }))} />
      {kind === 'appeals' ? <SortControl field={String(params.sort_by ?? 'created_at')} direction={String(params.sort_direction ?? defaultDirection)} options={['id', 'created_at'].map((value) => ({ value, label: m[value] }))} labels={m} change={(sort_by, sort_direction) => commit({ sort_by, sort_direction })} />
        : <span className="text-xs text-muted-foreground">{kind === 'reports' ? m.fixedReports : m.fixedActions}</span>}
    </>
  }
}
