# Creator economy, books and marketplace

F08 continues clean F07 `9eb4b00f7e3811260b918eaa2cc152d6c17114b0` on `feature/F08-admin-creators-marketplace`. Remote ancestry was verified after fetching. Reuses the [F04.2 controls](04.2-modern-filters.md), existing cookie/CSRF client, ephemeral inspection/workspace lifecycle, confirmation and reauthentication dialogs. No dependency, backend contract, permission catalog or migration changes.

## Screens and 37 endpoint connections

| Section | Screen | Existing API connections (relative to `/api/v1/admin`) |
|---|---|---|
| Applications (7) | `/admin/creator-applications[/{id}]` | GET `/creator-applications`, `/statistics`, `/{id}`, `/{id}/history`; POST `/{id}/review`, `/approve`, `/reject` |
| Creators (8) | `/admin/creators[/{id}]` | GET `/creators`, `/statistics`, `/{id}`, `/{id}/activity-summary`, `/{id}/history`; POST `/{id}/suspend`, `/restore`, `/revoke` |
| Books (7) | `/admin/books[/{id}]` | GET `/books`, `/statistics`, `/{id}`, `/{id}/chapters`, `/{id}/history`; POST `/{id}/restrict`, `/restore` |
| Products (7) | `/admin/marketplace/products[/{id}]` | GET `/marketplace/products`, `/statistics`, `/{id}`, `/{id}/versions`, `/{id}/history`; POST `/{id}/suspend`, `/restore` |
| Editions (4) | `/admin/marketplace/versions/{id}` | GET `/marketplace/versions/{id}`; POST `/{id}/review`, `/approve`, `/reject` |
| Purchases (4) | `/admin/marketplace/purchases[/{id}]` | GET `/marketplace/purchases`, `/statistics`, `/{id}`; POST `/{id}/revoke` |

Each suffix in the API column belongs to that section's prefix; mutation suffixes belong to its `/{id}`. Contracts remain those in the [creator guide](../../backend/admin/09-creators-management.md) and [marketplace guide](../../backend/admin/10-books-marketplace-management.md).

`/admin/product-review` is a known-version navigator with a link to Products. There is **no standalone version list/statistics API**. Product detail's Versions tab supplies the authorized paginated edition list. Its initial explicit ID-descending order uses supported parameters; backend edition-number default sorting is not sent as an unsupported sort expression. Existing `/admin/marketplace-products` and `/admin/purchases` root links redirect to canonical routes. Navigation labels describe version review without implying a global queue.

All six sections preserve current Super Admin-only grants. Application lists/details require `creators.view`; review/resolve are separate grants. Read-only Super Admin grants can inspect safe version metadata with product view permission; review evidence and writes remain separately gated. Ordinary Admins with stale grants cannot mount economy readers. Existing backend authorization remains final authority.

## Lists, filters and statistics

Shared compact toolbar, faceted single status, contextual Add Filter, editable chips, Sort and footer-only 10/20/50/100 page sizes are used throughout. Numeric ID search is debounced 350ms; filter/sort/size changes reset pagination and cancel obsolete reads. Dates send actual UTC `from`/`to` keys without changing calendar semantics. Application dates/sorts use creation; creator dates/sorts use approval; purchase dates/sorts use purchase time. Market lists default to supported ID ordering.

Application/creator secondary filters are exact bounded expertise and review assignment/commercial eligibility. Books/products add creator ID; products add book/guide/template type. Purchases add product/version IDs, uppercase currency and single `is_demo=0|1`. Version filters are product-scoped common ID/status/date/sort parameters. Unsupported body-text, account-identity, arbitrary sort and extra lifecycle filters are absent. Statistics follow effective non-pagination/non-sort filters, with explicit numeric/distribution projections. Application decision-time metrics retain their separate decision-occurrence meaning; unavailable averages are not fabricated.

## Review and commercial state

Applications retain `pending`, `approved`, `rejected`, `withdrawn`; derived assigned review is not a new application status. Review records ownership, and decisions require current ownership and actual available decisions. Approval additionally requires the server's verified-adult/account eligibility, complete application and no existing creator profile. Another qualified owner conflicts; inactive/unqualified takeover is explicitly server-validated. Terminal cases expose no unsupported reopen/update operations.

Creator details distinguish profile status, account eligibility and effective commercial eligibility. The DTO does not expose the underlying regular-user account-status string or professional biography, so neither is invented. Safe IDs/public author name/expertise and aggregate books/products/editions/demo activity are shown. Suspend/restore/revoke preserve historical commercial records and do not change account restrictions. Restore is unavailable for revoked or account-ineligible profiles; revocation obtains fresh single-use proof.

Books keep generation, export, current/exported revision, chapter/product counts and direct restriction independent. No editing, generation, source inspection or deletion controls exist. Products keep publication state, edition status and availability-candidate flags separate. Candidate statistics are not byte validation, publication, purchase or download authority.

