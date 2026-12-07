import { useState } from 'react'
import type { ReactNode } from 'react'
import type { UseQueryResult } from '@tanstack/react-query'
import { Link } from 'react-router'
import { Activity, ArrowUpRight, RefreshCw, Target, Users } from 'lucide-react'
import { Button } from '@/components/ui/button'
import { Card } from '@/components/ui/card'
import { Input } from '@/components/ui/input'
import { Label } from '@/components/ui/label'
import { ErrorState, LoadingState, PageHeader, StatCard, StatusBadge } from '@/components/shared/admin-components'
import { sections } from '@/app/navigation'
import { useAdminAuth } from '../auth/context'
import { AdminApiError } from '../api/adminApi'
import { usePreferences } from '@/providers/preferences-context'
import { dashboardMessages } from './messages'
import type { DashboardMessage } from './messages'
import { canRead, modules, numberValue, periods, records, valueAt } from './contracts'
import type { DashboardData, Filters, Module, Period } from './contracts'
import { useDashboardQueries } from './queries'
import { DataChart } from './Charts'

function QueryPanel({ query, title, children }: {
  query: UseQueryResult<DashboardData, Error>; title: string; children: (data: DashboardData) => ReactNode
}) {
  const { language } = usePreferences()
  const m = dashboardMessages(language)
  const denied = query.error instanceof AdminApiError && [401, 403].includes(query.error.status ?? 0)
  return <Card className="dashboard-panel" aria-label={title}>
    <h2>{title}</h2>
    {query.isPending ? <LoadingState label={m.loading} /> : <>
      {query.isError && <ErrorState message={(denied ? m.denied : m.failed) + (query.data && !denied ? ' ' + m.stale : '')}
        retryLabel={m.retry} retry={() => void query.refetch()} />}
      {query.data && !denied && children(query.data)}
    </>}
  </Card>
}

function todayInZone(timezone: string) {
  const parts = new Intl.DateTimeFormat('en', { timeZone: timezone, year: 'numeric', month: '2-digit', day: '2-digit' }).formatToParts()
  return ['year', 'month', 'day'].map((key) => parts.find((part) => part.type === key)?.value).join('-')
}

function FiltersBar({ filters, setFilters, timezone, refreshing, refresh }: {
  filters: Filters; setFilters: (filters: Filters) => void; timezone?: string; refreshing: boolean; refresh: () => void
}) {
  const { language } = usePreferences()
  const m = dashboardMessages(language)
  const [period, setPeriod] = useState<Period>(filters.period)
  const [from, setFrom] = useState(filters.from ?? '')
  const [to, setTo] = useState(filters.to ?? '')
  const [error, setError] = useState('')
  const today = todayInZone(timezone ?? 'Asia/Amman')
  return <div className="mb-6 rounded-xl border bg-card p-4">
    <div className="flex flex-wrap items-end gap-3">
      <div className="grid gap-2"><Label htmlFor="report-period">{m.period}</Label>
        <select id="report-period" className="dashboard-select" value={period} onChange={(event) => {
          const next = event.target.value as Period
          setPeriod(next)
          setError('')
          if (next !== 'custom') setFilters({ period: next, granularity: filters.granularity })
        }}>{periods.map((key) => <option key={key} value={key}>{m[key]}</option>)}</select>
      </div>
      <div className="grid gap-2"><Label htmlFor="report-interval">{m.granularity}</Label>
        <select id="report-interval" className="dashboard-select" value={filters.granularity ?? 'auto'} onChange={(event) => {
          const value = event.target.value
          setFilters({ ...filters, granularity: value === 'auto' ? undefined : value as Filters['granularity'] })
        }}>{(['auto', 'day', 'week', 'month'] as const).map((key) => <option key={key} value={key}>{m[key]}</option>)}</select>
      </div>
      <Button variant="outline" disabled={refreshing} onClick={refresh} aria-label={m.refresh}><RefreshCw size={16} />{m.refresh}</Button>
      <p className="text-xs text-muted-foreground sm:ms-auto">{m.timezone}: <bdi>{timezone ?? m.unavailable}</bdi></p>
    </div>
    {period === 'custom' && <form className="mt-4 flex flex-wrap items-end gap-3" onSubmit={(event) => {
      event.preventDefault()
      const start = Date.parse(from)
      const end = Date.parse(to)
      if (!Number.isFinite(start) || !Number.isFinite(end) || start > end || to > today || (end - start) / 86400000 >= 366) {
        setError(m.datesError)
        return
      }
      setError('')
      setFilters({ period: 'custom', from, to, granularity: filters.granularity })
    }}>
      <div className="grid gap-2"><Label htmlFor="report-from">{m.from}</Label><Input id="report-from" type="date" required value={from} max={to || today} onChange={(event) => setFrom(event.target.value)} /></div>
      <div className="grid gap-2"><Label htmlFor="report-to">{m.to}</Label><Input id="report-to" type="date" required value={to} min={from} max={today} onChange={(event) => setTo(event.target.value)} /></div>
      <Button type="submit">{m.apply}</Button>
      {error && <p role="alert" className="text-sm text-destructive">{error}</p>}
    </form>}
  </div>
}

