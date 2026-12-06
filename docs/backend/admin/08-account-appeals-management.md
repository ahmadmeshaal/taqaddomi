# Account appeals management

Prompt 19 adds 11 administrative endpoints on `feature/19-account-appeals`. The verified base is workflow commit `f1fe13b5f27d26d6a05bc59fb5f2973022593bc1`, containing Prompt 18 commit `c2532ae3c66071df6402a3388c3a87b45f3e136d`. Both ancestry checks passed after fetching; the recorded baseline was retained rather than rerun. Follow [AGENTS.md](../../../AGENTS.md) and reuse the [report workflow](07-reports-moderation-management.md) and [account moderation rules](02-users-management.md).

## Contracts

Base: `/api/v1/admin`. All routes use full administrative authentication/TOTP, encrypted isolated session cookies, CSRF protection, permission checks, session blocking and no-store responses. Successful responses are `{success:true,data:...}` with HTTP 200. Existing 401/403/404/409/419/422/429 error conventions apply.

| Method | Path | Input or result |
|---|---|---|
| GET | `/appeals` | Safe paginated appeal metadata |
| GET | `/appeals/statistics` | Authorized current counts and recorded decision metrics |
| GET | `/appeals/queue` | Open authorized cases, oldest first by default |
| GET | `/appeals/{appeal}` | Metadata; current reviewer may inspect the exact appeal statement, with mandatory audit |
| GET | `/appeals/{appeal}/history` | Paginated safe workflow events |
| POST | `/appeals/{appeal}/claim` | Empty body or optional `reason` |
| POST | `/appeals/{appeal}/assign` | `admin_id`, `reason`; Super Admin only |
| POST | `/appeals/{appeal}/release` | `reason` |
| POST | `/appeals/{appeal}/escalate` | `reason` |
| POST | `/appeals/{appeal}/approve` | `resolution` |
| POST | `/appeals/{appeal}/reject` | `resolution` |

Reasons/resolutions are strings of 10–1,000 characters. Unexpected mutation fields, target overrides and direct status updates are rejected. Filters are exact numeric appeal-ID `search`, `status`, `action_type`, `scope` (`unassigned`, `assigned_to_me`, `escalated`, `all_authorized`), Super Admin-only `inactive_reviewer`, UTC `created_from`/`created_to` dates (`Y-m-d`), `sort_by` (`id`, `created_at`), `sort_direction` (`asc`, `desc`), `page`, and `per_page`. Default page size is 20, maximum 100. Free-text reason/user-history search and unsupported filters are rejected. Pagination returns `items` and `pagination` with total/current_page/last_page/per_page.

Lists and aggregates apply case visibility and exact user/action association in SQL before pagination. Ordinary Admins see unassigned open cases, own assignments and own historical decisions; escalated cases and another reviewer's assignment are excluded. Super Admin sees authorized operational metadata across reviewers. Queue defaults to creation time ascending with a stable ID tie-breaker. Reads are limited to 60/minute and mutations to 10/minute per authenticated administrator.

Statistics separate current status counts, pending review and escalated open cases from durable decisions. Date filters select the appeal creation cohort for current counts. `decisions_during_period` and `average_recorded_decision_seconds` instead use audit occurrence dates, including older appeals decided in the selected period. Legacy decisions without workflow audit events are not invented; undefined averages are null. Existing dashboard pending-appeal and report metrics retain their definitions and cache behavior; no cache flush is used.

## Authority, assignment and lifecycle

The existing 70-permission catalog is unchanged.

| Operation | Authority |
|---|---|
| List/statistics/details/history | `appeals.view`, `moderation.actions.view`, authorized case scope |
| Claim/review/release/escalate | Also `appeals.review`, active supported role, confirmed TOTP, no recovery requirement |
| Assignment/reassignment | Super Admin plus the review requirements; recipient must independently qualify |
| Temporary rejection | `appeals.resolve_temporary`, current reviewer, adequate issuer authority |
| Temporary approval | Also `moderation.actions.reverse_temporary`, `users.restore_temporary` and existing resource policy |
| Permanent rejection | Super Admin, `appeals.resolve_permanent`, current reviewer |
| Permanent approval | Also `moderation.actions.reverse_permanent`, `users.restore_permanent`, fresh single-use proof |

