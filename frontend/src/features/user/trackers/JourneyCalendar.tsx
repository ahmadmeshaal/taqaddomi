import { useEffect, useState } from 'react'
import axios from 'axios'
import { profileApi } from '../profile/profile-api'
import { entryCount, formatActivityDate } from './journey-format'
import type { HabitPeriod } from './HabitActivity'
import { habitPeriodStatus } from './habit-schedules'

export type JourneyStatistics = {
  elapsed_days: number | null
  entry_count: number
  activity_days: number
  duration_minutes: number
  latest_activity_date: string | null
}

type DayState = HabitPeriod['status'] | 'before_start' | 'future' | 'frequency' | 'no_schedule'

type CalendarDay = {
  date: string; entry_count: number; eligible_entry_count?: number; has_private_entries?: boolean
  state?: DayState; period_start?: string
}

type HabitMonthStatistics = {
  entry_count: number; eligible_attempts: number; activity_days: number; duration_minutes: number
  series: { unit: HabitPeriod['unit']; starts_on: string; ends_before: string; completed_periods: number; failed_periods: number }[]
}

type Calendar = {
  month: string
  minimum_month: string
  maximum_month: string
  start_date: string
  local_today: string
  first_weekday: number
  days_in_month: number
  days: CalendarDay[]
} & ({ type?: never; statistics: JourneyStatistics } | { type: 'habit'; statistics?: HabitMonthStatistics; periods?: HabitPeriod[] })

const weekdays = [
  ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'],
  ['أحد', 'اثن', 'ثلا', 'أرب', 'خمي', 'جمع', 'سبت'],
]
const icon = (value: string) => <span className="icon" aria-hidden="true">{value}</span>
const monthDate = (month: string) => new Date(month + '-01T00:00:00Z')

function adjacentMonth(month: string, delta: number) {
  const date = monthDate(month)
  date.setUTCMonth(date.getUTCMonth() + delta)
  return date.toISOString().slice(0, 7)
}

const dayIcons = { completed: 'check_circle', failed: 'cancel', in_progress: 'schedule', skipped: 'pause_circle', unscheduled: 'remove' }
const units = { day: ['Days', 'الأيام'], week: ['Weeks', 'الأسابيع'], month: ['Months', 'الأشهر'] }

function dayStatus(state: DayState, ar: boolean) {
  switch (state) {
    case 'before_start': return ar ? 'قبل بدء العادة' : 'Before the Habit started'
    case 'future': return ar ? 'تاريخ مستقبلي' : 'Future date'
    case 'frequency': return ar ? 'نشاط ضمن فترة تكرار' : 'Part of a frequency period'
    case 'no_schedule': return ar ? 'لا يوجد جدول فعّال' : 'No effective schedule'
    default: return habitPeriodStatus(state, ar)
  }
}

function HabitMonthSummary({ data, periods, chosen, ar }: {
  data: HabitMonthStatistics; periods: HabitPeriod[]; chosen?: CalendarDay; ar: boolean
}) {
  const period = chosen ? periods.find(window => window.effective_start === chosen.period_start) : periods.at(-1)
  const endDate = period && new Date(period.effective_end_exclusive + 'T00:00:00Z')
  endDate?.setUTCDate(endDate.getUTCDate() - 1)
  return <>
    {period && endDate && <div className="calendar-selection habit-calendar-period">
      <h3>{period.unit === 'week' ? (ar ? 'الهدف الأسبوعي' : 'Weekly target') : (ar ? 'الهدف الشهري' : 'Monthly target')}</h3>
      <p><bdi>{formatActivityDate(period.effective_start, ar)}</bdi> – <bdi>{formatActivityDate(endDate.toISOString().slice(0, 10), ar)}</bdi> · {habitPeriodStatus(period.status, ar)}</p>
      <p>{ar ? 'المحاولات المؤهلة' : 'Eligible attempts'} <bdi>{period.eligible_attempts} / {period.required_attempts}</bdi>{period.partial && (ar ? ' · فترة جزئية' : ' · Partial period')}{period.interrupted && (ar ? ' · فترة متوقفة' : ' · Interrupted period')}</p>
    </div>}
    <div className="calendar-selection habit-calendar-statistics">
      <h3>{ar ? 'إحصاءات الشهر' : 'Month statistics'}</h3>
      <dl className="information-grid">
        <div><dt>{ar ? 'السجلات' : 'Recorded entries'}</dt><dd>{data.entry_count}</dd></div>
        <div><dt>{ar ? 'المحاولات المؤهلة' : 'Eligible attempts'}</dt><dd>{data.eligible_attempts}</dd></div>
        <div><dt>{ar ? 'أيام النشاط' : 'Activity days'}</dt><dd>{data.activity_days}</dd></div>
        <div><dt>{ar ? 'المدة المسجلة' : 'Recorded duration'}</dt><dd>{data.duration_minutes} {ar ? 'دقيقة' : 'min'}</dd></div>
      </dl>
      {data.series.map(series => <p key={series.starts_on}>
        {units[series.unit][Number(ar)]}
        {data.series.filter(item => item.unit === series.unit).length > 1 && <> · {ar ? 'من' : 'From'} <bdi>{formatActivityDate(series.starts_on, ar)}</bdi></>}
        {' · '}{ar ? 'مكتملة' : 'Completed'} <bdi>{series.completed_periods}</bdi> · {ar ? 'لم يتحقق الهدف' : 'Missed'} <bdi>{series.failed_periods}</bdi>
      </p>)}
    </div>
  </>
}

