import { useEffect, useRef, useState } from 'react'
import { Input } from '@/components/ui/input'
import { Button } from '@/components/ui/button'
import { Label } from '@/components/ui/label'
import { ActiveFilterChips, AdvancedFilters, DataTableToolbar, SortControl } from '@/components/shared/data-table-controls'
import { useAdminAuth } from '../auth/context'
import { usePreferences } from '@/providers/preferences-context'
import { managementMessages } from './messages'
import { labelValue } from './data'
import type { Params } from './data'

type Field = { key: string; label: string; options?: string[] }
function AdvancedAccountFields({ fields, dates, params, apply, close }: { fields: Field[]; dates: Field[]; params: Params; apply: (params: Params) => void; close: () => void }) {
  const { language } = usePreferences()
  const m = managementMessages(language)
  const [draft, setDraft] = useState<Params>(() => Object.fromEntries([...fields, ...dates].map(({ key }) => [key, params[key]])))
  function fieldControl(field: Field) {
    const value = String(draft[field.key] ?? '')
    const change = (value: string) => setDraft({ ...draft, [field.key]: value })
    return <div key={field.key} className="grid min-w-0 gap-1.5"><Label htmlFor={'filter-' + field.key}>{field.label}</Label>
      {field.options ? <select className="dashboard-select h-9!" id={'filter-' + field.key} value={value} onChange={(event) => change(event.target.value)}>
        <option value="">{m.all}</option>{field.options.map((option) => <option key={option} value={option}>{labelValue(option === '1' ? true : option === '0' ? false : option, language)}</option>)}
      </select> : <Input id={'filter-' + field.key} className="h-9" type="date" min={field.key === 'registered_to' ? String(draft.registered_from ?? '') : undefined} value={value} onChange={(event) => change(event.target.value)} />}
    </div>
  }
  return <form className="flex min-h-0 flex-1 flex-col" onSubmit={(event) => { event.preventDefault(); apply(draft); close() }}>
    <div className="grid gap-6 overflow-y-auto p-5">
      <fieldset className="grid gap-4"><legend className="mb-3 font-semibold">{m.accountFilters}</legend>{fields.map(fieldControl)}</fieldset>
      <fieldset className="grid gap-4"><legend className="mb-3 font-semibold">{m.registration}</legend>{dates.map(fieldControl)}</fieldset>
    </div>
    <div className="mt-auto flex flex-wrap justify-end gap-2 border-t p-4">
      <Button variant="ghost" type="button" onClick={close}>{m.cancel}</Button>
      <Button variant="outline" type="button" onClick={() => { apply(Object.fromEntries([...fields, ...dates].map(({ key }) => [key, undefined]))); close() }}>{m.reset}</Button>
      <Button type="submit">{m.apply}</Button>
    </div>
  </form>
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
  const quick: Field = { key: administrators ? 'enrollment_status' : 'status', label: administrators ? m.enrollment : m.status,
    options: administrators ? ['active', 'inactive', 'pending_enrollment', 'recovery_required'] : ['active', 'suspended', 'banned', 'deactivated', 'pending_deletion'] }
  const fields: Field[] = administrators ? [{ key: 'role', label: m.role, options: ['admin', 'super_admin'] }, { key: 'is_active', label: m.active, options: ['1', '0'] }]
    : [{ key: 'email_verified', label: m.verified, options: ['1', '0'] }, { key: 'account_visibility', label: m.visibility, options: ['private', 'public'] }, { key: 'age_group', label: m.age, options: ['adult', 'minor', 'unknown'] },
      ...(permissions.has('creators.view') ? [{ key: 'is_creator', label: m.creator, options: ['1', '0'] }] : []),
      ...(permissions.has('plans.view') && permissions.has('subscriptions.view') ? [{ key: 'plan', label: m.plan, options: ['free', 'premium'] }] : [])]
  const dates: Field[] = [{ key: 'registered_from', label: m.from }, { key: 'registered_to', label: m.to }]
  const active = [{ key: 'search', label: m.search }, quick, ...fields, ...dates].filter(({ key }) => params[key] !== undefined && params[key] !== '')
  const sorts = [['created_at', m.registered], ['id', m.id], ['username', m.username], ['full_name', m.name], ...(administrators ? [['email', m.email], ['last_login_at', m.lastLogin]] : [['account_status', m.status]])]
  function commit(changes: Params) {
    clearTimeout(timer.current)
    apply(Object.fromEntries(Object.entries({ ...params, search: search.trim() || undefined, ...changes }).filter(([, value]) => value !== '' && value !== undefined)))
  }
  function clear() { setSearch(''); commit(Object.fromEntries([...active.map(({ key }) => [key, undefined]), ['search', undefined]])) }
  return <div className="grid gap-3">
    <DataTableToolbar search={search} searchLabel={m.search} searchMaxLength={administrators ? 100 : 120} onSearch={(value) => {
      setSearch(value); clearTimeout(timer.current); timer.current = setTimeout(() => latest.current.apply({ ...latest.current.params, search: value.trim() || undefined }), 350)
    }}>
      <div className="min-w-36 flex-1 sm:max-w-44"><Label className="sr-only" htmlFor={'filter-' + quick.key}>{quick.label}</Label>
        <select id={'filter-' + quick.key} className="dashboard-select h-9! w-full" value={String(params[quick.key] ?? '')} onChange={(event) => commit({ [quick.key]: event.target.value })}>
          <option value="">{quick.label}: {m.all}</option>{quick.options?.map((option) => <option key={option} value={option}>{labelValue(option, language)}</option>)}
        </select>
      </div>
      <AdvancedFilters title={m.advanced} description={m.advancedHelp} language={language} count={[...fields, ...dates].filter(({ key }) => params[key] !== undefined && params[key] !== '').length}>
        {(close) => <AdvancedAccountFields fields={fields} dates={dates} params={params} apply={commit} close={close} />}
      </AdvancedFilters>
      <SortControl label={m.sort} value={String(params.sort_by ?? 'created_at') + ':' + String(params.sort_direction ?? 'desc')}
        options={sorts.flatMap(([key, label]) => ['desc', 'asc'].map((direction) => ({ value: key + ':' + direction, label: label + ' · ' + m[direction as 'asc' | 'desc'] })))}
        change={(value) => { const [sort_by, sort_direction] = value.split(':'); commit({ sort_by, sort_direction }) }} />
    </DataTableToolbar>
    <ActiveFilterChips removeLabel={m.removeFilter} clearLabel={m.clearFilters} clear={clear} chips={active.map(({ key, label }) => ({ key,
      label: label + ': ' + (key === 'search' || key.startsWith('registered_') ? String(params[key]) : labelValue(params[key] === '1' ? true : params[key] === '0' ? false : params[key], language)),
      remove: () => { if (key === 'search') setSearch(''); commit({ [key]: undefined }) },
    }))} />
  </div>
}
