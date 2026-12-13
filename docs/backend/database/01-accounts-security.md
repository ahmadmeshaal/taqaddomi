# Group A · Accounts, Authentication and Security

Prompt 02 defines the 11 Group A tables in the 54-table P0 target. The Master Project Checkpoint and Product Definition provided the baseline. The newer Prompt 02 decisions govern account separation, defaults, and the physical schema. Audit logs and system settings belong to Group G.

## Physical conventions

MariaDB 10.4.32 uses InnoDB and `utf8mb4_unicode_ci` for these tables. `BIGINT UNSIGNED AUTO_INCREMENT` is written in full for each numeric primary key. A dash under Default means callers supply the value, except generated and auto-increment columns. Date and time values use UTC. `created_at` and `updated_at` are individually nullable `TIMESTAMP` columns with `NULL` defaults. MariaDB represents `JSON` as `LONGTEXT` with a JSON validity check. Email and username uniqueness use the schema collation. The account workflows must normalize input before writing it.

## A01 · users

Regular user accounts, including users who later gain Creator eligibility.

| Column | Type | Nullable | Default / key |
| --- | --- | --- | --- |
| `id` | BIGINT UNSIGNED AUTO_INCREMENT | No | PK |
| `full_name` | VARCHAR(80) | No | — |
| `username` | VARCHAR(24) | No | Unique |
| `email` | VARCHAR(254) | No | Unique |
| `password` | VARCHAR(255) | Yes | NULL |
| `date_of_birth` | DATE | No | — |
| `email_verified_at` | TIMESTAMP | Yes | NULL |
| `remember_token` | VARCHAR(100) | Yes | NULL |
| `account_status` | VARCHAR(30) | No | `active` |
| `account_visibility` | VARCHAR(20) | No | `private` |
| `bio` | VARCHAR(300) | Yes | NULL |
| `occupation` | VARCHAR(80) | Yes | NULL |
| `country` | VARCHAR(80) | Yes | NULL |
| `city` | VARCHAR(100) | Yes | NULL |
| `external_links` | JSON | Yes | NULL |
| `profile_preferences` | JSON | Yes | NULL |
| `avatar_media_id` | BIGINT UNSIGNED | Yes | NULL, media FK deferred |
| `cover_media_id` | BIGINT UNSIGNED | Yes | NULL, media FK deferred |
| `pending_email` | VARCHAR(254) | Yes | NULL |
| `verification_token_hash` | CHAR(64) | Yes | NULL |
| `verification_expires_at` | DATETIME | Yes | NULL |
| `verification_purpose` | VARCHAR(30) | Yes | NULL |
| `username_changed_at` | DATETIME | Yes | NULL |
| `terms_version` | VARCHAR(30) | Yes | NULL |
| `terms_accepted_at` | DATETIME | Yes | NULL |
| `privacy_policy_version` | VARCHAR(30) | Yes | NULL |
| `privacy_acknowledged_at` | DATETIME | Yes | NULL |
| `deactivated_at` | DATETIME | Yes | NULL |
| `deletion_requested_at` | DATETIME | Yes | NULL |
| `created_at`, `updated_at` | TIMESTAMP | Yes | NULL |

Indexes are `(account_status, account_visibility)`, `(account_visibility)`, and `(created_at)`, alongside the username and email unique keys. The first column of the existing composite covers status-only lookups. The existing UTC-compatible `email_verified_at` and fixed-length verification hash were preserved.

Application values for status are `active`, `suspended`, `banned`, `deactivated`, and `pending_deletion`. Visibility values are `private` and `public`. The registration and privacy workflows will enforce minimum age 13, a 2–80 character name, a 3–24 character lowercase ASCII username using letters, digits, periods, or underscores, and private visibility for minors aged 13–17 and unverified users. Public resources must omit birth dates and authentication fields. Set and check the verification purpose with the token hash and expiry. Controlled deletion and Creator eligibility belong to later application work.

Prompt 13 adds `users.auth_version` as a non-null unsigned integer with default 1. Suspension and ban increment this regular-user generation while revoking the target's regular sessions, Sanctum tokens, and remembered authentication. Protected regular-user routes can compare their web session generation through `user.access`. Administrative credential generations remain in `admins`.

