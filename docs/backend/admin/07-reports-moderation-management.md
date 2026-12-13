# Reports and centralized moderation management

Prompt 18 continues `595b699808878482f990e4cb0b6cf0759e2bf5d2` on `feature/18-reports-moderation`. The module coordinates existing account/content moderation; it does not implement report submission, appeals, a frontend, conversation browsing, or automated punishment.

## Lifecycle and assignment

`pending → claim/assign → under_review → resolve/dismiss → resolved/dismissed`. Release returns an assigned case to pending. Super Admin reopening requires a fresh, single-use reauthentication proof and returns the closed case to pending without an assignment. Reopening never reverses an action. Reviewers must claim or receive the new assignment before inspecting evidence again.

`reviewed_by` and `reviewed_at` remain historical closure fields. New nullable `assigned_to_admin_id`, `assigned_by_admin_id`, and `assigned_at` represent current controlling assignment. Historical review actors are deliberately not backfilled into current assignments. Old unassigned open cases must be claimed. Existing integrations supplying `report_id` now require the current assigned reviewer and an open under-review case, including the earlier tracker, entry, post, comment and account moderation APIs.

Claiming is atomic. A same-reviewer repeat does not append another event; another reviewer receives 409. Only Super Admin can assign/reassign. Reviewers must be active, have confirmed TOTP, have a supported role, not require recovery, and retain all required review and target permissions. Reassignment immediately ends the previous reviewer's evidence authority. Super Admin can discover inactive assignments with `GET /reports?inactive_reviewer=1` and reassign them. Nothing automatically releases or deletes historical assignments.

Escalation clears current assignment, retains an open pending case and records escalation fields. Ordinary Admins lose access to the protected escalation queue. Only Super Admin can claim or receive an escalated case. Release/reopen preserves escalation protection. Repeated effective escalation does not append duplicate events. Escalation applies no punishment.

Priority is `urgent`, `high`, `normal`, or `low`; queue order follows that order, then oldest creation timestamp and ID. A meaningful reason is required to change priority. No-op priority updates create no history.

Resolution accepts a documented non-punitive decision; no action is required. Dismissal rejects a case with an effective associated blocking restriction (409), requiring explicit reversal first. Warnings are historical notices, not blocking restrictions. Both operations preserve evidence and actions, record the responsible actor and closure timestamp, and end open-case evidence authority. Every closure reason is durable in its audit event, including earlier closures after reopening.

## Permissions and privacy

The existing catalog remains at 70 permissions; no role or permission is added.

| Capability | Required authority |
|---|---|
| Queue/details/history/statistics | `reports.view`, target permission, case visibility scope |
| Claim/evidence/priority/release/escalate | `reports.review`, current case rules and target permission |
| Resolve/dismiss | `reports.resolve` / `reports.dismiss`, current assigned reviewer |
| Assign/reassign | Super Admin, `reports.review`, eligible recipient |
| Reopen | Super Admin, `reports.review`, fresh single-use proof |
| Case/global actions | `moderation.actions.view`, target permission, authorized case scope |
| Apply punishment | Current reviewer plus existing operation-specific account/content policy |
| Reverse | Existing target restoration policy, appropriate temporary/permanent reversal permission, issuer authority and proof where required |

Ordinary queue scope includes unassigned open reports, own assignments and own historical closures; escalated reports and another reviewer's assignments are excluded in SQL before pagination. Super Admin has broad operational metadata access, but must be the current controlling reviewer to inspect evidence or apply a report action. Assignment grants no additional permissions.

The explicit registry is `user`, `tracker`, `entry`, `post`, `comment`, `message`, `creator_profile`, `product`, `product_version`. No client-controlled class is instantiated. The last four target types support safe metadata review only; their punishment capabilities are deferred.

Lists select operational columns without hydrating descriptions or evidence. Details omit reporter identity, private descriptions, raw evidence and resolution notes. History projects safe state fields rather than raw audit snapshots. Decision reasons are disclosed only to Super Admin or the current/historical responsible reviewer. No endpoint returns complete user/administrator models.

