# System settings and platform configuration

All seven endpoints use the administrative session and require `system_settings.view`. Updating a setting also requires `system_settings.manage`, CSRF, and fresh single-use reauthentication. The existing catalog grants both permissions to Super Admin.

| Method | Path under `/api/v1/admin` | Result |
|---|---|---|
| GET | `/settings` | Registry items and current revision |
| GET | `/settings/groups` | Keys grouped by configuration area |
| GET | `/settings/history` | Safe transitions, actor IDs and timestamps. Accepts `page` and `per_page` up to 100. |
| GET | `/settings/{key}` | Registered setting, effective value, and revision |
| PATCH | `/settings/{key}` | Updated setting and revision |
| GET | `/system/status` | Admin API response, database probe, and configured queue mode |
| GET | `/system/capabilities` | Arabic and English support, reporting timezone and integration availability |

| Key | Access | Runtime behavior |
|---|---|---|
| `dashboard.timezone` | Editable | Existing dashboard and administrative analytics use the same IANA timezone and fall back to Asia/Amman. |
| `dashboard.week_start` | Read-only | Reporting weeks start Sunday. |
| `commerce.demo_enabled` | Read-only | The subscription module enables demo grants only for a persisted boolean true. |

Responses distinguish valid, invalid and missing persisted values from the effective value. The registry omits unintegrated seed flags and settings owned by the AI, subscription, notification and security modules. Reporting timezone changes leave user preferences and tracker timezones intact.

Send `{"value":"Europe/Paris","expected_revision":0}` using the current revision from GET. An unknown key returns 404, an invalid value or read-only key returns 422, and a stale revision returns 409. The revision row, setting and mandatory audit entry are updated in one transaction with the proof consumption. A request that repeats the current value consumes its proof without creating another transition.

The database probe checks the current connection. The queue mode reports configuration and worker status is unknown. The capabilities response reports demo grant availability separately from payments, AI execution and messaging runtime. No migration is required.

Targeted SQLite verification passed 52 tests with 1,067 assertions and one InnoDB-only skip. Isolated MariaDB passed 53 distinct tests with 1,075 assertions after rerunning the corrected two-session concurrency fixture. Full regression is scheduled for Prompt 31.