## A02 · admins

Administrative accounts, authenticated by a separate provider.

| Column | Type | Nullable | Default / key |
| --- | --- | --- | --- |
| `id` | BIGINT UNSIGNED AUTO_INCREMENT | No | PK |
| `full_name` | VARCHAR(80) | No | — |
| `username` | VARCHAR(24) | No | Unique |
| `email` | VARCHAR(254) | No | Unique |
| `password` | VARCHAR(255) | No | Password hash |
| `role` | ENUM('admin','super_admin') | No | `admin` |
| `is_active` | BOOLEAN | No | `true` |
| `last_login_at` | TIMESTAMP | Yes | NULL |
| `super_admin_slot` | TINYINT UNSIGNED | Yes | Generated, unique |
| `created_at`, `updated_at` | TIMESTAMP | Yes | NULL |

The existing virtual expression `CASE WHEN role = 'super_admin' THEN 1 ELSE NULL END` allows multiple ordinary administrators and at most one Super Admin. Index `(role, is_active)` supports role/status filters. The existing UTC-compatible `last_login_at` was preserved. The secure creation command provisions a Super Admin. Application authorization must prevent ordinary deletion, deactivation, and demotion and keep personal tracking and commerce exclusive to regular accounts. Administrative 2FA is mandatory. Admins have no Remember Me column or public registration.

## A03 · user_identities

| Column | Type | Nullable | Default / key |
| --- | --- | --- | --- |
| `id` | BIGINT UNSIGNED AUTO_INCREMENT | No | PK |
| `user_id` | BIGINT UNSIGNED | No | FK → `users.id`, CASCADE |
| `provider` | VARCHAR(30) | No | — |
| `provider_user_id` | VARCHAR(255) | No | — |
| `provider_email` | VARCHAR(254) | Yes | NULL |
| `created_at`, `updated_at` | TIMESTAMP | Yes | NULL |

Unique keys are `(provider, provider_user_id)` and `(user_id, provider)`. The latter covers the FK index. Google is the initial provider. Linking will require verified ownership. Matching email alone is insufficient. Provider access and refresh tokens are outside this schema.

## A04 · user_settings

| Column | Type | Nullable | Default / key |
| --- | --- | --- | --- |
| `id` | BIGINT UNSIGNED AUTO_INCREMENT | No | PK |
| `user_id` | BIGINT UNSIGNED | No | Unique, FK → `users.id`, CASCADE |
| `locale` | VARCHAR(10) | No | `ar` |
| `theme` | VARCHAR(10) | No | `system` |
| `timezone` | VARCHAR(64) | No | `Asia/Amman` |
| `messaging_privacy` | VARCHAR(30) | No | `nobody` |
| `notification_preferences` | JSON | No | Application supplies value |
| `ai_consent_at` | DATETIME | Yes | NULL |
| `onboarding_state` | JSON | No | Application supplies value |
| `created_at`, `updated_at` | TIMESTAMP | Yes | NULL |

Application values are locales `ar` and `en`, themes `light`, `dark`, and `system`, and messaging privacy `everyone`, `followers`, and `nobody`. Age-based restrictions override the messaging preference. Validate IANA timezones and require consent before using private data for AI. Account creation will initialize the required JSON. The initial notification settings set social, messages, and security to true and reminders and marketing to false. Security notifications are mandatory. Initial onboarding state is `{"current_step":0,"completed":false,"skipped":false,"dismissed":false}`.

## A05 · sessions

| Column | Type | Nullable | Default / key |
| --- | --- | --- | --- |
| `id` | VARCHAR(255) | No | PK |
| `user_id` | BIGINT UNSIGNED | Yes | NULL, FK → `users.id`, CASCADE |
| `ip_address` | VARCHAR(45) | Yes | NULL |
| `user_agent` | TEXT | Yes | NULL |
| `payload` | LONGTEXT | No | — |
| `last_activity` | INT UNSIGNED | No | Unix timestamp |
| `authenticated_at` | DATETIME | Yes | NULL |
| `expires_at` | DATETIME | Yes | NULL |
| `auth_context` | VARCHAR(20) | Yes | NULL |

