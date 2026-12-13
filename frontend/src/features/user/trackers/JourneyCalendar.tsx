import { useEffect, useState } from 'react'
import axios from 'axios'
import { profileApi } from '../profile/profile-api'
import { entryCount, formatActivityDate } from './journey-format'

export type JourneyStatistics = {
  elapsed_days: number | null
  entry_count: number
  activity_days: number
  duration_minutes: number
  latest_activity_date: string | null
}

type Calendar = {
  month: string
  minimum_month: string
  maximum_month: string
  start_date: string
  local_today: string
  first_weekday: number
  days_in_month: number
  days: { date: string; entry_count: number; eligible_entry_count: number; has_private_entries?: boolean }[]
  statistics: JourneyStatistics
}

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

type Props = {
  id: number
  ar: boolean
  visitor?: boolean
  month: string
  selected: string
  revision: number
  changeMonth: (month: string) => void
  choose: (date: string) => void
  statistics: (value: JourneyStatistics | null) => void
}

export function JourneyCalendar({ id, ar, visitor, month, selected, revision, changeMonth, choose, statistics }: Props) {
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
      statistics(response.data.data.statistics)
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
        ? (ar ? 'تقويم هذه الرحلة غير متاح.' : 'This Journey calendar is unavailable.')
        : (ar ? 'تعذر تحميل التقويم.' : 'Could not load the calendar.')}</p>
      {![403, 404].includes(current.problem) && <button type="button" className="btn-tactile-white"
        onClick={() => setRetry(value => value + 1)}>{ar ? 'إعادة المحاولة' : 'Retry'}</button>}
    </div>}
    {calendar && <>
      <div className="calendar-weekdays" aria-hidden="true">{weekdays[Number(ar)].map(day => <span key={day}>{day}</span>)}</div>
      <div className="calendar-grid" role="group" aria-label={ar ? 'أيام الرحلة' : 'Journey days'}>
        {Array.from({ length: calendar.first_weekday }, (_, offset) => <span className="calendar-empty-cell" key={'blank-' + offset} aria-hidden="true" />)}
        {Array.from({ length: calendar.days_in_month }, (_, offset) => {
          const date = calendar.month + '-' + String(offset + 1).padStart(2, '0')
          const activity = dayList?.get(date)
          const unavailable = date < calendar.start_date || date > calendar.local_today
          const today = date === calendar.local_today
          const active = date === selected
          const label = formatActivityDate(date, ar) + ', ' + (unavailable
            ? (ar ? 'خارج فترة الرحلة' : 'outside the Journey period')
            : entryCount(activity?.entry_count ?? 0, ar)) + (activity?.has_private_entries ? (ar ? '، تتضمن سجلات خاصة' : ', includes private entries') : '')
          return <button type="button" key={date} data-date={date} disabled={unavailable} aria-label={label}
            aria-pressed={active} aria-current={today ? 'date' : undefined}
            className={'calendar-day' + (activity ? ' has-entries' : '') + (active ? ' is-selected' : '') + (today ? ' is-today' : '')
              + (activity?.has_private_entries ? ' includes-private' : '')}
            onClick={() => choose(date)}>
            <span className="calendar-day-number">{new Intl.NumberFormat(locale).format(offset + 1)}</span>
            {activity && <span className="calendar-day-count" aria-hidden="true">{activity.entry_count > 99 ? '99+' : activity.entry_count}</span>}
            {activity?.has_private_entries && <span className="calendar-day-lock" aria-hidden="true">{icon('lock')}</span>}
          </button>
        })}
      </div>
      <div className="calendar-selection" aria-live="polite">
        <h3>{selected ? formatActivityDate(selected, ar) : (ar ? 'اختر يومًا لعرض سجلاته' : 'Select a day to view its entries')}</h3>
        {selected && <div className="calendar-selection-actions">
          <p>{entryCount(dayList?.get(selected)?.entry_count ?? 0, ar)}</p>
          <a href="#entry-history">{ar ? 'عرض السجلات' : 'View entries'}</a>
          <button type="button" className="btn-tactile-white" onClick={() => choose('')}>{ar ? 'عرض كل الأيام' : 'Show all days'}</button>
        </div>}
      </div>
    </>}
  </section>
}
