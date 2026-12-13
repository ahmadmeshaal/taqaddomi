# Categories and tags management — F05

## Screens and contracts

Open [Categories](http://localhost:5173/admin/categories) or [Tags](http://localhost:5173/admin/tags). Each page provides compact total/active/inactive/used statistics, search, a single-value faceted status filter, editable chips, compact field/direction sorting and the styled pagination footer. No secondary filters are needed. Detail, create, edit and lifecycle dialogs reuse existing shared components. English/Arabic names, category icons, stable slugs and retained usage counts appear where supported.

There are **14 connected method/path combinations**: seven each for `/api/v1/admin/categories` and `/api/v1/admin/tags`.

| Method | Path within each resource | Connection |
|---|---|---|
| GET | `/` | Server search/status/sort/pagination |
| GET | `/statistics` | Compact aggregate cards |
| GET | `/{id}` | Fresh metadata and safe tracker distributions in dialogs |
| POST | `/` | Create an active resource |
| PATCH | `/{id}` | Update permitted display metadata |
| POST | `/{id}/activate` | Confirm activation with optional reason |
| POST | `/{id}/deactivate` | Confirm deactivation with optional reason |

Both roles use the existing `{kind}.view` and `{kind}.manage` grants. View-only users retain details but have no mutation controls. Denied routes fetch no taxonomy data. No deletion, reassignment, relationship removal or new permission is introduced. Backend projections contain metadata and counts, never tracker content or interested-user identities. See the [Prompt 15 contract](../../backend/admin/04-categories-tags-management.md) and existing Postman folders.

Names, slugs and icon identifiers render literally rather than being interpreted as translated status labels.

## Validation and identity

Categories require Arabic/English names up to 100 characters; tags require a name up to 80. The frontend sends display names without inventing normalization rules. Laravel trims/collapses spaces, preserves Unicode/case and validates control characters. Names are not unique identities: repeated names may use different slugs. Creation may supply a lowercase ASCII hyphenated slug (120 characters for categories, 100 for tags), or omit it for Laravel generation. Names with no usable transliteration need an explicit slug. Slug errors appear beside the creation field. Edits show a read-only slug and never include it in PATCH.

The icon picker contains the twelve identifiers used by `Core/CategorySeeder`, mapped to locally imported Lucide components. Prompt 15 defines an identifier regex rather than a finite server enum. Every offered new value satisfies that rule; no arbitrary text, markup, URL or SVG entry is provided. Existing valid identifiers outside the mapped set use a neutral icon and can be preserved. Unchanged icons are omitted from PATCH, and choosing No icon explicitly sends null. The picker supports arrows/Enter/Escape and bounded scrolling on mobile.

## Mutations and cache

Every write uses the existing cookie/CSRF client. No fresh reauthentication is required by these endpoints, so none is added. A synchronous in-flight guard disables submission and dialog dismissal during writes. Success waits for the actual response, then refreshes the resource's lists/details/statistics and dashboard queries. No optimistic mutation or automatic replay occurs. Backend creation has no idempotency receipt: after an ambiguous network failure, review the list before retrying.

Edit and lifecycle dialogs request fresh details, including when the client has a recent cached snapshot. Allowlisted field errors handle 422 without displaying raw diagnostics. 403/404/409/419/429 and unexpected failures preserve appropriate safe states. Conflict/removal failures refresh lists/statistics; closing/reopening obtains fresh detail. Session invalidation removes the protected interface through the existing auth provider. Queries remain scoped by actor/permissions and abort obsolete requests.

Lifecycle changes preserve tracker FKs, user interests and tracker-tag pivots. The server serializes metadata updates but exposes no revision/ETag comparison; concurrent stale edits cannot be fully detected by this frontend. The current value is fetched on dialog entry; no optimistic-locking guarantee is claimed. Existing dashboard cache TTLs still apply.

## Deployment and verification

No migration or dependency was added. On 2026-12-07, read-only `php artisan migrate:status --pending` reported **No pending migrations**. The user applied the eight previously outstanding feature migrations; earlier pending-schema notes are historical. F05 applied no migrations and changed no development data or administrator credentials.

Production build/TypeScript and focused lint passed. **15 focused Edge Playwright cases passed**, covering both sets of seven endpoints, filters/sorts/pagination, creation/editing/lifecycle, duplicate slugs and repeated names, fresh detail reads, unknown-icon preservation/clearing, permission controls, duplicate-submit prevention, safe conflicts/validation/CSRF/throttling/session expiry, read failure/empty results and desktop/light versus Arabic/mobile/dark layouts. Fixtures are synthetic shapes derived from the actual Laravel controller/service contracts; they are not captured live responses. Browser mutations use mocked transport. No authenticated live mutation verification, backend tests or full regression was run, as requested.

Screenshots are generated under ignored `frontend/test-results/admin-taxonomy-*`: `table.png`, `footer.png`, `create-dialog.png` and category `icon-picker.png`. Both pages and mobile dialogs were rendered and inspected. Generated files, credentials and logs are excluded. The existing Vite main-chunk size advisory remains. F06 has not started.