Ordinary reviewers may triage permanent or higher-authority cases and escalate them, but cannot approve or reject outside their resolution authority. Ordinary reviewers cannot resolve Super Admin/unknown-issuer restrictions. Existing legacy issuer-role fallback and account restoration policies remain authoritative. Rejection does not consume reauthentication because it does not reverse a restriction; permanent approval and every successful cached permanent-approval retry consume a fresh proof.

`pending → claim/assign → under_review → approve/reject → approved/rejected`. Reassignment stays under review; release returns to pending. Same-reviewer claims are no-ops with no duplicate history. Conflicting claims return 409. Only a current assigned reviewer can decide. Withdrawn appeals are terminal; no administrative withdrawal or reopening route exists.

Escalation clears assignment, retains a pending open case and protects it for Super Admin review. Releasing an escalated assignment does not remove protection. Repeated escalation cannot append another effective escalation. Super Admin can find inactive assignments with `inactive_reviewer=1` and reassign them; deactivated reviewers immediately lose access.

## Approval, privacy and integrity

Every appeal must reference a user-targeted action whose `target_id` exactly equals the appeal's `user_id`. Invalid associations are absent from lists/details/statistics and fail closed during mutations. Supported decisions concern `suspend_account` and `ban_account`; warnings and content restrictions cannot be approved through generic updates.

Approval delegates to the existing `ReportModerationDispatcher::reverse`, which calls the established `UserModerationService`. It does not independently update account status. Only the referenced effective restriction is reversed. Other effective suspensions/bans remain, voluntary deactivation and pending deletion conflict, and credential versions are not decreased. Old sessions/tokens are not recreated. Expired/already-reversed actions return 409 and leave the appeal under review; no fictitious approval is recorded. Rejection may document a decision even if an action has become inactive, without changing or extending it.

Appeal details disclose the statement only to the current eligible reviewer while under review, after mandatory `appeal.inspected` audit. Otherwise the statement is null. Super Admin status alone grants no statement-inspection bypass. Treat returned text as untrusted plain text in frontend rendering. Responses contain only account ID/effective status and exact restriction metadata, not emails, DOB, reporter identities, related report evidence, private progress/messages, media paths or unrelated user history. An appeal never reopens or grants inspection authority over a closed report. History projects event/reference/status fields, without raw audit snapshots or decision reasons.

Mandatory audit failure rolls back decisions, restriction changes, receipts, and consumed proof, or blocks statement disclosure. Historical reviewer/decision fields are preserved. Assignment/escalation/decision events use `audit_logs.target_type=account_appeal` with `appeal.claimed`, `assigned`, `released`, `escalated`, `approved`, `rejected`, or `inspected`, actual actor, safe state, UUID correlation and timestamp. Decision reasons are retained in the authorized audit store and appeal resolution, not copied into notices or broad responses.

## Transactions, receipts and notifications

Decision and sensitive-read locks follow current actor → owning user → referenced moderation action → appeal → receipt/proof as required by the existing service. References and current assignment are rechecked under locks. Workflow-only operations lock the actor, recipient administrator for assignment, then appeal. Direct reversals share the owning-user/action locks, preventing duplicate reversal or approval after a competing reversal. Transactions use the existing bounded retry conventions.

Optional `Idempotency-Key` accepts 8–128 alphanumeric/`.`/`_`/`-` characters. Existing `content_moderation_requests` stores actor/appeal-scoped receipts using target type `appeal` and a normalized operation/input fingerprint. Conflicting key reuse is 409. Ownership, issuer authority, current reviewer and matching recorded decision are checked before replay. Permanent approval retries require fresh proof even when returning a receipt. Keys do not authorize another actor or reassigned reviewer. Use a new key for each distinct operation. Lifecycle changes can make workflow receipts inaccessible; they never override current eligibility.

The appeal transaction owns decision idempotency; it deliberately does not forward a caller key to direct account restoration, preventing collisions with unrelated direct-domain receipts. Audit, reversal and appeal receipt commit atomically. The existing dispatcher preserves any linked report reversal audit without inspecting its evidence.

