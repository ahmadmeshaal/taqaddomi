# Plans, subscriptions and feature entitlements

Prompt 22 continues verified Prompt 21 commit `4790b7744b1aae2baa7f9a53802cc77c9de505ca` on `feature/22-plans-subscriptions`. It implements 15 administrative endpoints with no frontend, billing or AI execution. Follow [AGENTS.md](../../../AGENTS.md), [commerce schema rules](../database/04-ai-commerce.md), [administrative security](../01-foundation.md) and the [creator eligibility boundary](09-creators-management.md).

## API contracts and authority

Base URL: `/api/v1/admin`. Responses use `{success:true,data:...}`. All routes preserve full administrative authentication/TOTP, isolated encrypted sessions, CSRF for writes, no-store responses and session blocking. The 70-permission catalog is unchanged. All four plan/subscription permissions remain **Super Admin-only**; ordinary Admins gain no commercial authority. Every write requires fresh recent reauthentication, consumed atomically by the service, including no-ops and successful receipt retries. Resource policies and the locked current actor recheck authority before changes.

| Method | Path | Permission / behavior |
|---|---|---|
| GET | `/plans` | `plans.view`; paginated configuration |
| GET | `/plans/statistics` | Same; active/inactive plans and entitlement distribution |
| GET | `/plans/{id}` | Same; exact plan configuration |
| POST | `/plans` | View + `plans.manage` + fresh proof |
| PATCH | `/plans/{id}` | Same; stable slug, future terms only |
| POST | `/plans/{id}/activate` | Same; validate configuration |
| POST | `/plans/{id}/deactivate` | Same; Free cannot be disabled |
| GET | `/subscriptions` | `subscriptions.view`; commercial metadata only |
| GET | `/subscriptions/statistics` | Same; retained, temporal and actual entitlement counts |
| GET | `/subscriptions/{id}` | Same; preserved terms and state |
| GET | `/subscriptions/{id}/history` | Same; safe previous/resulting lifecycle dates |
| POST | `/subscriptions` | View + `subscriptions.manage` + fresh proof |
| POST | `/subscriptions/{id}/cancel` | Same; immediate demo cancellation |
| POST | `/subscriptions/{id}/extend` | Same; bounded current demo extension |
| GET | `/users/{id}/subscription` | **Both** `users.view` and `subscriptions.view` |

Lists return `items` and `pagination` (`total`, `current_page`, `per_page`, `last_page`). Default page size is 20, maximum 100. Common filters: `search` (exact positive numeric ID only), UTC `from`/`to` creation dates (`Y-m-d`, inclusive endpoints), `page`, `per_page`, `sort_direction=asc|desc`. Plan filters: normalized exact `slug`, `is_active=0|1`, `sort_by=id|created_at|name|price`. Subscription filters: `plan_slug`, `user_id`, `is_demo=0|1`, stored `status=active|expired|cancelled`, `expires_from`, `expires_to`, `sort_by=id|created_at|starts_at|ends_at`, and time-based `temporal_status=current|expired|cancelled|scheduled`. Temporal classification is not an entitlement grant; `effective_entitlement` separately includes account and snapshot eligibility. Authorization precedes filtering and aggregation. Unknown body/query fields and unrestricted text search are rejected.

Existing error conventions apply: 401 unauthenticated/pending TOTP/stale credentials, 403 permission or recent-proof failure, 404 unavailable resource, 409 lifecycle/eligibility/receipt conflict, 419 CSRF, 422 invalid configuration/input, 429 throttling. An invalid/missing essential Free configuration causes entitlement resolution to fail closed with 503. Read/mutation limits are 60/10 requests per minute using the existing actor/IP convention.

