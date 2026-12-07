# Factories, core defaults and the dashboard dataset

> Historical Prompt 08 record. D01 supersedes demo profiles, environment guards and setup commands: follow [Realistic demo data](../demo/01-realistic-demo-data.md). The legacy standing dataset must not be reset automatically; the new command refuses existing users. Counts below describe the earlier run, not the D01 profiles.

The standard dataset is available in the separate local MariaDB schema `taqaddomi_demo`. The existing `taqaddomi` connection remains the default. The standard run used seed 1708 and reference time 2026-12-05 12:00 UTC. The small run used a separate disposable database.

## Running core or demo data

From the backend directory, `php artisan db:seed` calls CoreSeeder only. CategorySeeder initializes 12 bilingual categories, TagSeeder initializes 30 tags, PlanSeeder initializes Free and Premium Monthly, SystemSettingSeeder initializes 16 non-secret settings and ReservedUsernameSeeder initializes 18 protected names. Core initialization preserves existing values, disabled records and reservations. Conflicting active usernames are reported and left in place.

The following PowerShell commands select an **already provisioned local demo database for the current shell**. The standard database from this implementation is ready to browse. Run the migrate/seed pair only when provisioning an empty authorized demo schema. Keep the normal development shell separate.

```powershell
$env:APP_ENV = 'local'
$env:DB_CONNECTION = 'mariadb'
$env:DB_DATABASE = 'taqaddomi_demo'
$env:DB_URL = ''
$env:DEMO_DATABASE = 'taqaddomi_demo'
$env:DEMO_SIZE = 'standard'
$env:DEMO_SEED = '1708'
$env:DEMO_REFERENCE_DATE = '2026-12-05'
php artisan migrate:status
# Initial provisioning only
php artisan migrate
php artisan db:seed --class=DemoSeeder
```

For a new machine, provision the dedicated empty schema with utf8mb4 and the existing local MariaDB development account before these steps. Start the local backend in the configured shell when testing against demo data. Close the shell to discard its overrides. Cached Laravel configuration must agree with the intended effective connection. The seeder checks both the configured name and the database selected by the server.

For tests use a separately provisioned, empty `taqaddomi_testing` database, set APP_ENV to testing and set both DB_DATABASE and DEMO_DATABASE to that test database. Migrate it and run `php artisan test`. Tests also support the generated disposable schema names used by this verification. Relationship and seeding integration tests check the effective target before writing fixtures.

## Execution and repeatability

DemoSeeder accepts local/testing environments, a permitted dedicated MySQL/MariaDB schema name and an explicit matching DEMO_DATABASE. Testing cannot target the standing demonstration schema. A MariaDB advisory lock serializes seed runs. Existing users or demo reviewers cause refusal before any new defaults or demo records are written. Each domain stage runs in a transaction. A partial run remains inspectable. Recovery that removes a dedicated database or its private fixture directory requires explicit owner authorization and a verified target. Avoid resetting the normal development database.

After CoreSeeder, the stages run in this order:

1. **Accounts** creates demo learners and ordinary admins, username registry rows, settings, selected fictional identities and category interests.
2. **PrivateMedia** creates content-addressed private PNG and PDF fixtures. Existing bytes are checked before reuse. Metadata includes MIME type, size and SHA-256 checksum. Files live under the local private disk's `demo-fixtures/<database>/` prefix.
3. **Learning** creates trackers, rule histories, lifecycle events, entries, attachments, reminders and synthetic AI records.
4. **Community** creates follows, blocks, posts, reactions, saves, comments and direct conversations, followed by messages and per-member read cursors.
5. **Commerce** creates demo subscriptions, reviewed Creator applications, profiles, books, ordered chapters, products, edition snapshots and version-specific purchases.
6. **Moderation** creates safety reports, enforcement records, appeals, database notifications, security events and administrative audit records. The initial release sends no external requests. Infrastructure queues, sessions, tokens and recovery credentials have no seeded fixtures.

The reference clock and Faker seed control scenario dates and generated attributes. Passwords use cryptographic randomness and stay undisclosed. Auto-increment IDs depend on database history. Use scenario relationships and natural keys when writing assertions. The demo and test size targets are centralized in `config/demo.php`.

## Factory inventory

UserFactory retains its explicit mapping. All other factories use the model's matching domain namespace under Database\\Factories. The automated factory test discovers and creates a row with every factory. Related models can be supplied using for(), recycle() or explicit fixture IDs. Generated User and Admin accounts use generated password hashes. Approval, immutable files and subscription or purchase decisions in factories supply synthetic fixtures only.

| Factory namespace | Models |
| --- | --- |
| `Database\Factories` | UserFactory |
| `Database\Factories\Admin` | AdminFactory |
| `Database\Factories\Tracking` | CategoryFactory, TagFactory, TrackerFactory, HabitRuleVersionFactory, TrackerStatusEventFactory, EntryFactory, ReminderFactory |
| `Database\Factories\Media` | MediaAssetFactory |
| `Database\Factories\Social` | UserFollowFactory, PostFactory, CommentFactory |
| `Database\Factories\Messaging` | ConversationFactory, MessageFactory |
| `Database\Factories\AI` | AiInsightFactory, AiUsageLogFactory |
| `Database\Factories\Commerce` | PlanFactory, SubscriptionFactory, ProductFactory, ProductVersionFactory, PurchaseFactory |
| `Database\Factories\Creator` | CreatorApplicationFactory, CreatorProfileFactory, BookFactory, BookChapterFactory |
| `Database\Factories\Moderation` | ReportFactory, ModerationActionFactory, AccountAppealFactory |

