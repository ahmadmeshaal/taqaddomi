# Implementation Progress — Taqaddomi Platform

**Last Updated:** 2026-12-21
**Current Branch:** `feature/U06.2-personal-analytics`
**Base Branch:** `feature/U06.1-personal-dashboard`

---

## Summary

U06.2 implements owner-only historical analytics below the preserved U06.1 dashboard: 7/30/90-day and bounded custom ranges, account-timezone logging charts, tracker/category breakdowns, historical Habit periods by unit, and preceding equal-length comparisons for Free/Premium. Twelve analytics and six affected dashboard cases passed on each of SQLite and isolated MariaDB across focused runs. Two distinct real Edge workflows passed, including desktop/light, Arabic mobile RTL/dark, tablet, filters and create/edit/remove refreshes; final range-clock validation was rechecked in the affected English workflow. Production build/TypeScript, focused lint and Pint passed. No migration or dependency was added. All 18 unrelated files and metadata hooks remain unchanged. This implementation is uncommitted and unpushed pending owner review; no next checkpoint was started.

U01.4 finalizes authentication integration from 0dd6848: twelve real Edge/React/Laravel/MariaDB/SMTP checks passed without mocked application APIs, covering the complete password lifecycle, non-blocking verification, native cookies/CSRF/rotation, multiple devices, Remember Me, actual session controls, legacy bcrypt and bidirectional Admin isolation through real password/TOTP. The real compromised-password service rejected a known breached password. Fixed only guest API requests incorrectly returning 500 without a JSON Accept header, and stale-language security success notices. Added one SQLite regression (1 passed / 4 assertions); the one affected mocked Edge case passed, as did build/TypeScript, focused lint and Pint. All 76 migrations and a populated isolated auth-migration upgrade passed; user identities/hashes/privacy were preserved. Development has two pending auth migrations; demo has only the ledger pending. Neither persistent database was modified. Google remains mocked-only; SMTP/Google/scheduler deployment prerequisites and exact authorized-update commands are documented. Login/register live captures remain byte-identical. Owned test servers were stopped, private configuration excluded; full regression and U02 were not started. Unrelated F11/backend work remains preserved.

U01.3 adds nine user Google/session endpoints with existing Socialite, session-bound state/PKCE, private age-checked Google registration completion, explicit password-authorized linking, safe disconnection and independent per-device remembered grants. Active sessions enforce 24-hour idle / seven-day absolute limits, 30-day non-sliding Remember Me, rotation, owned revocation and password/moderation invalidation. Corrected login/register desktop captures remain byte-identical. SQLite new-feature suite: 16 passed / 179 assertions; affected recovery/access/Admin-isolation suite: 30 passed / 277 assertions (overlapping new cases); existing login file: nine passed / 72 assertions and one MariaDB-only skip, whose lock case passed on MariaDB. Isolated MariaDB final affected subset: 13 passed / 147 assertions; remaining device/recovery-lock cases also passed in the earlier focused run, and cancellation was corrected/retested. Five distinct mocked Edge cases passed across initial run/corrected locator rerun; production build/TypeScript, focused lint and affected-file Pint passed. A final password-change/revocation race test also passed (SQLite affected subset 3/22 assertions; MariaDB 2/14). The owned isolated server was stopped after identity verification. One additive device-ledger migration is required before serving updated code. No live Google OAuth, real account mutations, development/demo migrations or full regression. Existing F11 and unrelated middleware edits remain excluded.

User reference correction: reproduced original login/create-account visual markup, Tailwind 3 configuration, CSS, navbar, tactile buttons, fonts and icons in scoped React presentation. Eight original/corrected Edge comparisons pass exact login card geometry/background checks with no horizontal overflow; full-page pixel differences are recorded, not claimed zero. All 7 distinct focused mocked Edge cases passed after fixing action accessible naming and Arabic mobile header/icon placement; final affected RTL case also verifies password visibility and icon mirroring. Initial run had 2 UI failures, both corrected. Playwright server teardown on Windows required interruption after case completion, so no clean runner-exit claim. Build/TypeScript and focused lint pass. No backend/security contracts, account data or unrelated F11 changes modified; no full regression. Required production differences and permanent exact-reference rule documented.

Verification-access review: confirmed the backend authenticated route groups and frontend /app route do not require verified email. The account screen is a temporary placeholder because user dashboard/tracking/profile/content/search pages are not implemented. Clarified bilingual placeholder/banner copy and documented feature-only restrictions. Added 3 SQLite tests / 24 assertions and 2 mocked Edge cases covering verified/unverified access and operation-level gates; build/TypeScript and focused lint passed. No backend permission behavior, account data or unrelated F11 changes modified; no full regression.

U01.2 adds single-use 24-hour email verification, resend/status, standard Laravel reset-token recovery, authenticated password changes, purpose-specific email request limits, credential/session revocation, reusable verified-user enforcement, and scheduled 24-hour/7-day reminders. Added one additive reminder-timestamp migration (isolated tests only), standard mail notification, bilingual React flows, shared password policy and documentation. SQLite: 13 recovery/isolation cases with 95 assertions plus 2 affected U01.1 cases with 31 assertions. Isolated MariaDB: 9 cases / 51 assertions. Fake-mail/breach checks, build/TypeScript, focused lint and 3 mocked Edge checks passed; no full regression, real emails or development/demo data changes. F11 and unrelated middleware edits remain excluded.

U01.1 implements session-based regular-user registration/login/me/logout/CSRF, private minimum-age registration, authoritative approved 8–128-character password policy, fail-closed compromised-password checks, user-only Argon2id with legacy bcrypt verification, Remember Me and isolated Admin authentication. Added bilingual reference-based React auth pages, locally packaged Plus Jakarta Sans, targeted tests and docs/frontend/user/01-authentication.md. Targeted SQLite, isolated MariaDB lock, Admin isolation, frontend build/lint and mocked Edge checks passed; no full regression or development/demo account changes. Pre-existing F11/middleware changes remain excluded.

U00 reference preparation: reviewed nine reference pages and captured nine desktop/one mobile screenshots using isolated Edge with external requests blocked. Added USER-DESIGN.md and the user reference/architecture guide with inventory, privacy/security gaps, feature roadmap and capture fidelity limitations. No user features or data mutations implemented; unfinished F11 and unrelated middleware changes remain outside U00.

R01.2 closes the bounded architecture review: frontend static import graph (98 files, no cycles), PHP import components (158 classes/traits/interfaces), model/relationship construction (40 models, 152 relations), jobs/events and route registration (222 routes, no registration issues) reviewed. Removed only the unreferenced legacy frontend API client; retained framework-discovered code and documented non-critical debt, analysis limits and the F11 integration plan. No development/demo data or unrelated F11/middleware changes were included.

R01.1 checkpoint: extracted taxonomy reads into `TaxonomyQueries` and consolidated decimal-string money formatting across billing and marketplace. Taxonomy SQLite verification passed (5 tests, 82 assertions), frontend build/TypeScript and focused lint passed, and 8 formatter boundary assertions passed. Module boundary review is recorded in the architecture guide; exhaustive dead-code/cycle and line-level model/job/event review remains incomplete. F11 and unrelated middleware changes remain excluded. No full regression or development/demo data changes.

R01 checkpoint: moved the uncached administrative inspection request lifecycle into `features/admin/api/useInspection.ts`, retaining the content export for compatibility. Added coding conventions and a scoped architecture review. The user authorized starting before F11 completion; existing F11 and account-access middleware changes remain outside this checkpoint. Frontend build/TypeScript and focused lint passed. The existing mocked Edge test for all operations read sections passed; full backend regression was not run because backend behavior was unchanged. Further architecture review and backend controller simplification remain tracked in the architecture guide.

This document tracks the implementation status of all prompts for the Taqaddomi platform backend.

Persistent development instructions are in [AGENTS.md](AGENTS.md); see the [development workflow](docs/development-workflow.md) for verification selection. Prompts 24–26 use targeted verification, 27 integration verification, 28 Postman validation, 29 essential coverage gaps, 30 OpenAPI validation, and 31 full SQLite/MariaDB regression. Mandatory security/database checks and task-specific requirements still apply.

## Development workflow optimization — 2026-12-06

Documentation-only follow-up to Prompt 18 commit `c2532ae3c66071df6402a3388c3a87b45f3e136d`. Added root `AGENTS.md` with persistent context-efficiency, implementation, security, test-selection, database-safety, documentation, Git, and reporting rules, preserving the local RTK instruction. Added the workflow guide and linked the progress records. Validation covers documentation content, relative links, changed-file scope, and whitespace. No application tests or full regression were run for this documentation-only task; the recorded Prompt 18 results and unresolved limitations remain unchanged. Prompt 19 has not been started.

---

## Prompt 01-08: Foundation & Core Features

| Prompt | Title | Status | Branch | Notes |
|--------|-------|--------|--------|-------|
| 01 | Laravel 12 Project Setup | ✅ Complete | main | PHP 8.4, Laravel 12, MariaDB |
| 02 | Database Schema (Core) | ✅ Complete | main | Users, roles, permissions, sessions |
| 03 | User Authentication | ✅ Complete | main | Web guard, email verification, password reset |
| 04 | Admin Models & Relationships | ✅ Complete | main | Admin, AdminTwoFactor, AdminSession models |
| 05 | Admin Authentication REST APIs | ✅ Complete | main | Login, 2FA verify, me, logout, reauth |
| 06 | Admin Session Management | ✅ Complete | main | Separate admin_sessions table, CSRF rotation |
| 07 | Security Events & Rate Limiting | ✅ Complete | main | security_events table, configurable throttle |
| 08 | Admin Middleware & Guards | ✅ Complete | main | EnsureAdminAuthenticated, auth_version check |

---

## Prompt 09: Admin Authentication REST APIs (Completed)

**Branch:** `main` (merged)

### Completed Features
- ✅ POST `/api/v1/admin/auth/login` — Password validation, creates pending state
- ✅ POST `/api/v1/admin/auth/2fa/verify` — TOTP + recovery code verification
- ✅ GET `/api/v1/admin/auth/me` — Current admin + session info
- ✅ POST `/api/v1/admin/auth/logout` — Session destruction, CSRF rotation
- ✅ POST `/api/v1/admin/auth/reauth` — Reauthentication for sensitive actions
- ✅ TOTP replay protection via `last_used_time_step`
- ✅ Rate limiting: 5 attempts / 15 min per admin
- ✅ Security events: login_success, 2fa_failed, reauth_success/failed

### Tests (28 passing)
- AdminLoginTest (7 tests)
- AdminTwoFactorVerificationTest (13 tests)
- AdminReauthenticationTest (5 tests)
- AdminMeTest (3 tests)
- AdminLogoutTest (2 tests)

---

## Prompt 10: Admin Two-Factor Enrollment & Recovery (CURRENT)

**Branch:** `feature/10-admin-two-factor`

### Completed Features

#### Database Migration
- ✅ `2026_12_05_090921_add_auth_version_to_admins_table.php`
  - Added `auth_version` BIGINT UNSIGNED DEFAULT 1
  - Enables targeted session invalidation on credential rotation

#### Model Updates
- ✅ `Admin.php` — Added `auth_version` to `$fillable` and `$casts`
- ✅ `AdminTwoFactor.php` — Added `admin_id` to `$fillable`

#### Service Layer
- ✅ `TwoFactorService.php` — Complete rewrite with:
  - `verifyWithResult()` — Returns enum: TOTP / RECOVERY_CODE / INVALID
  - `generateEnrollmentData()` — Creates secret + 10 recovery codes
  - `verifyTotpForEnrollment()` — Validates TOTP during enrollment
  - `saveEnrollment()` — Transactional save with row locks
  - `regenerateRecoveryCodes()` — API endpoint logic with reauth
  - `resetTwoFactor()` — Emergency reset logic
  - Generates TOTP secret (32 Base32 chars)
  - Generates recovery codes (20 hex chars, 80 bits each)
  - Individual bcrypt hashing of recovery codes
  - Single-use consumption with array reindexing

#### Controllers
- ✅ `AuthController.php`
  - `login()` — Checks 2FA enrollment, returns `two_factor_required`
  - `reauthenticate()` — Uses `verifyWithResult()`, tracks method
- ✅ `TwoFactorController.php`
  - `status()` — Returns 2FA status, recovery codes remaining, low indicator
  - `regenerateRecoveryCodes()` — Requires recent reauth, rate limited (3/24hr)

#### Middleware
- ✅ `EnsureAdminAuthenticated.php`
  - Validates `admin_auth_version` matches current `admin.auth_version`
  - Rejects stale sessions after credential rotation

#### Routes
- ✅ `GET /api/v1/admin/auth/2fa/status`
- ✅ `POST /api/v1/admin/auth/2fa/recovery-codes/regenerate`

#### Artisan Commands
- ✅ `admin:setup-super-2fa` — Enhanced with:
  - Security event logging (`admin_2fa_enabled`)
  - Targeted session invalidation
  - Unconfirmed record cleanup
  - Password strength validation
  - TOTP verification with replay protection
  - Recovery code generation (10 codes)
  - Preserves existing Super Admin enrollment