Indexes are `(user_id)`, `(last_activity)`, and `(expires_at)`. The existing user ID index supports the new FK. The `web` guard and `users` provider use this table. The standard Laravel handler permits guest rows and writes the ordinary session columns. A later workflow will populate the new authentication fields and enforce the seven-day absolute limit, with up to 30 days for Remember Me under the approved policy. The local idle timeout is 24 hours.

## A06 · admin_sessions

| Column | Type | Nullable | Default / key |
| --- | --- | --- | --- |
| `id` | VARCHAR(255) | No | PK |
| `user_id` | BIGINT UNSIGNED | Yes | NULL, FK → `admins.id`, CASCADE |
| `ip_address` | VARCHAR(45) | Yes | NULL |
| `user_agent` | TEXT | Yes | NULL |
| `payload` | LONGTEXT | No | — |
| `last_activity` | INT UNSIGNED | No | Unix timestamp |
| `authenticated_at` | DATETIME | Yes | NULL |
| `expires_at` | DATETIME | Yes | NULL |
| `session_ref` | VARCHAR(64) | Yes | NULL, unique |
| `auth_version` | INT UNSIGNED | Yes | NULL, credential generation |
| `reauthenticated_at` | BIGINT UNSIGNED | Yes | NULL, Unix timestamp |
| `revoked_at` | BIGINT UNSIGNED | Yes | NULL, Unix timestamp |

Indexes cover `(user_id)` through the FK, `(last_activity)`, and `(expires_at)`. Keep the `user_id` spelling for Laravel's session handler. The `admin` guard uses the `admins` provider and the `taqaddomi_admin_session` cookie scoped to `/api/v1/admin`. The existing flow uses encrypted session payloads, a 30-minute idle timeout, an eight-hour absolute timeout stored in the payload, and Remember Me disabled. A password-verified session is pending until successful TOTP or recovery-code verification. Prompt 11 adds an owner/activity index and persists authentication timestamps, an opaque reference, and the credential generation. Revocation clears the payload and marks the row. The session handler excludes revoked rows from reads and writes. The migration preserves pre-existing rows, and metadata is populated after their next valid administrative request. See the [session security guide](../auth/03-admin-authorization-security.md).

## A07 · password_reset_tokens

| Column | Type | Nullable | Default / key |
| --- | --- | --- | --- |
| `email` | VARCHAR(255) | No | PK |
| `token` | VARCHAR(255) | No | Broker-generated hash |
| `created_at` | TIMESTAMP | Yes | NULL |

The existing Laravel broker uses 60 minutes for expiration and 60 seconds for request throttling. No FK or administrative broker applies. The authentication layer still needs generic responses, the five-per-hour and ten-per-day limits, single-use redemption, and revocation of sessions and Remember Me upon password reset without automatic login.

## A08 · admin_two_factor

| Column | Type | Nullable | Default / key |
| --- | --- | --- | --- |
| `id` | BIGINT UNSIGNED AUTO_INCREMENT | No | PK |
| `admin_id` | BIGINT UNSIGNED | No | Unique, FK → `admins.id`, CASCADE |
| `encrypted_secret` | TEXT | No | Encrypted by model cast |
| `recovery_code_hashes` | JSON | No | Serialized array |
| `confirmed_at` | DATETIME | Yes | NULL |
| `last_used_time_step` | BIGINT UNSIGNED | Yes | NULL |
| `created_at`, `updated_at` | TIMESTAMP | Yes | NULL |

The existing code uses six-digit, 30-second TOTP. The setup command generates ten recovery codes and stores individually hashed values. Transactional verification uses row locks, advances the accepted TOTP time step, and consumes recovery codes. The schema enforces at most one enrollment per administrator. The migrations preserve the encryption key and enrollment. Model serialization excludes the secret and recovery-code hashes.

## A09 · security_events

