# Books and marketplace management

Prompt 21 uses `feature/21-marketplace`, based on verified Prompt 20 commit `ee7edb7ccc9cba8702cac16152fd717345ed72de` and the subsequent AGENTS.md checkpoint. It adds 22 administrative endpoints. Follow [AGENTS.md](../../../AGENTS.md), [creator eligibility](09-creators-management.md), and [commerce database rules](../database/04-ai-commerce.md).

## Contracts and permissions

Base URL: `/api/v1/admin`. Every route requires the existing fully authenticated administrative session, mandatory TOTP, permission checks, session blocking, CSRF for writes, and no-store responses. The existing 70-permission catalog is unchanged. All seven book/marketplace permissions remain **Super Admin-only**; ordinary Admins gain no authority. There is no Super Admin exemption from private review-context checks.

| Method | Path | Permission / behavior |
|---|---|---|
| GET | `/books` | `books.view`; safe metadata |
| GET | `/books/statistics` | `books.view`; generation/export/moderation counts |
| GET | `/books/{id}` | `books.view`; metadata, counts, restriction references |
| GET | `/books/{id}/chapters` | `books.view`; safe order/ID metadata by default |
| GET | `/books/{id}/history` | `books.view`; safe workflow events |
| POST | `/books/{id}/restrict` | `books.view` + `books.moderate` |
| POST | `/books/{id}/restore` | Same + permanent-reversal authority and fresh proof |
| GET | `/marketplace/products` | `marketplace.products.view` |
| GET | `/marketplace/products/statistics` | Same; independent publication/review/eligibility counts |
| GET | `/marketplace/products/{id}` | Same; safe metadata and restriction references |
| GET | `/marketplace/products/{id}/versions` | Same; bounded edition metadata |
| GET | `/marketplace/products/{id}/history` | Same; includes version events |
| POST | `/marketplace/products/{id}/suspend` | View + `marketplace.products.manage` |
| POST | `/marketplace/products/{id}/restore` | Same + permanent-reversal authority and fresh proof |
| GET | `/marketplace/versions/{id}` | `marketplace.products.view`; context-gated snapshots |
| POST | `/marketplace/versions/{id}/review` | View + `marketplace.products.review`; claim pending review |
| POST | `/marketplace/versions/{id}/approve` | Same + exact current assignment |
| POST | `/marketplace/versions/{id}/reject` | Same + exact current assignment |
| GET | `/marketplace/purchases` | `marketplace.purchases.view` |
| GET | `/marketplace/purchases/statistics` | Same; decimal values by currency/demo class |
| GET | `/marketplace/purchases/{id}` | Same; audited purchase snapshot |
| POST | `/marketplace/purchases/{id}/revoke` | View + `marketplace.purchases.revoke` + fresh proof |

Responses retain `{success:true,data:...}`. Lists use `data.items` and `data.pagination` (`total`, `current_page`, `per_page`, `last_page`). Default page size is 20; maximum 100. Missing/inaccessible references are 404; authority/proof denial 403; lifecycle/eligibility/receipt conflict 409; invalid input 422; missing CSRF 419; unauthenticated or pending-TOTP session 401. Existing throttle responses are 429. Read/mutation limits are 60/10 requests per minute per existing actor/IP key.

List/statistic filters: `search` is an exact positive numeric resource ID, never private text; `status`, `from`, `to` (UTC `Y-m-d`, inclusive date endpoints), `page`, `per_page`, `sort_by=id|created_at` (`purchased_at` for purchases), `sort_direction=asc|desc`. Books/products also accept `creator_id`; products accept `type=book|guide|template`; purchases accept `product_id`, `version_id`, `currency` (three uppercase letters), and `is_demo=0|1`. Product version lists accept the common version-state/date filters. Unknown query/body fields are rejected. Authorization precedes filters and aggregates.

All mutations accept only a meaningful `reason` (10–1,000 characters); restore additionally requires the exact `moderation_action_id`. Optional `Idempotency-Key` is 8–128 alphanumeric/`.`/`_`/`-` characters. Use a different key for each distinct operation. Receipts bind actor, resource kind/ID, operation and canonical input; conflicting reuse is 409. Current authority, assignment, state, restriction and approval eligibility are rechecked before replay. Receipt replay does not produce duplicate effective audits/notifications. Restore and revoke retries still consume a **new single-use recent reauthentication proof**. Failed transactions roll back consumption.

## Books and private inspection

Book generation (`draft|generating|ready|failed`), export (`not_requested|pending|processing|completed|failed`) and moderation remain independent. Restriction creates a reversible `restrict_distribution` action; it never edits book/chapter/source/revision/export data, affects the source tracker, or revokes purchases. `ModerationAction` explicitly supports the `book` morph alias. `Report` deliberately retains its prior allowlist: no new book-report evidence authorization is implied. Existing report action reversal cannot bypass this module.

