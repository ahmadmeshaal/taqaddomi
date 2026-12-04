# Prompt 01 · Backend foundation

## Inspection report

The working branch was `feature/super-admin`. Laravel 12.74.0 was already installed and connected to MariaDB 10.4.32. The administrative password and two-factor flow, Super Admin setup commands, stateful Sanctum middleware, database-backed sessions, cache and queue, one user factory and one seeder were already present. The inspection found 13 applied migrations and 15 physical tables, including the migration ledger. The repository already had unrelated frontend and untracked work.

The health response included request diagnostics, API exceptions could return HTML, the root rendered the Laravel welcome page, and the admin login route was declared twice. CORS used a hard-coded origin and listed broadcasting without a registered broadcast authentication route. The environment example used the Laravel defaults, the user model still checked the removed role column, and the demo seeder passed a field absent from the physical user table. Prompt 01 addresses these foundation issues.

The password broker references the absent `password_reset_tokens` table. Add it in Prompt 02 when the Accounts, Authentication and Security schema is defined. Verify the proposed session metadata and the media foreign keys against the relevant schema prompts before adding them. Administrative logout, proactive revocation of every session on deactivation, and administrative authorization operations belong to the dedicated authentication and management prompts.

## Architecture and installed tools

Taqaddomi uses one Laravel 12 application in `backend/`, with the React client in `frontend/` and project documentation in `docs/`. Business domains live in namespaces under `app/`. Existing account, admin, and security models retain their namespaces. Admin controllers, request validation, and middleware are grouped under `app/Http`; TOTP and recovery-code verification live in `app/Services/Admin`. Migrations, seeders and factories use Laravel's standard `database/` directories. Use Eloquent in ordinary CRUD and extract services when a domain operation needs them.

| Direct dependency | Installed version |
| --- | --- |
| Laravel Framework | 12.74.0 |
| Sanctum | 4.5.0 |
| Socialite | 5.33.0 |
| Tinker | 2.11.1 |
| pragmarx/google2fa | 9.1.0 |
| Faker | 1.24.1 |
| Laravel Pail | 1.3.0 |
| Laravel Pint | 1.32.3 |
| Laravel Sail | 1.71.0 |
| Mockery | 1.6.15 |
| Collision | 8.9.6 |
| PHPUnit | 11.5.58 |

Composer 2.11.1 and PHP 8.5.11 were used for verification. Use PHP 8.4 for the target environment. The resolved dependencies accept PHP 8.4. MySQL is the production target and MariaDB 10.4.32 is the verified local engine.

The Master Project Checkpoint describes the modular monolith and original database groups. The Product Definition describes the project and commercial rollout. Prompt 01 takes precedence for the schema and release decisions. The target is 54 P0 tables, including four infrastructure tables, plus Laravel internals tracked separately. Seven P1 tables remain deferred. The current decisions allow standalone and entry-linked posts and both user and tracker following. Calculate streaks from entries and habit rules. Initial release payments are simulated.

| P0 domain | Target |
| --- | ---: |
| Accounts, Authentication & Security | 11 |
| Tracking, Entries & Media | 10 |
| Social | 8 |
| Messaging | 3 |
| Artificial Intelligence | 2 |
| Creator Economy & Commerce | 9 |
| Moderation, Notifications & System | 7 |
| Infrastructure | 4 |
| **Total** | **54** |

## Local configuration and start-up

Run the commands below from `backend/`. Keep the existing `.env` and key on an established installation. For a new installation, copy `.env.example` to `.env`, set the database account and password, create the intended local database, and run `php artisan key:generate` once.

```powershell
composer install
php artisan migrate:status
# Run on a new local database or to apply reviewed pending migrations.
php artisan migrate
php artisan serve --host=localhost --port=8000
```

Use `DB_CONNECTION=mariadb` locally and `DB_CONNECTION=mysql` for MySQL, with the appropriate host, port, name and credentials. Verify connectivity with `php artisan db:show` or `php artisan migrate:status`. The default database session, cache and queue drivers use the tables below. The optional demo seeder creates a local or testing user through the factory. Configure production with `APP_ENV=production`, `APP_DEBUG=false`, HTTPS origins, secure session cookies, and a restricted database account. Keep `APP_KEY`, database credentials, and authentication secrets in deployment configuration. Use `localhost` consistently for frontend and backend HTTP URLs. The database can still use `127.0.0.1` as its host.

## Routes and authentication

Laravel 12 registers `routes/api.php` at `/api/v1` with the API group and Sanctum stateful middleware. It registers `routes/admin.php` at `/api/v1/admin` with the web group for cookies, sessions and CSRF. `routes/web.php` serves a JSON response at `/`. Laravel's `/up` probe also returns JSON and dispatches `DiagnosingHealth`. The public health endpoint checks Laravel reachability.

| Method | Implemented v1 endpoint |
| --- | --- |
| GET | `/api/v1/health` |
| GET | `/api/v1/admin/csrf-token` |
| POST | `/api/v1/admin/auth/login` |
| POST | `/api/v1/admin/auth/2fa/verify` |
| GET | `/api/v1/admin/auth/me` |

| Access | Guard and provider | Table and cookie |
| --- | --- | --- |
| Regular user and approved Creator | `web` via `users` | `sessions`, `taqaddomi_session` |
| Admin and Super Admin | `admin` via `admins` | `admin_sessions`, `taqaddomi_admin_session` |

