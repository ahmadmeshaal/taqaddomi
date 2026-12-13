import { useQuery } from '@tanstack/react-query'
import { useAdminAuth } from '../auth/context'
import api, { AdminApiError } from '../api/adminApi'
import { managementMessages } from './messages'
import type { ManagementMessage } from './messages'

export type Account = { id: number; full_name: string; username: string; account_status?: string; effective_account_status?: string;
  account_visibility?: string; email_verified?: boolean; registered_at?: string; email?: string; role?: string;
  is_active?: boolean; enrollment_status?: string; two_factor_enabled?: boolean; created_at?: string; last_login_at?: string | null }
export type ModerationAction = { id: number; action_type: string; status: string; reason: string; revocation_reason?: string;
  starts_at: string | null; ends_at: string | null; revoked_at: string | null; administrator: { id: number; role: string } | null; report_id?: number | null }
export type Detail = { account: Account; moderation_summary?: { active_restriction: boolean; restriction_type: string | null; restriction_ends_at: string | null };
  enrollment?: { state: string; two_factor_enabled: boolean; invitation_status: string | null; invitation_expires_at: string | null };
  security_summary?: { recovery_required: boolean; security_events_count: number };
  session_summary?: { active_sessions_count: number }; activity_summary?: { audit_events_count: number };
  creator_summary?: { status: string } | null; subscription_summary?: { effective_records: number; premium_eligible: boolean } }
export type Params = Record<string, string | number | undefined>
export function statusTone(status: string | undefined): 'neutral' | 'success' | 'warning' | 'error' {
  if (status === 'active') return 'success'
  if (status === 'banned' || status === 'inactive' || status === 'deactivated') return 'error'
  if (status === 'suspended' || status === 'recovery_required' || status === 'pending_enrollment') return 'warning'
  return 'neutral'
}

export function useManagementQuery<T>(path: string, params: Params = {}, enabled = true, fresh = false) {
  const { admin, permissions, state } = useAdminAuth()
  return useQuery({
    queryKey: ['management', admin?.id, [...permissions].sort().join('|'), path, params],
    enabled: enabled && state === 'authenticated',
    refetchOnMount: fresh ? 'always' : undefined,
    queryFn: async ({ signal }) => (await api.get<{ success: boolean; data: T }>(path, { params, signal })).data.data,
  })
}
export function managementError(error: unknown, language: string): string {
  const m = managementMessages(language)
  if (!(error instanceof AdminApiError)) return m.failed
  if (error.status === 409) return m.conflict
  if (error.status === 403) return m.forbidden
  if (error.status === 429) return m.throttled
  if (error.status === 419) return m.csrf
  if (error.code === 'INVALID_ENROLLMENT_INVITATION') return m.invalidInvitation
  if (error.status === 422) {
    const labels: Record<string, ManagementMessage> = { reason: 'reason', full_name: 'name', username: 'username', email: 'email',
      duration_days: 'duration', moderation_action_id: 'actionId', password: 'password', password_confirmation: 'passwordConfirmation', identity: 'username', code: 'code' }
    const fields = Object.keys(error.fields ?? {}).filter((key) => key in labels).map((key) => m[labels[key]])
    return m.validation + (fields.length ? ' ' + fields.join(', ') : '')
  }
  return m.failed
}
export function labelValue(value: unknown, language: string) {
  const m = managementMessages(language)
  if (typeof value === 'boolean') return value ? m.yes : m.no
  if (typeof value === 'number') return value.toLocaleString(language)
  if (typeof value !== 'string' || !value) return m.unavailable
  return Object.hasOwn(m, value) ? m[value as ManagementMessage] : value
}
