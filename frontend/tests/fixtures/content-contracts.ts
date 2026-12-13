// Synthetic shapes taken from TrackingManagementController, SocialManagementController
// and SocialManagementQueries. Backend privacy behavior is verified separately on SQLite.
export type Kind = 'trackers' | 'entries' | 'posts' | 'comments'
export const ids: Record<Kind, number> = { trackers: 100, entries: 200, posts: 300, comments: 400 }
export const publicDetail = {
  trackers: { id: 100, content_access: 'public_content', title: 'Public habit tracker', content: 'Public tracker description.', moderation_status: 'unrestricted', type: 'habit', status: 'active', visibility: 'shared', is_archived: false, start_date: '2026-12-01', timezone: 'Asia/Amman', category_id: 4 },
  entries: { id: 200, content_access: 'public_content', title: null, content: 'Public entry content.', moderation_status: 'unrestricted', activity_date: '2026-12-02', created_at: '2026-12-03T08:00:00.000000Z', streak_eligible: true },
  posts: { id: 300, content_access: 'public_content', content: 'Public post caption.', directly_restricted: false, effectively_restricted: false, distribution_eligible: true, post_type: 'entry_linked', status: 'published' },
  comments: { id: 400, content_access: 'public_content', content: 'Public root comment.', directly_restricted: false, effectively_restricted: false, distribution_eligible: true, is_deleted: false, comment_type: 'top_level' },
}
export function metadata(kind: Kind, id = ids[kind]) {
  const base = { id, content_access: 'metadata_only', content: null }
  if (kind === 'trackers') return { ...base, title: null, type: 'habit', status: 'active', visibility: 'shared', is_archived: false, moderation_status: 'unrestricted' }
  if (kind === 'entries') return { ...base, title: null, moderation_status: 'unrestricted' }
  return { ...base, created_at: '2026-12-03T08:00:00.000000Z', directly_restricted: false, effectively_restricted: false,
    ...(kind === 'posts' ? { post_type: 'entry_linked', status: 'published' } : { post_id: 300, comment_type: 'top_level' }) }
}
export const action = { id: 901, action_type: 'restrict_distribution', status: 'active', issuer_role: 'admin', starts_at: '2026-01-01T00:00:00Z', ends_at: null, revoked_at: null }
export const media = { id: 71, sort_order: 0, source_type: 'asset', asset: { id: 81, mime_type: 'image/jpeg', size_bytes: 1024, processing_status: 'ready' } }
export const lifecycle = { id: 51, old_status: 'active', new_status: 'completed', effective_date: '2026-12-03', occurred_at: '2026-12-03T08:00:00Z' }
export const rule = { id: 61, rule_type: 'daily', weekdays: null, frequency_period: null, target_count: 1, effective_from: '2026-12-01', effective_to: null, is_current: true }
export const reactions = { total_reactions: 6, distribution: [{ type: 'cheer', count: 2 }, { type: 'applaud', count: 1 }, { type: 'love', count: 1 }, { type: 'idea', count: 0 }, { type: 'sad', count: 1 }] }
export function statistics(kind: Kind) {
  const base = { total_retained: 24, created_during_period: 4, with_open_reports: 2, directly_restricted: 1, period: { created_from: '2026-11-08', created_to: '2026-12-07' } }
  return { ...base, ...(kind === 'trackers' ? { journey_trackers: 12, habit_trackers: 12, active_trackers: 14, completed_trackers: 6, archived_trackers: 4, retained_entries: 30 }
    : kind === 'entries' ? { journey_entries: 12, habit_entries: 12, entries_with_media: 3 }
      : { effectively_restricted_by_actions: 3, affected_by_inherited_actions: 2, ...(kind === 'posts' ? { standalone: 12, entry_linked: 12, published: 20, unpublished: 3, removed: 1, surviving_comments: 30, surviving_reactions: 6 }
        : { non_deleted: 23, deleted: 1, top_level: 12, replies: 12 }) }) }
}
