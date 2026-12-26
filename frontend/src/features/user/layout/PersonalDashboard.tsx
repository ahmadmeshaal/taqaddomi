import { useEffect, useState } from 'react'
import axios from 'axios'
import { Link } from 'react-router'
import { profileApi } from '../profile/profile-api'
import { HabitCardProgress, HabitCheckIn } from '../trackers/HabitActivity'
import { EntryDialog } from '../trackers/JourneyEntryPanels'
import { TrackerEditor, type Journey } from '../trackers/JourneyPages'
import { ActivityCalendarDay, ActivityCalendarGrid, CalendarMonthControls } from '../trackers/ActivityCalendar'
import { entryCount, formatActivityDate } from '../trackers/journey-format'
import { describeSchedule } from '../trackers/habit-schedules'
import './personal-dashboard.css'
import { PersonalAnalytics } from './PersonalAnalytics'

type Day = {
  date: string
  state: 'recorded' | 'empty' | 'unavailable' | 'future'
  entry_count: number
  eligible_attempts: number
  duration_minutes: number
}
type Activity = {
  local_today: string
  timezone: string
  selected_date: string | null
  calendar: { month: string; minimum_month: string; maximum_month: string; first_weekday: number; days: Day[] }
  statistics: { entry_count: number; activity_days: number; eligible_attempts: number; duration_minutes: number }
  recent: {
    id: number; tracker_id: number; tracker_title: string; tracker_type: 'journey' | 'habit'
    title: string | null; summary: string; check_in: boolean; logged_date: string; activity_date: string; backdated: boolean
  }[]
}
type FocusTracker = Journey & { activity_restricted: boolean; can_record_entry: boolean }
type Dashboard = {
  user: { full_name: string }
  local_hour: number
  tracker_counts: { total: number; active: number; completed: number; archived: number }
  focus: { day_requirements: number; completed_periods: { day: number; week: number; month: number }; trackers: FocusTracker[] }
  activity: Activity & { week: Day[] }
}
type Selection = { month: string; date?: string }
const icon = (value: string) => <span className="icon" aria-hidden="true">{value}</span>
const dateValue = (date: string) => new Date(date + 'T00:00:00Z')
const trackerPath = (id: number) => '/app/my-trackers/' + id
const isUnavailable = (day: Day) => day.state === 'unavailable' || day.state === 'future'

function dateDescription(day: Day, ar: boolean) {
  const label = formatActivityDate(day.date, ar)
  if (day.state === 'future') return label + (ar ? '، تاريخ مستقبلي' : ', Future date')
  if (day.state === 'unavailable') return label + (ar ? '، قبل إنشاء الحساب' : ', Before account creation')
  return label + ', ' + entryCount(day.entry_count, ar)
    + (day.eligible_attempts ? (ar ? '، المحاولات المؤهلة ' : ', Eligible attempts ') + day.eligible_attempts : '')
}

function DashboardError({ status, ar, retry }: { status: number; ar: boolean; retry: () => void }) {
  if (status === 401) return <p role="alert">{ar ? 'انتهت جلستك.' : 'Your session has expired.'} <Link to="/login">{ar ? 'تسجيل الدخول' : 'Sign in'}</Link></p>
  if (status === 403 || status === 404) return <p role="alert">{ar ? 'لا يمكن عرض هذا النشاط.' : 'This activity is unavailable.'}</p>
  return <div className="calendar-feedback">
    <p role="alert">{ar ? 'تعذّر تحميل نشاطك.' : 'Could not load your activity.'}</p>
    <button type="button" className="btn-tactile-white" onClick={retry}>{ar ? 'إعادة المحاولة' : 'Retry'}</button>
  </div>
}

