import { useState } from 'react'
import { Link } from 'react-router'
import { useQueryClient } from '@tanstack/react-query'
import { Button } from '@/components/ui/button'
import { Card } from '@/components/ui/card'
import { Select } from '@/components/ui/select'
import { Input } from '@/components/ui/input'
import { PageHeader } from '@/components/shared/admin-components'
import { DataTablePagination } from '@/components/shared/data-table-controls'
import { usePreferences } from '@/providers/preferences-context'
import { useAdminAuth } from '../auth/context'
import api, { AdminApiError } from '../api/adminApi'
import type { AdminPage } from '../api/adminApi'
import { MutationDialog } from '../management/MutationDialog'
import type { MutationSpec } from '../management/MutationDialog'
import { Boundary } from '../content/components'
import { contentError, useInspection } from '../content/data'
import { Fields } from '../management/shared'
import { actionState, basePath, reportTargetPermission, useWorkspace } from './data'
import type { ReviewKind, Row } from './data'
import { reviewMessages } from './messages'
import { ReviewTable } from './ReviewPage'

function MetadataFields({ data, keys, labels }: { data: Record<string, unknown>; keys: string[]; labels: Record<string, string> }) {
  const enums = new Set(['status', 'priority', 'previous_status', 'resulting_status', 'previous_priority', 'resulting_priority', 'target_type', 'assignment_state', 'action_type', 'issuer_role'])
  return <Fields literalStrings values={keys.filter((key) => Object.hasOwn(data, key)).map((key) => [labels[key] ?? key,
    enums.has(key) && typeof data[key] === 'string' ? labels[data[key] as string] ?? data[key] : data[key]])} />
}

function Evidence({ id, targetType, targetId }: { id: string; targetType: unknown; targetId: unknown }) {
  const { language } = usePreferences(), m = reviewMessages(language)
  const read = useInspection<Record<string, unknown>>('/reports/' + id + '/evidence', {})
  return <Boundary state={read}>{(data) => {
    const exact = String(data.report_id) === id && data.target_type === targetType && data.target_id === targetId && data.access === 'exact_target_content'
    const allowed = ({ tracker: ['title', 'description'], entry: ['title', 'content'], post: ['content'], comment: ['content'] } as Record<string, string[]>)[String(targetType)] ?? []
    const content = data.content && typeof data.content === 'object' ? data.content as Record<string, unknown> : {}
    return <div className="grid gap-3"><p className="text-xs text-muted-foreground">{m.metadata}</p>
      {exact && allowed.map((key) => typeof content[key] === 'string' ? <p key={key} className="whitespace-pre-wrap break-words rounded-lg border p-4">{String(content[key])}</p> : null)}
    </div>
  }}</Boundary>
}
function Related({ kind, id, tab }: { kind: ReviewKind; id: string; tab: string }) {
  const { language } = usePreferences(), m = reviewMessages(language)
  const [page, setPage] = useState(1), [size, setSize] = useState(20)
  const read = useInspection<AdminPage<Row>>(basePath(kind) + '/' + id + '/' + tab, { page, per_page: size })
  return <Boundary state={read}>{(data) => <div className="grid gap-4">
    {tab === 'actions' ? <ReviewTable kind="moderation-actions" items={data.items} /> : <ol className="grid gap-3">{data.items.length === 0 && <li className="text-sm text-muted-foreground">{m.empty}</li>}{data.items.map((row) => <li key={row.id} className="grid gap-3 rounded-lg border-s-4 border-s-primary/40 p-4">
      <MetadataFields data={row} labels={m} keys={['id', 'event', 'actor_id', 'occurred_at', 'previous_status', 'resulting_status', 'previous_priority', 'resulting_priority', 'assigned_to_admin_id', 'moderation_action_id']} />
      {kind === 'reports' && typeof row.reason === 'string' && <div><h3 className="text-xs text-muted-foreground">{m.decisionReason}</h3><p className="whitespace-pre-wrap break-words text-sm">{row.reason}</p></div>}
    </li>)}</ol>}
    <DataTablePagination page={data.pagination.current_page} lastPage={data.pagination.last_page} perPage={data.pagination.per_page} total={data.pagination.total} sizes={[10, 20, 50, 100]} language={language} labels={m} onPage={setPage} onSize={(value) => { setSize(value); setPage(1) }} />
  </div>}</Boundary>
}