Evidence inspection locks and rechecks the exact target and case, invokes the existing content-access resolver, and writes mandatory audit records before disclosure. Only the reported tracker title/description, entry title/content, post caption, or comment text can be returned. A reported post does not authorize its source entry; a reported entry does not authorize siblings. Minor, unknown-age, private and unpublished content remains excluded from broad public-content browsing. Authorized exact-report inspection remains distinct from public visibility. Deleted comments yield metadata only; missing targets return 404 and retain case history.

Message reports expose only report/target references: there is no approved message-body permission in the fixed catalog. No body, conversation, participants, linked media or sibling message is returned. Commercial targets likewise expose references only. Stored evidence JSON has no approved trusted field schema: this version returns an availability flag and current exact-target evidence, **never raw stored evidence JSON or arbitrary report descriptions**. Evidence URLs are not fetched; storage paths and downloads are not returned.

All responses use the existing no-store administrative session middleware. Missing authentication/pending TOTP returns 401, missing authority 403, unavailable case scope/target 404, transition/receipt conflicts 409, CSRF mismatch 419, validation failures 422 and throttling 429. Denial monitoring uses existing actor/route/event deduplication for 60 seconds, after failed transactions unwind, without logging request bodies.

## All 20 API contracts

Base: `/api/v1/admin`. Every endpoint below is implemented, uses the web CSRF/session stack, full `admin.auth`, explicit permissions and session blocking. Mutations require `X-CSRF-TOKEN`; retain the encrypted administrative cookie. Numeric path IDs are mandatory.

| Method | Path | Body/result |
|---|---|---|
| GET | `/reports` | Safe paginated case metadata |
| GET | `/reports/statistics` | Current status/priority counts, unassigned/escalated counts, recorded closure count and mean seconds |
| GET | `/reports/queue` | Open cases ordered by priority/time/ID; also requires review permission |
| GET | `/reports/{report}` | Metadata, available operations, exact evidence authority flag |
| GET | `/reports/{report}/evidence` | Exact target allowlist or metadata only; mandatory audit |
| GET | `/reports/{report}/history` | Paginated durable workflow projection |
| GET | `/reports/{report}/actions` | Only actions explicitly linked by `report_id` |
| POST | `/reports/{report}/claim` | Empty body or optional `reason` |
| POST | `/reports/{report}/assign` | `admin_id`, `reason` |
| POST | `/reports/{report}/release` | `reason` |
| POST | `/reports/{report}/priority` | `priority`, `reason` |
| POST | `/reports/{report}/escalate` | `reason` |
| POST | `/reports/{report}/actions` | `action_type`, `reason`, `duration_days` only for suspension |
| POST | `/reports/{report}/resolve` | `resolution_notes` |
| POST | `/reports/{report}/dismiss` | `reason` |
| POST | `/reports/{report}/reopen` | `reason`; fresh proof required |
| GET | `/moderation/actions` | Authorized cross-target action metadata |
| GET | `/moderation/actions/statistics` | Retained/effective/expired/revoked counts, types and distinct effective targets |
| GET | `/moderation/actions/{action}` | Safe action summary and current reversal availability/proof requirement |
| POST | `/moderation/actions/{action}/reverse` | `reason`; optional `report_id` for exact open private-content context |

Responses are `{success:true,data:...}`. Newly created report-driven moderation actions return 201 with `data.created=true`; an existing action/receipt retry returns 200 with `data.created=false`. Other successful operations return 200. Paginated responses contain `data.items` and `data.pagination` (`total`, `current_page`, `per_page`, `last_page`). Reasons and resolution notes must be strings of 10–1,000 characters. Unexpected mutation fields are rejected. Per-page range is 1–100, default 20. Pagination occurs in SQL.

Report filters: `status`, `priority`, `target_type`, exact numeric report-ID `search`, exact bounded `reason`, `scope` (`unassigned`, `assigned_to_me`, `escalated`, `all_authorized`), `created_from`, `created_to`, `inactive_reviewer`, `page`, `per_page`. Dates are `Y-m-d`; end dates include the full UTC date. Text/evidence search, owner/activity filters and arbitrary sorts are rejected. `all_authorized` never broadens the actor's SQL scope.