function WeeklyRhythm({ days, today, selected, ar, choose }: { days: Day[]; today: string; selected?: string; ar: boolean; choose: (date: string) => void }) {
  const active = days.filter(day => day.state === 'recorded').length
  const locale = ar ? 'ar' : 'en'
  const weekday = new Intl.DateTimeFormat(locale, { weekday: 'short', timeZone: 'UTC' })
  const number = new Intl.NumberFormat(locale)
  const daysLogged = new Intl.NumberFormat(locale, { style: 'unit', unit: 'day', unitDisplay: 'long' }).format(active)
  return <section className="week-panel" aria-labelledby="week-title">
    <div className="week-heading">
      <div><span className="dashboard-eyebrow">{ar ? 'أسبوعك، يوماً بيوم' : 'YOUR WEEK, ONE DAY AT A TIME'}</span>
        <h2 id="week-title">{ar ? 'إيقاع الأسبوع' : 'Weekly rhythm'}</h2></div>
      <span className="week-summary">{ar ? (active === 0 ? 'لا نشاط هذا الأسبوع' : daysLogged + ' نشاط هذا الأسبوع') : daysLogged + ' logged this week'}</span>
    </div>
    <div className="week-strip">
      {days.map(day => <button key={day.date} type="button" data-date={day.date}
        className={'week-day' + (day.date === today ? ' is-today' : '') + (day.state === 'recorded' ? ' has-activity' : '')}
        aria-label={dateDescription(day, ar)} aria-current={day.date === today ? 'date' : undefined}
        aria-pressed={day.date === selected} disabled={isUnavailable(day)} onClick={() => choose(day.date)}>
        <span className="week-day-name">{weekday.format(dateValue(day.date))}</span>
        <span className="week-day-number">{number.format(Number(day.date.slice(-2)))}</span>
        <span className="week-day-check" aria-hidden="true">{day.state === 'recorded' ? icon('check') : isUnavailable(day) ? icon('remove') : ''}</span>
      </button>)}
    </div>
  </section>
}

function FocusRows({ data, ar, addEntry, refresh }: { data: Dashboard['focus']; ar: boolean; addEntry: (tracker: FocusTracker) => void; refresh: () => void }) {
  return <div className="today-tracker-list">
    {data.trackers.map(tracker => {
      const isHabit = tracker.type === 'habit'
      const category = tracker.category && (ar ? tracker.category.name_ar : tracker.category.name_en)
      return <article className="today-tracker-row" key={tracker.id}>
        <span className="today-tracker-icon">{icon(isHabit ? 'spa' : tracker.category?.name_en === 'Reading' ? 'menu_book' : 'track_changes')}</span>
        <div className="today-tracker-copy">
          <strong><Link to={trackerPath(tracker.id)}>{tracker.title}</Link></strong>
          <small>{category || (isHabit ? (ar ? 'عادة' : 'Habit') : (ar ? 'رحلة' : 'Journey'))}
            {isHabit && !tracker.activity_restricted ? ' · ' + describeSchedule(tracker.schedule, ar) : ''}
            {tracker.day !== null ? (ar ? ' · اليوم ' : ' · Day ') + tracker.day : ''}
            {tracker.entry_count != null ? ' · ' + entryCount(tracker.entry_count, ar) : ''}
          </small>
          {tracker.activity_restricted ? <small>{ar ? 'النشاط مقيّد' : 'Activity restricted'}</small>
            : tracker.habit_progress && <HabitCardProgress progress={tracker.habit_progress} ar={ar} />}
        </div>
        {isHabit && tracker.can_check_in && <HabitCheckIn id={tracker.id} ar={ar} onSaved={refresh} dashboard />}
        {!isHabit && tracker.can_record_entry && <button type="button" className="today-tracker-action" onClick={() => addEntry(tracker)}>
          {icon('add')}{ar ? 'إضافة تقدم' : 'Add entry'}
        </button>}
      </article>
    })}
  </div>
}

function Note({ ar }: { ar: boolean }) {
  return <aside className="dashboard-aside">
    <section className="daily-note">
      <span className="daily-note-icon icon" aria-hidden="true">wb_sunny</span>
      <span className="dashboard-eyebrow">{ar ? 'فكرة اليوم' : 'A THOUGHT FOR TODAY'}</span>
      <blockquote>{ar ? '«خطوات صغيرة كل يوم تصنع تغييراً كبيراً.»' : '“Small steps every day add up to big change.”'}</blockquote>
      <p>{ar ? 'لا تحتاج إلى يوم مثالي. خطوة صغيرة تكفي.' : 'You don’t need a perfect day. Just one small step.'}</p>
    </section>
    <section className="community-nudge">
      <span className="community-nudge-icon icon" aria-hidden="true">diversity_3</span>
      <span><strong>{ar ? 'نشاط المجتمع' : 'Community activity'}</strong>
        <small>{ar ? 'سيتوفر في تحديث لاحق.' : 'Coming in a later update.'}</small></span>
    </section>
  </aside>
}