function Metrics({ data, metrics }: { data: DashboardData; metrics: Module['metrics'] }) {
  const { language } = usePreferences()
  const m = dashboardMessages(language)
  return <div className="metrics-grid">
    {metrics.map(({ path, label }) => <StatCard key={path} label={m[label]}
      value={numberValue(valueAt(data, path))?.toLocaleString(language) ?? m.unavailable}
      detail={path.includes('in_period') ? m.selectedPeriod : ''} icon={<Activity size={16} />} />)}
  </div>
}

function MoneyList({ data, path, title }: { data: DashboardData; path: string; title: string }) {
  const { language } = usePreferences()
  const m = dashboardMessages(language)
  const value = valueAt(data, path)
  const entries = value && typeof value === 'object' && !Array.isArray(value) ? Object.entries(value) : []
  return <div className="rounded-lg border p-3 text-sm">
    <h3 className="font-semibold">{title}</h3>
    {entries.length ? <ul className="mt-2">{entries.map(([currency, amount]) => <li key={currency} dir="ltr">
      {/^[A-Z]{3}$/.test(currency) && typeof amount === 'string' && /^-?\d+\.\d+$/.test(amount) ? `${currency} ${amount}` : m.unavailable}
    </li>)}</ul> : <p>{m.unavailable}</p>}
  </div>
}

function ModuleContent({ data, module }: { data: DashboardData; module: Module }) {
  const { language } = usePreferences()
  const m = dashboardMessages(language)
  return <div className="grid min-w-0 gap-5">
    {['marketplace', 'subscriptions'].includes(module.id) && <p className="text-sm text-muted-foreground">{m.simulated}. {m.realRevenue}.</p>}
    <Metrics data={data} metrics={module.metrics} />
    <DataChart title={m[module.chart.title]} source={valueAt(data, module.chart.path)} values={module.chart.values.map((value) => ({ key: value.key, label: m[value.label] }))} />
    {module.id === 'progress-activity' && <DataChart title={m.wapmTrend} source={data.wapm_series} values={[{ key: 'progress_makers', label: m.wapm }]} />}
    {module.distribution && <DataChart distribution title={m[module.distribution.title]} source={valueAt(data, module.distribution.path)}
      labelKey={module.distribution.label} values={[{ key: 'count', label: m.count }]} />}
    {module.id === 'marketplace' && <MoneyList data={data} path="demo_commerce.gross_demo_purchase_value" title={m.simulated} />}
    {module.id === 'ai-usage' && <>
      <p className="text-sm text-muted-foreground">{m.estimated}. {m.verifiedInvoices}.</p>
      <MoneyList data={data} path="estimated_costs.synthetic_by_currency" title={m.synthetic} />
      <MoneyList data={data} path="estimated_costs.non_synthetic_by_currency" title={m.otherCosts} />
    </>}
  </div>
}

