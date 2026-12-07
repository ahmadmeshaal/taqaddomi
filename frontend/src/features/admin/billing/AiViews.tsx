import { useEffect, useState } from 'react'
import { Link } from 'react-router'
import { CalendarDays, FileText } from 'lucide-react'
import { DataTable, EmptyState, FormField } from '@/components/shared/admin-components'
import { DataTablePagination } from '@/components/shared/data-table-controls'
import { DateRangeFilter } from '@/components/shared/date-range-filter'
import { Popover, PopoverContent, PopoverTrigger } from '@/components/ui/popover'
import { Select } from '@/components/ui/select'
import { Button } from '@/components/ui/button'
import { Input } from '@/components/ui/input'
import { Card } from '@/components/ui/card'
import { usePreferences } from '@/providers/preferences-context'
import { useInspection } from '../content/data'
import { Boundary } from '../content/components'
import { DataChart } from '../dashboard/Charts'
import type { AdminPage } from '../api/adminApi'
import type { Params } from '../management/data'
import { BillingFilters } from './BillingFilters'
import { BillingFields, SafeMetrics } from './components'
import { amount, features, periods } from './data'
import type { Row } from './data'
import { billingMessages } from './messages'

export function AiPeriod({ params, change, timezone }: { params: Params; change: (params: Params) => void; timezone?: string }) {
  const { language } = usePreferences(), m = billingMessages(language), [open, setOpen] = useState(false), [error, setError] = useState(false)
  return <div className="mb-4 flex flex-wrap items-center gap-2"><Select label={m.period} value={String(params.period ?? 'last_30_days')} options={periods.map((value) => ({ value, label: m[value] }))} onValueChange={(value) => {
    if (value === 'custom') setOpen(true)
    else change({ ...params, period: value, from: undefined, to: undefined })
  }} /><Select label={m.granularity} value={String(params.granularity ?? 'day')} options={['day', 'week', 'month'].map((value) => ({ value, label: m[value] }))} onValueChange={(granularity) => change({ ...params, granularity })} />
    <Popover open={open} onOpenChange={(next) => { setOpen(next); setError(false) }}><PopoverTrigger render={<Button variant="outline" size="sm" />}><CalendarDays size={14} />{m.custom}</PopoverTrigger><PopoverContent className="w-80"><DateRangeFilter from={String(params.from ?? '')} to={String(params.to ?? '')} language={language} labels={m} apply={(from, to) => {
      if (!from && !to) { change({ ...params, period: 'last_30_days', from: undefined, to: undefined }); setOpen(false); return }
      const parts = timezone ? new Intl.DateTimeFormat('en', { timeZone: timezone, year: 'numeric', month: '2-digit', day: '2-digit' }).formatToParts() : [], today = ['year', 'month', 'day'].map((key) => parts.find((part) => part.type === key)?.value).join('-')
      if (!from || !to || to < from || (timezone && to > today) || (Date.parse(to) - Date.parse(from)) / 86400000 > 365) { setError(true); return }
      change({ ...params, period: 'custom', from, to }); setOpen(false)
    }} />{error && <p role="alert">{m.validation}</p>}</PopoverContent></Popover>
  </div>
}
const metricKeys = ['requests', 'completed', 'failed', 'pending', 'processing', 'recorded_input_tokens', 'recorded_output_tokens', 'recorded_total_tokens', 'unknown_input_requests', 'unknown_output_requests', 'unknown_total_token_requests', 'average_recorded_duration_ms', 'unknown_duration_requests', 'unknown_cost_requests']
export function AiCosts({ value }: { value: unknown }) {
  const { language } = usePreferences(), m = billingMessages(language)
  return <section className="grid gap-2"><h3 className="font-semibold">{m.estimatedCosts}</h3>{Array.isArray(value) && (value as Record<string, unknown>[]).map((row, index) => row && row.verified_invoice === false && typeof row.is_synthetic === 'boolean' ? <p className="rounded-lg border p-3 text-sm" key={index}><bdi>{amount(row.estimated_amount, row.currency, m.unavailable, 6)}</bdi> · {row.is_synthetic ? m.synthetic : m.nonSynthetic} · {m.requests}: {typeof row.recorded_requests === 'number' ? row.recorded_requests : m.unavailable}</p> : null)}<p className="text-xs text-muted-foreground">{m.costHelp}</p></section>
}
export function AiSummary({ data, trends = false }: { data: Record<string, unknown>; trends?: boolean }) {
  const { language } = usePreferences(), m = billingMessages(language)
  return <div className="grid gap-4"><SafeMetrics data={(data.summary ?? {}) as Record<string, unknown>} keys={metricKeys} /><AiCosts value={(data.summary as Record<string, unknown> | undefined)?.estimated_costs} />
    {['feature_distribution', 'provider_distribution', 'model_distribution', 'error_categories'].map((key) => Array.isArray(data[key]) ? <Card key={key} className="p-4"><DataChart title={m[key] ?? m.errors} source={(data[key] as Record<string, unknown>[]).filter((row) => typeof row.count === 'number').map((row) => ({ name: typeof row.value === 'string' ? m[row.value] ?? (key === 'model_distribution' && /^gemini-[A-Za-z0-9._-]+$/.test(row.value) ? row.value : m.other) : m.unknown, count: row.count }))} values={[{ key: 'count', label: m.requests }]} distribution bar /></Card> : null)}
    {trends && <Card className="p-4"><DataChart title={m.request_series} source={Array.isArray(data.request_series) ? (data.request_series as Record<string, unknown>[]).map((row) => ({ date: row.date, week_start: row.week_start, month: row.month, count: typeof row.count === 'number' ? row.count : null })) : null} values={[{ key: 'count', label: m.requests }]} /></Card>}
  </div>
}
export function UsageTable({ items }: { items: Row[] }) {
  const { language } = usePreferences(), m = billingMessages(language)
  return <DataTable caption={m.usage} className="content-table [&_th]:whitespace-normal [&_td]:whitespace-normal [&_td]:break-words" columns={[{ id: 'id', label: m.id }, { id: 'feature', label: m.feature }, { id: 'state', label: m.status }, { id: 'open', label: m.details }]} rows={items.map((row) => ({ id: row.id, cells: {
    id: <bdi>#{row.id}</bdi>, feature: <div className="grid gap-1 text-xs"><span>{m[String(row.feature)] ?? m.other}</span><span>{m[String(row.provider)] ?? m.other}</span></div>,
    state: <div className="grid gap-1 text-xs"><span>{m[String(row.status)] ?? m.other}</span><span>{m.total_recorded_tokens}: {typeof row.total_recorded_tokens === 'number' ? row.total_recorded_tokens : m.unavailable}</span></div>,
    open: <Button variant="outline" size="sm" nativeButton={false} render={<Link to={'/admin/ai/usage/' + row.id} />} aria-label={m.details + ' #' + row.id}><FileText size={14} /><span className="sr-only sm:not-sr-only">{m.details}</span></Button>,
  } }))} empty={<EmptyState title={m.empty} description="" icon={<FileText />} />} />
}
export function UsageList({ period, userId, models = [], onTimezone }: { period: Params; userId?: string; models?: string[]; onTimezone?: (value: string) => void }) {
  const { language } = usePreferences(), m = billingMessages(language), [filters, setFilters] = useState<Params>({}), [page, setPage] = useState(1)
  const read = useInspection<AdminPage<Row> & Record<string, unknown>>(userId ? '/ai/users/' + userId + '/usage' : '/ai/usage', { ...period, ...filters, page })
  useEffect(() => { const zone = (read.data?.period as Record<string, unknown> | undefined)?.timezone; if (typeof zone === 'string') onTimezone?.(zone) }, [read.data, onTimezone])
  return <Card className="gap-4 p-4"><BillingFilters kind="usage" params={filters} models={models} apply={(value) => { setFilters(value); setPage(1) }} /><Boundary state={read}>{(data) => userId && String(data.user_id) !== userId ? <p role="alert">{m.forbidden}</p> : <>
    {userId && <><AiSummary data={data} /><Quota data={(data.quota_resolution ?? {}) as Record<string, unknown>} /></>}
    <UsageTable items={data.items} /><DataTablePagination page={data.pagination.current_page} lastPage={data.pagination.last_page} perPage={data.pagination.per_page} total={data.pagination.total} sizes={[10, 20, 50, 100]} language={language} labels={m} onPage={setPage} onSize={(per_page) => { setFilters({ ...filters, per_page }); setPage(1) }} />
  </>}</Boundary></Card>
}
function Quota({ data }: { data: Record<string, unknown> }) {
  const { language } = usePreferences(), m = billingMessages(language)
  const byFeature = (data.features ?? {}) as Record<string, Record<string, unknown>>
  return <div className="grid gap-4"><h2 className="font-semibold">{m.userUsage}</h2><p className="text-sm text-muted-foreground">{m.quotaUnknown}</p><h3 className="font-semibold">{m.observation_period}</h3><BillingFields data={(data.observation_period ?? {}) as Record<string, unknown>} keys={['timezone', 'start_utc', 'end_exclusive_utc']} /><BillingFields data={(data.effective_plan ?? {}) as Record<string, unknown>} keys={['id', 'slug', 'name']} />
    {features.filter((key) => byFeature[key]).map((key) => <section key={key} className="grid gap-3 rounded-lg border p-4"><h3 className="font-semibold">{m[key]}</h3><BillingFields data={byFeature[key]} keys={['quota_key', 'configured_available', 'entitled', 'configured_quota', 'remaining_quota', 'requests_allowed', 'denial_reason']} /><SafeMetrics data={(byFeature[key].observed_usage ?? {}) as Record<string, unknown>} keys={['completed_non_synthetic', 'completed_synthetic', 'failed', 'pending', 'processing', 'other']} /></section>)}
    <p className="text-sm text-muted-foreground">{m.journeyHelp}</p></div>
}
export function UserUsage({ period, models, onTimezone }: { period: Params; models?: string[]; onTimezone?: (value: string) => void }) {
  const { language } = usePreferences(), m = billingMessages(language), [draft, setDraft] = useState(''), [id, setId] = useState('')
  return <div className="grid gap-4"><form className="flex flex-wrap items-end gap-2" onSubmit={(event) => { event.preventDefault(); setId(draft) }}><FormField id="ai-user-id" label={m.user_id}>{(props) => <Input {...props} required inputMode="numeric" pattern="[1-9][0-9]{0,17}" maxLength={18} value={draft} onChange={(event) => setDraft(event.target.value)} />}</FormField><Button type="submit">{m.loadUser}</Button></form>{id && <UsageList key={id + JSON.stringify(period)} period={period} userId={id} models={models} onTimezone={onTimezone} />}</div>
}
