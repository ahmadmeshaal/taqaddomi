import { useEffect, useLayoutEffect, useRef, useState, type FormEvent } from 'react'
import axios from 'axios'
import { checkedPage } from './pagination'
import { Link, useNavigate, useParams } from 'react-router'
import { usePreferences } from '@/providers/preferences-context'
import { profileApi, profileMutation } from '../profile/profile-api'
import { EntryDialog, JourneyHistory } from './JourneyEntryPanels'
import { canAddEntry, type Category, type Journey, type ListedJourney, type Tag } from './journey'
import './journeys.css'

type Page = { data: ListedJourney[]; meta: { current_page: number; last_page: number }; counts?: Record<string, number> }
const statusLabels: Record<string, [string, string]> = {
  all: ['All', 'الكل'], active: ['Active', 'نشطة'], completed: ['Completed', 'مكتملة'],
  archived: ['Archived', 'مؤرشفة'], private: ['Private', 'خاص'], public: ['Public', 'عام'],
  members_only: ['Members only', 'للأعضاء فقط'],
}
const actionLabels: Record<string, [string, string]> = {
  complete: ['Complete', 'إكمال'], reopen: ['Reopen', 'إعادة فتح'],
  archive: ['Archive', 'أرشفة'], restore: ['Restore', 'استعادة'],
}
const icon = (value: string) => <span className="icon" aria-hidden="true">{value}</span>

const categoryIcons = new Map([
  ['Programming', 'code'], ['Fitness', 'directions_run'], ['Languages', 'translate'],
  ['Reading', 'menu_book'], ['Learning', 'menu_book'], ['Habits', 'spa'],
  ['Wellness', 'spa'], ['Creative', 'palette'], ['Personal Growth', 'track_changes'],
])
const symbols = new Set([...categoryIcons.values(), 'flag', 'book', 'school', 'fitness_center', 'brush', 'sports_soccer'])

function categoryIcon(category: Category | null) {
  if (category?.icon && symbols.has(category.icon)) return icon(category.icon)
  return icon(categoryIcons.get(category?.name_en ?? '') ?? 'flag')
}

function Card({ journey, ar, visitor, refresh }: {
  journey: ListedJourney; ar: boolean; visitor?: boolean; refresh: () => void
}) {
  const [composing, setComposing] = useState(false)
  const status = journey.archived ? 'archived' : journey.status
  const details = (visitor ? '/trackers/' : '/app/my-trackers/') + journey.id
  const writable = !visitor && canAddEntry(journey)
  const count = journey.entry_count
  return <>
    <article className="tracker-card" aria-labelledby={'journey-' + journey.id}>
      <div className="tracker-card-cover">{categoryIcon(journey.category)}</div>
      <div className="tracker-card-content">
        {journey.category && <span className="tracker-card-category">{ar ? journey.category.name_ar : journey.category.name_en}</span>}
        <h2 id={'journey-' + journey.id}><Link to={details}>{journey.title}</Link></h2>
        {journey.description && <p>{journey.description}</p>}
        <div className="journey-card-meta">
          <span className="tracker-status-button">
            {icon(journey.archived ? 'inventory_2' : journey.status === 'completed' ? 'check_circle' : 'radio_button_checked')}
            {ar ? 'رحلة' : 'Journey'} · {statusLabels[status][Number(ar)]}
          </span>
          <span>{statusLabels[journey.visibility]?.[Number(ar)]}</span>
        </div>
        {writable && <div className="tracker-card-actions">
          <button type="button" className="btn-tactile-green tracker-card-add-entry" onClick={() => setComposing(true)}>
            {icon('add')}{ar ? 'إضافة تقدم' : 'Add Entry'}
          </button>
        </div>}
      </div>
      <div className="tracker-card-footer">
        <div aria-live="polite">
          {journey.day !== null && <span>{ar ? 'اليوم' : 'Day'} {journey.day} · </span>}
          {count == null ? (ar ? 'التقدم غير متاح' : 'Activity unavailable')
            : count === 0 ? (ar ? 'لا توجد سجلات بعد' : 'No entries yet')
            : ar ? 'عدد السجلات: ' + count : count + (count === 1 ? ' entry' : ' entries')}
          {journey.last_activity_date && <div className="journey-last-activity">
            {ar ? 'آخر نشاط' : 'Last activity'} <bdi>{journey.last_activity_date}</bdi>
          </div>}
        </div>
        <Link className="tracker-view-details" to={details}>
          {ar ? 'عرض التفاصيل' : 'View Details'}{icon('arrow_forward')}
        </Link>
      </div>
    </article>
    {composing && writable && <EntryDialog journey={journey} ar={ar} cancel={() => setComposing(false)}
      saved={() => { setComposing(false); refresh() }} />}
  </>
}