Every write requires a `reason` of 10–1,000 characters. Optional `Idempotency-Key` accepts 8–128 alphanumeric/`.`/`_`/`-` characters. Receipts reuse `content_moderation_requests`, binding actor, target namespace/ID, operation and canonical input; no extra ledger is added. Create receipts use `plan_catalog` (actor) and `subscription_user` (regular User) scopes, while existing-resource operations use `plan` or `subscription`. Replays require unchanged relevant resource state, current authority/eligibility and a **new** unused proof. A conflicting key or stale state is 409. Rollback restores consumed proof. Replays/no-ops produce no duplicate effective audit or notification.

## Plan configuration and historical terms

The inspected Core seeder initializes Free (`free`, `0.000 JOD`, `none`) and Premium Monthly (`premium-monthly`, `4.990 JOD`, `monthly`). Its `firstOrCreate` preservation behavior is unchanged; this feature never replaces existing configured values with examples. A `premium-yearly` variant with billing period `yearly` can be explicitly configured by an authorized administrator; it has no invented default price. No third tier is introduced.

Plan creation accepts `name`, normalized `slug`, decimal-string `price`, `currency`, `billing_period`, complete `feature_limits`, optional JSON boolean `is_active` (defaults true), and reason. PATCH accepts the same configurable fields except slug; omitted fields retain current values. Slugs are normalized with Laravel's slug function at creation, unique, allowlisted to the three identities above and immutable afterward. Free must always be active, zero-priced and use `none`; monthly/yearly periods are bound to their Premium slug. There is no delete endpoint.

Prices accept nonnegative decimal **strings**, up to nine whole digits and three decimal places; normalization uses Brick Math to produce exactly three places. JSON floats, negatives, excess precision and unsupported currencies are rejected. The approved implemented currency is JOD. No amounts are aggregated into revenue.

The feature map must contain exactly these six keys:

| Feature | Shape | Initial Free | Initial Premium Monthly |
|---|---|---:|---:|
| `advanced_analytics` | JSON boolean | false | true |
| `progress_pdf_reports` | JSON boolean | false | true |
| `advanced_customization` | JSON boolean | false | true |
| `ai_progress_analysis` | `{limit: integer, period: "month"}` | 3 | 30 |
| `ai_writing` | Same | 10 | 100 |
| `ai_recaps` | Same | 2 | 10 |

Quota integers range from 0 through 100,000; zero denies the feature. Strings, negative/unlimited quotas, unknown keys, extra nested keys, unsupported periods and arbitrary JSON are rejected. Values above are inspected seed defaults, not resets or hardcoded effective quotas.

Each new subscription captures `terms_snapshot` schema 1: plan ID, name, stable slug, exact price/currency, billing period and feature map, plus separate `terms_captured_at`. These terms remain immutable through the administrative APIs. Editing a plan affects subsequent grants; an existing subscriber retains their original price, features and access period. Deactivating a paid plan blocks new grants and extensions without cancelling existing snapshot-backed access. Explicit extensions preserve the original snapshot rather than silently adopting current plan pricing/features.

**Legacy boundary:** previously created rows have no reconstructable historical terms. The additive migration leaves both new fields null; it never copies today's plan into historical records. Such records remain retained and visible as `terms_unavailable`, grant no Premium capabilities, and cannot be extended. An authorized administrator may cancel an eligible current/scheduled demo record and issue a separately audited new grant if appropriate. There is no automatic reconciliation or fabricated billing history.

## Demo subscription lifecycle

Create accepts only `user_id`, `plan_id`, and reason. A grant requires an active supported Premium plan, valid Free fallback, `commerce.demo_enabled` strictly true, and a verified eligible adult regular User. The shared account criteria include effective restrictions, voluntary deactivation/deletion state, and age/date validation. No Creator profile is needed; Creator suspension/revocation alone neither grants nor removes Premium. Conversely, Premium confers no Creator authority. Admin accounts are not valid regular-user subscribers.

The server sets `is_demo=true`, status active and UTC start now. Expiry is one calendar month/year using no-overflow calendar arithmetic (January 31 monthly ends February 28 in a non-leap year). Start is inclusive and expiry exclusive. Arbitrary start/end dates, prices, currency, payment status, demo flag, snapshot, or actor identity are not accepted. The API does not schedule new future-dated subscriptions; the resolver/statistics still handle retained future records safely.

