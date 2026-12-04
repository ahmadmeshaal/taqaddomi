# Prompt 04 · Social and messaging database

On `feature/super-admin`, Laravel 12.74.0 had 35 applied migrations and 30 tables before the upgrade. Prompt 03 had supplied trackers, entries and media assets. These tables and the Group A users and user settings tables had unsigned BIGINT primary keys. The existing administrative guard, session middleware and TOTP routes were present. The current scope adds independent account and tracker follows and standalone posts to the older product references.

## Verification by table

| Table | Disposable MariaDB result |
| --- | --- |
| `user_follows` | Duplicate and self-follows rejected. Pending and accepted rows stored. |
| `tracker_follows` | Duplicate tracker follows rejected. |
| `posts` | Two standalone posts stored. Duplicate entry rejected. Deleting the entry removed only its linked post. |
| `post_media` | File and link accepted individually. Both and neither rejected. Referenced file deletion restricted. |
| `reactions` | Second reaction from the same user rejected. |
| `comments` | Root and reply stored. Missing parent rejected. |
| `saved_posts` | Duplicate bookmark rejected. |
| `blocks` | Duplicate and self-block rejected. |
| `conversations` | Duplicate pair key rejected. |
| `conversation_participants` | Duplicate member and missing read target rejected. Deleting the read message cleared the marker. |
| `messages` | All five types stored. Invalid sender and conversation rejected. Sender-scoped UUID uniqueness, shared-resource placeholders and conversation deletion verified. |

## Physical schema

The following definitions were read back from the development database after migration. Each block includes defaults, nullability, keys in index order, and delete actions. InnoDB uses utf8mb4 throughout. A nullable UNIQUE entry permits many standalone posts. Composite primary keys identify relationship rows. The database supplies UTC for participant join time.

### user_follows

Migration `2026_12_04_000023_create_user_follows_table.php`.