function RecentActivity({ activity, ar, pending, error, retry, clear, selected }: {
  activity: Activity; ar: boolean; pending: boolean; error?: number; retry: () => void; clear: () => void; selected?: string
}) {
  return <section className="details-panel entries-panel" id="dashboard-recent" aria-labelledby="dashboard-recent-title" aria-busy={pending}>
    <div className="panel-heading">
      <h2 id="dashboard-recent-title">{selected ? formatActivityDate(selected, ar) : (ar ? 'النشاط الأخير' : 'Recent activity')}</h2>
      {selected && <button type="button" className="btn-tactile-white" onClick={clear}>{ar ? 'النشاط الأخير' : 'Show recent'}</button>}
    </div>
    {pending ? <p role="status">{ar ? 'جارٍ تحميل السجلات…' : 'Loading entries…'}</p>
      : error !== undefined ? <DashboardError status={error} ar={ar} retry={retry} />
        : activity.recent.length === 0 ? <p className="empty-entry-history">{selected
          ? (ar ? 'لا سجلات في هذا اليوم.' : 'No activity logged on this day.')
          : (ar ? 'لم تسجّل أي تقدم بعد.' : 'No progress logged yet.')}</p>
          : <div className="entry-history">{activity.recent.map(entry => <article className="entry-history-item" key={entry.id}>
            <h3><Link to={trackerPath(entry.tracker_id) + '#entry-history'}>{entry.tracker_title}</Link></h3>
            <p>{entry.title || entry.summary || (entry.check_in ? (ar ? 'محاولة عادة خاصة' : 'Private Habit check-in') : (ar ? 'سجل تقدم' : 'Progress entry'))}</p>
            <small>{ar ? 'تاريخ التسجيل' : 'Logged'} <bdi>{formatActivityDate(entry.logged_date, ar)}</bdi>
              {(entry.backdated || entry.logged_date !== entry.activity_date) && <> · {entry.backdated
                ? (ar ? 'مسجل بأثر رجعي بتاريخ' : 'Backdated to') : (ar ? 'تاريخ المتتبع' : 'Tracker date')} <bdi>{formatActivityDate(entry.activity_date, ar)}</bdi></>}</small>
          </article>)}</div>}
  </section>
}

function OverviewMetrics({ data, activity, ar }: { data: Dashboard; activity?: Activity; ar: boolean }) {
  const c = data.tracker_counts
  const completed = data.focus.completed_periods
  return <section className="details-panel dashboard-metrics" aria-labelledby="dashboard-statistics">
    <div className="panel-heading"><h2 id="dashboard-statistics">{ar ? 'ملخص التقدم' : 'Progress overview'}</h2>{icon('monitoring')}</div>
    <dl className="information-grid">
      <div><dt>{ar ? 'المتتبعات' : 'Trackers'}</dt><dd>{c.total}</dd></div>
      <div><dt>{ar ? 'نشطة' : 'Active'}</dt><dd>{c.active}</dd></div>
      <div><dt>{ar ? 'مكتملة' : 'Completed'}</dt><dd>{c.completed}</dd></div>
      <div><dt>{ar ? 'مؤرشفة' : 'Archived'}</dt><dd>{c.archived}</dd></div>
    </dl>
    <div className="calendar-selection">
      <h3>{ar ? 'الفترات المكتملة للمتتبعات المعروضة' : 'Completed periods in focus'}</h3>
      <p>{ar ? 'أيام' : 'Days'} <bdi>{completed.day}</bdi> · {ar ? 'أسابيع' : 'Weeks'} <bdi>{completed.week}</bdi> · {ar ? 'أشهر' : 'Months'} <bdi>{completed.month}</bdi></p>
    </div>
    {activity && <div className="calendar-selection">
      <h3>{ar ? 'نشاط الشهر المعروض' : 'Displayed month activity'}</h3>
      <dl className="information-grid">
        <div><dt>{ar ? 'سجلات التقدم' : 'Recorded entries'}</dt><dd>{activity.statistics.entry_count}</dd></div>
        <div><dt>{ar ? 'أيام النشاط' : 'Activity days'}</dt><dd>{activity.statistics.activity_days}</dd></div>
        <div><dt>{ar ? 'المحاولات المؤهلة' : 'Eligible Habit attempts'}</dt><dd>{activity.statistics.eligible_attempts}</dd></div>
        <div><dt>{ar ? 'المدة المسجلة' : 'Recorded duration'}</dt><dd>{activity.statistics.duration_minutes} {ar ? 'دقيقة' : 'min'}</dd></div>
      </dl>
    </div>}
  </section>
}

