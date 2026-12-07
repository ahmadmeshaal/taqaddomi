# D01 — Realistic demo scenarios

## D01.1 persistent Standard ready — 2026-12-07

The schema-scoped GRANT succeeded on retry; no server repair or XAMPP restart was performed. The already-empty authorized replacement schema was not dropped again. The original private backup/restore verification below remains intact. All **74 existing migrations applied successfully** through the restricted demo account.

The owner explicitly authorized a secure local identity transfer. Development access used a **read-only SQL transaction**. Name, username, email and the exact password hash were preserved; the existing confirmed TOTP secret was decrypted only in process memory and re-encrypted/round-trip verified under the independent demo application key. No authentication secrets were displayed or written to logs/committed files. Sessions, tokens, reauthentication proofs and historical security records were not copied. The demo has its own auth version, replay counter and ten newly generated recovery hashes; their clear codes were discarded. Development recovery codes do not apply to demo. After ordinary password/TOTP login, regenerate/save demo recovery codes through `/admin/account-security`. The transfer helper was removed.

**Standard generation succeeded in 36.661 seconds**, seed 1708, reference 2026-12-07. All configured targets were met; no Standard stage was skipped and Large was not executed. Actual persistent totals match the Standard column in the table below: 500 users, one Super Admin plus five reviewers, 1,200 trackers, 18,000 entries, 4,000 posts, 12,000 comments, 25,000 reactions, 8,000 user follows, 1,500 tracker follows, 1,000 saved posts, 15 blocks, 300 conversations, 5,000 messages, 60 creator applications, 30 creators, 60 books/180 chapters, 100 products/150 versions, 450 demo purchases, 80 subscriptions, 3,000 synthetic AI logs/300 insights, 150 reports/80 actions/25 appeals, 8,000 notifications, 300 reminders, 500 simulated security events, 400 audits, 12 categories/30 tags and three terminal broadcasts/306 receipts.

Persistent-data verification passed **20 SQL invariants**, all **80 subscription snapshots** and all **600 private media size/checksums**, with foreign keys/unique constraints active. Before live endpoint checks, sessions/tokens/jobs were all empty. There is exactly one Super Admin in each database. Read-only comparisons confirmed unchanged identity/password hash, different TOTP ciphertext and independent recovery hashes. Development `.env` and backup hashes remain unchanged. Existing media was retained; new demo media/cache/logs live under `backend/storage/demo`, now explicitly ignored by Git. The generation log and aggregate verification JSON are private in that directory.

Separate backend/frontend instances were started at ports **8001/5176**. Live health returned 200; CSRF returned 200 without exposing its value; protected identity/users returned 401, preserving mandatory authentication. CORS allowed exactly `http://127.0.0.1:5176`, and the served frontend API client targets the demo backend. Browser HTML for `/admin/login` returned 200. No authenticated API or dashboard screenshot is claimed: the password plaintext was never read and no session was fabricated or reused. Sign in normally with the same email/password/authenticator to complete browser verification. No external services, real purchases, isolated-test reruns or F11 work occurred.

If these instances are no longer running, open a backend terminal and use:

```powershell
$env:APP_CONFIG_CACHE = 'storage/demo/framework/cache/config.php'
$env:LARAVEL_STORAGE_PATH = 'C:\Users\Orange\Projects\taqaddomi\backend\storage\demo'
rtk proxy php artisan serve --env=demo --host=127.0.0.1 --port=8001
```

In a frontend terminal:

```powershell
$env:VITE_ADMIN_API_URL = 'http://127.0.0.1:8001/api/v1/admin'
rtk proxy npm run dev -- --host 127.0.0.1 --port 5176 --strictPort --bypass-lock
```

Use a separate browser profile at `http://127.0.0.1:5176/admin/login`; dashboard is `/admin/dashboard`. Users, trackers, posts, reports, marketplace products, subscriptions and AI are at `/admin/users`, `/admin/trackers`, `/admin/posts`, `/admin/reports`, `/admin/marketplace/products`, `/admin/subscriptions`, `/admin/ai`. Do not rerun generation or bootstrap; the database is populated and the transferred identity is ready. Ordinary demo login/session activity after this checkpoint is local, independent state, not copied development history.

