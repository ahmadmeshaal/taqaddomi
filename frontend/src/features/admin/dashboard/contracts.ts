import type { DashboardMessage } from './messages'

export const periods = ['today', 'yesterday', 'this_week', 'last_week', 'last_7_days', 'last_30_days', 'last_90_days', 'this_month', 'last_month', 'this_year', 'custom'] as const
export type Period = typeof periods[number]
export type Filters = { period: Period; from?: string; to?: string; granularity?: 'day' | 'week' | 'month' }
export type DashboardData = Record<string, unknown> & {
  period: { timezone: string; from: string; to: string; granularity: string };
  generated_at: string; is_partial_period: boolean;
}
type Metric = { label: DashboardMessage; path: string }
export type Module = {
  id: string; title: DashboardMessage; permissions: string[]; metrics: Metric[];
  chart: { title: DashboardMessage; path: string; values: { key: string; label: DashboardMessage }[] };
  distribution?: { title: DashboardMessage; path: string; label: string };
}

export const modules: Module[] = [
  { id: 'user-growth', title: 'userGrowth', permissions: ['dashboard.analytics.view'],
    metrics: [{ label: 'users', path: 'total' }, { label: 'registrations', path: 'new_registrations' }, { label: 'verifiedEmail', path: 'verified_email' }],
    chart: { title: 'registrations', path: 'series', values: [{ key: 'registrations', label: 'registrations' }] },
    distribution: { title: 'statuses', path: 'status_distribution', label: 'status' } },
  { id: 'progress-activity', title: 'progressActivity', permissions: ['dashboard.analytics.view'],
    metrics: [{ label: 'wapm', path: 'wapm.current_week' }, { label: 'entries', path: 'summary.entries_in_period' },
      { label: 'uniqueMakers', path: 'summary.unique_progress_makers_in_period' }, { label: 'averageEntries', path: 'summary.average_entries_per_progress_maker' }],
    chart: { title: 'entryTrend', path: 'entries_series', values: [{ key: 'journey_entries', label: 'journey' }, { key: 'habit_entries', label: 'habit' }] } },
  { id: 'trackers', title: 'trackers', permissions: ['dashboard.analytics.view'],
    metrics: [{ label: 'totalTrackers', path: 'summary.total_trackers' }, { label: 'activeTrackers', path: 'summary.active_trackers' }, { label: 'completions', path: 'summary.completion_events_in_period' }],
    chart: { title: 'creationTrend', path: 'creation_series', values: [{ key: 'count', label: 'count' }] },
    distribution: { title: 'category', path: 'category_distribution', label: 'name_en' } },
  { id: 'engagement', title: 'engagement', permissions: ['dashboard.analytics.view'],
    metrics: [{ label: 'posts', path: 'summary.published_posts' }, { label: 'comments', path: 'summary.comments_in_period' }, { label: 'reactions', path: 'summary.reactions_in_period' }],
    chart: { title: 'publications', path: 'series.posts', values: [{ key: 'count', label: 'posts' }] },
    distribution: { title: 'reactions', path: 'reaction_type_distribution', label: 'type' } },
  { id: 'moderation', title: 'moderation', permissions: ['reports.view'],
    metrics: [{ label: 'newReports', path: 'new_reports' }, { label: 'urgent_reports', path: 'urgent_reports' },
      { label: 'resolutionRate', path: 'resolution_rate' }, { label: 'resolutionHours', path: 'average_resolution_time_hours' }],
    chart: { title: 'reportTrend', path: 'series', values: [{ key: 'count', label: 'count' }] },
    distribution: { title: 'reasons', path: 'reason_distribution', label: 'reason' } },
  { id: 'creators', title: 'creators', permissions: ['dashboard.analytics.view', 'creators.view'],
    metrics: [{ label: 'activeCreators', path: 'summary.active_creators' }, { label: 'applications', path: 'applications.pending_applications' }, { label: 'approvalRate', path: 'summary.approval_rate' }],
    chart: { title: 'applicationTrend', path: 'application_series', values: [{ key: 'count', label: 'count' }] },
    distribution: { title: 'applications', path: 'application_status_distribution', label: 'status' } },
  { id: 'marketplace', title: 'marketplace', permissions: ['dashboard.analytics.view', 'marketplace.products.view', 'marketplace.purchases.view'],
    metrics: [{ label: 'products', path: 'products.published_products' }, { label: 'purchases', path: 'demo_commerce.completed_in_period' }, { label: 'versions', path: 'products.awaiting_review' }],
    chart: { title: 'purchaseTrend', path: 'demo_commerce.purchase_series', values: [{ key: 'count', label: 'count' }] },
    distribution: { title: 'types', path: 'product_type_distribution', label: 'type' } },
  { id: 'subscriptions', title: 'subscriptions', permissions: ['dashboard.analytics.view', 'plans.view', 'subscriptions.view'],
    metrics: [{ label: 'premium', path: 'summary.effective_premium_subscribers' }, { label: 'effectiveRecords', path: 'summary.effective_subscription_records' }, { label: 'demoRecords', path: 'summary.demo_subscription_records' }],
    chart: { title: 'activationTrend', path: 'activation_series', values: [{ key: 'count', label: 'count' }] },
    distribution: { title: 'plans', path: 'effective_plan_distribution', label: 'plan' } },
  { id: 'ai-usage', title: 'ai', permissions: ['dashboard.analytics.view', 'ai.analytics.view', 'ai.usage.view'],
    metrics: [{ label: 'requests', path: 'summary.requests_in_period' }, { label: 'failedRequests', path: 'summary.failed' },
      { label: 'inputTokens', path: 'summary.recorded_input_tokens' }, { label: 'outputTokens', path: 'summary.recorded_output_tokens' }, { label: 'costUnknown', path: 'summary.unknown_cost_requests' }],
    chart: { title: 'requestTrend', path: 'request_series', values: [{ key: 'count', label: 'requests' }, { key: 'failed', label: 'failedRequests' }] },
    distribution: { title: 'features', path: 'feature_distribution', label: 'feature' } },
]

export function valueAt(data: unknown, path: string): unknown {
  return path.split('.').reduce<unknown>((value, key) =>
    value !== null && typeof value === 'object' && !Array.isArray(value) ? (value as Record<string, unknown>)[key] : undefined, data)
}
export function numberValue(value: unknown): number | null {
  return typeof value === 'number' && Number.isFinite(value) ? value : null
}
export function records(value: unknown): Record<string, unknown>[] | null {
  if (!Array.isArray(value)) return null
  return value.filter((row) => row !== null && typeof row === 'object' && !Array.isArray(row))
}
export function canRead(module: Pick<Module, 'permissions'>, grants: ReadonlySet<string>) {
  return grants.has('dashboard.view') && module.permissions.every((permission) => grants.has(permission))
}
