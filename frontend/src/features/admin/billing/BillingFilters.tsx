import { useEffect, useRef, useState } from 'react'
import { CalendarDays, Circle, Hash } from 'lucide-react'
import { DataTableToolbar, ActiveFilterChips, SortControl } from '@/components/shared/data-table-controls'
import { AddFilter, FacetedFilter, FilterOptionList } from '@/components/shared/filter-menus'
import { DateRangeFilter } from '@/components/shared/date-range-filter'
import { Input } from '@/components/ui/input'
import { Button } from '@/components/ui/button'
import { usePreferences } from '@/providers/preferences-context'
import type { Params } from '../management/data'
import { features } from './data'
import type { BillingKind } from './data'
import { billingMessages } from './messages'

function TextValue({ label, value, numeric, pattern, apply }: { label: string; value: string; numeric?: boolean; pattern?: string; apply: (value: string) => void }) {
  const { language } = usePreferences(), m = billingMessages(language), [draft, setDraft] = useState(value)
  return <form className="grid gap-3 p-2" onSubmit={(event) => { event.preventDefault(); apply(draft.trim()) }}><Input aria-label={label} autoFocus value={draft} maxLength={numeric ? 18 : 100} pattern={numeric ? '[1-9][0-9]{0,17}' : pattern ?? '[a-z0-9]+(-[a-z0-9]+)*'} onChange={(event) => setDraft(event.target.value)} /><Button type="submit">{m.apply}</Button></form>
}
export function BillingFilters({ kind, params, apply, models = [] }: { kind: BillingKind; params: Params; apply: (params: Params) => void; models?: string[] }) {
  const { language } = usePreferences(), m = billingMessages(language), [search, setSearch] = useState(String(params.search ?? ''))
  const timer = useRef<ReturnType<typeof setTimeout> | undefined>(undefined), latest = useRef({ params, apply })
  useEffect(() => { latest.current = { params, apply } }, [params, apply]); useEffect(() => () => clearTimeout(timer.current), [])
  const quick = kind === 'plans' ? 'is_active' : 'status', statuses = kind === 'usage' ? ['pending', 'processing', 'completed', 'failed', 'other'] : ['active', 'expired', 'cancelled']
  const fields: { key: string; values?: readonly string[]; range?: boolean; numeric?: boolean; pattern?: string }[] = [{ key: quick, values: kind === 'plans' ? ['1', '0'] : statuses },
    ...(kind === 'plans' ? [{ key: 'slug' }] : kind === 'subscriptions' ? [{ key: 'plan_slug' }, { key: 'user_id', numeric: true }, { key: 'is_demo', values: ['1', '0'] }, { key: 'temporal_status', values: ['current', 'expired', 'cancelled', 'scheduled'] }, { key: 'expires', range: true }]
      : [{ key: 'feature', values: [...features, 'other'] }, { key: 'provider', values: ['gemini', 'synthetic', 'other'] }, { key: 'model', values: models.length ? ['fixture-only', 'other', ...models] : undefined, pattern: '[A-Za-z0-9._-]+' }]),
    ...(kind !== 'usage' ? [{ key: 'dates', range: true }] : []),
  ]
  const options = (values: readonly string[]) => [{ value: '', label: m.all, icon: <Circle size={14} /> }, ...values.map((value) => ({ value, label: value === '1' ? m.yes : value === '0' ? m.no : m[value] ?? value, icon: <Circle size={14} /> }))]
  const valid = search === '' || /^[1-9][0-9]{0,17}$/.test(search)
  function commit(changes: Params) { clearTimeout(timer.current); apply(Object.fromEntries(Object.entries({ ...params, search: valid ? search || undefined : params.search, ...changes }).filter(([, value]) => value !== '' && value !== undefined))) }
  const rangeKeys = (key: string) => key === 'expires' ? ['expires_from', 'expires_to'] : ['from', 'to']
  function editor(field: typeof fields[number], close: () => void) {
    if (field.range) { const [a, b] = rangeKeys(field.key); return <DateRangeFilter from={String(params[a] ?? '')} to={String(params[b] ?? '')} labels={m} language={language} apply={(from, to) => { commit({ [a]: from, [b]: to }); close() }} /> }
    if (field.values) return <FilterOptionList label={m[field.key]} options={options(field.values)} value={String(params[field.key] ?? '')} choose={(value) => { commit({ [field.key]: value }); close() }} />
    return <TextValue label={m[field.key]} value={String(params[field.key] ?? '')} numeric={field.numeric} pattern={field.pattern} apply={(value) => { commit({ [field.key]: value }); close() }} />
  }
  const active = fields.filter((field) => field.range ? rangeKeys(field.key).some((key) => params[key]) : params[field.key] !== undefined)
  const sort = kind === 'plans' ? ['id', 'created_at', 'name', 'price'] : kind === 'subscriptions' ? ['id', 'created_at', 'starts_at', 'ends_at'] : ['id', 'created_at', 'duration_ms']
  return <div className="grid gap-3"><DataTableToolbar search={search} searchLabel={m.searchId} searchMaxLength={18} onSearch={(value) => { setSearch(value); clearTimeout(timer.current); if (value === '' || /^[1-9][0-9]{0,17}$/.test(value)) timer.current = setTimeout(() => latest.current.apply({ ...latest.current.params, search: value || undefined }), 350) }}>
    <FacetedFilter label={m[quick]} value={String(params[quick] ?? '')} options={options(kind === 'plans' ? ['1', '0'] : statuses)} change={(value) => commit({ [quick]: value })} />
    <AddFilter label={m.addFilter} backLabel={m.back} fields={fields.filter((field) => field.key !== quick && !active.includes(field)).map((field) => ({ key: field.key, label: m[field.key], icon: field.range ? <CalendarDays size={14} /> : <Hash size={14} />, editor: (close) => editor(field, close) }))} />
    <SortControl field={String(params.sort_by ?? 'id')} direction={String(params.sort_direction ?? 'desc')} options={sort.map((value) => ({ value, label: m[value] }))} labels={m} change={(sort_by, sort_direction) => commit({ sort_by, sort_direction })} />
  </DataTableToolbar>{!valid && <p role="alert">{m.numeric}</p>}
    <ActiveFilterChips editLabel={m.editFilter} removeLabel={m.removeFilter} clearLabel={m.clearFilters} clear={() => { setSearch(''); commit(Object.fromEntries(Object.keys(params).filter((key) => !['sort_by', 'sort_direction', 'per_page'].includes(key)).map((key) => [key, undefined]))) }} chips={[
      ...(params.search ? [{ key: 'search', label: m.searchId + ': ' + params.search, remove: () => { setSearch(''); commit({ search: undefined }) } }] : []),
      ...active.map((field) => ({ key: field.key, label: m[field.key] + ': ' + (field.range ? rangeKeys(field.key).map((key) => params[key] || '…').join(' – ') : options(field.values ?? []).find((value) => value.value === String(params[field.key]))?.label ?? String(params[field.key])), editor: (close: () => void) => editor(field, close),
        remove: () => commit(field.range ? Object.fromEntries(rangeKeys(field.key).map((key) => [key, undefined])) : { [field.key]: undefined }) })),
    ]} />
  </div>
}
