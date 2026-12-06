# Administrative notifications and broadcasts

Prompt 24 adds ten Super Admin APIs under `/api/v1/admin`. The fixed 70-permission catalog is unchanged. `notifications.view` protects all reads, `notifications.broadcast` protects preview and creation, and `notifications.manage` protects cancellation. Authentication, mandatory TOTP, CSRF, and the normal admin session controls apply. Creation and cancellation also consume fresh single-use reauthentication.

| Method | Path | Result |
|---|---|---|
| GET | `/notifications` | Paginated metadata; filters: `type`, `read=read\|unread`, `recipient_id`, `from`, `to` |
| GET | `/notifications/statistics` | Retained, read, unread, broadcast and type counts; created-today count |
| GET | `/notifications/{uuid}` | Authorized metadata only |
| GET | `/notifications/broadcasts` | Paginated lifecycle summaries; optional `status`, `from`, `to` |
| GET | `/notifications/broadcasts/{id}` | Lifecycle summary and receipt counts |
| POST | `/notifications/broadcasts/preview` | Aggregate eligible recipient count |
| POST | `/notifications/broadcasts` | Confirmed, idempotent queued broadcast; HTTP 202 |
| POST | `/notifications/broadcasts/{id}/cancel` | Stop remaining work where possible |
| GET | `/reminders` | Paginated safe metadata; optional `active`, `user_id`, `from`, `to` |
| GET | `/reminders/statistics` | Active, inactive, due, upcoming, recorded-sent and schedule-type counts |

Lists accept `page` and `per_page` (1–100). Dates use `Y-m-d` and bound the creation period. Standard `{success,data}` JSON and private no-store response handling apply. Unknown query/body keys are rejected. The notification endpoints never expose raw `notifications.data`; notification types are mapped to safe labels. Reminder results omit tracker titles, schedules, message bodies and user preferences. `last_sent_at` is a stored execution timestamp, not proof of display or external delivery. No scheduling engine or personal schedule changes are introduced.

## Broadcast lifecycle and safety

Preview and creation accept `audience`, `title` (3–120 characters), and `body` (10–1000 characters). Creation additionally requires `confirm: true`, a fresh reauthentication, and an `Idempotency-Key` header of 8–128 allowed characters. HTML angle brackets, URLs, script/data schemes and control characters are rejected. The server allowlist is `regular_users`, `adult_users`, `creators`, `premium_subscribers`. Both regular and adult audiences conservatively require verified adult accounts in good standing. Creator eligibility reuses the active approved profile resolver. Premium eligibility reuses effective, valid subscription snapshots. An explicit `system_broadcasts: false` notification preference opts out. Administrators are never recipients.

Audience membership is evaluated again during delivery, not frozen at creation. Preview is an estimate, and newly eligible users may be included while a broadcast remains in progress. A bounded job processes at most 100 candidate users per transaction, then dispatches the next job after commit. Each recipient is locked and checked again. Database notification and unique `(broadcast_id,user_id)` receipt commit atomically, preventing retry duplicates. Receipt `delivered` means stored in the database, not viewed. Status reads report actual delivered, skipped and failed receipt counts; no external delivery or engagement rates are claimed. A job failure marks the broadcast failed after queue retries.

Cancellation takes the broadcast row lock and marks it cancelled in the mandatory audit transaction. Later queued jobs exit without sending. Notifications already stored cannot be recalled. `pending`, `processing`, `completed`, `cancelled` and `failed` are lifecycle states. Create and cancel audits contain safe metadata only; title and body are kept in the protected broadcast row. The actor-bound idempotency receipt rejects conflicting payloads and still requires a new proof for retries.

## Deployment and verification

Apply additive migration `2026_12_06_240000_create_admin_broadcasts.php` before enabling routes. It creates broadcast lifecycle and recipient receipt tables with uniqueness constraints. Run the configured database queue worker in deployment; synchronous queue mode is suitable only for isolated tests. No email, SMS or push provider is called. Existing notifications and reminders are not rewritten.

Targeted SQLite verification: 12 passed, one justified InnoDB-only skip, 215 assertions. Isolated MariaDB 10.4.32: 13 passed, 220 assertions, including independent-connection cancellation/delivery contention. No failures or errors. Full regression is scheduled for Prompt 31 under the updated [workflow](../../development-workflow.md). Independent PHP 8.4/MySQL and existing external integration limitations remain unresolved.
