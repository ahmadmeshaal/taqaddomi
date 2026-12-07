import type { Account, ModerationAction } from './data'
import type { MutationSpec } from './MutationDialog'
import { managementMessages } from './messages'
import type { ManagementMessage } from './messages'

export const reasonField = { key: 'reason', label: 'reason' as const, min: 10, max: 1000 }

export function userAction(account: Account, action: 'warn' | 'suspend' | 'ban' | 'restore' | 'unban', language: string, restriction?: ModerationAction): MutationSpec {
  const m = managementMessages(language)
  const reverse = action === 'restore' || action === 'unban'
  return { title: m[action], target: '#' + account.id + ' ' + account.username,
    path: '/users/' + account.id + '/' + action, proof: action === 'ban' || action === 'unban', idempotent: true,
    body: reverse ? { moderation_action_id: restriction?.id } : {},
    restriction: reverse,
    fields: [{ ...reasonField, min: 8 }, ...(action === 'suspend' ? [{ key: 'duration_days', label: 'duration' as const, options: [1, 3, 7, 14, 30] }] : [])],
  }
}

export function administratorActions(account: Account, grants: ReadonlySet<string>, language: string): MutationSpec[] {
  const m = managementMessages(language)
  if (account.role !== 'admin') return []
  const items: MutationSpec[] = []
  const base = { target: '#' + account.id + ' ' + account.username, proof: true }
  if (grants.has('admins.update')) items.push({ ...base, title: m.edit, path: '/admins/' + account.id, method: 'patch',
    fields: [{ key: 'full_name', label: 'name', max: 80, initial: account.full_name }, { key: 'username', label: 'username', max: 24, initial: account.username }] })
  const operation = account.is_active ? 'deactivate' : 'reactivate'
  if (grants.has('admins.' + operation)) items.push({ ...base, title: m[operation], path: '/admins/' + account.id + '/' + operation, fields: [reasonField] })
  if (account.is_active && account.enrollment_status === 'pending_enrollment' && grants.has('admins.create')) {
    items.push({ ...base, title: m.resend, path: '/admins/' + account.id + '/invitation/resend', fields: [reasonField] })
  }
  return items
}

export function canReverse(action: ModerationAction, grants: ReadonlySet<string>, superAdmin: boolean) {
  if (action.status !== 'active' || action.revoked_at || (action.ends_at && Date.parse(action.ends_at) <= Date.now())) return false
  if (!superAdmin && action.administrator?.role !== 'admin') return false
  if (action.action_type === 'suspend_account') return grants.has('users.restore_temporary')
  return action.action_type === 'ban_account' && superAdmin && grants.has('users.restore_permanent')
}

export const activityFields: ManagementMessage[] = ['total_trackers', 'total_entries', 'active_trackers', 'completed_trackers',
  'archived_trackers', 'journey_trackers', 'habit_trackers', 'active_habit_trackers', 'entries_in_period',
  'published_posts', 'surviving_comments', 'accepted_followers', 'accepted_following']
