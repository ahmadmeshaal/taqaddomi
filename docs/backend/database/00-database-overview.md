# P0 database overview

Verified on local MariaDB 10.4.32 with Laravel 12.74.0 after Prompt 06. The 54 P0 tables and three Laravel internal tables account for all 57 physical tables. All 63 repository migrations were applied. A fresh disposable schema produced the same table definitions, including foreign keys, checks, generated columns and indexes, as the upgraded development schema. The comparison ignored only the next auto-increment value.

| Group | Expected | Verified |
| --- | ---: | ---: |
| A · Accounts & Security | 11 | 11 |
| B · Tracking & Media | 10 | 10 |
| C · Social | 8 | 8 |
| D · Messaging | 3 | 3 |
| E · Artificial Intelligence | 2 | 2 |
| F · Creator Economy & Commerce | 9 | 9 |
| G · Moderation & System | 7 | 7 |
| H · Infrastructure | 4 | 4 |
| Total P0 | 54 | 54 |

## Domain inventory

Each diagram shows foreign keys originating in the domain, including references to other groups. An arrow runs from the referencing table to its parent. In the tables below, foreign keys reference the parent's id unless a different column is shown. Delete actions come from the physical constraints. Polymorphic targets have application-managed integrity.

### A · Accounts & Security

| Table | Purpose | Primary key | Foreign keys and delete actions |
| --- | --- | --- | --- |
| `users` | Regular user identities and account lifecycle | `id` | `avatar_media_id` → `media_assets.id` (SET NULL)<br>`cover_media_id` → `media_assets.id` (SET NULL) |
| `admins` | Administrative accounts and roles | `id` | — |
| `user_identities` | External sign-in identities | `id` | `user_id` → `users.id` (CASCADE) |
| `user_settings` | Per-user preferences and consent | `id` | `user_id` → `users.id` (CASCADE) |
| `sessions` | Regular user sessions | `id` | `user_id` → `users.id` (CASCADE) |
| `admin_sessions` | Separate administrative sessions | `id` | `user_id` → `admins.id` (CASCADE) |
| `password_reset_tokens` | Password reset token hashes | `email` | — |
| `admin_two_factor` | Administrative TOTP enrollment and recovery | `id` | `admin_id` → `admins.id` (CASCADE) |
| `security_events` | Authentication and security events | `id` | `admin_id` → `admins.id` (SET NULL)<br>`user_id` → `users.id` (SET NULL) |
| `data_exports` | Account data export requests | `id` | `file_media_id` → `media_assets.id` (SET NULL)<br>`user_id` → `users.id` (CASCADE) |
| `username_registry` | Username reservations and history | `username` | `user_id` → `users.id` (SET NULL) |

```mermaid
flowchart LR
    users -->|avatar_media_id| media_assets
    users -->|cover_media_id| media_assets
    admins[admins]
    user_identities -->|user_id| users
    user_settings -->|user_id| users
    sessions -->|user_id| users
    admin_sessions -->|user_id| admins
    password_reset_tokens[password_reset_tokens]
    admin_two_factor -->|admin_id| admins
    security_events -->|admin_id| admins
    security_events -->|user_id| users
    data_exports -->|file_media_id| media_assets
    data_exports -->|user_id| users
    username_registry -->|user_id| users
```

### B · Tracking & Media

| Table | Purpose | Primary key | Foreign keys and delete actions |
| --- | --- | --- | --- |
| `categories` | Tracker categories | `id` | — |
| `tags` | Reusable tracker tags | `id` | — |
| `user_interests` | Users’ category interests | `user_id,category_id` | `category_id` → `categories.id` (CASCADE)<br>`user_id` → `users.id` (CASCADE) |
| `trackers` | Personal goals and habit trackers | `id` | `category_id` → `categories.id` (SET NULL)<br>`cover_media_id` → `media_assets.id` (SET NULL)<br>`user_id` → `users.id` (CASCADE) |
| `tracker_tags` | Tracker tag associations | `tracker_id,tag_id` | `tag_id` → `tags.id` (CASCADE)<br>`tracker_id` → `trackers.id` (CASCADE) |
| `habit_rule_versions` | Effective-dated habit schedules | `id` | `tracker_id` → `trackers.id` (CASCADE) |
| `tracker_status_events` | Tracker status history | `id` | `tracker_id` → `trackers.id` (CASCADE) |
| `entries` | Dated progress records | `id` | `tracker_id` → `trackers.id` (CASCADE) |
| `media_assets` | Private file metadata and processing status | `id` | `uploaded_by` → `users.id` (SET NULL) |
| `entry_media` | Ordered entry files and links | `id` | `entry_id` → `entries.id` (CASCADE)<br>`media_asset_id` → `media_assets.id` (RESTRICT) |