Unqualified chapter reads return only IDs and sort order, even for Super Admin. To inspect authored titles/bodies, add `?version_id={id}` for the exact book's submitted, currently pending product version assigned to the current reviewer; both `books.moderate` and `marketplace.products.review` and current creator eligibility are required. Wrong-book context is 404; missing review ownership is 403. Version title/description snapshots are similarly withheld until current eligible review ownership is established. A mandatory inspection audit commits before disclosure; failure yields no content. These contexts never authorize the original tracker/entries or `source_manifest`.

Details expose up to 20 active restriction references; paginated history exposes safe event/actor/target/action references. No private reasons, authored bodies, buyer identities, storage paths, filenames, media URLs or download capabilities leak through broad reads. Render any inspected author text as untrusted content in future clients.

## Editions, approval and commercial eligibility

`review` claims an actually submitted `pending_review` version without inventing a new status or overwriting historical `reviewed_by`. Another eligible reviewer cannot be displaced. Decisions require current assignment; duplicate terminal decisions without a valid matching receipt are 409. Rejection affects only that submitted edition. Approval writes reviewer/time and integrity evidence, never content, cover, file reference, price, currency or edition number. It does **not** publish the parent product. A new title, file, description or price requires a separate edition. New approvals and rejections preserve previous approved editions and exact purchase references.

Approval rechecks `CreatorEligibility` under owner/profile locks: active approved profile, verified adult account and effective account restrictions. Supported types remain book, guide and template. Product must be draft, published or unpublished and unrestricted. Required nonblank snapshots, positive version number, nonnegative three-decimal price and uppercase currency are validated. Guide/template cannot impersonate a linked book.

The exact artifact must be owned by that creator's regular User, ready, on the private `local` disk, positive-sized, PDF MIME, and have a valid SHA-256. Validation rejects unsafe relative paths, absent bytes, size mismatch, missing `%PDF-` header and checksum mismatch; a repeated approval/restore also checks the recorded approval checksum. Optional cover metadata must be ready, creator-owned and an allowed image type. Book approval additionally requires the same creator/book relationship, ready generation, current completed revision-specific PDF export matching the edition, no effective book restriction, and matching source-tracker ownership if retained. Source ownership checks read IDs only.

**Evidence boundary:** these checks establish ownership, byte presence, header, size and checksum; they do not establish semantic PDF validity, safe embedded content, malware freedom or human review of every file byte. There is no administrative download endpoint. A secure future binary review/delivery pipeline and immutable physical storage remain required.

`MarketplaceEligibility::candidates()` / `permits()` resolve persisted availability candidates using published state, effective creator eligibility, separate book/product restrictions and an approved stamped edition with valid owner/file metadata. `approvedVersion()` selects the highest eligible approved edition. Lists/statistics label these **availability candidates**, because aggregation does not scan private disk bytes. Future storefront/checkout writes must take the same owner/domain locks, recheck this resolver, validate the exact artifact with `validateArtifact()`, and authorize the buyer. A candidate is not a completed sale or a download authorization.

Suspension remembers the parent product's draft/published/unpublished intent separately and creates a reversible restriction. Restore targets only the specified effective action, requires Super Admin reversal authority, recorded issuer authority and fresh proof, then rechecks creator and linked-book eligibility. Other active restrictions keep the product suspended. Only a previously published product can return to published, and only with an eligible approved edition and validated artifact. Draft/unpublished intent is preserved without creating new commercial availability. Legacy suspended products without trustworthy original intent fail closed for reconciliation.

## Purchases and values

Purchase list/details use immutable `product_version_id`, `price_at_purchase`, currency and purchase timestamp. They never substitute current edition/price. `PurchaseEntitlement::permits()` checks the exact active buyer's completed, non-revoked demo purchase; creator suspension/revocation alone does not revoke historical access. Actual delivery still needs artifact, ownership and content-safety authorization on every request. An anonymized buyer receives no entitlement.

Revoke is demo-only, requires a reason and fresh proof on every attempt, changes only status/revocation timestamp and preserves buyer/version/price/currency/purchase time. No-op/replay creates no duplicate revocation event or buyer notification. Non-demo financial operations fail closed; MariaDB also retains its existing demo-only CHECK constraint. This is entitlement revocation, not a financial refund.

`PurchaseValues` groups by currency **and** demo classification. MariaDB uses native `SUM(DECIMAL)`; isolated SQLite parses valid decimal text into integer thousandths before summation. Brick Math formats the result as a three-decimal string without PHP float arithmetic. `recorded_purchase_value` with `is_demo=true` means simulated demo purchase value; `is_revenue=false` explicitly excludes earnings. Never combine currencies. Retained and completed values are separate. Purchase statistics distinguish retained count, filtered period count, completed/non-revoked count, status and demo counts; buyer identities are absent. Existing dashboard definitions/cache behavior are unchanged.

## Locks, audit and deployment