| Column | Type | Nullable | Default / key |
| --- | --- | --- | --- |
| `id` | BIGINT UNSIGNED AUTO_INCREMENT | No | PK |
| `user_id` | BIGINT UNSIGNED | Yes | NULL, FK → `users.id`, SET NULL |
| `admin_id` | BIGINT UNSIGNED | Yes | NULL, FK → `admins.id`, SET NULL |
| `event_type` | VARCHAR(50) | No | — |
| `ip_address` | VARCHAR(45) | Yes | NULL |
| `user_agent` | TEXT | Yes | NULL |
| `metadata` | JSON | Yes | NULL |
| `occurred_at` | DATETIME | No | UTC event time |

Indexes are `(event_type, occurred_at)`, `(user_id, occurred_at)`, `(admin_id, occurred_at)`, and `(occurred_at)`. Events remain after account deletion. There are no Eloquent lifecycle timestamps. Each event represents a user, an admin, or an unidentified actor. This prompt uses the permitted application-validation approach for the mutually exclusive actor rule, so the database currently permits both references independently. The existing admin login flow writes only the admin reference. Future event writers must enforce the rule and exclude secrets from metadata. Append-only API behavior and 90-day retention cleanup remain application work. Existing events include `admin_login_success` and `admin_2fa_failed`; the application will manage the event catalog.

## A10 · data_exports

| Column | Type | Nullable | Default / key |
| --- | --- | --- | --- |
| `id` | BIGINT UNSIGNED AUTO_INCREMENT | No | PK |
| `user_id` | BIGINT UNSIGNED | No | FK → `users.id`, CASCADE |
| `status` | VARCHAR(20) | No | `pending` |
| `file_media_id` | BIGINT UNSIGNED | Yes | NULL, media FK deferred |
| `expires_at` | DATETIME | Yes | NULL |
| `completed_at` | DATETIME | Yes | NULL |
| `created_at`, `updated_at` | TIMESTAMP | Yes | NULL |

Indexes are `(user_id, created_at)`, `(status, created_at)`, and `(expires_at)`. Statuses are `pending`, `processing`, `completed`, `failed`, and `expired`. Future work handles recent reauthentication, free asynchronous generation, private ZIP storage, ownership checks, seven-day expiry from completion, and cleanup.

## A11 · username_registry

| Column | Type | Nullable | Default / key |
| --- | --- | --- | --- |
| `username` | VARCHAR(24) | No | PK |
| `user_id` | BIGINT UNSIGNED | Yes | NULL, FK → `users.id`, SET NULL |
| `status` | VARCHAR(20) | No | — |
| `reserved_until` | DATETIME | Yes | NULL |
| `created_at`, `updated_at` | TIMESTAMP | Yes | NULL |

Indexes are `(user_id)` through the FK and `(status, reserved_until)`. Statuses are `active`, `reserved`, and `blocked`. Later account workflows must transact user and registry changes together, enforce a 30-day username change cooldown and a 90-day reservation, and explicitly handle account deletion and reservation expiry. The proposed blocked names are `admin`, `administrator`, `super_admin`, `root`, `support`, `taqaddomi`, `system`, `api`, `login`, `register`, `settings`, and `dashboard`. Finalize and seed the list in the later account work.

The data migration checks for collisions after normalization, canonicalizes usernames to lowercase with surrounding spaces removed, and inserts missing active claims in one transaction. It accepts an identical active claim and fails on conflicting, reserved, or blocked records. A failure rolls back earlier changes in that run. It updates only the username on legacy user rows. Rolling back the data migration alone keeps the normalized usernames and ownership records. The development database contained zero regular users, so the applied backfill created zero claims. Conflicts, preservation, and repeated execution were exercised with fixtures.

## Relationships

```mermaid
erDiagram
    users ||--o{ user_identities : "CASCADE"
    users ||--o| user_settings : "CASCADE"
    users o|--o{ sessions : "CASCADE"
    users o|--o{ security_events : "SET NULL"
    users ||--o{ data_exports : "CASCADE"
    users o|--o{ username_registry : "SET NULL"
    admins o|--o{ admin_sessions : "CASCADE"
    admins ||--o| admin_two_factor : "CASCADE"
    admins o|--o{ security_events : "SET NULL"
    media_assets o|..o{ users : "Prompt 03 avatar and cover"
    media_assets o|..o{ data_exports : "Prompt 03 export file"
```