```mermaid
flowchart LR
    categories[categories]
    tags[tags]
    user_interests -->|category_id| categories
    user_interests -->|user_id| users
    trackers -->|category_id| categories
    trackers -->|cover_media_id| media_assets
    trackers -->|user_id| users
    tracker_tags -->|tag_id| tags
    tracker_tags -->|tracker_id| trackers
    habit_rule_versions -->|tracker_id| trackers
    tracker_status_events -->|tracker_id| trackers
    entries -->|tracker_id| trackers
    media_assets -->|uploaded_by| users
    entry_media -->|entry_id| entries
    entry_media -->|media_asset_id| media_assets
```

### C · Social

| Table | Purpose | Primary key | Foreign keys and delete actions |
| --- | --- | --- | --- |
| `user_follows` | Directional account follows | `id` | `follower_id` → `users.id` (CASCADE)<br>`following_id` → `users.id` (CASCADE) |
| `tracker_follows` | Independent tracker follows | `user_id,tracker_id` | `tracker_id` → `trackers.id` (CASCADE)<br>`user_id` → `users.id` (CASCADE) |
| `posts` | Standalone and entry-linked social posts | `id` | `entry_id` → `entries.id` (CASCADE)<br>`user_id` → `users.id` (CASCADE) |
| `post_media` | Ordered post files and links | `id` | `media_asset_id` → `media_assets.id` (RESTRICT)<br>`post_id` → `posts.id` (CASCADE) |
| `reactions` | User reactions to posts | `user_id,post_id` | `post_id` → `posts.id` (CASCADE)<br>`user_id` → `users.id` (CASCADE) |
| `comments` | Comments and replies | `id` | `parent_id` → `comments.id` (CASCADE)<br>`post_id` → `posts.id` (CASCADE)<br>`user_id` → `users.id` (SET NULL) |
| `saved_posts` | Private bookmarks | `user_id,post_id` | `post_id` → `posts.id` (CASCADE)<br>`user_id` → `users.id` (CASCADE) |
| `blocks` | Directional user blocks | `blocker_id,blocked_id` | `blocked_id` → `users.id` (CASCADE)<br>`blocker_id` → `users.id` (CASCADE) |

```mermaid
flowchart LR
    user_follows -->|follower_id| users
    user_follows -->|following_id| users
    tracker_follows -->|tracker_id| trackers
    tracker_follows -->|user_id| users
    posts -->|entry_id| entries
    posts -->|user_id| users
    post_media -->|media_asset_id| media_assets
    post_media -->|post_id| posts
    reactions -->|post_id| posts
    reactions -->|user_id| users
    comments -->|parent_id| comments
    comments -->|post_id| posts
    comments -->|user_id| users
    saved_posts -->|post_id| posts
    saved_posts -->|user_id| users
    blocks -->|blocked_id| users
    blocks -->|blocker_id| users
```

### D · Messaging

| Table | Purpose | Primary key | Foreign keys and delete actions |
| --- | --- | --- | --- |
| `conversations` | Direct conversations and request status | `id` | `created_by` → `users.id` (SET NULL)<br>`requested_to` → `users.id` (SET NULL) |
| `conversation_participants` | Membership and per-user read markers | `conversation_id,user_id` | `conversation_id` → `conversations.id` (CASCADE)<br>`last_read_message_id` → `messages.id` (SET NULL)<br>`user_id` → `users.id` (CASCADE) |
| `messages` | Private messages and optional shared references | `id` | `conversation_id` → `conversations.id` (CASCADE)<br>`media_asset_id` → `media_assets.id` (SET NULL)<br>`sender_id` → `users.id` (SET NULL)<br>`shared_post_id` → `posts.id` (SET NULL)<br>`shared_tracker_id` → `trackers.id` (SET NULL) |

```mermaid
flowchart LR
    conversations -->|created_by| users
    conversations -->|requested_to| users
    conversation_participants -->|conversation_id| conversations
    conversation_participants -->|last_read_message_id| messages
    conversation_participants -->|user_id| users
    messages -->|conversation_id| conversations
    messages -->|media_asset_id| media_assets
    messages -->|sender_id| users
    messages -->|shared_post_id| posts
    messages -->|shared_tracker_id| trackers
```

