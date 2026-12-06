# Audit and security monitoring

Prompt 25 adds eight read-only Super Admin APIs under `/api/v1/admin`. The fixed 70-permission catalog is unchanged. All responses use the established `{success,data}` envelope and private no-store handling.

| Method | Path | Permission | Purpose |
|---|---|---|---|
| GET | `/audit-logs` | `audit_logs.view` | Paginated safe metadata |
| GET | `/audit-logs/statistics` | `audit_logs.view` | Recorded counts, categories and period trend |
| GET | `/audit-logs/{auditLog}` | `audit_logs.view` | Safe record metadata |
| GET | `/security-events` | `security_events.view` | Paginated safe metadata |
| GET | `/security-events/statistics` | `security_events.view` | Recorded failures, activity, distribution and trend |
| GET | `/security-events/{event}` | `security_events.view` | Safe event metadata |
| GET | `/security/overview` | both read permissions | Aggregate recorded audit and security counts |
| GET | `/security/settings` | `security.settings.manage` | Fixed non-secret policy summary |

Lists accept `page` and `per_page` (1–100). Audit filters include numeric `id`, `actor_id`, allowlisted `category`, `target_type`, `target_id`, UUID `request_id`, and allowlisted `sort_by=id|occurred_at` and `sort_direction=asc|desc`. Event filters include allowlisted `event_type`, `admin_id` and `user_id`. Both datasets use dashboard period filters (`period`, `granularity`, `from`, `to`); default period is the last 30 days in the configured dashboard timezone. Statistics describe retained records in the selected period, not confirmed attacks or real-time threat detection. Severity is not stored and is therefore unavailable as a filter or metric.

Audit projections select only ID, actor ID, recognized action/category, allowlisted target reference, valid UUID request correlation and occurrence time. Unknown action identifiers become `other`; unknown target types become `other`. Security-event projections select only ID, recognized event type, administrative/user numeric references and occurrence time. Unknown event types become `other`. Raw before/after data, reasons, security metadata, IP addresses, user agents, secrets and private content are never serialized. No inspection audit is generated for these metadata-only reads, avoiding recursive audit records. Existing audit logs and security events remain append-only through administrative APIs.

The settings endpoint reports mandatory TOTP, CSRF, single-use reauthentication and fixed session timeouts without exposing environment configuration. No safely editable security settings are approved in the current architecture, so `PATCH /security/settings` is intentionally absent (HTTP 405). No migration, retention cleanup, cache flush or environment change is required. Existing retention behavior is preserved; no new retention policy is invented. Existing `audit_logs.actor_id` is nullable with `nullOnDelete`, so historical rows whose actor was already physically deleted cannot recover that ID; inactive actors retain their ID.

Targeted SQLite and isolated MariaDB 10.4.32 each passed 14 tests with 304 assertions, no failures or skips. The batch covered new privacy, permission, filtering and analytics tests plus existing authorization, fresh-proof and dashboard module checks. The [development workflow](../../development-workflow.md) schedules full regression for Prompt 31. Independent PHP 8.4/MySQL and earlier external integration limitations remain unresolved.