function Pager({ page, ar, change }: { page: Page; ar: boolean; change: (value: number) => void }) {
  const { current_page: current, last_page: last } = page.meta
  return last > 1 && <nav className="journey-pager" aria-label={ar ? 'صفحات المتتبعات' : 'Tracker pages'}>
    <button className="btn-tactile-white" disabled={current <= 1} onClick={() => change(current - 1)}>{ar ? 'السابق' : 'Previous'}</button>
    <span dir="ltr">{current} / {last}</span>
    <button className="btn-tactile-white" disabled={current >= last} onClick={() => change(current + 1)}>{ar ? 'التالي' : 'Next'}</button>
  </nav>
}

export function ProfileJourneys({ username, ar }: { username?: string; ar: boolean }) {
  const [page, setPage] = useState(1)
  const [result, setResult] = useState<Page | null>(null)
  const [revision, setRevision] = useState(0)
  const [error, setError] = useState(false)
  useEffect(() => {
    const controller = new AbortController()
    profileApi.get<Page>(username ? '/profiles/' + encodeURIComponent(username) + '/trackers' : '/trackers', {
      signal: controller.signal, params: { page },
    }).then(response => setResult(checkedPage(response.data, page))).catch(() => { if (!controller.signal.aborted) setError(true) })
    return () => controller.abort()
  }, [username, page, revision])
  if (error) return <p role="alert">{ar ? 'تعذر عرض المتتبعات.' : 'Trackers are unavailable.'} <button type="button" className="btn-tactile-white" onClick={() => { setError(false); setRevision(value => value + 1) }}>{ar ? 'إعادة المحاولة' : 'Try again'}</button></p>
  if (!result) return <p role="status">{ar ? 'جارٍ التحميل…' : 'Loading trackers…'}</p>
  return <div className="journey-ui">
    {result.data.length ? <div className="tracker-grid">{result.data.map(journey => <Card key={journey.id} refresh={() => setRevision(value => value + 1)} journey={journey} ar={ar} visitor={!!username} />)}</div>
      : <p className="people-empty">{ar ? 'لا توجد رحلات لعرضها.' : 'No journeys to show.'}</p>}
    <Pager page={result} ar={ar} change={setPage} />
  </div>
}

