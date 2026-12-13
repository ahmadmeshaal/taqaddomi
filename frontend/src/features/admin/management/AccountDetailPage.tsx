import { useState } from 'react'
import { Link, useLocation } from 'react-router'
import { useAdminAuth } from '../auth/context'
import type { AdminPage } from '../api/adminApi'
import { Button } from '@/components/ui/button'
import { Card } from '@/components/ui/card'
import { DataTable, PageHeader, Pagination, StatusBadge } from '@/components/shared/admin-components'
import { usePreferences } from '@/providers/preferences-context'
import { administratorActions, activityFields, canReverse, reasonField, userAction } from './actions'
import { MutationDialog } from './MutationDialog'
import type { MutationSpec } from './MutationDialog'
import { Fields, Result } from './shared'
import { labelValue, useManagementQuery } from './data'
import type { Account, Detail, ModerationAction } from './data'
import { managementMessages } from './messages'
import { Label } from '@/components/ui/label'
import { Input } from '@/components/ui/input'
import { UserSubscription } from '../billing/components'

function UserHistory({ account, act }: { account: Account; act: (operation: MutationSpec) => void }) {
  const { admin, permissions } = useAdminAuth()
  const { language } = usePreferences()
  const m = managementMessages(language)
  const [page, setPage] = useState(1)
  const [draft, setDraft] = useState<Record<string, string>>({})
  const [filters, setFilters] = useState<Record<string, string>>({})
  const query = useManagementQuery<AdminPage<ModerationAction>>('/users/' + account.id + '/moderation-history', { ...filters, page })
  return <Card className="gap-4 p-5"><h2 className="font-semibold">{m.history}</h2>
    <form className="flex flex-wrap items-end gap-3" onSubmit={(event) => { event.preventDefault(); setPage(1); setFilters(Object.fromEntries(Object.entries(draft).filter(([, value]) => value))) }}>
      <div className="grid gap-2"><Label htmlFor="history-type">{m.actions}</Label><select className="dashboard-select" id="history-type" value={draft.action_type ?? ''}
        onChange={(event) => setDraft({ ...draft, action_type: event.target.value })}><option value="">{m.all}</option>
        {['warn_account', 'suspend_account', 'ban_account'].map((value) => <option key={value} value={value}>{labelValue(value, language)}</option>)}</select></div>
      <div className="grid gap-2"><Label htmlFor="history-status">{m.status}</Label><select className="dashboard-select" id="history-status" value={draft.status ?? ''}
        onChange={(event) => setDraft({ ...draft, status: event.target.value })}><option value="">{m.all}</option>
        {['active', 'revoked', 'expired'].map((value) => <option key={value} value={value}>{labelValue(value, language)}</option>)}</select></div>
      {['from', 'to'].map((key) => <div className="grid gap-2" key={key}><Label htmlFor={'history-' + key}>{key === 'from' ? m.starts : m.ends}</Label>
        <Input id={'history-' + key} type="date" value={draft[key] ?? ''} min={key === 'to' ? draft.from : undefined} onChange={(event) => setDraft({ ...draft, [key]: event.target.value })} /></div>)}
      <Button type="submit" variant="outline">{m.apply}</Button>
    </form>
    <Result query={query}>{(data) => <>
      {!data.items.length && <p className="text-sm text-muted-foreground">{m.historyEmpty}</p>}
      <ul className="grid gap-3">{data.items.map((action) => <li className="grid gap-3 rounded-lg border p-4" key={action.id}>
        <div className="flex flex-wrap items-center gap-3"><h3 className="font-medium">{labelValue(action.action_type, language)} <bdi>#{action.id}</bdi></h3><StatusBadge>{labelValue(action.status, language)}</StatusBadge></div>
        <p className="break-words text-sm">{m.reason}: {action.reason}</p>
        {action.revocation_reason && <p className="break-words text-sm">{m.revocation}: {action.revocation_reason}</p>}
        <Fields values={[[m.starts, action.starts_at], [m.ends, action.ends_at], [m.actor, action.administrator?.id], [m.role, action.administrator?.role],
          ...(permissions.has('reports.view') && action.report_id ? [[m.report, action.report_id] as [string, unknown]] : [])]} />
        {canReverse(action, permissions, admin?.role === 'super_admin') && <Button variant="outline" className="w-fit" onClick={() => act(userAction(account, action.action_type === 'ban_account' ? 'unban' : 'restore', language, action))}>
          {action.action_type === 'ban_account' ? m.unban : m.restore}
        </Button>}
      </li>)}</ul>
      <Pagination page={data.pagination.current_page} lastPage={data.pagination.last_page} onPage={setPage} previous={m.previous} next={m.next} label={m.history} summary={m.page + ' ' + data.pagination.current_page} />
    </>}</Result>
  </Card>
}

