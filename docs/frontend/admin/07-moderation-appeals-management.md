# Reports, moderation actions and account appeals

F07 continues verified clean F06 `c9aff1f09e9bedff895148a74929e9a25c62b73f` on `feature/F07-admin-moderation-appeals`. It uses existing Laravel contracts, cookie/CSRF authentication, confirmation and single-use reauthentication. No backend contract, permission, dependency or migration changes are required. See the [shared table convention](04.2-modern-filters.md), [report backend guide](../../backend/admin/07-reports-moderation-management.md) and [appeals backend guide](../../backend/admin/08-account-appeals-management.md).

## Screens and 31 API connections

Screens: `/admin/reports`, `/admin/reports/{id}`, `/admin/moderation-actions`, `/admin/moderation-actions/{id}`, `/admin/account-appeals`, `/admin/account-appeals/{id}`. Existing `/admin/appeals` navigation and detail URLs remain supported aliases. Appeals require both `appeals.view` and `moderation.actions.view`.

All paths below are relative to `/api/v1/admin`:

| Domain | Method | Paths |
|---|---|---|
| Reports (7 reads) | GET | `/reports`, `/reports/statistics`, `/reports/queue`, `/reports/{id}`, `/reports/{id}/evidence`, `/reports/{id}/history`, `/reports/{id}/actions` |
| Reports (9 writes) | POST | `/reports/{id}/claim`, `/assign`, `/release`, `/priority`, `/escalate`, `/actions`, `/resolve`, `/dismiss`, `/reopen` (each suffix belongs to `/reports/{id}`) |
| Global actions (3 reads) | GET | `/moderation/actions`, `/moderation/actions/statistics`, `/moderation/actions/{id}` |
| Global actions (1 write) | POST | `/moderation/actions/{id}/reverse` |
| Appeals (5 reads) | GET | `/appeals`, `/appeals/statistics`, `/appeals/queue`, `/appeals/{id}`, `/appeals/{id}/history` |
| Appeals (6 writes) | POST | `/appeals/{id}/claim`, `/assign`, `/release`, `/escalate`, `/approve`, `/reject` (each suffix belongs to `/appeals/{id}`) |

Lists use compact faceted status, contextual secondary filters, editable chips and footer-only page sizes 10/20/50/100. Numeric report/appeal ID search is debounced 350ms and obsolete reads are cancelled. Global actions have no unsupported search input. Supported creation dates retain UTC `YYYY-MM-DD` semantics. Report reason codes are exact bounded text, not content search. Inactive-reviewer filters and escalated views are Super Admin-only. Queue/all/unassigned/assigned-to-me views use actual queue and scope contracts.

Reports retain fixed priority/oldest ordering; actions retain newest-ID ordering. Only appeals offer the supported ID/creation and direction Sort menu. Filter, queue, sort and page-size changes reset pagination. Statistics include compact counts and expandable distributions/recorded-event metrics. Date cohorts and occurrence-date decision/closure/reversal metrics remain distinct; undefined averages remain unavailable.

## Review workspace and privacy

Reports organize overview, exact target, explicit evidence inspection, linked actions, assignment/priority and durable history into keyboard-accessible tabs. Only the selected related panel is loaded. Lists/details/history stay in cancellable component state rather than shared Query caches or browser storage. No raw response is printed or rendered wholesale.

Report evidence is requested only after **Inspect exact evidence**. The response must match report ID, target type and target ID and declare `exact_target_content`. Only approved tracker title/description, entry title/content or post/comment content fields render as plain text. Message/commercial targets remain references/metadata only. Raw stored evidence, descriptions, reporter identities, audit snapshots, private source/sibling content, storage paths and media URLs are excluded. No download, embedded HTML or external evidence request exists.

Evidence unmounts on tab changes, refresh, successful mutations, stale/forbidden mutations, workspace navigation, permission/session changes, window blur or page visibility changes. Late responses cannot repopulate an unmounted panel. Detail revalidation occurs on focus and every 30 seconds while visible; it discards the inspected subtree and requires explicit report evidence inspection again. There is no real-time push API: changes made by another reviewer are observed on that next revalidation. No evidence endpoint is polled or prefetched.

The appeal detail contract itself may return the statement to the current eligible reviewer and performs mandatory audit. Opening its explicit detail route invokes that contract; a separate Show authorized statement control reveals plain text. Lists never request appeal detail in advance. Reassignment/closure/refetch discards old statement state; histories expose only approved event/reference fields. Appeals never fetch related report evidence or unrelated user history. DTOs omit reviewer names and confidential appellant identifiers, so the UI uses the returned numeric references instead.