export function PersonalDashboard({ name, ar }: { name: string; ar: boolean }) {
  const [dashboard, setDashboard] = useState<Dashboard>()
  const [error, setError] = useState<number>()
  const [revision, setRevision] = useState(0)
  const [selection, setSelection] = useState<Selection>()
  const [projection, setProjection] = useState<{ key: string; data?: Activity; error?: number }>()
  const [activityRetry, setActivityRetry] = useState(0)
  const [editor, setEditor] = useState<'journey' | 'habit'>()
  const [entry, setEntry] = useState<FocusTracker>()
  const refresh = () => setRevision(value => value + 1)
  const projectionKey = selection && [selection.month, selection.date, revision, activityRetry].join(':')
  useEffect(() => {
    const controller = new AbortController()
    profileApi.get<{ data: Dashboard }>('/dashboard', { signal: controller.signal }).then(response => {
      if (controller.signal.aborted) return
      setDashboard(response.data.data); setError(undefined)
    }).catch(reason => {
      if (controller.signal.aborted) return
      setDashboard(undefined); setError(axios.isAxiosError(reason) ? reason.response?.status ?? 0 : 0)
    })
    return () => controller.abort()
  }, [revision])
  useEffect(() => {
    if (!selection || !projectionKey) return
    const controller = new AbortController()
    profileApi.get<{ data: Activity }>('/dashboard/activity', { params: selection, signal: controller.signal }).then(response => {
      if (!controller.signal.aborted) setProjection({ key: projectionKey, data: response.data.data })
    }).catch(reason => {
      if (!controller.signal.aborted) setProjection({ key: projectionKey, error: axios.isAxiosError(reason) ? reason.response?.status ?? 0 : 0 })
    })
    return () => controller.abort()
  }, [selection, projectionKey])

  const current = selection && projection?.key === projectionKey ? projection : undefined
  const activity = selection ? current?.data : dashboard?.activity
  const pending = Boolean(selection && !current)
  const calendar = activity?.calendar ?? (selection ? projection?.data?.calendar : undefined) ?? dashboard?.activity.calendar
  const choose = (date: string) => setSelection({ month: date.slice(0, 7), date })
  const retryActivity = () => setActivityRetry(value => value + 1)
  const hour = dashboard?.local_hour
  const greeting = ar ? 'مرحباً' : hour === undefined ? 'Welcome' : hour < 12 ? 'Good morning' : hour < 18 ? 'Good afternoon' : 'Good evening'

  return <div className="personal-dashboard">
    <section className="dashboard-welcome">
      <div>
        {dashboard && <span className="dashboard-date">{new Intl.DateTimeFormat(ar ? 'ar' : 'en',
          { weekday: 'long', month: 'long', day: 'numeric', timeZone: 'UTC', calendar: 'gregory' }).format(dateValue(dashboard.activity.local_today))}</span>}
        <h1>{greeting}, <span id="greeting-name">{(dashboard?.user.full_name ?? name).trim().split(/\s+/)[0]}</span> <span className="wave" aria-hidden="true">✦</span></h1>
        <p>{ar ? 'يوم جديد وفرصة جديدة لتقدمك.' : 'A fresh day is a fresh chance to show up for yourself.'}</p>
      </div>
      <Link className="btn-tactile-green welcome-add-button" to="/app/add-entry">{icon('add')}{ar ? 'سجّل تقدم اليوم' : 'Log today’s progress'}</Link>
    </section>
    {error !== undefined ? <DashboardError status={error} ar={ar} retry={refresh} />
      : !dashboard ? <p role="status">{ar ? 'جارٍ تحميل لوحة التحكم…' : 'Loading your dashboard…'}</p>
        : <>
          <WeeklyRhythm days={dashboard.activity.week} today={dashboard.activity.local_today} selected={selection?.date} ar={ar} choose={choose} />
          <div className="dashboard-workspace">
            <section className="today-panel" aria-labelledby="today-title">
              <div className="today-panel-heading">
                <div><span className="dashboard-eyebrow">{ar ? 'اجعل لليوم معنى' : 'MAKE TODAY COUNT'}</span>
                  <h2 id="today-title">{ar ? 'تركيزك اليوم' : 'Your focus for today'}</h2></div>
                {dashboard.focus.day_requirements > 0 && <span className="today-progress-badge">
                  {ar ? 'عادات اليوم' : 'Daily Habits'} <bdi>{dashboard.focus.completed_periods.day} / {dashboard.focus.day_requirements}</bdi>
                </span>}
              </div>
              {dashboard.focus.day_requirements > 0 && <progress className="today-progress-track" value={dashboard.focus.completed_periods.day}
                max={dashboard.focus.day_requirements} aria-label={ar ? 'العادات اليومية المعروضة المكتملة' : 'Daily Habits completed in focus'} />}
              {dashboard.focus.trackers.length ? <FocusRows data={dashboard.focus} ar={ar} addEntry={setEntry} refresh={refresh} />
                : <div className="today-empty">{icon('spa')}<h3>{ar ? 'لا توجد متتبعات نشطة' : 'No active trackers'}</h3>
                  <p>{ar ? 'أنشئ رحلة أو عادة للبدء.' : 'Create a Journey or Habit to start tracking your progress.'}</p></div>}
              <div className="dashboard-quick-actions">
                <button type="button" className="btn-tactile-white" onClick={() => setEditor('journey')}>{icon('add')}{ar ? 'إنشاء رحلة' : 'Create Journey'}</button>
                <button type="button" className="btn-tactile-white" onClick={() => setEditor('habit')}>{icon('add')}{ar ? 'إنشاء عادة' : 'Create Habit'}</button>
                <Link to="/app/my-trackers">{ar ? 'متتبعاتي' : 'View My Trackers'}</Link>
              </div>
            </section>
            <Note ar={ar} />
          </div>
          <div className="dashboard-workspace journey-ui dashboard-activity">
            <div className="dashboard-activity-column">
              <section className="details-panel calendar-panel" aria-labelledby="dashboard-calendar-title" aria-busy={pending}>
                <div className="panel-heading calendar-heading">
                  <div><span className="panel-eyebrow">{ar ? 'نشاطك الشخصي' : 'PERSONAL ACTIVITY'}</span>
                    <h2 id="dashboard-calendar-title">{ar ? 'تقويم النشاط' : 'Activity Calendar'}</h2></div>
                  <CalendarMonthControls calendar={calendar} pending={pending} ar={ar} changeMonth={month => setSelection({ month })} />
                </div>
                {pending ? <p role="status">{ar ? 'جارٍ تحميل التقويم…' : 'Loading activity calendar…'}</p>
                  : current?.error !== undefined ? <DashboardError status={current.error} ar={ar} retry={retryActivity} />
                    : activity && <ActivityCalendarGrid ar={ar} firstWeekday={activity.calendar.first_weekday} label={ar ? 'أيام النشاط الشخصي' : 'Personal activity days'}>
                      {activity.calendar.days.map(day => <ActivityCalendarDay key={day.date} date={day.date} state={day.state} disabled={isUnavailable(day)}
                        label={dateDescription(day, ar)} active={day.date === selection?.date} today={day.date === activity.local_today}
                        ar={ar} count={day.entry_count} indicator={day.eligible_attempts > 0 ? 'check_circle' : undefined} choose={choose} />)}
                    </ActivityCalendarGrid>}
                {activity?.calendar.days.some(day => day.eligible_attempts > 0) && <ul className="habit-calendar-legend">
                  <li>{icon('check_circle')}{ar ? 'نشاط عادة مؤهّل' : 'Eligible Habit activity'}</li>
                </ul>}
                <div className="calendar-selection">
                  <p>{ar ? 'تُعرض السجلات حسب وقت تسجيلها' : 'Activity is shown by when it was logged'} · <bdi>{dashboard.activity.timezone}</bdi></p>
                  {selection?.date && activity && <a href="#dashboard-recent">{ar ? 'عرض سجلات اليوم المحدد' : 'View selected day’s activity'}</a>}
                </div>
              </section>
              <RecentActivity activity={activity ?? dashboard.activity} ar={ar} pending={pending} error={current?.error} retry={retryActivity}
                clear={() => setSelection(undefined)} selected={selection?.date} />
            </div>
            <OverviewMetrics data={dashboard} activity={activity} ar={ar} />
          </div>
          <PersonalAnalytics ar={ar} revision={revision} />
        </>}
    {editor && <div className="journey-ui"><TrackerEditor key={editor} ar={ar} initialType={editor} close={() => setEditor(undefined)}
      saved={() => { setEditor(undefined); refresh() }} /></div>}
    {entry && <EntryDialog journey={entry} ar={ar} cancel={() => setEntry(undefined)}
      saved={() => { setEntry(undefined); refresh() }} />}
  </div>
}
