import { useState } from 'react'
import { Link } from 'react-router'
import { Button } from '@/components/ui/button'
import { Card } from '@/components/ui/card'
import { PageHeader } from '@/components/shared/admin-components'
import { DataTablePagination } from '@/components/shared/data-table-controls'
import { usePreferences } from '@/providers/preferences-context'
import { useAdminAuth } from '../auth/context'
import { useWorkspace } from '../review/data'
import { Boundary } from '../content/components'
import { contentError, useInspection } from '../content/data'
import { AdminApiError } from '../api/adminApi'
import type { AdminPage } from '../api/adminApi'
import { MutationDialog } from '../management/MutationDialog'
import type { MutationSpec } from '../management/MutationDialog'
import { Fields } from '../management/shared'
import { billingMessages } from './messages'
import { BillingFields, Limits, Terms } from './components'
import { PlanEditor } from './PlanEditor'
import { amount, validTerms } from './data'
import type { Row } from './data'

function History({ id }: { id: string }) {
  const { language } = usePreferences(), m = billingMessages(language), [page, setPage] = useState(1), [size, setSize] = useState(20)
  const read = useInspection<AdminPage<Row>>('/subscriptions/' + id + '/history', { page, per_page: size })
  return <Boundary state={read}>{(data) => <div className="grid gap-4"><ol className="grid gap-3">{!data.items.length && <li className="text-sm text-muted-foreground">{m.empty}</li>}{data.items.map((row) => <li key={row.id} className="grid gap-3 rounded-lg border p-3"><BillingFields data={row} keys={['id', 'event', 'actor_id', 'occurred_at']} />{['before', 'after'].map((key) => <section key={key} className="grid gap-2"><h3 className="font-semibold">{key === 'before' ? m.beforeState : m.afterState}</h3><BillingFields data={(row[key] ?? {}) as Record<string, unknown>} keys={['status', 'starts_at', 'ends_at', 'cancelled_at']} /></section>)}</li>)}</ol><DataTablePagination page={data.pagination.current_page} lastPage={data.pagination.last_page} perPage={data.pagination.per_page} total={data.pagination.total} sizes={[10, 20, 50, 100]} language={language} labels={m} onPage={setPage} onSize={(value) => { setSize(value); setPage(1) }} /></div>}</Boundary>
}
export default function BillingDetail({ kind, id }: { kind: 'plans' | 'subscriptions'; id: string }) {
  const { language } = usePreferences(), m = billingMessages(language), { permissions } = useAdminAuth(), read = useWorkspace('/' + kind + '/' + id)
  const [editor, setEditor] = useState<Row | null>(null), [spec, setSpec] = useState<MutationSpec | null>(null), [tab, setTab] = useState('overview'), [notice, setNotice] = useState('')
  function mutate(item: Row, operation: string, body: Record<string, unknown> = {}) {
    const title = operation === 'update' ? m.editPlan : operation === 'cancel' ? m.cancelSubscription : m[operation]
    setEditor(null); setSpec({ title, target: m[kind] + ' #' + item.id + ' · ' + (kind === 'plans' ? m.frozenHelp : m.subscriptionHelp), path: '/' + kind + '/' + id + (operation === 'update' ? '' : '/' + operation), method: operation === 'update' ? 'patch' : 'post', body, proof: true, idempotent: true,
      fields: [...(operation === 'extend' ? [{ key: 'duration_days', label: 'duration' as const, labelText: m.extend + ' (1–90)', type: 'number' as const, min: 1, max: 90 }] : []), { key: 'reason', label: 'reason', min: 10, max: 1000 }],
      formatError: (failure) => { if (failure instanceof AdminApiError && [401, 403, 404, 409, 419].includes(failure.status ?? 0)) read.refresh(); return contentError(failure, language) } })
  }
  return <><PageHeader title={m[kind] + ' #' + id} description={kind === 'plans' ? m.frozenHelp : m.subscriptionHelp} action={<Button variant="outline" nativeButton={false} render={<Link to={'/admin/' + kind} />}>{m.back}</Button>} /><Button variant="outline" size="sm" className="mb-4" onClick={read.refresh}>{m.refresh}</Button>
    {notice && <p role="status" className="mb-4 text-sm">{notice}</p>}
    <Boundary state={{ ...read, reload: read.refresh }}>{(item) => <Card className="gap-4 p-5">
      {kind === 'subscriptions' && <div className="flex gap-2" role="group" aria-label={m.details}>{['overview', 'history'].map((value) => <Button key={value} variant={tab === value ? 'secondary' : 'ghost'} onClick={() => setTab(value)}>{m[value]}</Button>)}</div>}
      {kind === 'subscriptions' && tab === 'history' ? <History key={read.revision} id={id} /> : <><BillingFields data={item} keys={kind === 'plans' ? ['id', 'name', 'slug', 'billing_period', 'is_active'] : ['id', 'user_id', 'plan_id', 'status', 'temporal_status', 'effective_entitlement', 'is_demo', 'starts_at', 'ends_at', 'cancelled_at', 'terms_captured_at']} />
        {kind === 'plans' ? <><Fields literalStrings values={[[m.price, amount(item.price, item.currency, m.unavailable)]]} /><h2>{m.currentConfig}</h2><Limits value={item.feature_limits} />{item.slug === 'free' && <p className="text-sm text-muted-foreground">{m.freeHelp}</p>}</> : <><p className="font-medium">{item.is_demo === true ? m.demo : m.nonDemo}</p><Terms value={item.terms_snapshot} planId={item.plan_id} /></>}
        <div className="flex flex-wrap gap-2">{permissions.has(kind + '.manage') && (kind === 'plans' ? <><Button variant="outline" onClick={() => setEditor(item)}>{m.editPlan}</Button>{item.slug !== 'free' && <Button variant="outline" onClick={() => mutate(item, item.is_active === true ? 'deactivate' : 'activate')}>{item.is_active === true ? m.deactivate : m.activate}</Button>}</>
          : item.is_demo === true && item.status === 'active' ? <>{['current', 'scheduled'].includes(String(item.temporal_status)) && <Button variant="outline" onClick={() => mutate(item, 'cancel')}>{m.cancelSubscription}</Button>}{item.temporal_status === 'current' && item.effective_entitlement === true && validTerms(item.terms_snapshot, item.plan_id) && <Button variant="outline" onClick={() => mutate(item, 'extend')}>{m.extend}</Button>}</> : null)}</div>
      </>}
    </Card>}</Boundary>
    {editor && <PlanEditor item={editor} close={() => setEditor(null)} submit={(body) => mutate(editor, 'update', body)} />}{spec && <MutationDialog spec={spec} close={() => setSpec(null)} success={() => { read.refresh(); setNotice(m.success) }} />}
  </>
}
