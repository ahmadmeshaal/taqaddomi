# U01.1 — User registration and login

## API and flow

User routes use Laravel's `web` guard and regular database sessions, under the existing web/CSRF middleware. They are separate from `/api/v1/admin` and its guard, cookie, table and mandatory TOTP flow. No user credential or token is stored in browser localStorage.

| Method | Endpoint | Result |
| --- | --- | --- |
| GET | `/api/v1/user/auth/csrf-token` | Session-bound `data.csrf_token`; send as `X-CSRF-TOKEN` with cookie credentials |
| POST | `/api/v1/user/auth/register` | 201, `success` and allowlisted `data` identity; establishes a regenerated session |
| POST | `/api/v1/user/auth/login` | `identity` (email or username), `password`, optional boolean `remember`; establishes a regenerated session |
| GET | `/api/v1/user/auth/me` | Authenticated identity; validates account access and session credential generation |
| POST | `/api/v1/user/auth/logout` | Logs out web guard, invalidates session, refreshes CSRF; available even when account access is restricted |

Identity contains only id, full_name, username, email and email_verified. DOB, password hash and authentication secrets are never serialized. Errors use the existing JSON envelope: 422 validation/credentials, 419 CSRF, 429 rate limit, 401 missing authentication, 403 restricted/stale session, 503 unavailable breach check. Registration and login each have a separate five-per-minute IP limiter; CSRF reads have sixty. Generic login errors do not distinguish nonexistent credentials from restricted accounts. Identity and CSRF responses are no-store/private.

Registration fields: full_name (2–80), username (3–24 lowercase ASCII letters/digits/period/underscore, normalized, unique including currently reserved registry names), normalized unique email (max 254), password/confirmation and YYYY-MM-DD date_of_birth. Minimum age is 13. All initial accounts are private and unverified, including adults, preserving minor/unverified privacy. Existing schema defaults and account-access services remain authoritative. Duplicate-key races become validation failures. No schema changes or development/demo record changes are required.

## Password policy and compatibility

Approved Phase 2.1.2 policy, explicitly reconfirmed for U01.1: **8–128 Unicode characters**, uppercase and lowercase letters, number, special character and matching confirmation. A special character means Unicode punctuation or symbol, not whitespace alone. Laravel is authoritative; React applies the same composition/length checks for immediate feedback. Compromised-password checking is server-only.

`UserPassword` queries Pwned Passwords using only the first five uppercase SHA-1 characters, HTTPS and padded responses. It never transmits the password or full digest. Positive breach counts reject registration. Transport failure, unsuccessful or malformed responses fail closed with 503. Tests fake this service; no real credentials were submitted to it. Deployment requires access to that endpoint; operators must not silently bypass this requirement.

PHP reports Argon2id support. Effective `config:show hashing` confirms bcrypt, cost 12 and algorithm verification enabled; Argon options are memory 65536 KiB, time 4 and one thread. **The global/Admin hashing driver is unchanged.** New registrations use Laravel's `argon2id` driver with those options. Registration inserts the explicit hash through the query builder because the existing User model's hashed cast uses the global driver. No existing hashes are rewritten. User login explicitly recognizes bcrypt and Argon2id with native password verification, then uses Laravel's web session guard. Legacy bcrypt inputs above 72 bytes are rejected rather than silently truncated. Long new passwords are fully represented by Argon2id. Future user password mutation/recovery implementations must use `UserPassword`, not global `Hash::make` or `Auth::attempt`, until a user-specific provider strategy is deliberately introduced. Existing Admin code retains its existing algorithm verification.

Argon2id must be available in every serving PHP runtime before deployment. There is no insecure fallback. Password updates, automatic legacy rehashing, Google authentication, verification delivery and recovery are outside this checkpoint. The login user-row lock serializes Remember Me token issuance with administrative invalidation; account generation and status checks remain enforced on protected requests.

