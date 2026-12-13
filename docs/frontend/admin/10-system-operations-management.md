# F10 — System operations management

Continues verified clean local/remote F09 `445da7d31933fb821e6a17b46c8403a1f9f378f9` on `feature/F10-admin-system-operations`. Reuses the [F04.2 table pattern](04.2-modern-filters.md), administrative API/CSRF/session client, transient inspection state, charts, confirmation and reauthentication components. No backend, fixed permission catalog, dependency or migration changes.

## Screens and 25 API connections

Paths are relative to `/api/v1/admin`.

| Module | Connections |
|---|---|
| Notifications (3) | GET `/notifications`, `/notifications/statistics`, `/notifications/{uuid}` |
| Broadcasts (5) | GET `/notifications/broadcasts`, `/notifications/broadcasts/{id}`; POST `/notifications/broadcasts/preview`, `/notifications/broadcasts`, `/notifications/broadcasts/{id}/cancel` |
| Reminders (2) | GET `/reminders`, `/reminders/statistics` |
| Audit (3) | GET `/audit-logs`, `/audit-logs/statistics`, `/audit-logs/{id}` |
| Security (5) | GET `/security-events`, `/security-events/statistics`, `/security-events/{id}`, `/security/overview`, `/security/settings` |
| Settings/status (7) | GET `/settings`, `/settings/groups`, `/settings/{key}`, `/settings/history`, `/system/status`, `/system/capabilities`; PATCH `/settings/dashboard.timezone` |

Existing navigation routes are `/admin/notifications`, `/admin/broadcasts`, `/admin/reminders`, `/admin/audit-logs`, `/admin/security-events`, `/admin/settings`. Four datasets support metadata detail links; reminders have no invented detail API. Security overview/policies use permission-aware views within Security events. Policy-only actors can enter without event reads. All operations modules retain the actual Super Admin and permission boundaries. See the existing [notification](../../backend/admin/13-notifications-management.md), [audit/security](../../backend/admin/14-audit-security-management.md) and [settings](../../backend/admin/15-system-settings-management.md) contracts.

## Behavior and safety

Compact metadata rows, faceted read/status/active filters, contextual Add Filter, editable value chips, clear-all and footer-only 10/20/50/100 pagination reuse shared controls. Audit supports actual ID/occurrence sorting; other modules preserve fixed ordering. No unsupported full-text search/sort parameters are sent. Notification type filters retain the backend raw identifier contract. Audit categories/targets and event options follow backend allowlists. Creation dates retain backend semantics; audit/security reuse validated analytics periods/granularity. Filter changes reset pagination and cancel obsolete reads. Focus/visible 30-second refresh is metadata revalidation, not realtime monitoring.

Explicit field allowlists omit notification bodies/payloads, tracker schedules/titles/preferences, audit snapshots/reasons, IP/user agents, secrets and internal metadata. Missing historical actors remain unavailable. Audit details display approved metadata only: no authorized before/after summary exists in this contract. Reminders expose only returned schedule type/timestamps; stored last-sent is not proof of display/delivery. Notifications, reminders, audit and security policies have no invented mutations or recovery bypasses.

Broadcasts use the four actual audiences, bounded plain-text composition, visual preview and server audience preview tied to the exact composition. Changes invalidate preview; a positive eligible count enables confirmation. Creation obtains fresh single-use proof and a stable dialog idempotency key. Cancellation obtains fresh proof and sends an empty body only for pending/processing records. Delivered means stored in the database, not viewed/external delivery. Cancellation cannot recall stored notifications; membership is rechecked at delivery and preview remains an estimate. Existing synchronous duplicate-submit guards and sanitized errors are reused; no optimistic success or automatic retry.

Registry groups and persisted/effective states remain distinct. Only `dashboard.timezone` is editable. Its searchable keyboard-accessible selector uses browser IANA identifiers plus UTC/Asia-Amman, with Laravel authoritative validation. A reviewed integer revision is frozen into the PATCH; unknown revisions disable writes. Conflicts do not silently rebase/replay. Closing the operation refreshes configuration before a new reviewed attempt with fresh proof. Other settings and security policies are read-only. Database probe evidence, queue configuration, unknown worker state and unavailable/unverified integrations remain distinct. Reporting changes do not change user/tracker timezones.

Arabic/English, RTL/LTR, themes, fonts and tokens are preserved. Stable action/event/setting identifiers remain recognizable codes. Backend response fields that do not exist, including tracker references, audit change payloads and active-threat status, are not reconstructed.

## Actual verification and limitations

Final affected Edge run: **19 passed, zero failed/skipped** in `tests/admin-operations.spec.ts`. Includes six desktop/light and Arabic/mobile/dark layouts, privacy/overflow, broadcast preview invalidation, proof-protected create/cancel with double-click duplicate prevention, timezone conflict and reviewed fresh-proof retry, policy-only read-only access, details/history/status/capabilities, filtering and denied/read-only permissions. Earlier locator/case/label failures were corrected; the final run passed. Transport/mutations are mocked using synthetic DTOs based on current Laravel services; no live administrator mutation or delivery is claimed.

Final production build (`tsc -b`, Vite), focused lint and whitespace passed. Existing backend contract results were reused for unchanged services; no backend/full regression or MariaDB contention rerun. No development data, credentials, migrations or environment changes. Existing Vite chunk-size advisory and authenticated live integration/runtime verification remain limitations.

Final screenshots: ignored `frontend/test-results/f10-reviewed/admin-operations-*/screen.png`. Twelve desktop/mobile captures exist; representative screenshots across six modules were visually inspected with RTL/dark coverage. Generated output and credentials are excluded from Git. Existing broadcast deployment migration/queue-worker requirements remain in the Prompt 24 guide; configured queue mode does not prove worker operation. No new migration is required.

**Next approved phase: D01 — Realistic Demo Data & Scenario Seeding, before F11 and F12.** Neither D01 nor F11 was started.
