# Administrative authorization and session security

Prompt 11 builds on the cookie-based administrative sign-in and mandatory second-factor verification from Prompts 09 and 10. Administrative accounts use the `admins` table and the `admin` guard. Regular users and approved creators use `users` and the `web` guard. The existing database constraint limits the platform to one Super Admin.

## Fixed permissions

`config/admin_permissions.php` is the catalog and role matrix. Every key is a registered permission. Its boolean grants or denies that permission to ordinary Admins. An active Super Admin has all catalog entries. Unsupported roles, inactive administrators, regular users, and unknown permissions fail closed. The service resolves permissions from the current role on each request. Administrative permissions confer no regular-user capabilities.

| Area | Admin and Super Admin | Super Admin only |
|---|---|---|
| admins | — | `admins.create`, `admins.deactivate`, `admins.reactivate`, `admins.security.reset`, `admins.sessions.revoke`, `admins.sessions.view`, `admins.update`, `admins.view` |
| ai | — | `ai.analytics.view`, `ai.settings.manage`, `ai.usage.view` |
| appeals | `appeals.resolve_temporary`, `appeals.review`, `appeals.view` | `appeals.resolve_permanent` |
| audit_logs | — | `audit_logs.view` |
| auth | `auth.2fa.recovery_codes.regenerate`, `auth.2fa.status`, `auth.permissions.view`, `auth.sessions.revoke`, `auth.sessions.view` | — |
| books | — | `books.moderate`, `books.view` |
| categories | `categories.manage`, `categories.view` | — |
| comments | `comments.moderate`, `comments.view_moderation` | — |
| creators | — | `creators.applications.resolve`, `creators.applications.review`, `creators.manage`, `creators.view` |
| dashboard | `dashboard.view` | `dashboard.analytics.view` |
| entries | `entries.moderate`, `entries.view_moderation` | — |
| marketplace | — | `marketplace.products.manage`, `marketplace.products.review`, `marketplace.products.view`, `marketplace.purchases.revoke`, `marketplace.purchases.view` |
| moderation | `moderation.actions.reverse_temporary`, `moderation.actions.view` | `moderation.actions.reverse_permanent` |
| notifications | — | `notifications.broadcast`, `notifications.manage`, `notifications.view` |
| plans | — | `plans.manage`, `plans.view` |
| posts | `posts.moderate`, `posts.view_moderation` | — |
| reports | `reports.dismiss`, `reports.resolve`, `reports.review`, `reports.view` | — |
| security | — | `security.settings.manage` |
| security_events | — | `security_events.view` |
| subscriptions | — | `subscriptions.manage`, `subscriptions.view` |
| system_settings | — | `system_settings.manage`, `system_settings.view` |
| tags | `tags.manage`, `tags.view` | — |
| trackers | `trackers.moderate`, `trackers.view_moderation` | — |
| users | `users.restore_temporary`, `users.suspend`, `users.view`, `users.warn` | `users.ban`, `users.restore_permanent` |

Ordinary Admin moderation permissions cover relevant reported content and temporary interventions. Future resource policies must enforce the specific case assignment, visibility, and privacy requirements before returning or changing a resource. Private messages, private trackers and entries, and teenage users retain their existing protections. Creator approvals, notifications broadcasts, analytics, administrative management, permanent restrictions, commercial entitlements, and sensitive settings require the Super Admin under this matrix.

## Gates and route middleware

The application provider registers a Laravel Gate for each catalog entry. Use `Gate::forUser($request->user('admin'))->authorize('reports.resolve')` where a controller or service needs a direct capability check. An unsupported user type is denied. For an identified resource, also apply a resource policy. `AdminSessionPolicy::revoke` enforces ownership after an actor-scoped lookup. The Super Admin uses the same ownership rule on personal session routes.

`ConfigureAdminSession` selects the administrative driver, encryption, and cookie before the web middleware initializes the session. Route execution then applies cookie decryption, session handling and route locks, CSRF, throttling, authentication, role and permission checks, recent reauthentication when required, and the controller.

