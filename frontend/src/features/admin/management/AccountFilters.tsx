import { useState } from 'react'
import { Input } from '@/components/ui/input'
import { Button } from '@/components/ui/button'
import { Label } from '@/components/ui/label'
import { useAdminAuth } from '../auth/context'
import { usePreferences } from '@/providers/preferences-context'
import { managementMessages } from './messages'
import { labelValue } from './data'
import type { Params } from './data'

export function AccountFilters({ administrators, apply }: { administrators: boolean; apply: (params: Params) => void }) {
  const { language } = usePreferences()
  const { permissions } = useAdminAuth()
  const m = managementMessages(language)
  const [draft, setDraft] = useState<Record<string, string>>({ sort_by: 'created_at', sort_direction: 'desc', per_page: '20' })
  function select(key: string, label: string, options: string[]) {
    return <div className="grid gap-2" key={key}><Label htmlFor={'filter-' + key}>{label}</Label>
      <select className="dashboard-select" id={'filter-' + key} value={draft[key] ?? ''} onChange={(event) => setDraft({ ...draft, [key]: event.target.value })}>
        {!['sort_by', 'sort_direction', 'per_page'].includes(key) && <option value="">{m.all}</option>}
        {options.map((option) => <option key={option} value={option}>{labelValue(option === '1' ? true : option === '0' ? false : option, language)}</option>)}
      </select></div>
  }
  return <form className="mb-5 grid gap-4 rounded-xl border bg-card p-4" onSubmit={(event) => {
    event.preventDefault()
    apply(Object.fromEntries(Object.entries(draft).filter(([, value]) => value !== '')))
  }}>
    <div className="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
      <div className="grid gap-2"><Label htmlFor="account-search">{m.search}</Label><Input id="account-search" maxLength={administrators ? 100 : 120}
        value={draft.search ?? ''} onChange={(event) => setDraft({ ...draft, search: event.target.value })} /></div>
      {select(administrators ? 'enrollment_status' : 'status', m.status, administrators ? ['active', 'inactive', 'pending_enrollment', 'recovery_required'] : ['active', 'suspended', 'banned', 'deactivated', 'pending_deletion'])}
      {administrators ? <>{select('role', m.role, ['admin', 'super_admin'])}{select('is_active', m.active, ['1', '0'])}</> : <>
        {select('email_verified', m.verified, ['1', '0'])}{select('account_visibility', m.visibility, ['private', 'public'])}
        {select('age_group', m.age, ['adult', 'minor', 'unknown'])}
        {permissions.has('creators.view') && select('is_creator', m.creator, ['1', '0'])}
        {permissions.has('plans.view') && permissions.has('subscriptions.view') && select('plan', m.plan, ['free', 'premium'])}
      </>}
      {(['registered_from', 'registered_to'] as const).map((key) => <div className="grid gap-2" key={key}>
        <Label htmlFor={'filter-' + key}>{key === 'registered_from' ? m.from : m.to}</Label><Input id={'filter-' + key} type="date"
          min={key === 'registered_to' ? draft.registered_from : undefined} value={draft[key] ?? ''} onChange={(event) => setDraft({ ...draft, [key]: event.target.value })} />
      </div>)}
      <div className="grid gap-2"><Label htmlFor="filter-sort">{m.sort}</Label><select className="dashboard-select" id="filter-sort"
        value={draft.sort_by} onChange={(event) => setDraft({ ...draft, sort_by: event.target.value })}>
        {[['created_at', m.registered], ['id', m.id], ['username', m.username], ['full_name', m.name],
          ...(administrators ? [['email', m.email], ['last_login_at', m.lastLogin]] : [['account_status', m.status]])].map(([key, label]) => <option key={key} value={key}>{label}</option>)}
      </select></div>
      {select('sort_direction', m.direction, ['desc', 'asc'])}
      {select('per_page', m.perPage, ['10', '20', '50', '100'])}
    </div>
    <div className="flex gap-2"><Button type="submit">{m.apply}</Button><Button variant="outline" type="button" onClick={() => {
      const defaults = { sort_by: 'created_at', sort_direction: 'desc', per_page: '20' }
      setDraft(defaults); apply(defaults)
    }}>{m.reset}</Button></div>
  </form>
}