const attentionTargets: Record<string, string> = {
  urgent_reports: 'reports', pending_reports: 'reports', unassigned_reports: 'reports', escalated_reports: 'reports',
  pending_appeals: 'appeals', pending_creator_applications: 'creator-applications', pending_product_reviews: 'product-review', failed_ai_requests: 'ai',
}

const overviewMetrics = [
  { label: 'users', path: 'users.total', icon: Users, snapshot: true },
  { label: 'registrations', path: 'users.new_registrations', icon: Users, snapshot: false },
  { label: 'activeTrackers', path: 'progress.active_trackers', icon: Target, snapshot: true },
  { label: 'entries', path: 'progress.entries_in_period', icon: Activity, snapshot: false },
] as const

function Attention({ data }: { data: DashboardData }) {
  const { permissions } = useAdminAuth()
  const { language } = usePreferences()
  const m = dashboardMessages(language)
  const items = records(data.items) ?? []
  if (!items.length) return <p className="text-sm text-muted-foreground">{m.noResults}</p>
  return <ul className="divide-y">{items.map((item, index) => {
    const key = typeof item.key === 'string' ? item.key : ''
    const destination = sections.find((section) => section.id === attentionTargets[key])
    const permitted = destination?.permissions.every((permission) => permissions.has(permission))
    const text = <><span>{key in attentionTargets ? m[key as DashboardMessage] : m.unknown}</span>
      <span className="ms-auto font-semibold tabular-nums">{numberValue(item.count)?.toLocaleString(language) ?? m.unavailable}</span></>
    return <li key={index}>{permitted && destination ? <Link className="flex items-center gap-3 py-3 text-sm hover:underline" title={m.pending} to={'/admin/' + destination.id}>
      {text}<ArrowUpRight className="rtl:scale-x-[-1]" size={15} />
    </Link> : <div className="flex gap-3 py-3 text-sm">{text}</div>}</li>
  })}</ul>
}

function Recent({ data }: { data: DashboardData }) {
  const { language } = usePreferences()
  const m = dashboardMessages(language)
  const items = records(data.items) ?? []
  return items.length ? <ul className="divide-y">{items.map((item, index) => {
    const key = typeof item.type === 'string' ? item.type : ''
    const time = typeof item.occurred_at === 'string' ? new Date(item.occurred_at) : null
    return <li className="py-3 text-sm" key={index}>
      <p>{Object.hasOwn(m, key) ? m[key as DashboardMessage] : m.unknown} <bdi className="text-muted-foreground">#{numberValue(item.reference_id) ?? '—'}</bdi></p>
      <p className="mt-1 text-xs text-muted-foreground">{time && Number.isFinite(time.getTime()) ? time.toLocaleString(language, { timeZone: data.period.timezone }) : m.unavailable}</p>
    </li>
  })}</ul> : <p className="chart-state">{m.noResults}</p>
}