export function MyJourneys() {
  const ar = usePreferences().language === 'ar'
  const navigate = useNavigate()
  const [status, setStatus] = useState('all')
  const [search, setSearch] = useState('')
  const [sort, setSort] = useState('recent')
  const [visibility, setVisibility] = useState('')
  const [categoryId, setCategoryId] = useState('')
  const [tagId, setTagId] = useState('')
  const [categories, setCategories] = useState<Category[]>([])
  const [tags, setTags] = useState<Tag[]>([])
  const [filterError, setFilterError] = useState(false)
  const [page, setPage] = useState(1)
  const [result, setResult] = useState<Page | null>(null)
  const [revision, setRevision] = useState(0)
  const [error, setError] = useState(false)
  const [editing, setEditing] = useState(false)
  useEffect(() => {
    const controller = new AbortController()
    Promise.all([
      profileApi.get<{ data: Category[] }>('/categories', { signal: controller.signal }),
      profileApi.get<{ data: Tag[] }>('/tracker-tags', { signal: controller.signal }),
    ]).then(([categoryResult, tagResult]) => {
      setCategories(categoryResult.data.data)
      setTags(tagResult.data.data)
    }).catch(() => { if (!controller.signal.aborted) setFilterError(true) })
    return () => controller.abort()
  }, [])
  useEffect(() => {
    const controller = new AbortController()
    const timer = window.setTimeout(() => {
      profileApi.get<Page>('/trackers', { signal: controller.signal, params: {
        status, q: search || undefined, sort, visibility: visibility || undefined,
        category_id: categoryId || undefined, tag_id: tagId || undefined, page,
      } })
        .then(response => setResult(checkedPage(response.data, page))).catch(() => { if (!controller.signal.aborted) setError(true) })
    }, 180)
    return () => { window.clearTimeout(timer); controller.abort() }
  }, [status, search, sort, visibility, categoryId, tagId, page, revision])
  const change = (setter: (value: string) => void, value: string) => {
    setError(false); setResult(null); setPage(1); setter(value)
  }
  return <div className="journey-ui trackers-content">
    <div className="trackers-heading">
      <div><h1>{ar ? 'متتبعاتي' : 'My Trackers'}</h1><p>{ar ? 'تابع رحلاتك ونظّم أهدافك.' : 'Keep track of your journeys and goals.'}</p></div>
      <button className="btn-tactile-green create-tracker-button" onClick={() => setEditing(true)}>{icon('add')}{ar ? 'إنشاء متتبع جديد' : 'Create New Tracker'}</button>
    </div>
    <section className="tracker-filters" aria-label={ar ? 'تصفية المتتبعات' : 'Filter trackers'}>
      <div className="filter-tabs">
        {['all', 'active', 'completed', 'archived'].map(value => <button key={value} className={'filter-tab' + (status === value ? ' is-active' : '')} aria-pressed={status === value}
          onClick={() => { if (status !== value) change(setStatus, value) }}>{statusLabels[value][Number(ar)]}{result?.counts && <span>{result.counts[value]}</span>}</button>)}
      </div>
      <details className="journey-filter-options">
        <summary>{ar ? 'البحث والتصفية والترتيب' : 'Search, filter and sort'}</summary>
        <div className="journey-filters">
        <label>{ar ? 'بحث' : 'Search'}<input type="search" value={search} onChange={event => change(setSearch, event.target.value)} /></label>
        <label>{ar ? 'الظهور' : 'Visibility'}<select value={visibility} onChange={event => change(setVisibility, event.target.value)}>
          <option value="">{ar ? 'الكل' : 'All'}</option>
          {['private', 'public', 'members_only'].map(value => <option key={value} value={value}>{statusLabels[value][Number(ar)]}</option>)}
        </select></label>
        <label>{ar ? 'الترتيب' : 'Sort'}<select value={sort} onChange={event => change(setSort, event.target.value)}>
          <option value="recent">{ar ? 'الأحدث' : 'Newest'}</option><option value="oldest">{ar ? 'الأقدم' : 'Oldest'}</option><option value="title">{ar ? 'العنوان' : 'Title'}</option>
        </select></label>
        <label>{ar ? 'الفئة' : 'Category filter'}<select value={categoryId} onChange={event => change(setCategoryId, event.target.value)} disabled={filterError}>
          <option value="">{ar ? 'الكل' : 'All'}</option>
          {categories.map(category => <option key={category.id} value={category.id}>{ar ? category.name_ar : category.name_en}</option>)}
        </select></label>
        <label>{ar ? 'الوسم' : 'Tag filter'}<select value={tagId} onChange={event => change(setTagId, event.target.value)} disabled={filterError}>
          <option value="">{ar ? 'الكل' : 'All'}</option>
          {tags.map(tag => <option key={tag.id} value={tag.id}>{tag.name}</option>)}
        </select></label>
        </div>
      </details>
      {filterError && <p role="status">{ar ? 'الفئات والوسوم غير متاحة.' : 'Category and tag filters are unavailable.'}</p>}
    </section>
    {result?.counts && <section className="tracker-stats" aria-label={ar ? 'ملخص الرحلات' : 'Journey summary'}>
      {['all', 'active', 'completed', 'archived'].map((value, i) => <article className="stat-card" key={value}>
        <div className="stat-label">{value === 'all' ? (ar ? 'إجمالي الرحلات' : 'Total Journeys') : statusLabels[value][Number(ar)]}<span className="stat-icon green icon" aria-hidden="true">{['track_changes', 'trending_up', 'check_circle', 'archive'][i]}</span></div><div className="stat-value">{result.counts?.[value]}</div>
      </article>)}
    </section>}
    {error ? <p role="alert">{ar ? 'تعذر تحميل الرحلات.' : 'Could not load journeys.'} <button type="button" className="btn-tactile-white" onClick={() => { setError(false); setRevision(value => value + 1) }}>{ar ? 'إعادة المحاولة' : 'Try again'}</button></p>
      : !result ? <p role="status">{ar ? 'جارٍ التحميل…' : 'Loading trackers…'}</p>
      : result.data.length ? <div className="tracker-grid">{result.data.map(journey => <Card key={journey.id} refresh={() => setRevision(value => value + 1)} journey={journey} ar={ar} />)}</div>
      : <section className="empty-state"><div className="empty-icon">{icon('track_changes')}</div><h2>{ar ? 'لا توجد رحلات' : 'No journeys found'}</h2></section>}
    {result && <Pager page={result} ar={ar} change={setPage} />}
    {editing && <Editor ar={ar} close={() => setEditing(false)} saved={journey => navigate('/app/my-trackers/' + journey.id)} />}
  </div>
}