## D01.1 authorized replacement checkpoint — 2026-12-07

The owner explicitly authorized private backup and replacement of only `taqaddomi_demo`. The connection was reverified as `127.0.0.1:3306/taqaddomi_demo`, MariaDB 10.4.32. A consistent dump was saved privately at `backend/storage/app/private/demo-backups/20261207-d01-1/taqaddomi_demo.sql` (1,314,436 bytes, SHA-256 `51a2ff079a641cc435d5c32d7e0edca4f40278427ced4107ada00092866d9611`). Restore verification on a separate temporary MariaDB process at port 13317 matched all 57 original table row counts and content checksums. The private verification manifest is beside the dump. The temporary process was shut down; the XAMPP process was not restarted or stopped. Existing private media was retained.

Only the authorized demo schema was dropped/recreated. Private `.env.demo` and separate `storage/demo` resources were prepared with a new random application key and new demo-only database account credentials. The account `taqaddomi_demo_user@127.0.0.1` was created, but MariaDB rejected its schema privilege grant with **Aria error 176: Read page with wrong checksum**. There are currently zero tables in the replaced demo schema. **Migrations, administrator enrollment and Standard generation have not run.** No root/development account was substituted for the demo application, and no system-table repair or XAMPP restart was attempted. The normal development `.env` hash is unchanged.

The MariaDB owner must resolve the privilege-table/storage-engine error before a schema-scoped grant and migrations can proceed. Do not bypass this blocker with global privileges or development credentials. After repair, grant only `taqaddomi_demo.*` to the already-created demo account; do not reset its generated password. Reverify the guarded target, apply existing migrations, then run the trusted bootstrap commands below locally. Pause for confirmation of successful password/TOTP enrollment before Standard generation. No credentials or recovery codes should be sent to the agent.

The prepared environment resolves `APP_ENV=demo`, database `taqaddomi_demo`, private media/cache under `backend/storage/demo`, database-backed sessions on the demo connection, queue `taqaddomi_demo` on that same connection and array mail. On Windows use the **relative** `APP_CONFIG_CACHE=storage/demo/framework/cache/config.php` path below: the framework prefixes drive-letter absolute cache paths with the project path. Explicit storage/cache variables prevent accidental reuse of development runtime files. No authenticated APIs/screenshots are available at this checkpoint. No isolated regression tests were repeated.

## D01.1 persistent setup checkpoint — 2026-12-07

Read-only inspection verified MariaDB 10.4.32 at `127.0.0.1:3306`, explicitly selecting `taqaddomi_demo` and confirming `SELECT DATABASE()`. The schema already contains the legacy dataset below. There is no `.env.demo`, no Super Admin, and 63 legacy migrations are recorded (latest: `2026_12_04_000050_create_account_appeals_table`). No migrations, generation, account bootstrap, environment writes or external delivery were executed in D01.1. The normal development `.env`, database and administrator credentials were untouched; the XAMPP process was not stopped or changed.

| Existing entity | Actual records |
|---|---:|
| Users / ordinary administrators / Super Admins | 100 / 3 / 0 |
| Creator profiles / applications | 12 / 25 |
| Categories / tags | 12 / 30 |
| Trackers / entries | 200 / 2,000 |
| Posts / comments / reactions | 300 / 800 / 1,500 |
| User follows / conversations / messages | 350 / 60 / 500 |
| Reports / moderation actions / appeals | 60 / 30 / 15 |
| Books / products / versions / purchases | 20 / 25 / 40 / 100 |
| Subscriptions / AI usage logs | 40 / 500 |
| Notifications / reminders | 400 / 120 |

