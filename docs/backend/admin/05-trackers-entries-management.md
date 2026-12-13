# Tracker and entry administrative management

Prompt 16 provides sixteen administrative APIs. Trackers retain Journey/Habit type, archive-aware owner lifecycle, taxonomy, timezone and start date. Entries retain original activity date, creation time, content and streak eligibility. Administrative restrictions are separate `moderation_actions` with `action_type=restrict_distribution`; they never rewrite those progress fields or create cascading child actions.

## Authorization and privacy

Every route requires full administrative authentication and its existing `trackers.view_moderation`, `entries.view_moderation`, `trackers.moderate` or `entries.moderate` permission. The centralized 70-permission catalog is unchanged. Both models use `TrackingModerationPolicy`, which distinguishes metadata view from resource/context-dependent moderation. Neither role has an unconditional private-content bypass.

`ModerationContentAccess` classifies content as `metadata_only`, `public_content` or `report_scoped_content`. Public content requires an adult according to the existing `User::isAdult`, a public active owner, a shared tracker, a shared entry where applicable, and no effective account, tracker or entry restriction. Missing reliable adult classification fails closed. Dates of birth and owner profiles are never returned. Members-only content remains private to this administrative workflow.

Lists return metadata only and query a conservative public candidate set before filtering and pagination. They do not load titles, descriptions or journal text. Private resources are excluded from ordinary lists. Known private IDs return minimal metadata from detail endpoints; sensitive subresources return 404 without approved content access. Private text, schedules, media filenames and timelines are not searchable. Numeric IDs are the only supported search values; text search returns 422. This intentionally avoids claiming an implemented private-content search feature.

A report must target the exact tracker or entry, have pending/under-review status, remain unresolved, and be unassigned or reviewed by the current administrator. The actor needs resource moderation plus `reports.view` and `reports.review`. Invalid, unrelated, closed or differently assigned cases return 404. A report on a user, linked post, parent or sibling does not grant entry access. Sensitive reads lock owner, parent, child and report as applicable and write a mandatory audit before returning content. Audit failure prevents disclosure. A tracker report does not authorize private children in the tracker-entry listing.

## Routes

Paths are relative to `/api/v1/admin`.

| Method/path | Result |
| --- | --- |
| GET `/trackers` | Public-candidate metadata page |
| GET `/trackers/statistics` | Retained counts, lifecycle/type groups, new-period count, open-report and direct-restriction counts |
| GET `/trackers/{tracker}` | Privacy-aware tracker metadata/content |
| GET `/trackers/{tracker}/entries` | Public child metadata only; requires both view permissions |
| GET `/trackers/{tracker}/lifecycle-history` | Actual owner lifecycle events; requires content access |
| GET `/trackers/{tracker}/habit-rules` | Paginated history and current-effective flag; Journey returns 409 |
| GET `/trackers/{tracker}/moderation-history` | Direct actions with history permission; no reporter/evidence |
| POST `/trackers/{tracker}/restrict` | Reversible distribution restriction |
| POST `/trackers/{tracker}/restore` | Reverse one eligible restriction |
| GET `/entries` | Public-candidate entry metadata page |
| GET `/entries/statistics` | Retained/type/media counts, new-period count, open-report and direct-restriction counts |
| GET `/entries/{entry}` | Privacy-aware entry metadata/content |
| GET `/entries/{entry}/media` | Allowlisted asset metadata; requires content access |
| GET `/entries/{entry}/moderation-history` | Direct actions with history permission |
| POST `/entries/{entry}/restrict` | Direct reversible entry restriction |
| POST `/entries/{entry}/restore` | Reverse one eligible entry action |

All mutations use administrative CSRF protection. Routes use numeric resource IDs and session locks. Reads are limited to 60/minute per administrator; mutations additionally to 10/minute. Administrative responses use `Cache-Control: no-store, private`.

List filters: numeric `search`, `type`, archive-aware `status`/`is_archived`, `category_id`, `tag_id`, entry `tracker_id`, `sort_by`, `sort_direction`, `page`, `per_page`. Sorting allows ID/creation/update time. Default is creation descending, then ID descending; page size defaults to 20 and is capped at 100. Owner filters, activity-date filters and visibility-based private browsing are deliberately unavailable and rejected by ordinary list validation. Category/tag filters operate only on the public candidate set. Inactive taxonomy relationships remain valid. Statistics accept `created_from` and `created_to` dates; the default period is the most recent 30 calendar days. Counts describe retained records, not a complete public distribution count. Direct restriction counts are explicitly separate from inherited access decisions.

