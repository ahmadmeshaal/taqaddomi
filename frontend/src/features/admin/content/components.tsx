import type { ReactNode } from 'react'
import { Link } from 'react-router'
import { FileText } from 'lucide-react'
import { DataTable, EmptyState, ErrorState, LoadingState, StatusBadge } from '@/components/shared/admin-components'
import { Button } from '@/components/ui/button'
import { Fields } from '../management/shared'
import { usePreferences } from '@/providers/preferences-context'
import { contentMessages } from './messages'
import { contentError } from './data'
import type { Kind, RecordData } from './data'

export function Boundary<T>({ state, children }: { state: { loading: boolean; error?: unknown; data?: T; reload: () => void }; children: (data: T) => ReactNode }) {
  const { language } = usePreferences(), m = contentMessages(language)
  if (state.loading) return <LoadingState label={m.loading} />
  if (state.error) return <ErrorState message={contentError(state.error, language)} retryLabel={m.retry} retry={state.reload} />
  return state.data !== undefined ? children(state.data) : null
}
export function MetadataFields({ data, keys, labels: overrides = {} }: { data: Record<string, unknown>; keys: string[]; labels?: Record<string, string> }) {
  const { language } = usePreferences(), m = contentMessages(language)
  const labels: Record<string, string> = { ...m, content_access: m.access, user_id: m.owner, parent_id: m.parent, ...overrides }
  const enums = new Set(['type', 'status', 'visibility', 'content_access', 'moderation_status', 'post_type', 'comment_type', 'old_status', 'new_status', 'issuer_role', 'action_type', 'rule_type'])
  return <Fields literalStrings values={keys.filter((key) => Object.hasOwn(data, key)).map((key) => {
    const value = data[key]
    return [labels[key] ?? key, Array.isArray(value) ? value.join(', ') : enums.has(key) && typeof value === 'string' ? labels[value] ?? value : value]
  })} />
}
export function ContentTable({ kind, items }: { kind: Kind; items: RecordData[] }) {
  const { language } = usePreferences(), m = contentMessages(language)
  const label = (value: unknown) => typeof value === 'string' ? (m as Record<string, string>)[value] ?? value : m.unavailable
  return <DataTable caption={m[kind]} className="content-table [&_th]:whitespace-normal [&_td]:whitespace-normal [&_td]:break-words" columns={[
    { id: 'id', label: m.id }, { id: 'state', label: kind === 'entries' ? m.access : kind === 'comments' ? m.comment_type : kind === 'posts' ? m.post_type : m.status },
    { id: 'moderation', label: m.moderation_status }, { id: 'action', label: m.details },
  ]} rows={items.map((item) => ({ id: item.id, cells: {
    id: <bdi>#{item.id}</bdi>, state: <div className="grid gap-1 text-xs">{kind === 'entries' ? m.metadata_only : label(item.type ?? item.post_type ?? item.comment_type ?? item.status)}
      {Boolean(item.type || item.post_type) && <span>{label(item.status)}{item.is_archived === true ? ' · ' + m.is_archived : ''}</span>}
      {typeof item.post_id === 'number' && <bdi>{m.post_id}: {item.post_id}</bdi>}
    </div>,
    moderation: <StatusBadge tone={item.moderation_status === 'restricted' || item.effectively_restricted === true ? 'warning' : 'neutral'}>{item.moderation_status === 'restricted' || item.effectively_restricted === true ? m.restricted : m.unrestricted}</StatusBadge>,
    action: <Button variant="outline" size="sm" nativeButton={false} render={<Link to={'/admin/' + kind + '/' + item.id} />} aria-label={m.details + ' #' + item.id}><FileText size={14} aria-hidden="true" /><span className="sr-only sm:not-sr-only">{m.details}</span></Button>,
  } }))} empty={<EmptyState title={m.empty} description="" icon={<FileText />} />} />
}
