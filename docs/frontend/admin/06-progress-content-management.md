# Progress and social content management — F06

## Screens and connected APIs

Lists are available at [Trackers](http://localhost:5173/admin/trackers), [Entries](http://localhost:5173/admin/entries), [Posts](http://localhost:5173/admin/posts), and [Comments](http://localhost:5173/admin/comments). Authorized detail routes append a positive resource ID. All four use the F04.2 toolbar, single-value facets, contextual Add Filter, editable chips, compact sorting and the styled pagination footer. Statistics have an independent creation-date period; retained totals are not list candidate counts.

**32 existing method/path connections** are implemented, relative to `/api/v1/admin`:

| Resource | GET connections | POST connections | Count |
|---|---|---|---|
| Trackers | `/trackers`, `/statistics`, `/{id}`, `/{id}/entries`, `/{id}/lifecycle-history`, `/{id}/habit-rules`, `/{id}/moderation-history` | `/{id}/restrict`, `/{id}/restore` | 9 |
| Entries | `/entries`, `/statistics`, `/{id}`, `/{id}/media`, `/{id}/moderation-history` | `/{id}/restrict`, `/{id}/restore` | 7 |
| Posts | `/posts`, `/statistics`, `/{id}`, `/{id}/comments`, `/{id}/reactions`, `/{id}/media`, `/{id}/moderation-history` | `/{id}/restrict`, `/{id}/restore` | 9 |
| Comments | `/comments`, `/statistics`, `/{id}`, `/{id}/replies`, `/{id}/moderation-history` | `/{id}/restrict`, `/{id}/restore` | 7 |

Paths after the first in each row are beneath that resource prefix. Existing auth/CSRF/reauthentication connections are reused and excluded from the count. See the [tracking contracts](../../backend/admin/05-trackers-entries-management.md), [social contracts](../../backend/admin/06-posts-comments-management.md), and [current report workflow](../../backend/admin/07-reports-moderation-management.md).

## Filters and detail views

Search accepts numeric IDs only, with a 350ms debounce. The Open ID action also allows known IDs to reach the metadata-only detail workflow. Tracking lists support Journey/Habit type, owner lifecycle status, archived state, category/tag ID and entry tracker ID; sort fields are ID/creation/update. Social lists support moderation state and creation dates; posts add classification, publication state/dates and publication/status sorting; comments add post ID and root/reply classification. Unsupported owner, text and tracking activity-date/visibility filters are not offered. Report context is never sent to ordinary list endpoints. Filter/sort/page-size changes reset pagination; page sizes remain 10/20/50/100 exclusively in footers.

Detail tabs load only when selected and permitted. Trackers expose authorized child metadata, real lifecycle events and Habit rules with server-computed current flags. Journey has no Habit-rule tab. Entries expose authorized activity date/streak metadata and safe attachment metadata. Posts show independent publication/moderation state, standalone/entry-linked classification, eligible comments, reaction totals and post-owned media. Supported reaction groups may not sum to a total containing unknown legacy types. Comments expose their classification and eligible one-level replies; reply records have no further reply tab.

The actual tracker/entry DTOs omit owner identities and parent references, and social detail DTOs omit several references present only on lists. The frontend preserves those omissions. Comment post IDs are displayed where returned. There is no fabricated owner profile, source entry, compliance score, streak calculation or content search.

## Privacy and exact report scope

Lists cache only allowlisted metadata; title/body fields are discarded before entering the query cache. All individual inspections and subresources use cancellable component state, never TanStack Query, browser storage, logs or analytics. A changed target/report/tab/authentication context hides the previous response immediately; unmount aborts the request, and late completions cannot disclose earlier evidence. No automatic sensitive retry, focus refetch or prefetch occurs.

Text is rendered only for explicit `public_content` or `report_scoped_content` responses. Metadata-only responses never display title/body, even if unexpected content fields are present. Unknown access classifications fail closed. Neither administrative role grants private/minor access by itself.

An individual detail URL may include `?report_id={id}`. The inspection form appears only with the resource moderation permission and both `reports.view`/`reports.review`. The current backend requires an unresolved **under-review report assigned to the current actor for that exact target**. This follows current `ModerationContentAccess::report`/`ReportAccess`, superseding the older pending/unassigned wording in early Prompt 16/17 documentation. Invalid, duplicate, unrelated or unauthorized contexts fail closed. The server rechecks scope and mandatory audit on every applicable read/write.

Tracker report context can authorize the parent’s entries endpoint, which still returns public child metadata only. Child detail links never inherit the parent report. Social comment/reply tabs are offered only in an eligible public context; parent report evidence does not authorize a thread or sibling. Post inspection never fetches or renders private source-entry content. Media panels explicitly project attachment/order/source and asset ID/MIME/size/processing state. No filenames, storage paths, external/download URLs, previews or external media requests are exposed.

User-deleted comments remain tombstones: no text, replies or mutation controls are provided. A missing deletion flag also disables comment content/actions. Deleted parent text is never reconstructed. Private or unavailable subresources remain unavailable rather than being simulated client-side.

## Moderation integrity

Resource view/moderate grants remain authoritative; histories require `moderation.actions.view`, and nested entries/comments require their additional view permission. Restriction/restoration use the existing confirmation and reauthentication components. Reasons require 10–1,000 characters. Restoration selects an exact active, effective `restrict_distribution` action and sends its action ID. Unknown issuer authority is not actionable. Ordinary administrators cannot reverse Super Admin actions. Super Admin reversals additionally require both registered reversal permissions and fresh single-use confirmation for each attempt, including receipt retries.

A per-dialog UUID `Idempotency-Key` remains stable for explicit retries. CSRF and a synchronous submission guard are retained; there is no optimistic success or automatic write replay. Success refetches current detail/subresource state and invalidates affected metadata/statistics/dashboard queries. Conflict/unavailable-target failures also discard stale inspection state. Confirmation errors now render inside the modal’s accessible tree; the directly affected existing account validation test was rechecked.

Restoration reverses one action, not every inherited/direct restriction. It never publishes a post, changes tracker lifecycle, edits user progress or reverses user deletion. The backend remains the final resource/report authority where metadata cannot fully describe eligibility. There are no administrative editing or hard-deletion operations.

## Verification, captures and deployment

- **32 distinct F06 Edge browser cases passed**, plus **one directly affected existing account validation case**. Focused reruns resolved role/timing assumptions and verified the shared modal error fix. Cases cover all four list/detail flows and 32 connections, filters/paging, restriction/restoration, authority/proof/idempotency, exact report boundaries, late-response disposal, source inheritance, tombstones, denied permissions, validation/throttling/session expiry, loading/empty states, and eight desktop/Arabic dark mobile captures.
- **Actual isolated SQLite backend verification passed 21 tests, 330 assertions, zero failures/skips**: `TrackingManagementTest.php` and `SocialManagementTest.php`. The testing application guard forces its own SQLite connection/file; no development database was used. No backend implementation changed, so lock/concurrency/MariaDB regressions were not repeated.
- Production build/TypeScript, focused lint, Postman JSON/documentation links and whitespace checks passed. The existing Vite main-chunk advisory remains. No full frontend or backend regression was run.

Browser transport uses synthetic fixtures shaped from the current controllers/query serializers; it is distinct from the actual Laravel SQLite tests. No authenticated live mutation or development-data/credential change is claimed. F05’s no-pending-migrations checkpoint remains valid; no dependency or migration was added. Future ordinary-user feeds/protected media delivery and report-management interfaces remain outside F06.

Representative list/detail captures for each module are under ignored `frontend/test-results/f06-final-captures/admin-content-*` (`list.png`, `detail.png`). All four modules were inspected at desktop/light/LTR and mobile/dark/Arabic/RTL widths. Generated builds, test output and credentials are excluded from Git. F07 has not started.
