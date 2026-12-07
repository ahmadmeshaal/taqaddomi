import { useState } from 'react'
import { Link, useLocation, useNavigate } from 'react-router'
import { useQueryClient } from '@tanstack/react-query'
import { Button } from '@/components/ui/button'
import { Input } from '@/components/ui/input'
import { Card } from '@/components/ui/card'
import { FormField, PageHeader } from '@/components/shared/admin-components'
import { DataTablePagination } from '@/components/shared/data-table-controls'
import { usePreferences } from '@/providers/preferences-context'
import { useAdminAuth } from '../auth/context'
import api, { AdminApiError } from '../api/adminApi'
import type { AdminPage } from '../api/adminApi'
import { contentError, useInspection } from '../content/data'
import { Boundary } from '../content/components'
import { useWorkspace } from '../review/data'
import { MutationDialog } from '../management/MutationDialog'
import type { MutationSpec } from '../management/MutationDialog'
import { Fields } from '../management/shared'
import { economy, price } from './data'
import type { EconomyKind, EconomyRow } from './data'
import { economyMessages } from './messages'
import { EconomyFields, NumericMetrics } from './components'
import { EconomyList } from './EconomyPage'

function Related({ kind, id, tab, versionId }: { kind: EconomyKind; id: string; tab: string; versionId?: string }) {
  const { language } = usePreferences(), m = economyMessages(language), { admin, permissions } = useAdminAuth()
  const [page, setPage] = useState(1), [size, setSize] = useState(20), [inspect, setInspect] = useState(false)
  const chapter = tab === 'chapters', activity = tab === 'activity-summary'
  const allowed = admin?.role === 'super_admin' && permissions.has('books.moderate') && permissions.has('marketplace.products.review')
  const authored = chapter && inspect && Boolean(versionId) && allowed
  const read = useInspection<AdminPage<EconomyRow> & Record<string, unknown>>(economy[kind].api + '/' + id + '/' + tab,
    activity ? {} : { page, per_page: size, ...(authored ? { version_id: versionId } : {}) })
  return <div className="grid gap-4">
    {chapter && <><p className="text-sm text-muted-foreground">{m.chapterHelp}</p>{versionId && allowed && <Button variant="outline" className="w-fit" onClick={() => { setInspect(!inspect); setPage(1) }}>{inspect ? m.hide : m.inspectChapters}</Button>}</>}
    <Boundary state={read}>{(data) => activity ? <><NumericMetrics data={data} keys={['books', 'book_states', 'products', 'published_products', 'versions', 'approved_versions']} />
      <NumericMetrics data={(data.demo_commerce ?? {}) as Record<string, unknown>} keys={['retained_purchases', 'completed_available_purchases']} /><p className="text-xs text-muted-foreground">{m.demoHelp}</p></>
      : <><ol className="grid gap-3">{data.items.length === 0 && <li className="text-sm text-muted-foreground">{m.empty}</li>}{data.items.map((row) => <li key={row.id} className="grid gap-3 rounded-lg border p-4">
        <EconomyFields data={row} keys={chapter ? ['id', 'sort_order'] : ['id', 'event', 'actor_id', 'target_type', 'target_id', 'moderation_action_id', 'previous_status', 'status', 'occurred_at']} />
        {authored && <>{typeof row.title === 'string' && <h3 className="break-words font-semibold">{row.title}</h3>}{typeof row.content === 'string' && <p className="whitespace-pre-wrap break-words text-sm">{row.content}</p>}</>}
      </li>)}</ol><DataTablePagination page={data.pagination.current_page} lastPage={data.pagination.last_page} perPage={data.pagination.per_page} total={data.pagination.total} sizes={[10, 20, 50, 100]} language={language} labels={m} onPage={setPage} onSize={(value) => { setSize(value); setPage(1) }} /></>}
    </Boundary>
  </div>
}

