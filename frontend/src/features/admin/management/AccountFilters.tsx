import { useEffect, useRef, useState } from 'react'
import { Ban, CalendarDays, CheckCircle2, Circle, Clock3, Eye, Mail, ShieldCheck, Star, UserRound } from 'lucide-react'
import { ActiveFilterChips, DataTableToolbar, SortControl } from '@/components/shared/data-table-controls'
import { AddFilter, FacetedFilter, FilterOptionList } from '@/components/shared/filter-menus'
import type { FilterOption } from '@/components/shared/filter-menus'
import { DateRangeFilter } from '@/components/shared/date-range-filter'
import { useAdminAuth } from '../auth/context'
import { usePreferences } from '@/providers/preferences-context'
import { managementMessages } from './messages'
import { labelValue } from './data'
import type { Params } from './data'

function optionIcon(value: string) {
  if (['active', '1', 'verified'].includes(value)) return <CheckCircle2 size={15} className="text-primary" />
  if (['banned', 'deactivated', 'inactive'].includes(value)) return <Ban size={15} className="text-destructive" />
  if (['suspended', 'pending_enrollment', 'pending_deletion', 'recovery_required'].includes(value)) return <Clock3 size={15} className="text-amber-500" />
  return <Circle size={15} className="text-muted-foreground" />
}

export function AccountFilters({ administrators, params, apply }: { administrators: boolean; params: Params; apply: (params: Params) => void }) {
  const { language } = usePreferences()
  const { permissions } = useAdminAuth()
  const m = managementMessages(language)
  const [search, setSearch] = useState(String(params.search ?? ''))
  const timer = useRef<ReturnType<typeof setTimeout> | undefined>(undefined)
  const latest = useRef({ params, apply })
  useEffect(() => { latest.current = { params, apply } }, [params, apply])
  useEffect(() => () => clearTimeout(timer.current), [])
  const quick = { key: administrators ? 'enrollment_status' : 'status', label: administrators ? m.enrollment : m.status,
    values: administrators ? ['active', 'inactive', 'pending_enrollment', 'recovery_required'] : ['active', 'suspended', 'banned', 'deactivated', 'pending_deletion'], icon: <Circle size={15} /> }
  const fields = administrators ? [{ key: 'role', label: m.role, values: ['admin', 'super_admin'], icon: <ShieldCheck size={15} /> }, { key: 'is_active', label: m.active, values: ['1', '0'], icon: <CheckCircle2 size={15} /> }]
    : [{ key: 'email_verified', label: m.verified, values: ['1', '0'], icon: <Mail size={15} /> }, { key: 'account_visibility', label: m.visibility, values: ['private', 'public'], icon: <Eye size={15} /> },
      { key: 'age_group', label: m.age, values: ['adult', 'minor', 'unknown'], icon: <UserRound size={15} /> },
      ...(permissions.has('creators.view') ? [{ key: 'is_creator', label: m.creator, values: ['1', '0'], icon: <ShieldCheck size={15} /> }] : []),
      ...(permissions.has('plans.view') && permissions.has('subscriptions.view') ? [{ key: 'plan', label: m.plan, values: ['free', 'premium'], icon: <Star size={15} /> }] : [])]
  const active = [quick, ...fields].filter(({ key }) => params[key] !== undefined && params[key] !== '')
  const hasRange = Boolean(params.registered_from || params.registered_to)
  function commit(changes: Params) {
    clearTimeout(timer.current)
    apply(Object.fromEntries(Object.entries({ ...params, search: search.trim() || undefined, ...changes }).filter(([, value]) => value !== '' && value !== undefined)))
  }
  function options(values: string[]): FilterOption[] {
    return [{ value: '', label: m.all, icon: <Circle size={15} className="text-muted-foreground" /> }, ...values.map((value) => ({ value, label: labelValue(value === '1' ? true : value === '0' ? false : value, language), icon: optionIcon(value) }))]
  }
  function editor(field: typeof quick, close: () => void) {
    return <FilterOptionList label={field.label} options={options(field.values)} value={String(params[field.key] ?? '')} choose={(value) => { commit({ [field.key]: value }); close() }} />
  }
  function rangeEditor(close: () => void) {
    return <DateRangeFilter from={String(params.registered_from ?? '')} to={String(params.registered_to ?? '')} language={language} labels={m}
      apply={(registered_from, registered_to) => { commit({ registered_from, registered_to }); close() }} />
  }
  const categories = fields.filter(({ key }) => params[key] === undefined || params[key] === '').map((field) => ({ ...field, editor: (close: () => void) => editor(field, close) }))
  const sorts = [['created_at', m.registered], ['id', m.id], ['username', m.username], ['full_name', m.name], ...(administrators ? [['email', m.email], ['last_login_at', m.lastLogin]] : [['account_status', m.status]])]
  function clear() {
    setSearch(''); commit(Object.fromEntries([...active.map(({ key }) => [key, undefined]), ['search', undefined], ['registered_from', undefined], ['registered_to', undefined]]))
  }
  return <div className="grid gap-3">
    <DataTableToolbar search={search} searchLabel={m.search} searchMaxLength={administrators ? 100 : 120} onSearch={(value) => {
      setSearch(value); clearTimeout(timer.current); timer.current = setTimeout(() => latest.current.apply({ ...latest.current.params, search: value.trim() || undefined }), 350)
    }}>
      <FacetedFilter label={quick.label} value={String(params[quick.key] ?? '')} options={options(quick.values)} change={(value) => commit({ [quick.key]: value })} />
      <AddFilter label={m.addFilter} backLabel={m.back} fields={[...categories, ...(!hasRange ? [{ key: 'registration', label: m.registration, icon: <CalendarDays size={15} />, editor: rangeEditor }] : [])]} />
      <SortControl field={String(params.sort_by ?? 'created_at')} direction={String(params.sort_direction ?? 'desc')} labels={m}
        options={sorts.map(([value, label]) => ({ value, label }))} change={(sort_by, sort_direction) => commit({ sort_by, sort_direction })} />
    </DataTableToolbar>
    <ActiveFilterChips editLabel={m.editFilter} removeLabel={m.removeFilter} clearLabel={m.clearFilters} clear={clear} chips={[
      ...(params.search ? [{ key: 'search', label: m.search + ': ' + params.search, remove: () => { setSearch(''); commit({ search: undefined }) } }] : []),
      ...active.map((field) => ({ key: field.key, label: field.label + ': ' + labelValue(params[field.key] === '1' ? true : params[field.key] === '0' ? false : params[field.key], language),
        editor: (close: () => void) => editor(field, close), remove: () => commit({ [field.key]: undefined }) })),
      ...(hasRange ? [{ key: 'registration', label: m.registration + ': ' + (params.registered_from || '…') + ' – ' + (params.registered_to || '…'), editor: rangeEditor,
        remove: () => commit({ registered_from: undefined, registered_to: undefined }) }] : []),
    ]} />
  </div>
}
