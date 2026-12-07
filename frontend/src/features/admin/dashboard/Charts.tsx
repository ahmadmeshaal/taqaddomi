import { useId } from 'react'
import { Bar, BarChart, CartesianGrid, Legend, Line, LineChart, ResponsiveContainer, Tooltip, XAxis, YAxis } from 'recharts'
import { usePreferences } from '@/providers/preferences-context'
import { dashboardMessages } from './messages'
import type { DashboardMessage } from './messages'
import { numberValue, records } from './contracts'

const colors = ['var(--chart-progress)', 'var(--chart-secondary)', 'var(--chart-tertiary)']
const commonLabels: Record<string, DashboardMessage> = { active: 'active', completed: 'completed', archived: 'archived',
  pending: 'pendingStatus', failed: 'failedStatus', approved: 'approved', rejected: 'rejected', suspended: 'suspended',
  banned: 'banned', deactivated: 'deactivated', journey: 'journey', habit: 'habit', free: 'free', other: 'unknown' }

export function DataChart({ title, source, values, distribution, labelKey = 'name', bar = false }: {
  title: string; source: unknown; values: { key: string; label: string }[];
  distribution?: boolean; labelKey?: string; bar?: boolean
}) {
  const { language } = usePreferences()
  const m = dashboardMessages(language)
  const id = useId()
  const rows = records(source)
  if (!rows) return <p className="chart-state">{m.unavailable}</p>
  if (!rows.length) return <p className="chart-state">{m.noResults}</p>
  const data = rows.map((row) => {
    const raw = distribution ? (language === 'ar' && labelKey === 'name_en' ? row.name_ar ?? row.name_en : row[labelKey])
      : row.date ?? row.week_start ?? row.month
    const label = typeof raw === 'string' ? (commonLabels[raw] ? m[commonLabels[raw]] : raw) : m.unknown
    const points: Record<string, number | string | null> = { label }
    for (const value of values) points[value.key] = numberValue(row[value.key])
    return points
  })
  const chartData = distribution ? data.slice(0, 12) : data
  const hasValues = data.some((row) => values.some((value) => numberValue(row[value.key]) !== null))
  if (!hasValues) return <p className="chart-state">{m.unavailable}</p>
  const allZero = data.every((row) => values.every((value) => row[value.key] === 0))
  const axes = <>
    <CartesianGrid stroke="var(--border)" strokeDasharray="3 3" vertical={false} />
    <XAxis dataKey="label" tick={{ fill: 'var(--muted-foreground)', fontSize: 11 }} tickLine={false} minTickGap={20} />
    <YAxis tick={{ fill: 'var(--muted-foreground)', fontSize: 11 }} tickLine={false} width={48} />
    <Tooltip contentStyle={{ background: 'var(--popover)', border: '1px solid var(--border)', borderRadius: 8, color: 'var(--foreground)' }} />
    <Legend />
  </>
  return <figure aria-labelledby={id} className="min-w-0">
    <figcaption id={id} className="mb-3 font-semibold">{title}</figcaption>
    {allZero && <p className="mb-2 text-xs text-muted-foreground">{m.empty}</p>}
    <div dir="ltr" className="h-64 w-full min-w-0" data-testid="dashboard-chart">
      <ResponsiveContainer width="100%" height="100%">
        {bar || distribution ? <BarChart data={chartData} accessibilityLayer>{axes}
          {values.map((value, index) => <Bar key={value.key} dataKey={value.key} name={value.label} fill={colors[index % colors.length]} radius={[3, 3, 0, 0]} isAnimationActive={false} />)}
        </BarChart> : <LineChart data={chartData} accessibilityLayer>{axes}
          {values.map((value, index) => <Line key={value.key} dataKey={value.key} name={value.label} stroke={colors[index % colors.length]} strokeWidth={2} dot={chartData.length === 1 ? { r: 3 } : false} connectNulls={false} isAnimationActive={false} />)}
        </LineChart>}
      </ResponsiveContainer>
    </div>
    <details className="mt-3 text-xs"><summary className="cursor-pointer text-muted-foreground">{m.viewData}</summary>
      <div className="max-h-64 overflow-auto"><table className="w-full text-start">
        <caption className="sr-only">{title}</caption>
        <thead><tr><th scope="col" className="p-2 text-start">{distribution ? m.category : m.date}</th>{values.map((value) => <th scope="col" className="p-2 text-start" key={value.key}>{value.label}</th>)}</tr></thead>
        <tbody>{data.map((row, index) => <tr key={index} className="border-t"><th scope="row" className="p-2 text-start font-normal">{row.label}</th>
          {values.map((value) => <td key={value.key} className="p-2">{numberValue(row[value.key])?.toLocaleString(language) ?? m.unavailable}</td>)}
        </tr>)}</tbody>
      </table></div>
    </details>
  </figure>
}
