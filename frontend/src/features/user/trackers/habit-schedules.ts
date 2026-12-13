export type Schedule = {
  rule_type: 'daily' | 'weekdays' | 'frequency'
  weekdays?: number[] | null
  frequency_period?: 'week' | 'month' | null
  target_count?: number | null
  effective_from?: string
  effective_to?: string | null
}

export const days = [
  ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'],
  ['الأحد', 'الاثنين', 'الثلاثاء', 'الأربعاء', 'الخميس', 'الجمعة', 'السبت'],
]

export function scheduleFields(schedule: Schedule): Schedule {
  if (schedule.rule_type === 'weekdays') return { rule_type: 'weekdays', weekdays: [...(schedule.weekdays ?? [])].sort((a, b) => a - b) }
  if (schedule.rule_type === 'frequency') return { rule_type: 'frequency', frequency_period: schedule.frequency_period, target_count: schedule.target_count }
  return { rule_type: 'daily' }
}

export function describeSchedule(schedule: Schedule | null | undefined, ar: boolean) {
  if (!schedule) return ar ? 'لا يوجد جدول حالي' : 'No current schedule'
  if (schedule.rule_type === 'daily') return ar ? 'يوميًا' : 'Daily'
  if (schedule.rule_type === 'weekdays') {
    return new Intl.ListFormat(ar ? 'ar' : 'en').format((schedule.weekdays ?? []).map(day => days[Number(ar)][day]))
  }
  const count = schedule.target_count ?? 0
  const period = schedule.frequency_period === 'month' ? (ar ? 'شهريًا' : 'month') : (ar ? 'أسبوعيًا' : 'week')
  return ar ? new Intl.NumberFormat('ar').format(count) + ' · ' + period : count + (count === 1 ? ' time per ' : ' times per ') + period
}


const habitPeriodLabels = {
  completed: ['Completed', 'مكتمل'],
  in_progress: ['In progress', 'قيد التقدم'],
  failed: ['Target missed', 'لم يتحقق الهدف'],
  unscheduled: ['Unscheduled day', 'يوم غير مجدول'],
  skipped: ['Skipped period', 'فترة مستثناة'],
}

export type HabitPeriodStatus = keyof typeof habitPeriodLabels

export function habitPeriodStatus(status: HabitPeriodStatus, ar: boolean) {
  return habitPeriodLabels[status][Number(ar)]
}