Add `users.avatar_media_id`, `users.cover_media_id`, and `data_exports.file_media_id` foreign keys to `media_assets.id` with `ON DELETE SET NULL` in Prompt 03. All three nullable ID columns already exist. The password token table is standalone.

## Applied migrations

| Migration filename | Change |
| --- | --- |
| `2026_12_04_000001_add_account_verification_and_indexes_to_users_table.php` | Nullable verification purpose and two indexes |
| `2026_12_04_000002_index_admin_role_and_active_status.php` | Composite role/status index |
| `2026_12_04_000003_create_user_identities_table.php` | Provider identities |
| `2026_12_04_000004_create_user_settings_table.php` | One settings row per user |
| `2026_12_04_000005_extend_regular_sessions_table.php` | User FK, unsigned activity, and authentication metadata |
| `2026_12_04_000006_make_admin_session_last_activity_unsigned.php` | Unsigned admin activity |
| `2026_12_04_000007_create_password_reset_tokens_table.php` | Existing broker's token store |
| `2026_12_04_000008_index_security_event_occurrence.php` | Event time range index |
| `2026_12_04_000009_create_data_exports_table.php` | Export metadata |
| `2026_12_04_000010_create_username_registry_table.php` | Username claims and reservations |
| `2026_12_04_000011_backfill_username_registry.php` | Transactional reconciliation |

The initial schema contained 15 tables and 13 applied migrations. This batch created five tables and altered five in place. The existing TOTP table, previous migration files, and Group G tables were preserved. The deprecated assumptions that regular sessions lacked a user FK and the password reset table was absent describe the pre-batch schema.

## Verification

Reviewed SQL with `php artisan migrate --pretend`. The migration preflight found zero orphan regular sessions, negative activity values, normalized username duplicates, or security events with both actors. Created and round-trip verified a Windows user-encrypted logical backup outside the repository. After `php artisan migrate`, the development schema held all 11 Group A tables and 24 applied migrations. Before-and-after comparisons of existing row contents matched, including the sole Super Admin, encrypted TOTP enrollment, 23 regular sessions, eight admin sessions, and one security event.

Used `migrate:status`, `db:show --json`, `db:table <table> --json`, and schema metadata to inspect the applied structure. The Windows CLI required `php -d extension=intl artisan db:show` and `db:table` for these database inspection commands. The machine's PHP configuration was left as found.

A disposable MariaDB schema verified a clean install, an upgrade with legacy usernames and sessions, orphan and username conflict rejection, registry rollback and repeatability, unique and foreign-key constraints, nullable guest and pending sessions, cascades, event history, settings and account defaults, protected TOTP serialization, and Laravel broker token hashing. Rolling back the 11 new migrations on that schema restored the 13-entry baseline and kept the normalized usernames. The schema was removed after testing. `php artisan test` passed all five existing tests and 14 assertions.

HTTP regression in the disposable schema returned health 200, admin CSRF 200, unauthenticated `auth/me` 401, password login 200 with pending authentication, TOTP verification 200, and authenticated `auth/me` 200. A generated fixture was used for admin authentication. Verification with the owner's existing Super Admin remains with the owner. Runtime checks used PHP 8.5.11 and MariaDB 10.4.32. The MySQL production runtime and PHP 8.4 runtime were outside this verification.

## Prompt 14 additive administrator lifecycle schema

`2026_12_05_140000_create_admin_invitations.php` adds `admins.recovery_required` (false by default) and `admin_invitations`. Invitations contain ordinary administrator and issuer FKs, purpose, SHA-256 token hash, auth-version and recipient-email snapshots, expiry, consumption and revocation times. Unique token-hash and target-state indexes support lookup and account-locked reissue. Existing administrator passwords, roles, activation flags and confirmed TOTP records are preserved. See [administrator management](../admin/03-administrators-management.md).