| Alias | Purpose |
|---|---|
| `admin.auth` | Requires an active supported administrator, confirmed 2FA, matching `auth_version`, and valid idle and absolute session lifetimes. |
| `admin.super` | Requires Super Admin after `admin.auth`. |
| `admin.permission` | Checks every listed catalog permission after `admin.auth`. Multiple names are comma-separated and require all permissions. |
| `admin.reauth` | Requires recent verification in the same authenticated session. Use it after authentication and permissions. |

Apply these patterns to future dashboard endpoints:

```php
Route::middleware(['admin.auth', 'admin.permission:users.view']);
Route::middleware(['admin.auth', 'admin.permission:reports.resolve']);
Route::middleware(['admin.auth', 'admin.super', 'admin.permission:admins.create']);
Route::middleware(['admin.auth', 'admin.super', 'admin.permission:users.ban', 'admin.reauth']);
```

Register routes in the administrative web group so mutations retain CSRF protection. Apply authorization, resource policies, validation, transactional invariants, and audit logging at the appropriate layer. Navigation visibility is informational.

## Recent verification

`POST /api/v1/admin/auth/reauth` verifies the password before it consumes a fresh TOTP or recovery code. The proof lasts five minutes at most, bounded by the session's absolute expiration. The administrative session row holds the verification timestamp. The service scopes the timestamp to the session ID, authenticated owner, and `auth_version`.

`admin.reauth` verifies the time window. For a single-use operation, call `consumeReauthentication` after validating authorization and resource ownership, in the same database transaction as the mutation. An atomic conditional update clears the proof. A second transaction cannot consume the same proof. Single-session revocation, other-session revocation, and recovery-code regeneration all consume proof. Missing, expired, or consumed proof returns `403 REAUTHENTICATION_REQUIRED`.

## Administrative sessions

The encrypted HttpOnly `taqaddomi_admin_session` cookie is scoped to `/api/v1/admin`, uses SameSite Lax, and is Secure in production. Sessions time out after 30 minutes of inactivity or eight hours after authentication. Remember Me is disabled. Credentialed CORS accepts the configured `FRONTEND_URL` and any comma-separated `ADMIN_FRONTEND_ORIGINS`. Configure explicit origins. Keep the dashboard and API same-site when the browser must send the Lax cookie.

An additive migration records the credential generation, opaque reference, recent verification timestamp, and revocation marker in `admin_sessions`. The driver persists the original authentication and expiry times from the validated session state. It attaches legacy metadata when a valid pre-upgrade session next makes an authenticated request and the driver saves it. Listing and reauthentication can initialize the controlling session on their first request. Pre-upgrade recent proofs require fresh verification. Configure administrative sessions on the application's primary database so session writes, account changes, proof consumption, and audit records can share transactions.

The reference is an application-keyed HMAC of the owner ID and internal session ID. Routes use the reference for an owner-scoped lookup and never return the raw identifier, encrypted payload, or user-agent string. Browser and platform labels are advisory, derived from recognized user-agent markers. Timestamps are UTC ISO 8601.

Revocation clears the encrypted payload and marks the row revoked. The session handler excludes marked rows from reads and updates, including the duplicate-insert fallback, so late writes cannot restore an authenticated session. If garbage collection removes the marker, an already-loaded session still uses an update and cannot recreate the row. Other-session revocation preserves the current session and does not cancel password-only attempts. Recently active legacy owned rows can be revoked before their metadata is populated.

`AdminAccountSecurity` locks the target administrator and increments `auth_version` for account-wide invalidation. It marks owned persisted sessions revoked. Pending login state remains bound to the old credential generation or inactive account and is denied at verification. Credential reset and recovery-code rotation invalidate all sessions for the account, including the session that triggered rotation. Prompt 14 adds Super Admin-only deactivation and reactivation with single-use proof. These reject the protected Super Admin. See the [administrator management guide](../admin/03-administrators-management.md).

## REST API

All endpoints are under `/api/v1/admin`. Send `Accept: application/json`, keep the administrative cookie, and send the current `X-CSRF-TOKEN` on mutations. Administrative responses use `Cache-Control: no-store`.

