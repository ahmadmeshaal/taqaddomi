# Dashboard overview and analytics APIs

The dashboard measures documented personal progress first. Social engagement, user safety, creator participation, and commercial activity provide supporting indicators. All figures come from existing records. The API returns aggregates and a limited feed of permitted event references.

## Access and endpoints

Use `GET /api/v1/admin/dashboard/{endpoint}` with the administrative cookie and `Accept: application/json`. All routes require completed administrative authentication and `dashboard.view`. Normal dashboard calls are limited to 60 per minute per administrator, within the existing 120-per-minute administrative limit. Unauthorized access returns `401` or `403`, invalid filters return `422`, and throttled requests return `429` with `Retry-After`.

| Endpoint | Additional permission | Measures |
|---|---|---|
| `overview` | Section-specific permissions below | Current user status, trackers, entries, WAPM, engagement, moderation and authorized sensitive KPIs |
| `user-growth` | `dashboard.analytics.view` | Current users, email verification, registration comparison and series |
| `progress-activity` | `dashboard.analytics.view` | WAPM, distinct makers, entry and tracker series, average entries per maker |
| `trackers` | `dashboard.analytics.view` | Lifecycle, categories, habit rules, tracker creation and completion events |
| `engagement` | `dashboard.analytics.view` | Publications, comments, reactions, follows, saves and distinct observable participants |
| `moderation` | `reports.view` | Report queues, case cohorts, reason/type distributions, resolution rate and time |
| `creators` | `dashboard.analytics.view`, `creators.view` | Profiles, applications, review outcomes, books and products |
| `marketplace` | `dashboard.analytics.view`, `marketplace.products.view`, `marketplace.purchases.view` | Listings, versions, completed simulated purchases and snapshot prices |
| `subscriptions` | `dashboard.analytics.view`, `plans.view`, `subscriptions.view` | Effective plan records, eligible Premium subscribers, Free fallback and activation trends |
| `ai-usage` | `dashboard.analytics.view`, `ai.analytics.view`, `ai.usage.view` | Requests, outcomes, features, providers, models, tokens and cost estimates |
| `recent-activity` | Per event category | Authorized recent reference IDs and UTC timestamps |
| `attention-required` | Per queue | Open moderation and review queues, plus recorded AI failures |

Ordinary Admins have the overview, moderation, recent activity, and attention routes under the existing catalog. Permission-gated sections are named in the overview's `restricted_sections` array and their values are omitted. Moderation actions require `moderation.actions.view`, appeals require `appeals.view`, and permanent-ban action totals require `users.ban`. Activity and queue endpoints check the corresponding source permission before querying it. They exclude private tracker references, message contents, administrative session data, and global audit/security history.

## Date ranges, buckets, and comparisons

`period` defaults to `last_30_days`. Supported values are `today`, `yesterday`, `this_week`, `last_week`, `last_7_days`, `last_30_days`, `last_90_days`, `this_month`, `last_month`, `this_year`, and `custom`. A custom interval requires `from` and `to` in `YYYY-MM-DD` format. Dates are inclusive local dates, with a maximum of 366 days and an end date no later than today. Supply dates only with `period=custom`.

The reporting timezone comes from `dashboard.timezone`, defaulting to Asia/Amman. Weeks start Sunday. Queries use half-open UTC bounds. A current period ends at generation time and sets `is_partial_period`. Rolling periods include today. Automatic granularity is day through 31 selected dates, week through 120, and month thereafter. Pass `granularity=day|week|month` to override. Daily buckets use `date`, weekly buckets use `week_start` and `week_end`, and monthly buckets use `month`. Series are ordered and zero-filled, with `is_partial` on clipped buckets.

Comparisons return `current`, `previous`, `absolute_change` and `percentage_change`. Percentage change is `100 × (current − previous) / previous`; a zero baseline returns null. Current incomplete calendar periods use an equivalent elapsed portion of the preceding period, capped at its end. Last month compares two complete calendar months. Rolling and custom periods move back by the selected day count and use the same time-of-day cutoff when partial.

For example:

```http
GET /api/v1/admin/dashboard/user-growth?period=custom&from=2026-11-01&to=2026-11-30&granularity=week
GET /api/v1/admin/dashboard/progress-activity?period=this_week
GET /api/v1/admin/dashboard/recent-activity?period=last_7_days&limit=10
```

A zero-activity weekly chart point can look like this:

```json
{"week_start":"2026-11-22","week_end":"2026-11-28","is_partial":false,"count":0}
```

Responses use a `success`, `message`, and `data` envelope. `data.period` includes the local dates, timezone, granularity, and UTC query bounds. `data.generated_at` records when the cached results were calculated.

## KPI definitions and limits

