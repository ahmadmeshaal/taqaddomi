import type { ReactNode } from 'react'

const labels = [
  ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'],
  ['أحد', 'اثن', 'ثلا', 'أرب', 'خمي', 'جمع', 'سبت'],
]
const icon = (value: string) => <span className="icon" aria-hidden="true">{value}</span>

type MonthBounds = { month: string; minimum_month: string; maximum_month: string }

export function CalendarMonthControls({ calendar, ar, changeMonth, pending }: {
  calendar?: MonthBounds; ar: boolean; changeMonth: (month: string) => void; pending?: boolean
}) {
  const date = calendar && new Date(calendar.month + '-01T00:00:00Z')
  const monthLabel = date && new Intl.DateTimeFormat(ar ? 'ar' : 'en', { month: 'long', year: 'numeric', timeZone: 'UTC', calendar: 'gregory' }).format(date)
  function navigate(delta: number) {
    if (!date || pending) return
    const next = new Date(date)
    next.setUTCMonth(next.getUTCMonth() + delta)
    changeMonth(next.toISOString().slice(0, 7))
  }
  return <div className="calendar-month-controls">
    <button type="button" className="calendar-nav-button" aria-label={ar ? 'الشهر السابق' : 'Previous month'}
      disabled={pending || !calendar || calendar.month <= calendar.minimum_month} onClick={() => navigate(-1)}>{icon(ar ? 'chevron_right' : 'chevron_left')}</button>
    <strong aria-live="polite">{monthLabel || (ar ? 'الشهر' : 'Month')}</strong>
    <button type="button" className="calendar-nav-button" aria-label={ar ? 'الشهر التالي' : 'Next month'}
      disabled={pending || !calendar || calendar.month >= calendar.maximum_month} onClick={() => navigate(1)}>{icon(ar ? 'chevron_left' : 'chevron_right')}</button>
  </div>
}

export function ActivityCalendarGrid({ ar, firstWeekday, label, children }: {
  ar: boolean; firstWeekday: number; label: string; children: ReactNode
}) {
  return <>
    <div className="calendar-weekdays" aria-hidden="true">{labels[Number(ar)].map(day => <span key={day}>{day}</span>)}</div>
    <div className="calendar-grid" role="group" aria-label={label}>
      {Array.from({ length: firstWeekday }, (_, offset) => <span className="calendar-empty-cell" key={'blank-' + offset} aria-hidden="true" />)}
      {children}
    </div>
  </>
}

export function ActivityCalendarDay({ date, state, disabled, label, active, today, ar, count = 0, indicator, privateActivity, choose }: {
  date: string; state?: string; disabled?: boolean; label: string; active: boolean; today: boolean; ar: boolean
  count?: number; indicator?: string; privateActivity?: boolean; choose: (date: string) => void
}) {
  return <button type="button" data-date={date} data-state={state} disabled={disabled} aria-label={label}
    aria-pressed={active} aria-current={today ? 'date' : undefined}
    className={'calendar-day' + (count > 0 ? ' has-entries' : '') + (active ? ' is-selected' : '') + (today ? ' is-today' : '')
      + (privateActivity ? ' includes-private' : '')}
    onClick={() => choose(date)}>
    <span className="calendar-day-number">{new Intl.NumberFormat(ar ? 'ar' : 'en').format(Number(date.slice(-2)))}</span>
    {count > 0 && <span className="calendar-day-count" aria-hidden="true">{count > 99 ? '99+' : count}</span>}
    {indicator && <span className="habit-day-status" aria-hidden="true">{icon(indicator)}</span>}
    {privateActivity && <span className="calendar-day-lock" aria-hidden="true">{icon('lock')}</span>}
  </button>
}