## Frontend and appearance

`features/user/auth/UserAuth.tsx` owns local authenticated state, loading/error handling, forms and the protected placeholder. Routes: `/login`, `/register`, `/app`. Unknown public routes redirect within this user foundation; Admin routing and contexts remain separate. `/app` shows only identity/logout and a transparent placeholder for future user features, not a fabricated dashboard.

The user API client sends cookie credentials and gets a fresh CSRF token before mutations. Vite proxies `/api/v1/user` to localhost:8000; use the matching Laravel instance. Existing preferences supply English/Arabic, RTL/LTR and light/dark/system. Business data never enters localStorage.

Source comparison used the actual reference `pages/login/index.html`, `pages/create-account/index.html`, their CSS and shared styles. Cream canvas, focused white rounded auth card, warm input surfaces, centered hierarchy and tactile green action are retained. Plus Jakarta Sans is packaged locally; Arabic uses the existing Tajawal package. Deliberate usability changes: dark text on bright green for contrast, explicit username/DOB/password-policy fields, and omission of nonfunctional Google/recovery links. Header exposes language/theme rather than navigation to unimplemented marketing sections. No reference files were changed.

Screenshots from mocked Edge browser tests: [login desktop](01-screenshots/login-desktop.png), [registration desktop](01-screenshots/register-desktop.png), [Arabic dark mobile](01-screenshots/register-mobile-ar-dark.png). Captures were inspected; mobile has no document overflow. These demonstrate rendering and client flows, not live database authentication.

## Verification and limitations

- SQLite: six user tests passed, 42 assertions; the MariaDB lock case was skipped there. Two added policy/isolation tests passed, 26 assertions, and the CSRF-handshake/exact-age test passed, four assertions.
- Isolated MariaDB 10.4.32: seven user tests passed, 45 assertions, including the two-connection row-lock check. It used a newly initialized data directory under backend/storage on port 33329, PID 31172, schema taqaddomi_testing; only that instance was stopped. Later policy/CSRF-only additions were verified on SQLite rather than repeating the unchanged MariaDB lock test.
- Existing AdminSessionIsolationTest: four tests, 40 assertions passed. No full backend regression.
- Final sequential SQLite run of the complete user test file plus AdminSessionIsolationTest: 14 cases, 112 assertions, 13 passed and one MariaDB-only lock case skipped. This supersedes the intermediate SQLite subset totals above.
- Production build/TypeScript and focused frontend lint passed. Two Edge cases passed with mocked API responses: registration validation/identity/logout and desktop/Arabic-dark-mobile layouts. The layout capture was rerun after correcting its loading wait. Initial implementation failures (validation status expectation, shared throttle key, test cookie propagation, unused import) were corrected before final checks.
- Build retains the existing large-chunk warning; dependency installation reports one low-severity audit finding. No unrelated dependency upgrades were applied.

No email verification delivery, recovery, Google sign-in, user feature dashboard or automatic legacy password migration is included. Full live-browser authentication against development/demo accounts was intentionally not performed. F11 and the unrelated middleware edit remain uncommitted and excluded from this feature.

## U01.2 — Verification and recovery

This section supersedes the U01.1 exclusion of verification/recovery. Google sign-in and a functional user dashboard remain outside scope.

### Verification is a feature restriction, not platform access

An active authenticated user can enter the User Platform immediately after registration or login, whether verified or unverified. `/app` checks authenticated identity only; it never redirects an unverified user to verification. `auth:web` plus `user.access` enforce identity, account status and credential generation, not email verification. The verification banner is informational and does not disable navigation, account-security actions or the application container. Only its resend button is disabled during the resend cooldown.

