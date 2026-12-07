import { useState } from 'react'
import { Link, useNavigate } from 'react-router'
import { Users } from 'lucide-react'
import { useAdminAuth } from '../auth/context'
import type { AdminPage } from '../api/adminApi'
import { DataTable, EmptyState, PageHeader, Pagination, StatCard, StatusBadge } from '@/components/shared/admin-components'
import { Button } from '@/components/ui/button'
import { Card } from '@/components/ui/card'
import { usePreferences } from '@/providers/preferences-context'
import { AccountFilters } from './AccountFilters'
import { administratorActions, userAction } from './actions'
import { MutationDialog } from './MutationDialog'
import type { MutationSpec } from './MutationDialog'
import { Result } from './shared'
import { labelValue, statusTone, useManagementQuery } from './data'
import type { Account, Params } from './data'
import { managementMessages } from './messages'

export default function AccountsPage({ administrators = false }: { administrators?: boolean }) {
  const { language } = usePreferences()
  const { admin, permissions } = useAdminAuth()
  const m = managementMessages(language)
  const navigate = useNavigate()
  const [filters, setFilters] = useState<Params>({})
  const [page, setPage] = useState(1)
  const [operation, setOperation] = useState<MutationSpec | null>(null)
  const [message, setMessage] = useState('')
  const base = administrators ? '/admins' : '/users'
  const frontend = administrators ? '/admin/administrators' : '/admin/users'
  const list = useManagementQuery<AdminPage<Account>>(base, { ...filters, page })
  const stats = useManagementQuery<Record<string, unknown>>(base + '/statistics')
  const title = administrators ? m.administrators : m.users
  function rowActions(account: Account) {
    const status = account.effective_account_status ?? account.account_status
    const actions = administrators
      ? (account.id !== admin?.id ? administratorActions(account, permissions, language) : [])
      : (['warn', 'suspend', 'ban'] as const).filter((action) => permissions.has('users.' + action)
        && (action !== 'ban' ? status === 'active' : admin?.role === 'super_admin' && ['active', 'suspended'].includes(status ?? '')))
        .map((action) => userAction(account, action, language))
    return <div className="flex flex-wrap gap-2">
      <Button size="sm" variant="outline" nativeButton={false} render={<Link to={frontend + '/' + account.id} />}>{m.view}</Button>
      {actions.filter((action) => action.title !== m.edit && action.title !== m.resend).map((action) =>
        <Button size="sm" variant="outline" key={action.path} onClick={() => setOperation(action)}>{action.title}</Button>)}
    </div>
  }
  return <>
    <PageHeader title={title} description={m.counts} action={administrators && permissions.has('admins.create') && <Button onClick={() => setOperation({
      title: m.create, target: m.admin, path: '/admins', proof: true,
      fields: [{ key: 'full_name', label: 'name', max: 80 }, { key: 'username', label: 'username', max: 24 }, { key: 'email', label: 'email', type: 'email', max: 254 }],
    })}>{m.create}</Button>} />
    {message && <p role="status" className="mb-4 text-sm">{message}</p>}
    <Result query={stats}>{(data) => <div className="metrics-grid">
      {[['total', m.total], [administrators ? 'fully_enrolled' : 'effective_temporary_restrictions', administrators ? m.enrolled : m.restrictions],
        [administrators ? 'pending_enrollment' : 'effective_permanent_restrictions', administrators ? m.pending_enrollment : m.bans]].map(([key, label]) =>
        <StatCard key={key} label={label} value={labelValue(data[key], language)} detail="" icon={<Users size={17} />} />)}
    </div>}</Result>
    <AccountFilters administrators={administrators} apply={(params) => { setPage(1); setFilters(params) }} />
    <Card className="gap-4 p-4"><Result query={list}>{(data) => <>
      <DataTable caption={title} columns={[{ id: 'name', label: m.name }, { id: 'status', label: m.status },
        { id: 'detail', label: administrators ? m.role : m.visibility }, { id: 'actions', label: m.actions }]}
        rows={data.items.map((account) => ({ id: account.id, cells: {
          name: <div className="max-w-56 whitespace-normal"><strong>{account.full_name}</strong><p className="text-xs text-muted-foreground"><bdi>@{account.username}</bdi> · #{account.id}</p></div>,
          status: <div className="flex flex-wrap gap-2"><StatusBadge tone={statusTone(administrators ? account.enrollment_status : account.account_status)}>{labelValue(administrators ? account.enrollment_status : account.account_status, language)}</StatusBadge>
            {administrators && <StatusBadge tone={account.is_active ? 'success' : 'error'}>{account.is_active ? m.active : m.inactive}</StatusBadge>}</div>,
          detail: labelValue(administrators ? account.role : account.account_visibility, language),
          actions: rowActions(account),
        } }))} empty={<EmptyState title={m.empty} description="" icon={<Users />} />} />
      <Pagination page={data.pagination.current_page} lastPage={data.pagination.last_page} onPage={setPage}
        previous={m.previous} next={m.next} label={title} summary={m.page + ' ' + data.pagination.current_page + ' · ' + data.pagination.total} />
    </>}</Result></Card>
    {operation && <MutationDialog spec={operation} close={() => setOperation(null)} success={(data) => {
      setMessage(m.done)
      if (operation.path === '/admins' && typeof data.id === 'number') navigate(frontend + '/' + data.id, { state: { delivery: (data.invitation as { delivery_status?: string } | undefined)?.delivery_status } })
    }} />}
  </>
}
