import { useState } from 'react'
import { Link } from 'react-router'
import { FileText, Flag } from 'lucide-react'
import { DataTable, EmptyState, PageHeader, StatCard, StatusBadge } from '@/components/shared/admin-components'
import { DataTablePagination } from '@/components/shared/data-table-controls'
import { Button } from '@/components/ui/button'
import { Card } from '@/components/ui/card'
import { usePreferences } from '@/providers/preferences-context'
import { useAdminAuth } from '../auth/context'
import { useInspection } from '../content/data'
import { Boundary } from '../content/components'
import type { Params } from '../management/data'
import type { AdminPage } from '../api/adminApi'
import { actionState, basePath } from './data'
import type { ReviewKind, Row } from './data'
import { ReviewFilters } from './ReviewFilters'
import { reviewMessages } from './messages'

export function ReviewTable({ kind, items }: { kind: ReviewKind; items: Row[] }) {
  const { language } = usePreferences(), m = reviewMessages(language)
  const action = kind === 'moderation-actions'
  return <DataTable caption={m[kind]} className="content-table [&_th]:whitespace-normal [&_td]:whitespace-normal [&_td]:break-words" columns={[
    { id: 'id', label: m.id }, { id: 'target', label: action ? m.target : kind === 'appeals' ? m.user_id : m.target_type },
    { id: 'state', label: m.status }, { id: 'reviewer', label: action ? m.issuer_role : m.assigned_to_admin_id }, { id: 'open', label: m.details },
  ]} rows={items.map((row) => ({ id: row.id, cells: {
    id: <bdi>#{row.id}</bdi>, target: <div className="grid gap-1 text-xs">{kind === 'appeals' ? <><bdi>#{String(row.user_id)}</bdi><span>{m.moderation_action_id}: {String(row.moderation_action_id)}</span></> : m[String(row.target_type)] ?? '—'}{action && <bdi>#{String(row.target_id)}</bdi>}</div>,
    state: <div className="grid justify-items-start gap-1"><StatusBadge tone={row.status === 'under_review' ? 'warning' : 'neutral'}>{m[action ? actionState(row) : row.status] ?? row.status}</StatusBadge>
      {typeof row.priority === 'string' && <StatusBadge tone={row.priority === 'urgent' ? 'error' : row.priority === 'high' ? 'warning' : 'neutral'}>{m[row.priority]}</StatusBadge>}
      {row.escalated === true && <span className="text-xs text-amber-600 dark:text-amber-400">{m.escalated}</span>}
      {action && <span className="text-xs">{m[String(row.action_type)]} · {m.effective}: {row.effective === true ? m.yes : m.no}</span>}
    </div>,
    reviewer: <span className="text-xs">{action ? m[String(row.issuer_role)] ?? m.unavailable : row.assigned_to_admin_id ? '#' + String(row.assigned_to_admin_id) : m.unassigned}</span>,
    open: <Button variant="outline" size="sm" nativeButton={false} render={<Link to={'/admin/' + (kind === 'appeals' ? 'account-appeals' : kind) + '/' + row.id} />} aria-label={m.details + ' #' + row.id}><FileText size={14} /><span className="sr-only sm:not-sr-only">{m.details}</span></Button>,
  } }))} empty={<EmptyState title={m.empty} description="" icon={<Flag />} />} />
}
export default function ReviewPage({ kind }: { kind: ReviewKind }) {
  const { language } = usePreferences(), m = reviewMessages(language), { admin, permissions } = useAdminAuth()
  const [filters, setFilters] = useState<Params>({}), [page, setPage] = useState(1), [view, setView] = useState('all')
  const path = basePath(kind), queued = view !== 'all'
  const params = { ...filters, ...(view !== 'queue' && queued ? { scope: view } : {}) }
  // Inspection reads keep even operational case responses out of shared caches.
  const list = useInspection<AdminPage<Row>>(path + (queued ? '/queue' : ''), { ...params, page })
  const statsParams = Object.fromEntries(Object.entries(params).filter(([key]) => !['per_page', 'sort_by', 'sort_direction'].includes(key)))
  const stats = useInspection<Record<string, unknown>>(path + '/statistics', statsParams)
  const statKeys = kind === 'reports' ? ['total', 'unassignedCount', 'urgent_open', 'escalated_open'] : kind === 'appeals' ? ['total', 'pending_review', 'escalated_open', 'decisions_during_period'] : ['total', 'effective_restrictions', 'expired', 'revoked']
  const detailKeys = kind === 'reports' ? ['by_status', 'by_priority', 'by_target_type', 'assigned_open', 'received_during_period', 'closed_during_period', 'recorded_closures', 'average_recorded_resolution_seconds']
    : kind === 'appeals' ? ['by_status', 'average_recorded_decision_seconds'] : ['applied_during_period', 'reversed_during_period', 'warnings', 'temporary_suspensions', 'permanent_bans', 'content_restrictions', 'by_target_type', 'distinct_effective_targets']
  return <><PageHeader title={m[kind]} description={m.intro} />
    <Boundary state={stats}>{(data) => <><div className="metrics-grid">{statKeys.map((key) => <StatCard key={key} label={m[key === 'total' && kind === 'moderation-actions' ? 'totalActions' : key]} value={typeof data[key === 'unassignedCount' ? 'unassigned' : key] === 'number' ? Number(data[key === 'unassignedCount' ? 'unassigned' : key]).toLocaleString(language) : m.unavailable} detail="" icon={<Flag size={16} />} />)}</div>
      <details className="mb-4 rounded-xl border p-3 text-xs"><summary className="cursor-pointer font-medium">{m.summary}</summary><p className="my-2 text-muted-foreground">{m.periodHelp}</p><dl className="grid gap-2 sm:grid-cols-2">{detailKeys.filter((key) => Object.hasOwn(data, key)).map((key) => {
        const value = data[key]
        return <div key={key}><dt>{m[key]}</dt><dd>{key.startsWith('by_') && typeof value === 'object' && value !== null
          ? Object.entries(value).filter(([name, count]) => Object.hasOwn(m, name) && typeof count === 'number').map(([name, count]) => `${m[name]}: ${count}`).join(' · ')
          : value != null && (typeof value === 'number' || (typeof value === 'string' && /^\d+(\.\d+)?$/.test(value))) ? String(value) : m.unavailable}</dd></div>
      })}</dl></details></>}</Boundary>
    <Card className="gap-3 p-4">
      {kind !== 'moderation-actions' && permissions.has(kind + '.review') && <div role="group" aria-label={m.queue} className="flex flex-wrap gap-1 border-b pb-3">{['all', 'queue', 'unassigned', 'assigned_to_me', ...(admin?.role === 'super_admin' ? ['escalated'] : [])].map((key) => <Button key={key} size="sm" variant={view === key ? 'secondary' : 'ghost'} aria-pressed={view === key} onClick={() => { setView(key); setPage(1) }}>{m[key]}</Button>)}</div>}
      <ReviewFilters kind={kind} params={filters} defaultDirection={queued ? 'asc' : 'desc'} apply={(next) => { setFilters(next); setPage(1) }} />
      <Boundary state={list}>{(data) => <><ReviewTable kind={kind} items={data.items} /><DataTablePagination page={data.pagination.current_page} lastPage={data.pagination.last_page} total={data.pagination.total} perPage={data.pagination.per_page} sizes={[10, 20, 50, 100]} language={language} labels={m} onPage={setPage} onSize={(per_page) => { setFilters({ ...filters, per_page }); setPage(1) }} /></>}</Boundary>
    </Card>
  </>
}