| Capability | Verification requirement | Current implementation |
| --- | --- | --- |
| Authenticated entry, identity, password/account security | Not required | Available to either verification state, subject to existing authorization/account checks |
| Dashboard, private progress tracking, profile, other settings, public-content browsing and search | Not required merely to use these features; privacy/resource authorization still applies | These user pages are not implemented yet; no future functionality was added in this review |
| Publish content, post comments, send messages | Required on the corresponding backend mutation, after authentication and ordinary resource authorization | Reusable `RequireVerifiedUser` middleware exists; the actual User publishing/commenting/messaging endpoints are not implemented yet |
| Any further restricted operation | Only if explicitly documented and enforced at that operation | Do not apply a blanket verified middleware to the authenticated route group |

The current `/app` is a temporary identity/account screen, not a verification wall or the completed user dashboard. Unknown user URLs currently fall back to `/app` for both verified and unverified accounts because their pages do not exist. Verification will not unlock those missing pages. The English and Arabic copy now makes this distinction explicit, and the banner mentions publishing, comments and messages while confirming immediate account access.

Regression verification for this review: `UserVerificationAccessTest` passed 3 tests / 24 assertions on isolated SQLite. Both states can use real identity/status endpoints and reach password-change validation; test-only route fixtures prove the ordinary authenticated middleware allows both states and operation-specific middleware rejects unverified publishing/commenting/messaging while allowing verified users. These fixtures are not production feature endpoints. Guest, stale-generation and banned accounts remain rejected. Two mocked Edge cases passed for login-to-application navigation and opening account-security forms in both verification states, with a non-blocking countdown only for unverified users. Production build/TypeScript and focused lint passed; full regression was not run.

| Method | Path below `/api/v1/user/auth` | Access / behavior |
| --- | --- | --- |
| GET | `/verification-status` | Active authenticated user; verified flag and resend countdown |
| POST | `/verification-resend` | Active authenticated user; initial/resend mail submission; never returns token |
| POST | `/verify-email` | Public, CSRF protected; id and token from link; invalid/expired/used → 422 |
| POST | `/forgot-password` | Public, CSRF protected; email; generic 202 whether account exists or mail is unavailable |
| POST | `/reset-password/validate` | Public, CSRF protected; email/token; valid boolean |
| POST | `/reset-password` | Public, CSRF protected; email/token/password/confirmation; consumes token, revokes user credentials |
| POST | `/change-password` | Active authenticated user; current_password plus new password/confirmation; rotates current session |

Registration now attempts the initial verification notification and returns a separate `verification_submitted` boolean. Account creation succeeds even when mail submission is unavailable; the authenticated notice offers retry. Submission is not evidence of external delivery.

Verification uses a random 64-character token, a SHA-256 digest in the existing users fields, an explicit email-verification purpose and 24-hour expiry. Confirmation locks the user and clears the digest/purpose/expiry on success. Resend replaces the old link. Verification never makes an account public automatically. `RequireVerifiedUser` is reusable after `auth:web` and `user.access` on future publishing/messaging mutations. It deliberately does not restrict identity, logout, recovery or every authenticated route; there are no user publishing/messaging endpoints yet to retrofit.

Password recovery uses Laravel's existing database token repository and its configured 60-minute expiry and 60-second creation throttle. Tokens are hashed at rest. Reset locks the user and token record, replaces the password using the U01.1 Argon2id service, increments credential generation, deletes regular-user sessions and bearer tokens, clears Remember Me and consumes the reset token. It never authenticates the requester. If the requester was signed into that account, its current web session is invalidated too.

Authenticated changes validate the current password under the user-row lock, reuse the same new-password rules and breach check, revoke other sessions/Remember Me/reset tokens, then rotate/re-establish only the current session with the new generation. The guard is refreshed before logout so a stale in-memory Remember Me token cannot be rotated back into the database. Admin credentials/sessions are never targeted.

Both email request flows enforce separate recipient/actor-and-purpose windows: one per 60 seconds, five per hour and ten per rolling day, plus an IP bound. Unknown recovery accounts consume the same rate limits and receive the same body/status. Public messages explicitly avoid claiming mail delivery. These are response-level enumeration protections; SMTP/provider timing is not guaranteed to be constant.

