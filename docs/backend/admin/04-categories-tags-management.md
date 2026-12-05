# Categories and tags management

Prompt 15 extends the existing `categories`, `tags`, `trackers.category_id`, `tracker_tags` and `user_interests` schema. No migration is required. Both ordinary Admins and the Super Admin receive the existing `categories.view`, `categories.manage`, `tags.view` and `tags.manage` permissions. The 70-permission catalog is unchanged. All routes require full administrative authentication, permission middleware, encrypted administrative cookies and CSRF for mutations.

## API

Paths are relative to `/api/v1/admin`. Each row applies independently to `categories` and `tags`, giving fourteen endpoints.

| Method | Path | Required permission | Behavior |
| --- | --- | --- | --- |
| GET | `/{kind}` | `{kind}.view` | Search, filter, sort and paginate |
| GET | `/{kind}/statistics` | `{kind}.view` | Current retained usage aggregates |
| GET | `/{kind}/{id}` | `{kind}.view` | Metadata and aggregate tracker distributions |
| POST | `/{kind}` | `{kind}.manage` | Create active resource, HTTP 201 |
| PATCH | `/{kind}/{id}` | `{kind}.manage` | Update display metadata |
| POST | `/{kind}/{id}/activate` | `{kind}.manage` | Activate, preserving relationships |
| POST | `/{kind}/{id}/deactivate` | `{kind}.manage` | Deactivate, preserving relationships |

List parameters are `search`, `is_active`, `page`, `per_page`, `sort_by` and `sort_direction`. Pagination defaults to 20 and permits at most 100 records. Sorting accepts ID, display-name fields, slug, creation/update timestamps and tracker count; categories also allow interested-user count. Default order is creation time descending then ID descending. Search uses bound SQL LIKE values across category Arabic/English names and slug, or tag name and slug. Percent and underscore retain SQL wildcard semantics.

Successful responses use `{"success":true,"data":{...}}`. Lists contain `items` and `pagination` with current page, page size, total and last page. Metadata serialization is allowlisted and never includes associated tracker content or interested-user identities. Unknown IDs return 404; invalid or unsupported input returns 422. Authentication, permission, CSRF and throttling use the established 401/403/419/429 JSON contract.

Create a category with `{"name_ar":"البرمجة","name_en":"Programming","icon":"code"}`. Both localized names are required, trimmed and limited to 100 characters; Arabic Unicode is preserved. Category icons are nullable identifiers up to 80 characters matching lowercase alphanumeric hyphen-separated tokens starting with a letter, such as `code`, `book-open` and `building-2`. Markup, URLs and SVG are rejected. The future frontend must map these identifiers to its icon library.

Create a tag with `{"name":"Laravel Development","slug":"laravel-development"}`. Tag names allow 80 Unicode characters, trim surrounding whitespace, collapse repeated spaces and preserve case. Control characters are rejected; a hashtag prefix is treated as display text. Display names are not unique keys and explicit different slugs can distinguish identically named resources. Automatic slugs normalize equivalent ASCII case and spacing to the same identifier; duplicates return 422 on both engines.

Slugs accept lowercase ASCII letters, digits and single hyphen separators, with maximum lengths of 120 for categories and 100 for tags. When omitted, Laravel generates the slug from the English category name or tag name. If transliteration produces no usable slug, supply an explicit one. Slugs are immutable through updates. Duplicate creation returns 422 rather than silently returning the existing record. Database unique indexes protect concurrent inserts.

PATCH accepts only category `name_ar`, `name_en`, `icon` or tag `name`. Activation fields and relationships are rejected. Lifecycle endpoints accept an optional reason up to 1,000 characters. An unchanged update or repeated activation/deactivation returns current state without a duplicate audit. Network retries for creation may return duplicate-slug validation; this module does not persist idempotency receipts. Metadata updates serialize on row locks but do not implement optimistic stale-edit detection.

## Usage, integrity and auditing

Counts include retained relationships to inactive categories/tags. Category statistics distinguish categorized and uncategorized trackers, categories with/without trackers or interests, and top usage. Tag statistics distinguish total pivot associations from distinct tagged trackers. An average with no tagged trackers is null. Details count active/completed trackers only where `archived_at` is null; archived counts use non-null `archived_at`. Journey/habit distributions use tracker type. Independent count subqueries avoid join multiplication and hydrate no private tracker collections.

Mutations lock the authenticated actor through the existing security service, recheck its permission, then lock the taxonomy row. The mutation and mandatory audit commit together. Audits record actor, action, resource reference, safe before/after metadata, optional reason, generated correlation UUID and timestamp. Taxonomy edits do not create security events. A required audit failure rolls back the mutation.

Deactivation changes only `is_active`; it preserves tracker category FKs, user interests and tracker-tag pivots. Existing `active()` scopes are available for future ordinary-user selection APIs. Those APIs must explicitly use these scopes. No global active scope, deletion, merging, reassignment, frontend or tracker-inspection endpoint is introduced.

Core category/tag seeders already use `firstOrCreate` and preserve edited names, icons and activation state. Dashboard retained category distributions remain compatible. Existing permission-scoped dashboard caches expire after 60 seconds for overview and 120 seconds for tracker analytics; edits become visible within that window. Authentication counters and cache locks are not flushed. Future discovery indexing must use stable IDs/slugs and publish changes after commit.

Reads allow 60 requests/minute per actor and mutations additionally allow 20/minute. Session locking and existing authentication security remain enabled. See the secret-free Postman **Categories Management** and **Tags Management** folders. Use disposable accounts and private cookie jars.

## Verification and dependencies

The unmodified Prompt 14 baseline reproduced: MariaDB 147 passed with 2,007 assertions; SQLite 137 passed, ten MariaDB-specific skips and 1,691 assertions. Final MariaDB 10.4.32: 153 passed, zero failures/errors/skips, 2,097 assertions. Final SQLite: 142 passed, zero failures/errors, eleven MariaDB-specific skips, 1,773 assertions. Tests exercise all fourteen routes, preserved relationships, audit rollback, CSRF for both resource types, normalization, seeder preservation, and bounded listing queries. Independent MariaDB connections verify unique-index and lifecycle row-lock contention. PHP 8.4 and MySQL runtimes are not separately executed on this host.

Prior limitations remain: remote administrator recovery returns 503 pending independent identity verification; production invitation delivery, React enrollment, simultaneous invitation double-confirmation, CAPTCHA, future `user.access` adoption, and restricted moderation-notice/appeal access remain deferred. Prompt 16 is not implemented here.
