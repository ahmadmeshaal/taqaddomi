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

The original login/create-account HTML, CSS, navbar, buttons and dark-mode styling are now reproduced directly in scoped React presentation, with local Plus Jakarta Sans and Material Symbols. Original white button text and marketing navigation presentation are retained. Required username/DOB/password-policy fields and production-safe unavailable actions are documented in [reference visual correction](reference-visual-correction.md), with fully resolved original/corrected comparisons. No reference files were changed.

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

## U01.3 — Google authentication and devices

This checkpoint extends `66885ec24509a6268d05a8754e107f6f1683b9e2`, including U01.1, U01.2 and both corrective checkpoints. Socialite and the existing unique `user_identities` schema were already installed; no dependency was added. The following nine endpoints use the existing `/api/v1/user/auth` prefix and JSON/CSRF conventions:

| Method | Path | Behavior |
| --- | --- | --- |
| POST | `/google/redirect` | `intent=login`, optional `remember`; or authenticated `intent=link` and `current_password`. Returns `data.url` for browser navigation. |
| GET | `/google/callback` | Same-browser state/PKCE callback. Redirects only to fixed routes under the configured frontend origin. |
| GET | `/google/pending` | Session-bound pending registration name/email, without provider identifiers or tokens. Expired requests return 410. |
| POST | `/google/complete` | Validates `full_name`, unique `username`, and `date_of_birth` with the same rules as normal registration; creates the private Google-only account. |
| GET | `/google/connection` | Own `connected` and `has_password` flags. |
| POST | `/google/disconnect` | Current password required; rejects removal of the only login method (409). Revokes other sessions/grants and preserves a freshly rotated current login. |
| GET | `/sessions` | Own active devices with opaque public `id`, current flag, safe browser/OS label, timestamps and Remember Me flag. |
| POST | `/sessions/{id}/revoke` | Owned UUID only; revokes both that session and its remembered grant. Current-device revocation reports `data.signed_out=true`. |
| POST | `/sessions/revoke-others` | Revokes all other device grants, including remembered devices whose sessions are no longer active. |

### OAuth and account security

`GoogleController` coordinates HTTP/state; `GoogleAccounts` owns account mutations. Socialite's session state verification remains enabled, with PKCE S256. OAuth starts require CSRF. Session-blocking on start/callback/completion prevents parallel state consumption. Contexts expire after ten minutes (five for explicit linking), are consumed once, and bind link authorization to the current account generation and device. Cancellation, invalid/replayed state, stale authorization, conflicts and provider failures return a generic error route without logging/reflection of provider exceptions. The backend ignores client return URLs; the frontend also allows authorization navigation only to HTTPS `accounts.google.com`.

Stable Google `sub` identifies the provider account. Matching email never merges or signs into a local account: its owner must first authenticate locally and explicitly authorize linking with their current password. Account and identity uniqueness is enforced transactionally with user-first locks and existing unique constraints. Provider tokens are discarded, not persisted or exposed. Pending profile data stays in the encrypted server session. Only the user's existing identity projection is returned after authentication, preserving DOB privacy.