- ✅ `admin:setup-2fa {email?}` — New command for ordinary admins:
  - Validates admin role (not super_admin)
  - Trusted operator confirmation
  - Secure password prompt
  - TOTP enrollment with verification
  - Targeted invalidation
  - Security event with metadata

- ✅ `admin:reset-2fa {email?}` — New emergency recovery command:
  - Ordinary admins only (Super Admin separate procedure)
  - Explicit confirmation + reason required
  - Full credential rotation (secret + password + recovery codes)
  - TOTP verification of new secret
  - Increments auth_version
  - Security event + audit log
  - Displays new recovery codes once

#### Security Events
- ✅ `admin_2fa_enabled` — Successful enrollment (CLI)
- ✅ `admin_2fa_failed` — Invalid TOTP/recovery code
- ✅ `admin_login_success` — Full authentication (method tracked)
- ✅ `admin_recovery_code_used` — Code consumed (remaining count)
- ✅ `admin_recovery_codes_regenerated` — API regeneration
- ✅ `admin_2fa_reset` — Emergency reset (reason, sessions invalidated)
- ✅ `admin_reauth_success` / `admin_reauth_failed`

#### Audit Logs
- ✅ `admin.2fa_enrolled` — CLI operator enrolls admin
- ✅ `admin.2fa_reset` — CLI operator resets admin 2FA
- ✅ `admin.recovery_codes_regenerated` — Admin regenerates own codes

#### Rate Limiting
- ✅ `admin-login` — 5/15min (IP+email)
- ✅ `admin-2fa` — 5/15min (admin_id)
- ✅ `admin-reauth` — 5/15min (admin_id)
- ✅ `admin-recovery-regeneration` — 3/24hr (admin_id)
- ✅ `admin-routes` — 20/15min (IP)

### Prompt 10.1 verification

Administrative HTTP tests now carry the encrypted session cookie across requests and check its replacement on authentication and logout. Administrative sessions use `admin_sessions` in both testing and application environments. Duplicate or placeholder cases were consolidated into assertions against HTTP responses, database rows, and independent clients.

The test suite covers reauthentication, recovery-code reuse, TOTP replay, session isolation and expiration, credential reset, and `auth_version` invalidation. It also verifies that failed reauthentication does not consume the second factor and that the TOTP used for enrollment cannot be replayed.