Report statistics include assigned/unassigned/urgent/escalated open cases and target/priority/status distributions. Current-row counts and `received_during_period` use the selected creation cohort. Durable `recorded_closures` is all recorded closures for currently authorized cases matching non-date filters. `closed_during_period` and average recorded resolution seconds instead select closure events by occurrence date, without requiring the report to have been created in that period. An older case closed twice today after reopening contributes two recorded closure events, while its current snapshot remains one report. Legacy closures without durable workflow events are not invented.

Action filters: `target_type` (five implemented domains), `action_type` (stored identifiers), `status`, `issuer_role`, `report_id`, `created_from`, `created_to`, `page`, `per_page`. Ordering is newest ID first. No arbitrary `effective_at` or sort expression is accepted. Effectiveness is evaluated at current application time, independently of stored status: starts must have arrived, ends must not have arrived, status must be active and revocation absent. Warnings are not blocking. `distinct_effective_targets` prevents duplicate target counts; action counts intentionally count action rows. Empty averages are null. Action lists return no reasons or private content. Date filters select creation cohorts for the retained/type/effectiveness counts and `applied_during_period`. The separate `reversed_during_period` metric applies the same date bounds to `revoked_at`, without also requiring creation inside that period; earlier actions reversed today are therefore counted correctly.

## Dispatcher, receipts, audit and notifications

`ReportModerationDispatcher` resolves target references from the report. User actions are `warning`, `temporary_suspension`, `permanent_ban`; suspension durations are 1, 3, 7, 14 or 30 days. Content action is `restrict_content`, mapped to stored `restrict_distribution`. It invokes `UserModerationService` and `ContentModerationService`, never HTTP controllers or a second restriction implementation. Content-owner punishment is not implicitly supported: use an explicit user report. Client target overrides and unsupported domain/action combinations return 422. An already effective restriction linked to another/no case returns 409 rather than fabricating an association. Applying an action does not close its report.

Reversal delegates to existing restoration services and preserves parent/account/other restrictions, voluntary deactivation, pending deletion, privacy and original content. A warning is not reversible. Higher-authority content reversals and permanent-account reversals require the existing single-use proof. A closed private-content case cannot supply evidence authority for restoration: provide a separately valid exact-target open assigned `report_id`, or explicitly reopen and claim the case. Reversal never automatically reopens a report. Global reversals append one linked case event and retain the underlying domain audit.

`Idempotency-Key` is optional and must contain 8–128 alphanumeric/`.`/`_`/`-` characters. Workflow receipts reuse `content_moderation_requests` with target type `report`; domain actions retain existing domain receipt tables. Keys are actor/target bound, fingerprints include operation and normalized input, conflicting reuse is 409. Receipts contain only safe response references/state. Authorization and current assignment are checked before replay. Reopen, permanent account actions (including cached retries), and higher-authority content restoration consume a fresh proof before a receipt can replay. Identical non-sensitive retries create no duplicate effective action/event/notification. A completed lifecycle change or reassignment can make an old receipt inaccessible; receipts never override current access. Use a new key for a distinct operation.

Workflow events use `audit_logs.target_type=report`, report ID, `report.{operation}`, actual actor, allowlisted state, reason, generated UUID correlation and timestamp. Events include claim/assign/release/priority/escalate/resolve/dismiss/reopen/evidence inspection/action application/reversal. Historical events are never invented for legacy data. Closure durations are stored in durable closure events; current status and recorded closure history are separately measured. Mandatory audit failure rolls back the mutation or blocks evidence disclosure.

Administrative assignment and escalation notices target the Admin notifiable model. Reporter closure notices contain only report ID and status event. All are database notifications queued after commit. Underlying domain services remain the sole source of affected-user moderation notifications. No regular-user notice/appeal API is claimed.

## Transactions, schema and deployment

Workflow-only mutations: current actor → recipient administrator (assignment only) → report → receipt. Content actions and evidence: current actor → owner user(s), ascending for social content → tracker → entry → post → parent comment → target comment → exact report → action/receipt/proof as required by the established service. References are rechecked under locks. Target locks are acquired before report locks to match earlier direct moderation paths. Existing transaction retry policies remain bounded; InnoDB tests use independent PDO connections and one-second contender lock waits.