export function PublicJourney() {
  const { id } = useParams()
  return <div className="user-app-root public-profile-root"><JourneyDetails key={id} id={id ?? ''} visitor /></div>
}

export function JourneyDetails({ id, visitor }: { id: string; visitor?: boolean }) {
  const ar = usePreferences().language === 'ar'
  const [journey, setJourney] = useState<Journey | null>(null)
  const [problem, setProblem] = useState('')
  const [editing, setEditing] = useState(false)
  const [acting, setActing] = useState(false)
  useLayoutEffect(() => {
    if (window.location.hash !== '#entry-history') window.scrollTo(0, 0)
  }, [id])
  useEffect(() => {
    const controller = new AbortController()
    profileApi.get<{ data: Journey }>('/trackers/' + encodeURIComponent(id), { signal: controller.signal })
      .then(response => setJourney(response.data.data)).catch(error => {
        if (!controller.signal.aborted) setProblem(axios.isAxiosError(error) && [403, 404].includes(error.response?.status ?? 0)
          ? (ar ? 'الرحلة غير متاحة أو ليس لديك إذن لعرضها.' : 'Journey unavailable or you do not have permission to view it.')
          : (ar ? 'تعذر تحميل الرحلة.' : 'Could not load the journey.'))
      })
    return () => controller.abort()
  }, [id, ar])
  if (!journey) return problem ? <p role="alert">{problem}</p> : <p role="status">{ar ? 'جارٍ التحميل…' : 'Loading journey…'}</p>
  const status = journey.archived ? 'archived' : journey.status
  const actions = journey.archived ? ['restore'] : [journey.status === 'completed' ? 'reopen' : 'complete', 'archive']
  async function transition(action: string) {
    if (acting || !window.confirm(action === 'archive'
      ? (ar ? 'ستصبح الرحلة ومشاركاتها خاصة. هل تريد الأرشفة؟' : 'Archiving makes this journey and its entries private. Continue?')
      : (ar ? 'هل تريد تأكيد هذا الإجراء؟' : 'Confirm this lifecycle change?'))) return
    setActing(true); setProblem('')
    try {
      const response = await profileMutation('/trackers/' + id + '/' + action)
      setJourney(response.data.data)
    } catch { setProblem(ar ? 'تعذر تنفيذ الإجراء.' : 'The lifecycle change could not be saved.') }
    finally { setActing(false) }
  }
  return <div className="journey-ui details-content">
    {!visitor && <Link className="back-link" to="/app/my-trackers">{ar ? 'العودة إلى متتبعاتي' : 'Back to My Trackers'}</Link>}
    <section className="details-hero">
      <div className="details-hero-cover">{categoryIcon(journey.category)}</div>
      <div className="details-hero-content">
        <div className="details-badges">
          {journey.category && <span className="details-category">{ar ? journey.category.name_ar : journey.category.name_en}</span>}
          <span className="details-status">{statusLabels[status][Number(ar)]}</span>
        </div>
        <h1>{journey.title}</h1>{journey.description && <p>{journey.description}</p>}
        {journey.owner && !visitor && <button className="btn-tactile-white details-edit-button" onClick={() => setEditing(true)}>{icon('edit')}{ar ? 'تعديل المتتبع' : 'Edit Tracker'}</button>}
      </div>
    </section>
    <section className="details-stats" aria-label={ar ? 'ملخص الرحلة' : 'Journey summary'}>
      <article className="detail-stat">{icon('track_changes')}<div><strong>{ar ? 'رحلة' : 'Journey'}</strong><small>{ar ? 'نوع المتتبع' : 'Tracker type'}</small></div></article>
      {journey.day !== null && <article className="detail-stat">{icon('event')}<div><strong>{journey.day}</strong><small>{ar ? 'يوم الرحلة' : 'Journey day'}</small></div></article>}
      <article className="detail-stat">{icon('lock')}<div><strong>{statusLabels[journey.visibility]?.[Number(ar)]}</strong><small>{ar ? 'الظهور' : 'Visibility'}</small></div></article>
    </section>
    <section className="details-panel tracker-information">
      <div className="panel-heading"><h2>{ar ? 'معلومات المتتبع' : 'Tracker information'}</h2>{icon('info')}</div>
      <dl className="information-grid">
        <div><dt>{ar ? 'الظهور' : 'Visibility'}</dt><dd>{statusLabels[journey.visibility]?.[Number(ar)]}</dd></div>
        <div><dt>{ar ? 'اليوم الأول' : 'Day 1'}</dt><dd><bdi>{journey.start_date}</bdi></dd></div>
        {journey.day !== null && <div><dt>{ar ? 'يوم الرحلة' : 'Journey day'}</dt><dd>{journey.day}</dd></div>}
        {journey.target_date && <div><dt>{ar ? 'التاريخ المستهدف' : 'Target date'}</dt><dd><bdi>{journey.target_date}</bdi></dd></div>}
        {journey.tags.length > 0 && <div><dt>{ar ? 'الوسوم' : 'Tags'}</dt><dd>{journey.tags.map(tag => tag.name).join(' · ')}</dd></div>}
      </dl>
      {journey.owner && !visitor && <div className="journey-pager">{actions.map(action => <button key={action} className="btn-tactile-white" disabled={acting} onClick={() => void transition(action)}>{actionLabels[action][Number(ar)]}</button>)}</div>}
      {problem && <p role="alert">{problem}</p>}
    </section>
    <JourneyHistory key={journey.id + ':' + journey.visibility + ':' + status} journey={journey} ar={ar} writable={journey.owner && !visitor && status === 'active'} />
    {editing && <Editor ar={ar} journey={journey} close={() => setEditing(false)} saved={updated => { setJourney(updated); setEditing(false) }} />}
  </div>
}