### E · Artificial Intelligence

| Table | Purpose | Primary key | Foreign keys and delete actions |
| --- | --- | --- | --- |
| `ai_insights` | Private analysis results and processing status | `id` | `tracker_id` → `trackers.id` (CASCADE)<br>`user_id` → `users.id` (CASCADE) |
| `ai_usage_logs` | AI request usage and cost estimates | `id` | `user_id` → `users.id` (SET NULL) |

```mermaid
flowchart LR
    ai_insights -->|tracker_id| trackers
    ai_insights -->|user_id| users
    ai_usage_logs -->|user_id| users
```

### F · Creator Economy & Commerce

| Table | Purpose | Primary key | Foreign keys and delete actions |
| --- | --- | --- | --- |
| `plans` | Subscription plan definitions and limits | `id` | — |
| `subscriptions` | Simulated subscription history | `id` | `plan_id` → `plans.id` (RESTRICT)<br>`user_id` → `users.id` (CASCADE) |
| `creator_applications` | Creator applications and reviews | `id` | `reviewed_by` → `admins.id` (SET NULL)<br>`user_id` → `users.id` (CASCADE) |
| `creator_profiles` | Approved Creator identities and status | `id` | `user_id` → `users.id` (SET NULL) |
| `books` | Editable book drafts and export revisions | `id` | `cover_media_id` → `media_assets.id` (SET NULL)<br>`creator_profile_id` → `creator_profiles.id` (RESTRICT)<br>`pdf_media_id` → `media_assets.id` (SET NULL)<br>`source_tracker_id` → `trackers.id` (SET NULL) |
| `book_chapters` | Ordered editable book chapters | `id` | `book_id` → `books.id` (CASCADE) |
| `products` | Marketplace listing identities | `id` | `book_id` → `books.id` (SET NULL)<br>`cover_media_id` → `media_assets.id` (SET NULL)<br>`creator_profile_id` → `creator_profiles.id` (RESTRICT) |
| `product_versions` | Reviewed edition snapshots and files | `id` | `cover_media_id` → `media_assets.id` (RESTRICT)<br>`file_media_id` → `media_assets.id` (RESTRICT)<br>`product_id` → `products.id` (RESTRICT)<br>`reviewed_by` → `admins.id` (SET NULL) |
| `purchases` | Simulated buyer entitlements to editions | `id` | `buyer_id` → `users.id` (SET NULL)<br>`product_version_id` → `product_versions.id` (RESTRICT) |

```mermaid
flowchart LR
    plans[plans]
    subscriptions -->|plan_id| plans
    subscriptions -->|user_id| users
    creator_applications -->|reviewed_by| admins
    creator_applications -->|user_id| users
    creator_profiles -->|user_id| users
    books -->|cover_media_id| media_assets
    books -->|creator_profile_id| creator_profiles
    books -->|pdf_media_id| media_assets
    books -->|source_tracker_id| trackers
    book_chapters -->|book_id| books
    products -->|book_id| books
    products -->|cover_media_id| media_assets
    products -->|creator_profile_id| creator_profiles
    product_versions -->|cover_media_id| media_assets
    product_versions -->|file_media_id| media_assets
    product_versions -->|product_id| products
    product_versions -->|reviewed_by| admins
    purchases -->|buyer_id| users
    purchases -->|product_version_id| product_versions
```

### G · Moderation & System

| Table | Purpose | Primary key | Foreign keys and delete actions |
| --- | --- | --- | --- |
| `notifications` | Recipient-scoped in-app notifications | `id` | — |
| `reminders` | Local reminder schedules and UTC due times | `id` | `tracker_id` → `trackers.id` (CASCADE)<br>`user_id` → `users.id` (CASCADE) |
| `reports` | Reported targets, evidence and review outcomes | `id` | `reporter_id` → `users.id` (SET NULL)<br>`reviewed_by` → `admins.id` (SET NULL) |
| `moderation_actions` | Enforcement and reversal history | `id` | `admin_id` → `admins.id` (SET NULL)<br>`report_id` → `reports.id` (SET NULL)<br>`revoked_by` → `admins.id` (SET NULL) |
| `account_appeals` | Appeals of individual decisions | `id` | `moderation_action_id` → `moderation_actions.id` (RESTRICT)<br>`reviewed_by` → `admins.id` (SET NULL)<br>`user_id` → `users.id` (CASCADE) |
| `audit_logs` | Administrative business audit history | `id` | `actor_id` → `admins.id` (SET NULL) |
| `system_settings` | Global application settings | `id` | `updated_by` → `admins.id` (SET NULL) |