The additive `2026_12_06_180000_add_report_workflow_assignment` migration adds the three assignment fields and nullable `escalated_at`, `escalated_by_admin_id`, `escalation_reason`. Administrator FKs use null-on-delete. A composite assignment/status index supports reviewer queues; existing status/priority indexes support the remaining queues. MariaDB EXPLAIN on isolated fixtures selected `reports_assignment_status` for reviewer/status lookup and the existing status/priority index for escalation/status lookup. These are small-fixture query plans, not production benchmarks. No new events or receipt table is necessary. Apply the additive migration to the explicitly intended deployment database **before** deploying these routes. No destructive development migration was run.

Dashboard overview/moderation/attention add unassigned and escalated operational counters. Existing pending/urgent/current closure, progress/WAPM and cohort resolution definitions remain unchanged. Moderation additionally counts durable closure events in the selected occurrence period. Report statistics distinguish current rows from recorded closure events after reopening. Existing permission-aware caches keep TTLs of 60s overview, 120s moderation, 30s attention and 15s recent activity; no cache flush occurs. Recent activity retains existing current-state report events; durable review history is accessed through case history.

## Verification

Baseline MariaDB reproduced 176 passed / 2,450 assertions before implementation. The initial SQLite baseline terminal result was not retained. To capture independent evidence, the exact Prompt 17 commit was archived into a separate temporary checkout with its own SQLite file, copied vendor dependencies and a freshly generated test-only encryption key: **163 passed, 13 skipped, 2,103 assertions**, matching the checkpoint. No development environment credentials were copied. Full post-change results are recorded below after final regression.

The new HTTP suite exercises all 20 routes, real encrypted cookies, CSRF, pending TOTP, fixed permissions, queue ordering/filters, assignment/reassignment/deactivation, priority/release/escalation/closure/reopening, exact evidence privacy, audit rollback, all five action domains, safe message/commercial metadata, idempotency and single-use permanent-action retries. Existing security suites continue to cover guard isolation, session persistence/revocation, credential generations, TOTP/recovery replay, invitation and media boundaries.

The new MariaDB service test genuinely contends claims, assignment/evidence in both directions, closure/action creation, resolution/escalation, duplicate action receipts, direct/report-driven content moderation, and duplicate escalation. Earlier MariaDB tests exercise account/content/social reversals and atomic session proof consumption; those are reused coverage, not newly claimed end-to-end dispatcher proof races. These bounded blocking tests verify real service lock contention and post-commit outcomes; they do not prove every possible production interleaving.

Actual runtime is PHP 8.5.11 and MariaDB 10.4.32. Independent PHP 8.4 and MySQL execution remain outstanding. Test connections are hard-selected in the existing testing-only TestCase; isolated MariaDB port 33325 uses `backend/storage/p18-mariadb`, schema `taqaddomi_testing`, never XAMPP's development data directory/port 3306. The new schema was applied as an upgrade over the baseline and through clean regression migrations. Test-only configuration was not added to production files.

### SQLite skip reasons

Final full regression on the completed implementation:

| Database | Total | Passed | Failed | Errors | Skipped | Assertions |
|---|---:|---:|---:|---:|---:|---:|
| SQLite | 193 | 179 | 0 | 0 | 14 | 2,418 |
| MariaDB 10.4.32 | 193 | 193 | 0 | 0 | 0 | 2,785 |

Both route lists show the intended 16 report and 4 global moderation endpoints. Affected PHP files passed Pint; whitespace checks passed. The Postman JSON parsed with all 20 endpoint examples and 15 negative examples. Separate disposable MariaDB and SQLite migration harnesses passed clean migrations, pre-assignment-schema historical report upgrade, no inferred reviewer assignment, rollback and reapplication. The MariaDB harness exposed and corrected FK/index rollback order: remove assignment foreign keys before dropping their supporting composite index. Every original historical report field was compared before/after upgrade and rollback. The disposable migration schema was dropped; no development schema migration was run.