function Editor({ ar, journey, close, saved }: { ar: boolean; journey?: Journey; close: () => void; saved: (journey: Journey) => void }) {
  const dialog = useRef<HTMLDialogElement>(null)
  const [categories, setCategories] = useState<Category[]>([])
  const [tags, setTags] = useState<Tag[]>([])
  const [loading, setLoading] = useState(true)
  const [busy, setBusy] = useState(false)
  const [error, setError] = useState('')
  useEffect(() => {
    dialog.current?.showModal()
    const controller = new AbortController()
    Promise.all([
      profileApi.get<{ data: Category[] }>('/categories', { signal: controller.signal }),
      profileApi.get<{ data: Tag[] }>('/tracker-tags', { signal: controller.signal }),
    ]).then(([categoryResult, tagResult]) => {
      setCategories(categoryResult.data.data); setTags(tagResult.data.data); setLoading(false)
    }).catch(() => { if (!controller.signal.aborted) setError(ar ? 'تعذر تحميل الفئات والوسوم.' : 'Could not load categories and tags.') })
    return () => controller.abort()
  }, [ar])
  async function save(event: FormEvent<HTMLFormElement>) {
    event.preventDefault()
    if (busy || loading) return
    const form = new FormData(event.currentTarget)
    const visibility = String(form.get('visibility'))
    const category = form.get('category_id')
    const tagIds = form.getAll('tag_ids').map(Number)
    if (journey && journey.visibility !== 'private' && visibility === 'private' &&
      !window.confirm(ar ? 'ستصبح المدخلات المشتركة خاصة. هل تريد المتابعة؟' : 'Shared entries will become private. Continue?')) return
    const data = {
      title: form.get('title'), description: form.get('description'), target_date: form.get('target_date') || null,
      ...(!journey || Number(category) !== journey.category?.id && (category || journey.category) ? { category_id: category ? Number(category) : null } : {}),
      ...(!journey || tagIds.slice().sort().join() !== journey.tags.map(tag => tag.id).sort().join() ? { tag_ids: tagIds } : {}),
      ...(visibility !== journey?.visibility ? { visibility } : {}),
      ...(!journey && form.get('start_date') ? { start_date: form.get('start_date') } : {}),
    }
    setBusy(true); setError('')
    try {
      const response = await profileMutation(journey ? '/trackers/' + journey.id : '/trackers', data, journey ? 'PATCH' : 'POST')
      saved(response.data.data)
    } catch (failure) {
      const fields = axios.isAxiosError(failure) ? failure.response?.data?.errors : null
      setError(ar ? 'تعذر الحفظ. تحقق من الحقول وأهلية المشاركة.' : fields ? Object.values(fields).flat().join(' ') : 'Could not save the journey.')
    } finally { setBusy(false) }
  }
  return <dialog ref={dialog} className="tracker-dialog" aria-labelledby="journey-editor-title" onCancel={event => { event.preventDefault(); if (!busy) close() }}>
    <form className="tracker-form" onSubmit={event => void save(event)}>
      <section className="tracker-form-card">
        <header className="tracker-form-heading">
          <div className="tracker-form-title-row">{icon('rocket_launch')}<h2 id="journey-editor-title">{journey ? (ar ? 'تعديل المتتبع' : 'Edit Tracker') : (ar ? 'إنشاء متتبع' : 'Create Tracker')}</h2></div>
          <button className="dialog-close" type="button" disabled={busy} onClick={close} aria-label={ar ? 'إغلاق' : 'Close'}>×</button>
        </header>
        {!journey && <p>{ar ? 'رحلة · متتبعات العادات غير متاحة بعد' : 'Journey · Habit trackers are not available yet'}</p>}
        <div className="journey-fields">
          <label>{ar ? 'العنوان' : 'Tracker title'}<input name="title" required maxLength={150} defaultValue={journey?.title} /></label>
          <label>{ar ? 'الهدف' : 'Intention'}<textarea name="description" rows={3} maxLength={5000} defaultValue={journey?.description ?? ''} /></label>
          <label>{ar ? 'الفئة' : 'Category'}<select key={'category-' + loading} name="category_id" defaultValue={journey?.category?.id ?? ''}>
            <option value="">{ar ? 'بلا فئة' : 'No category'}</option>
            {journey?.category && !categories.some(category => category.id === journey.category?.id) && <option value={journey.category.id}>{ar ? journey.category.name_ar : journey.category.name_en}</option>}
            {categories.map(category => <option key={category.id} value={category.id}>{ar ? category.name_ar : category.name_en}</option>)}
          </select></label>
          <fieldset key={'tags-' + loading}><legend>{ar ? 'الوسوم' : 'Tags'}</legend>
            {[...tags, ...(journey?.tags.filter(tag => !tags.some(active => active.id === tag.id)) ?? [])].map(tag => <label className="journey-tag" key={tag.id}><input type="checkbox" name="tag_ids" value={tag.id} defaultChecked={journey?.tags.some(selected => selected.id === tag.id)} />{tag.name}</label>)}
          </fieldset>
          <label>{ar ? 'الظهور' : 'Visibility'}<select name="visibility" defaultValue={journey?.visibility ?? 'private'}>
            <option value="private">{statusLabels.private[Number(ar)]}</option><option value="public">{statusLabels.public[Number(ar)]}</option>
            {journey?.visibility === 'members_only' && <option value="members_only">{statusLabels.members_only[Number(ar)]}</option>}
          </select><small>{ar ? 'المشاركة العامة تتطلب حسابًا عامًا موثقًا للبالغين.' : 'Public sharing requires a verified adult with a public profile.'}</small></label>
          {!journey && <label>{ar ? 'اليوم الأول' : 'Day 1'}<input type="date" name="start_date" /><small>{ar ? 'الافتراضي اليوم وفق توقيت الحساب.' : 'Defaults to today in your account timezone.'}</small></label>}
          <label>{ar ? 'التاريخ المستهدف' : 'Target date'}<input type="date" name="target_date" defaultValue={journey?.target_date ?? ''} /></label>
        </div>
        {error ? <p role="alert">{error}</p> : loading && <p role="status">{ar ? 'جارٍ التحميل…' : 'Loading options…'}</p>}
        <div className="journey-pager"><button className="btn-tactile-white" type="button" onClick={close} disabled={busy}>{ar ? 'إلغاء' : 'Cancel'}</button>
          <button className="btn-tactile-green" disabled={busy || loading}>{ar ? 'حفظ' : 'Save'}</button></div>
      </section>
    </form>
  </dialog>
}
