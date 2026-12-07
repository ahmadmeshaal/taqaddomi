import { useEffect, useRef, useState } from 'react'
import { CalendarDays, Circle, Hash } from 'lucide-react'
import { Link } from 'react-router'
import { Button } from '@/components/ui/button'
import { Input } from '@/components/ui/input'
import { FormField } from '@/components/shared/admin-components'
import { ActiveFilterChips, DataTableToolbar, SortControl } from '@/components/shared/data-table-controls'
import { AddFilter, FacetedFilter, FilterOptionList } from '@/components/shared/filter-menus'
import { DateRangeFilter } from '@/components/shared/date-range-filter'
import { usePreferences } from '@/providers/preferences-context'
import type { Params } from '../management/data'
import { isTracking } from './data'
import type { Kind } from './data'
import { contentMessages } from './messages'

function IdFilter({ label, value, apply }: { label: string; value: string; apply: (value: string) => void }) {
  const [draft, setDraft] = useState(value)
  const { language } = usePreferences(), m = contentMessages(language)
  return <form className="grid gap-3 p-2" onSubmit={(event) => { event.preventDefault(); apply(draft) }}>
    <FormField id="content-filter-id" label={label}>{(props) => <Input {...props} autoFocus inputMode="numeric" pattern="[1-9][0-9]*" value={draft} onChange={(event) => setDraft(event.target.value)} />}</FormField>
    <Button type="submit">{m.apply}</Button>
  </form>
}
export function ContentFilters({ kind, params, apply }: { kind: Kind; params: Params; apply: (params: Params) => void }) {
  const { language } = usePreferences(), m = contentMessages(language), tracking = isTracking(kind)
  const [search, setSearch] = useState(String(params.search ?? ''))
  const timer = useRef<ReturnType<typeof setTimeout> | undefined>(undefined), latest = useRef({ params, apply })
  useEffect(() => { latest.current = { params, apply } }, [params, apply])
  useEffect(() => () => clearTimeout(timer.current), [])
  const valid = /^[0-9]*$/.test(search)
  const quick = tracking ? 'type' : 'moderation_status'
  const fields: { key: string; values?: string[]; dates?: boolean; label: string }[] = tracking
    ? [{ key: 'type', values: ['journey', 'habit'], label: m.type }, { key: 'status', values: ['active', 'completed'], label: m.status },
      { key: 'is_archived', values: ['1', '0'], label: m.is_archived }, { key: 'category_id', label: m.category_id }, { key: 'tag_id', label: m.tag_id }, ...(kind === 'entries' ? [{ key: 'tracker_id', label: m.tracker_id }] : [])]
    : [{ key: 'moderation_status', values: ['restricted', 'unrestricted'], label: m.moderation_status }, { key: 'created', dates: true, label: m.created },
      ...(kind === 'posts' ? [{ key: 'post_type', values: ['standalone', 'entry_linked'], label: m.post_type }, { key: 'status', values: ['published', 'unpublished', 'removed'], label: m.status }, { key: 'published', dates: true, label: m.publication }]
        : [{ key: 'comment_type', values: ['top_level', 'reply'], label: m.comment_type }, { key: 'post_id', label: m.post_id }])]
  const options = (values: string[]) => [{ value: '', label: m.all, icon: <Circle size={14} /> }, ...values.map((value) => ({ value, label: value === '1' ? m.yes : value === '0' ? m.no : (m as Record<string, string>)[value] ?? value, icon: <Circle size={14} /> }))]
  function commit(changes: Params) {
    clearTimeout(timer.current)
    apply(Object.fromEntries(Object.entries({ ...params, search: valid ? search || undefined : params.search, ...changes }).filter(([, value]) => value !== '' && value !== undefined)))
  }
  function editor(field: typeof fields[number], close: () => void) {
    if (field.values) return <FilterOptionList label={field.label} options={options(field.values)} value={String(params[field.key] ?? '')} choose={(value) => { commit({ [field.key]: value }); close() }} />
    if (field.dates) return <DateRangeFilter from={String(params[field.key + '_from'] ?? '')} to={String(params[field.key + '_to'] ?? '')} language={language} labels={m}
      apply={(from, to) => { commit({ [field.key + '_from']: from, [field.key + '_to']: to }); close() }} />
    return <IdFilter label={field.label} value={String(params[field.key] ?? '')} apply={(value) => { commit({ [field.key]: value }); close() }} />
  }
  const active = fields.filter((field) => field.dates ? params[field.key + '_from'] || params[field.key + '_to'] : params[field.key] !== undefined)
  const sortKeys = tracking ? ['id', 'created_at', 'updated_at'] : kind === 'posts' ? ['id', 'created_at', 'published_at', 'status'] : ['id', 'created_at']
  return <div className="grid gap-3"><DataTableToolbar search={search} searchLabel={m.searchId} searchMaxLength={100} onSearch={(value) => {
    setSearch(value); clearTimeout(timer.current)
    if (/^[0-9]*$/.test(value)) timer.current = setTimeout(() => latest.current.apply({ ...latest.current.params, search: value || undefined }), 350)
  }}>
    <FacetedFilter label={(m as Record<string, string>)[quick]} value={String(params[quick] ?? '')} options={options(fields.find((field) => field.key === quick)!.values!)} change={(value) => commit({ [quick]: value })} />
    <AddFilter label={m.addFilter} backLabel={m.back} fields={fields.filter((field) => field.key !== quick && !active.includes(field)).map((field) => ({ key: field.key, label: field.label,
      icon: field.dates ? <CalendarDays size={14} /> : <Hash size={14} />, editor: (close) => editor(field, close) }))} />
    <SortControl field={String(params.sort_by ?? 'created_at')} direction={String(params.sort_direction ?? 'desc')} options={sortKeys.map((value) => ({ value, label: (m as Record<string, string>)[value] ?? value }))} labels={m} change={(sort_by, sort_direction) => commit({ sort_by, sort_direction })} />
    {valid && search && <Button variant="ghost" nativeButton={false} render={<Link to={'/admin/' + kind + '/' + search} />}>{m.openId}</Button>}
  </DataTableToolbar>
    {!valid && <p role="alert" className="text-xs text-destructive">{m.numeric}</p>}
    <ActiveFilterChips editLabel={m.editFilter} removeLabel={m.removeFilter} clearLabel={m.clearFilters} clear={() => { setSearch(''); commit(Object.fromEntries(Object.keys(params).filter((key) => !['sort_by', 'sort_direction', 'per_page'].includes(key)).map((key) => [key, undefined]))) }} chips={[
      ...(params.search ? [{ key: 'search', label: m.searchId + ': ' + params.search, remove: () => { setSearch(''); commit({ search: undefined }) } }] : []),
      ...active.map((field) => ({ key: field.key, label: field.label + ': ' + (field.dates ? (params[field.key + '_from'] || '…') + ' – ' + (params[field.key + '_to'] || '…') : options(field.values ?? []).find((option) => option.value === params[field.key])?.label ?? String(params[field.key])),
        editor: (close: () => void) => editor(field, close), remove: () => commit(field.dates ? { [field.key + '_from']: undefined, [field.key + '_to']: undefined } : { [field.key]: undefined }) })),
    ]} />
  </div>
}
