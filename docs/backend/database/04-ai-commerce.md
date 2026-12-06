# Prompt 05 · AI, Creator economy and simulated commerce

The development database now contains 52 physical tables and 58 applied migrations. Groups E and F add 11 empty tables. The database can retain a buyer's exact edition, price and downloadable file independently of the original tracker, book or Creator account.

## Verification by table

| Table | Disposable MariaDB result |
| --- | --- |
| `ai_insights` | Stored account-wide JSON and tracker-specific insights. Invalid owners, trackers and reversed periods failed. Tracker deletion removed only its derived insight. |
| `ai_usage_logs` | Unknown cost and token counts stayed null. Six decimal places survived a round trip. A duplicate request UUID failed. Deleting the user retained the log. |
| `plans` | Stored Free and Premium fixtures, JSON limits and a three-place JOD price. Duplicate slugs and negative prices failed. |
| `subscriptions` | Two historical subscriptions coexisted. Invalid references, reversed dates and non-demo rows failed. Referenced plan deletion failed. |
| `creator_applications` | Invalid user and reviewer references failed. Deleting the reviewer retained the approval with a null reviewer. |
| `creator_profiles` | A duplicate profile for one user failed. Deleting the author preserved the profile and cleared its user reference. |
| `books` | Stored revision 3 with a PDF from revision 2. Missing Creator failed. Deleting source tracker or draft assets cleared the corresponding references. |
| `book_chapters` | Invalid book and duplicate position failed. Deleting a book removed its chapters. |
| `products` | Invalid Creator failed. Deleting the source book preserved the product and cleared its book reference. |
| `product_versions` | Two products each accepted version 1. Duplicate and zero version numbers, negative price and invalid reviewers failed. Version file, cover and parent deletion were restricted. |
| `purchases` | A buyer obtained two editions. Duplicate and invalid entitlements failed. Revocation and buyer deletion preserved the price snapshot. Purchased version deletion and non-demo writes failed. |

## Physical data dictionary

The definitions below were read from the development database after migration. They include the primary keys, column defaults, indexes in query order and foreign keys. An omitted delete action in MariaDB's displayed DDL means a reference blocks parent deletion. Laravel JSON columns appear as LONGTEXT with JSON validity checks in this engine. All eleven Laravel migrations use anonymous classes with a corresponding rollback.

### ai_insights

Migration `2026_12_04_000035_create_ai_insights_table.php`.

