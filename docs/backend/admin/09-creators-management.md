# Creators and creator applications

Prompt 20 continues verified Prompt 19 commit `bd91bd4317a8111803d38f1db1019932c163960f` on `feature/20-creators-management`. Git ancestry also includes the workflow instructions. Recorded previous verification was retained; no complete baseline was rerun. Follow [AGENTS.md](../../../AGENTS.md), [creator economy database rules](../database/04-ai-commerce.md#plans-subscriptions-and-creator-approval), and existing [account moderation](02-users-management.md).

## API contracts and permissions

Base: `/api/v1/admin`. All 15 endpoints use full admin authentication/TOTP, isolated encrypted session cookies, CSRF, no-store responses, session blocking and the unchanged fixed permission catalog. **All four creator permissions are currently Super Admin-only.** This feature grants ordinary Admins no additional authority.

| Method | Path | Permission / contract |
|---|---|---|
| GET | `/creator-applications` | `creators.view`; safe paginated metadata |
| GET | `/creator-applications/statistics` | `creators.view`; status/review counts and decision times |
| GET | `/creator-applications/{id}` | `creators.view`; sensitive experience requires current review ownership and audit |
| GET | `/creator-applications/{id}/history` | `creators.view`; safe paginated workflow events |
| POST | `/creator-applications/{id}/review` | `creators.applications.review`; begin/record review |
| POST | `/creator-applications/{id}/approve` | `creators.applications.resolve` plus current review ownership |
| POST | `/creator-applications/{id}/reject` | `creators.applications.resolve` plus current review ownership |
| GET | `/creators` | `creators.view`; retained profiles and effective eligibility |
| GET | `/creators/statistics` | `creators.view`; stored statuses and eligible count |
| GET | `/creators/{id}` | `creators.view`; safe profile/account eligibility metadata |
| GET | `/creators/{id}/activity-summary` | `creators.view`; aggregate commercial counts only |
| GET | `/creators/{id}/history` | `creators.view`; safe lifecycle events |
| POST | `/creators/{id}/suspend` | `creators.manage` |
| POST | `/creators/{id}/restore` | `creators.manage`; current account eligibility required |
| POST | `/creators/{id}/revoke` | `creators.manage`, Super Admin, fresh single-use reauthentication |

Every mutation requires `{ "reason": "Meaningful review or lifecycle reason." }`, 10–1,000 characters. Server-controlled/unknown fields are rejected. Responses use `{success:true,data:...}`, HTTP 200; existing 401/403/404/409/419/422/429 conventions apply. Read limit: 60/minute; mutation limit: 10/minute per administrator.

Pagination defaults to 20, maximum 100; results include `items` and `pagination` with total/current_page/per_page/last_page. Shared filters: exact numeric ID `search`, exact bounded `expertise`, `status`, UTC `from`/`to` dates (`Y-m-d`, inclusive end date), `sort_by`, `sort_direction`, `page`, `per_page`. Application dates/sorting use `created_at`; creator dates/sorting use `approved_at`; both allow `id` sorting. Applications additionally accept `review_state=unassigned|assigned_to_me|assigned`; creators accept `eligibility=eligible|ineligible`. No private experience/evidence text search, arbitrary sorts, or unrelated user activity filters exist. Authorization, eligibility filters, pagination and counts run in SQL. Lists do not hydrate application experience/evidence; profile eligibility is projected in one query rather than resolved per listed owner.

## Review and application lifecycle

Stored application states remain `pending`, `approved`, `rejected`, `withdrawn`. No `under_review` status was added: `review_state=under_review` in responses is derived from a pending application with a current reviewer. Input `status=under_review` is invalid.

Review assigns the current eligible administrator and preserves historical `reviewed_by`/`reviewed_at`. Same-reviewer repeats create no duplicate audit. Another still-qualified review owner conflicts; an authorized review can explicitly take over from an inactive/unqualified former owner, with history retained. Review ownership grants no extra permission. Approval/rejection require that current owner. Terminal and withdrawn applications cannot be reviewed or decided again through unsupported transitions.

Only the current reviewer of a pending application may inspect its experience text, after mandatory `creator_application.evidence_inspected` audit. Super Admin view permission alone returns metadata and null experience. Raw evidence JSON has no approved trusted field schema, so it is **not disclosed**; the authorized response supplies an availability flag. Identity documents, media paths and evidence URLs are never returned or fetched. Render experience as escaped untrusted text, not executable HTML or automatically fetched links. Terminal application details and history do not disclose experience, raw snapshots, rejection reasons or confidential audit notes.

Approval requires a verified eligible adult regular User, relevant nonempty expertise/experience and no existing profile. It atomically creates one active Creator Profile and records the application decision. It uses the public username as initial author name and leaves professional biography null; private application experience and legal-name fields are not automatically published. Approval creates no books, products, purchases, subscriptions, balances or extra login identity. It establishes creator eligibility, not independent identity or expertise verification.

An existing active, suspended or revoked profile causes approval conflict. A new application cannot bypass a separate suspension or revive revoked eligibility. Rejection records its reason, actual reviewer and time without deleting/suspending the regular account. Resubmission/cooldown policy and user-facing submission remain future work; no arbitrary cooldown was invented. Future submission must serialize on the user and preserve the approved one-pending-application rule.

## Effective eligibility and profile lifecycle

`App\Services\Creator\CreatorEligibility` exposes `accountEligible($account)`, `permits($profile)`, `eligibleUsers()` and `eligibleProfiles()`. It requires a real regular User, verified email at or before current time, adult classification using the existing `User::isAdult` semantics, and permission from `AccountAccess`. It checks effective restrictions rather than trusting a cached account-status field. Voluntary deactivation, pending deletion, unverified/minor/unknown-age accounts and effective account suspensions/bans deny eligibility. Expired restriction records follow the existing account resolver. Admin objects are never treated as commercial users; numeric IDs in the separate tables are not identities.

Profile eligibility additionally requires stored `active` status, a retained eligible owner and an approval timestamp that has arrived. Query and object forms account for leap-day birthdays and SQLite date/datetime representation; malformed legacy SQLite dates fail closed. Missing DOB is rejected by the resolver without weakening the existing non-null database constraint. No plan/follower threshold is added.

Profile transitions: active → suspended; suspended → active only after current eligibility checks; active/suspended → revoked. Same-state suspend/restore are no-ops only where still eligible; revoked is terminal for restoration. Revocation, including a successful receipt retry or same-state request, requires a fresh single-use proof. Failed transactions roll back proof consumption as well as state. Profiles with deleted owners remain retained, ineligible attribution records; they can be suspended/revoked but cannot be restored.

Account and creator restrictions are independent. Restoring an account never restores a separately suspended Creator Profile, and restoring a Creator Profile cannot override an account restriction. Profile mutations do not change account status, revoke purchases, change publication/version state, edit books/chapters or physically delete ownership records.

**Prompt 21 integration:** commercial creation/publication and new purchase services must lock the owning User, recheck `CreatorEligibility::permits`, enforce resource ownership, and then lock/update their domain records. An active profile or published product alone is insufficient. Previously purchased version entitlements need separate buyer authorization; creator restriction is not automatic revocation of historical purchases. Existing report/appeal policies do not grant private book/source/file access. End-to-end marketplace enforcement is not claimed before those APIs exist.

Activity summaries count retained books and generation states, products/stored publication states, versions/approved versions and simulated purchases using independent aggregates. No buyer IDs, source trackers/manifests, chapter text or files are returned. Demo counts are explicitly simulated; revenue and payouts are null. Application statistics distinguish pending assigned review from terminal statuses. Creation-cohort counts and actual decision timestamps are separate; average decision time uses valid stored approved/rejected review timestamps and is null when undefined. Creator statistics distinguish stored status from SQL-resolved commercial eligibility. Historical dashboard metric definitions/cache TTLs are unchanged; no cache flush occurs.

## Transactions, audit, receipts and deployment

Application writes lock current administrator → owning User → application → any existing profile. Profile writes lock administrator → retained User when present → profile. This shares the User lock with account moderation and prevents approval/restoration racing past account restriction. Same-owner approval also uses the existing unique profile/user index. Current authority and relationships are checked under locks. Existing bounded transaction retries remain.

Workflow history reuses `audit_logs` with target types `creator_application` and `creator_profile`. Events are `creator_application.reviewed|approved|rejected|evidence_inspected` and `creator.suspended|restored|revoked`. Audits contain actual actor, safe transition/reference fields, reason, UUID correlation and time; never raw application evidence. Mandatory audit failure rolls back protected state or blocks inspection. History returns only safe event/status projections.

Optional `Idempotency-Key` accepts 8–128 alphanumeric/`.`/`_`/`-` characters. Existing `content_moderation_requests` stores actor/target-type/target-ID receipts and operation/input fingerprints. No ledger table is duplicated. Conflicting reuse is 409. Current reviewer, authority, target status and relevant account eligibility are rechecked before replay; a receipt cannot bypass later suspension/revocation. Use a new key per distinct operation. Revocation receipt replay still consumes fresh proof. No-op/replayed changes produce no duplicate effective event or notification.

Decision/status database notifications use after-commit delivery, contain safe event/reference fields and omit confidential reasons/evidence. Configure the existing queue worker in asynchronous deployments. No email delivery, regular-user restricted notification access or new creator authentication is implemented.

Apply additive migration `2026_12_06_200000_add_creator_application_review_assignment` to the intended deployment database before deploying the APIs. It adds nullable `assigned_to_admin_id` (null-on-delete FK), `assigned_at` and reviewer/status index `creator_applications_assignment_status`. It preserves historical review fields, statuses, profile ownership uniqueness and all existing records, with no inferred assignment backfill. Existing pending applications need explicit review. No previously applied migration was edited. Automated tests verify prior-shape upgrade, historical fields, assignment FK, profile uniqueness, rollback and reapplication on both engines.

## Actual targeted verification

| Database | Distinct tests | Passed | Failed/errors | Skipped | Assertions |
|---|---:|---:|---:|---:|---:|
| SQLite | 63 | 62 | 0 | 1 | 1,167 |
| MariaDB 10.4.32 | 63 | 63 | 0 | 0 | 1,184 |

Coverage includes `CreatorManagementTest`, `CreatorMigrationTest`, `CreatorConcurrencyTest`, and directly affected `UserModerationTest`, `AdminAuthorizationTest`, `AdminRecentReauthenticationTest`, `DashboardModulesTest`, `ReportManagementTest` and `AccountAppealManagementTest`. Counts represent distinct final targeted cases, not duplicate diagnostic/rerun executions. The corrected age-boundary case and modified creator HTTP file were rerun after fixes; unchanged passing related suites were not repeatedly run.

The sole SQLite skip is: `Requires independent MariaDB InnoDB connections for creator approvals, account suspension, and restore/revoke contention.` It passed on MariaDB with 19 assertions. Actual service calls through independent PDO connections and bounded one-second contender waits verified same-application competing approval, approval/rejection, approval versus account suspension in both orders, and restoration versus revocation, including post-commit conflicts and one profile/revocation. Creator operations currently use independent clients of the same Super Admin because the approved matrix authorizes only that role; account-suspension contention uses a separate ordinary moderator. Notifications were faked only in the concurrency fixture, not as a substitute for DB state/locking; HTTP tests use real database notices to verify deduplication and audit rollback.

All 15 routes, Pint, Postman JSON and whitespace checks were verified. Actual runtime is PHP 8.5.11. Test configuration selected SQLite `storage/testing.sqlite` or isolated MariaDB port 33327, schema `taqaddomi_testing`, data directory `storage/p20-mariadb`, tracked PID 13980. Physical port/datadir/version were checked before migrations. Development `.env`, databases and real administrator credentials were not changed. No full baseline/regression was run; complete SQLite and MariaDB regression remains due at Prompt 21.

Prompt 20.1 finalized the existing implementation using these recorded results without rerunning verified application tests. All 15 expected routes and expanded web/auth/permission middleware, Pint, Postman JSON (15 requests and 18 negative examples), documentation links and whitespace were rechecked. Cleanup verified the isolated server's physical directory, shut down only port 33327, confirmed PID 13980 exited and removed the temporary database directory, test ini and completed Postman generator. XAMPP port 3306 still responded `mysqld is alive`; the ordinary ignored SQLite testing file was retained.

The existing Postman collection contains all 15 endpoint examples and essential negative fixtures. Prior unresolved independent PHP 8.4/MySQL verification, remote recovery, production invitation delivery, simultaneous invitation confirmation, CAPTCHA, regular-user access, feeds/follow/block/membership, protected media and restricted notice/appeal access remain. This phase adds no application submission, product CRUD, real payments, payouts, revenue shares, paid communities, mentorship, frontend or automatic suspension-expiry scheduling. Prompt 21 has not been started.