Writes lock current Admin → involved regular Users in ascending ID order → creator profile → linked book → product → version → purchase → action/proof/receipt as applicable. Relationships and eligibility are rechecked under locks. This shares the owner lock with existing account/creator moderation. All security-sensitive changes and mandatory audits are transactional with existing bounded retries. There is no global cache flush. Events use `book.restricted|restriction_restored|private_content_inspected` and `marketplace.version_reviewed|approved|rejected|inspected`, `marketplace.product_suspended|restored`, `marketplace.purchase_inspected|revoked`. Audits contain safe references/transitions/reasons, never private source/text/file contents. Queued database notifications dispatch after commit, containing event/target references only; configure the existing queue worker when asynchronous.

Apply additive migration **`2026_12_06_210000_add_marketplace_review_integrity`** to the intended application database before deploying these routes. It adds nullable current version assignment FK/time, assignment/status index, approval checksum/book-revision stamps and product pre-suspension publication intent. Historical reviewer fields, snapshots, purchases and constraints remain intact. Upgrade, rollback/reapply, historical preservation, assignment FK/null-on-delete and unique product/version numbering are tested on both engines. No earlier migration was changed. Existing approved editions receive no fabricated approval evidence and are not new-sale candidates until a separately reviewed valid edition exists or an independently authorized reconciliation is designed. Never backfill guessed checksums, revisions or publication intent.

## Verification

Final complete regression results:

| Database | Total | Passed | Failed/errors | Skipped | Assertions |
|---|---:|---:|---:|---:|---:|
| SQLite | 239 | 222 | 0 | 17 | 3,279 |
| MariaDB 10.4.32 | 239 | 239 | 0 | 0 | 3,709 |

Initial full runs identified implicit owner/reviewer fixtures leaked by new tests outside rollback, followed by an existing Prompt 20 creator-concurrency test retaining its account-suspension security event. Fixtures now use explicit ownership, remove only owned records before FK anonymization and assert cleanup counts. Focused corrections passed before the clean full runs above; the final creator cleanup also passed its seven-case MariaDB check before full regression. A diagnostic MariaDB check overlapped SQLite's shared fake-storage directory and lost fixture files; final verification ran engines sequentially. No application security or demo-data assertion was relaxed to resolve test isolation.

SQLite's 17 skips retain existing engine boundaries: 11 independent InnoDB concurrency cases (administrator invitations; two authentication/session cases; appeals; creators; marketplace; reports; social; taxonomy; tracking; users), five `DemoDataTest` cases requiring the dedicated named MariaDB schema and `SELECT DATABASE()`, and one `DomainModelTest` relationship/time-boundary case requiring a dedicated migrated MariaDB database. No test was skipped to hide a failure. New marketplace skip reason: `Requires independent MariaDB InnoDB connections for version decisions, creator suspension, product restrictions and purchase revocation races.`

Targeted verification before regression covered marketplace HTTP/privacy/audit/proof/immutability/decimal cases and migration preservation, plus affected creator, report, user moderation, authorization, recent reauthentication and dashboard suites. MariaDB independent connections exercised actual services for approval/rejection, approval/creator suspension in both orders, product restore/new restriction, competing purchase revocations and approval/product suspension; committed-state conflicts, single effective revocation, preserved purchase fields and consumed independent proofs were asserted. Marketplace operations use separate sessions of the same authorized Super Admin under the fixed role matrix. HTTP tests verify real database notices; concurrency fixtures fake delivery while verifying database state and audit counts.

Actual runtime: PHP 8.5.11, SQLite and isolated MariaDB 10.4.32 on port 33328, schema `taqaddomi_testing`, datadir `backend/storage/p21-mariadb`, tracked PID 12460. SQLite used a temporary scan directory enabling `pdo_sqlite`; normal PHP configuration was unchanged. Physical port/datadir/version were verified before destructive setup. `.env`, XAMPP data/service and real administrator credentials were not changed. Independent PHP 8.4 and MySQL execution remain unverified. Cleanup/route/Pint/Postman/Git results are recorded in the final progress checkpoint.

Pint, route/middleware verification and whitespace checks passed. Cleanup reverified the exact isolated port/datadir/PID, stopped only PID 12460 on port 33328 and confirmed exit, removed 29 owned temporary resources (including the completed generator, test ini, logs and datadir), and confirmed XAMPP port 3306 still responded. The ordinary ignored SQLite database was retained.

The [Postman collection](../postman/taqaddomi-admin-auth.postman_collection.json) includes all 22 routes and 22 essential negative examples with disposable-fixture prerequisites. Its JSON, endpoint uniqueness, route matching and raw bodies are validated; it is not a claim of running Newman against a deployed environment. This module adds no storefront, creator editing/submission/generation, AI, checkout, charges/refunds, payouts, protected delivery, hard deletion or frontend. Prior unresolved integrations remain. Prompt 22 is ready to begin separately and has not been started.