The provider must assert `email_verified=true`. Gmail/Googlemail or verified Workspace (`hd`) assertions may verify the new platform email; arbitrary third-party addresses remain platform-unverified and use the existing verification flow. Existing linked accounts are identified by `sub` even if the Google email changes; local email is not silently replaced. These decisions follow [Google's identity guidance](https://developers.google.com/identity/sign-in/web/backend-auth) and [Socialite's session-based OAuth API](https://laravel.com/php/docs/12.x/socialite).

Google-only accounts have a null password. Password login fails safely; Argon2id and legacy bcrypt remain unchanged for password accounts. A Google-only user can establish a password through the existing email recovery proof, then disconnect using that password. There is no passwordless disconnection, automatic email linking or authentication bypass. All new accounts remain private, including minors aged 13–17. General authenticated access remains independent of email verification; publishing/commenting/messaging restrictions stay on the relevant backend operations.

### Session policy

`UserSessions` and `UserSessionAccess` add a device ledger bound by HMAC to the framework session ID. Raw session IDs, hashes, tokens, IPs and arbitrary User-Agent strings are not returned. Device labels are a bounded browser/OS classification, not asserted hardware identity. The guard uses normal encrypted database sessions, a browser-session cookie, mandatory HttpOnly, 24-hour idle lifetime and a fixed seven-day absolute lifetime per authenticated session. Login and Google completion rotate sessions; linking rotates the current session without extending its absolute expiration. Admin retains its own cookie/path/table, guard, idle/absolute limits and mandatory TOTP.

Remember Me uses a separate encrypted HttpOnly SameSite=Lax cookie scoped to `/api/v1/user`, with a random per-device secret stored only as a SHA-256 hash. Its original 30-day expiry is non-sliding. A browser restart may exchange a valid grant for a new authenticated session; that exchange rotates the remembered secret, invalidates the prior session binding and retains the original grant deadline. A loaded session that reaches its idle/absolute limit is signed out and its grant revoked. A remembered grant is independent of an individual session's lifetime, not permission to extend that session in place.

Revocation writes persistent tombstones so an in-flight framework session save cannot revive authorization. User-first locks serialize restoration/linking/revocation with password resets, changes and moderation invalidation. Existing `auth_version` checks remain authoritative; password reset revokes all devices/grants and does not authenticate the requester. Password change creates a new current device after revoking previous devices. Active lists exclude expired sessions; revoke-others also invalidates inactive remembered grants. Ledger cleanup is intentionally not introduced here; future retention must preserve revocation guarantees.

Existing valid encrypted U01.1/U01.2 sessions are enrolled once in the ledger on their next authenticated request, starting the new seven-day metadata window. Previously unencrypted session payloads cannot be loaded after mandatory encryption is enabled and require a new login. Old Laravel global recaller cookies are also rejected, since they cannot support independent device revocation. No existing password hashes or account records are migrated.

### Interfaces and reference fidelity

The existing Google buttons are now functional, retaining their exact corrected JSX/CSS geometry and assets. New `/google/complete`, `/google/error` and protected `/account/security` screens use the original authentication card, fonts, inputs and tactile buttons; no corresponding screens exist in the original reference. Security includes explicit password-authorized connection controls, Google-only guidance, active/current sessions and individual/all-other revocation. The `/app` placeholder links to security; it remains a placeholder for future user features. Arabic/English, RTL/LTR and themes remain supported.

Mocked Edge captures: [completion](03-screenshots/google-completion-desktop.png), [account security](03-screenshots/account-security-desktop.png), [Arabic dark mobile](03-screenshots/account-security-mobile-ar-dark.png). The existing corrected [login](03-screenshots/login-unchanged.png) and [registration](03-screenshots/register-unchanged.png) desktop captures are byte-identical to their correction-checkpoint PNGs. Source reference files, original compiled presentation and fonts were not redesigned.

### Configuration and deployment

1. Apply additive migration `2026_12_12_000002_create_user_auth_devices.php` **before serving this code**: `rtk proxy php artisan migrate --force` using the intended deployment environment. This was applied only to isolated test databases during implementation; development/demo migrations and accounts were not modified.
2. Configure private server environment values `GOOGLE_CLIENT_ID`, `GOOGLE_CLIENT_SECRET`, `GOOGLE_REDIRECT_URI`, and `USER_FRONTEND_URL`. Register the exact callback URI in Google's Web OAuth client. Example: `https://app.example.com/api/v1/user/auth/google/callback`, frontend `https://app.example.com`. Never put the secret in Vite variables, Postman, source control or the browser.
3. Use the existing same-origin user API proxy, database sessions, a shared lock-capable cache, stable private `APP_KEY`, and SameSite=Lax. In local testing use one hostname consistently (do not mix localhost/127.0.0.1). The OAuth callback must receive the same session cookie as the start request. Production requires HTTPS/secure cookies; configure trusted proxies appropriately. User session idle/encryption/browser-cookie/HttpOnly policy is enforced in configuration, independent of old environment overrides; Admin policy is unchanged.
4. Rebuild configuration/frontend through the normal deployment procedure. Keep `APP_DEBUG=false` in production. Redact OAuth callback query parameters from access logs; never enable HTTP debug logging of provider token exchanges. Grant only `openid profile email`; no Google API access or refresh-token storage is requested.
5. Missing Google configuration returns 503 with a recoverable UI error. Existing password authentication continues to work. Live OAuth still requires an operator-configured Google client and consent-screen/test-user setup; mocked tests do not establish that configuration or provider availability.

### Actual verification

- SQLite: new Google/session suite **16 passed / 179 assertions**, followed by the affected Google-only password-rejection case **1 passed / 26 assertions**. Earlier affected recovery/access/Admin-isolation run **30 passed / 277 assertions** includes overlapping Google/session cases; do not add these totals. Existing login file **9 passed / 72 assertions**, one MariaDB-only skip.
- Isolated MariaDB 10.4.32: dedicated loopback port **33331**, owned PID **11804**, datadir under `backend/storage/framework/testing/u013-mariadb`, schema `taqaddomi_testing`. Initial focused run passed 18/19 cases; a cancellation-handling failure was corrected and retested (**1 / 8 assertions**). Final affected Google/remember/lock subset **13 passed / 147 assertions**. Other device and recovery-lock cases passed in the earlier run; existing login/remember lock case additionally passed (**1 / 3 assertions**). No full backend regression.
- Five distinct mocked Microsoft Edge cases passed across the initial run and corrected checkbox-locator rerun. They cover unchanged visuals, Google navigation/CSRF/Remember Me, completion, unverified-account security actions, device revocation, Google-only safety, expiry/errors and Arabic dark mobile. One initial browser locator failure was fixed; the corrected case exited cleanly. These are **mocked Google/browser API checks**, not live Google OAuth or live development/demo account verification.
- Production build (including TypeScript), focused frontend lint and affected-file Pint passed. Initial runtime lacked enabled PDO SQLite; tests used `C:/php/php.exe -d extension=pdo_sqlite` directly. MariaDB exposed an implicit TIMESTAMP-default compatibility issue, corrected in the new unapplied migration using explicit application-written DATETIME fields. Existing fixtures were updated to propagate actual cookies/account generations; security assertions were retained.

Final security review added an additional device-revocation/password-change race test: revocation during the external password-safety check must prevent the subsequent credential mutation inside its user-locked transaction. Affected SQLite subset **3 passed / 22 assertions** and MariaDB subset **2 passed / 14 assertions**. This is the seventeenth new Google/session feature case; prior successful unrelated cases were not rerun. Only the owned isolated MariaDB instance was stopped after identity/PID verification.

The Postman collection includes all nine requests and a blank public device-reference variable, with browser-only OAuth instructions. No credentials, provider codes, cookies, generated databases or private media are committed. Unfinished F11 and unrelated middleware work remain separate. PHP 8.4 compatibility is maintained in source; actual execution here used PHP 8.5.11. No live Google consent or real external service delivery was executed.

## U01.4 — Final authentication integration

This is the current integration checkpoint, based on U01.3 `0dd68489934cbe28de91b27d2d9b672cbbf869aa`. Earlier sections retain historical verification results. No authentication feature, schema change, page redesign or future User Platform page was added here. `/app` remains intentional; email verification restricts documented operations, not entry to the platform.

### Complete endpoint inventory

All **21 endpoints** have prefix `/api/v1/user/auth`. Every POST uses the existing session CSRF proof. Successful authenticated reads and sensitive responses are private/no-store. OAuth callback uses session state and PKCE instead of a form CSRF token.

| Method | Path | Required authority / purpose |
| --- | --- | --- |
| GET | `/csrf-token` | Same-browser CSRF handshake. |
| POST | `/register` | Approved profile, age and password rules; private account. |
| POST | `/login` | Email or username/password; optional Remember Me. |
| GET | `/me` | Current unrestricted authenticated user; verified email not required. |
| POST | `/logout` | Authenticated user; ends current device/grant. |
| POST | `/forgot-password` | Generic public recovery request, purpose-specific rate limit. |
| POST | `/reset-password/validate` | Email/reset proof; non-consuming validity check. |
| POST | `/reset-password` | Valid single-use recovery proof and approved new password. |
| POST | `/verify-email` | Valid single-use email proof. |
| GET | `/verification-status` | Current user; verification state/resend countdown. |
| POST | `/verification-resend` | Current user; cooldown and delivery safeguards. |
| POST | `/change-password` | Current password and valid current session; preserves freshly rotated current login. |
| POST | `/google/redirect` | Login intent, or explicit authenticated/password-authorized link intent. |
| GET | `/google/callback` | Session-bound, expiring state/PKCE; fixed frontend destinations. |
| GET | `/google/pending` | Same-browser pending Google registration. |
| POST | `/google/complete` | Pending provider proof and required age/profile/unique username. |
| GET | `/google/connection` | Own connection/password-method flags. |
| POST | `/google/disconnect` | Current password; cannot remove the only sign-in method. |
| GET | `/sessions` | Own active devices; opaque references and current-device flag. |
| POST | `/sessions/{id}/revoke` | Owned device UUID; invalidates session and grant. |
| POST | `/sessions/revoke-others` | Current user/device; invalidates other device grants. |

### Real end-to-end results

Executed Laravel and React with installed Microsoft Edge, **without mocked application API responses**. Private `APP_ENV=integration` used MariaDB 10.4.32 on loopback **33332**, schema `taqaddomi_integration`, a schema-scoped account, a newly generated independent application key, and separate storage/cache/session/queue resources. Laravel ran on 8014, React on 5184 and a non-relaying local SMTP sink on 2526. `vite.integration.config.ts` provides only these isolated proxy targets. Development/demo connections were inspected read-only, not migrated or populated.

**Twelve distinct live checks passed**, recorded in [sanitized results](04-integration-results.json):

- Login/register screenshots against the corrected reference captures: byte-identical at 1440×1000.
- Missing/incorrect CSRF proofs return 419; CORS permits the configured origin and does not reflect an untrusted origin. A single configured allow-origin header may still appear on an untrusted request; browsers reject the origin mismatch.
- React registration, authenticated identity, immediate unverified `/app` access, private browser-session cookie, HttpOnly/SameSite flags and session-ID rotation.
- Real verification email delivered through local SMTP, explicit confirmation in React and rejection of reused proof. The successful lifecycle captured verification and reset messages; no external email was sent.
- React logout, email login and username login, followed by actual protected-API rejection after logout.
- Multiple independent browser contexts, current-device identification, individual revocation, 30-day remembered-cookie restoration and rejection of its old rotated secret/session binding.
- Authenticated React password change preserves the current session and invalidates another device.
- React password recovery/reset via the local inbox invalidates existing sessions, consumes the reset proof and allows the new password to sign in.
- Real administrator password **and TOTP** authentication, then bidirectional User/Admin cookie/guard isolation. The administrator was a newly enrolled isolated fixture; no administrative auth session was seeded or security step bypassed.
- Legacy bcrypt login, actual HTTPS compromised-password rejection and safe 503 for unavailable Google configuration. SQL inspection confirmed one bcrypt and three Argon2id temporary users; no existing hash was rewritten.
- Real session-management buttons revoke one/all-other devices and preserve the current device, with usable Arabic RTL/dark mobile rendering.
- A session-revocation success notice translates immediately when language is changed after the action.

Initial runner setup attempts corrected its PHP public-directory launch path, SMTP `MAIL_URL` null handling, Admin CSRF URL and temporary-session fixture assumptions. Completed lifecycle results were reused while remaining checks resumed; real throttle cooldowns were respected instead of disabling limits. Four temporary users and one temporary TOTP-enabled administrator existed only in the isolated database, including accounts from initial attempts. The successful lifecycle's local-message count in the JSON is not a total across discarded setup attempts. Private runtime configuration, generated credentials, OTPs, inbox proofs, cookies and database files are excluded from Git.

Two confirmed application problems were corrected:

1. Unauthenticated API requests without a JSON Accept header previously attempted a nonexistent HTML login route and returned 500. API guest handling now returns the existing JSON 401 contract. Focused SQLite regression: **1 passed / 4 assertions**, plus the real HTTP checks above.
2. Account-security success text previously remained in the action's original language after switching locale. Store the result kind and translate during rendering. The real locale check passed; the one affected existing mocked Edge case also passed after adding a regression assertion. No other previous mocked browser suite was repeated.

Production build/TypeScript, focused frontend lint and affected-file Pint passed. No full backend regression was run. Existing U01.1–U01.3 state/PKCE, age/privacy, exact expiry boundaries, concurrency and Google-account security results were reused where unchanged. **Google OAuth remains mocked-only**, not a live consent verification.

Live screenshots: [login](04-screenshots/login-live.png), [registration](04-screenshots/register-live.png), [unverified placeholder](04-screenshots/unverified-app-live.png), [Arabic dark security](04-screenshots/security-live-ar-dark.png). No reference CSS, fonts, geometry or assets were redesigned.

### Database readiness and pending commands

All **76 migrations** applied on isolated MariaDB. The two authentication migrations were also rolled back/reapplied only there with existing temporary account records, preserving user identities, hashes and visibility. Route caching and configuration caching succeeded using private integration cache paths; the temporary config cache was then removed. No migration was edited or added in U01.4.

Read-only persistent-environment audit on this checkpoint:

| Environment | Actual target | Pending authentication migrations | Mail / Google |
| --- | --- | --- | --- |
| Development | `local`, MariaDB `taqaddomi`, port 3306, uncached | `2026_12_12_000001_add_user_verification_reminder_timestamps`; `2026_12_12_000002_create_user_auth_devices` | `log` (rejected for auth-link delivery); Google unconfigured. |
| Persistent demo | `demo`, MySQL driver/MariaDB server `taqaddomi_demo`, port 3306, uncached | `2026_12_12_000002_create_user_auth_devices` | `array` (no real delivery); Google unconfigured. |

**The following write commands were not executed. Obtain explicit owner authorization first.** Open PowerShell in `C:/Users/Orange/Projects/taqaddomi/backend`. Reverify the named target and pending status; stop if they differ from the table.

Development:

```powershell
rtk proxy C:/php/php.exe artisan tinker --execute="dump(app()->environment(), DB::selectOne('SELECT DATABASE() AS database_name, @@port AS port'));"
rtk proxy C:/php/php.exe artisan migrate:status
# After explicit authorization, only for the verified taqaddomi target:
rtk proxy C:/php/php.exe artisan migrate --force
```

Persistent demo (existing private `.env.demo` and its independent key/resources):

```powershell
rtk proxy cmd /c "set APP_CONFIG_CACHE=storage/demo/framework/cache/config.php&& C:/php/php.exe artisan demo:generate --env=demo --confirm-database=taqaddomi_demo --check-target"
rtk proxy cmd /c "set APP_CONFIG_CACHE=storage/demo/framework/cache/config.php&& C:/php/php.exe artisan migrate:status --env=demo"
# After explicit authorization, only for the verified taqaddomi_demo target:
rtk proxy cmd /c "set APP_CONFIG_CACHE=storage/demo/framework/cache/config.php&& C:/php/php.exe artisan migrate --env=demo --force"
```

Do not use `migrate:fresh`, reset/generate the demo dataset, change keys, replace `.env` files or change administrator credentials. Migration adds the required fields/table; existing User sessions may require a new sign-in as described in U01.3.

### Deployment configuration and readiness

- Keep Argon2id available in the serving PHP runtime. Configure trusted CA roots and outbound HTTPS to Pwned Passwords; the live integration verified this service, while transport failure remains fail-closed. Never disable certificate verification or password safety checks. Actual execution used PHP 8.5.11; independent production PHP 8.4 execution remains unverified.
- Set a real SMTP transport or a local capture server for manual preview, with correct host/port/TLS and private credentials. Leave `MAIL_URL` unset/null if using separate SMTP fields; an empty URL can override the configured transport. `log` intentionally cannot deliver auth links and `array` does not provide a persistent inbox. Set `USER_FRONTEND_URL` to the actual user origin for verification/reset links and OAuth return destinations.
- Prefer the same-origin API reverse proxy. For direct cross-origin APIs, set `FRONTEND_URL` to the user origin and configure separate Admin origins in `ADMIN_FRONTEND_ORIGINS`; retain an explicit allowlist, credentials, CSRF and secure production cookies. Do not mix localhost/127.0.0.1 in one browser flow.
- Configure real `GOOGLE_CLIENT_ID`, `GOOGLE_CLIENT_SECRET` and exact `GOOGLE_REDIRECT_URI` privately, then perform a live consent/callback/link/unlink check with approved test users. No valid credentials were available in development/demo; none were fabricated. Missing configuration remains a recoverable error and does not block password login.
- Register Laravel Scheduler every minute. `schedule:list` confirmed `users:remind-verification` with overlap protection. Windows Task Scheduler should run `C:/php/php.exe artisan schedule:run` from the backend directory with the correct environment; demo requires its explicit `--env=demo` and isolated cache configuration. Scheduler service installation and external reminder delivery were not executed. Prior isolated reminder tests remain the evidence for due-reminder behavior.
- Production requires HTTPS, secure/HttpOnly cookies, stable private `APP_KEY`, database sessions, shared lock-capable cache, correct trusted-proxy configuration and `APP_DEBUG=false`. Redact OAuth callback queries and never log auth-link bodies, provider exchanges or credentials.

**Ready for subsequent User Platform feature development.** Persistent environment migrations, real mail delivery, scheduled execution and live Google consent remain operator deployment prerequisites, not claims of completed production rollout. Owned Laravel/Vite/SMTP processes exited cleanly on Windows, and only the isolated MariaDB PID was shut down after target verification. Existing servers/XAMPP, unfinished F11 work, development/demo accounts and unrelated backend changes were preserved. U02 was not started.