type Session = { session_ref: string; device: { browser: string | null }; ip_address: string | null; last_active_at: string }
function AdministratorSessions({ account, act }: { account: Account; act: (operation: MutationSpec) => void }) {
  const { permissions } = useAdminAuth()
  const { language } = usePreferences()
  const m = managementMessages(language)
  const [page, setPage] = useState(1)
  const query = useManagementQuery<AdminPage<Session>>('/admins/' + account.id + '/sessions', { page })
  return <Card className="gap-4 p-5"><h2 className="font-semibold">{m.sessions}</h2>
    {permissions.has('admins.sessions.revoke') && <Button variant="outline" className="w-fit" onClick={() => act({
      title: m.revokeAll, target: account.username, path: '/admins/' + account.id + '/sessions/revoke-all', proof: true, fields: [reasonField],
    })}>{m.revokeAll}</Button>}
    <Result query={query}>{(data) => <>
      {!data.items.length && <p>{m.empty}</p>}
      <ul className="divide-y">{data.items.map((session) => <li key={session.session_ref} className="flex flex-wrap items-center justify-between gap-3 py-4">
        <div><p>{session.device.browser ?? m.unknown}</p><p className="text-xs text-muted-foreground"><bdi>{session.ip_address}</bdi> · {session.last_active_at}</p></div>
        {permissions.has('admins.sessions.revoke') && <Button variant="outline" onClick={() => act({ title: m.revoke, target: account.username, proof: true,
          path: '/admins/' + account.id + '/sessions/' + encodeURIComponent(session.session_ref), method: 'delete' })}>{m.revoke}</Button>}
      </li>)}</ul>
      <Pagination page={data.pagination.current_page} lastPage={data.pagination.last_page} onPage={setPage} previous={m.previous} next={m.next} label={m.sessions} summary={m.page + ' ' + data.pagination.current_page} />
    </>}</Result>
  </Card>
}

type AdminHistory = { audit: { items: { id: number; action: string; occurred_at: string }[]; total: number };
  security_events: { items: { id: number; event_type: string; occurred_at: string }[]; total: number }; pagination: { current_page: number; per_page: number } }
function AdministratorHistory({ id }: { id: number }) {
  const { language } = usePreferences()
  const m = managementMessages(language)
  const [page, setPage] = useState(1)
  const query = useManagementQuery<AdminHistory>('/admins/' + id + '/activity-history', { page })
  return <Card className="gap-4 p-5"><h2 className="font-semibold">{m.activity_history}</h2><Result query={query}>{(data) => <>
    <DataTable caption={m.activity_history} columns={[{ id: 'event', label: m.actions }, { id: 'date', label: m.starts }]}
      rows={[...data.audit.items.map((item) => ({ id: 'audit-' + item.id, cells: { event: item.action, date: item.occurred_at } })),
        ...data.security_events.items.map((item) => ({ id: 'event-' + item.id, cells: { event: item.event_type, date: item.occurred_at } }))]}
      empty={<p>{m.empty}</p>} />
    <Pagination page={data.pagination.current_page} lastPage={Math.max(1, Math.ceil(Math.max(data.audit.total, data.security_events.total) / data.pagination.per_page))}
      onPage={setPage} previous={m.previous} next={m.next} label={m.activity_history} summary={m.page + ' ' + page} />
  </>}</Result></Card>
}

