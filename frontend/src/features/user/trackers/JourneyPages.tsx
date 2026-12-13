import { useEffect, useRef, useState, type FormEvent } from 'react'
import axios from 'axios'
import { Link, useNavigate, useParams } from 'react-router'
import { usePreferences } from '@/providers/preferences-context'
import { profileApi, profileMutation } from '../profile/profile-api'
import { JourneyHistory, type EntryJourney } from './JourneyEntryPanels'
import { JourneyCalendar, type JourneyStatistics } from './JourneyCalendar'
import { entryCount, formatActivityDate } from './journey-format'
import { days, describeSchedule, scheduleFields, type Schedule } from './habit-schedules'
import { HabitActivity, HabitCardProgress, HabitCheckIn, type HabitProgress } from './HabitActivity'
import './journeys.css'

type Category = { id: number; name_en: string; name_ar: string }
type Tag = { id: number; name: string }
type Journey = EntryJourney & {
  id: number; title: string; description: string | null; visibility: string;
  status: string; archived: boolean; start_date: string; target_date: string | null;
  category: Category | null; tags: Tag[]; owner: boolean; entry_count?: number | null
  type: 'journey' | 'habit'; schedule?: Schedule | null; pending_schedule?: Schedule | null; timezone?: string; can_check_in?: boolean; habit_progress?: HabitProgress | null
}
type Page = { data: Journey[]; meta: { current_page: number; last_page: number }; counts?: Record<string, number> }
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