An owning User row lock serializes all paid intervals. An overlapping active non-Free record, including an unknown legacy/open-ended period, prevents another grant; adjacent nonoverlapping periods are distinct. Cancellation timestamps bound conflict checks. Cancelled/expired history is retained. There is no unique-current shortcut that deletes historical rows.

Cancellation is **immediate only**. It accepts reason, changes an active/current or scheduled demo record to cancelled and records cancellation time, retaining its original start, end and terms. Already cancelled consistent records are no-ops with fresh proof. Expired records cannot be relabelled through cancellation. Cancellation remains available when the account/plan/demo creation switch is restricted so administrators can remove future access. No period-end cancellation mode or refund is claimed.

Extension accepts integer `duration_days` from 1 to 90 and reason. It requires a currently effective active demo row with valid captured terms, current account eligibility, active valid plan and enabled demo switch. The resulting expiry cannot exceed one calendar year from now or overlap another retained active paid interval. Future, expired, cancelled and unknown-term records cannot be reactivated through extension. The original start and snapshot remain intact; before/after end times are audited. Disabling demo creation does not silently cancel existing access periods.

Real-payment operations fail closed. MariaDB's existing demo-only CHECK constraint is preserved. No charges, refunds, card data, automatic billing, MRR/ARR, realized revenue, taxes, coupons, checkout, payouts or credit purchases are implemented.

## Reusable entitlement resolution and statistics

`App\Services\Commerce\SubscriptionEntitlements` centralizes `resolve(User)`, `limit(User, feature)` and `allows(User, feature)`. Resolution locks/reloads the regular User, applies the existing account-level eligibility criteria independently of Creator status, then uses current time boundaries and exactly one eligible paid period. It validates the full captured schema/feature map and stable plan relationship. Conflicting active periods fail closed rather than choosing a favorable row. Inactive parent plans do not invalidate existing frozen terms.

When no eligible paid period exists, the service uses the essential configured Free plan. Response includes `effective_plan`, nullable `subscription_id`, `source`, `resolution`, `configured_limits`, effective `feature_limits` and `features_enabled`. Ineligible/minor/unverified accounts retain Free metadata but all effective feature limits are false/zero; configured limits remain distinguishable from actual grants. Unknown feature names are denied. No artificial Admin Premium or cached stale capability is introduced. Free configuration must itself be valid and active.

Time-aware access does not depend on an expiration job: a stored active row stops granting at its end even if its status has not been reconciled. This prompt adds no expiry scheduler or fabricated expiry audit event. Future user-facing services must adopt the resolver under their own authorization/consent rules. Prompt 23 must add operational AI switches, consent, atomic usage reservation/consumption and provider execution separately. Plan allowances alone are not evidence of available provider requests or remaining quota; `AiUsageLog` is not consumed or rewritten here.

Statistics separate retained/filtered records, stored status, temporal status, validated effective subscriptions/users, future periods, demo records, unique historical users and seven-day expiry counts. Plan statistics also expose active/inactive plans, fallback configuration availability and Free-fallback counts within verified-adult eligible accounts. Monetary values remain decimal strings; actual recurring revenue is explicitly unavailable. Effective distributions scan SQL-prefiltered rows in bounded chunks with eager plan references and full snapshot checks, avoiding N+1 queries and duplicate-user counts. Lists are bounded and use explicit response projections; no emails, birth dates, source content, security settings or provider credentials are exposed.

Existing Prompt 12 dashboard reporting contracts/cache TTLs remain unchanged and were retested. Those historical temporal-record metrics can include legacy rows or multiple records per subscriber; they are not authorization decisions. The new validated distribution and reusable resolver are authoritative for future feature grants. No global cache flush occurs.