type Props = {
  id: number
  habit?: boolean
  ar: boolean
  visitor?: boolean
  month: string
  selected: string
  revision: number
  changeMonth: (month: string) => void
  choose: (date: string) => void
  statistics: (value: JourneyStatistics | null) => void
}

export function JourneyCalendar({ id, ar, habit, visitor, month, selected, revision, changeMonth, choose, statistics }: Props) {
  const [result, setResult] = useState<{ key: string; data?: Calendar; problem?: number }>()
  const [retry, setRetry] = useState(0)
  const key = [id, visitor, month, revision, retry].join(':')
  useEffect(() => {
    const controller = new AbortController()
    profileApi.get<{ data: Calendar }>('/trackers/' + id + '/calendar', {
      params: { month: month || undefined, audience: visitor ? 'public' : undefined },
      signal: controller.signal,
    }).then(response => {
      if (controller.signal.aborted) return
      setResult({ key, data: response.data.data })
      statistics(response.data.data.type === 'habit' ? null : response.data.data.statistics)
    }).catch(error => {
      if (controller.signal.aborted) return
      setResult({ key, problem: axios.isAxiosError(error) ? error.response?.status ?? 0 : 0 })
      statistics(null)
    })
    return () => controller.abort()
  }, [id, visitor, month, key, statistics])

  const current = result?.key === key ? result : undefined
  const calendar = current?.data
  const locale = ar ? 'ar' : 'en'
  const monthLabel = calendar
    ? new Intl.DateTimeFormat(locale, { month: 'long', year: 'numeric', timeZone: 'UTC', calendar: 'gregory' }).format(monthDate(calendar.month))
    : ''
  const dayList = calendar ? new Map(calendar.days.map(day => [day.date, day])) : null
  return <section className="details-panel calendar-panel" aria-labelledby="journey-calendar-heading" aria-busy={!current}>
    <div className="panel-heading calendar-heading">
      <div><span className="panel-eyebrow">{ar ? 'النشاط اليومي' : 'DAILY ACTIVITY'}</span>
        <h2 id="journey-calendar-heading">{ar ? 'تقويم النشاط' : 'Activity Calendar'}</h2></div>
      <div className="calendar-month-controls">
        <button type="button" className="calendar-nav-button" aria-label={ar ? 'الشهر السابق' : 'Previous month'}
          disabled={!calendar || calendar.month <= calendar.minimum_month}
          onClick={() => calendar && changeMonth(adjacentMonth(calendar.month, -1))}>{icon(ar ? 'chevron_right' : 'chevron_left')}</button>
        <strong aria-live="polite">{monthLabel || (ar ? 'الشهر' : 'Month')}</strong>
        <button type="button" className="calendar-nav-button" aria-label={ar ? 'الشهر التالي' : 'Next month'}
          disabled={!calendar || calendar.month >= calendar.maximum_month}
          onClick={() => calendar && changeMonth(adjacentMonth(calendar.month, 1))}>{icon(ar ? 'chevron_left' : 'chevron_right')}</button>
      </div>
    </div>
    {!current && <p role="status">{ar ? 'جارٍ تحميل التقويم…' : 'Loading activity calendar…'}</p>}
    {current?.problem !== undefined && <div className="calendar-feedback">
      <p role="alert">{[403, 404].includes(current.problem)
        ? (habit ? (ar ? 'تقويم هذه العادة غير متاح.' : 'This Habit calendar is unavailable.') : (ar ? 'تقويم هذه الرحلة غير متاح.' : 'This Journey calendar is unavailable.'))
        : (ar ? 'تعذر تحميل التقويم.' : 'Could not load the calendar.')}</p>
      {![403, 404].includes(current.problem) && <button type="button" className="btn-tactile-white"
        onClick={() => setRetry(value => value + 1)}>{ar ? 'إعادة المحاولة' : 'Retry'}</button>}
    </div>}
    {calendar && <>
      <div className="calendar-weekdays" aria-hidden="true">{weekdays[Number(ar)].map(day => <span key={day}>{day}</span>)}</div>
      <div className="calendar-grid" role="group" aria-label={habit ? (ar ? 'أيام العادة' : 'Habit days') : (ar ? 'أيام الرحلة' : 'Journey days')}>
        {Array.from({ length: calendar.first_weekday }, (_, offset) => <span className="calendar-empty-cell" key={'blank-' + offset} aria-hidden="true" />)}
        {Array.from({ length: calendar.days_in_month }, (_, offset) => {
          const date = calendar.month + '-' + String(offset + 1).padStart(2, '0')
          const activity = dayList?.get(date)
          const unavailable = date < calendar.start_date || date > calendar.local_today
          const today = date === calendar.local_today
          const active = date === selected
          const state = activity?.state
          const indicator = state && state in dayIcons ? dayIcons[state as keyof typeof dayIcons] : undefined
          const label = [
            formatActivityDate(date, ar),
            state ? dayStatus(state, ar) : undefined,
            unavailable ? (ar ? 'خارج فترة المتتبع' : habit ? 'outside the Habit period' : 'outside the Journey period')
              : entryCount(activity?.entry_count ?? 0, ar),
            activity?.has_private_entries ? (ar ? 'تتضمن سجلات خاصة' : 'includes private entries') : undefined,
          ].filter(Boolean).join(ar ? '، ' : ', ')
          return <button type="button" key={date} data-date={date} data-state={state} disabled={unavailable} aria-label={label}
            aria-pressed={active} aria-current={today ? 'date' : undefined}
            className={'calendar-day' + ((activity?.entry_count ?? 0) > 0 ? ' has-entries' : '') + (active ? ' is-selected' : '') + (today ? ' is-today' : '')
              + (activity?.has_private_entries ? ' includes-private' : '')}
            onClick={() => choose(date)}>
            <span className="calendar-day-number">{new Intl.NumberFormat(locale).format(offset + 1)}</span>
            {activity && activity.entry_count > 0 && <span className="calendar-day-count" aria-hidden="true">{activity.entry_count > 99 ? '99+' : activity.entry_count}</span>}
            {indicator && <span className="habit-day-status" aria-hidden="true">{icon(indicator)}</span>}
            {activity?.has_private_entries && <span className="calendar-day-lock" aria-hidden="true">{icon('lock')}</span>}
          </button>
        })}
      </div>
      {calendar.type === 'habit' && calendar.statistics && calendar.days.some(day => day.state && day.state in dayIcons) &&
        <ul className="habit-calendar-legend">
          {Object.entries(dayIcons).filter(([state]) => calendar.days.some(day => day.state === state)).map(([state, symbol]) =>
            <li key={state}>{icon(symbol)}{dayStatus(state as DayState, ar)}</li>)}
        </ul>}
      <div className="calendar-selection" aria-live="polite">
        <h3>{selected ? formatActivityDate(selected, ar) : (ar ? 'اختر يومًا لعرض سجلاته' : 'Select a day to view its entries')}</h3>
        {selected && <div className="calendar-selection-actions">
          <p>{entryCount(dayList?.get(selected)?.entry_count ?? 0, ar)}
            {dayList?.get(selected)?.eligible_entry_count !== undefined && <> · {ar ? 'المحاولات المؤهلة' : 'Eligible attempts'} <bdi>{dayList.get(selected)?.eligible_entry_count}</bdi></>}</p>
          <a href="#entry-history">{ar ? 'عرض السجلات' : 'View entries'}</a>
          <button type="button" className="btn-tactile-white" onClick={() => choose('')}>{ar ? 'عرض كل الأيام' : 'Show all days'}</button>
        </div>}
      </div>
      {calendar.type === 'habit' && calendar.statistics &&
        <HabitMonthSummary data={calendar.statistics} periods={calendar.periods ?? []} chosen={dayList?.get(selected)} ar={ar} />}
    </>}
  </section>
}