```mermaid
flowchart LR
    notifications[notifications]
    reminders -->|tracker_id| trackers
    reminders -->|user_id| users
    reports -->|reporter_id| users
    reports -->|reviewed_by| admins
    moderation_actions -->|admin_id| admins
    moderation_actions -->|report_id| reports
    moderation_actions -->|revoked_by| admins
    account_appeals -->|moderation_action_id| moderation_actions
    account_appeals -->|reviewed_by| admins
    account_appeals -->|user_id| users
    audit_logs -->|actor_id| admins
    system_settings -->|updated_by| admins
```

### H · Infrastructure

| Table | Purpose | Primary key | Foreign keys and delete actions |
| --- | --- | --- | --- |
| `jobs` | Database queue jobs | `id` | — |
| `failed_jobs` | Failed queue jobs | `id` | — |
| `cache` | Database cache entries | `key` | — |
| `cache_locks` | Distributed cache locks | `key` | — |

```mermaid
flowchart LR
    jobs[jobs]
    failed_jobs[failed_jobs]
    cache[cache]
    cache_locks[cache_locks]
```

## Cross-domain integrity and physical decisions

- **Accounts.** The generated nullable super_admin_slot and its unique index permit at most one Super Admin. Regular and administrative session tables reference their respective identities. Administrative review, settings and audit references resolve to admins.
- **Tracking and media.** Category deletion clears the tracker's category. Entry history belongs to trackers. Habit rules retain distinct effective starts. Entry and post attachments each require exactly one file or external link. The deferred avatar, cover and export references to media_assets are present with SET NULL.
- **Social and messaging.** A nullable unique entry reference permits many standalone posts and at most one post per entry. Composite keys prevent duplicate follows, blocks, reactions and memberships. Comments have a parent FK. Direct pairs and sender/client UUID pairs have unique keys. The deferred participant read marker references messages with SET NULL. Shared posts, trackers and files can disappear while their messages survive. Ownership, same-conversation and visibility rules require application checks.
- **Commerce.** Creator profiles are unique per identified user. Edition numbers are unique within a product. Purchases restrict deletion of their referenced edition; editions restrict deletion of referenced downloadable files and covers. Freeze submitted snapshots and physical files in future services. Prices use DECIMAL(12,3), estimated AI costs use DECIMAL(14,6), and demo-only checks protect subscriptions and purchases.
- **Moderation.** Reporter and admin deletion can clear identifiers while preserving decisions. Appeals restrict deletion of their moderation action. Polymorphic notification recipients and report, action and audit targets require explicit authorization, existence checks and cleanup. See [moderation and system](05-moderation-system.md).
- **Implementation differences.** The current design includes standalone post attachments and a username registry. Roles use the existing administrative enum. Laravel notification data is JSON-encoded TEXT. MariaDB displays JSON columns as LONGTEXT with JSON validity checks. The cache and queue tables retain their framework definitions. The existing audit table uses occurred_at in place of ordinary timestamps. No corrective Group G or infrastructure migration was required. MySQL and PHP 8.4 runtime verification remains outstanding.

### Laravel internals

| Table | Primary key | Purpose |
| --- | --- | --- |
| `migrations` | `id` | Migration ledger |
| `personal_access_tokens` | `id` | Sanctum tokens with polymorphic owners |
| `job_batches` | `id` | Laravel queue batch tracking |

### Migration inventory

Ordered by migration name. Batch numbers reflect the upgraded development database; a new install can record different batches.

