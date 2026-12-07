import { useEffect, useState } from 'react'
import { Link } from 'react-router'
import { BookOpen } from 'lucide-react'
import { FormField, PageHeader, StatCard } from '@/components/shared/admin-components'
import { DataTablePagination } from '@/components/shared/data-table-controls'
import { Card } from '@/components/ui/card'
import { Button } from '@/components/ui/button'
import { Input } from '@/components/ui/input'
import { usePreferences } from '@/providers/preferences-context'
import { useInspection } from '../content/data'
import { Boundary } from '../content/components'
import type { AdminPage } from '../api/adminApi'
import type { Params } from '../management/data'
import { economy } from './data'
import type { EconomyKind, EconomyRow } from './data'
import { economyMessages } from './messages'
import { EconomyFilters } from './EconomyFilters'
import { EconomyTable, NumericMetrics, PurchaseValues } from './components'

export function VersionNavigator() {
  const { language } = usePreferences(), m = economyMessages(language), [id, setId] = useState('')
  return <><PageHeader title={m.versions} description={m.versionsHelp} /><Card className="gap-4 p-5"><FormField id="economy-version-id" label={m.version_id}>{(props) => <Input {...props} inputMode="numeric" maxLength={18} value={id} onChange={(event) => setId(event.target.value)} />}</FormField>
    <div className="flex flex-wrap gap-2">{/^[1-9][0-9]{0,17}$/.test(id) && <Button nativeButton={false} render={<Link to={economy.versions.route + '/' + id} />}>{m.openVersion}</Button>}<Button variant="outline" nativeButton={false} render={<Link to={economy.products.route} />}>{m.products}</Button></div></Card></>
}
export function EconomyList({ kind, productId, onParams }: { kind: EconomyKind; productId?: string; onParams?: (params: Params) => void }) {
  const { language } = usePreferences(), m = economyMessages(language)
  const [params, setParams] = useState<Params>(kind === 'versions' ? { sort_by: 'id' } : {}), [page, setPage] = useState(1)
  useEffect(() => { onParams?.(params) }, [params, onParams])
  const path = kind === 'versions' ? economy.products.api + '/' + productId + '/versions' : economy[kind].api
  const read = useInspection<AdminPage<EconomyRow>>(path, { ...params, page })
  return <Card className="gap-3 p-4"><EconomyFilters kind={kind} params={params} apply={(next) => { setParams(next); setPage(1) }} />
    <Boundary state={read}>{(data) => <><EconomyTable kind={kind} items={data.items} /><DataTablePagination page={data.pagination.current_page} lastPage={data.pagination.last_page} perPage={data.pagination.per_page} total={data.pagination.total} sizes={[10, 20, 50, 100]} language={language} labels={m} onPage={setPage} onSize={(per_page) => { setParams({ ...params, per_page }); setPage(1) }} /></>}</Boundary>
  </Card>
}
export default function EconomyPage({ kind }: { kind: EconomyKind }) {
  const { language } = usePreferences(), m = economyMessages(language)
  const [filters, setFilters] = useState<Params>({})
  const stats = useInspection<Record<string, unknown>>(economy[kind].api + '/statistics', Object.fromEntries(Object.entries(filters).filter(([key]) => !['sort_by', 'sort_direction', 'per_page'].includes(key))), kind !== 'versions')
  const cards = kind === 'applications' ? ['total', 'under_review', 'decisions_during_period', 'average_decision_seconds'] : kind === 'creators' ? ['total', 'commercially_eligible', 'approved_during_period'] : kind === 'books' ? ['total', 'directly_restricted', 'associated_with_products'] : kind === 'products' ? ['total', 'availability_candidates', 'creator_ineligible'] : ['total_retained', 'period_purchases', 'completed_available', 'demo_purchases']
  const metrics = kind === 'applications' ? ['by_status', 'received_during_period'] : kind === 'creators' ? ['by_status'] : kind === 'books' ? ['by_status', 'by_export_state'] : kind === 'products' ? ['by_status', 'by_type', 'versions_by_status'] : ['by_status']
  if (kind === 'versions') return <VersionNavigator />
  return <><PageHeader title={m[kind]} description={m.intro} /><Boundary state={stats}>{(data) => <><div className="metrics-grid">{cards.map((key) => <StatCard key={key} label={m[key]} value={typeof data[key] === 'number' ? data[key].toLocaleString(language) : m.unavailable} detail="" icon={<BookOpen size={16} />} />)}</div>
    <details className="mb-4 rounded-xl border p-3"><summary className="cursor-pointer text-sm">{m.summary}</summary><div className="mt-3 grid gap-3"><NumericMetrics data={data} keys={metrics} />{kind === 'purchases' && <><h2>{m.retained_values}</h2><PurchaseValues data={data.retained_values} /><h2>{m.completed_values}</h2><PurchaseValues data={data.completed_values} /><p className="text-xs text-muted-foreground">{m.demoHelp}</p></>}</div></details></>}</Boundary>
    <EconomyList kind={kind} onParams={setFilters} /><p className="mt-3 text-xs text-muted-foreground">{kind === 'purchases' ? m.demoHelp : m.periodHelp}</p>
  </>
}
