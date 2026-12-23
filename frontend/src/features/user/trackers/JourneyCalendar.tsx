import { useEffect, useRef, useState, type KeyboardEvent } from 'react'
import axios from 'axios'
import { profileApi } from '../profile/profile-api'
import { entryCount, formatActivityDate } from './journey-format'

type Calendar = {
  month: string
  minimum_month: string
  maximum_month: string
  start_date: string
  local_today: string
  first_weekday: number
  days_in_month: number
  days: { date: string; entry_count: number }[]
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
  movedFrom: string
  changeMonth: (month: string) => void
  choose: (date: string) => void
}

export function JourneyCalendar({ id, ar, visitor, month, selected, revision, movedFrom, changeMonth, choose }: Props) {
  // After a move the displayed month is the destination. Recheck the source independently.
  const [remaining, setRemaining] = useState<{ date: string; count: number }>()
  useEffect(() => {
    if (!movedFrom || visitor) return
    const controller = new AbortController()
    profileApi.get<{ data: Calendar }>('/trackers/' + id + '/calendar', {
      params: { month: movedFrom.slice(0, 7) }, signal: controller.signal,
    }).then(({ data }) => {
      const count = data.data.days.find(day => day.date === movedFrom)?.entry_count ?? 0
      if (!controller.signal.aborted) setRemaining({ date: movedFrom, count })
    }).catch(() => { if (!controller.signal.aborted) setRemaining(undefined) })
    return () => controller.abort()
  }, [id, visitor, movedFrom, revision])

  const grid = useRef<HTMLDivElement>(null)
  const pendingFocus = useRef(false)
  const [cursor, setCursor] = useState('')
  const [result, setResult] = useState<{ key: string; data?: Calendar; problem?: number }>()
  const [retry, setRetry] = useState(0)
  const key = [id, visitor, month, revision, retry].join(':')
  useEffect(() => {
    const controller = new AbortController()
    profileApi.get<{ data: Calendar }>('/trackers/' + id + '/calendar', {
      params: { month, audience: visitor ? 'public' : undefined },
      signal: controller.signal,
    }).then(response => {
      if (controller.signal.aborted) return
      setResult({ key, data: response.data.data })
    }).catch(error => {
      if (controller.signal.aborted) return
      setResult({ key, problem: axios.isAxiosError(error) ? error.response?.status ?? 0 : 0 })
    })
    return () => controller.abort()
  }, [id, visitor, month, key])

  const current = result?.key === key ? result : undefined
  const calendar = current?.data
  const first = calendar && (calendar.start_date.startsWith(calendar.month) ? calendar.start_date : calendar.month + '-01')
  const last = calendar && (calendar.local_today.startsWith(calendar.month) ? calendar.local_today : calendar.month + '-' + calendar.days_in_month)
  const tabStop = [cursor, selected, calendar?.local_today].find(value => value && first && last && value >= first && value <= last) || first
  useEffect(() => {
    if (!current || !pendingFocus.current) return
    const target = grid.current?.querySelector<HTMLButtonElement>('button[tabindex="0"]')
    if (document.activeElement === document.body || document.activeElement?.closest('.calendar-panel')) target?.focus()
    pendingFocus.current = false
  }, [current])

  function move(date: string) {
    if (!calendar || date < calendar.start_date || date > calendar.local_today) return
    setCursor(date)
    if (!date.startsWith(calendar.month)) {
      pendingFocus.current = true
      changeMonth(date.slice(0, 7))
    } else {
      grid.current?.querySelector<HTMLButtonElement>('[data-date="' + date + '"]')?.focus()
    }
  }

  function previousMonth() {
    if (!calendar) return
    const previous = monthDate(calendar.month)
    previous.setUTCDate(0)
    move(previous.toISOString().slice(0, 10))
  }

  function navigate(event: KeyboardEvent, date: string) {
    if (!calendar) return
    const day = new Date(date + 'T00:00:00Z')
    const offsets: Record<string, number> = {
      ArrowLeft: ar ? 1 : -1, ArrowRight: ar ? -1 : 1, ArrowUp: -7, ArrowDown: 7,
      Home: -day.getUTCDay(), End: 6 - day.getUTCDay(),
    }
    if (event.key === 'PageUp' || event.key === 'PageDown') {
      const delta = event.key === 'PageUp' ? -1 : 1
      const next = monthDate(adjacentMonth(calendar.month, delta))
      next.setUTCMonth(next.getUTCMonth() + 1, 0)
      day.setUTCMonth(day.getUTCMonth() + delta, Math.min(day.getUTCDate(), next.getUTCDate()))
    } else if (Object.hasOwn(offsets, event.key)) {
      day.setUTCDate(day.getUTCDate() + offsets[event.key])
    } else return
    event.preventDefault()
    const target = day.toISOString().slice(0, 10)
    move(target < calendar.start_date ? calendar.start_date : target > calendar.local_today ? calendar.local_today : target)
  }

  const locale = ar ? 'ar' : 'en'
  const numbers = new Intl.NumberFormat(locale)
  const monthLabel = calendar
    ? new Intl.DateTimeFormat(locale, { month: 'long', year: 'numeric', timeZone: 'UTC', calendar: 'gregory' }).format(monthDate(calendar.month))
    : ''
  const dayList = calendar ? new Map(calendar.days.map(day => [day.date, day])) : null
  return <section className="details-panel calendar-panel" aria-labelledby="journey-calendar-heading" aria-busy={!current}>
    <div className="panel-heading calendar-heading">
      <div><span className="panel-eyebrow">{ar ? 'النشاط اليومي' : 'DAILY ACTIVITY'}</span>
        <h2 id="journey-calendar-heading">{ar ? 'تقويم النشاط' : 'Activity Calendar'}</h2></div>
      <div className="calendar-month-controls">
        <button type="button" className="btn-tactile-white calendar-today" disabled={!calendar}
          onClick={() => { if (calendar) { move(calendar.local_today); choose(calendar.local_today) } }}>{ar ? 'اليوم' : 'Today'}</button>
        <button type="button" className="calendar-nav-button" aria-label={ar ? 'الشهر السابق' : 'Previous month'}
          disabled={!calendar || calendar.month <= calendar.minimum_month}
          onClick={previousMonth}>{icon(ar ? 'chevron_right' : 'chevron_left')}</button>
        <strong aria-live="polite">{monthLabel || (ar ? 'الشهر' : 'Month')}</strong>
        <button type="button" className="calendar-nav-button" aria-label={ar ? 'الشهر التالي' : 'Next month'}
          disabled={!calendar || calendar.month >= calendar.maximum_month}
          onClick={() => calendar && move(adjacentMonth(calendar.month, 1) + '-01')}>{icon(ar ? 'chevron_left' : 'chevron_right')}</button>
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
      <div ref={grid} className="calendar-grid" role="group" aria-label={ar ? 'أيام الرحلة' : 'Journey days'}>
        {Array.from({ length: calendar.first_weekday }, (_, offset) => <span className="calendar-empty-cell" key={'blank-' + offset} aria-hidden="true" />)}
        {Array.from({ length: calendar.days_in_month }, (_, offset) => {
          const date = calendar.month + '-' + String(offset + 1).padStart(2, '0')
          const activity = dayList?.get(date)
          const unavailable = date < calendar.start_date || date > calendar.local_today
          const today = date === calendar.local_today
          const active = date === selected
          const label = formatActivityDate(date, ar) + ', ' + (unavailable
            ? (ar ? 'خارج فترة الرحلة' : 'outside the Journey period')
            : entryCount(activity?.entry_count ?? 0, ar)) + (today ? (ar ? '، اليوم' : ', today') : '')
          return <button type="button" key={date} data-date={date} disabled={unavailable} aria-label={label}
            aria-pressed={active} aria-current={today ? 'date' : undefined}
            className={'calendar-day' + (activity ? ' has-entries' : '') + (active ? ' is-selected' : '') + (today ? ' is-today' : '')}
            tabIndex={date === tabStop ? 0 : -1} onKeyDown={event => navigate(event, date)}
            onClick={() => { setCursor(date); choose(date) }}>
            <span className="calendar-day-number">{numbers.format(offset + 1)}</span>
            {activity && <span className="calendar-day-count" aria-hidden="true">{activity.entry_count > 99 ? '99+' : numbers.format(activity.entry_count)}</span>}
          </button>
        })}
      </div>
      <div className="calendar-selection" aria-live="polite">
        {remaining && remaining.date === movedFrom && !visitor && month !== movedFrom.slice(0, 7) &&
          <p>{ar ? 'بعد النقل من ' : 'After moving from '}{formatActivityDate(movedFrom, ar)} · {entryCount(remaining.count, ar)}</p>}
        <h3>{selected ? formatActivityDate(selected, ar) : (ar ? 'اختر يومًا لعرض سجلاته' : 'Select a day to view its entries')}</h3>
        {selected && <div className="calendar-selection-actions">
          <p>{entryCount(dayList?.get(selected)?.entry_count ?? 0, ar)}</p>
          <a href="#entry-history">{ar ? 'عرض السجلات' : 'View entries'}</a>
          <button type="button" className="btn-tactile-white" onClick={() => { move(selected); choose('') }}>{ar ? 'عرض كل الأيام' : 'Show all days'}</button>
        </div>}
      </div>
    </>}
  </section>
}
