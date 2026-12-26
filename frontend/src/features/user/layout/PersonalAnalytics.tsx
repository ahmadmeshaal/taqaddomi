import { useEffect, useState, type FormEvent } from 'react'
import axios from 'axios'
import { Link } from 'react-router'
import { Bar, BarChart, CartesianGrid, ResponsiveContainer, Tooltip, XAxis, YAxis } from 'recharts'
import { profileApi } from '../profile/profile-api'
import { formatActivityDate } from '../trackers/journey-format'
import './personal-analytics.css'

type Totals = { entry_count: number; activity_days: number; duration_minutes: number; eligible_attempts: number }
type Metric = keyof Totals
type Change = { difference: number; percentage: number | null; state: 'comparable' | 'new_activity' | 'no_activity' }
type Selection = { range: string; from?: string; to?: string; type?: string; tracker_id?: number; interval: string; tracker_page: number }
type Report = {
  timezone: string; local_today: string
  period: { from: string; to: string; days: number }; previous_period: { from: string; to: string; days: number }
  statistics: Totals; previous_statistics: Totals; changes: Record<Metric, Change>
  timeline: (Totals & { from: string; to: string })[]
  habit_periods: Record<'day' | 'week' | 'month', { completed: number; failed: number; previous_completed: number; previous_failed: number }>
  trackers: { data: { id: number; title: string; type: string; statistics: Totals }[]; page: number; last_page: number; total: number }
  categories: { category: { id: number; name_en: string; name_ar: string } | null; statistics: Totals }[]
}
const labels: Record<Metric, [string, string]> = {
  entry_count: ['Recorded entries', 'السجلات المسجلة'], activity_days: ['Activity days', 'أيام النشاط'],
  duration_minutes: ['Recorded minutes', 'الدقائق المسجلة'], eligible_attempts: ['Eligible Habit attempts', 'محاولات العادات المؤهلة'],
}
const metrics = Object.keys(labels) as Metric[]
const units = { day: ['Days', 'أيام'], week: ['Weeks', 'أسابيع'], month: ['Months', 'أشهر'] }
const dateNumber = (value: string) => Date.parse(value + 'T00:00:00Z')

function changeLabel(change: Change, ar: boolean) {
  if (change.state === 'no_activity') return ar ? 'لا نشاط في الفترتين' : 'No activity in either period'
  if (change.state === 'new_activity') return ar ? 'نشاط جديد؛ كانت الفترة السابقة صفراً' : 'New activity; previous period was zero'
  const value = new Intl.NumberFormat(ar ? 'ar' : 'en', { signDisplay: 'exceptZero', maximumFractionDigits: 2 }).format(change.percentage!)
  return ar ? value + '٪ مقارنة بالفترة السابقة' : value + '% vs previous period'
}

