// Synthetic values shaped from TaxonomyController::handle and TaxonomyManagement::serialize.
// These are contract fixtures, not captured live development responses.
export const category = { id: 11, name_en: 'Programming', name_ar: 'البرمجة', icon: 'code', slug: 'programming', is_active: true,
  created_at: '2026-12-07T08:00:00.000000Z', updated_at: '2026-12-07T08:00:00.000000Z', trackers_count: 12, interested_users_count: 4 }
export const tag = { id: 21, name: 'Daily Practice', slug: 'daily-practice', is_active: true,
  created_at: '2026-12-07T08:00:00.000000Z', updated_at: '2026-12-07T08:00:00.000000Z', trackers_count: 5 }
export function distribution(total: number) {
  const archived = Math.floor(total / 5), completed = Math.floor(total / 4), habit = Math.floor(total / 3)
  return { active_trackers_count: total - archived - completed, completed_trackers_count: completed, archived_trackers_count: archived, journey_trackers_count: total - habit, habit_trackers_count: habit }
}

export function categoryStatistics(items: typeof category[]) {
  return { total_categories: items.length, active_categories: items.filter((item) => item.is_active).length, inactive_categories: items.filter((item) => !item.is_active).length,
    categories_with_trackers: items.filter((item) => item.trackers_count > 0).length, categories_without_trackers: items.filter((item) => !item.trackers_count).length,
    categories_with_interests: items.filter((item) => item.interested_users_count > 0).length, categories_without_interests: items.filter((item) => !item.interested_users_count).length,
    categorized_trackers: items.reduce((sum, item) => sum + item.trackers_count, 0), uncategorized_trackers: 2,
    top_categories_by_trackers: [...items].sort((a, b) => b.trackers_count - a.trackers_count || a.id - b.id).slice(0, 10),
    top_categories_by_interests: [...items].sort((a, b) => b.interested_users_count - a.interested_users_count || a.id - b.id).slice(0, 10) }
}
export function tagStatistics(items: typeof tag[]) {
  return { total_tags: items.length, active_tags: items.filter((item) => item.is_active).length, inactive_tags: items.filter((item) => !item.is_active).length,
    used_tags: items.filter((item) => item.trackers_count > 0).length, unused_tags: items.filter((item) => !item.trackers_count).length,
    tracker_tag_associations: 5, tagged_trackers: 5, untagged_trackers: 9, average_tags_per_tagged_tracker: 1,
    most_used_tags: [...items].sort((a, b) => b.trackers_count - a.trackers_count || a.id - b.id).slice(0, 10) }
}