export default function DashboardPage({ detailed = false }: { detailed?: boolean }) {
  const { admin, permissions } = useAdminAuth()
  const { language } = usePreferences()
  const m = dashboardMessages(language)
  const [filters, setFilters] = useState<Filters>({ period: 'last_30_days' })
  const permitted = modules.filter((module) => canRead(module, permissions))
  const [selected, setSelected] = useState('user-growth')
  const module = permitted.find((entry) => entry.id === selected) ?? permitted[0]
  const overviewModules = modules.filter((entry) => ['user-growth', 'progress-activity', 'trackers'].includes(entry.id) && canRead(entry, permissions))
  const endpoints = detailed ? (module ? [module.id] : []) : ['overview', 'recent-activity', 'attention-required', ...overviewModules.map((entry) => entry.id)]
  const queries = useDashboardQueries(endpoints, filters)
  const metadata = queries.find((query) => query.data)?.data
  const overview = queries[0]
  return <>
    <PageHeader title={detailed ? m.analytics : m.dashboard} description={detailed ? m.privacy : `${m.welcome}, ${admin?.full_name ?? ''}`} />
    <FiltersBar filters={filters} setFilters={setFilters} timezone={metadata?.period.timezone}
      refreshing={queries.some((query) => query.isFetching)} refresh={() => queries.forEach((query) => void query.refetch())} />
    {metadata && <div className="mb-5 flex flex-wrap items-center gap-3 text-xs text-muted-foreground">
      <span>{metadata.period.from} — {metadata.period.to}</span>
      <span>{m.generated}: {new Date(metadata.generated_at).toLocaleString(language, { timeZone: metadata.period.timezone })}</span>
      {metadata.is_partial_period && <StatusBadge>{m.partial}</StatusBadge>}
    </div>}
    {detailed ? <>
      <div className="mb-5 grid max-w-sm gap-2"><Label htmlFor="analytics-section">{m.section}</Label>
        <select id="analytics-section" className="dashboard-select" value={module?.id ?? ''} onChange={(event) => setSelected(event.target.value)}>
          {permitted.map((entry) => <option key={entry.id} value={entry.id}>{m[entry.title]}</option>)}
        </select>
      </div>
      {module && overview ? <QueryPanel query={overview} title={m[module.title]}>{(data) => <ModuleContent data={data} module={module} />}</QueryPanel> : <p>{m.noAnalytics}</p>}
    </> : <div className="grid gap-5">
      <QueryPanel query={overview} title={m.wapm}>{(data) => <>
        <div className="dashboard-hero">
          <div><p>{m.currentWeek}</p><strong className="my-3 block text-4xl font-bold tabular-nums">{numberValue(valueAt(data, 'progress.wapm.current_week'))?.toLocaleString(language) ?? m.unavailable}</strong>
            <p>{m.wapmHelp}</p><p>{m.previousWeek}: {numberValue(valueAt(data, 'progress.wapm.previous_week'))?.toLocaleString(language) ?? m.unavailable}</p></div>
        </div>
        <div className="metrics-grid">
          {overviewMetrics.map(({ label, path, icon: Icon, snapshot }) =>
            <StatCard key={label} label={m[label]} value={numberValue(valueAt(data, path))?.toLocaleString(language) ?? m.unavailable}
              detail={snapshot ? m.snapshot : m.selectedPeriod} icon={<Icon size={17} />} />
          )}
        </div>
      </>}</QueryPanel>
      {overviewModules.length ? <div className="grid min-w-0 gap-5 xl:grid-cols-3">
        {overviewModules.map((entry, index) => <QueryPanel key={entry.id} query={queries[index + 3]} title={m[entry.title]}>{(data) =>
          entry.id === 'trackers' ? <DataChart bar distribution title={m.distribution}
            source={['active', 'completed', 'archived'].map((status) => ({ name: status, count: valueAt(data, 'summary.' + status + '_trackers') }))}
            values={[{ key: 'count', label: m.count }]} />
            : <DataChart title={m[entry.chart.title]} source={valueAt(data, entry.chart.path)} values={entry.chart.values.map((value) => ({ key: value.key, label: m[value.label] }))} />
        }</QueryPanel>)}
      </div> : <p className="text-sm text-muted-foreground">{m.noAnalytics}</p>}
      <div className="dashboard-panels">
        <QueryPanel query={queries[1]} title={m.recent}>{(data) => <Recent data={data} />}</QueryPanel>
        <QueryPanel query={queries[2]} title={m.attention}>{(data) => <Attention data={data} />}</QueryPanel>
      </div>
    </div>}
  </>
}
