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

The final bounded architecture review is recorded below. R01 is closed as an architecture and maintainability review, not a comprehensive security audit or proof that every public method is used.

## R01.2 final review

| Area | Evidence and decision |
| --- | --- |
| Frontend dead code / cycles | Static graph of all 98 TypeScript source files included relative and alias imports, re-exports and lazy imports from `main.tsx`. No strongly connected import components were found. Seven files were unreachable: five optional shadcn primitives, `lib/utils.ts`, and `lib/api.ts`. Kept the primitives as the installed UI toolkit and `utils.ts` because `components.json` registers it for code generation. Removed only the obsolete Axios client `lib/api.ts`: repository reference search found neither consumers nor registration; the active administrative client remains `features/admin/api/adminApi.ts`. |
| PHP dependency cycles | Static application class-import graph covered 158 classes/traits/interfaces. Reciprocal model relationships form an expected import component and do not imply constructor recursion. The other component is `ReportPolicy` / `ReportAccess`: policy checks delegate to scope/eligibility while service entry points delegate back to policy checks. The called methods terminate without recursive entry. Retained to avoid changing authorization in a cleanup; see deferred debt. This graph does not model every service-container resolution. |
| Models and relationships | Reviewed domain model organization, relationship declarations, scopes, casts, hidden fields and the moderation target-validation trait. A read-only boot/reflection check instantiated all 40 models and invoked 152 declared typed relationships: no construction errors or invalid related models. This validates relationship construction, not database foreign-key contents. Explicit pivots, media references, decimal casts, factory overrides, encrypted/hidden TOTP fields and morph validation were retained. No schema or model behavior changes were justified. |
| Jobs and events | `ProcessAdminBroadcast` is dispatched by `BroadcastService` after commit and continues in bounded batches after commit. Terminal-state guards, row locks, recipient eligibility rechecks and delivery deduplication are necessary. The Login listener is registered inline in `AppServiceProvider`; absence of app Events/Listeners directories is not missing functionality. Retained both. No jobs, scheduled commands or broadcasts were executed. |
| Registration | Reviewed bootstrap route registration, all four route files and provider registration. Read-only boot check enumerated 222 routes: no duplicate names/method-domain-URI signatures or missing controller methods. Static routes precede constrained resource routes; route defaults dispatch existing shared handlers. Preserved web/session/CSRF middleware, permissions, rate limits and locks. Console scheduling uses overlap prevention. No need to split route files solely for size. |
| Unused PHP / naming | Checked framework entry points: provider registration, console command discovery, queue dispatch, policy bindings, morph map, Eloquent relationship conventions and frontend preview lazy routing. Public scopes/relations, factories, policies and commands are not dead merely because direct references are absent. Retained domain folders and the existing `auth.Api.ts` name to avoid an unneeded case-only Windows rename. An unreferenced `Models/Admin/download.svg` is an asset-placement concern, not executable dead code; retained rather than deleting an unexplained tracked asset. |

### Deferred non-critical debt

- Separate the report policy/access dependency direction only in a focused authorization change with exact-target and claim-state regression coverage; there is no observed recursion defect.
- Long transactional workflow methods and dense JSX can be split when their owning feature changes. Preserve lock order, atomic audit writes and privacy projections.
- Optional unused UI primitives and the misplaced SVG may be pruned later with explicit scope; they do not justify broader cleanup now.
- Static analysis cannot prove absence of dynamic dependencies. Future deletion requires checking framework/configuration entry points as well as imports.

### Closure verification and F11 integration

R01.2 changed no runtime backend behavior. The read-only model/route checks above passed without querying application data. TypeScript and whitespace checks were run for removal of the unreachable frontend client; unchanged R01.1 suites were not repeated. Full backend regression remains deferred.

F11 remains unfinished and uncommitted. All its local files, including DESIGN.md and the shared UI changes, are excluded from R01 commits, as is the unrelated account-access middleware change. To integrate safely: first preserve the current mixed working tree in a local safety branch/commit or private patch; then place only F11 hunks on its feature branch, using interactive staging for AGENTS.md and progress records. If the F11 branch is based before R01, merge R01 only after review or selectively carry its commits, resolving shared documentation deliberately. Keep the unrelated middleware hunk separate. Re-run affected F11 frontend checks after integration, review staged paths, then commit/push F11 separately. Do not automatically merge either branch.

## R01.1 verification

Taxonomy management: 5 tests, 82 assertions passed using direct PHPUnit with process-local PDO SQLite and SQLite extensions. Two preceding Artisan attempts failed before assertions because its child PHP process lacked the SQLite driver. TestCase pins the `tests` connection to isolated `storage/testing.sqlite`; development and demo databases were not used. No locking or transaction behavior changed, so no MariaDB regression was run.

Frontend build including TypeScript and focused lint passed. Eight direct formatter boundary assertions passed, covering valid three/six-place amounts and malformed values/currency. Pint corrected import ordering. Full regression deferred; the build retains its existing bundle-size warning.

## Necessary complexity

The inspection hook intentionally avoids the shared query cache and persistent browser storage. Its authorization/request key immediately hides obsolete responses; abort and current-request guards prevent late responses from resurfacing. Keep these protections when moving or changing it.

Marketplace lock coordination, report-target authorization, single-use reauthentication, idempotency records and atomic audit writes protect domain guarantees. They are not candidates for removal merely to reduce line counts. Provider adapters are justified at external AI boundaries; do not generalize all services behind interfaces.

## Working conventions

Prefer local state, named domain types and simple functional components. Effects should synchronize with external systems and clean up subscriptions or requests. Reuse existing hooks before adding new ones. Keep metadata projections explicit so private fields cannot appear through object spreading or generic renderers. Preserve APIs and translations during refactoring.

Use behavior-preserving commits with affected checks. Avoid schema changes, broad rewrites and repository-pattern layers without demonstrated need. User Platform development inherits these conventions.