export default function EconomyDetail({ kind, id }: { kind: EconomyKind; id: string }) {
  const { language } = usePreferences(), m = economyMessages(language), auth = useAdminAuth(), location = useLocation(), navigate = useNavigate(), cache = useQueryClient()
  const path = economy[kind].api + '/' + id, read = useWorkspace(path)
  const values = new URLSearchParams(location.search).getAll('version_id'), versionId = values[0]
  const contextAllowed = auth.permissions.has('books.moderate') && auth.permissions.has('marketplace.products.review') && auth.admin?.role === 'super_admin'
  const validContext = !location.search || (kind === 'books' && values.length === 1 && [...new URLSearchParams(location.search).keys()].every((key) => key === 'version_id') && /^[1-9][0-9]{0,17}$/.test(versionId) && contextAllowed)
  const [draft, setDraft] = useState(versionId ?? ''), [spec, setSpec] = useState<MutationSpec | null>(null), [notice, setNotice] = useState('')
  function begin(operation: string, item: EconomyRow, action?: EconomyRow) {
    const restoring = operation === 'restore' && ['books', 'products'].includes(kind)
    const title = kind === 'purchases' ? m.revokePurchase : kind === 'books' ? restoring ? m.restoreRestriction : m.restrictBook : kind === 'products' ? restoring ? m.restoreRestriction : m.suspendProduct
      : kind === 'versions' ? operation === 'approve' ? m.approveVersion : operation === 'reject' ? m.rejectVersion : m.review : m[operation]
    setNotice('')
    setSpec({ title, target: m[kind] + ' #' + id + (action ? ' · ' + m.actionId + ' #' + action.id : '') + (kind === 'purchases' ? ' · ' + m.revokeHelp : restoring ? ' · ' + m.reversalHelp : ''),
      path: path + '/' + operation, idempotent: true, proof: restoring || operation === 'revoke',
      fields: [{ key: 'reason', label: 'reason', min: 10, max: 1000 }], body: action ? { moderation_action_id: action.id } : {},
      authorize: async () => {
        const fresh = (await api.get<{ data: EconomyRow }>(path)).data.data
        if (String(fresh.id) !== id || fresh.status !== item.status) throw new AdminApiError('State changed', 'forbidden', 409)
        if (['applications', 'versions'].includes(kind) && operation !== 'review' && fresh.assigned_to_admin_id !== auth.admin?.id) throw new AdminApiError('Assignment changed', 'forbidden', 409)
        if (restoring && !(fresh.active_restrictions as EconomyRow[] | undefined)?.some((row) => row.id === action?.id)) throw new AdminApiError('Restriction changed', 'forbidden', 409)
      },
      formatError: (failure) => {
        if (failure instanceof AdminApiError && [401, 403, 404, 409, 419].includes(failure.status ?? 0)) read.refresh()
        return contentError(failure, language)
      } })
  }
  return <><PageHeader title={m[kind] + ' #' + id} description={m.privacy} action={<Button variant="outline" nativeButton={false} render={<Link to={kind === 'versions' ? '/admin/product-review' : economy[kind].route} />}>{m.back}</Button>} />
    <div className="mb-4 flex flex-wrap gap-3"><Button variant="outline" size="sm" onClick={read.refresh}>{m.refresh}</Button></div>
    {kind === 'books' && contextAllowed && <form className="mb-4 flex flex-wrap items-center gap-2" onSubmit={(event) => { event.preventDefault(); navigate(location.pathname + (draft ? '?version_id=' + encodeURIComponent(draft) : '')) }}>
      <FormField id="economy-review-version" label={m.contextVersion}>{(props) => <Input {...props} className="sm:max-w-64" inputMode="numeric" pattern="[1-9][0-9]{0,17}" maxLength={18} value={draft} onChange={(event) => setDraft(event.target.value)} />}</FormField><Button type="submit" variant="outline">{m.applyContext}</Button>{versionId && <Button type="button" variant="ghost" onClick={() => navigate(location.pathname)}>{m.clearFilters}</Button>}
    </form>}
    {notice && <p role="status" className="mb-4 rounded-lg border p-3 text-sm">{notice}</p>}
    {!validContext ? <p role="alert">{m.forbidden}</p> : <Boundary state={{ ...read, reload: read.refresh }}>{(item) => <Workspace key={read.revision + ':' + JSON.stringify([...auth.permissions].sort())} kind={kind} id={id} item={item} versionId={versionId} begin={begin} />}</Boundary>}
    {spec && <MutationDialog spec={spec} close={() => setSpec(null)} success={() => {
      read.refresh(); setNotice(m.success + ' ' + (kind === 'creators' ? m.creatorHelp : kind === 'purchases' ? m.revokeHelp : kind === 'versions' ? m.editionHelp : m.reversalHelp))
      void cache.invalidateQueries({ queryKey: ['management'] }); void cache.invalidateQueries({ queryKey: ['admin-dashboard'] }); void cache.invalidateQueries({ queryKey: ['content-metadata'] })
    }} />}
  </>
}