The dedicated MariaDB run verifies InnoDB lock timeouts with two independent connections, replay rejection after the first transaction commits, and credential-reset serialization. See the [authentication verification guide](docs/backend/auth/02-admin-two-factor.md#automated-tests) for the test setup.

| Regression run | Total | Passed | Failed | Skipped | Assertions |
|---|---:|---:|---:|---:|---:|
| SQLite | 100 | 93 | 0 | 7 | 726 |
| MariaDB 10.4.32 | 100 | 100 | 0 | 0 | 1,011 |

The SQLite skips are the InnoDB row-lock test, five demo-data tests that require a dedicated migrated MariaDB schema, and one MariaDB domain-relationship test.

### Documentation
- ✅ `docs/backend/auth/02-admin-two-factor.md` — Complete reference
- ✅ `docs/backend/postman/taqaddomi-admin-auth.postman_collection.json` — 12 test scenarios

---

## Prompt 11 — Administrative authorization and session security

Branch: `feature/11-admin-authorization`. The Prompt 10.1 baseline at `6af7467` reproduced 100 passing MariaDB tests and 1,011 assertions. SQLite reproduced 93 passing tests, seven skips, and 726 assertions. The prior security scenarios remain in the regression suite.

Prompt 11 adds fixed role capabilities and Gates, administrative authorization middleware, session-scoped recent verification with atomic single-use consumption, and owned-session listing and revocation. An additive migration publishes safe session metadata and protects revocation against stale writes. Account-wide invalidation uses the existing credential generation. See the [authorization guide](docs/backend/auth/03-admin-authorization-security.md) and the [Postman collection](docs/backend/postman/taqaddomi-admin-auth.postman_collection.json).

| Regression run | Total | Passed | Failed | Errors | Skipped | Assertions |
|---|---:|---:|---:|---:|---:|---:|
| SQLite | 114 | 106 | 0 | 0 | 8 | 1,006 |
| MariaDB 10.4.32 | 114 | 114 | 0 | 0 | 0 | 1,299 |

The two MariaDB concurrency tests passed with 22 assertions across independent InnoDB connections. They exercised credential reset, TOTP and recovery-code replay, atomic consumption of recent proof, and stale-session writes after revocation. SQLite skips those two engine-specific tests, five demo-data cases that need a dedicated migrated MariaDB schema, and one MariaDB domain-relationship test. All eight run on MariaDB.

`php artisan route:list --path=api/v1/admin -vv` confirmed the 12 routes and the administrative middleware stack. Prompt 12 awaits a separate request.

## Prompt 12 — Dashboard overview and analytics

Branch: `feature/12-dashboard-overview`, based on Prompt 11 commit `f27cbb47bc7506e5da596bb3ebf7a3457c363580`. Before running tests, verified `2026_12_05_120000_add_admin_session_security_metadata` in the migration ledger of the dedicated `taqaddomi_testing` MariaDB instance. The Prompt 11 checkpoint reproduced on both isolated engines.

Twelve read-only administrative APIs return KPI summaries, comparisons, zero-filled series, authorized activity, and queue counts. WAPM counts distinct tracker owners by documentation creation time in Sunday-based reporting weeks. The existing 70-permission catalog governs access. The scope-aware cache never substitutes for route authorization. Chart queries and commerce/AI decimal aggregates passed with both engines. No dashboard migration or index was added.

| Regression run | Total | Passed | Failed | Errors | Skipped | Assertions |
|---|---:|---:|---:|---:|---:|---:|
| SQLite | 123 | 115 | 0 | 0 | 8 | 1,316 |
| MariaDB 10.4.32 | 123 | 123 | 0 | 0 | 0 | 1,609 |

The nine dashboard tests contributed 310 assertions in the final regression. SQLite skipped two InnoDB concurrency tests, five demo-data tests requiring a dedicated migrated MariaDB schema, and one MariaDB-dependent domain relationship test. MariaDB exercised all eight. Laravel listed all 12 dashboard routes with the administrative middleware, and Pint passed for the affected PHP files.

See the [dashboard API guide](docs/backend/admin/01-dashboard-overview-analytics.md) and the updated [Postman collection](docs/backend/postman/taqaddomi-admin-auth.postman_collection.json). Prompt 13 awaits a separate request.

## Prompt 13 — Administrative users management

Branch: `feature/13-users-management`, based on Prompt 12 commit `9ae67a6251e6378de78f198d356c86205b0ec3a3`. The prior checkpoint reproduced on SQLite and on the isolated MariaDB instance.

Ten administrative endpoints provide user lookup, statistics, allowlisted details, activity and moderation history, warnings, suspensions, bans, and specific restorations. The additive migration adds a regular-user credential generation, recorded issuing authority, and durable idempotency receipts. The scheduled expiry command reconciles elapsed suspensions every minute. The existing 70-permission catalog is used throughout.

| Regression run | Total | Passed | Failed | Errors | Skipped | Assertions |
|---|---:|---:|---:|---:|---:|---:|
| SQLite | 134 | 125 | 0 | 0 | 9 | 1,525 |
| MariaDB 10.4.32 | 134 | 134 | 0 | 0 | 0 | 1,836 |

The new InnoDB test used two connections and 18 assertions to verify that duplicate and conflicting account actions wait on the account lock, do not overwrite a committed ban, and safely resolve expiry versus reversal. SQLite skips that test and the eight engine-dependent cases from Prompt 12. MariaDB ran all nine. Pint passed for affected PHP files. Laravel listed all ten user routes and the every-minute schedule.

The [user management API guide](docs/backend/admin/02-users-management.md) and [Postman collection](docs/backend/postman/taqaddomi-admin-auth.postman_collection.json) describe the endpoint, role, privacy, and scheduler requirements. Regular-user sign-in and restricted access to notices and appeals depend on future APIs.

## Prompt 14 — Administrator management and enrollment

Branch `feature/14-admins-management` starts at Prompt 13 commit `2cfafbef2e60680fd29d4265cec1673e7d66f65a`. The unmodified baseline reproduced on isolated MariaDB 10.4.32 (134 passed, 1,836 assertions) and SQLite (125 passed, 9 engine/schema skips, 1,525 assertions).

The module registers 13 Super Admin management routes and three restricted enrollment routes. It adds `admin_invitations` and `admins.recovery_required`, hashes 256-bit invitation tokens, confirms mandatory TOTP and returns ten one-time recovery codes. Deactivation and bulk session revocation invalidate the target's credential generation. See the [administrator API guide](docs/backend/admin/03-administrators-management.md).

Remote security recovery remains closed (`RECOVERY_VERIFICATION_UNAVAILABLE`, 503) until an independent recipient identity-verification procedure is approved. Trusted operator recovery through `admin:reset-2fa` remains available. Do not represent remote recovery as completed.

Final isolated SQLite regression: **137 passed, 0 failed, 10 skipped, 1,691 assertions**. The ten skips are two pre-existing administrative MariaDB lock tests, one administrator-invitation InnoDB lock test, one user-moderation InnoDB lock test, five MariaDB demo-schema tests, and one MariaDB domain-relationship test. Each engine-specific scenario passed in the dedicated MariaDB suite. Final isolated MariaDB 10.4.32 regression: **147 passed, 0 failed, 0 skipped, 2,007 assertions**. The new invitation issuance test used separate InnoDB connections, observed a bounded lock timeout, and confirmed that reissue left one effective invitation. Remote identity verification and real production mail delivery remain external dependencies.

## Prompt 15 — Categories and tags management

Based on verified Prompt 14 commit `f5d435caaf5a2dc0f1e29085748305a84f8ec3ce`. Both previous baselines reproduced: MariaDB 147/147 with 2,007 assertions; SQLite 137 passed, ten skips and 1,691 assertions.

Fourteen administrative taxonomy endpoints implement bilingual categories, normalized tag display names, immutable unique slugs, conservative icon identifiers, pagination, aggregate usage, metadata updates and reversible lifecycle changes. Existing permissions grant both administrative roles access. Mutations and mandatory audits share transactions; no-op lifecycle retries add no duplicate audit. Category, interest and tracker-tag relationships remain intact. Existing active scopes are reserved for future association APIs. No schema migration, frontend or Prompt 16 work was added.

Final regression: **MariaDB 10.4.32: 153 passed, 0 failed, 0 errors, 0 skipped, 2,097 assertions. SQLite: 153 total, 142 passed, 0 failed, 0 errors, 11 skipped, 1,773 assertions.** SQLite skips the ten prior engine/schema cases documented under Prompt 14 plus the new taxonomy unique-index and row-lock contention test. All eleven ran successfully on isolated MariaDB at port 33322, schema `taqaddomi_testing`. Independent connections verified duplicate-slug contention and lifecycle row-lock waiting for both tables. Existing security and seeder regression coverage passed. The category listing count query uses one database query; MariaDB EXPLAIN uses existing taxonomy/tracker/pivot indexes. No new index is required by those plans.

The [taxonomy guide](docs/backend/admin/04-categories-tags-management.md) and existing Postman collection document all routes, validation, duplicate creation returning 422, idempotent lifecycle, cache freshness and future integration requirements. Existing Prompt 14 remote recovery and external delivery limitations remain unresolved. No optimistic stale-edit detection or creation receipt replay is claimed. The taxonomy controller consolidates equivalent category/tag behavior and reuses existing permission Gates instead of duplicating policy classes.

## Prompt 16 — Tracker and entry moderation

Based on verified Prompt 15 commit `91d54014e186208d230c799d2c18421533e6ebce`. Baselines reproduced before implementation: MariaDB 153 passed/2,097 assertions; SQLite 142 passed/eleven skips/1,773 assertions. All testing uses a dedicated SQLite file or isolated MariaDB 10.4.32 instance on port 33323, schema `taqaddomi_testing`.

Sixteen routes implement privacy-aware tracker/entry metadata, retained aggregate statistics, authorized lifecycle/habit history, safe media metadata, report-scoped inspection and reversible distribution restrictions. Resource policies and exact-target open-report checks apply to both roles. Private-content disclosure requires mandatory audit; no Super Admin privacy bypass exists. Owner lifecycle, content, activity dates, streak eligibility, taxonomy and media remain intact. Shared-list metadata excludes private candidates and rejects text search and private owner/activity filtering. Numeric-ID search is supported. Full public feeds, private browsing, block/follow/membership access and protected media delivery remain future integration points; this module must not be described as a complete user-facing visibility engine.

The additive content-receipt migration reuses Prompt 13 actor/target/fingerprint semantics. Repeated active restrictions create no duplicate action or notification. Restorations preserve inherited restrictions; higher-authority reversals require fresh single-use proof. Independent MariaDB connections exercise the actual service with competing restrictions, restoration and parent/child operations. Listing query counts remain bounded. Existing indexes support representative tracker, entry and moderation lookup plans.

Final regression: **MariaDB 164 passed, 0 failed, 0 errors, 0 skipped, 2,251 assertions. SQLite 164 total: 152 passed, 0 failed, 0 errors, 12 skipped, 1,918 assertions.** SQLite skips the eleven prior engine/schema cases documented under Prompt 15 plus the new content-service concurrency test, which needs independent InnoDB connections. All twelve passed on isolated MariaDB. Pint and whitespace checks passed. All nine tracker and seven entry routes were inspected. The receipt migration was confirmed applied to the isolated test database. See [tracker/entry guide](docs/backend/admin/05-trackers-entries-management.md). Prior CAPTCHA, remote recovery, production invitation delivery, React enrollment, invitation double-confirmation, user.access adoption, restricted notice/appeal access, PHP 8.4/MySQL runtime verification and taxonomy stale-edit limitations remain unresolved. Prompt 17 is not started.

## Prompt 17 — Posts and comments management

Based on verified Prompt 16 commit `8708fc728272abfb4f8416f4cb0923ddc2467e7b`. Both baselines reproduced before implementation: MariaDB 164 passed/2,251 assertions; SQLite 152 passed/twelve skips/1,918 assertions. Testing uses isolated SQLite or dedicated MariaDB 10.4.32 at port 33324, schema `taqaddomi_testing`.

Nine post and seven comment APIs extend the existing shared access, moderation, exact-target report, receipt and notification services. Standalone and source-linked publication eligibility remain separate from direct moderation. Private/minor authors are excluded before ordinary pagination; restricted post/root branches are excluded from comment candidate totals. Reports do not grant private source progress or sibling access. Soft-deleted roots remain tombstones, surviving eligible replies retain their own paths, and malformed one-level relationships fail closed. Reversal cannot revive deleted content or remove inherited restrictions.

No new schema or permission is introduced. Content notifications add safe resource references/reason to the existing after-commit payload. The inherited linked-post helper now checks actual publication status; its previous synthetic fixture was corrected to explicitly create a published post. Existing tracker/entry behavior remains covered. Direct/effective restriction aggregates do not claim full future feed visibility. Numeric ID search only; private text and owner-history searching remain unavailable.

Targeted HTTP tests cover all sixteen routes, audit failure preventing disclosure, mutation rollback, private/minor scopes, source inheritance, tombstones, malformed replies, media, engagement preservation, CSRF, receipts, notifications, authority and bounded query counts. Independent InnoDB connections exercise actual service contention for posts/comments, source-entry versus post restoration, post versus comment restoration, parent/reply actions and receipt retries. Existing indexes support representative post, root/reply, reaction and moderation plans. The actual privacy-filtered post/comment EXPLAIN plans have 16/33 rows respectively and use existing primary, publication and moderation indexes; no unsupported scale guarantee or new index is claimed.

Final regression: **MariaDB 176 passed, 0 failed, 0 errors, 0 skipped, 2,450 assertions. SQLite 176 total: 163 passed, 0 failed, 0 errors, 13 skipped, 2,103 assertions.** SQLite skips seven independent InnoDB concurrency cases (two admin-authentication, one invitation, one user moderation, one taxonomy, one tracking-content and one social-content), five MariaDB demo-schema cases and one MariaDB domain-relationship case. All thirteen passed on isolated MariaDB. Pint and whitespace checks passed; Laravel listed nine post and seven comment routes, and the Postman collection contains all sixteen requests plus eleven negative scenarios.

See [social management guide](docs/backend/admin/06-posts-comments-management.md) and updated secret-free Postman folders. Existing CAPTCHA, independent recovery verification, production invitation delivery, React enrollment, simultaneous invitation-confirmation testing, user.access adoption, restricted notices/appeals, feed/follow/block/membership integration, protected media delivery, taxonomy stale-edit detection and independent PHP 8.4/MySQL execution remain unresolved. Prompt 18 is not started.

## Upcoming Prompts

| Prompt | Title | Status | Dependencies |
|--------|-------|--------|--------------|
| 14 | Administrator Management REST APIs | ⏳ Pending | 13 |

---

## Prompt 18 — Reports and centralized moderation

Continues verified Prompt 17 commit `595b699808878482f990e4cb0b6cf0759e2bf5d2` on `feature/18-reports-moderation`. Before implementation, isolated MariaDB reproduced 176 passed / 2,450 assertions. An independent temporary archive of the exact base commit also reproduced SQLite 163 passed / 13 skips / 2,103 assertions; its first baseline terminal result had not been retained.

Twenty administrative endpoints implement safe report metadata, queue ordering, assignment/claim/release, priority, protected escalation, audited exact-target evidence, append-only case history, existing-service moderation dispatch, resolution/dismissal, controlled reopening, cross-target action metadata/statistics and authorized reversal. The 70-permission catalog is unchanged. Current assignment uses additive fields rather than reinterpreting historical reviewer fields. Earlier report-context moderation APIs now enforce explicit current assignment. Messages and future commerce targets expose safe references only; arbitrary evidence JSON and private downloads remain unavailable.

The additive assignment/escalation migration preserves existing records and introduces only the measured reviewer/status index. Workflow history and receipts reuse existing audit/receipt tables. Permanent account receipt retries now require fresh single-use proof; current assignment and issuer authority are checked before replay. Failed mandatory audits roll back mutations or block disclosure. Database notifications are queued after commit without duplicating domain moderation notices.

See the [complete API, security, concurrency, deployment and verification guide](docs/backend/admin/07-reports-moderation-management.md). Existing unresolved remote recovery, invitation delivery and simultaneous confirmation, CAPTCHA, regular-user access, public feeds, follow/block/membership, protected media and independent PHP 8.4/MySQL requirements remain unchanged. Prompt 19 Account Appeals is not started.

Final regression: **MariaDB 10.4.32: 193 passed, zero failed/errors/skipped, 2,785 assertions. SQLite: 193 total, 179 passed, zero failed/errors, 14 justified skips, 2,418 assertions.** The 13 previous SQLite engine/schema skips remain, plus the new report-workflow contention case; all 14 run successfully on MariaDB. Runtime is PHP 8.5.11. Independent PDO connections exercised real workflows, assignment/evidence races, closure/action races, direct/report moderation and duplicate escalation/receipts. Separate disposable migration harnesses passed clean setup, historical-record upgrade preservation, rollback and reapplication on both engines. Pint, route listings, Postman JSON and whitespace checks passed. No Super Admin credentials or production/test environment configuration were changed.

## Prompt 19 — Account appeals management

Verified ancestry includes Prompt 18 `c2532ae3c66071df6402a3388c3a87b45f3e136d` and workflow `f1fe13b5f27d26d6a05bc59fb5f2973022593bc1`. Eleven administrative appeal APIs implement scoped metadata/statistics, audited current-reviewer statement inspection, assignment/release/escalation, durable history and authorized approval/rejection. Approval uses the existing reversal dispatcher/service; inactive actions conflict, other restrictions and voluntary account states remain protected, and permanent approval receipts require fresh single-use proof. No permission-catalog change or user-facing appeals API was introduced.

The additive assignment/escalation migration preserves historical reviewer fields and owner/action uniqueness. Upgrade/rollback, historical-field preservation and assignment FK enforcement passed on both test engines. See [appeals guide](docs/backend/admin/08-account-appeals-management.md) and updated Postman examples for contracts and deployment requirements.

Final distinct targeted coverage: **SQLite: 58 tests, 57 passed, one justified InnoDB skip, zero failed/errors, 998 assertions. MariaDB 10.4.32: 58 passed, zero failed/errors/skipped, 1,018 assertions.** Includes new appeal tests plus directly affected user moderation, report, authorization, reauthentication and dashboard tests. Independent InnoDB service races cover competing claims, approval/rejection and approval versus direct restoration in both orders. Full baseline/regression was not rerun; scheduled full regression remains due at Prompt 21. Prior unresolved limitations are retained. Prompt 20 is not started.

## Prompt 20 — Creators and creator applications

Verified base `bd91bd4317a8111803d38f1db1019932c163960f` includes the preceding implementation and AGENTS.md. Fifteen Super Admin-authorized APIs implement creator application metadata, explicit review ownership with unchanged pending/approved/rejected/withdrawn statuses, audited private experience inspection, atomic approval/rejection, creator lifecycle, statistics and safe commercial aggregates. The 70-permission catalog is unchanged. New `CreatorEligibility` reuses account/age verification for application approval, restoration and future commercial APIs; stored creator status, account restrictions and publication/entitlement states remain independent. Revocation requires fresh single-use proof, including receipt retries. No existing profile can be revived by application approval, and books/products/purchases are preserved.

The additive review-assignment migration preserves historical reviewer fields and profile ownership uniqueness. Upgrade, rollback, constraints and history preservation passed on both engines. See [creator management guide](docs/backend/admin/09-creators-management.md) and updated Postman collection for all contracts and Prompt 21 integration requirements.

Final distinct targeted verification: **SQLite 63 cases: 62 passed, one justified InnoDB skip, zero failed/errors, 1,167 assertions. MariaDB 10.4.32: 63 passed, zero failed/errors/skipped, 1,184 assertions.** Actual services and independent connections exercised competing approvals, approval/rejection, approval/account suspension and restore/revoke races. Related account moderation, authorization, reauthentication, dashboard, report and appeal tests passed. Full baseline/regression was intentionally deferred; full regression remains due at Prompt 21. Runtime PHP 8.5.11; independent PHP 8.4/MySQL and prior integration limitations remain outstanding. Prompt 21 is not started.

Prompt 20.1 finalized the existing work without repeating verified application tests. Route/middleware, Pint, Postman JSON, documentation links and whitespace checks passed. The completed temporary Postman generator and isolated MariaDB/test-ini resources were removed after verified shutdown of port 33327/PID 13980; XAMPP port 3306 remained responsive.

## Prompt 21 — Books and marketplace management

Verified base includes Prompt 20 commit `ee7edb7ccc9cba8702cac16152fd717345ed72de` and AGENTS.md checkpoint `f1fe13b5f27d26d6a05bc59fb5f2973022593bc1`. Implemented 22 administrative endpoints on `feature/21-marketplace`, preserving the 70-permission catalog and all previous authentication/security functionality. Books keep independent generation/export/moderation state; private authored inspection requires exact current review ownership and mandatory audit. Source trackers/manifests and file paths remain protected. Version decisions preserve immutable snapshots and purchase references; product restoration preserves publication intent and rechecks commercial eligibility. Demo-only revocation consumes fresh proof even on receipt retries; monetary totals remain decimal-safe and currency-separated.

Additive migration `2026_12_06_210000_add_marketplace_review_integrity` is required before deployment. It adds current assignment, approval integrity stamps and pre-suspension publication intent without inferring historical evidence. Upgrade/rollback, retained rows and constraints are tested. See the [implementation guide](docs/backend/admin/10-books-marketplace-management.md), updated commerce database documentation and Postman collection (22 endpoints, 22 negative examples).

Final verification: focused marketplace and directly affected security/moderation/creator/dashboard suites passed on both engines. Independent MariaDB actual-service contention verifies approval/rejection, approval/creator suspension in both orders, product restore/new restriction, purchase revocation and approval/product suspension. Initial full runs identified implicit owner/reviewer fixtures leaked by new tests outside rollback and a retained security event in the prior creator-concurrency fixture; owned-record cleanup and assertions were corrected. The seven cases covering the final creator-cleanup/demo failure passed on MariaDB. **Complete SQLite: 239 total, 222 passed, 0 failed/errors, 17 justified engine skips, 3,279 assertions. Complete MariaDB: 239 passed, 0 failed/errors/skipped, 3,709 assertions.** A diagnostic engine overlap cleared shared fake-storage files; final engine verification was sequential. The guide explains all engine-specific skips; every case passed on MariaDB. Runtime PHP 8.5.11, isolated MariaDB 10.4.32 port 33328/datadir `backend/storage/p21-mariadb`, tracked PID 12460; independent PHP 8.4/MySQL and prior integration limitations remain outstanding. No Prompt 22 work has started.

Pint, all 22 protected routes, Postman JSON/body/route matching (22 endpoint requests plus 22 negative examples), documentation links and whitespace checks passed. Cleanup reverified the isolated server's physical directory, port and PID, shut down only PID 12460/port 33328, confirmed exit and removed 29 owned temporary resources, including the completed Postman generator, logs, test ini and datadir. XAMPP port 3306 remained responsive. The ordinary ignored SQLite test database was retained. Apply the new additive migration before deployment; storefront, real payments, payouts, protected delivery and full PDF/malware inspection remain outside this phase. Ready for Prompt 22; it has not been started.

## Prompt 22 — Plans, subscriptions and feature entitlements

Verified clean base and remote ancestry at `4790b7744b1aae2baa7f9a53802cc77c9de505ca`, including AGENTS.md, without rerunning the full baseline. Fifteen administrative APIs implement guarded Free/Premium configuration, demo grants, immediate cancellation, bounded extension, statistics/history and user entitlement inspection. The 70-permission catalog is unchanged; all plan/subscription permissions remain Super Admin-only. Every mutation consumes fresh single-use proof, including receipt retries. The exact six-key feature schema is validated, Free cannot be disabled or made paid, slugs are stable, and decimal prices use strings/Brick Math.

Additive migration `2026_12_06_220000_add_subscription_terms_snapshot` adds nullable frozen terms and capture time. No historical terms are invented; unknown legacy records are retained and fall back to Free. Existing snapshots/periods survive plan edits/deactivation, and expiry is enforced at resolution time. The shared regular-user lock prevents overlapping paid grants and serializes plan/subscription mutations; account/Creator eligibility and subscription entitlements remain independent. No billing, user checkout, quota consumption or provider execution is added. See the [guide](docs/backend/admin/11-plans-subscriptions-management.md), commerce database documentation and Postman collection (15 endpoints, 15 essential negative examples).

Actual distinct targeted results: **SQLite 64 total, 63 passed, one justified InnoDB skip, 0 failed/errors, 1,211 assertions. MariaDB 10.4.32: 64 passed, 0 failed/errors/skipped, 1,230 assertions.** New HTTP/entitlement, migration preservation and concurrency tests passed alongside related authorization, recent reauthentication, account moderation, creator, marketplace and dashboard tests. Independent InnoDB actual-service races verified competing grants, cancellation/extension and plan deactivation/grant contention, including post-commit outcomes, fresh proofs, notification deduplication and owned fixture cleanup. The initial validation batch hit the real limiter; coverage now verifies 429 before advancing time. Engines ran sequentially. Full regression was intentionally not repeated; Prompt 21 remains the latest full checkpoint and Prompt 24 is next scheduled. Runtime PHP 8.5.11; independent PHP 8.4/MySQL and prior integration limitations remain outstanding. Isolated MariaDB used port 33329/datadir `backend/storage/p22-mariadb`, tracked PID 2856.

Affected-file Pint, all 15 expanded route protections, Postman JSON/body/route matching, documentation links and whitespace checks passed. Cleanup reverified the isolated port, physical datadir and PID, shut down only PID 2856/port 33329, confirmed exit and removed 16 owned temporary resources (including the completed Postman generator, logs, test ini and datadir). XAMPP port 3306 remained responsive, and the normal ignored SQLite test file was retained. Apply the additive migration before deployment; legacy term reconciliation, future user-service adoption, real billing and AI usage/provider enforcement remain separate work. Ready for Prompt 23; it has not been started.

## Prompt 23 / 23.1 — AI management, usage analytics and configuration

Continued verified base `e441bb950b993b1a87d25fe27795e488e9c7c850` on `feature/23-ai-management`, preserving AGENTS.md, all earlier features and the 70-permission catalog. Twelve administrative APIs implement safe usage analytics/detail, bounded configuration, unverified provider metadata, sanitized failure categories and user-scoped quota observations. Every configuration mutation requires fresh single-use proof, expected shared revision and mandatory audit, with transaction/receipt protection. No migration is required; no historical usage, subscription snapshots or existing seed configuration was rewritten.

The metadata-only Gemini adapter performs no network calls and never implies connectivity. Models require a deployment-approved catalog, empty by default; credentials remain secure environment configuration. Frozen subscription allowances and current account/consent checks are reused. Weekly/monthly recaps share `ai_recaps`; consumption/reservation policy is not invented, so remaining quota stays unknown and execution is unavailable. Journey to Book remains unavailable without an approved usage identifier and quota. See the [guide](docs/backend/admin/12-ai-management.md), AI database documentation and updated Postman collection (12 endpoints and 14 essential negative examples).

Prompt 23.1 recovered actual successful feature logs without restarting or repeating those tests: SQLite 16 passed/one InnoDB-only skip/345 assertions; MariaDB 17 passed/365 assertions, including configuration concurrency. Ran only the missing directly affected subscription, authorization, recent-proof, dashboard and account-moderation checks: 36 passed on each engine (SQLite 672 assertions; MariaDB 671). **Distinct final targeted coverage: SQLite 53 total, 52 passed, 1 justified skip, 0 failed/errors, 1,017 assertions; MariaDB 53 passed, 0 failed/errors/skipped, 1,036 assertions.** Independent actual-service/PDO contention verified no lost configuration updates, stale cross-feature revision conflicts, atomic proofs and fixture cleanup. No full regression was repeated. Runtime PHP 8.5.11; PHP 8.4/MySQL and prior integration limitations remain outstanding. Isolated MariaDB port 33330/datadir `backend/storage/p23-mariadb`, tracked PID 24680, was verified before testing.

Affected-file Pint, all 12 protected routes, Postman JSON/body/route matching, documentation links and whitespace checks passed. Cleanup reverified physical PID file, exact PID 24680, port 33330 and temporary datadir, shut down only that instance, confirmed exit and removed 15 owned temporary resources (including the completed generator, logs, test ini and datadir). XAMPP port 3306 remained responsive; normal development configuration/data/credentials and the ignored SQLite testing file were preserved. No provider connectivity, AI consumption/reservation or Journey to Book quota is claimed. Ready for the separately requested Prompt 24; it has not been started.

## Prompt 24 — Administrative notifications, broadcasts and reminder monitoring

Verified clean Prompt 23 base `8e664c69b4393d2284f335206ef065a224d11160` and remote ancestry. Ten Super Admin APIs expose safe notification and reminder metadata/statistics plus confirmed, idempotent system broadcasts. The existing 70-permission catalog is unchanged. Broadcasts require fresh single-use proof, CSRF, confirmation and an actor-bound key; database notification and recipient receipt commit together. The adult/verified/unrestricted audience resolver is reused for preview and rechecked in bounded queued delivery. Creator and Premium eligibility reuse existing resolvers. Cancellation serializes with delivery and cannot recall stored notifications. No reminder scheduling or external provider is added.

Apply additive migration `2026_12_06_240000_create_admin_broadcasts.php` and run the configured database queue worker. See the [implementation guide](docs/backend/admin/13-notifications-management.md), updated Postman collection and revised [verification workflow](docs/development-workflow.md). Prompt 24–26 now use targeted verification; Prompt 27 integration, 28 Postman, 29 coverage gaps, 30 OpenAPI, and 31 full regression. Mandatory security/database checks remain immediate.

Actual final targeted results: **SQLite 13 total, 12 passed, one justified InnoDB-only skip, 0 failed/errors, 215 assertions. Isolated MariaDB 10.4.32: 13 passed, 0 failed/errors/skipped, 220 assertions.** Included new HTTP, receipt, cancellation and independent two-connection InnoDB contention cases plus directly affected authorization and fresh-proof tests. Full regression was deferred under the new schedule; Prompt 21 remains the latest full checkpoint. Runtime PHP 8.5.11; independent PHP 8.4/MySQL and earlier external integration limitations remain outstanding. Prompt 25 has not started.

## Prompt 25 — Audit logs, security events and security monitoring

Verified clean Prompt 24 base `7316d992cb60cd9a514e7bfd60db02eced0bbf22` and remote ancestry. Eight read-only Super Admin APIs expose bounded audit/security metadata, filtered statistics and trends, a dual-permission security overview, and fixed non-secret security policy. The 70-permission catalog is unchanged. Explicit projections omit before/after audit JSON, reasons, event metadata, network/device fields, credentials and private content; unknown legacy identifiers are reduced to safe categories. Recorded events are not represented as confirmed attacks. No editable security settings are approved, so PATCH is absent (405). Existing audit/event retention and mandatory controls remain unchanged; no migration is required.

See the [guide](docs/backend/admin/14-audit-security-management.md) and Postman examples. **Targeted SQLite: 14 passed, 0 failed/skipped, 304 assertions. Isolated MariaDB 10.4.32: 14 passed, 0 failed/skipped, 304 assertions.** New privacy/authorization/statistics tests and directly affected authorization, fresh-proof and dashboard module tests passed. Full regression was deferred to Prompt 31. Existing `audit_logs.actor_id` is nullified on physical actor deletion, so already lost attribution cannot be reconstructed; inactive actor IDs remain. PHP 8.4/MySQL and earlier external integration limitations remain unverified. Prompt 26 has not started.

## Prompt 26 — System settings and platform configuration

Verified Prompt 25 base `d691f11f502d81c3107284d0eef0fa896a3a41d0` and remote ancestry. Seven Super Admin endpoints expose an allowlisted registry, safe audit history and system capabilities. Only the existing reporting timezone is editable. Updates require CSRF, fresh single-use proof and the current revision. The value, revision and audit commit together. No migration is required. See the [settings guide](docs/backend/admin/15-system-settings-management.md) and updated Postman collection.

SQLite targeted verification passed 52 tests with 1,067 assertions and one InnoDB-only skip. Isolated MariaDB 10.4.32 passed 53 distinct tests with 1,075 assertions across the targeted batch and focused rerun. The initial MariaDB fixture attempted to create two Super Admins. The corrected test uses two sessions for one Super Admin and verifies lock contention and stale revision rejection. Both runs covered AI, subscription, dashboard, security monitoring and authorization compatibility. Full regression remains due at Prompt 31. Prompt 27 has not started.

## Admin frontend roadmap

| Stage | Status | Scope |
|---|---|---|
| F01 | Tested | Responsive admin shell, permission-aware navigation metadata, bilingual themes, shared UI and the cookie/CSRF client foundation. TypeScript/Vite build and four Edge smoke tests passed. |
| F02 | Implemented | Real cookie API integration for login, TOTP/recovery verification, identity, permissions, logout, sessions and fresh confirmation. Live development schema needs existing migrations before authenticated browser use. |
| F03 | Tested | Twelve dashboard API connections, WAPM overview, permission-authorized detailed analytics, period filters and cancellable in-memory queries. |
| F04 | Tested | Users and Super Admin administrator management, confirmed moderation, invitations, sessions and secret-safe public enrollment; 25 API connections. |
| F04.1 | Tested | Shared compact table toolbar, advanced-filter sheet, applied chips, sorting and responsive pagination footer on Users and Administrators. |
| F04.2 | Tested | Shared faceted status, contextual Add Filter, editable chips, accessible registration calendar, separate sort controls and styled footer Select. |
| F05 | Tested | Categories/tags list/statistics/detail/create/edit/lifecycle, fourteen API connections, restricted icon picker and stable slugs using F04.2 controls. |
| F06 | Tested | Trackers/entries/posts/comments lists and authorized detail tabs, thirty-two API connections, exact report inspection and guarded restriction/restoration using F04.2 controls. |
| F07 | Tested | Reports/review queues/exact evidence, centralized exact-action reversals and account appeals/decisions, thirty-one existing API connections using F04.2 controls. |
| F08 | Tested | Creator applications/profiles, books, product-scoped editions/review and demo purchases; thirty-seven existing API connections with exact chapter authorization and decimal-safe display. |
| F09 | Tested | Plans/frozen demo subscriptions/user entitlement resolution and safe AI analytics/configuration/quota observations; twenty-seven existing API connections. |

F01 starts at verified Prompt 26 commit `e8afb16f9334e0fbef9a66c5525cb388607b6869`. The development preview uses pending data states and leaves protected production routes behind the sign-in boundary. See the [frontend foundation guide](docs/frontend/admin/01-foundation-layout.md) for startup and verification.

F02 starts from verified F01 commit `67f5621c7075e6d769f910399fc8dce7e2495b99`. It adds explicit initialization, pending, authenticated, expired and unavailable states with protected route checks and one-time recovery-code disclosure. Ten browser tests passed with synthetic mocked responses. The final helper integration was rechecked with six focused cases. TypeScript/build passed and lint completed with four warnings. Existing Laravel SQLite authentication verification passed 23 tests with 270 assertions. Live CSRF verification encountered a missing `admin_sessions.revoked_at` column in the normal development schema, which was preserved. See the [authentication guide](docs/frontend/admin/02-authentication-security.md). Full backend regression was deferred. F03 has not started.

F03 retains F02 implementation `36f771c2551e04b17a6b18ebdc6b8b544e19f8ba` and verified setup repair `7997d161818ac5b74a39965349b09674a6eb1d88`. The frontend renders live endpoint values with zero/unknown distinctions, safe activity/attention links, bilingual charts and accessible tables. Query caches clear on authentication reset and logout. **Edge browser verification passed 17 cases**, including seven new dashboard cases using responses captured from real isolated Laravel fixtures. **Targeted Laravel SQLite verification passed 10 tests with 462 assertions**, including the new twelve-endpoint response contract test. TypeScript/Vite build, affected PHP Pint and whitespace checks passed. Lint completed with the four existing advisories. Full backend regression was deferred.

F03 inspected development migration status and applied no migrations. Eight existing feature migrations remain pending. Complete live authenticated dashboard verification awaits authorized schema deployment and a provisioned administrator. Exact safe migration commands, response limitations and startup instructions are in the [dashboard integration guide](docs/frontend/admin/03-dashboard-analytics.md).

## Frontend F04 — Users and administrators management

Verified clean F03 checkpoint and remote ancestry at `7f280c654b1a246843cbb5554329eafb516744bf`. Implemented permission-aware user and administrator lists/details, server filters/sorting/pagination, exact-restriction moderation, fresh confirmation for permanent actions and all administrator mutations, invitations, lifecycle/profile controls and session revocation. Public invitation enrollment removes URL secrets before requests, uses memory-only password/TOTP/recovery state and returns to normal login. The 70-permission catalog and backend API contracts are unchanged. Super Admin/self mutation, remote 2FA recovery and arbitrary deletion remain unavailable.

**28 Edge browser cases passed, including 11 new F04 cases. Targeted Laravel SQLite: 23 passed, zero failed/skipped, 434 assertions**, including a ten-endpoint real read-contract capture. Browser mutations use mocked transport. TypeScript/Vite build and affected-file Pint passed; lint retains four existing advisories and Vite the existing chunk-size advisory. Full backend regression was deferred; no MariaDB or development database mutations were performed. Eight pending development migrations, provisioned-account/live mutation verification and external invitation delivery remain outstanding. See the [F04 guide](docs/frontend/admin/04-users-administrators-management.md) and existing Postman requests. Ready for F05; it has not started.

## Frontend F04.1 — Shared table/filter UX

Verified clean F04 base `d7d424bca384ccd75fc4646b025d186dff1bb50a` and remote ancestry. Users and Administrators use reusable table controls with 350ms debounced search, quick status, staged grouped advanced filters, applied counts/removable chips, combined server sorting and footer page-size/range/navigation. All existing supported parameters, permission gates and mutations are preserved. Management rows/actions wrap on mobile. The convention is recorded in AGENTS.md and the [table UX guide](docs/frontend/admin/04.1-table-filter-ux.md).

Focused production build/TypeScript and affected-file lint passed. **16 focused Edge browser cases passed**, including seven new filter/pagination/search/layout cases and the existing account security workflows. Desktop/light and mobile/Arabic/dark renders for both pages were inspected and captured. Vite retains its existing chunk-size advisory. No backend tests, full backend regression, database changes or migrations were performed. Existing live integration/deployment limitations remain unchanged. F05 has not started.

## Frontend F04.2 — Modern shared filters

Verified clean base and remote ancestry at `555210daa64b3af745764b22c99bcf7848d0923f`. Users and Administrators replace native list selects and the advanced-filter sheet with faceted status, contextual Add Filter/value popovers, editable chips, staged date-range calendar, compact field/direction sorting and a styled shadcn/Base UI footer Select. All existing single-value server parameters, permission gates and account security workflows remain unchanged. No dependency or migration added. AGENTS.md and the [current shared design convention](docs/frontend/admin/04.2-modern-filters.md) require this pattern for future management lists.

Production build/TypeScript and focused lint passed. **22 affected Edge browser tests passed**, covering filter parameters, chip editing/removal, calendar leap-day/keyboard/one-sided ranges, permission-aware categories, single status selection, sorting, page size, search cancellation and existing account workflows. Both pages were inspected/captured at desktop/mobile widths in English/light/LTR and Arabic/dark/RTL, including all requested open-menu/chip/footer states. No backend tests/full regression or development data changes were performed. Existing live integration limitations and main-chunk size advisory remain. F05 has not started.

## Frontend F05 — Categories and tags management

Verified clean F04.2 checkpoint and remote ancestry at `b6cd0e16f16b8558f37a6f8e91db0e2bcb573b14`. Implemented `/admin/categories` and `/admin/tags` with fourteen existing API connections, permission-aware dialogs, safe details/counts, immutable slug editing, lifecycle confirmation, bounded seeded-icon picker and F04.2 search/status/chips/sort/footer controls. The backend retains normalization, slug uniqueness, audit and relationships. Both administrative roles use existing view/manage grants; these endpoints require CSRF but no fresh proof. No backend implementation or permission catalog changed.

Production build/TypeScript and focused lint passed. **15 focused Edge browser cases passed**, using synthetic fixtures derived from actual Laravel contracts, including validation/conflicts/duplicate prevention, permission/CSRF/session handling and inspected desktop/mobile Arabic/dark captures. Browser mutations are mocked; no live mutations, backend tests or full regression were executed. No new migration/dependency or development-data/credential change was made. **Read-only migration status confirms no pending migrations**; the user's application of the eight feature migrations resolves earlier schema-blocker notes. Live integration and the existing bundle-size advisory remain limitations. See the [F05 guide](docs/frontend/admin/05-categories-tags-management.md). F06 has not started.

## Frontend F06 — Progress and social content management

Verified clean F05 checkpoint and remote ancestry at `4b60ce7d090e088c26e15ab33e0bbc6bc5016511`. Implemented four list/detail modules with 32 existing API connections, supported numeric/filter/date/sort/pagination controls, safe histories/media/reactions and exact-action restriction/restoration. Inspected evidence stays in cancellable component state; only allowlisted list metadata is cached. Current exact-report assignment, minor/private/source/parent boundaries, tombstones and issuer/proof rules remain server-authorized. No backend implementation, permission catalog, dependency or migration changed. Shared confirmation errors now remain inside the modal's accessible tree.

**32 distinct F06 Edge browser cases passed plus one directly affected existing account validation case. Actual isolated SQLite: 21 passed, 330 assertions, zero failed/skipped**, covering existing tracking/social APIs and privacy. Production build/TypeScript, focused lint, documentation/Postman and whitespace checks passed. Captured and inspected all four modules on desktop/light and Arabic/mobile/dark. Full regression and MariaDB concurrency reruns were not performed; browser mutations use mocked contract fixtures rather than live operations. No development data/credentials were modified. F05's no-pending-migrations status is retained. Existing bundle-size advisory and future protected delivery/feed/report UI limitations remain. See the [F06 guide](docs/frontend/admin/06-progress-content-management.md). F07 has not started.

## Frontend F07 — Reports, moderation actions and account appeals

Verified clean F06 checkpoint and remote ancestry at `c9aff1f09e9bedff895148a74929e9a25c62b73f`. Implemented list/detail workspaces for reports, moderation actions and account appeals with all 31 existing endpoints, modern shared filters/footers, authorized queue views, explicit exact-target evidence, linked action/history panels, assignment/priority and confirmed lifecycle/domain actions. The canonical appeal route is `/admin/account-appeals`; existing `/admin/appeals` links redirect. Report/action ordering remains fixed by the backend; appeal queue sorting reflects its ascending default. No backend implementation, permission catalog, dependency or migration changes were made.

Inspection stays in cancellable component state with explicit field projections and no shared evidence cache/browser persistence. Reassignment/closure/mutations/session or permission changes and focus/visible 30-second revalidation discard inspected evidence; no realtime push is claimed. Alternate reversal report context is checked against the exact target/current reviewer. Permanent approvals, bans, reopen and higher-authority reversals obtain fresh proof per attempt. Receipt keys, CSRF and duplicate-submit guards remain intact; approval/reversal never claims to remove unrelated restrictions or recreate sessions.

**37 distinct F07 Edge browser cases passed across focused runs, plus one directly affected existing account suspension/proof case. Actual isolated SQLite: 30 passed, 570 assertions, zero failed/skipped**, covering existing report and appeal APIs/security. Production build/TypeScript and focused lint passed. Initial test-helper issues and an entry permission pluralization defect were corrected and specifically rechecked; sandboxed Windows runner teardown required normal test-process permissions. Desktop/light and Arabic/mobile/dark captures cover all three modules. Full regression and MariaDB concurrency checks were not repeated; browser transport is mocked from current contracts, and live authenticated mutations remain unverified. No development data/credentials were changed; the no-pending-migrations checkpoint remains valid. Existing chunk-size advisory and metadata-only message/commercial evidence limitations remain. See the [F07 guide](docs/frontend/admin/07-moderation-appeals-management.md). F08 has not started.

## Frontend F08 — Creators, books and marketplace

Verified clean F07 checkpoint and remote ancestry at `9eb4b00f7e3811260b918eaa2cc152d6c17114b0`. Implemented all six management sections with 37 existing API connections, F04.2 filters/chips/sort/footer controls, safe details/history/statistics/activity, application ownership/decisions, creator lifecycle, book/product exact restriction restoration, immutable edition review and demo purchase revocation. Creator application status stays pending during assignment. Profile status/account eligibility/commercial eligibility, generation/export/moderation and publication/version/candidate states remain distinct. Product versions are listed only through authorized product scope; known-ID navigation does not invent a global queue API.

Private experience/snapshots and explicitly requested exact-version chapter text stay in cancellable component state with field allowlists, no browser/shared evidence cache and existing focus/visible 30-second revalidation. Product DTOs omit linked-book IDs and creator DTOs omit underlying account-status strings; neither is fabricated. Known book/version contexts are checked by Laravel. Sensitive restore/revoke obtains fresh single-use proof per attempt; exact actions, idempotency, CSRF and duplicate prevention remain intact. Purchase-time prices and backend currency/demo groups retain decimal strings without floating aggregation. No backend, permission catalog, dependency, migration, development-data or credential changes were made.

**40 distinct F08 Edge browser cases passed across focused runs. Actual isolated SQLite: 26 passed, 521 assertions, zero failed/skipped**, exercising existing CreatorManagementTest and MarketplaceManagementTest contracts/security. Helper navigation/timing/text assumptions were corrected and rechecked; a TypeScript authorization-narrowing error was fixed. Production build/TypeScript, focused lint, documentation/Postman JSON and whitespace checks passed. All six sections were inspected/captured on desktop/light and Arabic/mobile/dark. Browser mutations are mocked, live authenticated integration remains unverified, and full backend/MariaDB concurrency regression was deferred for unchanged services. The existing bundle advisory, explicit known-book-ID navigation, next-revalidation external ownership detection and future secure PDF/media/payment integrations remain limitations. F05's no-pending-migrations checkpoint remains valid. See the [F08 guide](docs/frontend/admin/08-creators-marketplace-management.md). F09 has not started.

## Frontend F09 — Plans, subscriptions and AI

Verified clean F08 checkpoint and remote ancestry at `6256f68b9479566e61743a58fe7c23934d3b8929`. Implemented all 27 existing API connections: plan configuration/statistics/lifecycle with exact six-key features and protected Free fallback; demo subscription grant/cancel/extension/history with immutable terms and distinct stored/time/effective states; explicit authorized user-details entitlement resolution; safe AI overview/trends/usage/detail/errors, feature/provider/global controls and exact user quota observations. F04.2 controls, charts, session/CSRF and confirmation/proof components are reused. No backend contract, permission catalog, dependency or migration changed.

All writes obtain fresh single-use proof and idempotency keys. AI updates freeze actual shared expected revisions; conflicts never silently rebase/retry. Models come only from the authorized deployment catalog, nullable settings remain explicit, and execution caps preserve backend bounds. Provider metadata is unverified, Journey to Book stays unavailable and enforceable remaining quota stays unknown. Decimal plan prices and six-place estimated costs are not converted to floating money or combined across currencies/synthetic groups. Safe projections exclude raw prompts/responses, private source content, secrets and internal errors. No development data, credentials or settings were mutated.

**32 distinct F09 Edge browser cases passed across focused runs plus one directly affected existing user-list/detail case. Actual isolated SQLite: 34 passed, 677 assertions, zero failed/skipped**, covering PlansSubscriptionsTest and AiManagementTest. Build/TypeScript, focused lint, documentation/Postman JSON and whitespace checks passed; eight final desktop/light and Arabic/mobile/dark captures were inspected. The initial chart locator matched visible/accessible captions; a named-figure assertion passed on recheck. Browser mutations use synthetic contract fixtures; authenticated live integration remains unverified. Full backend/MariaDB contention regression was deferred for unchanged services. Existing chunk-size advisory, future AI execution/accounting/provider verification and real billing limits remain. F05's no-pending-migrations checkpoint is retained. See the [F09 guide](docs/frontend/admin/09-subscriptions-ai-management.md). F10 has not started.

## Historical branch notes

## D01.1 — Persistent Standard dataset and secure identity transfer completed

The demo-only GRANT succeeded on retry without repair/restart of XAMPP. Reused the verified private backup; no repeat destructive reset of the already-empty schema. Applied all 74 migrations through the isolated demo account. Owner-authorized identity transfer used read-only development SQL, preserved the exact password hash/identity, and re-encrypted/verified existing TOTP only in memory under the independent demo key. New recovery hashes/replay/auth state are independent; no source sessions, tokens, proofs or historical security records were copied. Exactly one Super Admin exists per database; development `.env`/backup hashes remain unchanged.

Standard completed in **36.661 seconds**, seed 1708/reference 2026-12-07, with all configured counts met and no skipped stage: 500 users, 1,200 trackers, 18,000 entries, 4,000 posts, 12,000 comments, 25,000 reactions, 8,000 follows, 450 demo purchases, 80 subscriptions, 3,000 synthetic AI logs and 8,000 notifications. Full counts/startup instructions are in the demo guide. Actual persistent checks passed 20 SQL invariants, 80 frozen snapshots and 600 private file checksums. Sessions/tokens/jobs were empty before live endpoint checks. Demo storage is separately ignored in Git; ephemeral transfer/verification helpers were removed. No isolated tests were repeated.

Demo backend/frontend were started on 8001/5176. Health/CSRF/browser HTML returned 200, protected requests returned 401, CORS and served API target match the demo. Live authenticated APIs/screenshots remain unverified pending a normal owner login; no password plaintext was read or authentication bypassed. Source credentials and XAMPP process were not changed. Large and F11 were not started.

## D01.1 — Authorized replacement; MariaDB privilege error blocks migrations

Owner explicitly authorized replacement of only the persistent demo schema. Backup at `backend/storage/app/private/demo-backups/20261207-d01-1/taqaddomi_demo.sql` was restored on a temporary port-13317 process; all 57 table row counts/checksums matched, and SHA-256/size were recorded in a private manifest. The source was rechecked against that manifest immediately before replacement. Only `taqaddomi_demo` on port 3306 was dropped/recreated. Its separate private environment/storage and newly generated demo-only DB account were prepared. The schema privilege GRANT failed with MariaDB Aria error 176, “Read page with wrong checksum”; no global/development-credential workaround, system-table repair or XAMPP restart was attempted. The replacement schema has zero tables; no migrations, administrator bootstrap, Standard generation or live authenticated verification occurred. The development `.env` hash remains unchanged. The restore-check process was shut down and backup/media retained privately. Windows demo cache-path instructions were corrected to a relative path after runtime inspection. See the demo guide for exact continuation steps. Await MariaDB owner resolution before migrations and local password/TOTP enrollment; pause for owner confirmation before Standard generation. No successful isolated tests were repeated; F11 remains unstarted.

## D01.1 — Persistent demo setup awaiting replacement authorization

At verified D01 `4a52435ab6232420cbcb0613f78dee0cee6adaa7`, read-only metadata/count queries confirmed the existing `taqaddomi_demo` on local MariaDB 10.4.32 port 3306. It contains 100 users, three ordinary admins and no Super Admin, 200 trackers, 2,000 entries, 300 posts, 100 purchases and 63 legacy migrations. Complete existing counts and continuation instructions are recorded in the [demo guide](docs/demo/01-realistic-demo-data.md). No `.env.demo` exists. No records, migrations, credentials, configuration or server processes were changed; no Standard/Large generation, live authenticated/browser verification or test reruns occurred. Existing demo data cannot be appended by the guarded generator. Per the explicit D01.1 instruction, destructive replacement requires separate owner authorization; proposed backup/replace scope is only `taqaddomi_demo`. F11 remains unstarted.

## D01 — Realistic demo data and scenarios

Verified clean F10 local/remote checkpoint `4c50534110bc259f13a4ed2b9204bbe77328b228`. Extended existing modular seeders with Small/Standard/Large (50/500/2,000 users), bilingual personas and related learning/social narratives, six-month registration/activity dates, current report/appeal assignments and issuer authority, private message participant reports, exact content restrictions, frozen subscription terms, edition checksums, and terminal historical broadcasts/receipts/settings history. Added guarded `demo:generate` with explicit demo environment/actual database validation, check-target mode, seed/profile/reference controls, duplicate refusal, no-reset behavior and actual count summary. The private environment template and trusted bootstrap workflow preserve development configuration/accounts; side effects are blocked during generation. No production domain logic, schema, dependency or frontend changes.

Actual Small test totals include 50 users, one preserved Super Admin plus three reviewers, 120 trackers, 1,800 entries, 400 posts, 1,200 comments, 2,500 reactions, 800 follows, 500 messages, 45 demo purchases, eight subscriptions, 300 synthetic AI logs, 800 notifications, three historical broadcasts and 36 receipts. Detailed totals and exact setup commands are in [the D01 guide](docs/demo/01-realistic-demo-data.md). Standard/Large counts are configured but those datasets were not generated: the standing demo database has no newly established isolated environment/bootstrap for this delivery and was not overwritten.

Targeted MariaDB 10.4.32/PHP 8.4: final four-case new/directly-affected selection passed, 375 assertions; expanded Small/API case passed, 159 assertions. SQLite/PHP 8.5.11: three new cases passed, 150 assertions; expanded Small/API case passed, 159 assertions. Earlier four additional unchanged factory/core cases passed. Verification covers deterministic generation, duplicate/target guards, relational/privacy/commerce/media/broadcast invariants and actual authenticated Laravel dashboard/module statistics responses over seeded records. Fixture path/model-normalization/notification-identity issues and isolated-server startup failure were resolved and rechecked. Pint/whitespace passed. No full regression, live provider/delivery, standing-demo frontend login or Standard/Large execution is claimed. The dedicated MariaDB process on port 13316 was shut down; XAMPP development data and credentials were untouched. F11 has not started.

## Frontend F10 — Notifications, audit, security and system operations

Continues verified clean local/remote F09 `445da7d31933fb821e6a17b46c8403a1f9f378f9`. Connected all 25 existing API paths through metadata lists/details, broadcast composition/server preview/create/cancel, read-only reminders/audit/security policies, security overview, settings registry/groups/history and status/capabilities. Only reporting timezone is editable with frozen expected revision and fresh proof; broadcast writes retain confirmation/proofs and creation idempotency. Safe projections omit private payloads, network identifiers and secrets. Independent security-policy permissions and Super Admin boundaries are preserved. No backend, dependency, migration or development-data changes.

Final affected checks: **19 mocked Edge browser cases passed, zero failed/skipped**, production build/TypeScript, focused lint and whitespace passed. Initial locator/case/label failures were corrected in the final run. Twelve desktop/light and Arabic/mobile/dark captures exist; representative screens across six modules were inspected. Existing backend contract verification was reused; full backend/MariaDB regression was not rerun. Authenticated live delivery/integration and external runtime verification remain unverified; existing bundle-size advisory remains. See the [F10 guide](docs/frontend/admin/10-system-operations-management.md).

**Next approved phase is D01 — Realistic Demo Data & Scenario Seeding, before F11 and F12. Neither has started.**

Local F02 setup repair on 2026-12-07 started the development servers and applied the three existing authentication migrations for admin auth versions, session metadata and invitations. Verified live CSRF 200, unauthenticated session 401, and real Edge login-form rendering. The previous missing-column login-screen blocker is resolved. At that checkpoint, feature migrations and complete authenticated browser verification remained outstanding; F05's later status check supersedes the historical migration note.

Prompt 10.1 is recorded on `feature/10-admin-two-factor`. Prompt 11 is recorded on `feature/11-admin-authorization`. Prompt 12 is recorded on `feature/12-dashboard-overview`. Prompt 13 is recorded on `feature/13-users-management`.

## Frontend U02 — User application layout and navigation

Implemented the reference User shell and dashboard foundation on the verified U01.4 base. Scoped original CSS preserves sidebar/header/mobile navigation, tactile controls and light/dark appearances. Authenticated identity, language/theme, account menu/security links, non-blocking verification, logout and navigation/focus session checks reuse existing APIs. Progress and future routes are explicitly unavailable; no prototype business data is copied. See docs/frontend/user/02-application-layout.md and its five side-by-side comparisons.

Production build/TypeScript and focused lint passed. Six new Edge layout/navigation/visual cases and five affected Google/session browser cases passed, including byte-identical corrected auth screenshots. Initial restricted browser teardown required a clean rerun with normal process permissions. No backend changes, migrations, development/demo database mutations, full backend regression or live Google OAuth. Original reference dark contrast limitations and existing bundle warning remain. Unrelated F11/backend edits are preserved. U03 not started.

## U02 correction — User dark-theme consistency

Added a shared semantic User theme layer to correct reference hardcoded light surfaces, missing overrides and compiled utility specificity. Calendar cells, community cards, badges, forms, account menus/security, notices, headings/icons and button/focus/disabled states now use coordinated dark colors. Primary green and all layout geometry remain unchanged; 33 light route captures are byte-identical. Updated USER-DESIGN.md and AGENTS.md to require both themes, semantic tokens and accessibility corrections instead of copied reference defects. See docs/frontend/user/02.1-theme-consistency.md for contrast measurements, before/after comparisons and the retained 2.09:1 light primary-button text exception.

Focused frontend build/TypeScript, lint, theme/rendered contrast checks and affected mocked Google/session/navigation browser verification passed. No full backend regression, backend implementation or development/demo database changes; unrelated F11/backend edits preserved. U03 not started.


## U03 — Onboarding, profile and account settings

Implemented on the verified U02 dark-theme descendant `5af589260a5d10573dd0f208c3cad13d576fe148`. Added 19 User API method/path combinations for optional onboarding/interests, own/public profiles, protected images, preferences/privacy, username changes, explicit reversible lifecycle and queued personal exports. React preserves the original profile geometry with the approved Trackers/Posts/About tabs, real identity and honest future-feature states. Existing U01 security and U02 corrected themes are reused. See [the U03 guide](docs/frontend/user/03-onboarding-profile-settings.md) for contracts, reference comparisons, deployment and limitations.

Public responses exclude private data; verified-adult publication, minors, both-direction blocks, CSRF, User/Admin isolation, auth-version invalidation and transactional user locks are enforced. Sensitive actions use password or five-minute single-use linked-Google proof. Public-to-private/restoration never republish old content. Deletion cancellation defaults to configurable 30 days. **Permanent deletion remains pending an approved retention policy; no purge runs.** Exports include eligible authored messages only, with current protected-media authorization and a message/media manifest rechecked before publication/download. **Received-message export remains deferred to U09**, whose mandatory reuse/integration/authorization tests are recorded in [the U09 requirement](docs/frontend/user/09-message-export-requirements.md).

Final targeted SQLite: **22 U03 cases, 151 assertions passed**. Final isolated MariaDB: **23 U03/lock cases, 155 assertions passed**; exact port-33319 instance shut down. Earlier directly affected SQLite **38 cases/333 assertions** passed before final added cases; unaffected Google/verification results were retained. Final mocked Edge **8 U03 cases passed**, including six desktop/mobile/light/dark/Arabic RTL visual matrices and computed new primary-button contrast. Windows test-server teardown was released by stopping only its identified Vite process; runner exited 0. Existing **5 Google/session Edge cases passed**, including byte-identical corrected login/registration captures, and were not redundantly repeated. Build/TypeScript, focused oxlint, scoped Pint and whitespace passed. No full backend regression or live OAuth/mail deployment verification was performed.

Deployment requires the additive `2026_12_12_220000_add_personal_export_scope` migration, matching PHP GD/WebP and ZIP, private local storage, database queue workers and the existing scheduler for export expiry. Functional images were tested on PHP 8.5.11; the local elevated PHP 8.4/GD mismatch is documented rather than claimed verified. Development/demo accounts, normal environment configuration and unrelated local F11/Admin/backend work were untouched. U04 has not started.

## U04.1 — Journey Tracker Foundation & Management

Built Journey creation, owner listing and updates, public detail and profile projections, active taxonomy assignment, and complete/reopen/archive/restore actions on the existing tracker schema. Tracker-local Day 1 and timezone stay fixed. Public visibility requires a verified eligible adult, clear moderation state and no block. Archived, private and members-only content stays outside visitor projections. Restore keeps the previous active/completed state and requires explicit republication. Permanent deletion awaits retention policy. Member-facing authorization, Habits and progress entries remain pending.

The authenticated My Trackers, editor, details and profile tab use Laravel APIs and reference layouts, with scoped theme and accessibility corrections. See [the Journey API and visual guide](docs/frontend/user/04-journey-trackers.md) for contracts, deployment (no migration), comparisons and limitations. Final targeted checks passed on SQLite and isolated MariaDB (5 tests, 59 assertions each), combined Edge workflow and visual checks (3 cases), TypeScript/build, focused lint and Pint. No full regression was run. The branch starts from verified clean main `690e56841ddc7b15568b8cf68e242f6cdec7dd0a`. The original unfinished work remains separate. U04.2 has not started.


## U04.2 — Progress Entries & Protected Media

Journeys support tracker-local text, image, video and link entries with independent visibility, date-filtered history, and protected attachment delivery. Active Journey owners can create, edit and remove records. The entry soft-removal migration preserves retained records and linked moderation history. Personal export extends the U03 manifest to recheck entry snapshots and authorized media. See [the API, deployment and visual guide](docs/frontend/user/04.2-progress-entries-media.md) for the FFprobe and PHP requirements, retention limits and reference comparisons.

Isolated SQLite and MariaDB each passed 9 new cases and 116 assertions. Affected SQLite suites passed 5 existing U03 export cases and 28 Admin tracking, reports and analytics cases. Two live Edge-to-Laravel cases covered desktop light and Arabic RTL mobile dark, including protected uploads and downloads. Production build, TypeScript, focused lint and Pint passed. The original 18 unfinished files were verified against their backup hashes. U04.3 remains unstarted.


## U04.3 — Journey Calendar, Statistics & Final Integration

Completed the U04 Journey scope across tracker management, entries and protected media, month navigation and selected-date history, and authorized real statistics. My Trackers, Profile and the existing Dashboard tracker rows use scoped entry counts. Owner-only private markers do not appear in public previews, calendar counts, duration or dates. No migration is added. U04.2 media prerequisites and the soft-removal migration still apply. Profile pinning, membership access, permanent purging, and later platform features are documented in the [U04.3 guide](docs/frontend/user/04.3-journey-calendar-integration.md).

The new and affected Journey suites passed 18 cases and 290 assertions on each of isolated SQLite and MariaDB. Two live Edge cases passed against isolated Laravel in desktop light and Arabic RTL mobile dark, including the complete mutation and refresh flow, protected image delivery, and public privacy. Matching reference captures, TypeScript, production build, focused Oxlint and Pint were verified. Main 95d5f2d contains the verified U04.2 checkpoint d16328e and supplied the worktree base. The 18 unrelated files remained intact. U05 remains unstarted.


## U05.1 — Habit Foundation, Management & Scheduling

Implemented Habit creation, editing, taxonomy, visibility, lifecycle and mixed tracker views using the shared tracker system. Daily, selected weekdays, weekly frequency and monthly frequency use the existing rule-version table and tracker-local dates. Prospective changes retain the current rule through the applicable boundary and preserve past schedules and entries. Public projections keep pending schedules and Habit activity private. No migration is required. See the [Habit API, policy and visual guide](docs/frontend/user/05-habit-trackers.md).

Focused SQLite and isolated MariaDB verification covered 24 cases and 451 assertions per engine across the final and unaffected runs. Two live Edge-to-Laravel Habit workflows and one mocked Journey workflow passed. TypeScript, the production build, focused Oxlint and Pint passed. The worktree starts at verified U04.3 commit 5ce25ec and all 18 unrelated files matched their saved hashes. Partial-period scoring, archive interruption, Habit completion and streaks remain for U05.2.


## U05.2 — Habit Check-ins, Completion Rules & Streak Engine

Implemented private Habit quick check-ins, shared progress-entry and protected-media workflows, owner-only period completion and current/longest streaks, and expanded personal export with rule-manifest rechecks. Scoring derives from tracker-local dates, effective schedules, saved eligibility and lifecycle/moderation history. The four approved decisions and deployment steps for the additive migration are in [the U05.2 guide](docs/frontend/user/05.2-habit-completion-streaks.md).

SQLite passed 48 focused cases and 628 assertions, plus five export cases and 34 assertions. MariaDB passed 49 cases and 633 assertions, including an InnoDB concurrency case. Two live Edge workflows covered desktop light and Arabic RTL mobile dark, and two existing live scheduling workflows passed. TypeScript, production build, focused Oxlint and Pint passed. All 18 unrelated unfinished files matched their backup hashes. U05.3 remains unstarted.


## U05.3 — Habit Calendar, Statistics & Final Integration

Completed the tracker-local Habit calendar, selected-date history, live period outcomes, month and all-time activity statistics, and owner cards across My Trackers, Dashboard and Profile. The shared Add Entry picker now accepts Habits and Journeys. Public Habit calendars expose authorized ordinary public activity only. The four approved U05.2 scoring decisions and protected-media and export rules remain in force. No new migration is required. See [the U05.3 guide](docs/frontend/user/05.3-habit-calendar-integration.md) for the API contracts, formulas, deployment requirements, limitations and reference comparisons.

Focused SQLite passed 54 cases and 748 assertions. Isolated MariaDB passed 55 cases and 753 assertions, including the concurrency case. The final list-filter change passed 12 affected cases and 286 assertions on each engine. Two live Habit and two live Journey workflows passed in Edge, including the protected Journey media flow. Production build, TypeScript, focused Oxlint and Pint passed. All 18 unfinished files matched their verified backup. Cross-tracker analytics remain for U06.


## U06.1 — Personal Dashboard & Activity Overview

The authenticated User home now shows real Weekly Rhythm, active Journey and Habit progress, owner lifecycle counts, a navigable activity calendar, and recent entries. The dashboard uses account-local logging dates for activity while the authoritative tracker services retain each tracker’s fixed timezone for scoring and Day 1. Shared tracker creation, entry composition, and private retry-safe Habit check-ins refresh the relevant Dashboard data. Unsupported community functionality is shown as unavailable. No new migration is required. See [the dashboard guide](docs/frontend/user/06-personal-dashboard.md) for the API contracts, query limits, formulas, deployment and reference comparisons.

SQLite passed 57 focused tests and 804 assertions. Isolated MariaDB passed 58 tests and 809 assertions, including the InnoDB check-in concurrency case. Six dashboard tests passed with 99 assertions on each engine after the backdated-label change. Two live Dashboard and four affected live Journey and Habit calendar cases passed in Edge. Production build, TypeScript, focused Oxlint and Pint passed. All 18 unrelated unfinished files matched their backup hashes. Detailed analytics remain for U06.2.


## U06.2 — Personal Analytics

U06.2 implements owner-only historical analytics below the preserved U06.1 dashboard: 7/30/90-day and bounded custom ranges, account-timezone logging charts, tracker/category breakdowns, historical Habit periods by unit, and preceding equal-length comparisons for Free/Premium. Twelve analytics and six affected dashboard cases passed on each of SQLite and isolated MariaDB across focused runs. Two distinct real Edge workflows passed, including desktop/light, Arabic mobile RTL/dark, tablet, filters and create/edit/remove refreshes; final range-clock validation was rechecked in the affected English workflow. Production build/TypeScript, focused lint and Pint passed. No migration or dependency was added. All 18 unrelated files and metadata hooks remain unchanged. This implementation is uncommitted and unpushed pending owner review; no next checkpoint was started.

The approved Free/Premium and comparison/range decisions, endpoint inventory, formulas, query plans, captures, detailed run results and deferred features are in [the U06.2 guide](docs/frontend/user/06.2-personal-analytics.md). Initial MariaDB query-count warm-up and live fixture/locator/state assumptions were corrected and affected failures rerun; no failures remain. Generated reference CSS and build/runtime files are excluded. No development/demo records or configuration were changed, and no external mail, AI or payments were triggered.

## M05 — User Blade UI/UX consistency

Restored shared reference presentation for authentication, the User shell, tracker cards and details, dashboard/analytics panels, controls, responsive layout and Arabic/dark-theme states. No API, business logic, migration, dependency or Admin React change. See [M05 visual verification](docs/migration/m05-visual-parity.md) for the focused checks, captures and remaining parity limitations. The next migration milestone was not started.

## M06 - User MVC final integration and cleanup gate

Audited all 24 original route destinations against Laravel (20 implemented workflow/redirect destinations, four intentionally unavailable screens). Restored profile external-link editing and alternative Google identity-proof form submission using existing APIs; updated three Admin session-isolation tests for the Laravel HTML root redirect. User and Admin production builds and representative Edge workflows passed. Final acceptance remains blocked by remaining parity differences and incomplete regression verification; no legacy React files were removed, no persistent development/demo database was modified, and no new milestone was started. See [M06 integration report](docs/migration/m06-integration-report.md).

## M06.1 - Remaining MVC migration blockers

Restored link editing/preservation, uploaded avatars, optional onboarding, active-only tracker picker, and owner Habit card check-in. Browser discovery corrected Habit form and personal export download presentation without weakening backend rules; targeted export/download and deactivation/reactivation scenarios passed. Affected SQLite (258 tests, 2722 assertions, 1 failure, 8 skipped) and isolated MariaDB (258 tests, 2771 assertions, 1 failure) both retain the FFprobe-dependent protected-video test failure; live OAuth configuration is also unavailable. No persistent development/demo database was modified or User React removed. See [M06 integration report](docs/migration/m06-integration-report.md#m061--remaining-mvc-migration-blockers) for current verification and remaining requirements.

M06.1 environment follow-up (2026-12-26): uncached Laravel still resolves FFprobe via PATH, but the executable is unavailable; effective Google test OAuth client settings are absent. Targeted playable-video test reruns on isolated SQLite and MariaDB each failed at the expected-201/actual-503 assertion (one test, two assertions per engine). Live OAuth was not executed. No application changes or React cleanup; M06.2 remains blocked. [Verification details](docs/migration/m06-integration-report.md#m061-environment-verification-follow-up-2026-12-26).

M06.1 targeted retry (2026-12-26): live Google OAuth deferred to pre-production by owner; mocked OAuth passed 13 tests / 158 assertions on SQLite. FFprobe remains unavailable in the workspace, and the single protected-video test failed with HTTP 503 on each isolated database (two assertions each). M06.2 remains blocked by FFprobe; no application or React source changes, builds or unrelated tests. See [M06 verification report](docs/migration/m06-integration-report.md).

## M06.2 - Final User MVC acceptance and React cleanup

Completed locally on 2026-12-26 after FFprobe 9.1 executed successfully and the outstanding protected-video test passed independently on SQLite and isolated MariaDB (1 test / 15 assertions each). Retired 21 obsolete User React runtime files; archived old React browser specs/configurations and preserved the approved original visual references, CSS, Admin React, shared dependencies and REST APIs. All 24 User destinations (20 workflow/redirect destinations and four intentionally unavailable) passed post-cleanup Edge smoke, including protected video uploads/ranges and guest denial. Both production builds, 31 affected SQLite account tests / 388 assertions and two targeted Admin browser tests passed. Prior unaffected regression results were retained, not rerun. Live Google OAuth remains explicitly deferred to pre-production; deploy with appropriate Laravel User origins, callback and a stable FFprobe executable. No persistent development/demo database modified, commit/push or next milestone. See [final acceptance report](docs/migration/m06-integration-report.md#m061-final-environment-verification-and-m062-acceptance-2026-12-26).

### Local Windows registration TLS follow-up

Demo registration returned HTTP 503 because PHP cURL failed certificate verification (error 60), although native Windows cURL could reach HIBP. The existing password service now enables libcurl's native CA store on supported Windows builds; peer/hostname verification, k-anonymity, compromised-password rejection and fail-closed behavior remain intact. A new connection-failure test confirms no account is created. Targeted SQLite registration/recovery checks passed (8 tests, 49 assertions), and a one-time loopback-only diagnostic executed the actual service against HIBP successfully in the user's running demo PHP server. The temporary diagnostic was removed; no demo account was created, and no persistent DB or global PHP settings were changed. Live Google OAuth remains deferred.

The next demo registration reached hashing but failed with `Argon2 hashing not supported`: the live Herd Lite PHP 8.4.0 exposed bcrypt only, whereas the installed `C:/php/php.exe` (8.5.11) supports Argon2id and passed six focused SQLite authentication cases / 41 assertions. Preserve Argon2id; run the local demo with the supported PHP binary and `zend.exception_ignore_args=On`. Password-service parameters are now marked sensitive so exceptions do not include their values. The user-owned PHP listener could not be stopped from the workspace (access denied); the prepared local startup script must be launched by the owner, and registration in that restarted process remains unverified. No database or global PHP settings changed.

After the owner restarted on PHP 8.5.11, registration reached account insertion but failed at session creation because the populated demo schema was four migrations behind. With explicit owner authorization, verified the actual database was `taqaddomi_demo` and applied only `2026_12_12_000002_create_user_auth_devices`, `2026_12_12_220000_add_personal_export_scope`, `2026_12_13_000001_add_entry_removal_timestamp`, and `2026_12_13_000002_add_habit_entry_request_identity` (batch 3). All ran successfully; no pending migrations, user count unchanged at 503 before/after, and guest login/register/redirect-to-login HTTP checks succeeded. No reset/seed, development database change or account deletion. The owner can sign into the existing account created before the session failure; authenticated login remains to be confirmed by the owner.

### User design source reaffirmation

The owner confirmed the existing read-only `C:/Users/Orange/Projects/repo/-Msterpiece-idea-/Taqaddomi/ui design` folder, already the mandatory source in USER-DESIGN.md. Compared its login/registration HTML rendered with local original utility/font assets to live Blade in Edge at 1440 and 390 px. Fixed the observed login field-height drift (50 to 44 px), mobile header wrapping at 390 px while preserving language and theme controls, and RTL link spacing; restored the accurate original 30-day Remember Me label. Login card geometry now matches the source at 1440 (480×612.5) and 390 (358×596.5) light English; registration stays taller for required username, DOB and password/age guidance. Accessible dark-on-green text and translated controls remain intentionally distinct from the prototype. User Vite build passed; targeted browser checks covered 1440/768/390 light English, 390 dark Arabic login/register and 320 light Arabic (intentional two-row header at the narrowest size, no horizontal overflow). An initial repeated preference check timed out; affected scenarios were rerun successfully without changing the limiter. No authentication behavior, Admin React, reference source or dependencies changed. Existing M05 wider visual evidence remains valid; no full screenshot matrix rerun.

### Tracker dialog visual correction (2026-12-26)

Restored the approved My Trackers dialog geometry, tactile category/type/privacy choices, rocket heading, collapsible additional options and compact tag chips in a shared Blade create/edit component. Kept actual Journey/Habit types, schedule fields, 150-character title limit and existing visibility eligibility instead of prototype values. Targeted Edge verification passed create/edit with persisted category, tag and daily schedule, desktop 1440, tablet 768 and mobile 390 screenshots, English light and Arabic dark; five affected screenshots inspected. SQLite tracker page regression passed 1 test / 20 assertions after supplying an isolated test-only app key; Vite production build passed. No persistent database, Admin React, API, dependency or business rule changes. No full regression or new milestone.

### User visual fidelity audit (2026-12-26)

Re-rendered four original UI pages with locally loaded fonts and four current Blade destinations at 1440 x 900 in Edge using an isolated SQLite fixture. Identified missing tracker card actions, changed detail/calendar/entry composer presentation, lower Profile composition drift, and unstyled onboarding link. Dashboard core and shared shell remain close; additional working data and unavailable social features are legitimate scope differences. Recorded paired evidence and the source-first correction proposal in [visual parity audit](docs/frontend/user/visual-parity-audit/README.md). Functional MVC acceptance remains intact; visual parity is not owner-accepted. No application source, production database, Admin React, build or regression suite changed; remote fetch blocked by linked worktree metadata permissions.

### Original UI design restoration (2026-12-26)

Owner confirmed `ui design` as the sole reference, not the Stitch alternatives. Restored tracker list cards and direct actions, detail hero and calendar, native entry dialog, profile tracker rows and dashboard onboarding link. Preserved production forms, validation, links, privacy, authorization and existing API contracts. Isolated SQLite passed 4 targeted tests / 84 assertions; targeted Edge creation and entry editing/link preservation plus desktop/tablet/mobile and dark Arabic rendering passed; Blade asset build passed. [Visual evidence and retained differences](docs/frontend/user/visual-parity-audit/README.md#original-design-restoration-pass). No database, Admin React or business logic changes; full platform visual acceptance remains pending.

### UI01 — Original reference design audit

Pinned `Masterpiece-idea/Taqaddomi/frontend` at `a3b63352d458c7c027f27a8da565aa457efca2e2` and compared all nine original screens with their current Blade destinations in Edge at desktop, tablet and mobile widths. Recorded reference file mappings, paired captures, visual discrepancies, production boundaries and a prioritized implementation plan in [the UI01 audit](docs/frontend/user/reference-ui-audit.md). No application code, migrations or Postman API contracts changed for this audit; full regression was deferred.

### UI02 — Landing page and shared visual foundation

Implemented the pinned original landing composition in Blade at guest HTML `/`, with signed-in dashboard redirect and unchanged root JSON response. Compiled the original utility configuration locally, reused its page/button/dark styles and artwork, connected public navigation and preferences, and retained static illustration without prototype data writes. Edge checked desktop/tablet/mobile paired screenshots, FAQ/hero tabs, Arabic preference, dark mode, API response and authenticated redirect. Targeted SQLite PHPUnit passed 4 tests / 79 assertions and Vite build passed. Full regression remains deferred. The original English marketing copy remains untranslated in Arabic locale and is recorded in [the UI02 guide](docs/frontend/user/02-landing-and-shared-foundation.md). No migration, commit or push.

### UI03 — Authentication visual parity

Aligned the pinned login card exactly at desktop and mobile sizes and extended source field, icon, spacing and tactile button styling across reference-free recovery and Google pages. Kept production authentication and privacy behavior. Edge captured paired original/Blade login and registration at 1440/768/390 px and checked the affected public pages in English light and Arabic dark, plus signed-in change password. The Google completion view used isolated visual fixture fields; live OAuth remains deferred. Isolated SQLite authentication PHPUnit passed 43 tests / 472 assertions with one skipped, and the production Vite build passed. Full regression was deferred. See [UI03 verification and retained differences](docs/frontend/user/03-authentication-visual-parity.md). No migration, API contract, Admin React, commit or push.

### UI04 — Dashboard and My Trackers visual parity

Aligned production tracker controls with the original status tabs and card geometry, restored the mobile heading/create layout, and connected the shared header search to the existing owner tracker filter. Preserved database-backed dashboard analytics, Habit streaks, tracker lifecycle, authorization, privacy and additional production fields. Paired Edge captures cover dashboard, My Trackers, create and entry dialogs at affected widths; both pages rendered at 1440/768/390 px in English/Arabic and light/dark without horizontal overflow. The first desktop tracker card is now 3 px from the pinned reference. Isolated SQLite passed 27 targeted tests / 513 assertions; Vite production build passed. Full regression deferred. See [UI04 evidence and remaining differences](docs/frontend/user/04-dashboard-trackers-parity.md). No migration, API contract, Admin React, commit or push. Tracker Details and social refinements remain future work.

### UI05 — Tracker details and dialogs visual parity

Matched the pinned detail hero at 1440/768 px exactly in y-position and height, and within 1 px at mobile y-position. Restored source badges, summary cards, information cells, intention, calendar order and selected-date cue; styled Journey/Habit entry history and retained production streak, lifecycle, media, timezone, privacy and public projections. Edit Tracker now follows the source 520 px dialog; Edit Entry uses a native dialog with the existing secure form. Edge captured affected paired desktop/tablet/mobile views, verified English/Arabic light/dark without page or dialog horizontal overflow, exercised tracker/entry edits and calendar selection, and observed public detail HTTP 200. Final isolated SQLite verification passed 70 targeted tracker, entry, Habit, calendar, Blade and protected-media tests / 1,014 assertions using a locally configured ffprobe binary. Production Vite build passed; full regression deferred. See [UI05 evidence and remaining discrepancies](docs/frontend/user/05-tracker-details-visual-parity.md). No migration, API, Admin React, commit or push.

### UI06 — Profile and Settings visual parity

Matched the pinned personal Profile hero geometry at 1440, 768 and 390 px with equivalent identity data. Retained source cover/avatar, summary cards and two-column structure, added real recent tracker rows to the progress panel, and aligned Edit Profile, image editing, Settings, Privacy, Security, Onboarding, export and lifecycle controls with the established visual system. Personal and guest public pages preserve real values, protected media and privacy; social counts remain unavailable instead of using prototype data. Paired Profile/Edit Profile captures and current-only account captures were checked in Edge at all three widths in English/Arabic light/dark without horizontal overflow. Isolated SQLite passed 40 profile, settings, privacy, account and Blade tests / 421 assertions; production Vite build passed. Full regression deferred. See [UI06 evidence and remaining discrepancies](docs/frontend/user/06-profile-settings-visual-parity.md). No migration, API, Admin React, commit or push. UI05 changes remain uncommitted in the same working tree.

### UI07 — Final visual verification and acceptance

Reviewed UI01–UI06 evidence and all existing Guest/User Blade destinations against the pinned original. Completed the owner-approved Arabic landing marketing localization with illustrative/upcoming wording for prototype claims and corrected an RTL decorative 64 px overflow. Edge verified 78 guest/user route and viewport states, representative interactions, both languages, light/dark and desktop/tablet/mobile with no document overflow or page errors. Inspected routes/views for retired User React mounts; none are used by Guest/User pages. Final affected isolated SQLite suite passed 139 tests / 1,625 assertions with one MariaDB-only skip; the final Blade-only follow-up passed 12 / 219 assertions. User Blade and Admin React production builds passed; the Admin build retained its existing chunk-size advisory. No complete platform regression, migration, API change, Admin React source change, commit or push. UI05/UI06 work remains uncommitted and preserved. [Final visual acceptance record and remaining production differences](docs/frontend/user/07-final-visual-acceptance.md). Stop after UI07; U07 has not started.

### U07 — Social relationships and follow system

Implemented user and tracker follows, request decisions, follower removal, paginated relationship management, blocking, and approved private profile field sharing. Verified minor approval rules, bidirectional blocks, lifecycle cleanup including legacy recovery, and independent tracker, entry and protected media access using the existing schema. The affected suites passed 44 SQLite tests with 549 assertions and one MariaDB-only skip, and 33 MariaDB tests with 326 assertions. Final social and profile/settings checks after the recovery change passed 28 SQLite tests with 274 assertions and one MariaDB-only skip, and 29 MariaDB tests with 281 assertions, including independent connection checks. Edge verified the two-account workflow and desktop, tablet and mobile layouts. User production build passed. No migration or full regression was required. [U07 workflows and verification](docs/frontend/user/07-social-relationships.md). Future social features remain outside this milestone.

### U07.1 — Relationship lifecycle correction

Corrected U07 lifecycle behavior in `e941ee0`. Deactivation and pending deletion retain follow rows and pending requests while access is disabled. Recovery displays eligible relationships again under current privacy rules, keeps pending requests pending, and leaves previously shared content private. Blocking removes relationships for the exact pair in both directions, and neither unblocking nor recovery recreates removed rows. Permanent deletion follows the existing retention policy. SQLite passed 15 tests with 284 assertions and two MariaDB-only skips. Isolated MariaDB passed 17 tests with 295 assertions. No migration or UI template changes. See [U07 lifecycle rules and verification](docs/frontend/user/07-social-relationships.md#u071-lifecycle-verification).

### U08.1 — Posts and progress sharing

Added standalone and explicit entry-linked posts, private drafts, accepted-follower and public audiences, details and protected media, owner edit and removal, and paginated Profile Posts with authorized counts. An additive migration supplies post visibility and durable duplicate prevention. Rollback unpublishes non-public posts before removing the audience field. SQLite passed 15 post/entry cases with 249 assertions and one MariaDB-only skip, plus 17 affected integration and rollback cases with 370 assertions. MariaDB passed 18 post/moderation cases with 323 assertions and two dashboard/rollback cases with 27 assertions. The public-preview follow-up passed one case with 32 assertions on each engine. Edge verified representative English light and Arabic dark workflows, and the User production build passed. See [U08.1 workflows, deployment and limitations](docs/frontend/user/08.1-posts-progress-sharing.md).

### U08.2 — Post interactions and user reporting

Added post reactions, paginated comments and one-level replies, private Saved Posts, and post/comment reports that enter the existing Admin review queue. Interactions, counts, and saved pages honor current audience, accepted follows, blocks, account eligibility, minor restrictions, and moderation. Private comments show handles only to the permitted audience. SQLite passed 11 affected cases with 254 assertions and one MariaDB-only skip. MariaDB passed the 11 application cases and both final lock cases with 27 assertions in the focused concurrency run. The final private-author check passed one case with 16 assertions on each database. Edge workflows and the User production build passed. No migration or new dependency. See [U08.2 workflows, rules, and verification](docs/frontend/user/08.2-post-interactions-and-reporting.md).

### U09.1 — Following feed backend

Added a backend service that retrieves authorized posts by accepted user follows and posts linked to followed trackers. It reuses publication, audience, account, blocking, moderation, and source-visibility rules. Each post appears once, ordered by publication time and ID descending with cursor pagination. No route, UI, or schema changes. Tests, builds, and browser verification were omitted as requested.

### U09.2 — Following feed Blade integration

Connected the authenticated Community Feed to U09.1 and rendered authorized posts with the existing cards, reactions, discussion, saves, and report actions. Load More appends cursor results with an accessible loading state and retry, and links support full-page pagination. Added bilingual empty and error states to the reference layout. Explore and feed search remain future work. Tests, builds, and browser verification were omitted as requested.

### U09.3 — Discover feed

Enabled Explore as the default Community Feed tab. Existing post access rules limit results to eligible public posts by other authors. Ranking gives 12 points for the last two days or 5 for the rest of the last week, 6 for a linked tracker in a selected interest category, and up to 10 for eligible public reactions. Cursor pagination uses score, publication time, and ID. Its one-day ranking window anchors recency and excludes new posts and reactions from later pages, while permission changes and removals take effect immediately. Reuses Blade cards, interactions, and Load More. Feed search remains future work. Tests, builds, and browser verification were omitted as requested.

The local production bundle predated the Community Feed and omitted its stylesheet. Moved the feed styles into the application CSS entry used by the Blade shell, restored reference spacing and controls, and rebuilt the User Vite assets. Feed behavior and authorization are unchanged.

Moved the unverified-email notice into a bilingual mail icon disclosure in the signed-in header. The existing resend action and its feedback sit inside the disclosure, which is only rendered for unverified users. The focused SQLite header and signed-in page checks passed, and the User Vite build succeeded.

### U09.4 — Community Feed search

Added Arabic and English search in Explore and Following. Search matches post text, author names, and usernames within the existing authorized results. Tabs and Load More retain the query, while submitting or clearing a search starts from page one. Existing ranking and cursor ordering are unchanged. The User Vite build passed. No tests were run as requested.

### U11.1 — Notifications backend

Added private in-app social notifications, cursor pagination, unread counts, read actions, and scheduled tracker reminders using existing storage and preferences. Notification queries recheck account, block, audience, and source visibility. No migration or UI changes. See [API and scheduling](docs/frontend/user/11.1-notifications-backend.md). No tests were run as requested.

### U11.2 — Notifications Blade integration

Connected the header unread badge and Blade inbox to U11.1. The inbox displays authorized events with protected public avatars or initials, local timestamps, contextual links, read actions, and cursor-based Load More. The pinned reference has no inbox screen, so the page uses its shared cards, controls, and navigation. Rebuilt the User Vite assets. No tests were run as requested.

### U11.3 — Real-time notifications

Added after-commit Laravel Reverb signals on session-authorized private channels. Blade now refreshes the inbox and unread badge in place, deduplicates incoming UUIDs, and shows a toast for a currently visible unread event. See [Reverb deployment settings](docs/frontend/user/11.3-realtime-notifications.md). No migration or messaging changes. No tests were run as requested.

### U12.1 — Progress analytics backend

Extended owner-only analytics with calendar day, week, month, and year ranges, annual trend buckets, daily heatmap values, logging consistency and streaks, and Habit completion rates by scoring unit. Individual Habits also expose the existing streak snapshot. Existing timezone, moderation, ownership, and Habit scoring rules apply. No UI, schema, or dependency changes. No tests were run as requested.