function Card({ journey, ar, visitor, refresh }: { journey: Journey; ar: boolean; visitor?: boolean; refresh?: () => void }) {
  const status = journey.archived ? 'archived' : journey.status
  return <article className="tracker-card">
    <div className="tracker-card-cover">{icon(journey.type === 'habit' ? 'spa' : journey.category?.name_en === 'Reading' ? 'menu_book' : 'track_changes')}</div>
    <div className="tracker-card-content">
      {journey.category && <span className="tracker-card-category">{ar ? journey.category.name_ar : journey.category.name_en}</span>}
      <h2><Link to={(visitor ? '/trackers/' : '/app/my-trackers/') + journey.id}>{journey.title}</Link></h2>
      {journey.description && <p>{journey.description}</p>}
      {!visitor && journey.habit_progress && <HabitCardProgress progress={journey.habit_progress} ar={ar} />}
      {journey.type === 'habit' && journey.owner && !visitor && journey.can_check_in &&
        <HabitCheckIn id={journey.id} ar={ar} onSaved={refresh} />}
    </div>
      <div className="tracker-card-footer">
        <span>{statusLabels[status][Number(ar)]}</span>
        <span>{statusLabels[journey.visibility]?.[Number(ar)]}</span>
        <span>{journey.type === 'habit' ? (ar ? 'عادة' : 'Habit') : (ar ? 'رحلة' : 'Journey')}</span>
        {journey.type === 'habit' && <span>{describeSchedule(journey.schedule, ar)}</span>}
        {journey.type !== 'habit' && journey.day !== null && <span>{ar ? 'اليوم' : 'Day'} {journey.day}</span>}
        {journey.entry_count != null && <span>{entryCount(journey.entry_count, ar)}</span>}
      </div>
  </article>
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
  const [error, setError] = useState(false)
  const [revision, setRevision] = useState(0)
  useEffect(() => {
    const controller = new AbortController()
    profileApi.get<Page>(username ? '/profiles/' + encodeURIComponent(username) + '/trackers' : '/trackers', {
      signal: controller.signal, params: { page, type: 'all' },
    }).then(response => setResult(response.data)).catch(() => { if (!controller.signal.aborted) setError(true) })
    return () => controller.abort()
  }, [username, page, revision])
  if (error) return <p role="alert">{ar ? 'تعذر عرض المتتبعات.' : 'Trackers are unavailable.'}</p>
  if (!result) return <p role="status">{ar ? 'جارٍ التحميل…' : 'Loading trackers…'}</p>
  return <div className="journey-ui">
    {result.data.length ? <div className="tracker-grid">{result.data.map(journey => <Card key={journey.id} journey={journey} ar={ar} visitor={!!username} refresh={() => setRevision(value => value + 1)} />)}</div>
      : <p className="people-empty">{ar ? 'لا توجد متتبعات لعرضها.' : 'No trackers to show.'}</p>}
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
  const [type, setType] = useState('all')
  const [categoryId, setCategoryId] = useState('')
  const [tagId, setTagId] = useState('')
  const [categories, setCategories] = useState<Category[]>([])
  const [tags, setTags] = useState<Tag[]>([])
  const [filterError, setFilterError] = useState(false)
  const [page, setPage] = useState(1)
  const [result, setResult] = useState<Page | null>(null)
  const [error, setError] = useState(false)
  const [revision, setRevision] = useState(0)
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
        status, type, q: search || undefined, sort, visibility: visibility || undefined,
        category_id: categoryId || undefined, tag_id: tagId || undefined, page,
      } })
        .then(response => setResult(response.data)).catch(() => { if (!controller.signal.aborted) setError(true) })
    }, 180)
    return () => { window.clearTimeout(timer); controller.abort() }
  }, [status, type, search, sort, visibility, categoryId, tagId, page, revision])
  const change = (setter: (value: string) => void, value: string) => {
    setError(false); setResult(null); setPage(1); setter(value)
  }
  return <div className="journey-ui trackers-content">
    <div className="trackers-heading">
      <div><h1>{ar ? 'متتبعاتي' : 'My Trackers'}</h1><p>{ar ? 'تابع رحلاتك وعاداتك.' : 'Keep track of your journeys and habits.'}</p></div>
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
        <label>{ar ? 'نوع المتتبع' : 'Tracker type'}<select value={type} onChange={event => change(setType, event.target.value)}>
          <option value="all">{ar ? 'جميع الأنواع' : 'All types'}</option>
          <option value="journey">{ar ? 'رحلة' : 'Journey'}</option>
          <option value="habit">{ar ? 'عادة' : 'Habit'}</option>
        </select></label>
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
        <div className="stat-label">{value === 'all' ? (ar ? 'إجمالي المتتبعات' : 'Total Trackers') : statusLabels[value][Number(ar)]}<span className="stat-icon green icon" aria-hidden="true">{['track_changes', 'trending_up', 'check_circle', 'archive'][i]}</span></div><div className="stat-value">{result.counts?.[value]}</div>
      </article>)}
    </section>}
    {error ? <p role="alert">{ar ? 'تعذر تحميل الرحلات.' : 'Could not load journeys.'}</p>
      : !result ? <p role="status">{ar ? 'جارٍ التحميل…' : 'Loading trackers…'}</p>
      : result.data.length ? <div className="tracker-grid">{result.data.map(journey => <Card key={journey.id} journey={journey} ar={ar} refresh={() => setRevision(value => value + 1)} />)}</div>
      : <section className="empty-state"><div className="empty-icon">{icon('track_changes')}</div><h2>{ar ? 'لا توجد متتبعات' : 'No trackers found'}</h2></section>}
    {result && <Pager page={result} ar={ar} change={setPage} />}
    {editing && <Editor ar={ar} close={() => setEditing(false)} saved={journey => navigate('/app/my-trackers/' + journey.id)} />}
  </div>
}