export function PersonalAnalytics({ ar, revision }: { ar: boolean; revision: number }) {
  const [selection, setSelection] = useState<Selection>({ range: '30', interval: 'day', tracker_page: 1 })
  const [draftRange, setDraftRange] = useState('30')
  const [draftFrom, setDraftFrom] = useState('')
  const [draftTo, setDraftTo] = useState('')
  const [validation, setValidation] = useState(false)
  const [localToday, setLocalToday] = useState<string>()
  const [report, setReport] = useState<{ key: string; data?: Report; status?: number }>()
  const [retry, setRetry] = useState(0)
  const [chartMetric, setChartMetric] = useState<Metric>('entry_count')
  const key = JSON.stringify([selection, revision, retry])
  const current = report?.key === key ? report : undefined
  const data = current?.data
  const number = new Intl.NumberFormat(ar ? 'ar' : 'en')
  const day = (value: string) => formatActivityDate(value, ar)
  useEffect(() => {
    const controller = new AbortController()
    profileApi.get<{ data: Report }>('/analytics', { params: selection, signal: controller.signal }).then(response => {
      if (!controller.signal.aborted) {
        setReport({ key, data: response.data.data })
        setLocalToday(response.data.data.local_today)
      }
    }).catch(reason => {
      if (!controller.signal.aborted) setReport({ key, status: axios.isAxiosError(reason) ? reason.response?.status ?? 0 : 0 })
    })
    return () => controller.abort()
  }, [selection, key])

  function applyRange(event: FormEvent) {
    event.preventDefault()
    const length = (dateNumber(draftTo) - dateNumber(draftFrom)) / 86400000 + 1
    if (draftRange === 'custom' && (!Number.isFinite(length) || length < 1 || length > 90
      || draftFrom < '1900-01-01' || !localToday || draftTo > localToday)) {
      setValidation(true); return
    }
    setValidation(false)
    setSelection(previous => {
      const next = { ...previous, range: draftRange, tracker_page: 1,
        from: draftRange === 'custom' ? draftFrom : undefined, to: draftRange === 'custom' ? draftTo : undefined }
      return JSON.stringify(previous) === JSON.stringify(next) ? previous : next
    })
  }
  const changeFilter = (patch: Partial<Selection>) => setSelection(previous => {
    const next = { ...previous, ...patch, tracker_page: 1 }
    return JSON.stringify(previous) === JSON.stringify(next) ? previous : next
  })

  return <section id="personal-analytics" className="personal-analytics journey-ui" aria-labelledby="personal-analytics-title" aria-busy={!current}>
    <div className="details-panel">
      <div className="panel-heading"><h2 id="personal-analytics-title">{ar ? 'تحليلاتك الشخصية' : 'Personal analytics'}</h2></div>
      <p className="analytics-intro">{ar ? 'راجع ما سجلته، وقارنه بالفترة السابقة المساوية لها. متاحة لجميع الخطط.' : 'Review your recorded activity against the preceding equal-length period. Available on every plan.'}</p>
      <form className="analytics-controls" onSubmit={applyRange}>
        <label>{ar ? 'الفترة' : 'Date range'}<select aria-label={ar ? 'الفترة' : 'Date range'} value={draftRange} onChange={event => setDraftRange(event.target.value)}>
          {[7, 30, 90].map(days => <option key={days} value={days}>{ar ? 'آخر ' + days + ' يوماً' : 'Last ' + days + ' days'}</option>)}
          <option value="custom">{ar ? 'فترة مخصصة' : 'Custom range'}</option>
        </select></label>
        {draftRange === 'custom' && <>
          <label>{ar ? 'من' : 'From'}<input type="date" value={draftFrom} min="1900-01-01" max={localToday} required
            onChange={event => setDraftFrom(event.target.value)} aria-invalid={validation} aria-describedby={validation ? 'analytics-range-error' : undefined} /></label>
          <label>{ar ? 'إلى' : 'To'}<input type="date" value={draftTo} min={draftFrom || '1900-01-01'} max={localToday} required
            onChange={event => setDraftTo(event.target.value)} aria-invalid={validation} aria-describedby={validation ? 'analytics-range-error' : undefined} /></label>
        </>}
        <button className="btn-tactile-green" type="submit" disabled={draftRange === 'custom' && !localToday}>{ar ? 'تطبيق الفترة' : 'Apply range'}</button>
      </form>
      {validation && <p role="alert" id="analytics-range-error">{ar ? 'اختر من يوم إلى 90 يوماً، دون تواريخ مستقبلية حسب منطقة حسابك الزمنية.' : 'Choose 1–90 days, with no future dates in your account timezone.'}</p>}
      <div className="analytics-controls">
        <label>{ar ? 'نوع المتتبع' : 'Tracker type'}<select aria-label={ar ? 'نوع المتتبع' : 'Tracker type'} value={selection.type ?? ''} onChange={event => changeFilter({ type: event.target.value || undefined, tracker_id: undefined })}>
          <option value="">{ar ? 'الكل' : 'All trackers'}</option><option value="journey">{ar ? 'رحلات' : 'Journeys'}</option><option value="habit">{ar ? 'عادات' : 'Habits'}</option>
        </select></label>
        <label>{ar ? 'تجميع الرسم' : 'Chart interval'}<select aria-label={ar ? 'تجميع الرسم' : 'Chart interval'} value={selection.interval} onChange={event => changeFilter({ interval: event.target.value })}>
          {Object.entries(units).map(([unit, label]) => <option value={unit} key={unit}>{label[Number(ar)]}</option>)}
        </select></label>
        {selection.tracker_id && <button type="button" className="btn-tactile-white" onClick={() => changeFilter({ tracker_id: undefined })}>{ar ? 'إلغاء تصفية المتتبع' : 'Clear tracker filter'}</button>}
      </div>
      {!current ? <p role="status">{ar ? 'جارٍ تحميل تحليلاتك…' : 'Loading your analytics…'}</p>
        : current.status !== undefined ? <div role="alert">
          <p>{current.status === 401 ? (ar ? 'انتهت الجلسة. سجل الدخول مجدداً.' : 'Your session expired. Sign in again.')
            : current.status === 404 || current.status === 403 ? (ar ? 'هذه التحليلات غير متاحة.' : 'This analytics selection is unavailable.')
              : current.status === 422 ? (ar ? 'الفترة غير صالحة. راجع التواريخ المحددة.' : 'Invalid date range. Check the selected dates.')
                : (ar ? 'تعذّر تحميل تحليلاتك.' : 'Could not load your analytics.')}</p>
          {current.status === 401 ? <Link to="/login">{ar ? 'تسجيل الدخول' : 'Sign in'}</Link>
            : <button type="button" className="btn-tactile-white" onClick={() => setRetry(value => value + 1)}>{ar ? 'إعادة المحاولة' : 'Retry'}</button>}
        </div> : data && <>
          <p className="analytics-period" role="status">{day(data.period.from)} – {day(data.period.to)} · <bdi>{data.timezone}</bdi><br />
            {ar ? 'المقارنة:' : 'Compared with:'} {day(data.previous_period.from)} – {day(data.previous_period.to)}</p>
          {data.statistics.entry_count === 0 && <p className="analytics-empty">{ar ? 'لا سجلات في هذه الفترة. غيّر الفترة أو سجّل تقدمك عندما تكون مستعداً.' : 'No entries in this period. Change the range or record progress when you are ready.'}</p>}
          <dl className="analytics-metrics">
            {metrics.map(metric => <div key={metric} data-metric={metric}><dt>{labels[metric][Number(ar)]}</dt>
              <dd>{number.format(data.statistics[metric])}</dd><small>{changeLabel(data.changes[metric], ar)}</small>
              <small>{ar ? 'السابق: ' : 'Previous: '}{number.format(data.previous_statistics[metric])}</small></div>)}
          </dl>
          <p className="analytics-note">{ar ? 'تُحتسب السجلات والأيام والمدة حسب وقت التسجيل في منطقة حسابك الزمنية؛ تشمل السجلات المدخلة بأثر رجعي دون إصلاح سلاسل العادات.' : 'Entries, days and minutes use the logging date in your account timezone. Backdated entries count as recorded activity without repairing Habit streaks.'}</p>
          <div className="panel-heading analytics-chart-heading"><h3>{ar ? 'النشاط عبر الوقت' : 'Activity over time'}</h3>
            <label>{ar ? 'المقياس' : 'Chart metric'}<select aria-label={ar ? 'المقياس' : 'Chart metric'} value={chartMetric} onChange={event => setChartMetric(event.target.value as Metric)}>
              {metrics.map(metric => <option value={metric} key={metric}>{labels[metric][Number(ar)]}</option>)}
            </select></label></div>
          <div className="analytics-chart" role="img" aria-label={labels[chartMetric][Number(ar)] + (ar ? '؛ القيم في الجدول التالي' : '; values in the following data table')}>
            <ResponsiveContainer width="100%" height={230}>
              <BarChart data={data.timeline} margin={{ top: 10, right: 10, bottom: 8, left: 0 }} accessibilityLayer>
                <CartesianGrid vertical={false} stroke="var(--user-border)" />
                <XAxis dataKey="from" tickFormatter={value => new Intl.DateTimeFormat(ar ? 'ar' : 'en', { month: 'short', day: 'numeric', timeZone: 'UTC' }).format(new Date(value + 'T00:00:00Z'))} tick={{ fill: 'var(--user-muted)', fontSize: 11 }} reversed={ar} />
                <YAxis allowDecimals={false} orientation={ar ? 'right' : 'left'} width={40} tick={{ fill: 'var(--user-muted)', fontSize: 11 }} tickFormatter={value => number.format(value)} />
                <Tooltip labelFormatter={value => day(String(value))} formatter={value => [number.format(Number(value)), labels[chartMetric][Number(ar)]]}
                  contentStyle={{ background: 'var(--user-surface)', borderColor: 'var(--user-border)', color: 'var(--user-text)' }} />
                <Bar dataKey={chartMetric} fill="var(--user-accent-text)" radius={[3, 3, 0, 0]} isAnimationActive={false} />
              </BarChart>
            </ResponsiveContainer>
          </div>
          <details className="analytics-data"><summary>{ar ? 'عرض بيانات الرسم' : 'View chart data'}</summary>
            <div className="analytics-table-wrap"><table><caption>{ar ? 'قيم النشاط عبر الوقت' : 'Activity over time values'}</caption><thead><tr><th scope="col">{ar ? 'الفترة' : 'Period'}</th>{metrics.map(metric => <th scope="col" key={metric}>{labels[metric][Number(ar)]}</th>)}</tr></thead>
              <tbody>{data.timeline.map(row => <tr key={row.from}><th scope="row">{day(row.from)} – {day(row.to)}</th>{metrics.map(metric => <td key={metric}>{number.format(row[metric])}</td>)}</tr>)}</tbody></table></div>
          </details>
          <section className="analytics-section"><h3>{ar ? 'فترات العادات' : 'Habit scoring periods'}</h3>
            <p className="analytics-note">{ar ? 'حسب التاريخ الفعلي وآخر يوم في الفترة بمنطقة المتتبع الثابتة. تُستبعد الفترات المتخطاة وغير المجدولة وغير المحسومة؛ لا تُجمع الوحدات المختلفة.' : 'Assigned to the last effective day of each period in the fixed tracker timezone. Skipped, unscheduled and unresolved periods are excluded. Units are never combined.'}</p>
            <div className="analytics-table-wrap"><table><thead><tr><th scope="col">{ar ? 'الوحدة' : 'Unit'}</th><th scope="col">{ar ? 'مكتملة / سابقة' : 'Completed / previous'}</th><th scope="col">{ar ? 'غير مكتملة / سابقة' : 'Failed / previous'}</th></tr></thead>
              <tbody>{Object.entries(data.habit_periods).map(([unit, row]) => <tr key={unit}><th scope="row">{units[unit as keyof typeof units][Number(ar)]}</th><td><bdi dir="ltr">{number.format(row.completed)} / {number.format(row.previous_completed)}</bdi></td><td><bdi dir="ltr">{number.format(row.failed)} / {number.format(row.previous_failed)}</bdi></td></tr>)}</tbody></table></div>
          </section>
          <section className="analytics-section"><h3>{ar ? 'النشاط حسب المتتبع' : 'Activity by tracker'}</h3>
            {data.trackers.total === 0 ? <p>{ar ? 'لا متتبعات متاحة.' : 'No available trackers.'}</p> : <>
              <ul className="analytics-breakdown">{data.trackers.data.map(row => <li key={row.id}>
                <div><Link to={'/app/my-trackers/' + row.id}>{row.title}</Link><small>{row.type === 'habit' ? (ar ? 'عادة' : 'Habit') : (ar ? 'رحلة' : 'Journey')}</small></div>
                <span>{number.format(row.statistics.entry_count)} {ar ? 'سجل' : 'entries'} · {number.format(row.statistics.activity_days)} {ar ? 'يوم' : 'days'} · {number.format(row.statistics.duration_minutes)} {ar ? 'دقيقة' : 'min'}</span>
                {!selection.tracker_id && <button type="button" className="btn-tactile-white" onClick={() => changeFilter({ tracker_id: row.id })}>{ar ? 'تصفية' : 'Filter'}<span className="sr-only"> {row.title}</span></button>}
              </li>)}</ul>
              <nav className="analytics-pagination" aria-label={ar ? 'صفحات تحليلات المتتبعات' : 'Analytics tracker pages'}>
                <button type="button" className="btn-tactile-white" disabled={data.trackers.page <= 1} onClick={() => setSelection(value => ({ ...value, tracker_page: value.tracker_page - 1 }))}>{ar ? 'السابق' : 'Previous'}</button>
                <span>{number.format(data.trackers.page)} / {number.format(data.trackers.last_page)} · {number.format(data.trackers.total)} {ar ? 'متتبع' : 'trackers'}</span>
                <button type="button" className="btn-tactile-white" disabled={data.trackers.page >= data.trackers.last_page} onClick={() => setSelection(value => ({ ...value, tracker_page: value.tracker_page + 1 }))}>{ar ? 'التالي' : 'Next'}</button>
              </nav>
            </>}
          </section>
          <section className="analytics-section"><h3>{ar ? 'النشاط حسب التصنيف' : 'Activity by category'}</h3>
            <ul className="analytics-breakdown">{data.categories.map(row => <li key={row.category?.id ?? 0}>
              <strong>{row.category ? (ar ? row.category.name_ar : row.category.name_en) : (ar ? 'دون تصنيف' : 'Uncategorized')}</strong>
              <span>{number.format(row.statistics.entry_count)} {ar ? 'سجل' : 'entries'} · {number.format(row.statistics.activity_days)} {ar ? 'يوم' : 'days'} · {number.format(row.statistics.duration_minutes)} {ar ? 'دقيقة' : 'min'}</span>
            </li>)}</ul>
          </section>
        </>}
    </div>
  </section>
}
