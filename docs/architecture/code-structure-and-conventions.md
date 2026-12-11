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
| Medium | `TaxonomyController::handle` combines listing, statistics and detail query construction with HTTP handling. | Retain for now; splitting its query responsibilities needs a focused backend change with taxonomy contract tests. |
| Medium | Marketplace and report workflow services have long transactional operations. | Retain transaction boundaries and ordered locks; shorten only with tests proving authorization, concurrency and audit guarantees. |
| Low | Dense JSX and mixed query/presentation code remain in some feature pages. | Track separately from F11 visual changes; split by actual responsibility rather than arbitrary line count. |

This is a scoped review of the request lifecycle and representative backend workflows, not evidence of a complete unused-code or dependency-cycle audit.

## Necessary complexity

The inspection hook intentionally avoids the shared query cache and persistent browser storage. Its authorization/request key immediately hides obsolete responses; abort and current-request guards prevent late responses from resurfacing. Keep these protections when moving or changing it.

Marketplace lock coordination, report-target authorization, single-use reauthentication, idempotency records and atomic audit writes protect domain guarantees. They are not candidates for removal merely to reduce line counts. Provider adapters are justified at external AI boundaries; do not generalize all services behind interfaces.

## Working conventions

Prefer local state, named domain types and simple functional components. Effects should synchronize with external systems and clean up subscriptions or requests. Reuse existing hooks before adding new ones. Keep metadata projections explicit so private fields cannot appear through object spreading or generic renderers. Preserve APIs and translations during refactoring.

Use behavior-preserving commits with affected checks. Avoid schema changes, broad rewrites and repository-pattern layers without demonstrated need. User Platform development inherits these conventions.
