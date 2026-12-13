# Prompt 06 · Moderation, notifications and system database

Five new tables complete Group G. The existing audit_logs and system_settings tables and models were compatible. Group H required verification only. All previous development table definitions and all 51 non-ledger tables' row fingerprints matched their pre-upgrade state.

## Physical schema

These definitions were read back after migration. MariaDB omits the default RESTRICT action in its displayed foreign keys. The composite notification index supports recipient lookups through its first two columns and unread queries through the full index. The audit table already has indexes for actor and target history. A standalone chronological index can be evaluated against actual dashboard queries later.

### notifications

New migration `2026_12_04_000046_create_notifications_table.php`.

```sql
CREATE TABLE `notifications` (
  `id` char(36) NOT NULL,
  `type` varchar(255) NOT NULL,
  `notifiable_type` varchar(255) NOT NULL,
  `notifiable_id` bigint(20) unsigned NOT NULL,
  `data` text NOT NULL,
  `read_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `notifications_recipient_read_created_index` (`notifiable_type`,`notifiable_id`,`read_at`,`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
```

### reminders

New migration `2026_12_04_000047_create_reminders_table.php`.

```sql
CREATE TABLE `reminders` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `user_id` bigint(20) unsigned NOT NULL,
  `tracker_id` bigint(20) unsigned NOT NULL,
  `local_time` time NOT NULL,
  `timezone` varchar(64) NOT NULL,
  `schedule` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL CHECK (json_valid(`schedule`)),
  `next_run_at` datetime DEFAULT NULL,
  `last_sent_at` datetime DEFAULT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT 0,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `reminders_user_id_is_active_index` (`user_id`,`is_active`),
  KEY `reminders_tracker_id_is_active_index` (`tracker_id`,`is_active`),
  KEY `reminders_is_active_next_run_at_index` (`is_active`,`next_run_at`),
  CONSTRAINT `reminders_tracker_id_foreign` FOREIGN KEY (`tracker_id`) REFERENCES `trackers` (`id`) ON DELETE CASCADE,
  CONSTRAINT `reminders_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
```

### reports

New migration `2026_12_04_000048_create_reports_table.php`.

```sql
CREATE TABLE `reports` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `reporter_id` bigint(20) unsigned DEFAULT NULL,
  `reportable_type` varchar(40) NOT NULL,
  `reportable_id` bigint(20) unsigned NOT NULL,
  `reason` varchar(50) NOT NULL,
  `description` text DEFAULT NULL,
  `evidence` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`evidence`)),
  `status` varchar(20) NOT NULL DEFAULT 'pending',
  `priority` varchar(20) NOT NULL DEFAULT 'normal',
  `reviewed_by` bigint(20) unsigned DEFAULT NULL,
  `reviewed_at` datetime DEFAULT NULL,
  `resolved_at` datetime DEFAULT NULL,
  `resolution_notes` text DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `reports_status_priority_created_at_index` (`status`,`priority`,`created_at`),
  KEY `reports_reporter_id_created_at_index` (`reporter_id`,`created_at`),
  KEY `reports_reportable_type_reportable_id_index` (`reportable_type`,`reportable_id`),
  KEY `reports_reviewed_by_status_index` (`reviewed_by`,`status`),
  KEY `reports_status_resolved_at_index` (`status`,`resolved_at`),
  CONSTRAINT `reports_reporter_id_foreign` FOREIGN KEY (`reporter_id`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `reports_reviewed_by_foreign` FOREIGN KEY (`reviewed_by`) REFERENCES `admins` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
```

### moderation_actions

New migration `2026_12_04_000049_create_moderation_actions_table.php`.

```sql
CREATE TABLE `moderation_actions` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `report_id` bigint(20) unsigned DEFAULT NULL,
  `admin_id` bigint(20) unsigned DEFAULT NULL,
  `target_type` varchar(40) NOT NULL,
  `target_id` bigint(20) unsigned NOT NULL,
  `action_type` varchar(50) NOT NULL,
  `reason` text NOT NULL,
  `starts_at` datetime DEFAULT NULL,
  `ends_at` datetime DEFAULT NULL,
  `status` varchar(20) NOT NULL DEFAULT 'active',
  `revoked_by` bigint(20) unsigned DEFAULT NULL,
  `revoked_at` datetime DEFAULT NULL,
  `revocation_reason` text DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `moderation_actions_target_type_target_id_status_index` (`target_type`,`target_id`,`status`),
  KEY `moderation_actions_action_type_status_ends_at_index` (`action_type`,`status`,`ends_at`),
  KEY `moderation_actions_admin_id_created_at_index` (`admin_id`,`created_at`),
  KEY `moderation_actions_report_id_index` (`report_id`),
  KEY `moderation_actions_status_ends_at_index` (`status`,`ends_at`),
  KEY `moderation_actions_revoked_by_foreign` (`revoked_by`),
  CONSTRAINT `moderation_actions_admin_id_foreign` FOREIGN KEY (`admin_id`) REFERENCES `admins` (`id`) ON DELETE SET NULL,
  CONSTRAINT `moderation_actions_report_id_foreign` FOREIGN KEY (`report_id`) REFERENCES `reports` (`id`) ON DELETE SET NULL,
  CONSTRAINT `moderation_actions_revoked_by_foreign` FOREIGN KEY (`revoked_by`) REFERENCES `admins` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
```

### account_appeals

New migration `2026_12_04_000050_create_account_appeals_table.php`.

```sql
CREATE TABLE `account_appeals` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `user_id` bigint(20) unsigned NOT NULL,
  `moderation_action_id` bigint(20) unsigned NOT NULL,
  `reason` text NOT NULL,
  `status` varchar(20) NOT NULL DEFAULT 'pending',
  `reviewed_by` bigint(20) unsigned DEFAULT NULL,
  `resolution` text DEFAULT NULL,
  `reviewed_at` datetime DEFAULT NULL,
  `resolved_at` datetime DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `account_appeals_user_id_moderation_action_id_unique` (`user_id`,`moderation_action_id`),
  KEY `account_appeals_status_created_at_index` (`status`,`created_at`),
  KEY `account_appeals_user_id_status_index` (`user_id`,`status`),
  KEY `account_appeals_moderation_action_id_index` (`moderation_action_id`),
  KEY `account_appeals_reviewed_by_resolved_at_index` (`reviewed_by`,`resolved_at`),
  CONSTRAINT `account_appeals_moderation_action_id_foreign` FOREIGN KEY (`moderation_action_id`) REFERENCES `moderation_actions` (`id`),
  CONSTRAINT `account_appeals_reviewed_by_foreign` FOREIGN KEY (`reviewed_by`) REFERENCES `admins` (`id`) ON DELETE SET NULL,
  CONSTRAINT `account_appeals_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
```

### audit_logs

Existing migration `2026_11_29_075810_create_audit_logs_table.php`.

```sql
CREATE TABLE `audit_logs` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `actor_id` bigint(20) unsigned DEFAULT NULL,
  `action` varchar(100) NOT NULL,
  `target_type` varchar(50) NOT NULL,
  `target_id` bigint(20) unsigned DEFAULT NULL,
  `before_data` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`before_data`)),
  `after_data` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`after_data`)),
  `reason` text DEFAULT NULL,
  `request_id` varchar(64) DEFAULT NULL,
  `occurred_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  KEY `audit_logs_actor_id_occurred_at_index` (`actor_id`,`occurred_at`),
  KEY `audit_logs_target_type_target_id_index` (`target_type`,`target_id`),
  KEY `audit_logs_action_occurred_at_index` (`action`,`occurred_at`),
  KEY `audit_logs_request_id_index` (`request_id`),
  CONSTRAINT `audit_logs_actor_id_foreign` FOREIGN KEY (`actor_id`) REFERENCES `admins` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
```

### system_settings

Existing migration `2026_11_29_080015_create_system_settings_table.php`.

```sql
CREATE TABLE `system_settings` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `key` varchar(100) NOT NULL,
  `value` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL CHECK (json_valid(`value`)),
  `updated_by` bigint(20) unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `system_settings_key_unique` (`key`),
  KEY `system_settings_updated_by_foreign` (`updated_by`),
  CONSTRAINT `system_settings_updated_by_foreign` FOREIGN KEY (`updated_by`) REFERENCES `admins` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
```

## Notification and reminder workflows

Laravel DatabaseNotification accepts a UUID and a JSON-encoded TEXT payload. User and Admin both use Notifiable; the persisted model type and numeric ID together identify the recipient. Keep categories in data and use the type column for notification identity. Store minimal event and resource identifiers. Security notices are mandatory. Optional social, messaging, reminder, AI, creator, marketplace, subscription, moderation, appeal and system alerts follow applicable preferences. Authorize the recipient and linked resource on every read, and clean up polymorphic records on account deletion. Avoid reporter identity, private message bodies and secrets in notifications.

Reminders start disabled. Store local wall time, IANA timezone, JSON schedule and UTC next_run_at. A daily schedule or selected weekdays uses Sunday 0 through Saturday 6. Recalculate on timezone or schedule changes and handle daylight-saving gaps and overlaps. Validate ownership and account/tracker status before delivery. Disabling invalidates the due time. Lock delivery and persist an idempotency record in the future scheduler. Last send time alone cannot prove delivery. Administrative reporting should show aggregate reminder activity.

## Moderation and review workflows

| Record | Proposed transitions | Policy to implement |
| --- | --- | --- |
| Report | pending → under_review → resolved or dismissed | Validate target access, reason and evidence. Set reviewer, priority and timestamps server-side. Detect duplicate open reports transactionally while permitting historical and independent reports. Resolution may occur without enforcement. |
| Action | active → expired or revoked | Validate action/target compatibility and record a reason and authenticated issuer. Evaluate starts_at and ends_at at request time. Record revoker, reversal time and reason. Preserve the original decision. |
| Appeal | pending → under_review → approved, rejected or withdrawn | One appeal per affected user and action. Verify eligibility and provide restricted authenticated appeal access for suspended users. Prefer independent review. Commit approval, applicable reversal and audit together. |

Allowlisted targets are user, tracker, entry, post, comment, message, creator_profile, product and product_version. Resolve aliases on the server. Restrict evidence access to authorized reviewers, audit sensitive reads, minimize private excerpts and attachment metadata, and expire evidence according to retention policy. Validate target existence, ownership and evidence media references in the application. Reports can carry low, normal, high or urgent priority. Restrict minor-safety evidence and preserve the reporter's privacy.

Warnings, account suspension or ban, and posting or messaging restrictions target regular users. A warning is historical and does not impose ongoing denial. Content removal applies only to eligible content. Creator suspension, product suspension and version withdrawal target their own resource types. Reconcile user account status, post removal, Creator status, product suspension and version withdrawal with active decisions. Trackers and entries retain personal progress state; active actions may restrict access. Comment/message soft deletion controls ordinary removal. Check restrictions across direct reads, search, feeds, shared previews and file downloads. Revoke sessions for suspended or banned accounts. Reversing one action must reevaluate all others and preserve legitimate purchase entitlements.

### Proposed administrative authorization

| Capability | Admin | Super Admin |
|---|---|---|
| Review ordinary reports | Yes | Yes |
| Dismiss reports | Yes | Yes |
| Issue authorized warnings | Yes | Yes |
| Issue permitted temporary suspensions | Yes | Yes |
| Permanently ban accounts | No | Yes |
| Review eligible appeals | Yes | Yes |
| Revoke ordinary moderation actions | According to policy | Yes |
| Reverse permanent bans | No | Yes |
| Manage administrators | No | Yes |
| Change global system settings | No | Yes |
| View global audit history | No | Yes |
| View security events | Restricted | Authorized |
| Delete audit records | No | No |
| Disable mandatory security | No | No |

Enforce permissions server-side, check conflicts of interest and require recent reauthentication for permanent bans and other critical operations. Escalate review when an independent reviewer is unavailable. Administrative identities are outside the user/content enforcement target list.

## Audit and global configuration

AuditLog uses occurred_at, JSON before/after arrays and an optional Admin actor. Keep business audit events append-only in ordinary workflows, record allowlisted changes, reasons and request correlation, and write decision and audit records atomically. Record authentication events in security_events. Protect private evidence and avoid session payloads, tokens, private messages or credentials. Define retention and access policies before exposing read-only audit history.

SystemSetting stores typed JSON values under unique keys and references the last administrative updater. Proposed registry examples follow; initial values belong to Prompt 08.

| Key | Example value | Purpose |
|---|---|---|
| platform.name | "Taqaddomi" | Platform identity |
| registration.enabled | true | Registration availability |
| features.ai.enabled | true | AI feature availability |
| features.marketplace.enabled | true | Marketplace availability |
| features.creators.enabled | true | Creator feature availability |
| features.messaging.enabled | true | Messaging availability |
| commerce.demo_enabled | true | Demo commerce availability |
| ai.provider | "gemini" | Configured provider identifier |
| ai.requests_enabled | true | AI processing switch |
| moderation.reports_enabled | true | Report submission availability |
| moderation.appeals_enabled | true | Appeal availability |
| dashboard.timezone | "Asia/Amman" | Reporting timezone |
| dashboard.week_start | "sunday" | Reporting week start |
| maintenance.user_app_enabled | false | User-facing maintenance flag |
| media.max_image_size_mb | 10 | Proposed image upload limit |
| media.max_video_size_mb | 50 | Proposed video upload limit |

Validate each key and value, enforce numeric ranges and IANA timezone membership, audit changes and invalidate cached settings after commit. Keep plan entitlements in plans, per-user preferences in user_settings and secrets in protected environment configuration. Protect mandatory TOTP, minor privacy, minimum age, Super Admin uniqueness, demo-only commerce, security notifications, audit logging and access to safety mechanisms from runtime overrides.

## Verification and outstanding work

- Started with 52 tables and 58 applied migrations on Laravel 12.74.0. Reconciled the previous five prompts, including tracker/media, messaging and commerce constraints. Reviewed both reference PDFs and prior backend reports. Verified a locally encrypted pre-upgrade backup. Ran branch/status, route list, migration status, SQL preview, migration apply and post-run status. Used intl-enabled database/table inspection and SHOW CREATE TABLE.
- The five new migrations applied in batch 16. Development now has 57 tables, including all 54 P0 tables and three framework internals. All 63 migration names were applied. A new disposable schema produced matching definitions for every table, including keys, indexes, generated and CHECK constraints. See the [full inventory](00-database-overview.md).
- Two real Notifiable models with the same numeric ID retrieved separate notifications. UUIDs and JSON casts worked. Marking the admin notification read left the user's unread. Verified reminder times, schedules, disabled default, invalid references and cascade on tracker deletion.
- Verified report defaults, evidence, reviewer and reporter foreign keys, proactive/permanent and report-linked/temporary actions, appeal uniqueness, restriction against deleting an appealed decision, and survival of revocation/review history after reporter or reviewer deletion.
- Existing AuditLog and SystemSetting models round-tripped JSON, resolved their Admin relationships and survived reviewer deletion. Duplicate setting keys and invalid updater IDs failed. Verified queue push, reservation and acknowledgement plus database cache read/write and competing lock acquisition. Inspected jobs, failed_jobs, cache and cache_locks.
- Applied the full chain in an explicitly selected disposable MariaDB schema. Rolled back only the five new migrations with populated fixtures and reapplied them. The existing Laravel suite passed five tests with 14 assertions. HTTP health and CSRF returned 200. Admin identity returned 401 before login. Fixture password login required TOTP; verification and authenticated identity returned 200. Owner-device login remains manual. The isolated schema was removed.
- Tests used MariaDB 10.4.32 and PHP 8.5.11. Production MySQL and the PHP 8.4 target require separate execution. Notification delivery, scheduler locking and idempotency, authorized evidence access, duplicate report detection, restrictions and expirations, appeal authorization and transactions, settings validation, audit services and dashboard KPIs remain application work.

## Prompt 13 account moderation additions

The additive migration `2026_12_05_130000_add_user_moderation_security` adds nullable `moderation_actions.issuer_role` to preserve the issuing authority. Existing moderation records remain readable. It adds `user_moderation_requests` with a composite key of `admin_id`, `user_id`, and hashed idempotency key. Each receipt stores a request fingerprint and the safe mutation response. Foreign keys clean up receipts when either account is deleted. The request ledger stores no credentials, report evidence, or user-submitted reasons.

The account lock serializes changes to restrictions. Expiry uses ordered batches by end time and ID. MariaDB EXPLAIN used a range on the existing status and end-time index for the first batch. Account history used the target-type, target-ID and status index. See the [administrative user API guide](../admin/02-users-management.md).
# Prompt 16 additive content moderation receipts

`2026_12_05_160000_create_content_moderation_requests.php` adds actor/target-scoped hashed idempotency keys, request fingerprints and safe action-reference responses. The primary key spans admin ID, target type, target ID and key hash. Targets are polymorphic tracker/entry IDs; administrator ownership uses an FK. Existing `moderation_actions` stores reversible `restrict_distribution` actions and remains the sole restriction history. No owner progress, lifecycle or visibility columns are changed. Apply the additive migration before deploying the APIs. See [tracker/entry management](../admin/05-trackers-entries-management.md).

## Prompt 18 current assignment and escalation

`2026_12_06_180000_add_report_workflow_assignment.php` adds nullable current `assigned_to_admin_id`, `assigned_by_admin_id`, `assigned_at`, `escalated_by_admin_id`, `escalated_at`, and `escalation_reason` to reports. Administrator FKs null on deletion. `reports_assignment_status` indexes current reviewer and status. The existing status/priority index remains suitable for the measured small-fixture escalation/status plan; no additional escalation index was retained.

Historical `reviewed_by`/`reviewed_at` semantics are preserved with no inferred assignment backfill. Claiming/reassignment now controls exact-target inspection in the previous moderation APIs as well. Durable workflow history uses existing `audit_logs` scoped to `target_type=report`; existing `content_moderation_requests` handles workflow receipts using target type `report`. No duplicate events or receipt table was introduced. Original reports/evidence/actions remain intact. Apply the additive migration to the explicitly selected deployment database before deploying Prompt 18 APIs. Only isolated databases were migrated during verification. See [reports and moderation guide](../admin/07-reports-moderation-management.md).

## Prompt 19 account appeal assignment

`2026_12_06_190000_add_account_appeal_assignment.php` adds nullable current assignment and escalation fields to `account_appeals`, with null-on-delete administrator FKs and `appeals_assignment_status` (reviewer/status). Historical reviewer fields and owner/action uniqueness remain unchanged; no automatic assignment backfill occurs. Upgrade, historical-row preservation, FK/uniqueness enforcement, rollback and reapplication were verified on isolated SQLite and MariaDB. Appeal events reuse `audit_logs` with target type `account_appeal`; receipts reuse `content_moderation_requests` with target type `appeal`. Apply the migration to the intended database before deployment. See [appeals guide](../admin/08-account-appeals-management.md).

## Prompt 21 distribution restrictions

Prompt 21 extends only `ModerationAction` with the explicit `book` morph alias, reusing reversible `restrict_distribution` rows for authored-book distribution restrictions. `Report` keeps its existing target allowlist; this does not enable book reports, source-tracker evidence access or generic report-driven book reversal. Book/product reversal remains in the authorized marketplace service and preserves generation/export/publication intent, historical editions and purchases. Marketplace receipts reuse `content_moderation_requests` with actor-bound `market_book`, `market_product`, `market_version` and `market_purchase` scopes. Sensitive inspections and decisions use existing audit history. See [books and marketplace management](../admin/10-books-marketplace-management.md) for exact review-context and authority rules.