These are **existing legacy counts, not new Standard generation results**. Generation duration is not applicable; all Standard generation scenarios were skipped because existing data triggers the duplicate/partial-dataset guard. Live authenticated APIs and frontend/screenshots remain blocked by the absent demo environment and trusted login. No tests were repeated.

**Explicit replacement authorization is required before proceeding.** Proposed scope: create a private backup of this schema, preserve its existing private media, replace only `taqaddomi_demo`, apply existing migrations with verified demo configuration, then pause for owner-run trusted password/TOTP bootstrap before generating Standard. Do not execute this plan until the owner explicitly authorizes destructive replacement. Development and other schemas are excluded. The exact non-destructive setup/bootstrap/start commands below remain the continuation procedure after that boundary is resolved.

Base: verified clean local/remote F10 `4c50534110bc259f13a4ed2b9204bbe77328b228`. Branch: `feature/D01-realistic-demo-data`. Extends existing factories and modular demo seeders; no frontend data, API contracts, business rules or migrations change.

## Safe setup

**This run did not populate the standing `taqaddomi_demo` database.** Its new demo-only environment/credentials and trusted login have not been established. Earlier [Prompt 08 records](../backend/03-factories-seeders.md) describe a populated legacy dataset. Do not run a reset against it. The new generator refuses existing users or demo reviewers, and requires exactly one pre-existing administrator: the trusted Super Admin. It preserves that row and its credentials.

Have the database owner provision an **empty** `taqaddomi_demo` schema and a dedicated account restricted to that schema. Connect to MariaDB interactively, using the owner's normal secure authentication; do not put passwords in shell history:

```powershell
rtk proxy C:\xampp\mysql\bin\mysql.exe --host=127.0.0.1 --port=3306 --user=root -p
```

For a schema that does not already exist, run these statements in that interactive client. Replace the password placeholder locally; it is not a supplied credential:

```sql
CREATE DATABASE taqaddomi_demo CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER 'taqaddomi_demo_user'@'127.0.0.1' IDENTIFIED BY '<choose a unique local secret>';
GRANT ALL PRIVILEGES ON taqaddomi_demo.* TO 'taqaddomi_demo_user'@'127.0.0.1';
```

If the schema/account already exists, stop and ask its owner to inspect it. No DROP, broad DELETE, foreign-key disabling or migrate:fresh command is provided. Existing/partial demo data must be archived and a new empty schema provisioned by its owner under separate explicit authorization before regeneration. Do not delete the XAMPP data directory or stop its service.

In a **new PowerShell window**, from the project root:

```powershell
rtk proxy powershell -NoProfile -Command "if (Test-Path -LiteralPath backend/.env.demo) { throw 'Demo environment already exists' }; Copy-Item -LiteralPath backend/.env.demo.example -Destination backend/.env.demo -ErrorAction Stop"
```

Do this only when `.env.demo` does not already exist. Edit the private `.env.demo` locally with the new demo account password. Keep the provided `APP_ENV=demo`, `DB_DATABASE=taqaddomi_demo`, `DEMO_DATABASE=taqaddomi_demo`. Never copy development administrator credentials, provider keys or TOTP secrets. The template and documentation are public; `.env.demo` is ignored. Install normal development Composer dependencies, since Laravel factories use Faker.

Open a new terminal in `C:\Users\Orange\Projects\taqaddomi\backend` for the following commands. Set a **demo-specific cache path in this new shell** so existing development config caches cannot override the selected environment:

```powershell
$env:APP_CONFIG_CACHE = 'storage/demo/framework/cache/config.php'
$env:LARAVEL_STORAGE_PATH = 'C:\Users\Orange\Projects\taqaddomi\backend\storage\demo'
rtk proxy php artisan demo:generate --env=demo --confirm-database=taqaddomi_demo --check-target
rtk proxy php artisan key:generate --env=demo
rtk proxy php artisan migrate --env=demo --force
rtk proxy php artisan admin:create-super --env=demo
rtk proxy php artisan admin:setup-super-2fa --env=demo
rtk proxy php artisan demo:generate --env=demo --profile=small --seed=1708 --reference=2026-12-07 --confirm-database=taqaddomi_demo
```

