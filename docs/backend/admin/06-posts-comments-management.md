# Administrative posts and comments management

Prompt 17 extends the Prompt 16 content access resolver, transaction service, notifications and `content_moderation_requests`. No migration or permission-catalog change is required. Posts remain standalone when `entry_id` is null and entry-linked otherwise. Comments retain their post and optional root-parent relationships. All moderation preserves user text, author references, publication/deletion state, media, reactions, saves and original progress records.

## Access and permissions

All routes require a valid administrative session with mandatory 2FA. Post reads/mutations use `posts.view_moderation`/`posts.moderate`; comments use `comments.view_moderation`/`comments.moderate`. Nested post-comment listing also requires comment-view permission. History requires `moderation.actions.view`. Resource policies apply independently of route permissions. Both roles remain bound to privacy rules.

The shared `ModerationContentAccess` supports `metadata_only`, `public_content` and `report_scoped_content`. Public post content requires a reliably adult, public, eligible author, `status=published`, a nonfuture publication timestamp, no unpublication timestamp and no effective account/direct/source restriction. Entry-linked posts additionally require matching source ownership and shared source entry/tracker visibility. The resolver checks source eligibility at request time. The previous linked-source helper now also checks publication status; its synthetic test fixture explicitly establishes published status.

Comments additionally require a reliably adult public eligible author, a valid same-post root relationship, no user deletion and no direct or parent restriction. A private/minor author on a public adult post is not made public by that parent. Malformed cross-post, self-parent or reply-to-reply links fail closed with 404. They are not repaired destructively.

General lists query only conservative public candidates before filtering, totals and pagination; response fields are metadata only. Inherited restricted post/root branches are excluded from ordinary comment candidate totals. Directly restricted posts/comments may still appear as safe moderation metadata when their parent scope is eligible. Private text, author history, filenames, saved collections and reacting identities are not searchable. Search accepts numeric IDs only. Known private resources return minimal detail metadata without content. Sensitive subresources require permitted content access and return 404 when inaccessible. Unknown IDs return 404. A Super Admin role is never a privacy bypass.

Exact-target report access requires resource moderation permission, `reports.view`, `reports.review`, a pending/under-review unresolved report, and an unassigned case or current reviewer match. Closed, unrelated or differently assigned reports return 404. Mandatory audit succeeds before disclosure; audit failure prevents protected response delivery. A post report permits that caption and post-owned media, never private source entry text/media. A comment report permits that comment only, never a sibling or private thread. Parent-report access does not grant child listing. No report resurrects deleted comment text.

## Sixteen APIs

Paths are relative to `/api/v1/admin`.

| Method/path | Behavior |
| --- | --- |
| GET `/posts` | Public-candidate metadata page |
| GET `/posts/statistics` | Retained/publication/type/action aggregates |
| GET `/posts/{post}` | Authorized caption or metadata only; never embedded source text |
| GET `/posts/{post}/comments` | Bounded eligible comments; both view permissions required |
| GET `/posts/{post}/reactions` | Aggregate type counts, no reactor identities |
| GET `/posts/{post}/media` | Post-owned attachment metadata only |
| GET `/posts/{post}/moderation-history` | Direct action history, no unrelated evidence |
| POST `/posts/{post}/restrict` | Reversible distribution restriction |
| POST `/posts/{post}/restore` | Revoke one eligible exact-target action |
| GET `/comments` | Eligible comment metadata page |
| GET `/comments/statistics` | Retained, deleted, root/reply and action aggregates |
| GET `/comments/{comment}` | Authorized body or safe metadata/tombstone |
| GET `/comments/{comment}/replies` | One-level eligible replies; private thread access is denied |
| GET `/comments/{comment}/moderation-history` | Direct action history only |
| POST `/comments/{comment}/restrict` | Reversible direct comment action |
| POST `/comments/{comment}/restore` | Revoke one eligible exact-target action |

Success responses use `{"success":true,"data":{...}}`. Lists include `items` and `pagination` with current page, per-page, total and last page. Standard errors use existing 401/403/404/409/419/422/429 JSON conventions without traces. Every administrative response uses `Cache-Control: no-store, private`.

List filters: numeric `search`, `moderation_status` (`restricted`/`unrestricted`), `created_from`, `created_to`, `page`, `per_page`, `sort_by`, `sort_direction`. Posts also accept `post_type` (`standalone`/`entry_linked`), `status`, `published_from`, `published_to`. Comment lists accept `post_id` and `comment_type` (`top_level`/`reply`). Date filters operate on the eligible candidate set. Post statuses outside ordinary publication eligibility produce no list results; retained status statistics still include them. Owner-history and text filters are rejected. Report identifiers belong on individual inspection requests, not ordinary or nested lists.

Page size defaults to 20 and is capped at 100. Allowed sort keys are ID and creation timestamp, plus post publication timestamp/status. Default order is creation descending then ID descending. Mutation bodies allow only a reason of 10–1,000 characters, optional `report_id`, and required `moderation_action_id` for restore. Client-supplied publication, deletion, author, issuer-role, target and progress fields are rejected.

Example restriction: `{"reason":"Verified community guideline violation.","report_id":45}`. Private resources require exact-target report context. Public resources may omit the report. Restore adds the corresponding action ID. Responses include action reference, direct/effective restriction state and current distribution eligibility; eligibility is not a command to publish content.

## Publication, deletion and inheritance