Cleanup shut down only isolated port 33325 and confirmed tracked PID 27344 had exited before removing its temporary directory. The temporary baseline archive/checkout, SQLite migration fixture, migration harness, test ini and Postman generator were removed. The regular ignored SQLite test database remains available. XAMPP on port 3306 responded `mysqld is alive` after cleanup; phpMyAdmin returned HTTP 200 without `HY000/2002`/invalid-settings errors. No development credentials were changed and no claim is made about inspecting real application data.

All engine-specific cases run on MariaDB; SQLite cannot verify their InnoDB/schema behavior. Exact skip messages in the suite:

- `Requires a dedicated migrated MariaDB test database.` (1 DomainModelTest schema case)
- `Use a dedicated migrated test schema.` (5 DemoDataTest cases)
- `Requires independent MariaDB InnoDB connections contending on the user account row.`
- `Requires independent MariaDB InnoDB connections contending on the administrator account row.`
- `Requires independent MariaDB InnoDB connections for unique-index and row-lock contention.`
- `Requires independent InnoDB connections on MariaDB to verify row locks.`
- `Requires two MariaDB connections contending on InnoDB session rows.`
- `Requires independent InnoDB connections running content moderation service transactions.`
- `Requires independent InnoDB connections executing social moderation services and source/parent lock contention.`
- `Requires independent InnoDB connections executing report workflows, evidence, and moderation lock contention.`

The remaining eight messages each account for one skipped test, giving 14 SQLite skips in total. No new skip condition was added to a failing test; the new report concurrency test requires the unavailable InnoDB engine on SQLite and runs on MariaDB.

### Remaining integration requirements

Stored evidence ingestion/schema and approved message-body inspection remain deferred. Independent production review of retention and reviewer procedures remains necessary. Remote administrator recovery identity verification, production invitation delivery, simultaneous invitation confirmation coverage, CAPTCHA, regular-user access enforcement, public feeds, follow/block/membership integration, protected media delivery and independent PHP 8.4/MySQL execution remain unresolved. Nothing in this phase claims to complete them. Account Appeals remains Prompt 19 and has not been started.

## Changed file inventory

Created (12):

- `backend/app/Http/Controllers/Admin/ReportManagementController.php`
- `backend/app/Http/Middleware/MonitorReportAccess.php`
- `backend/app/Notifications/ReportWorkflowNotification.php`
- `backend/app/Policies/Admin/ReportPolicy.php`
- `backend/app/Services/Admin/ReportAccess.php`
- `backend/app/Services/Admin/ReportModerationDispatcher.php`
- `backend/app/Services/Admin/ReportTargetLocks.php`
- `backend/app/Services/Admin/ReportWorkflowService.php`
- `backend/database/migrations/2026_12_06_180000_add_report_workflow_assignment.php`
- `backend/tests/Feature/Admin/Reports/ReportConcurrencyTest.php`
- `backend/tests/Feature/Admin/Reports/ReportManagementTest.php`
- `docs/backend/admin/07-reports-moderation-management.md`

Modified (15):

- `backend/app/Models/Moderation/Report.php`
- `backend/app/Providers/AppServiceProvider.php`
- `backend/app/Services/Admin/Dashboard/DashboardActivity.php`
- `backend/app/Services/Admin/Dashboard/OperationalAnalytics.php`
- `backend/app/Services/Admin/ModerationContentAccess.php`
- `backend/app/Services/Admin/UserModerationService.php`
- `backend/routes/admin.php`
- `backend/tests/Feature/Admin/Dashboard/DashboardModulesTest.php`
- `backend/tests/Feature/Admin/Social/SocialManagementTest.php`
- `backend/tests/Feature/Admin/Tracking/TrackingManagementTest.php`
- `backend/tests/Feature/Admin/Users/UserModerationTest.php`
- `docs/backend/database/05-moderation-system.md`
- `docs/backend/implementation-progress.md`
- `docs/backend/postman/taqaddomi-admin-auth.postman_collection.json`
- `implementation-progress.md`

The Postman collection preserves earlier folders and adds Reports Management (16 requests), Moderation Actions Management (4), and 15 negative fixture checks. It contains blank variables and placeholders, not real credentials or evidence. Use the described workflow order and separate cookie jars; do not run destructive fixture examples against real data.