function Workspace({ kind, id, item, versionId, begin }: { kind: EconomyKind; id: string; item: EconomyRow; versionId?: string; begin: (operation: string, item: EconomyRow, action?: EconomyRow) => void }) {
  const { language } = usePreferences(), m = economyMessages(language), { admin, permissions } = useAdminAuth(), [tab, setTab] = useState('overview'), [show, setShow] = useState(false), [bookId, setBookId] = useState('')
  const [observedAt] = useState(Date.now)
  const superAdmin = admin?.role === 'super_admin', app = kind === 'applications', version = kind === 'versions'
  const owner = item.assigned_to_admin_id === admin?.id
  const reviewPermission = superAdmin && permissions.has(app ? 'creators.applications.review' : 'marketplace.products.review')
  const submitted = typeof item.submitted_at === 'string' && Number.isFinite(Date.parse(item.submitted_at)) && Date.parse(item.submitted_at) <= observedAt
  const pending = app ? item.status === 'pending' : item.status === 'pending_review' && submitted
  const inspection = (app || version) && pending && owner && reviewPermission
  const operations = app ? [ ...(pending && reviewPermission ? ['review'] : []), ...(inspection && permissions.has('creators.applications.resolve') ? (item.available_decisions ?? []).filter((value) => value === 'reject' || (value === 'approve' && item.account_eligible === true)) : []) ]
    : version ? [...(pending && reviewPermission ? ['review'] : []), ...(inspection ? ['approve', 'reject'] : [])]
      : kind === 'creators' && superAdmin && permissions.has('creators.manage') && permissions.has('creators.applications.review') ? [...(item.status === 'active' ? ['suspend'] : []), ...(item.status === 'suspended' && item.account_eligible === true ? ['restore'] : []), ...(['active', 'suspended'].includes(item.status) ? ['revoke'] : [])]
        : kind === 'books' && superAdmin && permissions.has('books.moderate') && item.directly_restricted === false ? ['restrict']
          : kind === 'products' && superAdmin && permissions.has('marketplace.products.manage') && ['draft', 'published', 'unpublished'].includes(item.status) ? ['suspend']
            : kind === 'purchases' && superAdmin && permissions.has('marketplace.purchases.revoke') && item.is_demo === true && item.status === 'completed' && item.revoked_at === null ? ['revoke'] : []
  const restorePermission = superAdmin && permissions.has('moderation.actions.reverse_permanent') && permissions.has(kind === 'books' ? 'books.moderate' : 'marketplace.products.manage')
  const restrictions = ['books', 'products'].includes(kind) && Array.isArray(item.active_restrictions) ? item.active_restrictions as EconomyRow[] : []
  const tabs = ['overview', ...(['applications', 'creators', 'books', 'products'].includes(kind) ? ['history'] : []), ...(kind === 'creators' ? ['activity'] : kind === 'books' ? ['chapters'] : kind === 'products' ? ['versions'] : [])]
  const keys = app ? ['id', 'user_id', 'expertise', 'status', 'review_state', 'assigned_to_admin_id', 'account_eligible', 'created_at', 'reviewed_at']
    : kind === 'creators' ? ['id', 'user_id', 'public_author_name', 'expertise', 'status', 'account_eligible', 'commercially_eligible', 'approved_at']
      : kind === 'books' ? ['id', 'creator_id', 'title', 'language', 'generation_state', 'export_state', 'revision', 'exported_revision', 'chapter_count', 'product_count', 'directly_restricted']
        : kind === 'products' ? ['id', 'creator_id', 'title', 'type', 'status', 'availability_candidate'] : version ? ['id', 'product_id', 'version_number', 'status', 'assigned_to_admin_id', 'submitted_at', 'reviewed_at'] : ['id', 'product_version_id', 'is_demo', 'status', 'purchased_at', 'revoked_at']
  const help = app ? m.applicationHelp : kind === 'creators' ? m.creatorHelp : kind === 'books' ? m.bookHelp : kind === 'products' ? m.candidateHelp : version ? m.editionHelp : m.demoHelp
  return <div className="grid gap-4"><div role="tablist" aria-label={m.details} className="flex flex-wrap gap-1" onKeyDown={(event) => {
    const direction = language === 'ar' ? -1 : 1, index = tabs.indexOf(tab), next = event.key === 'ArrowRight' ? (index + direction + tabs.length) % tabs.length : event.key === 'ArrowLeft' ? (index - direction + tabs.length) % tabs.length : event.key === 'Home' ? 0 : event.key === 'End' ? tabs.length - 1 : -1
    if (next >= 0) { event.preventDefault(); setTab(tabs[next]); setShow(false); document.getElementById('economy-tab-' + tabs[next])?.focus() }
  }}>{tabs.map((key) => <Button key={key} id={'economy-tab-' + key} role="tab" tabIndex={tab === key ? 0 : -1} aria-selected={tab === key} aria-controls="economy-panel" variant={tab === key ? 'secondary' : 'ghost'} onClick={() => { setTab(key); setShow(false) }}>{m[key]}</Button>)}</div>
    <Card id="economy-panel" role="tabpanel" aria-labelledby={'economy-tab-' + tab} className="gap-4 p-4 sm:p-5">
      {tab === 'versions' ? <EconomyList kind="versions" productId={id} /> : tab !== 'overview' ? <Related key={tab} kind={kind} id={id} tab={tab === 'activity' ? 'activity-summary' : tab} versionId={versionId} /> : <>
        <EconomyFields data={item} keys={keys} /><p className="text-sm text-muted-foreground">{help}</p>
        {(app || version) && <p className="text-xs text-muted-foreground">{m.reviewOwnerHelp}</p>}
        {kind === 'purchases' || version ? <Fields literalStrings values={[[version ? m.price : m.price_at_purchase, price(item[version ? 'price' : 'price_at_purchase'], item.currency, m.unavailable)]]} /> : null}
        {kind === 'purchases' && <p className="font-medium">{item.is_demo === true ? m.demo : m.nonDemo}</p>}
        {version && <><EconomyFields data={item.file && typeof item.file === 'object' ? item.file as Record<string, unknown> : {}} keys={['mime_type', 'size_bytes', 'processing_status']} /><p className="text-xs text-muted-foreground">{m.fileHelp}</p>
          {typeof item.product_id === 'number' && <Button className="w-fit" variant="outline" nativeButton={false} render={<Link to={economy.products.route + '/' + item.product_id} />}>{m.products} #{item.product_id}</Button>}
        </>}
        {inspection && ((app && typeof item.experience === 'string') || (version && (typeof item.title_snapshot === 'string' || typeof item.description_snapshot === 'string'))) && <><Button className="w-fit" variant="outline" onClick={() => setShow(!show)}>{show ? m.hide : app ? m.inspectExperience : m.inspect}</Button>{show && <section className="grid gap-3 rounded-lg border p-4">
          {(app ? ['experience'] : ['title_snapshot', 'description_snapshot']).map((key) => typeof item[key] === 'string' ? <div key={key}><h2 className="mb-2 font-semibold">{m[key]}</h2><p className="whitespace-pre-wrap break-words text-sm">{String(item[key])}</p></div> : null)}
          {app && <EconomyFields data={item} keys={['evidence_available']} />}
        </section>}</>}
        {version && inspection && permissions.has('books.view') && permissions.has('books.moderate') && <div className="grid gap-2 rounded-lg border p-3"><p className="text-xs text-muted-foreground">{m.chapterHelp}</p><FormField id="economy-linked-book" label={m.contextBook}>{(props) => <Input {...props} inputMode="numeric" maxLength={18} value={bookId} onChange={(event) => setBookId(event.target.value)} />}</FormField>{/^[1-9][0-9]{0,17}$/.test(bookId) && <Button className="w-fit" variant="outline" nativeButton={false} render={<Link to={economy.books.route + '/' + bookId + '?version_id=' + id} />}>{m.openBook}</Button>}</div>}
        {restrictions.length > 0 && <section className="grid gap-3"><h2 className="font-semibold">{m.active_restrictions}</h2>{restrictions.map((action) => <div key={action.id} className="grid gap-3 rounded-lg border p-3"><EconomyFields data={action} keys={['id', 'issuer_role', 'starts_at', 'ends_at']} />{restorePermission && ['admin', 'super_admin'].includes(String(action.issuer_role)) && <Button className="w-fit" variant="outline" onClick={() => { setShow(false); begin('restore', item, action) }}>{m.restoreRestriction} #{action.id}</Button>}</div>)}</section>}
        <div className="flex flex-wrap gap-2">{operations.map((operation) => <Button key={operation} variant={operation === 'approve' ? 'default' : 'outline'} onClick={() => { setShow(false); begin(operation, item) }}>{kind === 'books' ? m.restrictBook : kind === 'products' ? m.suspendProduct : kind === 'purchases' ? m.revokePurchase : version && operation === 'approve' ? m.approveVersion : version && operation === 'reject' ? m.rejectVersion : m[operation]}</Button>)}</div>
      </>}
    </Card>
  </div>
}