`unpublished`, `published` and legacy `removed` remain owner/existing publication states. Restriction does not overwrite them. Restoration never publishes an unpublished/removed post or clears a source restriction. No unverified migration of legacy removed posts is performed.

A restricted post hides its ordinary comment thread. A restricted root comment hides its ordinary reply branch, without copying actions to replies. Restoring a child leaves parent/source/account restrictions effective. Restoring a root leaves independent reply actions intact. A user-deleted root instead remains a tombstone; eligible surviving replies may appear through the post's bounded comment list or their own detail routes. Deleted parent text is never returned, and the deleted root's reply endpoint remains inaccessible. Deleted comment mutations return 409, so reversing moderation cannot undo user deletion or account anonymization.

Reactions are post-only aggregates for `cheer`, `applaud`, `love`, `idea`, `sad`, including supported zero groups. Unknown legacy reaction values are included in the total but not relabeled as supported types. Reactions and saved relationships are never changed by moderation. Statistics represent surviving rows, not an immutable historical event stream.

Media serialization exposes attachment ID/order, asset versus external-link source kind, and asset ID/MIME/size/processing status. It excludes disk/path, original filename, external URLs and signed download URLs. Source-entry attachments are never silently appended. No external fetch, preview, scan or download endpoint exists.

## Transactions, audits, notifications and retries

The existing service uses explicit resource mappings for tracker, entry, post and comment. Social locking order is actor, all involved owner IDs ascending, source tracker, source entry, post, root parent, target comment, report, moderation action and proof/receipt work. Read inspections use the same owner/source/parent order and recheck current administrative identity. Relationship IDs are rechecked after locking. Tracking and account service conventions remain compatible.

Mutations and mandatory audits commit together. Audit fields include actor, target/action/report references, safe reason, previous/resulting restriction state, correlation UUID and timestamp. Sensitive inspection audits contain references without private text or source evidence. Taxonomy, progress timestamps, habit rules, streak eligibility, reactions, saves, content and media are not rewritten. Required audit failure rolls back mutations or prevents disclosure.

Database notifications reuse the existing after-commit channel. Content notifications add safe target type/ID and the user-facing reason to the existing event/action reference. No reporter identity, internal notes or private third-party text is included. Notification retries are bounded by receipt and active-action behavior; no external mail/SMS provider is introduced. Restricted-user notice and appeal APIs remain future work.

Use `Idempotency-Key` with 8–128 alphanumeric, dot, underscore or hyphen characters. Existing receipts bind authenticated actor, target type/ID and canonical operation/request fingerprint. Identical authorized retries reuse safe results; conflicting content under a key returns 409. A post receipt cannot authorize a comment operation. Authorization and report status are rechecked before replay. Repeated restriction creates no duplicate active action or notification. Already-revoked restoration returns 409 unless an authorized stored retry applies. Super Admin-issued reversal requires higher reversal authority and fresh single-use reauthentication even before sensitive receipt replay. Unknown issuer authority is denied.

Reads share the existing administrative 60/minute content limit; mutations additionally share the 10/minute content mutation limit. No private inspection response is cached. Existing dashboard permission scopes and TTLs remain; authentication counters and session locks are not flushed. Retained progress and WAPM remain unchanged.

## Statistics and verification

Statistics accept `created_from`/`created_to`, defaulting to the most recent 30 calendar days. They distinguish retained records, publication status, direct restrictions, and distinct records affected by moderation actions. Effective-action totals count a resource once even with several contributing actions. These totals are not a complete full-feed visibility count: publication, private visibility, malformed/tombstone state and stored account conditions remain independent eligibility dimensions. No historical publication trend is reconstructed from mutable current state.

Queries use SQL pagination, bound filters and independent scalar action aggregates. They do not hydrate private text for ordinary listings or multiply counts through reaction/comment joins. Query-count tests compare small and larger fixtures. Existing indexes are reviewed with MariaDB EXPLAIN; no migration is introduced.

Prompt 16 baselines reproduced before changes: MariaDB 164 passed/2,251 assertions; SQLite 152 passed/twelve skips/1,918 assertions. Targeted social tests exercise all sixteen HTTP endpoints, report boundaries, minors/private authors, source inheritance, tombstones, malformed replies, privacy before pagination, media, preserved engagement/progress, audit rollback, CSRF, receipts, notification deduplication, reversal authority and bounded queries. Independent MariaDB connections execute actual service operations under source, post, comment and reply contention. Final full regression: MariaDB 176 passed, zero failures/errors/skips, 2,450 assertions; SQLite 163 passed, zero failures/errors, thirteen engine-specific skips, 2,103 assertions. Skip reasons are recorded in the root implementation progress log. Actual privacy-filtered post/comment EXPLAIN plans contain 16/33 rows and use existing primary/publication/moderation indexes; these measurements are not a production scale benchmark.

## Future integration and limitations

The implemented administrative access paths and reusable resolver are tested here. Following/discovery/profile/saved/sharing feeds, ordinary user CRUD, block/follow/membership visibility and protected media delivery must explicitly adopt current eligibility checks later. No end-to-end feed enforcement, ordinary membership bypass or private-source evidence recovery is claimed. Prompt 18 report assignment/resolution workflows are not implemented here.

Previous limitations remain: CAPTCHA, independent recovery identity verification, production invitation delivery, React enrollment, simultaneous invitation confirmation coverage, regular-user `user.access` adoption, restricted notices/appeals, taxonomy stale-edit detection and independent PHP 8.4/MySQL execution where unavailable. MariaDB testing is not a separate MySQL runtime test.
