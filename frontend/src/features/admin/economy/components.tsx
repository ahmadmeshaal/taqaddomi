import { Link } from 'react-router'
import { FileText } from 'lucide-react'
import { DataTable, EmptyState, StatusBadge } from '@/components/shared/admin-components'
import { Button } from '@/components/ui/button'
import { usePreferences } from '@/providers/preferences-context'
import { Fields } from '../management/shared'
import { economy, price } from './data'
import type { EconomyKind, EconomyRow } from './data'
import { economyMessages } from './messages'

const enumKeys = new Set(['status', 'previous_status', 'review_state', 'generation_state', 'export_state', 'type', 'processing_status', 'issuer_role'])
export function EconomyFields({ data, keys }: { data: Record<string, unknown>; keys: string[] }) {
  const { language } = usePreferences(), m = economyMessages(language)
  return <Fields literalStrings values={keys.filter((key) => Object.hasOwn(data, key)).map((key) => [m[key] ?? key,
    enumKeys.has(key) && typeof data[key] === 'string' ? m[data[key] as string] ?? m.unknown : data[key]])} />
}
export function EconomyTable({ kind, items }: { kind: EconomyKind; items: EconomyRow[] }) {
  const { language } = usePreferences(), m = economyMessages(language)
  return <DataTable caption={m[kind]} className="content-table [&_th]:whitespace-normal [&_td]:whitespace-normal [&_td]:break-words" columns={[
    { id: 'id', label: m.id }, { id: 'summary', label: kind === 'purchases' ? m.price_at_purchase : kind === 'versions' ? m.price : m.overview }, { id: 'status', label: m.status }, { id: 'open', label: m.details },
  ]} rows={items.map((row) => ({ id: row.id, cells: {
    id: <bdi>#{row.id}</bdi>,
    summary: <div className="grid gap-1 text-xs">{kind === 'purchases' || kind === 'versions' ? <><bdi>{price(row[kind === 'purchases' ? 'price_at_purchase' : 'price'], row.currency, m.unavailable)}</bdi><span>{kind === 'purchases' ? m.product_version_id : m.product_id}: <bdi>#{String(row[kind === 'purchases' ? 'product_version_id' : 'product_id'])}</bdi></span>{kind === 'versions' && <span>{m.version_number}: {String(row.version_number)}</span>}</>
      : <>{typeof row[kind === 'applications' ? 'expertise' : kind === 'creators' ? 'public_author_name' : 'title'] === 'string' && <span>{String(row[kind === 'applications' ? 'expertise' : kind === 'creators' ? 'public_author_name' : 'title'])}</span>}<span>{kind === 'applications' ? m.applicant : kind === 'creators' ? m.user_id : m.creator_id}: <bdi>#{String(['applications', 'creators'].includes(kind) ? row.user_id ?? '—' : row.creator_id ?? '—')}</bdi></span></>}
    </div>,
    status: <div className="grid justify-items-start gap-1 text-xs"><StatusBadge tone={['suspended', 'revoked', 'failed'].includes(row.status) ? 'warning' : 'neutral'}>{m[row.status] ?? m.unknown}</StatusBadge>
      {kind === 'applications' && <><span>{m.review_state}: {m[String(row.review_state)] ?? m.unavailable}</span><span>{m.assigned_to_admin_id}: {row.assigned_to_admin_id == null ? m.unassigned : '#' + String(row.assigned_to_admin_id)}</span></>}
      {kind === 'creators' && <span>{m.commercially_eligible}: {row.commercially_eligible === true ? m.yes : m.no}</span>}
      {kind === 'books' && <span>{m.export_state}: {m[String(row.export_state)] ?? m.unavailable}</span>}
      {kind === 'products' && <span>{m.availability_candidate}: {row.availability_candidate === true ? m.yes : m.no}</span>}
      {kind === 'purchases' && <StatusBadge tone={row.is_demo === true ? 'warning' : 'neutral'}>{row.is_demo === true ? m.demo : m.nonDemo}</StatusBadge>}
    </div>,
    open: <Button variant="outline" size="sm" nativeButton={false} render={<Link to={economy[kind].route + '/' + row.id} />} aria-label={m.details + ' #' + row.id}><FileText size={14} /><span className="sr-only sm:not-sr-only">{m.details}</span></Button>,
  } }))} empty={<EmptyState title={m.empty} description="" icon={<FileText />} />} />
}
export function PurchaseValues({ data }: { data: unknown }) {
  const { language } = usePreferences(), m = economyMessages(language)
  const rows = Array.isArray(data) ? data as Record<string, unknown>[] : []
  return <div className="grid gap-2">{rows.map((row, index) => row && row.is_revenue === false && typeof row.is_demo === 'boolean' && typeof row.purchase_count === 'number'
    ? <p key={index} className="rounded-lg border p-3 text-sm"><bdi>{price(row.recorded_purchase_value, row.currency, m.unavailable)}</bdi> · {row.is_demo ? m.demo : m.nonDemo} · {m.purchase_count}: {row.purchase_count}</p> : null)}</div>
}
export function NumericMetrics({ data, keys }: { data: Record<string, unknown>; keys: string[] }) {
  const { language } = usePreferences(), m = economyMessages(language)
  return <dl className="grid gap-3 sm:grid-cols-2">{keys.filter((key) => Object.hasOwn(data, key)).map((key) => {
    const value = data[key]
    return <div key={key}><dt className="text-xs text-muted-foreground">{m[key]}</dt><dd className="text-sm">{typeof value === 'number' ? value.toLocaleString(language) : value === null ? m.unavailable
      : value && typeof value === 'object' ? Object.entries(value).filter(([name, count]) => Object.hasOwn(m, name) && typeof count === 'number').map(([name, count]) => `${m[name]}: ${count}`).join(' · ') : m.unavailable}</dd></div>
  })}</dl>
}
