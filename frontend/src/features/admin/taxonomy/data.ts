import { AdminApiError } from '../api/adminApi'
import { managementError } from '../management/data'
import { taxonomyMessages } from './messages'

export type TaxonomyKind = 'categories' | 'tags'
export type TaxonomyItem = { id: number; name?: string; name_en?: string; name_ar?: string; icon?: string | null;
  slug: string; is_active: boolean; created_at: string; updated_at: string; trackers_count: number; interested_users_count?: number;
  active_trackers_count?: number; completed_trackers_count?: number; archived_trackers_count?: number; journey_trackers_count?: number; habit_trackers_count?: number }
export type Operation = { action: 'view' | 'create' | 'edit' | 'activate' | 'deactivate'; id?: number }
export function itemName(item: TaxonomyItem, language: string) { return item.name ?? (language === 'ar' ? item.name_ar : item.name_en) ?? item.slug }
export function taxonomyError(error: unknown, language: string) {
  const m = taxonomyMessages(language)
  if (error instanceof AdminApiError) {
    if (error.status === 404) return m.notFound
    if (error.status === 409) return m.conflict
    if (error.status === 422) return m.invalid
  }
  return managementError(error, language)
}
