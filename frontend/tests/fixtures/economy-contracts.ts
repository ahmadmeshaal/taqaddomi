// Synthetic safe DTOs derived from CreatorReadService and MarketplaceReadService.
// They are not captures of development data. Unexpected fields are privacy probes.
export const rows: Record<string, Record<string, unknown>> = {
  applications: { id: 101, user_id: 11, expertise: 'Habit education', status: 'pending', assigned_to_admin_id: 1, review_state: 'under_review', created_at: '2026-12-01T08:00:00Z', reviewed_at: null,
    account_eligible: true, experience: 'AUTHORIZED_APPLICATION_EXPERIENCE', evidence_available: true, available_decisions: ['reject', 'approve'] },
  creators: { id: 201, user_id: 11, expertise: 'Habit education', public_author_name: 'Synthetic author', status: 'active', approved_at: '2026-12-01T08:00:00Z', commercially_eligible: true, account_eligible: true },
  books: { id: 301, status: 'ready', creator_id: 201, title: 'A retained learning book', language: 'en', generation_state: 'ready', export_state: 'completed', revision: 3, exported_revision: 3,
    chapter_count: 2, product_count: 1, directly_restricted: false, active_restrictions: [] },
  products: { id: 401, status: 'unpublished', creator_id: 201, title: 'A learning edition', type: 'book', availability_candidate: false, active_restrictions: [] },
  versions: { id: 501, status: 'pending_review', product_id: 401, version_number: 2, price: '12.345', currency: 'USD', assigned_to_admin_id: 1, submitted_at: '2026-12-01T08:00:00Z', reviewed_at: null,
    title_snapshot: 'AUTHORIZED_EDITION_TITLE', description_snapshot: 'AUTHORIZED_EDITION_DESCRIPTION', file: { mime_type: 'application/pdf', size_bytes: 512, processing_status: 'ready' } },
  purchases: { id: 601, status: 'completed', product_version_id: 500, price_at_purchase: '999999999.123', currency: 'USD', is_demo: true, purchased_at: '2026-12-02T08:00:00Z', revoked_at: null },
}
export const stats: Record<string, Record<string, unknown>> = {
  applications: { total: 24, by_status: { pending: 20, approved: 3, rejected: 1 }, received_during_period: 24, under_review: 6, decisions_during_period: 4, average_decision_seconds: 240 },
  creators: { total: 24, by_status: { active: 20, suspended: 3, revoked: 1 }, commercially_eligible: 18, approved_during_period: 24 },
  books: { total: 24, by_status: { ready: 20, generating: 3, failed: 1 }, by_export_state: { completed: 16, pending: 8 }, directly_restricted: 2, associated_with_products: 12 },
  products: { total: 24, by_status: { published: 10, unpublished: 10, suspended: 4 }, by_type: { book: 20, guide: 2, template: 2 }, versions_by_status: { approved: 10, pending_review: 5 }, availability_candidates: 8, creator_ineligible: 2 },
  purchases: { total: 24, total_retained: 24, period_purchases: 24, completed_available: 20, demo_purchases: 24, by_status: { completed: 20, revoked: 4 }, real_payments_available: false,
    retained_values: [{ currency: 'USD', is_demo: true, purchase_count: 12, recorded_purchase_value: '11999999989.476', is_revenue: false }, { currency: 'JOD', is_demo: true, purchase_count: 12, recorded_purchase_value: '0.300', is_revenue: false }],
    completed_values: [{ currency: 'JOD', is_demo: true, purchase_count: 10, recorded_purchase_value: '0.100', is_revenue: false }] },
}
export const activity = { books: 2, book_states: { ready: 2 }, products: 1, published_products: 0, versions: 2, approved_versions: 1,
  demo_commerce: { is_simulated: true, retained_purchases: 4, completed_available_purchases: 3 }, real_revenue: null, payouts: null }
export const event = { id: 71, event: 'creator_application.reviewed', actor_id: 1, previous_status: 'pending', status: 'pending', occurred_at: '2026-12-01T08:00:00Z', target_type: 'product_version', target_id: 501, moderation_action_id: 901 }
export const restriction = { id: 901, issuer_role: 'super_admin', starts_at: '2026-12-01T08:00:00Z', ends_at: null }
