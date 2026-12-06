# AI management, usage analytics and configuration

Prompt 23 continues verified Prompt 22 commit `e441bb950b993b1a87d25fe27795e488e9c7c850` on `feature/23-ai-management`. Prompt 23.1 finalized the existing implementation and recovered its actual test logs without restarting or rerunning successful new tests. Follow [AGENTS.md](../../../AGENTS.md), [subscription entitlements](11-plans-subscriptions-management.md), [AI database boundaries](../database/04-ai-commerce.md) and [dashboard period definitions](01-dashboard-overview-analytics.md).

## API contracts and authority

Base URL: `/api/v1/admin`. All 12 routes use the established `{success:true,data:...}` response, full administrative authentication/TOTP, isolated encrypted session cookies, no-store responses and session blocking. Writes retain real CSRF checks. The existing 70-permission catalog is unchanged; all three AI permissions remain **Super Admin-only**. Ordinary Admins gain no AI access.

| Method | Path | Permission / behavior |
|---|---|---|
| GET | `/ai/overview` | `ai.analytics.view`; recorded request/metric summary |
| GET | `/ai/statistics` | Same; distributions and time trends |
| GET | `/ai/usage` | `ai.usage.view`; safe paginated usage metadata |
| GET | `/ai/usage/{id}` | Same; exact safe projection |
| GET | `/ai/features` | `ai.analytics.view`; known feature flags and unavailable capabilities |
| GET | `/ai/features/{feature}` | Same; known identifier, flag and shared revision |
| PATCH | `/ai/features/{feature}` | `ai.settings.manage`; flag only, fresh proof and expected revision |
| GET | `/ai/settings` | `ai.settings.manage`; allowlisted configuration only |
| PATCH | `/ai/settings` | Same; fresh proof and expected revision |
| GET | `/ai/providers` | `ai.analytics.view`; unverified configuration metadata |
| GET | `/ai/errors` | Same; sanitized failure categories |
| GET | `/ai/users/{id}/usage` | **Both** `users.view` and `ai.usage.view`; scoped usage and quota observations |

Lists return `items` and `pagination` (`total`, `current_page`, `per_page`, `last_page`), default 20 and maximum 100 per page. Authorization occurs before lookup, filtering or aggregation. Analytics/list/user-usage filters accept `search` (exact numeric usage ID), `feature`, `provider`, `model`, `status`, `page`, `per_page`, `sort_by=id|created_at|duration_ms` and `sort_direction=asc|desc`. Provider/model/status filters use the same safe category projections as responses, including `other`; arbitrary identifiers and private text search are rejected.

Periods reuse the dashboard's platform timezone, Sunday weeks, UTC half-open bounds and partial-period behavior. Default is `last_30_days`; supported `period` values are those in `AnalyticsPeriod::TYPES`. `period=custom` requires `from`/`to` local `Y-m-d` dates, ordered, at most 366 dates, ending today or earlier. Dates without custom period are rejected. `granularity=day|week|month` controls trend buckets. Historical records outside the selected period are not fabricated into totals. Exact-detail and configuration reads reject query parameters. Read/mutation rate limits are 60/10 per minute under the existing actor/IP convention.

Existing status conventions remain: 401 unauthenticated/pending TOTP/stale authentication; 403 permission or recent-proof denial; 404 unavailable usage/user/feature; 409 stale revision or conflicting receipt; 419 CSRF; 422 invalid input/configuration; 429 throttling. The reused entitlement resolver can return 503 if the essential Free configuration is invalid.

## Configuration store, provider boundary and updates

Runtime configuration remains in **SystemSetting**, read through an exact key allowlist. No unrestricted `ai.*` dump or duplicate runtime configuration store is added. Existing seeded `features.ai.enabled`, `ai.requests_enabled` and `ai.provider` values are preserved. Missing feature flags are disabled and reported `configured=false`; missing optional execution settings are null. GET requests never initialize settings or revision rows. Legacy invalid values are withheld as null with safe `invalid_fields` names, never echoed into responses or audits.

| API setting | System-setting key | Accepted value |
|---|---|---|
| `enabled` | `features.ai.enabled` | JSON boolean |
| `requests_enabled` | `ai.requests_enabled` | JSON boolean; configuration intent only |
| `provider` | `ai.provider` | Existing approved identifier `gemini` |
| `model` | `ai.model` | Deployment-allowlisted model identifier or null |
| `timeout_seconds` | `ai.timeout_seconds` | Integer 1–120 or null |
| `retry_attempts` | `ai.retry_attempts` | Integer 0–3 or null |
| `max_input_chars` | `ai.max_input_chars` | Integer 1–100,000 or null |
| `max_output_tokens` | `ai.max_output_tokens` | Integer 1–8,192 or null |

These execution bounds are validated configuration caps, not subscription allowances or implemented retry behavior. Enabling global request intent requires a selected approved model and complete valid execution settings. Emergency global/request disablement and feature disablement remain possible even with malformed legacy configuration. Optional fields can be cleared as JSON `null` without changing the existing NOT NULL JSON column. Unknown keys, provider URLs, commands, quota overrides, API-key fields and unsupported models/providers are rejected.