`--check-target` verifies the configured driver/name and actual server-selected database without writing records; it also works before migrations. Migration is additive and explicitly targets the isolated schema. The two existing interactive trusted bootstrap commands set a password and verify locally enrolled TOTP; no bypass is added. Do not capture their secret/recovery-code output in shared logs. Additional generated reviewers have unknown random passwords and no invented usable sessions or tokens.

Choose **Standard for a presentation** instead of Small when provisioning your empty presentation database:

```powershell
rtk proxy php artisan demo:generate --env=demo --profile=standard --seed=1708 --reference=2026-12-07 --confirm-database=taqaddomi_demo
rtk proxy php artisan serve --env=demo --host=127.0.0.1 --port=8001
```

In a separate terminal opened in the frontend directory, start a demo frontend without editing its environment file:

```powershell
$env:VITE_ADMIN_API_URL = 'http://127.0.0.1:8001/api/v1/admin'
rtk proxy npm run dev -- --host 127.0.0.1 --port 5176 --strictPort
```

Open `http://127.0.0.1:5176/admin/login` in a separate browser profile and use the locally bootstrapped credentials/TOTP. The template allows that exact frontend origin. This browser flow is documented, not claimed as executed.

Do not run Small then Standard in the same populated schema. Duplicate runs deliberately refuse rather than duplicate, truncate or silently mutate records. To use current reporting dates choose a current `--reference=YYYY-MM-DD`; otherwise historical dashboards may require an appropriate custom reporting period. Use a separate browser profile and frontend session for demo access to prevent development/admin cookies from being overwritten. Close the demo shells/browser to return to normal development; ordinary `.env` files remain untouched. Do not run queue workers or schedulers for the historical demo.

## Profiles and architecture

`--profile=small|standard|large`, nonnegative integer `--seed` (up to nine digits) and a validated real calendar `--reference` control generation. Standard is the command default. `config/demo.php` centralizes counts; Large scales business records fourfold while keeping five additional reviewers. Standard/Large have not been populated in this delivery. Password hashes remain cryptographically random and undisclosed; business records/UUIDs are deterministic for the same seed/reference/profile. Primary keys can contain gaps and are not a reproducibility promise.

Dependency order: canonical catalogs, Accounts, private media, Learning, Community, Commerce, Moderation, Operations. Domain stages transact independently. MariaDB advisory locking prevents concurrent seed runs; interrupted partial runs refuse restart and require owner inspection. Existing CoreSeeder preserves approved settings/catalog edits. Foreign keys/unique constraints remain enabled. Entries insert in bounded chunks; large single-table inserts are chunked by the existing Dataset helper. Domain models/factories preserve exact parent relationships without implementing future features.

Personas cover students, developers, athletes, artists, habit changes, language learners, professionals and readers/creators. Fictional bilingual names and reserved example.test identities connect interests, tracker topics, progress narratives and guides. Registration dates span approximately six months; histories include inactive/restricted/private/minor accounts. Trackers include journeys/habits, fixed timezones, scheduled rules/revisions, completion/archive/reopening, interrupted/backdated/multiple-entry activity. Social fixtures use public eligible actors, private pending follows, isolated blocks, one-level replies, exact linked entries and actual two-person conversation membership. No real identity documents or scraped data exist.

Moderation includes assigned/pending/escalated/closed reports, account restrictions, exact report-associated content restrictions, expired/reversed actions and appeals. Private message reports come from actual conversation participants; no unrelated private entry is fabricated as accessible evidence. Super Admin authority is used for sensitive review/broadcast/settings records. Historical audit records are explicitly fictional simulation, not evidence that the current bootstrap identity operated the real platform in the past; the trusted bootstrap row is preserved rather than backdated.