### Notifications, scheduling and deployment

`UserAuthLink` is a standard synchronous Laravel mail notification. Links use the configured trusted frontend origin and carry token parameters in the URL fragment, keeping them out of HTTP access logs. React removes the fragment from browser history after reading it and submits tokens only in CSRF-protected POST bodies. Never enable request-body logging on these endpoints or notification-object dumps. Do not enable tracking/analytics on auth link pages.

Migration `2026_12_12_000001_add_user_verification_reminder_timestamps` adds nullable initial-submission and 24-hour/7-day reminder timestamps. Apply it before serving U01.2. It has only been applied to isolated test databases during verification, not the development/demo database. No existing migrations were edited.

`users:remind-verification` runs every minute with scheduler overlap protection. Only active, unverified users with a successfully submitted initial message qualify. Due markers are written after successful submission; failures are retried and aggregate counts are printed without recipient/token details. Existing unverified accounts with no initial submission marker are not retrospectively mailed. The cooldown can defer the second due reminder until the next run. As with ordinary SMTP, a crash after acceptance but before commit can produce a retry/duplicate; no exactly-once external-delivery guarantee is made.

Set `USER_FRONTEND_URL` to the actual SPA origin (HTTPS in production). Configure `MAIL_MAILER=smtp`, mail host/port, from-address, credentials and scheme using deployment secrets; SMTP timeout is bounded by `MAIL_TIMEOUT` (default 10 seconds). Run normal Laravel scheduler infrastructure, e.g. `php artisan schedule:work` locally or the standard once-per-minute `schedule:run` deployment cron. No queue worker is needed for these synchronous notifications. Do not run the reminder command against real accounts as an automated check.

For safe local testing, use `MAIL_MAILER=array` with isolated tests and `Notification::fake()`; this does not send or log mail. For manual browser testing, point SMTP at a local capture service such as Mailpit, set its local host/port and the correct frontend URL in a private environment configuration. View links only in the local capture inbox. No existing environment files were modified. The `log` mail transport, unknown transports and production `array` transport are rejected for authentication links; do not use a failover transport that can log token-bearing messages. Mail exceptions are converted to sanitized responses without logging exception/token contents. Authenticated resend returns 503 on failure; public recovery remains generic 202.

### Frontend and verification

`/forgot-password`, `/reset-password`, `/verify-email` and protected `/change-password` extend the same cream/green auth card. `UserRecovery.tsx` provides the reusable forms and verification notice/countdown within `/app`; `user-api.ts` centralizes cookie/CSRF requests and `password-policy.ts` removes duplicate client validation. Public recovery pages remain available even when an old session is restricted. Both languages, directions and light/dark/system preferences are retained. Invalid/expired/reused links share a safe failure state. Verification requires an explicit confirmation click; opening a GET link alone cannot consume it.

Targeted results: final SQLite recovery plus Admin isolation, 13 passed / 95 assertions; affected U01.1 registration and password-policy cases, 2 passed / 31 assertions. Isolated MariaDB on loopback port 33330, PID 24948: 9 passed / 51 assertions, including an independent-connection lock contention test with committed fixtures. Only that temporary instance was stopped. Tests use fake notifications and fake breach responses; no real mail or development/demo account changes. No full regression.

Production build/TypeScript, focused lint and Pint passed. Three Edge browser cases use mocked API responses to cover recovery/reset/verification, authenticated password change/resend countdown, and Arabic dark mobile. Screenshots: [desktop recovery](01-screenshots/forgot-desktop.png), [Arabic dark mobile](01-screenshots/forgot-mobile-ar-dark.png). These are rendered UI checks, not proof of SMTP delivery. Earlier tests exposed and corrected stale fixture-generation handling, shared purpose rate keys, and stale Remember Me guard state.
