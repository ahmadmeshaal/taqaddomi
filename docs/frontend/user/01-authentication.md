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