```sql
CREATE TABLE `user_follows` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `follower_id` bigint(20) unsigned NOT NULL,
  `following_id` bigint(20) unsigned NOT NULL,
  `status` varchar(20) NOT NULL DEFAULT 'pending',
  `accepted_at` datetime DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `user_follows_follower_id_following_id_unique` (`follower_id`,`following_id`),
  KEY `user_follows_follower_id_status_index` (`follower_id`,`status`),
  KEY `user_follows_following_id_status_created_at_index` (`following_id`,`status`,`created_at`),
  CONSTRAINT `user_follows_follower_id_foreign` FOREIGN KEY (`follower_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  CONSTRAINT `user_follows_following_id_foreign` FOREIGN KEY (`following_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  CONSTRAINT `user_follows_distinct_users_check` CHECK (`follower_id` <> `following_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
```

### tracker_follows

Migration `2026_12_04_000024_create_tracker_follows_table.php`.

```sql
CREATE TABLE `tracker_follows` (
  `user_id` bigint(20) unsigned NOT NULL,
  `tracker_id` bigint(20) unsigned NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`user_id`,`tracker_id`),
  KEY `tracker_follows_tracker_id_created_at_index` (`tracker_id`,`created_at`),
  CONSTRAINT `tracker_follows_tracker_id_foreign` FOREIGN KEY (`tracker_id`) REFERENCES `trackers` (`id`) ON DELETE CASCADE,
  CONSTRAINT `tracker_follows_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
```

### posts

Migration `2026_12_04_000025_create_posts_table.php`.

```sql
CREATE TABLE `posts` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `user_id` bigint(20) unsigned NOT NULL,
  `entry_id` bigint(20) unsigned DEFAULT NULL,
  `content` longtext DEFAULT NULL,
  `status` varchar(20) NOT NULL DEFAULT 'unpublished',
  `published_at` datetime DEFAULT NULL,
  `unpublished_at` datetime DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `posts_entry_id_unique` (`entry_id`),
  KEY `posts_user_id_status_created_at_index` (`user_id`,`status`,`created_at`),
  KEY `posts_status_published_at_id_index` (`status`,`published_at`,`id`),
  KEY `posts_created_at_index` (`created_at`),
  CONSTRAINT `posts_entry_id_foreign` FOREIGN KEY (`entry_id`) REFERENCES `entries` (`id`) ON DELETE CASCADE,
  CONSTRAINT `posts_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
```

### post_media

Migration `2026_12_04_000026_create_post_media_table.php`.

```sql
CREATE TABLE `post_media` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `post_id` bigint(20) unsigned NOT NULL,
  `media_asset_id` bigint(20) unsigned DEFAULT NULL,
  `external_url` varchar(2048) DEFAULT NULL,
  `sort_order` smallint(5) unsigned NOT NULL DEFAULT 0,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `post_media_post_id_sort_order_index` (`post_id`,`sort_order`),
  KEY `post_media_media_asset_id_index` (`media_asset_id`),
  CONSTRAINT `post_media_media_asset_id_foreign` FOREIGN KEY (`media_asset_id`) REFERENCES `media_assets` (`id`),
  CONSTRAINT `post_media_post_id_foreign` FOREIGN KEY (`post_id`) REFERENCES `posts` (`id`) ON DELETE CASCADE,
  CONSTRAINT `post_media_exactly_one_source_check` CHECK (`media_asset_id` is null <> (`external_url` is null))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
```

### reactions

Migration `2026_12_04_000027_create_reactions_table.php`.

```sql
CREATE TABLE `reactions` (
  `user_id` bigint(20) unsigned NOT NULL,
  `post_id` bigint(20) unsigned NOT NULL,
  `type` varchar(20) NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`user_id`,`post_id`),
  KEY `reactions_post_id_type_index` (`post_id`,`type`),
  KEY `reactions_created_at_index` (`created_at`),
  CONSTRAINT `reactions_post_id_foreign` FOREIGN KEY (`post_id`) REFERENCES `posts` (`id`) ON DELETE CASCADE,
  CONSTRAINT `reactions_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
```

### comments

Migration `2026_12_04_000028_create_comments_table.php`.

```sql
CREATE TABLE `comments` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `user_id` bigint(20) unsigned DEFAULT NULL,
  `post_id` bigint(20) unsigned NOT NULL,
  `parent_id` bigint(20) unsigned DEFAULT NULL,
  `content` text DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `comments_post_id_parent_id_created_at_index` (`post_id`,`parent_id`,`created_at`),
  KEY `comments_user_id_created_at_index` (`user_id`,`created_at`),
  KEY `comments_post_id_deleted_at_index` (`post_id`,`deleted_at`),
  KEY `comments_parent_id_index` (`parent_id`),
  CONSTRAINT `comments_parent_id_foreign` FOREIGN KEY (`parent_id`) REFERENCES `comments` (`id`) ON DELETE CASCADE,
  CONSTRAINT `comments_post_id_foreign` FOREIGN KEY (`post_id`) REFERENCES `posts` (`id`) ON DELETE CASCADE,
  CONSTRAINT `comments_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
```

### saved_posts

Migration `2026_12_04_000029_create_saved_posts_table.php`.

```sql
CREATE TABLE `saved_posts` (
  `user_id` bigint(20) unsigned NOT NULL,
  `post_id` bigint(20) unsigned NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`user_id`,`post_id`),
  KEY `saved_posts_user_id_created_at_index` (`user_id`,`created_at`),
  KEY `saved_posts_post_id_index` (`post_id`),
  CONSTRAINT `saved_posts_post_id_foreign` FOREIGN KEY (`post_id`) REFERENCES `posts` (`id`) ON DELETE CASCADE,
  CONSTRAINT `saved_posts_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
```

### blocks

Migration `2026_12_04_000030_create_blocks_table.php`.

```sql
CREATE TABLE `blocks` (
  `blocker_id` bigint(20) unsigned NOT NULL,
  `blocked_id` bigint(20) unsigned NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`blocker_id`,`blocked_id`),
  KEY `blocks_blocked_id_index` (`blocked_id`),
  CONSTRAINT `blocks_blocked_id_foreign` FOREIGN KEY (`blocked_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  CONSTRAINT `blocks_blocker_id_foreign` FOREIGN KEY (`blocker_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  CONSTRAINT `blocks_distinct_users_check` CHECK (`blocker_id` <> `blocked_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
```

### conversations

Migration `2026_12_04_000031_create_conversations_table.php`.

```sql
CREATE TABLE `conversations` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `type` varchar(20) NOT NULL DEFAULT 'direct',
  `created_by` bigint(20) unsigned DEFAULT NULL,
  `requested_to` bigint(20) unsigned DEFAULT NULL,
  `status` varchar(20) NOT NULL DEFAULT 'pending',
  `accepted_at` datetime DEFAULT NULL,
  `direct_pair_key` varchar(50) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `conversations_direct_pair_key_unique` (`direct_pair_key`),
  KEY `conversations_created_by_status_index` (`created_by`,`status`),
  KEY `conversations_requested_to_status_created_at_index` (`requested_to`,`status`,`created_at`),
  KEY `conversations_status_updated_at_index` (`status`,`updated_at`),
  CONSTRAINT `conversations_created_by_foreign` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `conversations_requested_to_foreign` FOREIGN KEY (`requested_to`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
```

### conversation_participants

Migration `2026_12_04_000032_create_conversation_participants_table.php`.

```sql
CREATE TABLE `conversation_participants` (
  `conversation_id` bigint(20) unsigned NOT NULL,
  `user_id` bigint(20) unsigned NOT NULL,
  `last_read_message_id` bigint(20) unsigned DEFAULT NULL,
  `joined_at` datetime NOT NULL DEFAULT utc_timestamp(),
  PRIMARY KEY (`conversation_id`,`user_id`),
  KEY `conversation_participants_user_id_conversation_id_index` (`user_id`,`conversation_id`),
  KEY `conversation_participants_last_read_message_id_index` (`last_read_message_id`),
  CONSTRAINT `conversation_participants_conversation_id_foreign` FOREIGN KEY (`conversation_id`) REFERENCES `conversations` (`id`) ON DELETE CASCADE,
  CONSTRAINT `conversation_participants_last_read_message_id_foreign` FOREIGN KEY (`last_read_message_id`) REFERENCES `messages` (`id`) ON DELETE SET NULL,
  CONSTRAINT `conversation_participants_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
```

### messages

Migration `2026_12_04_000033_create_messages_table.php`.

```sql
CREATE TABLE `messages` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `conversation_id` bigint(20) unsigned NOT NULL,
  `sender_id` bigint(20) unsigned DEFAULT NULL,
  `type` varchar(30) NOT NULL,
  `content` text DEFAULT NULL,
  `media_asset_id` bigint(20) unsigned DEFAULT NULL,
  `shared_post_id` bigint(20) unsigned DEFAULT NULL,
  `shared_tracker_id` bigint(20) unsigned DEFAULT NULL,
  `client_message_id` char(36) DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `messages_sender_id_client_message_id_unique` (`sender_id`,`client_message_id`),
  KEY `messages_conversation_id_id_index` (`conversation_id`,`id`),
  KEY `messages_conversation_id_created_at_index` (`conversation_id`,`created_at`),
  KEY `messages_sender_id_created_at_index` (`sender_id`,`created_at`),
  KEY `messages_media_asset_id_index` (`media_asset_id`),
  KEY `messages_shared_post_id_index` (`shared_post_id`),
  KEY `messages_shared_tracker_id_index` (`shared_tracker_id`),
  CONSTRAINT `messages_conversation_id_foreign` FOREIGN KEY (`conversation_id`) REFERENCES `conversations` (`id`) ON DELETE CASCADE,
  CONSTRAINT `messages_media_asset_id_foreign` FOREIGN KEY (`media_asset_id`) REFERENCES `media_assets` (`id`) ON DELETE SET NULL,
  CONSTRAINT `messages_sender_id_foreign` FOREIGN KEY (`sender_id`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `messages_shared_post_id_foreign` FOREIGN KEY (`shared_post_id`) REFERENCES `posts` (`id`) ON DELETE SET NULL,
  CONSTRAINT `messages_shared_tracker_id_foreign` FOREIGN KEY (`shared_tracker_id`) REFERENCES `trackers` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
```

Migration `2026_12_04_000034_add_last_read_message_foreign_key_to_conversation_participants.php` adds the read marker constraint after messages exists. Rolling back this migration removes only that constraint. Rolling back the remaining migrations then drops the new tables in reverse dependency order.

## Entity relationships

```mermaid
erDiagram
    users ||--o{ user_follows : follows_as_either_party
    users ||--o{ tracker_follows : follows
    trackers ||--o{ tracker_follows : followed_by
    users ||--o{ posts : authors
    entries o|--o| posts : publishes
    posts ||--o{ post_media : attaches
    media_assets o|--o{ post_media : supplies
    users ||--o{ reactions : reacts
    posts ||--o{ reactions : receives
    users o|--o{ comments : authors
    posts ||--o{ comments : receives
    comments o|--o{ comments : parent
    users ||--o{ saved_posts : saves
    posts ||--o{ saved_posts : bookmarked
    users ||--o{ blocks : blocks_as_either_party
    users o|--o{ conversations : creator_or_recipient
    users ||--o{ conversation_participants : joins
    conversations ||--o{ conversation_participants : includes
    conversations ||--o{ messages : contains
    users o|--o{ messages : sends
    messages o|--o{ conversation_participants : last_read
    media_assets o|--o{ messages : image
    posts o|--o{ messages : shared_post
    trackers o|--o{ messages : shared_tracker
```

## Social workflows for the application layer

- **Follow access.** Count accepted directional user follows. Eligible public accounts can accept automatically with server time. Private accounts, including minors, require approval. Pending requests grant no private access. Tracker follows are independent. Forbid following one's own or a private tracker. A shared tracker under a private account requires current accepted account access. Revoke dependent access when that permission ends.
- **Blocking.** Check both directions for reads, interactions, follows and sends. A block transaction removes affected account follows and invalidates affected tracker follows. Unblocking leaves previous follows removed. Preserve independently authored history according to retention policy.
- **Publication.** A standalone post requires text or a permitted attachment. An entry-linked post holds an optional caption and reuses the owner's shared entry and its attachments. Reuse the post on republication. Validate ownership, verification, account and tracker visibility, age and blocking at publication and read time. Hide unpublished or removed posts, including saved and shared previews. Keep moderation evidence through controlled workflows.
- **Media.** Store ordered standalone attachments with exactly one source. Validate ownership and file type, restrict links to safe HTTP(S), avoid server-side fetching and protect storage paths. Resolve references before physical cleanup.
- **Interaction.** Supported reaction values are cheer, applaud, love, idea and sad. Update the existing reaction when its type changes. Compute aggregates from relationships. Only count accessible interactions. Saved collections are private. Comments allow a root and one level of replies. Check that a reply's parent is an accessible root on the same post. Soft-delete with a placeholder when replies survive. Account deletion requires explicit content sanitization in addition to nullable author references.

## Private direct messaging workflows

Create the direct conversation, its two distinct eligible participants and the initial message in one transaction. Sort user IDs numerically and generate the unique pair key on the server. Require the key for active pairs and clear identifying data during controlled anonymization. A pending request permits one initial message. Only the recipient may accept or decline. Declined threads cannot receive ordinary sends. Reopening policy remains undecided. Check recipient settings, verification, blocking and membership for every send. Prohibit adult–minor messaging. Typing and presence belong in authorized temporary real-time state.

| Message type | Required payload at creation | Optional |
| --- | --- | --- |
| text | Nonempty content | — |
| image | Authorized image asset | Caption |
| link | Safe URL in content | — |
| shared_post | Accessible post | Caption |
| shared_tracker | Accessible tracker | Caption |

Validate that unused payload fields are null at creation. Derive the sender from the authenticated user. Require a client UUID for new sends. On a retry, look up the sender and UUID, verify the conversation and payload, return an equivalent authorized message, and reject conflicting reuse. Nullable targets preserve retained messages when a resource disappears. Check current visibility and moderation before showing previews. Render unavailable or deleted content as a placeholder according to retention policy.

Each participant owns a read cursor. Validate membership and same-conversation message identity before advancing it monotonically in stable message order. The FK enforces existence and clears the cursor on physical message deletion. Exactly two participants, allowed transitions, request limits and read ownership require service-level transactions and authorization. Admin analytics use aggregates. Access to specific reported private content requires a moderation workflow.

## Model and dashboard handoff

Prompt 07 can map user followers, following, tracker followers, reacted and saved posts, blocking directions and participant membership with belongsToMany and pivot attributes. Use composite-key predicates for pivot updates. User has many posts, comments and sent messages. Entry has one post. Post belongs to its author and optional entry and has many attachments and comments. PostMedia belongs to its post and optional asset. Comment belongs to author, post and parent and has many replies. Conversation belongs to creator and recipient, has many messages and belongs to many users. Message belongs to its conversation, sender and optional referenced asset, post or tracker.

Prompt 12 can query post status, link type, creation and publication dates, root/reply counts, reaction types, follow status, saves and blocks. Conversations have status and messages have type, conversation ID and creation time for activity and volume. Define KPI windows, treatment of deleted records and reporting permissions before exposing aggregates.

## Execution evidence

- Inspected migration status, routes, branch, working tree, installed framework, existing documentation and both product PDFs. Inspected prerequisites with intl-enabled Artisan database commands. Reviewed `php artisan migrate --pretend` and verified an encrypted backup outside the repository.
- Applied `php artisan migrate --no-interaction` to the local development database. Batch 14 contains twelve migrations. Post-run status showed all 47 applied. Read back all eleven table definitions. Row fingerprints matched for all 29 prior tables outside the migration ledger.
- The resulting 41 physical tables comprise 38 of 54 P0 tables (A 11, B 10, C 8, D 3, E 0, F 0, G 2, H 4) and three Laravel internals.
- The test configuration has no active isolated database selection. Provisioned a disposable MariaDB schema, verified its effective connection, ran all migrations, executed the constraint and deletion cases above, rolled back the twelve migrations on populated fixtures, and reapplied them. Removed the disposable schema after verification.
- On the disposable schema, `php artisan test` passed five tests with 14 assertions. Local HTTP checks returned 200 for health and admin CSRF, 401 for unauthenticated admin identity, 200 for password login pending 2FA, 200 for TOTP verification and 200 for authenticated Super Admin identity. A generated test account supplied the password and TOTP. Owner-device login remains a manual check.
- Runtime verification used PHP 8.5 and MariaDB 10.4.32. PHP 8.4 and production MySQL execution remain unverified. Privacy, moderation, real-time delivery, idempotent response handling and deletion policies await the relevant application prompts.