export default function ReviewDetail({ kind, id }: { kind: ReviewKind; id: string }) {
  const { language } = usePreferences(), m = reviewMessages(language), auth = useAdminAuth(), cache = useQueryClient()
  const path = basePath(kind) + '/' + id, read = useWorkspace(path)
  const [spec, setSpec] = useState<MutationSpec | null>(null), [notice, setNotice] = useState('')
  function refresh() { read.refresh() }
  function begin(operation: string, item: Row, extra: Record<string, unknown> = {}) {
    const report = kind === 'reports', action = kind === 'moderation-actions', decision = ['approve', 'reject'].includes(operation)
    const domain = ['warning', 'temporary_suspension', 'permanent_ban', 'restrict_content'].includes(operation)
    const key = operation === 'resolve' ? 'resolution_notes' : decision ? 'resolution' : 'reason'
    const title = operation === 'priority' ? m.priorityAction : operation === 'warning' ? m.warningAction : m[operation]
    setNotice('')
    setSpec({ title, target: m[kind] + ' #' + id + (action ? ' · ' + m.reversalHelp : operation === 'approve' ? ' · ' + m.approvalHelp : operation === 'reject' ? ' · ' + m.rejectionHelp : ''),
      path: path + '/' + (domain && report ? 'actions' : operation), idempotent: true,
      proof: operation === 'reopen' || operation === 'permanent_ban' || (operation === 'approve' && item.approval_requires_reauthentication === true) || (action && (item.reversal as Record<string, unknown> | undefined)?.requires_reauthentication === true),
      body: { ...(domain ? { action_type: operation } : {}), ...extra },
      fields: [...(operation === 'assign' ? [{ key: 'admin_id', label: 'actionId' as const, labelText: m.reviewer, type: 'number' as const, min: 1 }] : []),
        ...(operation === 'temporary_suspension' ? [{ key: 'duration_days', label: 'duration' as const, options: [1, 3, 7, 14, 30] }] : []),
        { key, label: 'reason', min: 10, max: 1000, required: operation !== 'claim' }],
      formatError: (failure) => {
        // Any denied/stale operation invalidates evidence immediately, even if the
        // error dialog remains open for an intentional retry with the same key.
        if (failure instanceof AdminApiError && [401, 403, 404, 409, 419].includes(failure.status ?? 0)) refresh()
        return contentError(failure, language)
      },
      // Details may withhold reverse until fresh proof exists. Re-read after the
      // proof, using the same endpoint, before allowing the exact POST.
      ...(action ? { authorize: async () => {
        const current = (await api.get<{ data: Row }>(path)).data.data
        if (String(current.id) !== id || current.target_type !== item.target_type || current.target_id !== item.target_id || current.effective !== true) {
          throw new AdminApiError('Action changed', 'forbidden', 409)
        }
        if (extra.report_id && current.target_type !== 'user') {
          const context = (await api.get<{ data: Row }>('/reports/' + extra.report_id)).data.data
          if (context.target_type === current.target_type && context.target_id === current.target_id && context.status === 'under_review'
            && context.resolved_at === null && context.assigned_to_admin_id === auth.admin?.id && context.evidence_access === true) return
          throw new AdminApiError('Context unavailable', 'forbidden', 403)
        }
        if (!current.available_actions?.includes('reverse')) throw new AdminApiError('Reversal unavailable', 'forbidden', 403)
      } } : {}),
    })
  }
  return <><PageHeader title={m[kind] + ' #' + id} description={m.workflowHelp} action={<Button variant="outline" nativeButton={false} render={<Link to={'/admin/' + (kind === 'appeals' ? 'account-appeals' : kind)} />}>{m.back}</Button>} />
    <div className="mb-4 flex flex-wrap items-center gap-3"><Button variant="outline" size="sm" onClick={refresh}>{m.refresh}</Button><p className="max-w-3xl text-xs text-muted-foreground">{m.privacy}</p></div>
    {notice && <p role="status" className="mb-4 rounded-lg border p-3 text-sm">{notice}</p>}
    <Boundary state={{ ...read, reload: refresh }}>{(item) => <Workspace key={read.revision + ':' + JSON.stringify([...auth.permissions].sort())} kind={kind} id={id} item={item} begin={begin} />}</Boundary>
    {spec && <MutationDialog spec={spec} close={() => setSpec(null)} success={() => {
      refresh(); setNotice(m.success + ' ' + (spec.path.endsWith('/approve') ? m.approvalHelp : spec.path.endsWith('/reject') ? m.rejectionHelp : spec.path.endsWith('/reverse') ? m.reversalHelp : ''))
      void cache.invalidateQueries({ queryKey: ['management'] }); void cache.invalidateQueries({ queryKey: ['content-metadata'] }); void cache.invalidateQueries({ queryKey: ['admin-dashboard'] })
    }} />}
  </>
}

