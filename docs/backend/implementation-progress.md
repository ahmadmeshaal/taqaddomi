# Backend implementation progress

Status records work against each implementation prompt. Existing functionality may inform a later prompt's assessment once its requirements are supplied.

Follow the root [AGENTS.md](../../AGENTS.md) and [development workflow](../development-workflow.md) for context use and verification selection. The documentation-only workflow update preserved prior feature results without rerunning application regression. Each feature's actual verification and unresolved limitations are recorded below.

| State | Meaning |
| --- | --- |
| `NOT_STARTED` | Work against the prompt has yet to begin. |
| `IN_PROGRESS` | Inspection or implementation is underway. |
| `IMPLEMENTED` | The requested implementation is in place and awaits verification. |
| `TESTED` | The implementation has recorded verification evidence. |
| `BLOCKED` | A required dependency prevents progress. |

| Prompt | Status | Scope or evidence |
| --- | --- | --- |
| 01 | `TESTED` | Backend foundation. Five Laravel tests, 14 assertions, and local HTTP and MariaDB verification. See [foundation report](01-foundation.md). |
| 02 | `TESTED` | Accounts, Authentication and Security schema. Eleven Group A tables verified on MariaDB, with isolated constraint and admin HTTP regression checks. See [schema report](database/01-accounts-security.md). |
| 03 | `TESTED` | Tracking, entries, and media schema. Ten Group B tables and three Group A media foreign keys verified on MariaDB, with isolated constraint and admin HTTP regression checks. See [schema report](database/02-tracking-media.md). |
| 04 | `TESTED` | Eight social and three messaging tables, the deferred read marker, isolated MariaDB rollback and admin HTTP regression verified. See [schema report](database/03-social-messaging.md). |
| 05 | `TESTED` | Two AI and nine Creator and commerce tables verified on MariaDB, including version retention, decimal precision, rollback and admin authentication. See [schema report](database/04-ai-commerce.md). |
| 06 | `TESTED` | Five moderation and notification tables, existing audit/settings models, database queue/cache, migration reversibility and administrative authentication verified. See the [verification report](database/05-moderation-system.md) and [54-table P0 inventory](database/00-database-overview.md). |
| 07 | `TESTED` | 39 domain models with isolated Eloquent and authentication verification. See [model reference](02-models-relationships.md). |
| 08 | `TESTED` | Core defaults, 29 factories, isolated small/standard demo data, integrity checks and authentication regression verified. See [fixture guide and counts](03-factories-seeders.md). |
| 09 | `TESTED` | See the [root implementation progress log](../../implementation-progress.md). |
| 10 | `TESTED` | See the [root implementation progress log](../../implementation-progress.md). |
| 11 | `TESTED` | See the [root implementation progress log](../../implementation-progress.md). |
| 12 | `TESTED` | See the [root implementation progress log](../../implementation-progress.md#prompt-12--dashboard-overview-and-analytics). |
| 13 | `TESTED` | See the [root implementation progress log](../../implementation-progress.md#prompt-13--administrative-users-management). |
| 14 | `TESTED` | See the [administrator management guide](admin/03-administrators-management.md). Remote recovery is explicitly closed until independent recipient identity verification is available. |
| 15 | `TESTED` | Fourteen taxonomy APIs; MariaDB 153 passed/2,097 assertions; SQLite 142 passed/11 skips. See [taxonomy guide](admin/04-categories-tags-management.md). |
| 16 | `TESTED` | Sixteen tracker/entry moderation APIs; MariaDB 164 passed/2,251 assertions; SQLite 152 passed/12 engine-specific skips. See [guide](admin/05-trackers-entries-management.md). |
| 17 | `TESTED` | Sixteen social management APIs; MariaDB 176 passed/2,450 assertions; SQLite 163 passed/13 engine-specific skips. See [guide](admin/06-posts-comments-management.md). |
| 18 | `TESTED` | Twenty report/moderation APIs; MariaDB 193 passed/2,785 assertions; SQLite 179 passed/14 justified skips/2,418 assertions. Migration upgrade/rollback preservation verified on both engines. See [guide](admin/07-reports-moderation-management.md). |
| 19 | `TESTED` | Eleven account-appeal APIs; distinct targeted SQLite 57 passed/one InnoDB skip/998 assertions, MariaDB 58 passed/1,018 assertions. Migration/history preservation and actual service races verified. Full regression deferred to Prompt 21. See [guide](admin/08-account-appeals-management.md). |
| 20 | `TESTED` | Fifteen creator/application APIs; distinct targeted SQLite 62 passed/one InnoDB skip/1,167 assertions, MariaDB 63 passed/1,184 assertions. Eligibility, migration preservation and actual service concurrency verified. Full regression due at Prompt 21. See [guide](admin/09-creators-management.md). |
| 21 | `TESTED` | Twenty-two books/marketplace APIs, immutable edition/purchase snapshots, private review context, creator eligibility, reversible restrictions, decimal-safe demo values and proof-protected revocation. Final complete SQLite: 222 passed/17 engine skips/3,279 assertions; isolated MariaDB: 239 passed/0 failed or skipped/3,709 assertions. Initial fixture leaks were fixed and regression repeated. See [guide](admin/10-books-marketplace-management.md). |
| 22 | `TESTED` | Fifteen plan/subscription APIs and reusable feature entitlement resolution. Immutable new grant terms, guarded Free fallback, single-use proofs and overlap protection. Distinct targeted SQLite 63 passed/one InnoDB skip/1,211 assertions; MariaDB 64 passed/0 failed or skipped/1,230 assertions. Full regression not repeated; next scheduled at Prompt 24. See [guide](admin/11-plans-subscriptions-management.md). |
| 23 | `TESTED` | Twelve AI management APIs; safe analytics/configuration, shared revisions and frozen-term quota observations. Distinct targeted SQLite 52 passed/one InnoDB skip/1,017 assertions; MariaDB 53 passed/0 failed or skipped/1,036 assertions. No migration/full regression; no live calls, consumption or invented Journey to Book quota. See [guide](admin/12-ai-management.md). |
| 24 | `TESTED` | Ten notification, broadcast and reminder monitoring APIs; additive broadcast/receipt migration. Targeted SQLite 12 passed/one InnoDB skip/215 assertions; MariaDB 13 passed/220 assertions. Full regression deferred to Prompt 31. See [guide](admin/13-notifications-management.md). |
| 25 | `TESTED` | Eight read-only audit, event and security-policy APIs; no migration or editable security setting. Targeted SQLite and MariaDB each passed 14 tests/304 assertions. Full regression deferred to Prompt 31. See [guide](admin/14-audit-security-management.md). |
| 26 | `TESTED` | Seven settings and status endpoints. Reporting timezone is editable with a revision and mandatory audit. SQLite 52 passed and one InnoDB skip. MariaDB 53 passed across targeted runs. No migration. See [guide](admin/15-system-settings-management.md). |
| 27 | `NOT_STARTED` | |
| 28 | `NOT_STARTED` | |
| 29 | `NOT_STARTED` | |
| 30 | `NOT_STARTED` | |
| 31 | `NOT_STARTED` | |