| Batch | Applied migration file |
| ---: | --- |
| 1 | `0001_01_01_000000_create_users_table.php` |
| 1 | `0001_01_01_000001_create_cache_table.php` |
| 1 | `0001_01_01_000002_create_jobs_table.php` |
| 2 | `2026_11_27_131321_create_personal_access_tokens_table.php` |
| 3 | `2026_11_27_134039_restore_sessions_table.php` |
| 4 | `2026_11_27_143436_create_admins_table.php` |
| 5 | `2026_11_27_143938_remove_role_from_users_table.php` |
| 6 | `2026_11_29_072450_add_super_admin_constraint_to_admins_table.php` |
| 7 | `2026_11_29_072627_create_admin_sessions_table.php` |
| 8 | `2026_11_29_073023_create_admin_two_factors_table.php` |
| 9 | `2026_11_29_075450_create_security_events_table.php` |
| 10 | `2026_11_29_075810_create_audit_logs_table.php` |
| 11 | `2026_11_29_080015_create_system_settings_table.php` |
| 12 | `2026_12_04_000001_add_account_verification_and_indexes_to_users_table.php` |
| 12 | `2026_12_04_000002_index_admin_role_and_active_status.php` |
| 12 | `2026_12_04_000003_create_user_identities_table.php` |
| 12 | `2026_12_04_000004_create_user_settings_table.php` |
| 12 | `2026_12_04_000005_extend_regular_sessions_table.php` |
| 12 | `2026_12_04_000006_make_admin_session_last_activity_unsigned.php` |
| 12 | `2026_12_04_000007_create_password_reset_tokens_table.php` |
| 12 | `2026_12_04_000008_index_security_event_occurrence.php` |
| 12 | `2026_12_04_000009_create_data_exports_table.php` |
| 12 | `2026_12_04_000010_create_username_registry_table.php` |
| 12 | `2026_12_04_000011_backfill_username_registry.php` |
| 13 | `2026_12_04_000012_create_categories_table.php` |
| 13 | `2026_12_04_000013_create_tags_table.php` |
| 13 | `2026_12_04_000014_create_media_assets_table.php` |
| 13 | `2026_12_04_000015_create_user_interests_table.php` |
| 13 | `2026_12_04_000016_create_trackers_table.php` |
| 13 | `2026_12_04_000017_create_tracker_tags_table.php` |
| 13 | `2026_12_04_000018_create_habit_rule_versions_table.php` |
| 13 | `2026_12_04_000019_create_tracker_status_events_table.php` |
| 13 | `2026_12_04_000020_create_entries_table.php` |
| 13 | `2026_12_04_000021_create_entry_media_table.php` |
| 13 | `2026_12_04_000022_add_deferred_media_foreign_keys.php` |
| 14 | `2026_12_04_000023_create_user_follows_table.php` |
| 14 | `2026_12_04_000024_create_tracker_follows_table.php` |
| 14 | `2026_12_04_000025_create_posts_table.php` |
| 14 | `2026_12_04_000026_create_post_media_table.php` |
| 14 | `2026_12_04_000027_create_reactions_table.php` |
| 14 | `2026_12_04_000028_create_comments_table.php` |
| 14 | `2026_12_04_000029_create_saved_posts_table.php` |
| 14 | `2026_12_04_000030_create_blocks_table.php` |
| 14 | `2026_12_04_000031_create_conversations_table.php` |
| 14 | `2026_12_04_000032_create_conversation_participants_table.php` |
| 14 | `2026_12_04_000033_create_messages_table.php` |
| 14 | `2026_12_04_000034_add_last_read_message_foreign_key_to_conversation_participants.php` |
| 15 | `2026_12_04_000035_create_ai_insights_table.php` |
| 15 | `2026_12_04_000036_create_ai_usage_logs_table.php` |
| 15 | `2026_12_04_000037_create_plans_table.php` |
| 15 | `2026_12_04_000038_create_subscriptions_table.php` |
| 15 | `2026_12_04_000039_create_creator_applications_table.php` |
| 15 | `2026_12_04_000040_create_creator_profiles_table.php` |
| 15 | `2026_12_04_000041_create_books_table.php` |
| 15 | `2026_12_04_000042_create_book_chapters_table.php` |
| 15 | `2026_12_04_000043_create_products_table.php` |
| 15 | `2026_12_04_000044_create_product_versions_table.php` |
| 15 | `2026_12_04_000045_create_purchases_table.php` |
| 16 | `2026_12_04_000046_create_notifications_table.php` |
| 16 | `2026_12_04_000047_create_reminders_table.php` |
| 16 | `2026_12_04_000048_create_reports_table.php` |
| 16 | `2026_12_04_000049_create_moderation_actions_table.php` |
| 16 | `2026_12_04_000050_create_account_appeals_table.php` |

### Deferred P1

Communities, memberships, shared community trackers, tracker mutes, mentorship services, slots and bookings are deferred. Their planned table names are `communities`, `community_memberships`, `community_trackers`, `tracker_mutes`, `mentorship_services`, `mentorship_slots` and `mentorship_bookings`. Real payments, wallets, settlement, AI credits, courses and custom permission tables remain outside P0.
