import { useEffect, useRef, useState } from 'react'
import { profileApi, profileMutation } from '../profile/profile-api'
import { habitPeriodStatus, type HabitPeriodStatus } from './habit-schedules'

export type HabitPeriod = {
  unit: 'day' | 'week' | 'month'
  start: string
  end_exclusive: string
  effective_start: string
  effective_end_exclusive: string
  entries: number
  eligible_attempts: number
  required_attempts: number | null
  partial: boolean
  interrupted: boolean
  status: HabitPeriodStatus
}
export type HabitProgress = {
  state: 'active' | 'paused' | 'no_schedule'
  period: HabitPeriod | null
  streak: { unit: HabitPeriod['unit']; current: number; longest: number } | null
}

type Summary = HabitProgress & {
  can_check_in: boolean
  statistics?: { entry_count: number; eligible_attempts: number; activity_days: number; duration_minutes: number }
}


function formatStreak(value: number, unit: HabitPeriod['unit'], ar: boolean) {
  return new Intl.NumberFormat(ar ? 'ar' : 'en', { style: 'unit', unit, unitDisplay: 'long' }).format(value)
}
const currentPeriod = { day: ['Today', 'اليوم'], week: ['This week', 'هذا الأسبوع'], month: ['This month', 'هذا الشهر'] }
const icon = (value: string) => <span className="icon" aria-hidden="true">{value}</span>


export function HabitCardProgress({ progress, ar }: { progress: HabitProgress; ar: boolean }) {
  const { period, state, streak } = progress
  return <small className="habit-card-progress">
    {state === 'paused' ? (ar ? 'الحساب متوقف مؤقتًا' : 'Scoring paused')
      : period ? habitPeriodStatus(period.status, ar) : (ar ? 'لا يوجد جدول فعّال' : 'No effective schedule')}
    {state !== 'paused' && period?.required_attempts != null && <> · <bdi>{period.eligible_attempts} / {period.required_attempts}</bdi></>}
    {streak && <> · {ar ? 'السلسلة الحالية' : 'Current streak'} <bdi>{formatStreak(streak.current, streak.unit, ar)}</bdi></>}
  </small>
}

export function HabitCheckIn({ id, ar, onSaved, disabled, dashboard }: { id: number; ar: boolean; onSaved?: () => void; disabled?: boolean; dashboard?: boolean }) {
  const key = useRef<string | null>(null)
  const sending = useRef(false)
  const [state, setState] = useState<'idle' | 'saving' | 'saved' | 'failed'>('idle')
  async function checkIn() {
    if (sending.current) return
    sending.current = true
    key.current ??= crypto.randomUUID()
    setState('saving')
    try {
      await profileMutation('/trackers/' + id + '/check-in', {}, 'POST', 'json', undefined, key.current)
      key.current = null
      setState('saved')
      onSaved?.()
    } catch {
      setState('failed')
    } finally {
      sending.current = false
    }
  }

  return <div className="habit-check-in">
    <button type="button" className={(dashboard ? 'today-tracker-action' : 'tracker-status-button') + (state === 'saved' ? ' is-completed' : '')}
      disabled={disabled || state === 'saving'} onClick={() => void checkIn()}>
      {icon(state === 'saved' ? 'check_circle' : 'radio_button_unchecked')}
      {state === 'saving' ? (ar ? 'جارٍ التسجيل…' : 'Checking in…')
        : state === 'saved' ? (ar ? 'تسجيل محاولة أخرى' : 'Check in again') : (ar ? 'تسجيل محاولة' : 'Check in')}
    </button>
    {state === 'saved' && <small role="status">{ar ? 'تم تسجيل محاولة خاصة.' : 'Private check-in saved.'}</small>}
    {state === 'failed' && <small role="alert">{ar ? 'تعذر تسجيل المحاولة. حاول مجددًا.' : 'Could not save the check-in. Try again.'}</small>}
  </div>
}