Submitted editions retain pending-review status during assignment. Decisions require current reviewer authority. Safe MIME/size/processing metadata and actual approval requirements are displayed without pretending that eligibility/artifact checks have already succeeded. Approval/rejection preserves edition contents, prices, file references, prior approved editions and purchase references; approval does not publish the parent product. Approved/withdrawn/terminal editions have no editing/decision controls. The backend rechecks creator/account eligibility, snapshot/price/currency rules, artifact ownership/private bytes/header/size/checksum and matching linked-book/export revision. No full PDF semantic/malware safety claim or download is made.

## Private inspection and chapter context

All economy reads live in cancellable component state, not shared Query caches or browser storage. Rendering uses explicit field allowlists. Application experience and version snapshots returned by the audited detail contract are revealed only by explicit controls for the current eligible pending reviewer. Raw evidence JSON, identity documents, confidential audit reasons/snapshots, buyer identity, paths, URLs, private source trackers/manifests and unrelated content are excluded.

Chapter tabs initially request only IDs/order, even when the URL contains a context. Authored text requires an additional explicit Inspect action and the exact `version_id` sent to `/books/{id}/chapters`, with `books.view`, `books.moderate`, `marketplace.products.review` and Super Admin authority. Laravel verifies the pending submitted version, current assignment, creator eligibility and exact book association before audited disclosure. Duplicate/invalid/unauthorized context fails closed. Context is not forwarded to ordinary book detail/history requests.

Product/version DTOs do not return a linked book ID. The version workspace therefore accepts an explicitly known book ID and opens `/admin/books/{book}?version_id={version}`; it does not infer a relationship or invent a lookup endpoint. Wrong-book/version and lost-owner reads remain denied by Laravel.

Tab/context/resource changes, mutation start, refetch, permission/session changes and window blur/visibility changes remove inspected text. The existing workspace revalidates visible detail on focus/every 30 seconds and unmounts inspected children, aborting stale chapter responses. Chapter endpoints are not polled or prefetched. External reassignment is detected at next revalidation; no realtime push integration is claimed.

## Purchase integrity and sensitive operations

Purchase-time version, decimal price, currency, demo classification and timestamps are preserved. Monetary strings are displayed verbatim at three-decimal precision, with no `Number`/floating-point aggregation. Backend totals remain separated by currency and demo classification and require `is_revenue=false`. Demo values are clearly simulated, not earnings or financial refunds. Edition prices never replace purchase-time values.

Only supported completed demo entitlements offer revocation. It requires a meaningful reason, confirmation and fresh proof per attempt; non-demo financial operations remain unavailable. Revocation preserves immutable purchase references and performs no refund/payment/payout/deletion.

Every mutation uses CSRF, a per-dialog UUID idempotency key, 10–1000 character reason and synchronous duplicate-submission protection. The detail is re-read before POST to reject changed state/assignment/exact restriction. Book/product restoration selects an actual current restriction reference, requires registered permanent-reversal authority, known issuer and fresh proof, and leaves creator/account/other restrictions and publication intent authoritative. Restore/revoke intentional retries obtain new proof while retaining the key. No optimistic success or automatic write retry exists; changed committed states may require refreshing the workspace to verify the outcome. Confirmed success refreshes the detail and invalidates relevant account/content/dashboard readers; list/statistic readers reload on return. Error messages are sanitized.

## Actual verification and limits

**40 distinct F08 Edge browser cases passed across focused runs.** Coverage connects all six sections/37 endpoints, filters/sorting/paging, application review/eligibility/decisions, creator restriction independence, book/product exact restoration, submitted edition review/immutability, exact chapter context/late-response disposal, decimal/currency/demo behavior, fresh-proof retries, role/read-only/terminal controls, conflicts/session expiry/duplicate submits and twelve desktop/mobile Arabic dark captures. Initial helper timing/text assumptions were corrected and rechecked; an authorization narrowing TypeScript error was fixed. Synthetic browser DTOs derive from current read services; browser mutations are mocked, not authenticated live operations.

**Actual isolated SQLite: 26 passed, 521 assertions, zero failed/skipped** (`CreatorManagementTest.php`, `MarketplaceManagementTest.php`). The testing-only application/connection guard was inspected; the dedicated MariaDB-port variable was cleared for this child process. No development database or credential was changed. Production build/TypeScript, focused lint, Postman JSON/documentation links and whitespace checks passed. Full backend regression and MariaDB concurrency reruns were deferred because backend/SQL services are unchanged. The existing Vite main-chunk advisory remains.

Representative list/detail/review screenshots are in ignored `frontend/test-results/f08-delivery/admin-economy-*-renders-*` (`screen.png`, `detail.png`). Final purchase captures preserve values within the actual `DECIMAL(12,3)` per-purchase constraint and valid larger aggregate strings. All six sections were inspected in desktop/light/LTR and mobile/dark/Arabic/RTL. Generated output is excluded from Git.

No new deployment migration or dependency is required; F05's no-pending-migrations checkpoint supersedes earlier schema-blocker notes. Authenticated live integration, future secure artifact delivery/malware processing, creator submission/editing, storefront/checkout, real payments/refunds/payouts and independent PHP 8.4/MySQL verification remain outside this frontend phase. F09 has not started.
