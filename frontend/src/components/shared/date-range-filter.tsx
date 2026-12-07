import { useId, useState } from 'react'
import { ChevronLeft, ChevronRight, X } from 'lucide-react'
import { Button } from '@/components/ui/button'

function iso(date: Date) { return date.toISOString().slice(0, 10) }
function date(value: string) { return new Date(value + 'T12:00:00Z') }
function shift(value: string, days: number) { const result = date(value); result.setUTCDate(result.getUTCDate() + days); return iso(result) }

export function DateRangeFilter({ from, to, language, labels, apply }: {
  from: string; to: string; language: string;
  labels: { from: string; to: string; apply: string; reset: string; previousMonth: string; nextMonth: string; removeFilter: string };
  apply: (from: string, to: string) => void
}) {
  const id = useId()
  const [today] = useState(() => {
    const now = new Date()
    return `${now.getFullYear()}-${String(now.getMonth() + 1).padStart(2, '0')}-${String(now.getDate()).padStart(2, '0')}`
  })
  const [start, setStart] = useState(from)
  const [end, setEnd] = useState(to)
  const [endpoint, setEndpoint] = useState<'from' | 'to'>('from')
  const [month, setMonth] = useState((from || to || today).slice(0, 7) + '-01')
  const [focused, setFocused] = useState(from || to || today)
  const cursor = date(month)
  const offset = cursor.getUTCDay()
  const days = new Date(Date.UTC(cursor.getUTCFullYear(), cursor.getUTCMonth() + 1, 0)).getUTCDate()
  const monthLabel = new Intl.DateTimeFormat(language, { month: 'long', year: 'numeric', timeZone: 'UTC' }).format(cursor)
  const fullDate = (value: string) => new Intl.DateTimeFormat(language, { weekday: 'long', year: 'numeric', month: 'long', day: 'numeric', timeZone: 'UTC' }).format(date(value))
  function moveMonth(amount: number) { const next = date(month); next.setUTCMonth(next.getUTCMonth() + amount); setMonth(iso(next)) }
  function focusDay(value: string) {
    setMonth(value.slice(0, 7) + '-01'); setFocused(value)
    requestAnimationFrame(() => document.getElementById(id + value)?.focus())
  }
  return <div className="grid gap-3 p-2">
    <div className="grid grid-cols-2 gap-2">
      {(['from', 'to'] as const).map((key) => <div className={'flex min-w-0 items-center rounded-lg border ' + (endpoint === key ? 'border-primary bg-primary/5' : '')} key={key}>
        <Button variant="ghost" className="h-auto min-h-12 min-w-0 flex-1 flex-col gap-0.5 px-2 py-1.5 text-xs" aria-pressed={endpoint === key}
          onClick={() => { setEndpoint(key); const value = key === 'from' ? start : end; if (value) { setMonth(value.slice(0, 7) + '-01'); setFocused(value) } }}>
          <span className="text-muted-foreground">{labels[key]}</span><bdi>{(key === 'from' ? start : end) || '—'}</bdi>
        </Button>
        {(key === 'from' ? start : end) && <Button size="icon-xs" variant="ghost" aria-label={labels.removeFilter + ': ' + labels[key]} onClick={() => key === 'from' ? setStart('') : setEnd('')}><X size={12} /></Button>}
      </div>)}
    </div>
    <div className="flex items-center justify-between"><Button size="icon-sm" variant="ghost" aria-label={labels.previousMonth} onClick={() => moveMonth(-1)}><ChevronLeft className="rtl:rotate-180" /></Button>
      <p id={id + '-month'} aria-live="polite" className="text-sm font-medium">{monthLabel}</p>
      <Button size="icon-sm" variant="ghost" aria-label={labels.nextMonth} onClick={() => moveMonth(1)}><ChevronRight className="rtl:rotate-180" /></Button>
    </div>
    <div role="grid" aria-multiselectable="true" aria-labelledby={id + '-month'} className="grid gap-1" onKeyDown={(event) => {
      const target = event.target as HTMLButtonElement
      const value = target.dataset.date
      if (!value) return
      const direction = language === 'ar' ? -1 : 1
      const movement: Record<string, number> = { ArrowRight: direction, ArrowLeft: -direction, ArrowDown: 7, ArrowUp: -7, Home: -date(value).getUTCDay(), End: 6 - date(value).getUTCDay() }
      if (event.key in movement) { event.preventDefault(); focusDay(shift(value, movement[event.key])) }
      if (event.key === 'PageUp' || event.key === 'PageDown') {
        event.preventDefault(); const next = date(value); next.setUTCDate(1); next.setUTCMonth(next.getUTCMonth() + (event.key === 'PageUp' ? -1 : 1)); focusDay(iso(next))
      }
    }}>
      <div role="row" className="grid grid-cols-7">{Array.from({ length: 7 }, (_, day) => <span role="columnheader" aria-label={new Intl.DateTimeFormat(language, { weekday: 'long', timeZone: 'UTC' }).format(date(shift('2026-12-06', day)))} className="py-1 text-center text-xs text-muted-foreground" key={day}>
        {new Intl.DateTimeFormat(language, { weekday: 'narrow', timeZone: 'UTC' }).format(date(shift('2026-12-06', day)))}
      </span>)}</div>
      {Array.from({ length: Math.ceil((offset + days) / 7) }, (_, week) => <div role="row" className="grid grid-cols-7" key={week}>
        {Array.from({ length: 7 }, (_, day) => {
          const number = week * 7 + day - offset + 1
          if (number < 1 || number > days) return <span role="gridcell" key={day} />
          const value = month.slice(0, 8) + String(number).padStart(2, '0')
          const selected = value === start || value === end
          return <span role="gridcell" aria-selected={selected || Boolean(start && end && value > start && value < end)} key={day}><button type="button" id={id + value} data-date={value} aria-label={fullDate(value)}
            aria-current={value === today ? 'date' : undefined} tabIndex={value === (focused.startsWith(month.slice(0, 7)) ? focused : month) ? 0 : -1}
            className={'h-9 w-full rounded-md text-sm outline-none hover:bg-accent focus-visible:ring-2 focus-visible:ring-ring ' + (selected ? 'bg-primary text-primary-foreground' : start && end && value > start && value < end ? 'bg-primary/10' : '')}
            onFocus={() => setFocused(value)} onClick={() => {
              if (endpoint === 'from') { setStart(value); if (end && value > end) setEnd(''); setEndpoint('to') }
              else if (start && value < start) { setStart(value); setEnd(''); setEndpoint('to') } else setEnd(value)
            }}>{number.toLocaleString(language)}</button></span>
        })}
      </div>)}
    </div>
    <div className="flex justify-end gap-2 border-t pt-3"><Button variant="ghost" size="sm" onClick={() => apply('', '')}>{labels.reset}</Button><Button size="sm" onClick={() => apply(start, end)}>{labels.apply}</Button></div>
  </div>
}
