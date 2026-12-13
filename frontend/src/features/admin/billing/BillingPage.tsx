import { useState } from 'react'
import { Link } from 'react-router'
import { CreditCard, FileText } from 'lucide-react'
import { Card } from '@/components/ui/card'
import { Button } from '@/components/ui/button'
import { DataTable, EmptyState, PageHeader, StatCard, StatusBadge } from '@/components/shared/admin-components'
import { DataTablePagination } from '@/components/shared/data-table-controls'
import { usePreferences } from '@/providers/preferences-context'
import { useAdminAuth } from '../auth/context'
import { Boundary } from '../content/components'
import { contentError, useInspection } from '../content/data'
import type { AdminPage } from '../api/adminApi'
import type { Params } from '../management/data'
import { MutationDialog } from '../management/MutationDialog'
import type { MutationSpec } from '../management/MutationDialog'
import { PlanEditor } from './PlanEditor'
import { BillingFilters } from './BillingFilters'
import { SafeMetrics } from './components'
import { amount } from './data'
import type { Row } from './data'
import { billingMessages } from './messages'

export default function BillingPage({ kind }: { kind: 'plans' | 'subscriptions' }) {
  const { language } = usePreferences(), m = billingMessages(language), { permissions } = useAdminAuth()
  const [params, setParams] = useState<Params>({}), [page, setPage] = useState(1), [revision, setRevision] = useState(0), [editor, setEditor] = useState(false), [spec, setSpec] = useState<MutationSpec | null>(null)
  const list = useInspection<AdminPage<Row>>('/' + kind, { ...params, page }, true, revision)
  const stats = useInspection<Record<string, unknown>>('/' + kind + '/statistics', Object.fromEntries(Object.entries(params).filter(([key]) => !['sort_by', 'sort_direction', 'per_page'].includes(key))), true, revision)
  const cards = kind === 'plans' ? ['total', 'active', 'inactive', 'free_fallback_users'] : ['total_retained', 'demo_records', 'unique_subscribed_users', 'expiring_next_7_days']
  function createPlan(body: Record<string, unknown>) {
    setEditor(false); setSpec({ title: m.createPlan, target: String(body.name) + ' · ' + m.frozenHelp, path: '/plans', body, proof: true, idempotent: true, fields: [{ key: 'reason', label: 'reason', min: 10, max: 1000 }], formatError: (failure) => contentError(failure, language) })
  }
  return <><PageHeader title={m[kind]} description={kind === 'plans' ? m.frozenHelp : m.subscriptionHelp} action={permissions.has(kind + '.manage') ? <Button onClick={() => {
    if (kind === 'plans') setEditor(true)
    else setSpec({ title: m.createSubscription, target: m.subscriptionHelp, path: '/subscriptions', proof: true, idempotent: true, fields: [{ key: 'user_id', label: 'actionId', labelText: m.user_id, type: 'number', min: 1 }, { key: 'plan_id', label: 'actionId', labelText: m.plan_id, type: 'number', min: 1 }, { key: 'reason', label: 'reason', min: 10, max: 1000 }] })
  }}>{kind === 'plans' ? m.createPlan : m.createSubscription}</Button> : undefined} />
    <Boundary state={stats}>{(data) => <><div className="metrics-grid">{cards.map((key) => <StatCard key={key} label={m[key]} value={typeof data[key] === 'number' ? data[key].toLocaleString(language) : m.unavailable} detail="" icon={<CreditCard size={16} />} />)}</div>
      <details className="mb-4 rounded-xl border p-3"><summary className="cursor-pointer text-sm">{m.summary}</summary><div className="mt-3 grid gap-3"><SafeMetrics data={data} keys={kind === 'plans' ? ['fallback_available'] : ['total', 'by_stored_status', 'by_temporal_status']} /><SafeMetrics data={(data[kind === 'plans' ? 'effective_paid_distribution' : 'effective'] ?? {}) as Record<string, unknown>} keys={['effective_subscriptions', 'unique_effective_users', 'by_plan']} /></div></details></>}</Boundary>
    <Card className="gap-3 p-4"><BillingFilters kind={kind} params={params} apply={(next) => { setParams(next); setPage(1) }} /><Boundary state={list}>{(data) => <>
      <DataTable caption={m[kind]} className="content-table [&_th]:whitespace-normal [&_td]:whitespace-normal [&_td]:break-words" columns={[{ id: 'id', label: m.id }, { id: 'ref', label: kind === 'plans' ? m.currentConfig : m.overview }, { id: 'state', label: m.status }, { id: 'open', label: m.details }]} rows={data.items.map((item) => ({ id: item.id, cells: {
        id: <bdi>#{item.id}</bdi>, ref: <div className="grid gap-1 text-xs">{kind === 'plans' ? <><span>{String(item.name)}</span><bdi>{String(item.slug)}</bdi><bdi>{amount(item.price, item.currency, m.unavailable)}</bdi><span>{m[String(item.billing_period)] ?? m.unavailable}</span></> : <><span>{m.user_id}: <bdi>#{String(item.user_id)}</bdi></span><span>{m.plan_id}: <bdi>#{String(item.plan_id)}</bdi></span><span>{m.ends_at}: <bdi>{String(item.ends_at ?? '—')}</bdi></span></>}</div>,
        state: <div className="grid justify-items-start gap-1 text-xs"><StatusBadge>{kind === 'plans' ? item.is_active === true ? m.active : m.inactive : m[String(item.status)] ?? m.unknown}</StatusBadge>{kind === 'subscriptions' && <><span>{m.temporal_status}: {m[String(item.temporal_status)] ?? m.unavailable}</span><span>{m.effective_entitlement}: {item.effective_entitlement === true ? m.yes : m.no}</span><StatusBadge tone="warning">{item.is_demo === true ? m.demo : m.nonDemo}</StatusBadge></>}</div>,
        open: <Button variant="outline" size="sm" nativeButton={false} render={<Link to={'/admin/' + kind + '/' + item.id} />} aria-label={m.details + ' #' + item.id}><FileText size={14} /><span className="sr-only sm:not-sr-only">{m.details}</span></Button>,
      } }))} empty={<EmptyState title={m.empty} description="" icon={<CreditCard />} />} />
      <DataTablePagination page={data.pagination.current_page} lastPage={data.pagination.last_page} perPage={data.pagination.per_page} total={data.pagination.total} sizes={[10, 20, 50, 100]} language={language} labels={m} onPage={setPage} onSize={(per_page) => { setParams({ ...params, per_page }); setPage(1) }} />
    </>}</Boundary></Card>
    {editor && <PlanEditor close={() => setEditor(false)} submit={createPlan} />}{spec && <MutationDialog spec={spec} close={() => setSpec(null)} success={() => setRevision((value) => value + 1)} />}
  </>
}
