# Dashboard and analytics

F03 connects the authenticated React dashboard to the twelve existing Laravel dashboard endpoints. Recharts, Axios and TanStack Query were already installed.

## Routes and startup

The overview is at [Admin dashboard](http://localhost:5173/admin/dashboard) and detailed analytics at [Analytics](http://localhost:5173/admin/analytics). Sign in through `/admin/login`.

```powershell
Set-Location C:\Users\Orange\Projects\taqaddomi\backend
rtk proxy php artisan serve --host=localhost --port=8000
```

In a second terminal run the frontend.

```powershell
Set-Location C:\Users\Orange\Projects\taqaddomi\frontend
rtk proxy npm run dev -- --host localhost --port 5173 --strictPort
```

Use the running server when port 5173 is already occupied by this project.

## Metrics and permissions

| Endpoint under `/api/v1/admin/dashboard` | Frontend use |
|---|---|
| `overview` | Current users, selected-period registrations and entries, active trackers and current-week WAPM |
| `user-growth` | Registration trend and account status distribution |
| `progress-activity` | Journey/habit entry trend, weekly progress makers and recorded averages |
| `trackers` | Lifecycle, creation trend and category distribution |
| `engagement` | Publications, comments, reactions and reaction distribution |
| `moderation` | Queues, recorded resolution rate/time and report reasons |
| `creators` | Profiles, applications, approval rate and application trend |
| `marketplace` | Products, pending reviews, demo purchase trends and currency-separated demo value |
| `subscriptions` | Effective records, eligible Premium subscribers, demo records and activation trend |
| `ai-usage` | Recorded requests, failures, nullable token totals and currency-separated estimates |
| `recent-activity` | Authorized event type, numeric reference and timestamp |
| `attention-required` | Authorized current queues and links to permitted destinations |

All requests require `dashboard.view`. Detailed module permissions mirror the [backend dashboard catalog](../../backend/admin/01-dashboard-overview-analytics.md). The overview requests only permitted trend modules. An ordinary Admin requests overview, recent activity and attention. Detailed analytics loads one selected authorized module at a time. Management destinations retain their pending implementation state.

WAPM uses the backend's `progress.wapm.current_week` value and equally elapsed prior-week count. The metric always describes the Sunday-based current reporting week. Filters affect selected-period metrics and trends according to the backend definitions.

## Filters, cache and display

The period selector supports the ten backend presets plus custom dates. Custom dates use `from` and `to` only with `period=custom`, at most 366 dates ending today or earlier in the reporting timezone. The interval control sends only `day`, `week` or `month`; automatic omits the parameter.

Query keys include actor ID, sorted permissions, endpoint and filters. Queries accept cancellation signals, avoid automatic retries and window-focus refetching, and retain data for five minutes with a one-minute stale window. Explicit refresh requests current data, subject to the backend's documented cache TTLs. Authentication reset, logout and identity revalidation clear the in-memory query client. Charts are lazy-loaded with the dashboard.

Loading, empty, unavailable and failed states appear per endpoint. A refresh failure can retain previously loaded values with a warning. Authorization failures hide cached data, and session expiration removes the protected interface. Missing and null metrics display unavailable. Zero remains a numeric value. Currency values preserve backend decimal strings. Demo commerce and recorded AI estimates have explicit labels.

Charts use localized legends, responsive containers, theme tokens and accessible data tables. Distribution charts show the first twelve returned categories and tables retain all categories. Arabic uses the same data with RTL layout. No source content or raw model JSON is rendered.

## Development database prerequisite

Resolved during F05: the user applied all eight previously outstanding feature migrations. Read-only migration status on 2026-12-07 reported no pending migrations. F05 made no database changes. The command below records the earlier deployment prerequisite for another database that has not received these migrations; it is not a current local blocker.

```powershell
Set-Location C:\Users\Orange\Projects\taqaddomi\backend
rtk proxy php artisan migrate --path=database/migrations/2026_12_05_130000_add_user_moderation_security.php --path=database/migrations/2026_12_05_160000_create_content_moderation_requests.php --path=database/migrations/2026_12_06_180000_add_report_workflow_assignment.php --path=database/migrations/2026_12_06_190000_add_account_appeal_assignment.php --path=database/migrations/2026_12_06_200000_add_creator_application_review_assignment.php --path=database/migrations/2026_12_06_210000_add_marketplace_review_integrity.php --path=database/migrations/2026_12_06_220000_add_subscription_terms_snapshot.php --path=database/migrations/2026_12_06_240000_create_admin_broadcasts.php
```

The current local schema prerequisite is satisfied. Authenticated live dashboard verification remains separate from the mocked browser checks. Real administrator credentials were preserved.

## Verification

Run the frontend build, lint and `npm run test:smoke` using the RTK prefix from the frontend directory. Set `F01_BROWSER_CHANNEL=msedge` for Edge. Screenshots are stored under ignored `frontend/test-results`.

The committed aggregate response fixture is generated by the real Laravel HTTP contract test on isolated SQLite with synthetic accounts. Regenerate it explicitly with `F03_EXPORT_CONTRACTS=1` while running `FrontendDashboardContractTest.php`. It contains aggregate values and safe synthetic event references. Browser tests route these captured responses and remain distinct from authenticated live-browser verification.

Verification passed 17 Edge browser cases and 10 targeted Laravel SQLite tests with 462 assertions. The seven dashboard browser cases cover all twelve endpoints, authorized-only fetching, filters, missing versus zero values, loading and empty states, partial failures, session expiry, cache clearing on logout, and Arabic dark mobile layout. English desktop and Arabic mobile screenshots were rendered and inspected. TypeScript, Vite build, PHP Pint and Git whitespace checks passed. Lint completed with the four existing component/effect advisories. Vite retains its main-chunk size advisory. No full backend regression was run.