| Endpoint | Permission | Success |
|---|---|---|
| `GET /auth/permissions` | `auth.permissions.view` | Current actor's `role` and complete, sorted `permissions` |
| `GET /auth/sessions?page=1&per_page=20` | `auth.sessions.view` | Owned active `items` and `pagination` |
| `DELETE /auth/sessions/{session_ref}` | `auth.sessions.revoke` and single-use proof | `data.revoked: true` |
| `POST /auth/sessions/revoke-others` | `auth.sessions.revoke` and single-use proof | `data.revoked_sessions_count` |

For example, `POST /api/v1/admin/auth/sessions/revoke-others` with the administrative cookie and current CSRF token returns:

```json
{"success":true,"message":"Other sessions revoked successfully.","data":{"revoked_sessions_count":2}}
```

Session items include `session_ref`, `is_current`, `device`, `ip_address`, `authenticated_at`, `last_active_at`, and `expires_at`. Pages default to 20 records and accept up to 100. Results sort by last activity descending, then session reference. Listing excludes pending, revoked, idle-expired, absolute-expired, and stale-generation sessions. Use `POST /auth/logout` for the current session.

| Status | Code | Meaning |
|---|---|---|
| 401 | `UNAUTHENTICATED` | Active full administrative authentication is required. |
| 403 | `FORBIDDEN` | The role or required permission was denied. |
| 403 | `REAUTHENTICATION_REQUIRED` | Fresh verification in this session is required. |
| 404 | `NOT_FOUND` | The reference does not identify an active owned session. |
| 409 | `CURRENT_SESSION_REVOCATION_NOT_ALLOWED` | End the current session through logout. |
| 419 | `CSRF_TOKEN_MISMATCH` | Supply the token for the current session. |
| 422 | `VALIDATION_ERROR` | Request parameters failed validation. |
| 429 | `TOO_MANY_REQUESTS` | Retry after the `Retry-After` interval. |

## Events and rate limits

Denials record `admin_permission_denied`, `admin_super_access_denied`, or `admin_reauth_required` for identified administrators. The cache deduplicates by actor, event, and route for one minute. When an administrative identity resolves, authentication middleware can record `admin_session_expired` or `admin_session_invalidated`. Session mutations record `admin_session_revoked` or `admin_other_sessions_revoked` with the revoked count. Audits use `admin.session_revoked` and `admin.other_sessions_revoked`. Account-wide security operations record `admin_security_invalidated` and `admin.security_invalidated`. Logs and audit records use allowlisted fields and omit credentials and session identifiers.

Authenticated administrative routes allow 120 requests per minute per administrator with a request-source fallback. Session mutations have a separate limit of 10 per minute per administrator. Existing login, TOTP, recovery-code, and reauthentication limits continue to apply. CAPTCHA integration remains deferred. Its intended trigger is suspicious or repeated administrative sign-in attempts under an approved provider configuration.

## Postman and verification

Import the [administrative authentication collection](../postman/taqaddomi-admin-auth.postman_collection.json). Run **Get CSRF Token** first and let the cookie jar receive the administrative cookie rotations. Keep test credentials and tokens in a private local environment. Use independent cookie jars to test single and bulk revocation, cross-account denial, and whether the controlling session stays valid. Use the collection's rejected-CSRF, current-session conflict, and missing-proof examples. PHPUnit test-only routes exercise Super Admin authorization without exposing a production demonstration endpoint.

Run `php artisan route:list --path=api/v1/admin -vv` to inspect the route middleware. Use the [isolated database setup](02-admin-two-factor.md#mariadb-integration) to reproduce both test runs. The MariaDB concurrency tests use independent InnoDB connections to verify credential reset, replay rejection, atomic consumption of recent proof, and late-write revocation protection.

## Regression results

The complete MariaDB 10.4.32 regression passed 114 tests with 1,299 assertions. SQLite passed 106 tests with 1,006 assertions and skipped eight MariaDB-dependent tests. The [implementation progress log](../../../implementation-progress.md#prompt-11--administrative-authorization-and-session-security) records the baseline and skip reasons.
