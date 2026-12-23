export type Journey = {
  id: number
  title: string
  type: string
  status: string
  owner: boolean
  archived: boolean
  start_date: string
  local_today: string
  day: number | null
  can_share_entries: boolean
  description: string | null
  visibility: string
  target_date: string | null
  category: Category | null
  tags: Tag[]
}

export type Category = { id: number; name_en: string; name_ar: string; icon?: string | null }
export type Tag = { id: number; name: string }

export type ListedJourney = Journey & {
  entry_count: number | null
  last_activity_date: string | null
  can_add_entry: boolean
}

export function canAddEntry(journey: ListedJourney) {
  return journey.type === 'journey' && journey.owner && !journey.archived &&
    journey.status === 'active' && journey.can_add_entry
}
