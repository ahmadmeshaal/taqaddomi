import { useEffect, useState } from 'react'
import { Link } from 'react-router'
import { FileText } from 'lucide-react'
import { Card } from '@/components/ui/card'
import { Button } from '@/components/ui/button'
import { Input } from '@/components/ui/input'
import { PageHeader, DataTable, EmptyState } from '@/components/shared/admin-components'
import { DataTablePagination, SortControl } from '@/components/shared/data-table-controls'
import { DateRangeFilter } from '@/components/shared/date-range-filter'
import { catalog } from './catalog'
import { AddFilter, FacetedFilter, FilterOptionList, FilterChip } from '@/components/shared/filter-menus'
import { AiPeriod } from '../billing/AiViews'
import { DataChart } from '../dashboard/Charts'
import { operationLabel } from './labels'
import { usePreferences } from '@/providers/preferences-context'
import { useAdminAuth } from '../auth/context'
import { Boundary } from '../content/components'
import { useInspection } from '../content/data'
import type { Params } from '../management/data'
import type { AdminPage } from '../api/adminApi'
import { billingMessages } from '../billing/messages'
import { BroadcastComposer } from './BroadcastComposer'
import { MutationDialog } from '../management/MutationDialog'
import type { MutationSpec } from '../management/MutationDialog'