## Transactions, migration and verification

Lock order is current Admin → owning regular User → plan → subscription → proof/receipt as applicable. Plan-only changes lock Admin then plan and never acquire a User afterward. Authority, plan configuration, account state and overlap are rechecked transactionally. Mandatory audits roll back all protected mutations, proof, receipts and notification effects on failure. Events are `plan.created|updated|activated|deactivated` and `subscription.created|cancelled|extended`; safe before/after state, actor, reason, UUID and time reuse `audit_logs`. Subscription history exposes only safe state/date transitions. Lifecycle database notifications are queued after commit, contain safe event/subscription references and no confidential reason; configure the existing worker for asynchronous delivery. Plan edits do not rewrite or mass-notify historical subscribers.

Apply **`2026_12_06_220000_add_subscription_terms_snapshot`** to the intended database before deploying these routes. It adds only nullable JSON `terms_snapshot` and nullable datetime `terms_captured_at`; earlier migrations, prices, statuses, foreign keys and CHECK constraints are unchanged. Prior-shape upgrade, null legacy fields, historical rows and rollback/reapply preservation passed on both engines. Rollback drops the new fields, so retain required snapshot evidence before reverting a deployed schema. Only isolated testing databases were migrated during this task.

| Distinct targeted verification | Total | Passed | Failed/errors | Skipped | Assertions |
|---|---:|---:|---:|---:|---:|
| SQLite | 64 | 63 | 0 | 1 | 1,211 |
| MariaDB 10.4.32 | 64 | 64 | 0 | 0 | 1,230 |

New tests: `PlansSubscriptionsTest` (18 cases), `SubscriptionMigrationTest` and `SubscriptionConcurrencyTest`. Related cases: `AdminAuthorizationTest`, `AdminRecentReauthenticationTest`, `DashboardModulesTest`, `UserModerationTest`, `CreatorManagementTest`, and `MarketplaceManagementTest`. Counts combine disjoint final recorded cases, not duplicate diagnostic executions. The initial validation batch reached the real throttle; the test now asserts 429 and advances time before continuing, without disabling middleware.

SQLite's sole skip is: `Requires independent MariaDB InnoDB connections for competing subscription grants, cancellation/extension and plan deactivation/grant contention.` The case passed on MariaDB using independent PDO connections and distinct proof/session rows for the same permitted Super Admin, with actual service calls, bounded contender waits and committed-state rechecks. Assertions verified one grant/notice, cancelled records not extended, rejected grants after deactivation, retained existing paid access, fresh retry proofs and complete fixture cleanup. HTTP tests used actual database notices; only concurrency delivery was faked. No full regression was rerun; the successful Prompt 21 checkpoint remains recorded and the next scheduled full checkpoint is Prompt 24.

Actual runtime was PHP 8.5.11. SQLite used ignored `storage/testing.sqlite` with a temporary `pdo_sqlite` scan directory. MariaDB used schema `taqaddomi_testing`, dedicated port 33329, datadir `backend/storage/p22-mariadb` and tracked PID 2856. Physical port/datadir/version were verified before destructive setup. Normal PHP configuration, `.env`, development data and real administrative credentials were untouched. Independent PHP 8.4/MySQL remain unverified. Affected-file Pint, route protections, documentation links and whitespace checks passed. Cleanup reverified server identity, shut down only PID 2856/port 33329, confirmed exit and removed 16 owned temporary resources, including the completed generator, logs, test ini and datadir. XAMPP port 3306 remained responsive; the normal ignored SQLite database was retained.

The [Postman collection](../postman/taqaddomi-admin-auth.postman_collection.json) contains all 15 endpoints and 15 essential negative examples. JSON bodies, unique endpoint matching and route authentication/permission/recent-proof middleware were verified; no Newman/deployed-environment run is claimed. Legacy reconciliation, real payments, regular-user adoption, AI quota consumption and provider requests remain outside this phase. Prompt 23 has not been started.