export function DashboardJourneys({ ar }: { ar: boolean }) {
  const [journeys, setJourneys] = useState<Journey[] | null>(null)
  const [error, setError] = useState(false)
  useEffect(() => {
    const controller = new AbortController()
    profileApi.get<Page>('/trackers', { params: { status: 'active', per_page: 3, type: 'all' }, signal: controller.signal })
      .then(response => setJourneys(response.data.data)).catch(() => { if (!controller.signal.aborted) setError(true) })
    return () => controller.abort()
  }, [])
  if (error) return <p role="alert">{ar ? 'تعذر تحميل الرحلات.' : 'Could not load Journeys.'}</p>
  if (!journeys) return <p role="status">{ar ? 'جارٍ تحميل الرحلات…' : 'Loading Journeys…'}</p>
  if (!journeys.length) return <div className="today-empty">{icon('track_changes')}
    <h3>{ar ? 'لا توجد متتبعات نشطة' : 'No active trackers'}</h3>
    <Link className="btn-tactile-green" to="/app/my-trackers">{ar ? 'متتبعاتي' : 'My Trackers'}</Link>
  </div>
  return <>{journeys.map(journey => <article key={journey.id} className="today-tracker-row">
    <span className="today-tracker-icon">{icon(journey.type === 'habit' ? 'spa' : 'track_changes')}</span>
    <div className="today-tracker-copy"><strong><Link to={'/app/my-trackers/' + journey.id}>{journey.title}</Link></strong>
      <small>{journey.type === 'habit' ? describeSchedule(journey.schedule, ar) : journey.day !== null && (ar ? 'اليوم ' : 'Day ') + journey.day}
        {journey.day !== null && journey.entry_count != null && ' · '}
        {journey.entry_count != null && entryCount(journey.entry_count, ar) + (ar ? ' إجمالًا' : ' total')}</small>
      {journey.habit_progress && <HabitCardProgress progress={journey.habit_progress} ar={ar} />}
    </div>
    <Link className="today-tracker-action" to={'/app/my-trackers/' + journey.id}>{ar ? 'عرض' : 'View'}</Link>
  </article>)}</>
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
  const [month, setMonth] = useState('')
  const [date, setDate] = useState('')
  const [revision, setRevision] = useState(0)
  const [statistics, setStatistics] = useState<JourneyStatistics | null>(null)
  useEffect(() => {
    const controller = new AbortController()
    profileApi.get<{ data: Journey }>('/trackers/' + encodeURIComponent(id), { signal: controller.signal, params: { audience: visitor ? 'public' : undefined } })
      .then(response => setJourney(response.data.data)).catch(error => {
        if (!controller.signal.aborted) setProblem(axios.isAxiosError(error) && [403, 404].includes(error.response?.status ?? 0)
          ? (ar ? 'الرحلة غير متاحة أو ليس لديك إذن لعرضها.' : 'Journey unavailable or you do not have permission to view it.')
          : (ar ? 'تعذر تحميل الرحلة.' : 'Could not load the journey.'))
      })
    return () => controller.abort()
  }, [id, ar, visitor])
  if (!journey) return problem ? <p role="alert">{problem}</p> : <p role="status">{ar ? 'جارٍ التحميل…' : 'Loading journey…'}</p>
  const status = journey.archived ? 'archived' : journey.status
  const habit = journey.type === 'habit'
  const actions = journey.archived ? ['restore'] : [journey.status === 'completed' ? 'reopen' : 'complete', 'archive']
  function refreshActivity() {
    setStatistics(null)
    setRevision(value => value + 1)
  }
  function chooseDate(value: string) {
    setDate(value)
    if (value && value.slice(0, 7) !== (month || journey?.local_today.slice(0, 7))) setMonth(value.slice(0, 7))
  }
  async function transition(action: string) {
    if (acting || !window.confirm(action === 'archive'
      ? (ar ? 'ستصبح الرحلة ومشاركاتها خاصة. هل تريد الأرشفة؟' : 'Archiving makes this journey and its entries private. Continue?')
      : (ar ? 'هل تريد تأكيد هذا الإجراء؟' : 'Confirm this lifecycle change?'))) return
    setActing(true); setProblem('')
    try {
      const response = await profileMutation('/trackers/' + id + '/' + action)
      setJourney(response.data.data)
      refreshActivity()
    } catch { setProblem(ar ? 'تعذر تنفيذ الإجراء.' : 'The lifecycle change could not be saved.') }
    finally { setActing(false) }
  }
  return <div className="journey-ui details-content">
    {!visitor && <Link className="back-link" to="/app/my-trackers">{icon(ar ? 'arrow_forward' : 'arrow_back')}{ar ? 'العودة إلى متتبعاتي' : 'Back to My Trackers'}</Link>}
    <section className="details-hero">
      <div className="details-hero-cover">{icon(habit ? 'spa' : 'track_changes')}</div>
      <div className="details-hero-content">
        <div className="details-badges">
          {journey.category && <span className="details-category">{ar ? journey.category.name_ar : journey.category.name_en}</span>}
          <span className="details-status">{statusLabels[status][Number(ar)]}</span>
        </div>
        <h1>{journey.title}</h1>{journey.description && <p>{journey.description}</p>}
        {journey.owner && !visitor && <button className="btn-tactile-white details-edit-button" onClick={() => setEditing(true)}>{icon('edit')}{ar ? 'تعديل المتتبع' : 'Edit Tracker'}</button>}
      </div>
    </section>
    {habit ? <section className="details-stats" aria-label={ar ? 'ملخص العادة' : 'Habit summary'}>
      <article className="detail-stat">{icon('spa')}<div><strong>{ar ? 'عادة' : 'Habit'}</strong><small>{ar ? 'نوع المتتبع' : 'Tracker type'}</small></div></article>
      <article className="detail-stat">{icon('event_repeat')}<div><strong>{describeSchedule(journey.schedule, ar)}</strong><small>{ar ? 'الجدول الحالي' : 'Current schedule'}</small></div></article>
      <article className="detail-stat">{icon(journey.visibility === 'public' ? 'public' : 'lock')}<div><strong>{statusLabels[journey.visibility]?.[Number(ar)]}</strong><small>{ar ? 'الظهور' : 'Visibility'}</small></div></article>
    </section> : <section className="details-stats" aria-label={ar ? 'ملخص الرحلة' : 'Journey summary'}>
      <article className="detail-stat">{icon('edit_note')}<div><strong>{statistics?.entry_count ?? '—'}</strong><small>{ar ? 'السجلات المضافة' : 'Entries logged'}</small></div></article>
      <article className="detail-stat">{icon('event')}<div><strong>{statistics?.elapsed_days ?? journey.day ?? '—'}</strong><small>{ar ? 'أيام الرحلة المنقضية' : 'Elapsed Journey days'}</small></div></article>
      <article className="detail-stat">{icon(journey.visibility === 'public' ? 'public' : 'lock')}<div><strong>{statusLabels[journey.visibility]?.[Number(ar)]}</strong><small>{ar ? 'الظهور' : 'Visibility'}</small></div></article>
    </section>}
    <section className="details-panel tracker-information">
      <div className="panel-heading"><h2>{ar ? 'معلومات المتتبع' : 'Tracker information'}</h2>{icon('info')}</div>
      <dl className="information-grid">
        <div><dt>{ar ? 'الظهور' : 'Visibility'}</dt><dd>{statusLabels[journey.visibility]?.[Number(ar)]}</dd></div>
        <div><dt>{ar ? 'اليوم الأول' : 'Day 1'}</dt><dd><bdi>{journey.start_date}</bdi></dd></div>
        <div><dt>{ar ? 'نوع المتتبع' : 'Tracker type'}</dt><dd>{habit ? (ar ? 'عادة' : 'Habit') : (ar ? 'رحلة' : 'Journey')}</dd></div>
        {journey.category && <div><dt>{ar ? 'الفئة' : 'Category'}</dt><dd>{ar ? journey.category.name_ar : journey.category.name_en}</dd></div>}
        {habit && !visitor && journey.timezone && <div><dt>{ar ? 'المنطقة الزمنية' : 'Tracker timezone'}</dt><dd><bdi>{journey.timezone}</bdi></dd></div>}
        {habit && !visitor && journey.pending_schedule && <div><dt>{ar ? 'الجدول القادم' : 'Upcoming schedule'}</dt>
          <dd>{describeSchedule(journey.pending_schedule, ar)} · <bdi>{journey.pending_schedule.effective_from}</bdi></dd></div>}
        {statistics && <>
          <div><dt>{ar ? 'أيام النشاط المسجل' : 'Recorded activity days'}</dt><dd>{statistics.activity_days}</dd></div>
          <div><dt>{ar ? 'المدة المسجلة' : 'Recorded duration'}</dt><dd>{statistics.duration_minutes} {ar ? 'دقيقة' : 'min'}</dd></div>
          <div><dt>{ar ? 'آخر نشاط' : 'Latest activity'}</dt><dd>{statistics.latest_activity_date ? formatActivityDate(statistics.latest_activity_date, ar) : '—'}</dd></div>
        </>}
        {journey.target_date && <div><dt>{ar ? 'التاريخ المستهدف' : 'Target date'}</dt><dd><bdi>{journey.target_date}</bdi></dd></div>}
        {journey.tags.length > 0 && <div><dt>{ar ? 'الوسوم' : 'Tags'}</dt><dd>{journey.tags.map(tag => tag.name).join(' · ')}</dd></div>}
      </dl>
      {journey.owner && !visitor && <div className="journey-pager">{actions.map(action => <button key={action} className="btn-tactile-white" disabled={acting} onClick={() => void transition(action)}>{habit && action === 'complete' ? (ar ? 'إكمال المتتبع' : 'Complete Tracker') : actionLabels[action][Number(ar)]}</button>)}</div>}
      {problem && <p role="alert">{problem}</p>}
    </section>
    {habit && journey.owner && !visitor && <HabitActivity id={journey.id} ar={ar} revision={revision} changed={refreshActivity} />}
    <JourneyCalendar id={journey.id} ar={ar} habit={habit} visitor={visitor} month={month} selected={date} revision={revision}
      changeMonth={value => { setMonth(value); setDate('') }} choose={chooseDate} statistics={setStatistics} />
    <JourneyHistory journey={journey} ar={ar} visitor={visitor} date={date} chooseDate={chooseDate} revision={revision}
      entriesChanged={refreshActivity} writable={journey.owner && !visitor && (habit ? journey.can_check_in === true : status === 'active')} />
    {editing && <Editor ar={ar} journey={journey} close={() => setEditing(false)} saved={updated => {
      setJourney(updated); setEditing(false); refreshActivity()
    }} />}
  </div>
}