The one-provider boundary is `AiProviderAdapter` with `GeminiAdapter`, currently **configuration metadata only**. Deployment administrators supply the structural approved model catalog through `services.gemini.allowed_models` / `GEMINI_ALLOWED_MODELS`; it is empty by default, bounded to 50 unique validated `gemini-...` identifiers and cannot be edited through these APIs. The runtime selected model remains `ai.model`. No model name is invented or remotely discovered. `services.gemini.key` references `GEMINI_API_KEY` in secure environment configuration; no endpoint reads/discloses credential values or claims credential presence proves health. Provider output always says verification `not_performed` and `execution_available=false`, including when configuration intent is enabled. No provider invocation method or network request is implemented.

Every PATCH accepts a meaningful `reason` (10–1,000 characters), JSON integer `expected_revision`, and supported changes. Feature PATCH accepts only `enabled`; plan allowances remain governed by frozen subscription terms. Common credential-like patterns in reasons are rejected rather than written to audit history.

Global and feature updates share `ai.configuration.revision`. Read the current revision, reauthenticate, then submit it with the change. The service locks the current Admin and shared revision row, rechecks authority/TOTP and the expected revision, and consumes recent reauthentication atomically. Effective changes increment the revision; no-ops still consume proof. The first write initializes the revision transactionally and audits that change. Stale updates return 409, so independent clients cannot silently overwrite each other, including across global/feature routes. A corrupt revision fails closed rather than resetting itself.

Optional `Idempotency-Key` uses the established 8–128 alphanumeric/`.`/`_`/`-` format. Actor/configuration-scoped receipts reuse `content_moderation_requests`, bind the feature and canonical request, and require current public state to match the successful response. Exact successful replay can use its original expected revision but still needs a **new** single-use proof. Conflicting input, intervening configuration changes or stale authority cannot reuse a receipt. Failed transactions restore proof and roll back settings, revision, receipt and audit effects. Events are `ai.settings.updated` and `ai.feature.updated`; audits contain only sanitized before/after configuration, safe feature reference, actor, reason, UUID and time. No global cache flush occurs. Future configuration writers must use the same revision protocol.

## Usage metrics and privacy

The feature identifiers already present in usage/insight data are `progress_analysis`, `writing_assistant`, `weekly_recap` and `monthly_recap`. They map to existing plan keys `ai_progress_analysis`, `ai_writing`, and the shared `ai_recaps` pool. No new usage enum or historical row rewrite is introduced.

Usage projections expose only numeric record ID, safe feature/provider/model/status, nonnegative recorded token counts, nullable six-place estimated cost/currency, duration, safe error category and creation time. Broad reads omit user identity and request UUID. They never query or disclose `AiInsight.result`, prompts/responses, tracker text, manuscripts, filenames, credentials or raw error strings. User-specific access requires both permissions and is constrained to that exact regular User before aggregation/pagination. Unrecognized identifiers become `other`; unknown model remains null. Case-sensitive allowlisting and constant SQL labels prevent permissive database collations from leaking stored strings through grouped results.

Error categories are `timeout`, `rate_limit`, `provider_authentication`, `provider_unavailable`, `invalid_response`, `content_rejected`, `network`, `unspecified` (failed row without a code), and `other`. Recognized safe codes, including the existing `demo_timeout`, map to categories; arbitrary errors/stack traces are never returned.

Summaries distinguish request/status counts, recorded input/output tokens, complete-pair total tokens, unknown-token request counts, average recorded duration and unknown duration. Empty/all-unknown sums remain null, while recorded zero stays zero. Partial input/output information is not invented into complete request totals. Statistics use the existing dashboard bucket implementation; older dashboard metric contracts and cache TTLs are unchanged.

Estimated costs are grouped by currency **and synthetic classification**, never combined across currencies or presented as invoices. MariaDB uses native DECIMAL summation. SQLite testing converts fixed six-place database text (including scientific-notation values) to integer millionths before summing; Brick Math formats results without PHP floating-point money arithmetic. Unknown/invalid amount/currency pairs are excluded from grouped amounts and counted separately. All cost responses explicitly state that verified provider invoices are unavailable. No pricing estimate, actual billing, MRR or revenue is fabricated.

## Quota foundation and future execution contract

`AiQuotaResolver::all(User)` and `resolve(User, feature)` reuse `SubscriptionEntitlements` exactly: current regular-user/account checks, frozen Premium terms, time-aware expiry, conflict handling, Free fallback and minor protections. Creator status confers no subscription allowance. Current non-future AI consent is checked separately. Global and per-feature disablement override otherwise valid entitlements; no Admin Premium or privacy bypass is introduced. Existing subscription snapshots and usage records remain unchanged.