Guest access is unauthenticated. Creator eligibility is a regular-user capability. The database's unique generated column prevents two Super Admin records. Keep the administrative guard separate from regular-user Sanctum sessions.

`ConfigureAdminSession` runs before session initialization for administrative requests. The administrative session is encrypted, stored in its own table, and uses a browser-session cookie scoped to `/api/v1/admin` with HttpOnly and SameSite=Lax. Production cookies are Secure. The idle timeout is 30 minutes. After credentials and 2FA are verified, the session ID and CSRF token are regenerated, with an absolute timeout of eight hours and Remember Me disabled. The protected middleware denies inactive accounts and invalidates the current session. The credential and 2FA endpoints retain route and account-level rate limits.

## JSON conventions

Return `success`, `message`, and `data` for ordinary success. Use 201 for creation, 202 for accepted asynchronous work, and an empty body for 204. Errors return `success: false`, a safe `message`, and a stable `code`. HTTP 422 adds an `errors` object keyed by field. Preserve status codes and protocol headers such as `Retry-After` and `Allow`. API errors return JSON even without an Accept header. Keep technical error details in the server logs.

Future admin lists should use Laravel's paginator, with `data.items` and `data.pagination` containing `current_page`, `per_page`, `total`, and `last_page`. Use 20 items per page by default and cap the requested page size at 100.

## Database inventory

The inventory comes from the configured schema's migration ledger and read-only `SHOW CREATE TABLE` inspection. “Matches” compares columns, indexes, and constraints with the checked-in applied migrations, including later alterations and MariaDB's representation of JSON.

| Table | Migration present | Applied | Physical | Comparison and follow-up |
| --- | --- | --- | --- | --- |
| `users` | Base users + remove role | Yes | Yes | Matches. Add avatar and cover foreign keys after media exists if required by that schema. |
| `admins` | Create admins + Super Admin constraint | Yes | Yes | Matches, including the unique virtual column. |
| `sessions` | Restore sessions | Yes | Yes | Matches the Laravel session columns. Evaluate additional session metadata in Prompt 02. |
| `admin_sessions` | Create admin sessions | Yes | Yes | Matches. The stock session handler stores authentication timestamps in the payload. The nullable metadata columns are currently unused. |
| `admin_two_factor` | Create admin two factors | Yes | Yes | Matches. The physical name is singular. |
| `security_events` | Create security events | Yes | Yes | Matches. |
| `audit_logs` | Create audit logs | Yes | Yes | Matches. |
| `system_settings` | Create system settings | Yes | Yes | Matches. |
| `password_reset_tokens` | No create migration | No | No | The original users migration refers to it in `down()` only. Add a new migration in Prompt 02. |
| `jobs` | Base jobs | Yes | Yes | Matches. |
| `failed_jobs` | Base jobs | Yes | Yes | Matches. |
| `cache` | Base cache | Yes | Yes | Matches. |
| `cache_locks` | Base cache | Yes | Yes | Matches. |
| `personal_access_tokens` | Create personal access tokens | Yes | Yes | Matches. Laravel internal. |
| `job_batches` | Base jobs | Yes | Yes | Matches. Laravel internal. |
| `migrations` | Laravel migration repository | Framework-managed | Yes | Matches the framework ledger. |

The historical base users migration's rollback also refers to `sessions`, which is owned by a later migration in the current sequence. Use forward corrective migrations for future schema changes. All 13 migration files correspond to applied ledger entries.

## Postman and verification

Use `http://localhost:8000` as the base URL and `Accept: application/json` for ordinary requests. Use Postman's local cookie jar for the administrative CSRF checks.

| Request | Expected |
| --- | --- |
| GET `/api/v1/health` | 200 with `success: true`, `message: "Taqaddomi API is running."`, and `version: "1.0"` |
| GET `/api/v1/nonexistent` | 404 JSON with `NOT_FOUND` |
| GET `/api/v1/admin/csrf-token` | 200 with `data.csrf_token`, `Cache-Control: no-store`, and the scoped admin cookie |
| GET `/api/v1/admin/auth/me` with no admin login | 401 JSON with `UNAUTHENTICATED` |
| OPTIONS `/api/v1/admin/auth/login` | 204 with the authorized origin and credentials headers |
| POST `/api/v1/admin/auth/login` with an empty JSON body and no CSRF header | 419 JSON with `CSRF_TOKEN_MISMATCH` |
| Repeat the POST with the scoped session cookie and the `X-CSRF-TOKEN` from the CSRF response | 422 JSON with field errors |

For OPTIONS set `Origin: http://localhost:5173`, `Access-Control-Request-Method: POST`, and `Access-Control-Request-Headers: content-type,x-csrf-token`. If testing a login flow with a provisioned administrator, use the new CSRF token returned after each successful authentication step.

`php artisan test` passed with five tests and 14 assertions. Postman returned 200 for the public health request. Local HTTP checks verified the health and 404 JSON contracts, authorized and unauthorized CORS origins, admin CSRF, separate Sanctum cookie, unauthorized admin access, actual 419 enforcement and 422 validation, and the JSON `/up` response. Live checks used MariaDB 10.4.32. An authenticated admin login, TOTP enrollment, MySQL deployment and a PHP 8.4 runtime run remain outside this verification.