function Editor({ ar, journey, close, saved }: { ar: boolean; journey?: Journey; close: () => void; saved: (journey: Journey) => void }) {
  const dialog = useRef<HTMLDialogElement>(null)
  const [categories, setCategories] = useState<Category[]>([])
  const [tags, setTags] = useState<Tag[]>([])
  const [loading, setLoading] = useState(true)
  const [busy, setBusy] = useState(false)
  const [error, setError] = useState('')
  const [type, setType] = useState<'journey' | 'habit'>(journey?.type ?? 'journey')
  const configured = journey?.pending_schedule ?? journey?.schedule
  const [kind, setKind] = useState<'' | 'daily' | 'weekdays' | 'week' | 'month'>(configured?.rule_type === 'frequency' ? configured.frequency_period ?? 'week'
    : configured?.rule_type ?? (journey?.type === 'habit' ? '' : 'daily'))
  const [weekdays, setWeekdays] = useState(configured?.weekdays ?? [])
  const [target, setTarget] = useState(String(configured?.target_count ?? ''))
  const scheduleEnabled = !journey || (!journey.archived && journey.status === 'active')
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
    let schedule: Schedule | undefined
    if (type === 'habit' && scheduleEnabled && kind) {
      if (kind === 'weekdays' && !weekdays.length) {
        setError(ar ? 'اختر يومًا واحدًا على الأقل.' : 'Choose at least one weekday.')
        return
      }
      schedule = scheduleFields(kind === 'week' || kind === 'month'
        ? { rule_type: 'frequency', frequency_period: kind, target_count: Number(target) }
        : { rule_type: kind, weekdays })
      if (configured && JSON.stringify(scheduleFields(configured)) === JSON.stringify(schedule)) schedule = undefined
    }
    const data = {
      title: form.get('title'), description: form.get('description'),
      ...(type === 'journey' ? { target_date: form.get('target_date') || null } : {}),
      ...(!journey ? { type } : {}),
      ...(schedule ? { schedule } : {}),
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
      setError(ar ? 'تعذر الحفظ. تحقق من الحقول وأهلية المشاركة.' : fields ? Object.values(fields).flat().join(' ') : 'Could not save the tracker.')
    } finally { setBusy(false) }
  }
  return <dialog ref={dialog} className="tracker-dialog" aria-labelledby="journey-editor-title" onCancel={event => { event.preventDefault(); if (!busy) close() }}>
    <form className="tracker-form" onSubmit={event => void save(event)}>
      <section className="tracker-form-card">
        <header className="tracker-form-heading">
          <div className="tracker-form-title-row">{icon('rocket_launch')}<h2 id="journey-editor-title">{journey ? (ar ? 'تعديل المتتبع' : 'Edit Tracker') : (ar ? 'إنشاء متتبع' : 'Create Tracker')}</h2></div>
          <button className="dialog-close" type="button" disabled={busy} onClick={close} aria-label={ar ? 'إغلاق' : 'Close'}>×</button>
        </header>
        {!journey && <fieldset className="tracker-field habit-type-choice">
          <legend>{ar ? 'نوع المتتبع' : 'Tracker type'}</legend>
          <div className="format-options">
            {(['journey', 'habit'] as const).map(value => <button key={value} type="button"
              className={'format-card' + (type === value ? ' is-selected' : '')} aria-pressed={type === value}
              onClick={() => { setType(value); setError('') }}>
              <span className="format-card-top"><span className="format-emoji">{icon(value === 'habit' ? 'spa' : 'track_changes')}</span>
                <span className="format-title">{value === 'habit' ? (ar ? 'عادة' : 'Habit') : (ar ? 'رحلة' : 'Journey')}</span>
                {type === value && <span className="format-check">{icon('check')}</span>}
              </span>
              <span className="format-description">{value === 'habit' ? (ar ? 'نظّم نشاطًا متكررًا.' : 'Plan a recurring activity.')
                : (ar ? 'سجّل تقدّمك نحو هدف.' : 'Record progress toward a goal.')}</span>
            </button>)}
          </div>
        </fieldset>}
        <div className="journey-fields">
          <label>{ar ? 'العنوان' : 'Tracker title'}<input name="title" required maxLength={150} defaultValue={journey?.title} /></label>
          <label>{ar ? 'الهدف' : 'Intention'}<textarea name="description" rows={3} maxLength={5000} defaultValue={journey?.description ?? ''} /></label>
          <label>{ar ? 'الفئة' : 'Category'}<select key={'category-' + loading} name="category_id" defaultValue={journey?.category?.id ?? ''}>
            <option value="">{ar ? 'بلا فئة' : 'No category'}</option>
            {journey?.category && !categories.some(category => category.id === journey.category?.id) && <option value={journey.category.id}>{ar ? journey.category.name_ar : journey.category.name_en}</option>}
            {categories.map(category => <option key={category.id} value={category.id}>{ar ? category.name_ar : category.name_en}</option>)}
          </select></label>
          {(tags.length > 0 || !!journey?.tags.length) && <fieldset key={'tags-' + loading}><legend>{ar ? 'الوسوم' : 'Tags'}</legend>
            {[...tags, ...(journey?.tags.filter(tag => !tags.some(active => active.id === tag.id)) ?? [])].map(tag => <label className="journey-tag" key={tag.id}><input type="checkbox" name="tag_ids" value={tag.id} defaultChecked={journey?.tags.some(selected => selected.id === tag.id)} />{tag.name}</label>)}
          </fieldset>}
          {type === 'habit' && scheduleEnabled && <fieldset className="tracker-field habit-schedule-fields">
            <legend>{ar ? 'جدول العادة' : 'Habit schedule'}</legend>
            <label>{ar ? 'نوع الجدول' : 'Schedule type'}<select value={kind} onChange={event => setKind(event.target.value as typeof kind)}>
              {!kind && <option value="" disabled>{ar ? 'اختر الجدول' : 'Choose a schedule'}</option>}
              <option value="daily">{ar ? 'يوميًا' : 'Daily'}</option>
              <option value="weekdays">{ar ? 'أيام محددة' : 'Selected weekdays'}</option>
              <option value="week">{ar ? 'تكرار أسبوعي' : 'Weekly frequency'}</option>
              <option value="month">{ar ? 'تكرار شهري' : 'Monthly frequency'}</option>
            </select></label>
            {kind === 'weekdays' && <div className="choice-grid habit-weekdays">
              {days[Number(ar)].map((day, index) => <label key={day} className={'choice-chip' + (weekdays.includes(index) ? ' is-selected' : '')}>
                <input type="checkbox" checked={weekdays.includes(index)} onChange={event => {
                  const checked = event.target.checked
                  setWeekdays(current => checked ? [...current, index] : current.filter(value => value !== index))
                }} />{day}
              </label>)}
            </div>}
            {(kind === 'week' || kind === 'month') && <label>{kind === 'week' ? (ar ? 'المرات في الأسبوع' : 'Times per week') : (ar ? 'المرات في الشهر' : 'Times per month')}
              <input type="number" required min={1} max={65535} value={target} onChange={event => setTarget(event.target.value)} />
            </label>}
            {journey && <small>{ar ? 'تغييرات الجدول تسري في الفترة القادمة.' : 'Schedule changes take effect in a future period.'}</small>}
          </fieldset>}
          <label>{ar ? 'الظهور' : 'Visibility'}<select name="visibility" defaultValue={journey?.visibility ?? 'private'}>
            <option value="private">{statusLabels.private[Number(ar)]}</option><option value="public">{statusLabels.public[Number(ar)]}</option>
            {journey?.visibility === 'members_only' && <option value="members_only">{statusLabels.members_only[Number(ar)]}</option>}
          </select><small>{ar ? 'المشاركة العامة تتطلب حسابًا عامًا موثقًا للبالغين.' : 'Public sharing requires a verified adult with a public profile.'}</small></label>
          {!journey && <label>{ar ? 'اليوم الأول' : 'Day 1'}<input type="date" name="start_date" /><small>{ar ? 'الافتراضي اليوم وفق توقيت الحساب.' : 'Defaults to today in your account timezone.'}</small></label>}
          {type === 'journey' && <label>{ar ? 'التاريخ المستهدف' : 'Target date'}<input type="date" name="target_date" defaultValue={journey?.target_date ?? ''} /></label>}
        </div>
        {error ? <p role="alert">{error}</p> : loading && <p role="status">{ar ? 'جارٍ التحميل…' : 'Loading options…'}</p>}
        <div className="journey-pager"><button className="btn-tactile-white" type="button" onClick={close} disabled={busy}>{ar ? 'إلغاء' : 'Cancel'}</button>
          <button className="btn-tactile-green" disabled={busy || loading}>{ar ? 'حفظ' : 'Save'}</button></div>
      </section>
    </form>
  </dialog>
}
