import { useState } from 'react'
import { Link, useLocation, useNavigate } from 'react-router'
import { useQueryClient } from '@tanstack/react-query'
import { Button } from '@/components/ui/button'
import { Card } from '@/components/ui/card'
import { Input } from '@/components/ui/input'
import { DataTablePagination } from '@/components/shared/data-table-controls'
import { FormField, PageHeader } from '@/components/shared/admin-components'
import { usePreferences } from '@/providers/preferences-context'
import { useAdminAuth } from '../auth/context'
import type { AdminPage } from '../api/adminApi'
import { AdminApiError } from '../api/adminApi'
import { MutationDialog } from '../management/MutationDialog'
import type { MutationSpec } from '../management/MutationDialog'
import { contentMessages } from './messages'
import { canReverse, contentError, useInspection } from './data'
import type { Action, Kind, RecordData } from './data'
import { Boundary, ContentTable, MetadataFields } from './components'

type Tab = { key: string; label: string }
function RelatedPanel({ kind, id, tab, report, revision, mutable, act }: { kind: Kind; id: string; tab: string; report?: string; revision: number; mutable: boolean; act: (action: Action) => void }) {
  const { language } = usePreferences(), m = contentMessages(language)
  const { admin, permissions } = useAdminAuth()
  const [page, setPage] = useState(1), [size, setSize] = useState(20)
  // Never pass parent report context to comments/replies. Tracker child lists
  // remain public metadata even when the parent inspection is report scoped.
  const state = useInspection<AdminPage<RecordData & Action> & { total_reactions?: number; distribution?: { type: string; count: number }[] }>(
    '/' + kind + '/' + id + '/' + tab, { ...(tab === 'reactions' ? {} : { page, per_page: size }), ...(report && !['comments', 'replies'].includes(tab) ? { report_id: report } : {}) }, true, revision)
  return <Boundary state={state}>{(data) => {
    if (tab === 'reactions') return <div className="grid gap-4"><MetadataFields data={data} keys={['total_reactions']} />
      <MetadataFields data={Object.fromEntries((data.distribution ?? []).filter((row) => ['cheer', 'applaud', 'love', 'idea', 'sad'].includes(row.type)).map((row) => [row.type, row.count]))} keys={['cheer', 'applaud', 'love', 'idea', 'sad']} />
      <p className="text-xs text-muted-foreground">{m.reactionHelp}</p></div>
    return <div className="grid gap-4">
      {['entries', 'comments', 'replies'].includes(tab) ? <ContentTable kind={tab === 'entries' ? 'entries' : 'comments'} items={data.items} />
        : <ul className="grid gap-3">{!data.items.length && <li className="p-4 text-sm text-muted-foreground">{m.empty}</li>}{data.items.map((row) => <li key={row.id} className="grid gap-3 rounded-lg border p-4">
          <strong className="text-sm"><bdi>#{row.id}</bdi></strong>
          {tab === 'media' ? <><MetadataFields data={row} keys={['source_type', 'sort_order']} />
            {row.asset && typeof row.asset === 'object' && <MetadataFields data={row.asset as Record<string, unknown>} keys={['id', 'mime_type', 'size_bytes', 'processing_status']} />}
          </> : <MetadataFields data={row} keys={tab === 'moderation-history' ? ['action_type', 'status', 'issuer_role', 'starts_at', 'ends_at', 'revoked_at']
            : tab === 'habit-rules' ? ['rule_type', 'weekdays', 'frequency_period', 'target_count', 'effective_from', 'effective_to', 'is_current']
              : ['old_status', 'new_status', 'effective_date', 'occurred_at']} />}
          {tab === 'moderation-history' && mutable && permissions.has(kind + '.moderate') && canReverse(row, permissions, admin?.role === 'super_admin')
            && <Button variant="outline" className="w-fit" onClick={() => act(row)}>{m.restore} <bdi>#{row.id}</bdi></Button>}
        </li>)}</ul>}
      {tab === 'media' && <p className="text-xs text-muted-foreground">{m.mediaHelp}</p>}
      <DataTablePagination page={data.pagination.current_page} lastPage={data.pagination.last_page} total={data.pagination.total} perPage={data.pagination.per_page} sizes={[10, 20, 50, 100]} language={language} labels={m}
        onPage={setPage} onSize={(value) => { setPage(1); setSize(value) }} />
    </div>
  }}</Boundary>
}

export default function ContentDetail({ kind, id }: { kind: Kind; id: string }) {
  const { language } = usePreferences(), m = contentMessages(language), { admin, permissions } = useAdminAuth()
  const location = useLocation(), navigate = useNavigate(), cache = useQueryClient()
  const reportValues = new URLSearchParams(location.search).getAll('report_id'), report = reportValues[0]
  const reportAllowed = permissions.has('reports.view') && permissions.has('reports.review') && permissions.has(kind + '.moderate')
  const validContext = reportValues.length === 0 || (reportValues.length === 1 && /^[1-9][0-9]*$/.test(report) && reportAllowed)
  const [draftReport, setDraftReport] = useState(report ?? ''), [tab, setTab] = useState('overview'), [revision, setRevision] = useState(0)
  const [operation, setOperation] = useState<MutationSpec | null>(null), [message, setMessage] = useState('')
  const detail = useInspection<RecordData>('/' + kind + '/' + id, report ? { report_id: report } : {}, validContext, revision)
  function moderate(action?: Action) {
    const restoring = Boolean(action)
    setMessage('')
    setOperation({ title: restoring ? m.restore : m.restrict, target: m[kind] + ' #' + id + (action ? ' · #' + action.id : ''), path: '/' + kind + '/' + id + (restoring ? '/restore' : '/restrict'),
      idempotent: true, proof: action?.issuer_role === 'super_admin', restriction: restoring,
      body: { ...(report ? { report_id: report } : {}), ...(action ? { moderation_action_id: action.id } : {}) }, fields: [{ key: 'reason', label: 'reason', min: 10, max: 1000 }],
      formatError: (failure) => {
        if (failure instanceof AdminApiError && [404, 409].includes(failure.status ?? 0)) { setRevision((value) => value + 1); void cache.invalidateQueries({ queryKey: ['content-metadata'] }) }
        return contentError(failure, language)
      } })
  }
  return <>
    <PageHeader title={m[kind] + ' #' + id} description={m.stateHelp} action={<Button variant="outline" nativeButton={false} render={<Link to={'/admin/' + kind} />}>{m.back}</Button>} />
    {reportAllowed && <form className="mb-4 flex flex-wrap items-end gap-2" onSubmit={(event) => { event.preventDefault(); navigate({ pathname: location.pathname, search: draftReport ? '?report_id=' + encodeURIComponent(draftReport) : '' }) }}>
      <FormField id="exact-report" label={m.reportId}>{(props) => <Input {...props} inputMode="numeric" pattern="[1-9][0-9]*" value={draftReport} onChange={(event) => setDraftReport(event.target.value)} />}</FormField>
      <Button variant="outline" type="submit">{m.inspect}</Button>{report && <Button variant="ghost" type="button" onClick={() => navigate(location.pathname)}>{m.clearReport}</Button>}
      <p className="w-full text-xs text-muted-foreground">{m.reportHelp}</p>
    </form>}
    {message && <p role="status" className="mb-4 text-sm">{message}</p>}
    {!validContext ? <p role="alert">{m.forbidden}</p> : <Boundary state={detail}>{(item) => {
      const mutable = kind !== 'comments' || item.is_deleted === false
      const authorized = ['public_content', 'report_scoped_content'].includes(item.content_access) && mutable
      const publicScope = item.content_access === 'public_content' && item.distribution_eligible === true && mutable
      const tabs: Tab[] = [{ key: 'overview', label: m.overview },
        ...(authorized && kind === 'trackers' ? [{ key: 'lifecycle-history', label: m.lifecycle }, ...(item.type === 'habit' ? [{ key: 'habit-rules', label: m.rules }] : []),
          ...(permissions.has('entries.view_moderation') ? [{ key: 'entries', label: m.entries }] : [])] : []),
        ...(authorized && ['entries', 'posts'].includes(kind) ? [{ key: 'media', label: m.media }] : []),
        ...(authorized && kind === 'posts' ? [{ key: 'reactions', label: m.reactions }] : []),
        ...(publicScope && permissions.has('comments.view_moderation') && (kind === 'posts' || (kind === 'comments' && item.comment_type === 'top_level'))
          ? [{ key: kind === 'posts' ? 'comments' : 'replies', label: kind === 'posts' ? m.comments : m.replies }] : []),
        ...(permissions.has('moderation.actions.view') ? [{ key: 'moderation-history', label: m.history }] : [])]
      const active = tabs.find((entry) => entry.key === tab)?.key ?? 'overview'
      return <div className="grid gap-4">
        <div className="flex flex-wrap gap-2" role="tablist" aria-label={m.details} onKeyDown={(event) => {
          const index = tabs.findIndex((entry) => entry.key === active), direction = language === 'ar' ? -1 : 1
          const next = event.key === 'ArrowRight' ? (index + direction + tabs.length) % tabs.length : event.key === 'ArrowLeft' ? (index - direction + tabs.length) % tabs.length : event.key === 'Home' ? 0 : event.key === 'End' ? tabs.length - 1 : -1
          if (next >= 0) { event.preventDefault(); setTab(tabs[next].key); document.getElementById('content-tab-' + tabs[next].key)?.focus() }
        }}>{tabs.map((entry) => <Button id={'content-tab-' + entry.key} role="tab" aria-selected={active === entry.key} aria-controls="content-panel" tabIndex={active === entry.key ? 0 : -1} variant={active === entry.key ? 'secondary' : 'ghost'} key={entry.key} onClick={() => setTab(entry.key)}>{entry.label}</Button>)}</div>
        <Card id="content-panel" role="tabpanel" aria-labelledby={'content-tab-' + active} className="gap-4 p-5">
          {active === 'overview' ? <>
            <MetadataFields data={item} labels={{ status: kind === 'posts' ? m.publicationStatus : m.status }} keys={['id', 'content_access', 'type', 'status', 'visibility', 'is_archived', 'moderation_status', 'directly_restricted', 'effectively_restricted', 'distribution_eligible', 'is_deleted', 'post_type', 'comment_type', 'start_date', 'timezone', 'category_id', 'activity_date', 'created_at', 'streak_eligible']} />
            {item.is_deleted === true ? <p className="text-sm">{m.deleted}: {m.deletedHelp}</p> : authorized ? <div className="grid gap-3 rounded-lg border p-4">
              <h2 className="font-semibold">{m.content}</h2>{typeof item.title === 'string' && <p className="break-words font-medium">{item.title}</p>}
              {typeof item.content === 'string' ? <p className="whitespace-pre-wrap break-words">{item.content}</p> : <p>{m.noBody}</p>}
            </div> : <p className="text-sm text-muted-foreground">{m.privateHelp}</p>}
            <div className="flex flex-wrap gap-2">{authorized && permissions.has(kind + '.moderate') && <Button variant="outline" onClick={() => moderate()}>{m.restrict}</Button>}
              <Button variant="ghost" onClick={() => { setRevision((value) => value + 1); setMessage('') }}>{m.retry}</Button></div>
          </> : <RelatedPanel key={active + ':' + revision} kind={kind} id={id} tab={active} report={report} revision={revision} mutable={mutable} act={(action) => { if (mutable && permissions.has(kind + '.moderate') && canReverse(action, permissions, admin?.role === 'super_admin')) moderate(action) }} />}
        </Card>
      </div>
    }}</Boundary>}
    {operation && <MutationDialog spec={operation} close={() => setOperation(null)} success={() => {
      setRevision((value) => value + 1); setTab('overview'); setMessage(m.done); void cache.invalidateQueries({ queryKey: ['content-metadata'] })
    }} />}
  </>
}