Named states include verified/unverified, adult/minor, privateAccount/publicAccount, suspended/banned/deactivated/pendingDeletion for users; inactive for admins and reference catalogs; journey/habit, active/completed/archived, privateTracker/sharedTracker for trackers; accepted follows; published posts; active/expired/cancelled/demo subscriptions; approved versions; and practiceDocument for a real private file. UserFactory resolves conflicting age/verification and public visibility after applying states. A timestamp-valued birth date with a non-midnight time exposed an overly strict check in User::isAdult(); it now validates the calendar date and evaluates the eighteenth birthday at day granularity.

## Verified counts

The standard column was read from the populated MariaDB schema. The small counts in demo.counts were also asserted inside the automated suite, excluding its separate pre-existing test Super Admin.

| Entity | Small target | Standard target | Actual standard | Verification |
| --- | ---: | ---: | ---: | --- |
| `users` | 30 | 100 | 100 | Count matched |
| `admins` | 3 | 3 | 3 | Count matched |
| `trackers` | 42 | 200 | 200 | Count matched |
| `entries` | 140 | 2000 | 2000 | Count matched |
| `posts` | 30 | 300 | 300 | Count matched |
| `comments` | 65 | 800 | 800 | Count matched |
| `reactions` | 90 | 1500 | 1500 | Count matched |
| `user_follows` | 40 | 350 | 350 | Count matched |
| `tracker_follows` | 45 | 400 | 400 | Count matched |
| `saved_posts` | 30 | 250 | 250 | Count matched |
| `blocks` | 3 | 15 | 15 | Count matched |
| `conversations` | 10 | 60 | 60 | Count matched |
| `messages` | 45 | 500 | 500 | Count matched |
| `ai_insights` | 18 | 150 | 150 | Count matched |
| `ai_usage_logs` | 38 | 500 | 500 | Count matched |
| `creator_applications` | 8 | 25 | 25 | Count matched |
| `creator_profiles` | 4 | 12 | 12 | Count matched |
| `books` | 6 | 20 | 20 | Count matched |
| `book_chapters` | 18 | 120 | 120 | Count matched |
| `products` | 8 | 25 | 25 | Count matched |
| `product_versions` | 13 | 40 | 40 | Count matched |
| `purchases` | 15 | 100 | 100 | Count matched |
| `subscriptions` | 10 | 40 | 40 | Count matched |
| `reports` | 12 | 60 | 60 | Count matched |
| `moderation_actions` | 8 | 30 | 30 | Count matched |
| `account_appeals` | 5 | 15 | 15 | Count matched |
| `notifications` | 40 | 400 | 400 | Count matched |
| `reminders` | 18 | 120 | 120 | Count matched |
| `security_events` | 35 | 300 | 300 | Count matched |
| `audit_logs` | 24 | 200 | 200 | Count matched |
| `categories` | 12 | 12 | 12 | Count matched |
| `tags` | 30 | 30 | 30 | Count matched |

The standard dataset also contains 100 user settings, 118 registry rows (including reservations), 9 fictional identities, 120 ready private assets, 107 habit rule versions, 262 lifecycle events, 12 entry attachments, 33 standalone post attachments and 120 memberships. It contains two plans and sixteen system settings. No optional personal data exports were generated.

## Dashboard scenarios and limits

- **Accounts and progress.** There are 85 active, eight suspended, four deactivated and three pending-deletion users. This fresh demo has no enrolled Super Admin, so there are zero permanent bans. Owner-only setup uses the existing interactive `php artisan admin:create-super` and `php artisan admin:setup-super-2fa` commands. No credentials were copied from development. The Super Admin preservation test compares the full original admin row after seeding.
- **Weekly progress.** Filter tracker entries by the chosen reporting week, then count distinct owners. The standard fixture has 43 owners with entries logged between 29 November and 5 December 2026 UTC. Reporting day/timezone and meaningful-activity criteria must be explicit in a dashboard. A separate four-entry automated fixture has two qualifying owners, including one with multiple entries and one excluded entry before the week. Trackers with no entries, gaps, backdated entries and historical habit rules permit separate metrics.
- **Social and messaging.** The data has 250 published, 25 unpublished and 25 removed posts. Public verified adults supply the interactive cohort. Private pending follow requests grant no access. Block pairs are separate. Direct threads have exactly two members, valid sender/read references, all five message payload types and a single initial message for pending or declined requests.
- **Commerce.** All amounts are simulated JOD values. Twenty-four subscriptions are active, eight expired and eight cancelled. There are 26 approved editions, four pending review, four rejected, three draft and three withdrawn. Newer unapproved versions do not replace the latest approved edition. Older purchases retain their original price. PDF metadata distinguishes current, outdated and absent exports.
- **Moderation and AI.** The data includes all four report outcomes and four appeal review states. Private evidence contains minimal fictional excerpts. Ordinary admin credentials are not login instructions. AI records use the synthetic provider label, retain unknown costs as NULL and use illustrative estimates for selected completed requests. These estimates are unsuitable for actual pricing or revenue reporting.
- **Verification.** The development baseline had 57 tables, 63 applied migrations and 39 application models. Reviewed migration status, routes, factory discovery, seed entry points and Git changes. Ran a clean migration and the standard seeder on the dedicated demo schema. A second demo invocation was refused. All 24 standard-dataset SQL integrity checks passed and every ready file matched its stored byte count and checksum. Original development row fingerprints matched before and after. On a separate temporary MariaDB schema the full suite passed 12 tests with 296 assertions. Isolated HTTP health, CSRF, login, TOTP and authenticated identity passed. Deployment on production MySQL, delivery, authorization services and dashboard APIs remain future work.
