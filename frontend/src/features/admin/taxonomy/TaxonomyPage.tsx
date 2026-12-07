import { useState } from 'react'
import { CheckCircle2, CircleOff, Eye, Folder, Layers, Pencil, Plus, Tags } from 'lucide-react'
import { useAdminAuth } from '../auth/context'
import type { AdminPage } from '../api/adminApi'
import { useManagementQuery } from '../management/data'
import type { Params } from '../management/data'
import { Result } from '../management/shared'
import { DataTable, EmptyState, PageHeader, StatCard, StatusBadge } from '@/components/shared/admin-components'
import { DataTablePagination } from '@/components/shared/data-table-controls'
import { Button } from '@/components/ui/button'
import { Card } from '@/components/ui/card'
import { usePreferences } from '@/providers/preferences-context'
import { TaxonomyFilters } from './TaxonomyFilters'
import { TaxonomyDialog } from './TaxonomyDialog'
import { CategoryIcon } from './CategoryIcon'
import { taxonomyMessages } from './messages'
import type { Operation, TaxonomyItem, TaxonomyKind } from './data'

export default function TaxonomyPage({ kind }: { kind: TaxonomyKind }) {
  const { language } = usePreferences()
  const { permissions } = useAdminAuth()
  const m = taxonomyMessages(language)
  const category = kind === 'categories'
  const Icon = category ? Folder : Tags
  const canManage = permissions.has(kind + '.manage')
  const [filters, setFilters] = useState<Params>({})
  const [page, setPage] = useState(1)
  const [operation, setOperation] = useState<Operation | null>(null)
  const [message, setMessage] = useState('')
  const list = useManagementQuery<AdminPage<TaxonomyItem>>('/' + kind, { ...filters, page })
  const statistics = useManagementQuery<Record<string, unknown>>('/' + kind + '/statistics')
  const mutate = (next: Operation) => { setMessage(''); setOperation(next) }
  return <>
    <PageHeader title={m[kind]} description={m.intro} action={canManage && <Button onClick={() => mutate({ action: 'create' })}><Plus size={16} />{category ? m.createCategory : m.createTag}</Button>} />
    {message && <p role="status" className="mb-4 text-sm">{message}</p>}
    <Result query={statistics} loadingLabel={m.loading}>{(data) => <div className="metrics-grid">
      {[[`total_${kind}`, m.total], [`active_${kind}`, m.active], [`inactive_${kind}`, m.inactive], [category ? 'categories_with_trackers' : 'used_tags', m.used]].map(([key, label]) =>
        <StatCard key={key} label={label} value={typeof data[key] === 'number' ? data[key].toLocaleString(language) : m.unavailable} detail="" icon={<Icon size={17} />} />)}
    </div>}</Result>
    <Card className="gap-3 p-4"><TaxonomyFilters kind={kind} params={filters} apply={(params) => {
      if (JSON.stringify(params) !== JSON.stringify(filters)) { setFilters(params); setPage(1) }
    }} />
      <Result query={list} loadingLabel={m.loading}>{(data) => <>
        <DataTable caption={m[kind]} className="taxonomy-table [&_th]:whitespace-normal [&_td]:whitespace-normal [&_td]:break-words" columns={[
          { id: 'name', label: m.name }, { id: 'status', label: m.status }, { id: 'usage', label: m.usage }, { id: 'actions', label: m.actions },
        ]} rows={data.items.map((item) => ({ id: item.id, cells: {
          name: <div className="flex items-start gap-2">{category && <span className="mt-1 hidden shrink-0 text-muted-foreground sm:inline-flex" title={item.icon ?? m.noIcon}><CategoryIcon value={item.icon} /></span>}
            <div className="min-w-0"><strong dir="auto">{category ? item.name_en : item.name}</strong>{category && <p dir="rtl" className="text-sm text-muted-foreground">{item.name_ar}</p>}
              <p className="break-all text-xs text-muted-foreground"><bdi>{item.slug}</bdi></p></div>
          </div>,
          status: <StatusBadge tone={item.is_active ? 'success' : 'neutral'}>{item.is_active ? m.active : m.inactive}</StatusBadge>,
          usage: <div className="grid gap-1 text-xs"><p title={m.trackers} aria-label={m.trackers + ': ' + item.trackers_count} className="flex items-center gap-1"><Layers size={12} aria-hidden="true" />{item.trackers_count.toLocaleString(language)}</p>
            {category && <p className="text-muted-foreground" title={m.interests}>{(item.interested_users_count ?? 0).toLocaleString(language)}<span className="hidden lg:inline"> {m.interests}</span></p>}
          </div>,
          actions: <div className="flex flex-wrap gap-1.5">
            <Button variant="outline" size="icon-sm" title={m.details} aria-label={m.details} onClick={() => mutate({ action: 'view', id: item.id })}><Eye size={15} /></Button>
            {canManage && <><Button variant="outline" size="icon-sm" title={m.edit} aria-label={m.edit} onClick={() => mutate({ action: 'edit', id: item.id })}><Pencil size={15} /></Button>
              <Button variant="outline" size="icon-sm" title={item.is_active ? m.deactivate : m.activate} aria-label={item.is_active ? m.deactivate : m.activate} onClick={() => mutate({ action: item.is_active ? 'deactivate' : 'activate', id: item.id })}>
                {item.is_active ? <CircleOff size={15} /> : <CheckCircle2 size={15} />}
              </Button></>}
          </div>,
        } }))} empty={<EmptyState title={m.empty} description="" icon={<Icon />} />} />
        <DataTablePagination page={data.pagination.current_page} lastPage={data.pagination.last_page} total={data.pagination.total} perPage={data.pagination.per_page}
          sizes={[10, 20, 50, 100]} language={language} labels={m} onPage={setPage} onSize={(per_page) => { setPage(1); setFilters({ ...filters, per_page }) }} />
      </>}</Result>
    </Card>
    {operation && <TaxonomyDialog key={operation.action + ':' + operation.id} kind={kind} operation={operation} close={() => setOperation(null)} change={mutate} saved={() => { setOperation(null); setMessage(m.done) }} />}
  </>
}