After-commit database notifications use `appeal_assigned`/`appeal_escalated` for the correct Admin notifiable model and `appeal_approved`/`appeal_rejected` for the owning user. Payloads contain only appeal reference/event. The underlying restoration service remains the sole source of the account-restoration notification. Identical decision retries add no duplicate notification. Run the application's configured queue worker for asynchronous delivery. Restricted-user notice access and appeal submission remain future work.

## Migration and deployment

Apply additive migration `2026_12_06_190000_add_account_appeal_assignment` to the explicitly intended deployment database before deploying these routes. It adds nullable current `assigned_to_admin_id`, `assigned_by_admin_id`, `assigned_at`, `escalated_by_admin_id`, `escalated_at`, `escalation_reason`, and the reviewer/status index `appeals_assignment_status`. Administrator FKs null on deletion. Historical `reviewed_by`, review timestamps, resolutions and the existing owner/action uniqueness constraint are preserved; no historical reviewer is inferred as current assignment. Existing open appeals need explicit claim/assignment. No receipt or workflow-history table is duplicated.

Automated migration tests exercise upgrade from the prior table shape, compare every original historical field, verify uniqueness and assignment FK enforcement, roll back and reapply on both engines. Rollback removes assignment FKs before their supporting index. No development schema or `.env` database configuration was changed.

## Actual targeted verification

| Database | Distinct targeted tests | Passed | Failed/errors | Skipped | Assertions |
|---|---:|---:|---:|---:|---:|
| SQLite | 58 | 57 | 0 | 1 | 998 |
| MariaDB 10.4.32 | 58 | 58 | 0 | 0 | 1,018 |

The final successful, non-overlapping test bundles were:

- SQLite: `AccountAppealMigrationTest|AccountAppealConcurrencyTest|UserModerationTest|AdminReauthenticationTest|AdminAuthorizationTest|ReportManagementTest|DashboardModulesTest` — 41 passed, one skip, 698 assertions; `AccountAppealManagementTest|AdminRecentReauthenticationTest` — 16 passed, 300 assertions.
- MariaDB: the 57 appeal HTTP/migration and directly affected moderation/authorization/reauthentication/report/dashboard tests — 998 assertions; the independent appeal concurrency test — 20 assertions.

The single SQLite skip is exactly: `Requires independent MariaDB InnoDB connections for appeal claims, competing decisions, and direct reversal contention.` That test passed on MariaDB. It executes actual service calls through independent PDO connections with bounded one-second contender waits, verifies competing claims and approval/rejection, checks duplicate receipts, and contends appeal approval against direct restoration in both orders. Post-commit checks reject stale competing decisions and verify no duplicate reversal.

HTTP coverage exercises all 11 endpoints, encrypted cookies, pending-TOTP/guest denial, permissions, assignment/reassignment/deactivation, escalation, temporary/permanent decisions, issuer authority, proof replay and rollback, inactive actions, other restrictions, voluntary account states, exact ownership, withdrawn terminal state, privacy, CSRF, mandatory audit rollback and notification deduplication. The migration and directly affected previous suites passed. Pint, route inspection, Postman JSON and whitespace checks passed.

Runtime: PHP 8.5.11. Testing used the existing testing-only TestCase configuration, SQLite `storage/testing.sqlite`, and isolated MariaDB port 33326 in `storage/p19-mariadb`, tracked PID 24556, schema `taqaddomi_testing`. Port/datadir/version were checked before test migrations. Full regression was intentionally deferred under AGENTS.md and remains scheduled for Prompt 21; no full-regression pass is claimed for Prompt 19.

Cleanup shut down only port 33326, confirmed PID 24556 exited, and removed the isolated data directory, test-only ini and temporary Postman generator. XAMPP on port 3306 still responded `mysqld is alive`. No development credentials, `.env`, or application database were changed.

The existing Postman collection includes all 11 requests and essential negative fixture checks. Prior unresolved remote-recovery, production invitation delivery, simultaneous invitation confirmation, CAPTCHA, regular-user access, feeds/follow/block/membership, protected-media delivery and independent PHP 8.4/MySQL verification gaps remain. This phase adds no regular-user appeal submission, restricted-user authentication, frontend or AI review. Prompt 20 has not been started.
