import { useQuery } from '@tanstack/react-query'
import api, { AdminApiError } from '../api/adminApi'
import { useAdminAuth } from '../auth/context'
import { managementError } from '../management/data'
import type { Params } from '../management/data'
import type { AdminPage } from '../api/adminApi'
import { contentMessages } from './messages'

export type Kind = 'trackers' | 'entries' | 'posts' | 'comments'
export type RecordData = Record<string, unknown> & { id: number; content_access: string; is_deleted?: boolean; type?: string; comment_type?: string; distribution_eligible?: boolean }
export type Action = { id: number; action_type: string; status: string; issuer_role: string | null; starts_at: string | null; ends_at: string | null; revoked_at: string | null }
export const isTracking = (kind: Kind) => kind === 'trackers' || kind === 'entries'
export function contentError(error: unknown, language: string) {
  const m = contentMessages(language)
  if (error instanceof AdminApiError) {
    if (error.status === 404) return m.notFound
    if (error.status === 409) return m.conflict
    if (error.status === 422) return m.validation
  }
  return managementError(error, language)
}
export function useContentList(kind: Kind, params: Params) {
  const { admin, permissions, state } = useAdminAuth()
  return useQuery({ queryKey: ['content-metadata', admin?.id, [...permissions].sort().join('|'), kind, params], enabled: state === 'authenticated',
    queryFn: async ({ signal }) => {
      const result = (await api.get<{ data: AdminPage<RecordData> }>('/' + kind, { params, signal })).data.data
      const keys = isTracking(kind) ? ['id', 'type', 'status', 'visibility', 'is_archived', 'moderation_status']
        : ['id', 'directly_restricted', 'effectively_restricted', 'created_at', 'post_id', 'comment_type', 'post_type', 'status']
      return { pagination: result.pagination, items: result.items.map((row) => ({ ...Object.fromEntries(keys.filter((key) => Object.hasOwn(row, key)).map((key) => [key, row[key]])), content_access: 'metadata_only' } as RecordData)) }
    } })
}

export { useInspection } from '../api/useInspection'

export function canReverse(action: Action, permissions: ReadonlySet<string>, superAdmin: boolean) {
  if (action.action_type !== 'restrict_distribution' || action.status !== 'active' || action.revoked_at
    || (action.starts_at && (!Number.isFinite(Date.parse(action.starts_at)) || Date.parse(action.starts_at) > Date.now()))
    || (action.ends_at && (!Number.isFinite(Date.parse(action.ends_at)) || Date.parse(action.ends_at) <= Date.now()))) return false
  return permissions.has('moderation.actions.reverse_temporary') && (action.issuer_role === 'admin'
    || (action.issuer_role === 'super_admin' && superAdmin && permissions.has('moderation.actions.reverse_permanent')))
}