Success uses `{"success":true,"data":{...}}`; pages include `items` and pagination current page, page size, total and last page. Existing 401/403/404/409/419/422/429 JSON errors apply. Example restriction body: `{"reason":"Verified community guideline violation.","report_id":45}`. Public-content restriction may omit `report_id`; private content requires a valid exact-target report. Restoration adds `moderation_action_id`. Unknown progress mutation fields are rejected.

## Integrity, retries and access inheritance

`ContentModerationService` locks the authenticated administrative actor, owner account, tracker, entry, action and report in a consistent transaction path. A restriction and mandatory audit commit together. The database receipt table binds actor, target type/ID, key hash and canonical request fingerprint. Send an `Idempotency-Key` of 8–128 alphanumeric/dot/underscore/hyphen characters. Reusing a key with different content returns 409. Receipts contain only action ID and resulting restriction boolean. Repeated restriction requests do not create another effective action or notification. Restoration of an already revoked action returns 409 unless an authorized receipt replay applies.

Ordinary Admins cannot reverse Super Admin-issued or unknown-authority restrictions. Super Admin-issued reversals require the registered higher reversal permission and fresh single-use password plus second-factor reauthentication. That proof is consumed before receipt replay. Restoration removes only the specified action; parent/account restrictions and private visibility remain effective.

Audits record actor, target, action/report references, reason and timestamp without progress text or media paths. Sensitive read audits identify the exact report. User notifications reuse the existing database notification channel with after-commit queue behavior and safe action references. No external provider is required; duplicate effective actions do not send duplicate notifications. Restricted-user notice/appeal APIs remain unimplemented.

No entry, tracker, category/tag pivot, habit-rule version, status event, follower or media asset is deleted or modified by moderation. Journey day numbering, backdating, Sunday reporting, habit history, owner completion/archive and streak eligibility retain their existing meaning. No compliance percentage or streak calculation is fabricated. Habit rules use their actual effective date interval in tracker timezone.

Entry access inherits account and tracker restrictions without copying actions to children. `linkedPostEligible` checks source privacy, source restrictions, post ownership, publication time and separate post restrictions. It is reusable preparation for Prompt 17; no end-to-end feed enforcement is claimed. Future feed, regular-user tracker/entry APIs, discovery and protected media delivery must use this resolver plus their own follow/block/membership authorization. Owner access to retained personal progress must be implemented in those future APIs.

Media responses expose attachment ID/order, source kind and asset ID/MIME/size/processing status. They never return original filename, storage disk/path, external URL or download URL. No external fetch or preview generation occurs. Restricting a reference preserves shared assets.

## Database, performance and verification

Apply additive migration `2026_12_05_160000_create_content_moderation_requests.php` on the intended deployment database. It adds only content mutation receipts; the existing moderation table remains the source of truth. Existing dashboard cache TTLs remain in effect; no global cache flush is performed. Retained tracker/entry totals, category usage and WAPM are unchanged by distribution restriction.

Listings use SQL pagination and count projections rather than loading private collections. Ordinary listing filters apply before pagination; effective restriction annotations use a scalar SQL aggregate. No extra index is introduced without query-plan evidence.

The Prompt 15 baseline reproduced: MariaDB 153 passed/2,097 assertions; SQLite 142 passed/eleven skips/1,773 assertions. Targeted tests cover all routes, privacy, report scope, mandatory audit, rollback, retained progress, inheritance, media, idempotency, CSRF and reversal authority. Independent InnoDB connections exercise the actual service under competing restriction, restoration and parent/child operations. Final MariaDB 10.4.32: 164 passed, zero failures/errors/skips, 2,251 assertions. Final SQLite: 152 passed, zero failures/errors, twelve engine-specific skips, 1,918 assertions. The root progress log records skip reasons and the isolated environment.

Prior limitations remain documented: remote administrative recovery dependency, unverified production invitation delivery, missing React enrollment, invitation double-confirmation gap, deferred CAPTCHA, future `user.access` adoption and restricted notices/appeals. PHP 8.4 and MySQL are not independently executed on this host. Full social moderation, Reports Management, protected media delivery and complete public/user visibility workflows remain future modules. Prompt 17 is not started.
