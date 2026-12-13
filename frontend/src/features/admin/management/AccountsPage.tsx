import { useState } from 'react'
import { Link, useNavigate } from 'react-router'
import { Ban, CheckCircle2, CircleAlert, Eye, Pause, Users } from 'lucide-react'
import { useAdminAuth } from '../auth/context'
import type { AdminPage } from '../api/adminApi'
import { DataTable, EmptyState, PageHeader, StatCard, StatusBadge } from '@/components/shared/admin-components'
import { DataTablePagination } from '@/components/shared/data-table-controls'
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
    return <div className="flex flex-wrap gap-1 sm:gap-2">
      <Button size="sm" title={m.view} className="h-auto min-h-7 max-w-full whitespace-normal py-1 max-sm:size-7 max-sm:p-0" variant="outline" nativeButton={false} render={<Link to={frontend + '/' + account.id} />}>
        <Eye className="sm:hidden" aria-hidden="true" /><span className="sr-only sm:not-sr-only">{m.view}</span>
      </Button>
      {actions.filter((action) => action.title !== m.edit && action.title !== m.resend).map((action) => {
        const Icon = action.path.endsWith('/reactivate') ? CheckCircle2 : action.path.endsWith('/suspend') ? Pause : action.path.endsWith('/warn') ? CircleAlert : Ban
        return <Button size="sm" title={action.title} className="h-auto min-h-7 max-w-full whitespace-normal py-1 max-sm:size-7 max-sm:p-0" variant="outline" key={action.path} onClick={() => setOperation(action)}>
          <Icon className="sm:hidden" aria-hidden="true" /><span className="sr-only sm:not-sr-only">{action.title}</span>
        </Button>
      })}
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
    <Card className="gap-3 p-4">
      <AccountFilters administrators={administrators} params={filters} apply={(params) => {
        if (JSON.stringify(params) !== JSON.stringify(filters)) { setPage(1); setFilters(params) }
      }} />
      <Result query={list}>{(data) => <>
      <DataTable caption={title} className="account-table [&_th]:whitespace-normal [&_td]:whitespace-normal [&_td]:break-words" columns={[{ id: 'name', label: m.name }, { id: 'status', label: administrators ? m.enrollment : m.status },
        { id: 'detail', label: administrators ? m.role : m.visibility }, { id: 'actions', label: m.actions }]}
        rows={data.items.map((account) => ({ id: account.id, cells: {
          name: <div className="max-w-56 whitespace-normal"><strong>{account.full_name}</strong><p className="break-all text-xs text-muted-foreground"><bdi>@{account.username}</bdi> · #{account.id}</p></div>,
          status: <div className="flex flex-wrap gap-2"><StatusBadge tone={statusTone(administrators ? account.enrollment_status : account.account_status)}>{labelValue(administrators ? account.enrollment_status : account.account_status, language)}</StatusBadge>
            {administrators && account.enrollment_status !== (account.is_active ? 'active' : 'inactive') && <StatusBadge tone={account.is_active ? 'success' : 'error'}>{account.is_active ? m.active : m.inactive}</StatusBadge>}</div>,
          detail: labelValue(administrators ? account.role : account.account_visibility, language),
          actions: rowActions(account),
        } }))} empty={<EmptyState title={m.empty} description="" icon={<Users />} />} />
      <DataTablePagination page={data.pagination.current_page} lastPage={data.pagination.last_page} total={data.pagination.total}
        perPage={data.pagination.per_page} sizes={[10, 20, 50, 100]} language={language} labels={m} onPage={setPage}
        onSize={(per_page) => { setPage(1); setFilters({ ...filters, per_page }) }} />
    </>}</Result></Card>
    {operation && <MutationDialog spec={operation} close={() => setOperation(null)} success={(data) => {
      setMessage(m.done)
      if (operation.path === '/admins' && typeof data.id === 'number') navigate(frontend + '/' + data.id, { state: { delivery: (data.invitation as { delivery_status?: string } | undefined)?.delivery_status } })
    }} />}
  </>
}