function Workspace({ kind, id, item, begin }: { kind: ReviewKind; id: string; item: Row; begin: (operation: string, row: Row, extra?: Record<string, unknown>) => void }) {
  const { language } = usePreferences(), m = reviewMessages(language), { admin, permissions } = useAdminAuth()
  const [tab, setTab] = useState('overview'), [inspect, setInspect] = useState(false), [priority, setPriority] = useState(String(item.priority ?? 'normal'))
  const [reportContext, setReportContext] = useState('')
  const isReport = kind === 'reports', isAction = kind === 'moderation-actions', superAdmin = admin?.role === 'super_admin'
  const current = item.status === 'under_review' && item.resolved_at === null && item.assigned_to_admin_id === admin?.id && (item.escalated !== true || superAdmin)
  const canReview = permissions.has(kind + '.review')
  const hasTarget = permissions.has(reportTargetPermission(item.target_type))
  const reportActions = isReport ? (item.available_actions ?? []).filter((operation) => {
    if (!['release', 'priority', 'escalate', 'evidence', 'resolve', 'dismiss', 'claim', 'assign', 'reopen', 'warning', 'temporary_suspension', 'permanent_ban', 'restrict_content'].includes(operation)) return false
    if (!canReview || !hasTarget) return false
    if (['warning', 'temporary_suspension', 'permanent_ban'].includes(operation) && item.target_type !== 'user') return false
    if (operation === 'restrict_content' && !['tracker', 'entry', 'post', 'comment'].includes(String(item.target_type))) return false
    if (['assign', 'reopen'].includes(operation)) return superAdmin
    if (operation === 'claim') return item.status === 'pending' && item.assigned_to_admin_id === null && (!item.escalated || superAdmin)
    if (!current && !(superAdmin && ['release', 'priority'].includes(operation) && ['pending', 'under_review'].includes(item.status))) return false
    const permission = ({ resolve: 'reports.resolve', dismiss: 'reports.dismiss', warning: 'users.warn', temporary_suspension: 'users.suspend', permanent_ban: 'users.ban' } as Record<string, string>)[operation]
    return (!permission || permissions.has(permission)) && (operation !== 'permanent_ban' || superAdmin)
  }) : []
  const appealOpen = ['pending', 'under_review'].includes(item.status) && item.resolved_at === null && ['suspend_account', 'ban_account'].includes(String(item.action_type))
  const appealActions = !isReport && !isAction && canReview && appealOpen && (!item.escalated || superAdmin) ? [
    ...(item.status === 'pending' && item.assigned_to_admin_id === null ? ['claim'] : []),
    ...(superAdmin ? ['assign'] : []), ...(current ? ['release', 'escalate'] : superAdmin && item.status === 'under_review' && item.assigned_to_admin_id != null ? ['release'] : []),
    ...(current ? (item.available_decisions ?? []).filter((operation) => {
      const permanent = item.action_type === 'ban_account', suffix = permanent ? 'permanent' : 'temporary'
      return (!permanent || superAdmin) && permissions.has('appeals.resolve_' + suffix) && (operation === 'reject' || (operation === 'approve' && permissions.has('moderation.actions.reverse_' + suffix) && permissions.has('users.restore_' + suffix)))
    }) : []),
  ] : []
  const reversal = (item.reversal ?? {}) as Record<string, unknown>
  const permanent = item.action_type === 'ban_account' || (item.target_type !== 'user' && item.issuer_role === 'super_admin')
  const targetMutation = item.target_type === 'user' ? 'users.restore_' + (permanent ? 'permanent' : 'temporary') : reportTargetPermission(item.target_type)
  const reversePermission = permissions.has('moderation.actions.reverse_' + (permanent ? 'permanent' : 'temporary')) && permissions.has(targetMutation)
    && (item.target_type === 'user' || permissions.has('moderation.actions.reverse_temporary'))
    && (item.issuer_role === 'admin' || (item.issuer_role === 'super_admin' && superAdmin))
  const supportedAction = item.target_type === 'user' ? ['suspend_account', 'ban_account'].includes(String(item.action_type))
    : ['tracker', 'entry', 'post', 'comment'].includes(String(item.target_type)) && item.action_type === 'restrict_distribution'
  const canReverse = isAction && item.effective === true && supportedAction && reversePermission
    && (item.available_actions?.includes('reverse') || (permanent && reversal.requires_reauthentication === true)
      || (item.target_type !== 'user' && permissions.has('reports.view') && permissions.has('reports.review') && /^[1-9][0-9]{0,17}$/.test(reportContext)))
  const tabs = isAction ? ['overview'] : isReport ? ['overview', 'target', ...(current && canReview && hasTarget && item.evidence_access === true && reportActions.includes('evidence') ? ['evidence'] : []), ...(permissions.has('moderation.actions.view') ? ['actions'] : []), 'assignment', 'history'] : ['overview', 'assignment', 'history']
  const active = tabs.includes(tab) ? tab : 'overview'
  const available = isReport ? reportActions : appealActions
  return <div className="grid gap-4">
    <div className="flex flex-wrap gap-1" role="tablist" aria-label={m.details} onKeyDown={(event) => {
      const direction = language === 'ar' ? -1 : 1, index = tabs.indexOf(active)
      const next = event.key === 'ArrowRight' ? (index + direction + tabs.length) % tabs.length : event.key === 'ArrowLeft' ? (index - direction + tabs.length) % tabs.length : event.key === 'Home' ? 0 : event.key === 'End' ? tabs.length - 1 : -1
      if (next >= 0) { event.preventDefault(); setTab(tabs[next]); setInspect(false); document.getElementById('review-tab-' + tabs[next])?.focus() }
    }}>{tabs.map((key) => <Button role="tab" key={key} id={'review-tab-' + key} aria-controls="review-panel" aria-selected={active === key} tabIndex={active === key ? 0 : -1} variant={active === key ? 'secondary' : 'ghost'} onClick={() => { setTab(key); setInspect(false) }}>{key === 'assignment' && !isReport ? m.assignmentOnly : m[key]}</Button>)}</div>
    <Card id="review-panel" role="tabpanel" aria-labelledby={'review-tab-' + active} className="gap-4 p-4 sm:p-5">
      {active === 'history' || active === 'actions' ? <Related key={active} kind={kind} id={id} tab={active} />
        : active === 'evidence' ? <><p className="text-sm text-muted-foreground">{m.privacy}</p><Button variant="outline" className="w-fit" onClick={() => setInspect(!inspect)}>{inspect ? m.hide : m.inspect}</Button>{inspect && <Evidence id={id} targetType={item.target_type} targetId={item.target_id} />}</>
        : <>
          <MetadataFields data={item} labels={m} keys={active === 'assignment' ? ['assigned_to_admin_id', 'assignment_state', 'priority', 'escalated']
            : active === 'target' ? ['target_type', 'target_id', 'reason'] : isAction ? ['id', 'target_type', 'target_id', 'report_id', 'action_type', 'status', 'effective', 'issuer_role', 'starts_at', 'ends_at', 'revoked_at']
              : ['id', 'status', 'priority', 'target_type', 'user_id', 'moderation_action_id', 'action_type', 'assigned_to_admin_id', 'assignment_state', 'escalated', 'created_at', 'queue_age_seconds', 'resolved_at']} />
          {!isReport && !isAction && active === 'overview' && <><Fields literalStrings values={[[m.user_id, (item.account as Row | undefined)?.id], [m.effective_status, m[String((item.account as Row | undefined)?.effective_status)] ?? (item.account as Row | undefined)?.effective_status]]} />
            <MetadataFields data={(item.restriction ?? {}) as Row} labels={m} keys={['effective', 'starts_at', 'ends_at']} />
            {current && canReview && typeof item.statement === 'string' && <><Button variant="outline" className="w-fit" onClick={() => setInspect(!inspect)}>{inspect ? m.hide : m.inspectStatement}</Button>{inspect && <section className="rounded-lg border p-4"><h2 className="mb-2 font-semibold">{m.statement}</h2><p className="whitespace-pre-wrap break-words">{item.statement}</p></section>}</>}
            <p className="text-xs text-muted-foreground">{m.approvalHelp} {m.rejectionHelp}</p>
          </>}
          {active === 'target' && <p className="text-xs text-muted-foreground">{m.metadata}</p>}
          {isAction && <><Fields literalStrings values={[[m.effective_state, m[actionState(item)] ?? m.unavailable]]} /><p className="text-sm text-muted-foreground">{m.reversalHelp}</p>
            {item.target_type !== 'user' && reversePermission && permissions.has('reports.view') && permissions.has('reports.review') && <details className="rounded-lg border p-3 text-sm"><summary className="cursor-pointer">{m.reportContext}</summary>
              <Input className="mt-3 max-w-sm" aria-label={m.reportContext} inputMode="numeric" maxLength={18} value={reportContext} onChange={(event) => setReportContext(event.target.value)} />
            </details>}
          </>}
          {active === 'assignment' && available.includes('priority') && <div className="flex flex-wrap items-center gap-2"><Select label={m.priority} value={priority} options={['urgent', 'high', 'normal', 'low'].map((value) => ({ value, label: m[value] }))} onValueChange={setPriority} /><Button variant="outline" size="sm" onClick={() => { setInspect(false); begin('priority', item, { priority }) }}>{m.priorityAction}</Button></div>}
          <div className="flex flex-wrap gap-2">{available.filter((key) => !['priority', 'evidence'].includes(key) && (active === 'assignment' ? ['claim', 'assign', 'release', 'escalate'].includes(key) : active === 'overview')).map((key) => <Button variant={key === 'approve' || key === 'resolve' ? 'default' : 'outline'} key={key} onClick={() => { setInspect(false); begin(key, item) }}>{key === 'warning' ? m.warningAction : m[key]}</Button>)}
            {canReverse && <Button variant="outline" onClick={() => begin('reverse', item, reportContext && /^[1-9][0-9]{0,17}$/.test(reportContext) ? { report_id: Number(reportContext) } : typeof reversal.report_context_id === 'number' ? { report_id: reversal.report_context_id } : {})}>{m.reverse}</Button>}
          </div>
        </>}
    </Card>
  </div>
}
