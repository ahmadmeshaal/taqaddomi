# Users and administrators management — F04

## Screens and access

F04.2 replaces the expanded list filters with [shared faceted filters, contextual Add Filter, editable chips, sorting and styled pagination](04.2-modern-filters.md). All filter parameters and security behavior below are preserved.

F04 extends the existing cookie-authenticated shell, bilingual themes and shared components. No dependency, runtime backend change or migration is added.

- `http://localhost:5173/admin/users`: statistics, server search, supported account filters, sorting and pagination; permission-aware moderation actions.
- `http://localhost:5173/admin/users/{id}`: safe account projection, stored/effective status, restrictions, authorized aggregate activity and paginated moderation history.
- `http://localhost:5173/admin/administrators`: Super Admin listing, statistics, filters, invitation creation and lifecycle actions.
- `http://localhost:5173/admin/administrators/{id}`: profile, enrollment/security aggregates, authorized activity history and session inspection/revocation.
- `http://localhost:5173/admin/enrollment`: public invitation validation, password setup, manual authenticator enrollment, confirmation and one-time recovery-code disclosure.

Replace `{id}` with a real authorized account ID. Start services using the [foundation guide](01-foundation-layout.md). F05 verified that the user applied all eight previously outstanding feature migrations: current read-only status reports no pending migrations. The [F03 prerequisite](03-dashboard-analytics.md#development-database-prerequisite) is resolved locally. F04/F05 did not modify real administrator credentials. Live authenticated mutation verification remains outstanding.

## Connected API contracts

There are **25 distinct method/path connections**, relative to `/api/v1/admin`. Existing CSRF, authentication and fresh-proof endpoints are reused and excluded from that count. Backend payloads and permission rules remain authoritative; see the [users](../../backend/admin/02-users-management.md) and [administrators](../../backend/admin/03-administrators-management.md) guides and existing Postman requests.

| Group | Connections |
|---|---|
| Users: 10 | GET `/users`, `/users/statistics`, `/users/{id}`, `/users/{id}/activity-summary`, `/users/{id}/moderation-history`; POST `/users/{id}/warn`, `/suspend`, `/restore`, `/ban`, `/unban` |
| Administrators: 12 | GET `/admins`, `/admins/statistics`, `/admins/{id}`, `/admins/{id}/activity-history`, `/admins/{id}/sessions`; POST `/admins`, `/admins/{id}/deactivate`, `/reactivate`, `/invitation/resend`, `/sessions/revoke-all`; PATCH `/admins/{id}`; DELETE `/admins/{id}/sessions/{session_ref}` |
| Enrollment: 3 | POST `/auth/enrollment/validate`, `/auth/enrollment/setup`, `/auth/enrollment/confirm` |

List filters use actual server parameters. Creator and plan filters require their extra permissions. User history requires `moderation.actions.view`; administrator history requires both `audit_logs.view` and `security_events.view`. Minor/unknown-age activity preserves the backend privacy restriction. No private content, regular-user email or date of birth is requested or rendered. Optional creator/subscription summaries appear only when returned.

## Mutations and enrollment

User reasons require 8–1,000 characters; administrator reason fields require 10–1,000. Suspension supports exactly 1, 3, 7, 14 or 30 days. Dialogs show the selected target and confirmation; all user moderation mutations send a stable per-dialog UUID `Idempotency-Key`. Restoration selects an exact active history action and explains that other restrictions may remain effective. Ordinary Admin reversal controls respect issuer authority; the backend makes the final authorization decision.

Permanent ban/unban and every administrator mutation use F02's fresh single-use confirmation. Duplicate requests are gated, mutation retries are disabled, and success waits for the actual response. Successful operations invalidate account and dashboard queries. Conflicts refresh account data. Validation and server failures use allowlisted messages rather than raw diagnostics. Session expiration clears protected state through the existing auth provider; cache keys also include actor and permissions.

Invitations always create ordinary Admin accounts. Profile editing exposes only name and username. Self-management and Super Admin mutation controls are absent. Remote 2FA recovery and administrator deletion remain unavailable. Resending is offered for active pending-enrollment invitations; recovery-required accounts are not exposed as a remote recovery workaround. Invitation delivery status describes the backend response and does not prove external email delivery.

Enrollment accepts `#token=...`, strips fragment/query before React or authentication requests, and keeps secrets in memory. The entry holder is cleared on mounting and after validation. Passwords/codes clear after submission; the manual TOTP key clears after confirmation. Setup URIs are never sent to external QR services. Recovery codes appear once, clear when saved, and the user returns to ordinary login. A global no-referrer policy protects invitation navigation. Browser storage retains only existing language/theme preferences. Refresh loses enrollment state; restart from the original invitation if necessary.

## Verification

- TypeScript and Vite production build passed. Lint completed with only the four existing component/effect advisories; the existing main-chunk size advisory remains.
- **28 Edge Playwright cases passed**, including **11 new F04 cases**. Coverage includes filters/pagination, safe minor details, ordinary restoration, duration selection, double-submit prevention, permanent-action proof/conflict, validation redaction, administrator permissions and lifecycle, session revocation, enrollment secrets, and Arabic dark mobile layout. The existing F01–F03 browser cases also passed after the route/auth integration changes.
- **23 distinct targeted Laravel SQLite tests passed, 434 assertions, zero failed/skipped**: user management/moderation, administrator management/lifecycle/sessions, and the new `FrontendAccountsContractTest`. The latter captured ten real read contracts and verified safe projections. Existing backend security tests exercise actual mutations; browser mutations use mocked transport and are not claimed as live integration.
- Affected-file PHP Pint passed. Full backend regression was deferred as requested. No MariaDB run was needed for this frontend change and read-contract test; no database behavior was changed.

The committed synthetic fixture can be regenerated explicitly with `F04_EXPORT_CONTRACTS=1` while running the isolated contract test. It contains no real accounts. Screenshots are generated under ignored `frontend/test-results`; desktop and Arabic mobile renders were inspected. No generated builds, logs, credentials or screenshot files are committed. External invitation delivery and live development mutations remain unverified. F05 has not started.
