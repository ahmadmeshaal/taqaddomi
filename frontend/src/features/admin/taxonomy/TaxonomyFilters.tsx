import { useEffect, useRef, useState } from 'react'
import { CheckCircle2, Circle, CircleOff } from 'lucide-react'
import { ActiveFilterChips, DataTableToolbar, SortControl } from '@/components/shared/data-table-controls'
import { FacetedFilter, FilterOptionList } from '@/components/shared/filter-menus'
import { usePreferences } from '@/providers/preferences-context'
import type { Params } from '../management/data'
import type { TaxonomyKind } from './data'
import { taxonomyMessages } from './messages'

export function TaxonomyFilters({ kind, params, apply }: { kind: TaxonomyKind; params: Params; apply: (params: Params) => void }) {
  const { language } = usePreferences()
  const m = taxonomyMessages(language)
  const [search, setSearch] = useState(String(params.search ?? ''))
  const timer = useRef<ReturnType<typeof setTimeout> | undefined>(undefined)
  const latest = useRef({ params, apply })
  useEffect(() => { latest.current = { params, apply } }, [params, apply])
  useEffect(() => () => clearTimeout(timer.current), [])
  const options = [{ value: '', label: m.all, icon: <Circle size={15} /> }, { value: '1', label: m.active, icon: <CheckCircle2 size={15} className="text-primary" /> },
    { value: '0', label: m.inactive, icon: <CircleOff size={15} className="text-muted-foreground" /> }]
  const status = options.find((option) => option.value === params.is_active)?.label
  const sorts = [['created_at', m.created], ['updated_at', m.updated], ['id', m.id], ['slug', m.slug], ['trackers_count', m.trackers],
    ...(kind === 'categories' ? [['name_en', m.name_en], ['name_ar', m.name_ar], ['interested_users_count', m.interests]] : [['name', m.name]])]
  function commit(changes: Params) {
    clearTimeout(timer.current)
    apply(Object.fromEntries(Object.entries({ ...params, search: search.trim() || undefined, ...changes }).filter(([, value]) => value !== '' && value !== undefined)))
  }
  return <div className="grid gap-3">
    <DataTableToolbar search={search} searchLabel={m.search} searchMaxLength={100} onSearch={(value) => {
      setSearch(value); clearTimeout(timer.current); timer.current = setTimeout(() => latest.current.apply({ ...latest.current.params, search: value.trim() || undefined }), 350)
    }}>
      <FacetedFilter label={m.status} value={String(params.is_active ?? '')} options={options} change={(is_active) => commit({ is_active })} />
      <SortControl field={String(params.sort_by ?? 'created_at')} direction={String(params.sort_direction ?? 'desc')} labels={m}
        options={sorts.map(([value, label]) => ({ value, label }))} change={(sort_by, sort_direction) => commit({ sort_by, sort_direction })} />
    </DataTableToolbar>
    <ActiveFilterChips editLabel={m.editFilter} removeLabel={m.removeFilter} clearLabel={m.clearFilters} clear={() => { setSearch(''); commit({ search: undefined, is_active: undefined }) }} chips={[
      ...(params.search ? [{ key: 'search', label: m.search + ': ' + params.search, remove: () => { setSearch(''); commit({ search: undefined }) } }] : []),
      ...(status ? [{ key: 'is_active', label: m.status + ': ' + status, remove: () => commit({ is_active: undefined }),
        editor: (close: () => void) => <FilterOptionList label={m.status} value={String(params.is_active)} options={options} choose={(is_active) => { commit({ is_active }); close() }} /> }] : []),
    ]} />
  </div>
}