- **Weekly Active Progress Makers.** Count distinct regular tracker owners with at least one persisted entry created during the Sunday-based reporting week. Use `entries.created_at` as the documentation event time, including backdated and private entries. Multiple entries and trackers owned by the same user count once. Current account status, archive status, and streak eligibility do not remove a retained documentation event from historical aggregates. Physically deleted entries or trackers are absent from the historical view. The WAPM card always compares the current reporting week to the equally elapsed prior week. The selected-period WAPM series counts distinct owners inside each clipped weekly bucket.
- **Users.** Current status and verification are snapshots. Registrations use retained user rows and their creation timestamps. Account status is separate from behavioral activity. DAU and MAU are unavailable because visits lack a reliable historical event source.
- **Trackers and habits.** Archive status takes precedence over active and completed lifecycle counts. Completion events use `tracker_status_events.occurred_at` and the transition into completed, including repeated completions. Category counts cover retained trackers. Rule types apply to active, non-archived habits on the reporting date. Habit compliance is explicitly unavailable pending a historical schedule engine.
- **Engagement.** Currently published posts qualify, and entry-linked posts require a shared entry and tracker. Comments exclude deleted rows and require a qualifying parent post. Reactions and saves also require qualifying posts. Follows and reactions reflect surviving relationships, with accepted user follows selected by status. Publication series use `published_at` and reaction and comment series use retained row creation times. These tables cannot reconstruct removed historical interactions. Messaging analytics are unavailable under the existing permission catalog.
- **Moderation.** Urgent reports are pending or under review with urgent priority. Resolution rate uses the selected creation cohort and counts rows marked resolved with a valid resolution timestamp as of generation. The corresponding mean is elapsed creation-to-resolution hours for those rows. Dismissed or open reports do not enter the numerator. Legacy unrecognized reason text collapses into `other`. Effective moderation actions honor dates, active status, and revocation.
- **Creators.** Profile and application statuses are current snapshots. New approvals use profile approval time. Approval rate uses reviewed applications with recorded review dates in the selected range and equals approved divided by approved plus rejected. Empty denominators are null.
- **Marketplace.** Public listings have published status, an active creator, and at least one approved version. Products awaiting review count distinct products with pending-review versions, even when another version is published. Purchases count completed, non-revoked demo records. Gross demo value uses the selected period's stored purchase snapshots and separate currency totals with three decimal places. Top sellers use completed demo purchases across versions of currently published products. Real revenue is explicitly unavailable.
- **Subscriptions.** Effective records follow the existing status, start, end, and cancellation scope. Eligible Premium counts also require a canonical Premium plan, an active verified adult account, and deduplication for the subscriber count. Free is the fallback for active accounts without eligible Premium. The effective plan distribution describes term records. Activation buckets use stored start dates. Expired and cancelled counts are separated, and demo figures do not represent real recurring revenue.
- **AI usage.** Counts come from `ai_usage_logs` only. Token sums and duration averages use recorded samples and return null with no data. Estimated costs use six decimal places, group by recorded currencies, and separate the synthetic provider from other provider records. Unknown costs remain unpriced. Estimates are separate from provider invoices. API calls use no external AI provider.
- **Activity and attention.** Activity uses recorded times for registrations, shared tracker creation, reports, reviews, submissions, and authorized demo commerce events. Its limit defaults to 10 with maximum 50. Ordering is latest timestamp, then type and reference ID. Attention displays factual queue counts with source-defined urgency. AI failure counts refer to the selected period; moderation and review queues are current snapshots.

## Query plans, caching, and privacy

The service uses database counts, distinct counts, joins, and grouped sums. Each chart query unions bounded aggregate buckets using bound UTC parameters, giving SQLite and MariaDB the same timezone and week-boundary rules. PHP receives aggregate rows. Activity fetches a bounded filtered union. MariaDB EXPLAIN on the isolated migrated schema chose an entries tracker/date covering index with a tracker primary-key join for WAPM, the AI creation index for usage, and a status/purchase-time range for demo purchases. The tested schema already supplies those indexes. The query-count test verified the same number of analytics SELECT queries with 50 and 150 users, under the test ceiling of 30 queries. It excludes session, authentication, and cache maintenance queries. These checks establish behavior for the tested fixtures.

Authorization is evaluated before cache access. Keys include module, normalized local dates and timezone, granularity, permission set, reporting day, optional activity limit, and policy key version. TTLs are 60 seconds for overview, 120 for analytics, 15 for recent activity, and 30 for attention. Polling inside the TTL can return the previous generation timestamp and UTC cutoff. Administrative responses retain `Cache-Control: no-store`.

The API does not serialize source models. Session identifiers, credentials, report evidence, private journal text, private media paths, messages, personal creator documents, prompts, and generated AI content are excluded. The existing role and resource authorization rules still govern access to underlying content.

## Reproducing verification

Run `php artisan route:list --path=api/v1/admin/dashboard -vv` and `php artisan test tests/Feature/Admin/Dashboard`, then run `php artisan test` on both configured isolated databases. Apply the Prompt 11 session security migration to the intended database before exercise. See [isolated database setup](../auth/02-admin-two-factor.md#mariadb-integration) and the [implementation progress log](../../../implementation-progress.md#prompt-12--dashboard-overview-and-analytics). The full MariaDB suite passed 123 tests with 1,609 assertions. SQLite passed 115 tests with 1,316 assertions and eight MariaDB-specific skips.

The [Postman collection](../postman/taqaddomi-admin-auth.postman_collection.json) includes all twelve requests and negative authorization and filter scenarios. Use the existing administrative cookie flow with an isolated account and private local environment.