export default function AccountDetailPage({ id, administrators = false }: { id: string; administrators?: boolean }) {
  const { admin, permissions } = useAdminAuth()
  const { language } = usePreferences()
  const m = managementMessages(language)
  const location = useLocation()
  const base = administrators ? '/admins/' : '/users/'
  const detail = useManagementQuery<Detail>(base + id)
  const activity = useManagementQuery<Record<string, unknown>>(base + id + '/activity-summary', {}, !administrators)
  const [operation, setOperation] = useState<MutationSpec | null>(null)
  const [message, setMessage] = useState('')
  const delivery = location.state?.delivery
  return <>
    <PageHeader title={(administrators ? m.administrators : m.users) + ' #' + id} description={m.account}
      action={<Button variant="outline" nativeButton={false} render={<Link to={administrators ? '/admin/administrators' : '/admin/users'} />}>{administrators ? m.administrators : m.users}</Button>} />
    {message && <p role="status" className="mb-4 text-sm">{message}</p>}
    {delivery && <p role="status" className="mb-4 text-sm">{m.delivery}: {delivery === 'failed' ? m.delivery_failed : labelValue(delivery, language)}</p>}
    <Result query={detail}>{(data) => {
      const account = data.account
      const effective = account.effective_account_status ?? account.account_status
      const mutable = administrators && account.role === 'admin' && account.id !== admin?.id
      const actions = administrators ? (mutable ? administratorActions(account, permissions, language) : [])
        : (['warn', 'suspend', 'ban'] as const).filter((action) => permissions.has('users.' + action)
          && (action === 'ban' ? admin?.role === 'super_admin' && ['active', 'suspended'].includes(effective ?? '') : effective === 'active'))
          .map((action) => userAction(account, action, language))
      return <div className="grid gap-5">
        <Card className="gap-4 p-5"><h2 className="font-semibold">{account.full_name}</h2>
          <Fields values={[[m.id, account.id], [m.username, account.username], [m.status, administrators ? account.enrollment_status : account.account_status],
            ...(administrators ? [[m.active, account.is_active], [m.email, account.email], [m.role, account.role], [m.twoFactor, account.two_factor_enabled], [m.lastLogin, account.last_login_at]] as [string, unknown][]
              : [[m.effective, account.effective_account_status], [m.visibility, account.account_visibility], [m.verified, account.email_verified]] as [string, unknown][]),
            [m.registered, account.registered_at ?? account.created_at]]} />
          <div className="flex flex-wrap gap-2">{actions.map((action) => <Button variant="outline" key={action.path} onClick={() => setOperation(action)}>{action.title}</Button>)}</div>
          {administrators && !mutable && <p className="text-sm text-muted-foreground">{account.id === admin?.id ? m.own : m.immutable}</p>}
        </Card>
        {data.moderation_summary && <Card className="gap-4 p-5"><h2 className="font-semibold">{m.restrictions}</h2>
          <Fields values={[[m.activeRestriction, data.moderation_summary.active_restriction], [m.actions, data.moderation_summary.restriction_type], [m.ends, data.moderation_summary.restriction_ends_at]]} />
          <p className="text-sm text-muted-foreground">{m.restrictionHelp}</p>
        </Card>}
        {data.creator_summary && <Card className="p-5"><Fields values={[[m.creator, data.creator_summary.status]]} /></Card>}
        {data.subscription_summary && <Card className="p-5"><Fields values={[[m.plan, data.subscription_summary.effective_records], [m.premium, data.subscription_summary.premium_eligible]]} /></Card>}
        {!administrators && admin?.role === 'super_admin' && permissions.has('users.view') && permissions.has('subscriptions.view') && <UserSubscription key={id} id={id} />}
        {!administrators && <Card className="gap-4 p-5"><h2 className="font-semibold">{m.activity}</h2><Result query={activity}>{(summary) => <>
          <Fields values={activityFields.filter((key) => Object.hasOwn(summary, key)).map((key) => [m[key], summary[key]])} />
          {(summary.period_activity as { available?: boolean } | undefined)?.available === false && <p className="text-sm text-muted-foreground">{m.agePrivacy}</p>}
        </>}</Result></Card>}
        {!administrators && permissions.has('moderation.actions.view') && <UserHistory account={account} act={setOperation} />}
        {administrators && data.enrollment && <Card className="gap-4 p-5"><h2 className="font-semibold">{m.enrollment}</h2><Fields values={[
          [m.status, data.enrollment.state], [m.twoFactor, data.enrollment.two_factor_enabled],
          [m.invitation, data.enrollment.invitation_status], [m.ends, data.enrollment.invitation_expires_at],
          [m.events, data.security_summary?.security_events_count], [m.sessions, data.session_summary?.active_sessions_count], [m.audit, data.activity_summary?.audit_events_count],
        ]} /><p className="text-sm text-muted-foreground">{m.remote}</p></Card>}
        {mutable && permissions.has('admins.sessions.view') && <AdministratorSessions account={account} act={setOperation} />}
        {administrators && permissions.has('audit_logs.view') && permissions.has('security_events.view') && <AdministratorHistory id={account.id} />}
      </div>
    }}</Result>
    {operation && <MutationDialog spec={operation} close={() => setOperation(null)} success={(data) => {
      const result = administrators ? (data.invitation as { delivery_status?: string } | undefined)?.delivery_status : undefined
      setMessage(result ? m.delivery + ': ' + (result === 'failed' ? m.delivery_failed : labelValue(result, language)) : m.done)
    }} />}
  </>
}
