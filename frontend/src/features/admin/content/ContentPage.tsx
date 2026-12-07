import { useState } from 'react'
import { CalendarDays, FileText } from 'lucide-react'
import { useManagementQuery } from '../management/data'
import type { Params } from '../management/data'
import { PageHeader, StatCard } from '@/components/shared/admin-components'
import { DataTablePagination } from '@/components/shared/data-table-controls'
import { DateRangeFilter } from '@/components/shared/date-range-filter'
import { Button } from '@/components/ui/button'
import { Card } from '@/components/ui/card'
import { Popover, PopoverContent, PopoverTrigger } from '@/components/ui/popover'
import { usePreferences } from '@/providers/preferences-context'
import { contentMessages } from './messages'
import { useContentList } from './data'
import type { Kind } from './data'
import { Boundary, ContentTable } from './components'
import { ContentFilters } from './ContentFilters'

export default function ContentPage({ kind }: { kind: Kind }) {
  const { language } = usePreferences(), m = contentMessages(language)
  const [filters, setFilters] = useState<Params>({}), [page, setPage] = useState(1), [period, setPeriod] = useState<Params>({}), [open, setOpen] = useState(false)
  const list = useContentList(kind, { ...filters, page }), stats = useManagementQuery<Record<string, unknown>>('/' + kind + '/statistics', period)
  return <><PageHeader title={m[kind]} description={m.intro} action={<Popover open={open} onOpenChange={setOpen}><PopoverTrigger render={<Button variant="outline" />}><CalendarDays size={15} />{m.period}</PopoverTrigger>
    <PopoverContent className="w-80"><DateRangeFilter from={String(period.created_from ?? '')} to={String(period.created_to ?? '')} labels={m} language={language} apply={(created_from, created_to) => {
      setPeriod(Object.fromEntries(Object.entries({ created_from, created_to }).filter(([, value]) => value))); setOpen(false)
    }} /></PopoverContent></Popover>} />
    <Boundary state={{ loading: stats.isPending, error: stats.error, data: stats.data, reload: () => { void stats.refetch() } }}>{(data) => <>
      <div className="metrics-grid">{[['total_retained', m.retained], ['created_during_period', m.newPeriod], ['directly_restricted', m.direct], ['with_open_reports', m.reports]].map(([key, label]) =>
        <StatCard key={key} label={label} value={typeof data[key] === 'number' ? data[key].toLocaleString(language) : m.unavailable} detail="" icon={<FileText size={16} />} />)}</div>
      <p className="mb-3 text-xs text-muted-foreground">{m.period}: <bdi>{String((data.period as Record<string, unknown> | undefined)?.created_from ?? '—')} – {String((data.period as Record<string, unknown> | undefined)?.created_to ?? '—')}</bdi></p>
    </>}</Boundary>
    <Card className="gap-3 p-4"><ContentFilters kind={kind} params={filters} apply={(params) => { if (JSON.stringify(params) !== JSON.stringify(filters)) { setFilters(params); setPage(1) } }} />
      <Boundary state={{ loading: list.isPending, error: list.error, data: list.data, reload: () => { void list.refetch() } }}>{(data) => <>
        <ContentTable kind={kind} items={data.items} />
        <DataTablePagination {...{ page: data.pagination.current_page, lastPage: data.pagination.last_page, total: data.pagination.total, perPage: data.pagination.per_page }} sizes={[10, 20, 50, 100]} language={language} labels={m}
          onPage={setPage} onSize={(per_page) => { setFilters({ ...filters, per_page }); setPage(1) }} />
      </>}</Boundary>
    </Card>
    <p className="mt-3 text-xs text-muted-foreground">{m.privateHelp} {m.references}</p>
  </>
}