Subscriptions freeze valid schema-1 canonical Premium terms, keep decimal strings and do not overlap. AI records use supported feature identifiers and synthetic provider/model data only; they do not create a Gemini catalog, enforceable remaining quota or live provider requests. Realistic local PNG/PDF fixture bytes exist on the private disk with SHA-256/size metadata. Product approval snapshots retain file checksums/book revisions and purchases retain approved immutable versions and exact prices. All purchases remain demo transactions. Provider execution, real payments and Journey-to-Book execution remain unavailable.

Broadcasts are historical **completed/cancelled/failed** records only, with matching database notifications/receipts, and no runnable broadcast jobs. Completed records cover the eligible public-adult set; cancelled/failed examples retain partial receipts. Queue, mail and notification delivery are faked during generation, and HTTP stray requests are prohibited. No external delivery, credentials, authentication tokens or live sessions are seeded. The demo command reports actual per-table totals rather than claiming targets were met blindly.

## Actual verification and generated counts

Small was generated only inside isolated automated test databases, not the standing demo/development schema. Verified totals before authentication-test activity:

| Entity | Actual Small | Standard target |
|---|---:|---:|
| Users / additional reviewers | 50 / 3 | 500 / 5 |
| Categories / tags | 12 / 30 | 12 / 30 |
| Trackers / entries | 120 / 1,800 | 1,200 / 18,000 |
| Posts / comments | 400 / 1,200 | 4,000 / 12,000 |
| Reactions / user follows | 2,500 / 800 | 25,000 / 8,000 |
| Tracker follows / saved posts / blocks | 150 / 100 / 3 | 1,500 / 1,000 / 15 |
| Conversations / messages | 30 / 500 | 300 / 5,000 |
| Applications / creator profiles | 6 / 3 | 60 / 30 |
| Books / chapters | 6 / 18 | 60 / 180 |
| Products / versions / demo purchases | 10 / 15 / 45 | 100 / 150 / 450 |
| Subscriptions / AI usage / insights | 8 / 300 / 30 | 80 / 3,000 / 300 |
| Reports / actions / appeals | 15 / 12 / 3 | 150 / 80 / 25 |
| Notifications / reminders | 800 / 30 | 8,000 / 300 |
| Security events / audits | 50 / 40 | 500 / 400 |
| Historical broadcasts / receipts | 3 / 36 | 3 / 306 |

Exactly one pre-existing Super Admin remains; total Small admins are four. The new scenario tests verify duplicate refusal, preserved bootstrap row, profile/date validation, deterministic business fingerprints, snapshots, minor privacy/commercial boundaries, parent/date relationships, purchases/checksums, broadcast receipts and no jobs/external requests. The directly affected existing DemoDataTest additionally verifies habit/lifecycle, follows/blocks/messages, eligibility, media bytes and ORM relationships. These run on the repository's guarded testing connection; MariaDB uses its own data directory and port, never XAMPP's development schema.

Real authenticated HTTP tests use the existing Laravel authentication helpers and generated Small rows for dashboard overview, user growth, progress/WAPM, engagement, moderation, creator/marketplace/subscription/AI analytics and module statistics. These are actual backend responses, not React mocks. Browser login against a standing demo database and frontend inspection remain unverified until the owner completes setup. No Standard/Large generation or full backend regression is claimed.

Initial test issues (fixture path for SQLite, normalized raw model comparison and nondeterministic notification identities) were corrected and targeted checks rerun. Final counts/results are also recorded in implementation-progress.md. No database dump, generated private media, credentials or temporary MariaDB files are committed. F11 has not started.

Actual verification runs: MariaDB 10.4.32/PHP 8.4 final four-case new/directly-affected selection passed (375 assertions); the subsequently expanded Small/API case passed (159 assertions). SQLite/PHP 8.5.11 new three-case selection passed (150 assertions); the same expanded Small/API case passed (159 assertions). The additional four unchanged factory/core cases passed in the earlier affected-file run. Pint and whitespace passed. No full regression ran. MariaDB verification used port 13316 and a dedicated `backend/storage/d01-mariadb` directory; its exact tracked process was shut down afterward.