type Row = Record<string, unknown> & { id: string | number }
const definitions = {
  notifications: { path: '/notifications', title: ['Notifications', 'الإشعارات'], keys: ['id', 'type', 'recipient_id', 'created_at', 'read_at'], filters: { read: ['read', 'unread'], recipient_id: [] }, stats: ['retained_records', 'read_records', 'unread_records', 'broadcast_records', 'created_today'] },
  broadcasts: { path: '/notifications/broadcasts', title: ['Broadcasts', 'البث الجماعي'], keys: ['id', 'audience', 'status', 'preview_count_at_creation', 'delivered', 'skipped', 'failed', 'processed', 'created_at', 'completed_at'], filters: { status: ['pending', 'processing', 'completed', 'cancelled', 'failed'] }, stats: [] },
  reminders: { path: '/reminders', title: ['Reminders', 'التذكيرات'], keys: ['id', 'user_id', 'is_active', 'schedule_type', 'due', 'next_run_at', 'last_sent_at', 'created_at'], filters: { active: ['true', 'false'], user_id: [] }, stats: ['total', 'active', 'inactive', 'due', 'upcoming', 'recorded_sent'] },
  'audit-logs': { path: '/audit-logs', title: ['Audit logs', 'سجل التدقيق'], keys: ['id', 'actor_id', 'action', 'category', 'target_type', 'target_id', 'request_id', 'occurred_at'], filters: { id: [], actor_id: [], target_id: [], request_id: [] }, stats: ['total'] },
  'security-events': { path: '/security-events', title: ['Security events', 'أحداث الأمان'], keys: ['id', 'event_type', 'admin_id', 'user_id', 'occurred_at'], filters: { admin_id: [], user_id: [] }, stats: ['total_recorded', 'recorded_authentication_failures', 'administrative_events', 'account_security_changes'] },
} as const
export type OperationsKind = keyof typeof definitions
function SafeFields({ data, keys }: { data: Record<string, unknown>; keys: readonly string[] }) {
  const { language } = usePreferences(), label = (key: string) => operationLabel(language, key)
  return <dl className="grid gap-x-5 gap-y-2 text-xs sm:grid-cols-2">{keys.map((key) => {
    const raw = data[key], value = key === 'read_at' && raw === null ? label('unread') : raw === null ? key === 'actor_id' ? label('unavailable_actor') : '—' : typeof raw === 'boolean' ? label(raw ? 'yes' : 'no') : typeof raw === 'string' && !['id', 'request_id'].includes(key) && !key.endsWith('_at') ? label(raw) : typeof raw === 'number' || typeof raw === 'string' ? String(raw) : label('unavailable')
    return <div key={key} className="min-w-0"><dt className="text-muted-foreground">{label(key)}</dt><dd className="mt-0.5 break-words">{value}</dd></div>
  })}</dl>
}
function ValueEditor({ name, initial = '', apply }: { name: string; initial?: string; apply: (value: string) => void }) {
  const [value, setValue] = useState(initial), { language } = usePreferences()
  return <form className="grid gap-2" onSubmit={(event) => { event.preventDefault(); apply(value.trim()) }}><Input aria-label={operationLabel(language, name)} value={value} maxLength={name === 'type' ? 120 : 100} required pattern={name === 'request_id' ? '[0-9a-fA-F-]{36}' : name.endsWith('_id') || name === 'id' ? '[1-9][0-9]*' : undefined} onChange={(event) => setValue(event.target.value)} /><Button type="submit">{operationLabel(language, 'apply')}</Button></form>
}
export default function OperationsPage({ kind, id }: { kind: OperationsKind; id?: string }) {
  const definition = definitions[kind], { language } = usePreferences(), { permissions } = useAdminAuth(), m = billingMessages(language)
  const label = (key: string) => operationLabel(language, key), analytics = ['audit-logs', 'security-events'].includes(kind)
  const [params, setParams] = useState<Params>({}), [page, setPage] = useState(1), [size, setSize] = useState(20), [view, setView] = useState(kind === 'security-events' && !permissions.has('security_events.view') ? 'policies' : 'records')
  const [revision, setRevision] = useState(0), [spec, setSpec] = useState<MutationSpec | null>(null)
  useEffect(() => { const refresh = () => setRevision((value) => value + 1); window.addEventListener('focus', refresh); const timer = setInterval(() => { if (!document.hidden) refresh() }, 30000); return () => { window.removeEventListener('focus', refresh); clearInterval(timer) } }, [])
  const title = definition.title[language === 'ar' ? 1 : 0]
  const quick = kind === 'notifications' ? 'read' : kind === 'broadcasts' ? 'status' : kind === 'reminders' ? 'active' : undefined
  const quickValues = quick ? (definition.filters as Record<string, readonly string[]>)[quick] : []
  const list = useInspection<AdminPage<Row> & Row>(definition.path + (id ? '/' + encodeURIComponent(id) : ''), id ? {} : { ...params, page, per_page: size }, view === 'records', revision)
  const stats = useInspection<Record<string, unknown>>(definition.path + '/statistics', params, !id && !!definition.stats.length && view === 'records', revision)
  const overview = useInspection<Record<string, unknown>>('/security/overview', {}, view === 'overview' && permissions.has('audit_logs.view') && permissions.has('security_events.view'))
  const policies = useInspection<Record<string, unknown>>('/security/settings', {}, view === 'policies' && permissions.has('security.settings.manage'))
  function change(key: string, value?: string) { setParams((current) => Object.fromEntries(Object.entries({ ...current, [key]: value }).filter(([, v]) => v !== undefined && v !== ''))); setPage(1) }
  return <><PageHeader title={title} description={language === 'ar' ? 'بيانات وصفية مسجلة فقط. لا تثبت العرض أو وجود تهديد نشط.' : 'Recorded metadata only. Records do not establish display, external delivery or an active threat.'} />
    {kind === 'broadcasts' && !id && permissions.has('notifications.broadcast') && <BroadcastComposer success={() => setRevision((value) => value + 1)} />}
    {kind === 'broadcasts' && id && permissions.has('notifications.manage') && ['pending', 'processing'].includes(String(list.data?.status)) && <Button variant="outline" onClick={() => setSpec({ title: language === 'ar' ? 'إلغاء البث' : 'Cancel broadcast', target: language === 'ar' ? 'لا يمكن استرجاع الإشعارات المسلمة' : 'Already stored notifications cannot be recalled', path: definition.path + '/' + id + '/cancel', proof: true })}>{language === 'ar' ? 'إلغاء البث' : 'Cancel broadcast'}</Button>}
    {spec && <MutationDialog spec={spec} close={() => setSpec(null)} success={() => setRevision((value) => value + 1)} />}
    {kind === 'security-events' && <div className="mb-4 flex flex-wrap gap-2">{permissions.has('security_events.view') && <Button variant="outline" onClick={() => setView('records')}>{title}</Button>}{permissions.has('audit_logs.view') && permissions.has('security_events.view') && <Button variant="outline" onClick={() => setView('overview')}>{m.overview}</Button>}{permissions.has('security.settings.manage') && <Button variant="outline" onClick={() => setView('policies')}>{language === 'ar' ? 'سياسات للقراءة فقط' : 'Read-only policies'}</Button>}</div>}
    {view === 'overview' ? <Boundary state={overview}>{(data) => <SafeFields data={data} keys={['recorded_audit_logs', 'recorded_security_events', 'recorded_authentication_failures']} />}</Boundary> : view === 'policies' ? <Boundary state={policies}>{(data) => <SafeFields data={data} keys={['admin_totp_required', 'csrf_required', 'reauthentication_single_use', 'session_idle_minutes', 'reauthentication_window_seconds', 'retention_policy']} />}</Boundary> : <>
    {!id && analytics && <AiPeriod params={params} timezone={String((list.data?.period as Record<string, unknown> | undefined)?.timezone ?? 'Asia/Amman')} change={(next) => { setParams(next); setPage(1) }} />}
    {!id && !!definition.stats.length && <Card className="mb-4 p-4"><Boundary state={stats}>{(data) => <><SafeFields data={data} keys={definition.stats} />{analytics && <DataChart title={language === 'ar' ? 'الأحداث المسجلة بمرور الوقت' : 'Recorded events over time'} source={data.trend} values={[{ key: 'count', label: m.total }]} />}</>}</Boundary></Card>}
    <Card className="gap-4 p-4">{!id && <><div className="flex flex-wrap items-center gap-2">{quick && <FacetedFilter label={label(quick)} value={String(params[quick] ?? '')} options={[{ value: '', label: m.all }, ...quickValues.map((value) => ({ value, label: label(value) }))]} change={(value) => change(quick, value)} />}<AddFilter label={m.addFilter} backLabel={m.back} fields={[
      ...Object.entries({ ...definition.filters, ...(kind === 'audit-logs' ? { category: catalog.action_prefixes, target_type: catalog.target_types } : kind === 'security-events' ? { event_type: catalog.event_types } : kind === 'notifications' ? { type: [] } : {}) }).filter(([key]) => key !== quick).map(([key, values]) => ({ key, label: label(key), icon: <FileText size={14} />, editor: (close: () => void) => values.length ? <FilterOptionList label={label(key)} options={values.map((value: string) => ({ value, label: label(value) }))} value={String(params[key] ?? '')} choose={(value) => { change(key, value); close() }} /> : <ValueEditor name={key} initial={String(params[key] ?? '')} apply={(value) => { change(key, value); close() }} /> })),
      { key: 'dates', label: m.dates, icon: <FileText size={14} />, editor: (close) => <DateRangeFilter from={String(params.from ?? '')} to={String(params.to ?? '')} labels={m} language={language} apply={(from, to) => { if (analytics && (!from || !to) && (from || to)) return; setParams((current) => ({ ...current, from: from || undefined, to: to || undefined, ...(['audit-logs', 'security-events'].includes(kind) ? { period: from && to ? 'custom' : undefined } : {}) })); setPage(1); close() }} /> },
    ]} />{kind === 'audit-logs' && <SortControl field={String(params.sort_by ?? 'occurred_at')} direction={String(params.sort_direction ?? 'desc')} options={['id', 'occurred_at'].map((value) => ({ value, label: label(value) }))} labels={m} change={(sort_by, sort_direction) => { setParams((current) => ({ ...current, sort_by, sort_direction })); setPage(1) }} />}{Object.keys(params).length > 0 && <Button variant="ghost" onClick={() => { setParams({}); setPage(1) }}>{m.clearFilters}</Button>}</div><div className="flex flex-wrap gap-2">{Object.entries(params).filter(([, value]) => value !== undefined).map(([key, value]) => <FilterChip key={key} label={label(key) + ': ' + value} editLabel={m.editFilter} removeLabel={m.removeFilter} editor={! ['from','to','period','granularity','sort_by','sort_direction'].includes(key) ? (close) => <ValueEditor name={key} initial={String(value)} apply={(next) => { change(key, next); close() }} /> : undefined} remove={() => { if (['from', 'to', 'period'].includes(key)) { setParams((current) => ({ ...current, from: undefined, to: undefined, period: undefined })); setPage(1) } else change(key) }} />)}</div></>}
    <Boundary state={list}>{(data) => id ? <SafeFields data={data} keys={definition.keys} /> : <><DataTable caption={title} className="[&_td]:whitespace-normal [&_td]:break-words" columns={[{ id: 'id', label: m.id }, { id: 'metadata', label: m.details }]} rows={data.items.map((row) => ({ id: row.id, cells: { id: kind === 'reminders' ? String(row.id) : <Button nativeButton={false} variant="outline" size="sm" render={<Link to={'/admin/' + kind + '/' + row.id} />}>#{row.id}</Button>, metadata: <SafeFields data={row} keys={definition.keys.filter((key) => key !== 'id')} /> } }))} empty={<EmptyState title={m.empty} description="" icon={<FileText />} />} /><DataTablePagination page={data.pagination.current_page} lastPage={data.pagination.last_page} perPage={data.pagination.per_page} total={data.pagination.total} sizes={[10, 20, 50, 100]} language={language} labels={m} onPage={setPage} onSize={(value) => { setSize(value); setPage(1) }} /></>}</Boundary></Card></>}
  </>
}