```sql
CREATE TABLE `ai_insights` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `user_id` bigint(20) unsigned NOT NULL,
  `tracker_id` bigint(20) unsigned DEFAULT NULL,
  `type` varchar(30) NOT NULL,
  `period_start` date DEFAULT NULL,
  `period_end` date DEFAULT NULL,
  `result` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`result`)),
  `status` varchar(20) NOT NULL DEFAULT 'pending',
  `generated_at` datetime DEFAULT NULL,
  `error_code` varchar(50) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `ai_insights_user_id_type_created_at_index` (`user_id`,`type`,`created_at`),
  KEY `ai_insights_tracker_id_created_at_index` (`tracker_id`,`created_at`),
  KEY `ai_insights_status_created_at_index` (`status`,`created_at`),
  KEY `ai_insights_user_id_period_start_period_end_index` (`user_id`,`period_start`,`period_end`),
  CONSTRAINT `ai_insights_tracker_id_foreign` FOREIGN KEY (`tracker_id`) REFERENCES `trackers` (`id`) ON DELETE CASCADE,
  CONSTRAINT `ai_insights_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  CONSTRAINT `ai_insights_period_check` CHECK (`period_end` is null or `period_start` is null or `period_end` >= `period_start`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
```

### ai_usage_logs

Migration `2026_12_04_000036_create_ai_usage_logs_table.php`.

```sql
CREATE TABLE `ai_usage_logs` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `user_id` bigint(20) unsigned DEFAULT NULL,
  `feature_type` varchar(30) NOT NULL,
  `provider` varchar(40) NOT NULL,
  `model` varchar(100) DEFAULT NULL,
  `input_tokens` int(10) unsigned DEFAULT NULL,
  `output_tokens` int(10) unsigned DEFAULT NULL,
  `status` varchar(20) NOT NULL DEFAULT 'pending',
  `estimated_cost` decimal(14,6) DEFAULT NULL,
  `cost_currency` char(3) DEFAULT NULL,
  `request_id` char(36) NOT NULL,
  `duration_ms` int(10) unsigned DEFAULT NULL,
  `error_code` varchar(50) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `ai_usage_logs_request_id_unique` (`request_id`),
  KEY `ai_usage_logs_user_id_feature_type_created_at_index` (`user_id`,`feature_type`,`created_at`),
  KEY `ai_usage_logs_provider_created_at_index` (`provider`,`created_at`),
  KEY `ai_usage_logs_status_created_at_index` (`status`,`created_at`),
  KEY `ai_usage_logs_feature_type_created_at_index` (`feature_type`,`created_at`),
  KEY `ai_usage_logs_created_at_index` (`created_at`),
  CONSTRAINT `ai_usage_logs_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
```

### plans

Migration `2026_12_04_000037_create_plans_table.php`.

```sql
CREATE TABLE `plans` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(80) NOT NULL,
  `slug` varchar(80) NOT NULL,
  `price` decimal(12,3) NOT NULL DEFAULT 0.000,
  `currency` char(3) NOT NULL,
  `billing_period` varchar(20) NOT NULL,
  `feature_limits` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL CHECK (json_valid(`feature_limits`)),
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `plans_slug_unique` (`slug`),
  KEY `plans_is_active_index` (`is_active`),
  CONSTRAINT `plans_price_check` CHECK (`price` >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
```

### subscriptions

Migration `2026_12_04_000038_create_subscriptions_table.php`.

```sql
CREATE TABLE `subscriptions` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `user_id` bigint(20) unsigned NOT NULL,
  `plan_id` bigint(20) unsigned NOT NULL,
  `status` varchar(20) NOT NULL DEFAULT 'active',
  `starts_at` datetime NOT NULL,
  `ends_at` datetime DEFAULT NULL,
  `cancelled_at` datetime DEFAULT NULL,
  `is_demo` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `subscriptions_user_id_status_ends_at_index` (`user_id`,`status`,`ends_at`),
  KEY `subscriptions_plan_id_status_index` (`plan_id`,`status`),
  KEY `subscriptions_status_ends_at_index` (`status`,`ends_at`),
  KEY `subscriptions_created_at_index` (`created_at`),
  CONSTRAINT `subscriptions_plan_id_foreign` FOREIGN KEY (`plan_id`) REFERENCES `plans` (`id`),
  CONSTRAINT `subscriptions_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  CONSTRAINT `subscriptions_demo_check` CHECK (`is_demo` = 1),
  CONSTRAINT `subscriptions_period_check` CHECK (`ends_at` is null or `starts_at` < `ends_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
```

### creator_applications

Migration `2026_12_04_000039_create_creator_applications_table.php`.

```sql
CREATE TABLE `creator_applications` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `user_id` bigint(20) unsigned NOT NULL,
  `expertise` varchar(150) NOT NULL,
  `experience` text NOT NULL,
  `evidence` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`evidence`)),
  `status` varchar(20) NOT NULL DEFAULT 'pending',
  `reviewed_by` bigint(20) unsigned DEFAULT NULL,
  `reviewed_at` datetime DEFAULT NULL,
  `rejection_reason` text DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `creator_applications_user_id_status_index` (`user_id`,`status`),
  KEY `creator_applications_status_created_at_index` (`status`,`created_at`),
  KEY `creator_applications_reviewed_by_reviewed_at_index` (`reviewed_by`,`reviewed_at`),
  CONSTRAINT `creator_applications_reviewed_by_foreign` FOREIGN KEY (`reviewed_by`) REFERENCES `admins` (`id`) ON DELETE SET NULL,
  CONSTRAINT `creator_applications_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
```

### creator_profiles

Migration `2026_12_04_000040_create_creator_profiles_table.php`.

```sql
CREATE TABLE `creator_profiles` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `user_id` bigint(20) unsigned DEFAULT NULL,
  `expertise` varchar(150) NOT NULL,
  `professional_bio` text DEFAULT NULL,
  `public_author_name` varchar(80) NOT NULL,
  `status` varchar(20) NOT NULL DEFAULT 'active',
  `approved_at` datetime NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `creator_profiles_user_id_unique` (`user_id`),
  KEY `creator_profiles_status_approved_at_index` (`status`,`approved_at`),
  CONSTRAINT `creator_profiles_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
```

### books

Migration `2026_12_04_000041_create_books_table.php`.

```sql
CREATE TABLE `books` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `creator_profile_id` bigint(20) unsigned NOT NULL,
  `source_tracker_id` bigint(20) unsigned DEFAULT NULL,
  `title` varchar(200) NOT NULL,
  `description` text DEFAULT NULL,
  `language` varchar(10) NOT NULL DEFAULT 'ar',
  `cover_media_id` bigint(20) unsigned DEFAULT NULL,
  `pdf_media_id` bigint(20) unsigned DEFAULT NULL,
  `source_manifest` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`source_manifest`)),
  `status` varchar(20) NOT NULL DEFAULT 'draft',
  `revision` int(10) unsigned NOT NULL DEFAULT 1,
  `export_status` varchar(20) NOT NULL DEFAULT 'not_requested',
  `exported_revision` int(10) unsigned DEFAULT NULL,
  `exported_at` datetime DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `books_creator_profile_id_status_index` (`creator_profile_id`,`status`),
  KEY `books_source_tracker_id_index` (`source_tracker_id`),
  KEY `books_status_created_at_index` (`status`,`created_at`),
  KEY `books_export_status_updated_at_index` (`export_status`,`updated_at`),
  KEY `books_cover_media_id_foreign` (`cover_media_id`),
  KEY `books_pdf_media_id_foreign` (`pdf_media_id`),
  CONSTRAINT `books_cover_media_id_foreign` FOREIGN KEY (`cover_media_id`) REFERENCES `media_assets` (`id`) ON DELETE SET NULL,
  CONSTRAINT `books_creator_profile_id_foreign` FOREIGN KEY (`creator_profile_id`) REFERENCES `creator_profiles` (`id`),
  CONSTRAINT `books_pdf_media_id_foreign` FOREIGN KEY (`pdf_media_id`) REFERENCES `media_assets` (`id`) ON DELETE SET NULL,
  CONSTRAINT `books_source_tracker_id_foreign` FOREIGN KEY (`source_tracker_id`) REFERENCES `trackers` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
```

### book_chapters

Migration `2026_12_04_000042_create_book_chapters_table.php`.

```sql
CREATE TABLE `book_chapters` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `book_id` bigint(20) unsigned NOT NULL,
  `title` varchar(200) NOT NULL,
  `content` longtext NOT NULL,
  `sort_order` int(10) unsigned NOT NULL DEFAULT 0,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `book_chapters_book_id_sort_order_unique` (`book_id`,`sort_order`),
  CONSTRAINT `book_chapters_book_id_foreign` FOREIGN KEY (`book_id`) REFERENCES `books` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
```

### products

Migration `2026_12_04_000043_create_products_table.php`.

```sql
CREATE TABLE `products` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `creator_profile_id` bigint(20) unsigned NOT NULL,
  `book_id` bigint(20) unsigned DEFAULT NULL,
  `title` varchar(200) NOT NULL,
  `description` text NOT NULL,
  `type` varchar(20) NOT NULL,
  `cover_media_id` bigint(20) unsigned DEFAULT NULL,
  `status` varchar(20) NOT NULL DEFAULT 'draft',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `products_creator_profile_id_status_index` (`creator_profile_id`,`status`),
  KEY `products_type_status_index` (`type`,`status`),
  KEY `products_status_created_at_index` (`status`,`created_at`),
  KEY `products_book_id_index` (`book_id`),
  KEY `products_cover_media_id_foreign` (`cover_media_id`),
  CONSTRAINT `products_book_id_foreign` FOREIGN KEY (`book_id`) REFERENCES `books` (`id`) ON DELETE SET NULL,
  CONSTRAINT `products_cover_media_id_foreign` FOREIGN KEY (`cover_media_id`) REFERENCES `media_assets` (`id`) ON DELETE SET NULL,
  CONSTRAINT `products_creator_profile_id_foreign` FOREIGN KEY (`creator_profile_id`) REFERENCES `creator_profiles` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
```

### product_versions

Migration `2026_12_04_000044_create_product_versions_table.php`.

```sql
CREATE TABLE `product_versions` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `product_id` bigint(20) unsigned NOT NULL,
  `version_number` int(10) unsigned NOT NULL,
  `file_media_id` bigint(20) unsigned NOT NULL,
  `title_snapshot` varchar(200) NOT NULL,
  `description_snapshot` text NOT NULL,
  `cover_media_id` bigint(20) unsigned DEFAULT NULL,
  `price` decimal(12,3) NOT NULL,
  `currency` char(3) NOT NULL,
  `status` varchar(30) NOT NULL DEFAULT 'draft',
  `reviewed_by` bigint(20) unsigned DEFAULT NULL,
  `reviewed_at` datetime DEFAULT NULL,
  `rejection_reason` text DEFAULT NULL,
  `submitted_at` datetime DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `product_versions_product_id_version_number_unique` (`product_id`,`version_number`),
  KEY `product_versions_product_id_status_version_number_index` (`product_id`,`status`,`version_number`),
  KEY `product_versions_status_submitted_at_index` (`status`,`submitted_at`),
  KEY `product_versions_reviewed_by_reviewed_at_index` (`reviewed_by`,`reviewed_at`),
  KEY `product_versions_file_media_id_foreign` (`file_media_id`),
  KEY `product_versions_cover_media_id_foreign` (`cover_media_id`),
  CONSTRAINT `product_versions_cover_media_id_foreign` FOREIGN KEY (`cover_media_id`) REFERENCES `media_assets` (`id`),
  CONSTRAINT `product_versions_file_media_id_foreign` FOREIGN KEY (`file_media_id`) REFERENCES `media_assets` (`id`),
  CONSTRAINT `product_versions_product_id_foreign` FOREIGN KEY (`product_id`) REFERENCES `products` (`id`),
  CONSTRAINT `product_versions_reviewed_by_foreign` FOREIGN KEY (`reviewed_by`) REFERENCES `admins` (`id`) ON DELETE SET NULL,
  CONSTRAINT `product_versions_price_check` CHECK (`price` >= 0),
  CONSTRAINT `product_versions_number_check` CHECK (`version_number` > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
```

### purchases

Migration `2026_12_04_000045_create_purchases_table.php`.

```sql
CREATE TABLE `purchases` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `buyer_id` bigint(20) unsigned DEFAULT NULL,
  `product_version_id` bigint(20) unsigned NOT NULL,
  `price_at_purchase` decimal(12,3) NOT NULL,
  `currency` char(3) NOT NULL,
  `status` varchar(20) NOT NULL DEFAULT 'completed',
  `is_demo` tinyint(1) NOT NULL DEFAULT 1,
  `purchased_at` datetime NOT NULL,
  `revoked_at` datetime DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `purchases_buyer_id_product_version_id_unique` (`buyer_id`,`product_version_id`),
  KEY `purchases_buyer_id_status_purchased_at_index` (`buyer_id`,`status`,`purchased_at`),
  KEY `purchases_product_version_id_status_index` (`product_version_id`,`status`),
  KEY `purchases_status_purchased_at_index` (`status`,`purchased_at`),
  KEY `purchases_currency_purchased_at_index` (`currency`,`purchased_at`),
  CONSTRAINT `purchases_buyer_id_foreign` FOREIGN KEY (`buyer_id`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `purchases_product_version_id_foreign` FOREIGN KEY (`product_version_id`) REFERENCES `product_versions` (`id`),
  CONSTRAINT `purchases_demo_check` CHECK (`is_demo` = 1),
  CONSTRAINT `purchases_price_check` CHECK (`price_at_purchase` >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
```

## Relationships

```mermaid
erDiagram
    users ||--o{ ai_insights : user_id
    trackers o|--o{ ai_insights : tracker_id
    users o|--o{ ai_usage_logs : user_id
    users ||--o{ subscriptions : user_id
    plans ||--o{ subscriptions : plan_id
    users ||--o{ creator_applications : user_id
    admins o|--o{ creator_applications : reviewed_by
    users o|--o| creator_profiles : user_id
    creator_profiles ||--o{ books : creator_profile_id
    trackers o|--o{ books : source_tracker_id
    media_assets o|--o{ books : cover_media_id
    media_assets o|--o{ books : pdf_media_id
    books ||--o{ book_chapters : book_id
    creator_profiles ||--o{ products : creator_profile_id
    books o|--o{ products : book_id
    media_assets o|--o{ products : cover_media_id
    products ||--o{ product_versions : product_id
    media_assets ||--o{ product_versions : file_media_id
    media_assets o|--o{ product_versions : cover_media_id
    admins o|--o{ product_versions : reviewed_by
    users o|--o{ purchases : buyer_id
    product_versions ||--o{ purchases : product_version_id
```

## AI usage and private data

Prompt 23 adds [administrative AI management](../admin/12-ai-management.md) without a migration or historical usage rewrite. Existing `system_settings` holds exact-allowlisted runtime keys, per-existing-feature booleans and a shared `ai.configuration.revision`; fresh single-use proof, optimistic revision checks, row locks, mandatory sanitized audits and existing receipts protect changes. The one Gemini adapter exposes configuration metadata only. Deployment-approved models are structural configuration, while runtime selection remains in SystemSetting; no API accepts credentials, URLs or commands or verifies live connectivity.

Usage responses/aggregates use safe projections and error categories, preserve unknown metrics and group decimal estimated costs by currency and synthetic classification. They never expose raw results, source text, request UUIDs or error messages. `AiQuotaResolver` reuses frozen subscription terms/account checks and current consent; recaps share the existing monthly pool. Usage is observational, not charged consumption: remaining quota is null and execution is unavailable. Journey to Book has no approved AI usage identifier/quota and remains explicitly unavailable. Reservation, retries, provider invocation and user-facing enforcement require later approved integration.

Store account-wide or tracker-specific progress analysis, weekly and monthly recaps, and writing assistance the user elects to retain. Processing moves from pending to processing and then completed or failed. Check tracker ownership, reporting timezone and current private-data consent in `user_settings.ai_consent_at` before using source entries. Keep results private and ground generated text in authorized progress. Account-wide results may still require cleanup after a source tracker is deleted.

Each logical request has a unique UUID. Logs record feature, provider, optional model, tokens, duration, outcome, safe error code and estimated cost. Unknown usage and costs remain null. Keep credentials, prompts, private responses and stack traces out of operational logs. Future services must distinguish retries from new provider calls, reserve quotas safely under concurrency, and report costs by currency. Writing and book generation require editorial review before publication.

## Plans, subscriptions and Creator approval

Prompt 22 adds administrative [plans, subscriptions and feature entitlements](../admin/11-plans-subscriptions-management.md). Apply additive migration `2026_12_06_220000_add_subscription_terms_snapshot` before deployment: nullable JSON `terms_snapshot` and nullable `terms_captured_at`. New demo grants freeze server-derived plan ID/name/slug, exact price/currency, billing period and allowlisted feature limits. Existing terms are never inferred from current plan configuration; legacy null snapshots remain retained but cannot grant Premium or be extended. Plan edits affect future grants, and deactivation blocks new grants/extensions while preserving existing frozen access periods. Free remains active/zero-priced with no billing period. Existing seed values and schema constraints are preserved.

`SubscriptionEntitlements` reuses account-level age/verification/restriction criteria independently of Creator status, evaluates UTC time boundaries and canonical snapshots, denies conflicting active periods, and resolves a valid Free fallback. Administrative operations lock the regular User before plan/subscription records; fresh single-use proof and mandatory audit protect every mutation. Cancellation is immediate, extension is bounded and original terms/start remain intact. Effective access never depends on a scheduled expiry update. No real billing, quota consumption or AI provider execution is added; prior dashboard temporal reporting definitions remain unchanged. See the guide for legacy limitations, feature configuration and actual targeted verification.

Prompt 20 adds migration `2026_12_06_200000_add_creator_application_review_assignment`: nullable current `assigned_to_admin_id` (administrator FK, null on deletion), `assigned_at`, and reviewer/status index on `creator_applications`. Historical review fields and application states remain unchanged; no review-owner backfill occurs. Profile/user uniqueness remains authoritative. Upgrade, historical-row preservation, FK/uniqueness enforcement, rollback and reapplication passed on isolated SQLite and MariaDB. Apply before deploying the administrative creator APIs. Review/decision/lifecycle history and actor-bound receipts reuse existing audit and content-moderation receipt tables. See [creator management](../admin/09-creators-management.md) for the shared commercial eligibility resolver and Prompt 21 integration requirements.

- Configure canonical Free with zero price and billing period `none`; Premium can use distinct monthly and yearly plan slugs. Initialize feature limits as validated JSON with named keys for AI requests per period, advanced analytics, storage bytes, PDF reports and customization. Prices and quotas await the seeding prompt.
- Resolve access from status, start, expiry and cancellation at authorization time. Fall back to Free when there is no effective Premium subscription. A transaction locking the user must prevent overlapping paid terms. Preserve historical terms and restrict deletion of referenced plans. Enforce paid expiry and the verified-adult requirement in the service.
- A verified eligible adult with relevant expertise can apply independently of plan and follower count. Retain historical applications. Serialize creation to allow only one pending application. Review transitions are pending to approved, rejected or withdrawn. Record the authenticated admin, review time and a reason for rejection. Approval and profile activation belong in one transaction.
- Creator profiles extend ordinary users. Active, suspended and revoked are distinct capability states. Check both account and profile eligibility before publication. Validate ownership of JSON evidence and remove stale or unnecessary data. On account deletion revoke access, sanitize profile fields, and retain only justified attribution and purchased assets.

## Books, products and entitlements

Prompt 21 adds the administrative [books and marketplace APIs](../admin/10-books-marketplace-management.md). Apply additive migration `2026_12_06_210000_add_marketplace_review_integrity` before deployment: nullable version `assigned_to_admin_id` (null-on-delete FK), `assigned_at`, `approved_file_checksum`, `approved_book_revision`, reviewer/status index, and product `publication_status_before_suspension`. Historical reviewer fields, snapshots, edition uniqueness, purchase references/prices/currencies and demo-only constraints are preserved. Approval evidence and original suspension intent are not guessed for legacy rows. Prior-shape upgrade, rollback/reapply and constraints are verified on isolated SQLite and MariaDB.

Administrative restriction uses existing moderation actions with `restrict_distribution`; only `ModerationAction` adds the explicit `book` alias. `Report` retains its existing target scope and cannot grant book/source evidence access. Generation, export, publication, review, commercial eligibility and historical entitlement remain separate. `MarketplaceEligibility` combines creator/account eligibility, book/product restrictions and stamped approved file metadata; future sales must also validate exact bytes under the shared owner/domain locks. No public storefront or protected delivery is implied. Purchase revocation changes only entitlement status/time, requires fresh single-use proof and never represents a refund. Monetary values are grouped by currency/demo class using decimal-safe aggregation. See the guide for the physical artifact checks, their limits and legacy reconciliation requirements.

Select authorized entries, record their IDs in a private source manifest, generate chapters, allow Creator edits and then export a specific revision. Ownership and consent must be checked again at processing time. Sanitize stale manifest IDs and inspect derived draft content after source deletion. The manifest contains references, not full entry text. Book states are draft, generating, ready and failed. PDF export has its own not_requested, pending, processing, completed and failed states. Support Arabic RTL and English LTR in future exports.

Increment the book revision in the transaction that edits chapters, order, title, cover or description. Reorder unique chapter positions without intermediate collisions. Record the revision actually exported even when a newer edit arrives during the job. Compare exported_revision with revision before offering the PDF as current. Treat authored text as untrusted when rendering.

Products identify books, guides or templates. Versions own the title, description, cover, private file and price snapshot. Lock the product to allocate its next positive version number. Freeze a submitted snapshot for review. The authorized reviewer can approve or reject it; an approved version can be withdrawn. Serve the highest numbered approved version of an eligible published listing. Keep unreviewed changes private. New content or price requires a new version. Withdrawal or suspension stops new purchases. Immutable physical file storage and authorized review transitions require later services.

A completed purchase grants a specific buyer access to one exact version. Copy price and currency from the server-side version in the purchase transaction. Require an eligible verified adult, an active Creator and an approved, available edition. Forbid buying one's own product. Authorize private downloads against the buyer and entitlement on every request. Revocation records time and removes access. An anonymized purchase grants no access. Referenced version files, covers, versions and parent products are protected from physical deletion. Removing the source book clears only the listing's source reference.

## Physical decisions and remaining work

- Commerce amounts use DECIMAL(12,3) for JOD precision. Estimated provider costs use DECIMAL(14,6). Currency uses CHAR(3). Validate ISO codes and serialize amounts as decimal strings in future APIs. Aggregate simulated purchase amounts separately per currency.
- Added database checks for nonnegative commercial prices, positive edition numbers, ordered insight/subscription periods and demo-only subscriptions and purchases. The schema accepts open-ended insight periods and a nullable subscription end. Paid-term rules depend on the selected plan.
- The schema includes safe error codes and usage duration, cancellation and revocation times, revision-specific export metadata, version cover snapshots and submission time. Both reviewer columns point to admins. Mandatory TOTP and administrative audit attribution remain part of future management workflows.
- Prompt 07 owns Eloquent models. Consent and quotas, retry behavior, age and ownership checks, concurrent approvals, subscription resolution, generation and export, immutable storage, publishing, purchase execution, download authorization, personal-data cleanup and audit events require application work. Real billing, provider integration, wallets and payouts are outside this schema.

## Execution record

On branch `feature/super-admin`, Prompts 01–04 were marked TESTED and their migrations were applied. Laravel 12.74.0 had 47 applied migrations and 41 physical tables. Users, admins, user settings, trackers, entries and media assets had compatible unsigned BIGINT primary keys. Reviewed the backend reports, both product references and administrative routes. Preserved an encrypted, verified pre-upgrade backup outside the repository.

Ran `git status --short`, `git branch --show-current`, `php artisan --version`, `php artisan route:list`, `php artisan migrate:status`, intl-enabled database inspection and `php artisan migrate --pretend`. Applied the eleven reviewed migrations with `php artisan migrate --no-interaction`. All eleven appeared in batch 15. Inspected their actual DDL and row counts. All 40 existing non-ledger tables had unchanged row fingerprints. The migration ledger gained eleven entries.

On a disposable MariaDB database, all 58 migrations ran from empty. Ran the table checks above, rolled back the eleven new migrations with populated fixtures, and reapplied them. The existing Laravel suite passed five tests with 14 assertions. HTTP checks returned 200 for health and CSRF, 401 for unauthenticated admin identity, 200 for password login pending TOTP, 200 for TOTP verification and 200 for authenticated Super Admin identity. The test used a generated admin and verified the stored encrypted enrollment survived login. Owner-device login is a separate manual check.

Verified runtime was PHP 8.5.11 and MariaDB 10.4.32. PHP 8.4 and the MySQL production engine still need runtime verification. The inspected development inventory comprises 49/54 P0 tables (A 11, B 10, C 8, D 3, E 2, F 9, G 2, H 4) plus three Laravel internal tables. Five P0 tables remain for the next prompt.
