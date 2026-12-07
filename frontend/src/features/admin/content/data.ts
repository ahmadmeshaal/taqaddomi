import { useEffect, useState } from 'react'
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

// Inspection responses never enter TanStack Query or browser storage. A new key
// hides the old response immediately; cancellation/unmount discards the evidence.
export function useInspection<T>(path: string, params: Params, enabled = true, revision = 0) {
  const { admin, permissions } = useAdminAuth()
  const key = JSON.stringify([admin?.id, [...permissions].sort(), path, params, revision, enabled])
  const [result, setResult] = useState<{ key: string; data?: T; error?: unknown }>({ key: '' })
  const [retry, setRetry] = useState(0)
  useEffect(() => {
    if (!enabled) return
    const controller = new AbortController()
    let current = true
    api.get<{ data: T }>(path, { params: JSON.parse(JSON.stringify(params)), signal: controller.signal })
      .then((response) => { if (current) setResult({ key, data: response.data.data }) })
      .catch((error: unknown) => { if (current && !controller.signal.aborted) setResult({ key, error }) })
    return () => { current = false; controller.abort() }
    // key includes all request and authorization inputs.
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [key, retry])
  return { data: enabled && result.key === key ? result.data : undefined, error: enabled && result.key === key ? result.error : undefined,
    loading: enabled && result.key !== key, reload: () => { setResult({ key: '' }); setRetry((value) => value + 1) } }
}

export function canReverse(action: Action, permissions: ReadonlySet<string>, superAdmin: boolean) {
  if (action.action_type !== 'restrict_distribution' || action.status !== 'active' || action.revoked_at
    || (action.starts_at && (!Number.isFinite(Date.parse(action.starts_at)) || Date.parse(action.starts_at) > Date.now()))
    || (action.ends_at && (!Number.isFinite(Date.parse(action.ends_at)) || Date.parse(action.ends_at) <= Date.now()))) return false
  return permissions.has('moderation.actions.reverse_temporary') && (action.issuer_role === 'admin'
    || (action.issuer_role === 'super_admin' && superAdmin && permissions.has('moderation.actions.reverse_permanent')))
}