export function HabitActivity({ id, ar, revision, changed }: { id: number; ar: boolean; revision: number; changed: () => void }) {
  const [result, setResult] = useState<{ revision: number; data?: Summary } | null>(null)
  const [retry, setRetry] = useState(0)
  useEffect(() => {
    const controller = new AbortController()
    profileApi.get<{ data: Summary }>('/trackers/' + id + '/habit-progress', { signal: controller.signal })
      .then(response => { if (!controller.signal.aborted) setResult({ revision, data: response.data.data }) })
      .catch(() => { if (!controller.signal.aborted) setResult({ revision }) })
    return () => controller.abort()
  }, [id, revision, retry])

  const pending = result?.revision !== revision
  const data = pending ? undefined : result?.data
  const period = data?.period
  const streak = data?.streak
  const language = Number(ar)
  const paused = data?.state === 'paused'
  return <section className="details-panel habit-progress-panel" aria-labelledby="habit-progress-title">
    <div className="panel-heading"><h2 id="habit-progress-title">{ar ? 'تقدّم العادة' : 'Habit progress'}</h2>{icon('event_available')}</div>
    {pending && <p role="status">{ar ? 'جارٍ تحميل التقدّم…' : 'Loading Habit progress…'}</p>}
    {!pending && !data && <div>
      <p role="alert">{ar ? 'تعذر تحميل تقدّم العادة.' : 'Could not load Habit progress.'}</p>
      <button type="button" className="btn-tactile-white" onClick={() => { setResult(null); setRetry(value => value + 1) }}>{ar ? 'إعادة المحاولة' : 'Retry'}</button>
    </div>}
    {paused && <p className="habit-state" role="status">{icon('pause_circle')}{ar ? 'التسجيل والحساب متوقفان مؤقتًا.' : 'Habit scoring is paused.'}</p>}
    {data?.state === 'no_schedule' && <p>{ar ? 'لا يوجد جدول فعّال لهذا اليوم.' : 'No schedule is effective today.'}</p>}
    {period && <div className="habit-period">
      <div><strong>{currentPeriod[period.unit][language]}</strong> · {habitPeriodStatus(period.status, ar)}</div>
      <p>{ar ? 'السجلات' : 'Recorded entries'} <bdi>{period.entries}</bdi></p>
      {period.required_attempts !== null && <label>
        {ar ? 'المحاولات المؤهلة' : 'Eligible attempts'} <bdi>{period.eligible_attempts} / {period.required_attempts}</bdi>
        <progress max={period.required_attempts} value={Math.min(period.eligible_attempts, period.required_attempts)} />
      </label>}
      {period.partial && <small>{ar ? 'فترة جزئية. الهدف الكامل ما زال مطلوبًا.' : 'Partial period. The full target applies.'}</small>}
    </div>}
    {streak && <div className="details-stats habit-streaks">
      <article className="detail-stat">{icon('local_fire_department')}<div><strong><bdi>{formatStreak(streak.current, streak.unit, ar)}</bdi></strong>
        <small>{ar ? 'السلسلة الحالية' : 'Current streak'}</small></div></article>
      <article className="detail-stat">{icon('emoji_events')}<div><strong><bdi>{formatStreak(streak.longest, streak.unit, ar)}</bdi></strong>
        <small>{ar ? 'أطول سلسلة' : 'Longest streak'}</small></div></article>
    </div>}
    {data?.statistics && <details className="calendar-selection habit-calendar-statistics">
      <summary>{ar ? 'إجمالي نشاط العادة' : 'All-time Habit activity'}</summary>
      <dl className="information-grid">
        <div><dt>{ar ? 'السجلات' : 'Recorded entries'}</dt><dd>{data.statistics.entry_count}</dd></div>
        <div><dt>{ar ? 'المحاولات المؤهلة' : 'Eligible attempts'}</dt><dd>{data.statistics.eligible_attempts}</dd></div>
        <div><dt>{ar ? 'أيام النشاط' : 'Activity days'}</dt><dd>{data.statistics.activity_days}</dd></div>
        <div><dt>{ar ? 'المدة المسجلة' : 'Recorded duration'}</dt><dd>{data.statistics.duration_minutes} {ar ? 'دقيقة' : 'min'}</dd></div>
      </dl>
    </details>}
    {(data?.can_check_in || (pending && result?.data?.can_check_in)) && <HabitCheckIn id={id} ar={ar} disabled={pending} onSaved={changed} />}
  </section>
}