## Workflow and mutation integrity

Report operations follow server `available_actions`, registered permissions, current ownership and Super Admin gates. Escalation stays a separate flag, clears assignment and is never represented as a status. Assignment uses an explicit administrator ID; the backend checks active/TOTP/role/recovery/target eligibility. No unapproved administrator directory is fetched. Priority has a styled Select and a reasoned confirmation. Reopen uses fresh proof and does not claim to reverse a restriction.

Report domain actions are limited to warning, bounded suspension (1/3/7/14/30 days), permanent ban and restriction of the exact reported content. The frontend never sends a target override. Permanent bans use fresh proof. Resolution sends `resolution_notes`; dismissal sends `reason`. Applying punishment does not close a case; dismissal conflicts with an effective linked restriction remain visible errors.

Action details distinguish stored status, current active/scheduled/expired/revoked state, effective restriction, issuer role and timestamps. Reversal targets the exact action URL. Registered issuer/resource/reversal grants are checked; higher-authority content requires both reversal grants, Super Admin and fresh proof. Permanent account reversal uses permanent account restoration authority and fresh proof. Unknown issuer roles and warnings are not actionable. The detail is re-read after proof and before POST; a changed action/target/effectiveness fails closed. Optional alternate open report context is verified against the exact target, current assignment and evidence authority before submission. The server rechecks every policy and remains final authority.

Appeal decisions require server `available_decisions`, current ownership and temporary/permanent permissions. Permanent decisions require Super Admin; permanent approval additionally consumes fresh single-use proof. Rejection requires no proof because it changes no restriction. Approval concerns only the referenced effective restriction; it does not remove unrelated restrictions, reopen reports, restore sessions or override voluntary account states. Inactive-action conflicts leave the appeal undecided. Withdrawn cases have no administrative reopening/withdrawal operation.

Each dialog uses a stable UUID `Idempotency-Key`, CSRF, a synchronous submission guard and meaningful 10–1000 character reasons/resolutions. Intentional retries retain the receipt key; every protected retry obtains new proof. There is no automatic write retry or optimistic success. The shared confirmation now includes resolution text as well as ordinary reasons, and bounded mutation choices use the existing styled Select. Success refetches the workspace, and invalidates relevant account/content/dashboard reads. Errors use sanitized existing messages, never raw server/private validation text.

## Verification and deployment

**37 distinct F07 Edge browser cases passed across focused runs**, plus **one existing account suspension/proof case** directly affected by the shared styled Select. Coverage includes all 31 connections, queues, supported filters/sorting/pagination, report lifecycle/domain actions, exact evidence identity/metadata-only targets, reassignment/closure/late-response disposal, appeal statement removal and decisions, permanent proof retries, alternate-context reversal, issuer/permission/terminal/legacy gates, safe statistics, conflicts/session expiry and duplicate submission. Initial helper assumptions and an entry permission pluralization defect were corrected and rechecked. Sandboxed Windows process teardown stalled after completed cases; normal process permissions allowed the focused runner to shut down its own servers cleanly.

**Actual isolated SQLite: 30 passed, 570 assertions, zero failed/skipped** (`ReportManagementTest.php`, `AccountAppealManagementTest.php`). `phpunit.xml` forces a testing application and the existing testing-only connection guard selects `storage/testing.sqlite`; the dedicated MariaDB-port variable was cleared for this child process. Production build (`tsc -b` and Vite), relevant lint, documentation/Postman JSON and whitespace checks passed. The existing main-chunk advisory remains. Full regression and MariaDB concurrency checks were deferred because backend/SQL services are unchanged.

Representative desktop/light/LTR and mobile/dark/Arabic/RTL list/detail captures for all three modules are under ignored `frontend/test-results/f07-delivery/admin-review-*-renders-*` (`list.png`, `detail.png`). Rendered captures were inspected; generated output is excluded from Git.

Browser fixtures are synthetic DTOs derived from current controllers/services, not live development responses. Authenticated live mutations remain unverified. No development data, administrator credentials or schema is modified; F05's no-pending-migrations checkpoint supersedes older deployment-blocker notes. Protected media delivery, report submission, appeal submission and future administrative modules remain outside F07. F08 has not started.