The result distinguishes configured availability, entitlement, configured quota, the existing `month` period, observed usage and denial reason. Observations use the platform reporting calendar month with UTC boundaries, exclude future log timestamps, and are unaffected by analytics filters. Weekly/monthly recaps both report the **same shared pool**, not two independent allowances. Completed non-synthetic, completed synthetic, failed, pending, processing and other records remain separate observations. The existing unique logical request UUID constraint was verified; no new retry/charge accounting is inferred from it.

There is **no approved consumption/reservation policy in the inspected implementation**. Therefore `remaining_quota` is null, accounting is observations-only and `requests_allowed=false` even when all configuration/entitlement prerequisites are satisfied. Failures, retries and duplicate attempts are not classified as charged consumption. Typical denial reasons are `global_disabled`, `feature_disabled`, `account_ineligible`, `consent_required`, `entitlement_denied`, `requests_disabled`, `configuration_incomplete` and `quota_accounting_not_implemented`. No concurrency-safe quota reservation/enforcement is claimed.

**Journey to Book remains unavailable.** No approved AI usage identifier or quota exists in the actual schema/seeder/plan catalog. Feature listing reports its name with null usage identifier/quota and an explicit denial reason; `/ai/features/journey_to_book` is 404. No enum, arbitrary limit, book generation or manuscript access is invented to make it appear supported.

Future user-facing integration must approve the missing feature/accounting policies; adopt the frozen-term resolver; authorize exact source ownership and current consent; respect global/feature/provider operational switches and limits; define stable period/reservation keys; atomically reserve allowance before network activity; retain one logical request identity across retries; decide completion/failure/refund accounting; and recheck restrictions, cancellation, consent and current configuration before dispatch/delivery. Only then may an actual invocation adapter, retries, consumption or enforceable remaining allowance be claimed. Configured Gemini metadata alone is not operational verification.

## Actual verification and deployment

No new migration is required. Configuration/revision/receipts/audits use existing tables; the prerequisite Prompt 22 subscription snapshot migration remains required for entitlement integration. No earlier migration, seeder default or historical usage row was modified. New configuration keys are created only by authorized audited writes, and reads leave existing values intact.

| Distinct targeted verification | Total | Passed | Failed/errors | Skipped | Assertions |
|---|---:|---:|---:|---:|---:|
| SQLite | 53 | 52 | 0 | 1 | 1,017 |
| MariaDB 10.4.32 | 53 | 53 | 0 | 0 | 1,036 |

Prompt 23.1 recovered successful new-test logs: SQLite 16 passed/one InnoDB skip/345 assertions; MariaDB 17 passed/365 assertions. Those tests were not repeated. Missing related checks then passed on both engines: 36 cases, 672 SQLite assertions and 671 MariaDB assertions. Coverage includes `AiManagementTest`, `AiConfigurationConcurrencyTest`, `PlansSubscriptionsTest`, `AdminAuthorizationTest`, `AdminRecentReauthenticationTest`, `DashboardModulesTest` and `UserModerationTest`. Totals combine disjoint recorded cases, not repeated diagnostics.

The sole SQLite skip is `Requires independent MariaDB InnoDB connections for serialized AI configuration updates, stale revisions and single-use proofs.` Its MariaDB case used independent PDO connections, separate authenticated proof/session rows for the same permitted Super Admin, actual service calls and bounded lock waits. It verified stale update conflicts, retained proof after rollback, cross-feature revision protection, preserved concurrent fields and owned fixture cleanup. HTTP tests verified audit rollback, exact receipt replay, JSON null clearing, privacy, tiny decimal costs, unknown metrics, month boundaries, expiry/Free fallback, consent/minor/account gates, real CSRF and throttling. HTTP facade assertions confirmed no provider network calls.

Only targeted suites were run, sequentially. The full Prompt 21 checkpoint remains recorded; no full regression was repeated, and Prompt 24 has not been started. Runtime is PHP 8.5.11; independent PHP 8.4/MySQL execution remains unverified. SQLite used ignored `storage/testing.sqlite` and a temporary `pdo_sqlite` scan directory. Isolated MariaDB used port 33330, schema `taqaddomi_testing`, temporary datadir `backend/storage/p23-mariadb`, tracked PID 24680; physical identity was reverified before testing. Development `.env`, data and real administrator credentials were preserved.

The [Postman collection](../postman/taqaddomi-admin-auth.postman_collection.json) contains all 12 endpoints and 14 essential negative examples. It documents fresh proof, revisions, safe model selection, unknown accounting and Journey to Book's unavailable status. JSON bodies and unique protected-route matching were verified; no Newman or deployed-environment run is claimed. Affected-file Pint, documentation links and whitespace checks passed. Cleanup reverified the physical PID file, exact PID/port/datadir, stopped only PID 24680 on port 33330, confirmed exit and removed 15 owned temporary resources, including the completed generator, logs, test ini and datadir. XAMPP port 3306 remained responsive; the normal ignored SQLite database was retained. Prompt 24 has not been started.
