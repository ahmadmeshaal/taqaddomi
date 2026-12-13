import { useEffect, useState } from 'react'
import { useAdminAuth } from '../auth/context'
import { useInspection } from '../content/data'
export type ReviewKind = 'reports' | 'appeals' | 'moderation-actions'
export type Row = Record<string, unknown> & { id: number; status: string; available_actions?: string[]; available_decisions?: string[] }
export const basePath = (kind: ReviewKind) => kind === 'moderation-actions' ? '/moderation/actions' : '/' + kind
export function actionState(row: Row) {
  if (row.revoked_at || row.status === 'revoked') return 'revoked'
  if (row.status === 'expired' || (typeof row.ends_at === 'string' && Date.parse(row.ends_at) <= Date.now())) return 'expired'
  if (typeof row.starts_at === 'string' && Date.parse(row.starts_at) > Date.now()) return 'scheduled'
  return row.status
}
export function useWorkspace(path: string) {
  const { state } = useAdminAuth()
  const [revision, setRevision] = useState(0), [visible, setVisible] = useState(!document.hidden)
  useEffect(() => {
    const refresh = () => { setRevision((n) => n + 1); setVisible(!document.hidden) }
    const hide = () => setVisible(false)
    window.addEventListener('focus', refresh); window.addEventListener('blur', hide)
    document.addEventListener('visibilitychange', refresh)
    // No evidence endpoint is polled. Metadata/detail revalidation discards the
    // entire inspected subtree, including any old response still in flight.
    const timer = window.setInterval(() => { if (!document.hidden) refresh() }, 30000)
    return () => { clearInterval(timer); window.removeEventListener('focus', refresh); window.removeEventListener('blur', hide); document.removeEventListener('visibilitychange', refresh) }
  }, [])
  const read = useInspection<Row>(path, {}, visible && state === 'authenticated', revision)
  return { ...read, revision, refresh: () => setRevision((n) => n + 1) }
}
export function reportTargetPermission(type: unknown) {
  return ({ user: 'users.warn', tracker: 'trackers.moderate', entry: 'entries.moderate', post: 'posts.moderate', comment: 'comments.moderate',
    message: 'reports.review', creator_profile: 'creators.view', product: 'marketplace.products.view', product_version: 'marketplace.products.view' } as Record<string, string>)[String(type)]
}
