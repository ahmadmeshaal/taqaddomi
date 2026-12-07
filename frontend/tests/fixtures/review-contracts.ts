// Synthetic DTOs projected from current ReportManagementController and
// AppealReadService. They are not captured development or production records.
export const report = { id: 45, target_type: 'entry', status: 'under_review', priority: 'high', assigned_to_admin_id: 1,
  assignment_state: 'assigned', escalated: false, created_at: '2026-12-01T08:00:00Z', queue_age_seconds: 60,
  target_id: 200, reason: 'guideline_violation', resolved_at: null, evidence_access: true,
  available_actions: ['release', 'priority', 'escalate', 'evidence', 'resolve', 'dismiss', 'restrict_content'] }
export const appeal = { id: 55, user_id: 10, moderation_action_id: 901, action_type: 'suspend_account', status: 'under_review',
  assigned_to_admin_id: 1, assignment_state: 'assigned', escalated: false, created_at: '2026-12-01T08:00:00Z', resolved_at: null,
  statement: 'AUTHORIZED_APPEAL_STATEMENT', account: { id: 10, effective_status: 'suspended' }, restriction: { effective: true, starts_at: '2026-12-01T08:00:00Z', ends_at: '2027-01-01T08:00:00Z' },
  available_decisions: ['approve', 'reject'], approval_requires_reauthentication: false }
export const action = { id: 901, report_id: null, target_type: 'user', target_id: 10, action_type: 'suspend_account', status: 'active', effective: true, direct: true, issuer_role: 'admin',
  starts_at: '2026-12-01T08:00:00Z', ends_at: '2027-01-01T08:00:00Z', revoked_at: null,
  available_actions: ['reverse'], reversal: { requires_reauthentication: false, report_context_id: null } }
export const statistics = { total: 24, by_status: { pending: 12, under_review: 10, resolved: 2 }, by_priority: { high: 4, normal: 20 }, by_target_type: { entry: 24 },
  unassigned: 12, assigned_open: 10, urgent_open: 0, received_during_period: 24, closed_during_period: 3, escalated_open: 1, recorded_closures: 5, average_recorded_resolution_seconds: 3600,
  pending_review: 22, decisions_during_period: 2, average_recorded_decision_seconds: null,
  effective_restrictions: 20, applied_during_period: 24, reversed_during_period: 2, warnings: 1, revoked: 2, expired: 1, temporary_suspensions: 24, permanent_bans: 0, content_restrictions: 0, distinct_effective_targets: 10 }
export const history = { id: 77, event: 'report.claim', actor_id: 1, occurred_at: '2026-12-01T08:00:00Z', previous_status: 'pending', resulting_status: 'under_review',
  previous_priority: 'normal', resulting_priority: 'high', assigned_to_admin_id: 1, moderation_action_id: null, reason: 'Authorized workflow decision.' }
