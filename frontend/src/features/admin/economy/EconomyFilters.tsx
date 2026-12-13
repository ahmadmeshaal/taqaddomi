import { useEffect, useRef, useState } from 'react'
import { CalendarDays, Circle, Hash } from 'lucide-react'
import { DataTableToolbar, ActiveFilterChips, SortControl } from '@/components/shared/data-table-controls'
import { AddFilter, FacetedFilter, FilterOptionList } from '@/components/shared/filter-menus'
import { DateRangeFilter } from '@/components/shared/date-range-filter'
import { Input } from '@/components/ui/input'
import { Button } from '@/components/ui/button'
import { usePreferences } from '@/providers/preferences-context'
import type { Params } from '../management/data'
import type { EconomyKind } from './data'
import { economy } from './data'
import { economyMessages } from './messages'

function ValueEditor({ label, value, pattern, max = 18, choose }: { label: string; value: string; pattern?: string; max?: number; choose: (value: string) => void }) {
  const [draft, setDraft] = useState(value), { language } = usePreferences(), m = economyMessages(language)
  return <form className="grid gap-3 p-2" onSubmit={(event) => { event.preventDefault(); choose(draft.trim()) }}><Input autoFocus aria-label={label} maxLength={max} pattern={pattern} value={draft} onChange={(event) => setDraft(event.target.value)} /><Button type="submit">{m.apply}</Button></form>
}
export function EconomyFilters({ kind, params, apply }: { kind: EconomyKind; params: Params; apply: (params: Params) => void }) {
  const { language } = usePreferences(), m = economyMessages(language), config = economy[kind]
  const [search, setSearch] = useState(String(params.search ?? ''))
  const timer = useRef<ReturnType<typeof setTimeout> | undefined>(undefined), latest = useRef({ params, apply })
  useEffect(() => { latest.current = { params, apply } }, [params, apply])
  useEffect(() => () => clearTimeout(timer.current), [])
  const valid = search === '' || /^[1-9][0-9]{0,17}$/.test(search)
  const fields: { key: string; values?: readonly string[]; max?: number; pattern?: string }[] = [
    { key: 'status', values: config.statuses }, { key: 'dates' },
    ...(['applications', 'creators'].includes(kind) ? [{ key: 'expertise', max: 150 }, kind === 'applications' ? { key: 'review_state', values: ['unassigned', 'assigned_to_me', 'assigned'] } : { key: 'eligibility', values: ['eligible', 'ineligible'] }] : []),
    ...(['books', 'products'].includes(kind) ? [{ key: 'creator_id', pattern: '[1-9][0-9]{0,17}' }] : []),
    ...(kind === 'products' ? [{ key: 'type', values: ['book', 'guide', 'template'] }] : []),
    ...(kind === 'purchases' ? [{ key: 'product_id', pattern: '[1-9][0-9]{0,17}' }, { key: 'version_id', pattern: '[1-9][0-9]{0,17}' }, { key: 'currency', max: 3, pattern: '[A-Z]{3}' }, { key: 'is_demo', values: ['1', '0'] }] : []),
  ]
  const options = (values: readonly string[]) => [{ value: '', label: m.all, icon: <Circle size={14} /> }, ...values.map((value) => ({ value, label: value === '1' ? m.demo : value === '0' ? m.nonDemo : m[value] ?? value, icon: <Circle size={14} /> }))]
  function commit(changes: Params) {
    clearTimeout(timer.current)
    apply(Object.fromEntries(Object.entries({ ...params, search: valid ? search || undefined : params.search, ...changes }).filter(([, value]) => value !== '' && value !== undefined)))
  }
  function editor(field: typeof fields[number], close: () => void) {
    if (field.key === 'dates') return <DateRangeFilter from={String(params.from ?? '')} to={String(params.to ?? '')} labels={m} language={language} apply={(from, to) => { commit({ from, to }); close() }} />
    if (field.values) return <FilterOptionList label={m[field.key]} options={options(field.values)} value={String(params[field.key] ?? '')} choose={(value) => { commit({ [field.key]: value }); close() }} />
    return <ValueEditor label={m[field.key]} value={String(params[field.key] ?? '')} max={field.max} pattern={field.pattern} choose={(value) => { commit({ [field.key]: value }); close() }} />
  }
  const active = fields.filter((field) => field.key === 'dates' ? params.from || params.to : params[field.key] !== undefined)
  return <div className="grid gap-3"><DataTableToolbar search={search} searchLabel={m.searchId} searchMaxLength={18} onSearch={(value) => {
    setSearch(value); clearTimeout(timer.current)
    if (value === '' || /^[1-9][0-9]{0,17}$/.test(value)) timer.current = setTimeout(() => latest.current.apply({ ...latest.current.params, search: value || undefined }), 350)
  }}><FacetedFilter label={m.status} value={String(params.status ?? '')} options={options(config.statuses)} change={(status) => commit({ status })} />
    <AddFilter label={m.addFilter} backLabel={m.back} fields={fields.filter((field) => field.key !== 'status' && !active.includes(field)).map((field) => ({ key: field.key, label: m[field.key], icon: field.key === 'dates' ? <CalendarDays size={14} /> : <Hash size={14} />, editor: (close) => editor(field, close) }))} />
    <SortControl field={String(params.sort_by ?? (kind === 'applications' ? 'created_at' : kind === 'creators' ? 'approved_at' : 'id'))} direction={String(params.sort_direction ?? 'desc')} labels={m} options={['id', config.date].map((value) => ({ value, label: m[value] }))} change={(sort_by, sort_direction) => commit({ sort_by, sort_direction })} />
  </DataTableToolbar>
    {!valid && <p role="alert" className="text-xs text-destructive">{m.numeric}</p>}
    <ActiveFilterChips editLabel={m.editFilter} removeLabel={m.removeFilter} clearLabel={m.clearFilters} clear={() => { setSearch(''); commit(Object.fromEntries(Object.keys(params).filter((key) => !['sort_by', 'sort_direction', 'per_page'].includes(key)).map((key) => [key, undefined]))) }} chips={[
      ...(params.search ? [{ key: 'search', label: m.searchId + ': ' + params.search, remove: () => { setSearch(''); commit({ search: undefined }) } }] : []),
      ...active.map((field) => ({ key: field.key, label: m[field.key] + ': ' + (field.key === 'dates' ? (params.from || '…') + ' – ' + (params.to || '…') : field.values ? options(field.values).find((option) => option.value === String(params[field.key]))?.label : String(params[field.key])),
        editor: (close: () => void) => editor(field, close), remove: () => commit(field.key === 'dates' ? { from: undefined, to: undefined } : { [field.key]: undefined }) })),
    ]} />
  </div>
}
