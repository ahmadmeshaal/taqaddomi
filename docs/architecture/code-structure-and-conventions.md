# Code structure and conventions

## Checkpoint

R01 starts from `dcbab1b` with unfinished local F11 changes, as explicitly authorized. F11 is not a verified completion checkpoint. Its changes and the unrelated account-access middleware edit must remain outside the R01 commit.

## Responsibilities

The Laravel application uses routes for endpoint registration and middleware, controllers for HTTP orchestration, Form Requests or inline Laravel validation for request rules, policies and gates for permissions, and services for domain workflows. Models describe persistence and relationships. Keep new files within the existing domain folders rather than adding infrastructure layers.

In React, `app` defines navigation, `layouts` owns the shell, `components/ui` owns shadcn/Base UI primitives, and `components/shared` owns reusable presentation. Administrative features own their pages, translations and domain adapters. `features/admin/api` owns the HTTP client and shared request lifecycle. Providers own application-wide preferences or authentication, not page filters.

## Reviewed findings

| Priority | Finding | Decision |
| --- | --- | --- |
| Medium | The reusable uncached inspection hook was implemented inside content data, despite callers in billing, review, economy and operations. | Move its implementation to `api/useInspection.ts`; retain the export in content data as a compatibility boundary. No request or state behavior changes. |
| Medium | `TaxonomyController::handle` combines listing, statistics and detail query construction with HTTP handling. | Extracted `TaxonomyQueries`; controller retains HTTP dispatch and response status. Existing lifecycle, validation, permission and statistics tests pass. |
| Medium | Marketplace and report workflow services have long transactional operations. | Retain transaction boundaries and ordered locks; shorten only with tests proving authorization, concurrency and audit guarantees. |
| Low | Dense JSX and mixed query/presentation code remain in some feature pages. | Track separately from F11 visual changes; split by actual responsibility rather than arbitrary line count. |

| Low | Billing and marketplace repeat decimal-string and currency formatting. | Shared `lib/format-money.ts`, retaining `amount` and `price` exports and exact decimal semantics. |

## Module review coverage

Review depth matters: the inventory below records entry-point, dependency and responsibility review. It does not certify every line or constitute a complete security, dead-code or dependency-cycle audit.

| Module | Backend and frontend boundary findings | Result |
| --- | --- | --- |
| Authentication / TOTP / sessions | Dedicated services and React provider handle session lifecycle; effects synchronize identity and expiration. | Retained; no speculative removal of effects or locks. |
| Users / administrators | Policies, management queries and mutations have separate responsibilities; feature-local filters and forms remain local. | Retained; F11 changes excluded. |
| Dashboard / analytics | Analytics services and period objects separate query concerns; frontend query keys include identity and permissions. | Retained. |
| Categories / tags | Controller mixed query construction with HTTP dispatch; shared frontend mutation hook has actual callers. | Backend query extraction implemented; frontend retained. |
| Trackers / entries / posts / comments | Metadata projections, exact-target access and ordered locking are deliberate privacy boundaries. | Retained; no generic object renderer or shared mutation framework introduced. |
| Reports / moderation / appeals | Workflow services coordinate permissions, claims, locking and audit; workspace effects discard stale inspected data. | Retained; long transactional workflows remain technical debt for focused follow-ups. |
| Creators / books / marketplace | Read services separated from mutation and eligibility services; frontend money formatter duplicated billing. | Money formatting consolidated; domain services retained. |
| Plans / subscriptions / AI | Frozen terms, limits and provider catalog checks are domain validation rather than unnecessary abstraction. | Retained; shared formatter adopted without numerical conversion. |
| Notifications / broadcasts / reminders | Controller dispatch delegates to monitoring and broadcast services; audience preview and proof flows are intentional. | Retained. |
| Audit / security / settings | Read projections and revision-aware mutations separate concerns; read-only policies must stay read-only. | Retained; F11 visual changes excluded. |

Remaining review work: exhaustive dead-code/cycle analysis and line-level review of all models, jobs, events and route registrations have not been completed. Do not describe this checkpoint as completion of the entire R01 request.

## R01.1 verification

Taxonomy management: 5 tests, 82 assertions passed using direct PHPUnit with process-local PDO SQLite and SQLite extensions. Two preceding Artisan attempts failed before assertions because its child PHP process lacked the SQLite driver. TestCase pins the `tests` connection to isolated `storage/testing.sqlite`; development and demo databases were not used. No locking or transaction behavior changed, so no MariaDB regression was run.

Frontend build including TypeScript and focused lint passed. Eight direct formatter boundary assertions passed, covering valid three/six-place amounts and malformed values/currency. Pint corrected import ordering. Full regression deferred; the build retains its existing bundle-size warning.

## Necessary complexity

The inspection hook intentionally avoids the shared query cache and persistent browser storage. Its authorization/request key immediately hides obsolete responses; abort and current-request guards prevent late responses from resurfacing. Keep these protections when moving or changing it.

Marketplace lock coordination, report-target authorization, single-use reauthentication, idempotency records and atomic audit writes protect domain guarantees. They are not candidates for removal merely to reduce line counts. Provider adapters are justified at external AI boundaries; do not generalize all services behind interfaces.

## Working conventions

Prefer local state, named domain types and simple functional components. Effects should synchronize with external systems and clean up subscriptions or requests. Reuse existing hooks before adding new ones. Keep metadata projections explicit so private fields cannot appear through object spreading or generic renderers. Preserve APIs and translations during refactoring.

Use behavior-preserving commits with affected checks. Avoid schema changes, broad rewrites and repository-pattern layers without demonstrated need. User Platform development inherits these conventions.
