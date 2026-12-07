export type BillingKind = 'plans' | 'subscriptions' | 'usage'
export type Row = Record<string, unknown> & { id: number; status?: string }
export const flags = ['advanced_analytics', 'progress_pdf_reports', 'advanced_customization'] as const
export const quotas = ['ai_progress_analysis', 'ai_writing', 'ai_recaps'] as const
export const features = ['progress_analysis', 'writing_assistant', 'weekly_recap', 'monthly_recap'] as const
export const periods = ['today', 'yesterday', 'this_week', 'last_week', 'last_7_days', 'last_30_days', 'last_90_days', 'this_month', 'last_month', 'this_year', 'custom']
export const slugs = ['free', 'premium-monthly', 'premium-yearly']
export const modelCatalog = (data?: Record<string, unknown>) => Array.isArray(data?.providers) ? (data.providers as Record<string, unknown>[]).filter((row) => row.identifier === 'gemini').flatMap((row) => Array.isArray(row.allowed_models) ? row.allowed_models.filter((value): value is string => typeof value === 'string' && /^gemini-[A-Za-z0-9._-]+$/.test(value)) : []) : []
export const billingPeriods: Record<string, string> = { free: 'none', 'premium-monthly': 'monthly', 'premium-yearly': 'yearly' }
export const settingsBounds: Record<string, [number, number]> = { timeout_seconds: [1, 120], retry_attempts: [0, 3], max_input_chars: [1, 100000], max_output_tokens: [1, 8192] }
export function limitsValid(value: unknown): value is Record<string, boolean | { limit: number; period: string }> {
  if (!value || typeof value !== 'object' || Array.isArray(value)) return false
  const limits = value as Record<string, unknown>
  return Object.keys(limits).length === 6 && flags.every((key) => typeof limits[key] === 'boolean') && quotas.every((key) => {
    const item = limits[key] as Record<string, unknown> | null
    return item && typeof item === 'object' && Object.keys(item).length === 2 && Number.isInteger(item.limit) && Number(item.limit) >= 0 && Number(item.limit) <= 100000 && item.period === 'month'
  })
}
export function validTerms(value: unknown, planId?: unknown): value is Record<string, unknown> {
  if (!value || typeof value !== 'object') return false
  const row = value as Record<string, unknown>, slug = String(row.slug)
  return row.schema === 1 && Object.keys(row).length === 8 && (planId === undefined || row.plan_id === planId) && slugs.includes(slug)
    && row.billing_period === billingPeriods[slug] && typeof row.name === 'string' && row.name.trim().length > 0 && typeof row.price === 'string'
    && /^\d{1,9}\.\d{3}$/.test(row.price) && row.currency === 'JOD' && limitsValid(row.feature_limits) && (slug !== 'free' || /^0+\.000$/.test(row.price))
}
export function amount(value: unknown, currency: unknown, unavailable: string, scale = 3) {
  return typeof value === 'string' && new RegExp('^\\d+\\.\\d{' + scale + '}$').test(value) && typeof currency === 'string' && /^[A-Z]{3}$/.test(currency) ? currency + ' ' + value : unavailable
}
