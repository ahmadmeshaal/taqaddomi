# U06.1 — Personal Dashboard and activity overview

The signed-in User home now combines tracker progress and personal activity. It retains the original welcome, Weekly Rhythm, Today’s Focus and sidebar cards, with the existing User shell and theme. The approved calendar and overview use the shared tracker detail panel and calendar controls.

## Implementation inventory

| Section | Implementation |
| --- | --- |
| Welcome and log action | The signed-in user's first name and account-local day and hour. The existing Add Entry screen offers eligible active Journeys and Habits and uses the shared composer. |
| Weekly Rhythm | Seven account-local dates from Monday to Sunday, highlighted by recorded activity. Selecting an available date opens its activity in the calendar and recent activity panel. |
| Today’s Focus | Up to four active Journeys and eight active Habits, newest first within each type. Journey rows show the category, tracker-local elapsed days and authorized entry totals. Habit rows use the saved effective schedule, live period progress and current streak with its own unit. |
| Tracker actions | Create Journey and Create Habit open the shared tracker editor. Journey rows open the existing entry composer. Habit rows use the existing private, retry-safe quick check-in. Tracker titles open Details, and My Trackers remains the place to browse the complete list and manage lifecycle. |
| Activity Calendar and recent activity | Month navigation, a selected-day filter, recorded-entry markers and a distinct symbol for eligible Habit activity. The recent list shows up to eight records with links to the existing entry history and protected previews. |
| Progress overview | Owner tracker lifecycle counts, per-unit completed periods among the listed Habits, and the displayed month's counts, activity days and recorded minutes. |
| Reference sidebar | The static encouragement card is retained. The community card states that community activity will come in a later update. Prototype notifications, recommendations and feed records were not imported. |

Saving a tracker, ordinary entry or quick check-in refreshes the dashboard in place. Returning from Tracker Details loads fresh results after an edit, removal or lifecycle action. Empty accounts can create a tracker directly from Today’s Focus. Unavailable and restricted activity has its own state.

## API and privacy

| Method and path | Contract |
| --- | --- |
| `GET /api/v1/user/dashboard` | Returns `user` (safe name, username and avatar URL), `local_hour`, `tracker_counts`, `focus` and `activity`. `focus` includes the bounded tracker resources, `day_requirements` and separate completed `day`, `week` and `month` period counts. `activity` includes the current month, current week and recent entries. |
| `GET /api/v1/user/dashboard/activity?month=YYYY-MM&date=YYYY-MM-DD` | Returns activity and statistics for the requested month and, optionally, up to eight entries logged on the selected date. Without a selected date, the list keeps showing recent entries. The default month is the account-local current month, or the selected date's month if supplied alone. An unavailable month or date returns `422`. |

The activity response includes `timezone`, `local_today`, navigation limits, Sunday-based calendar offset, and each date’s `state`, `entry_count`, `eligible_attempts` and `duration_minutes`. Dates are marked `recorded`, `empty`, `future` or `unavailable`. Tracker dates and backdated flags appear in recent items where relevant. The [Postman collection](../../backend/postman/taqaddomi-admin-auth.postman_collection.json) includes both reads.

Both routes require an authorized regular-user session, use the authenticated account as the only owner scope, and send `Cache-Control: private, no-store`. Entry removal, range checks and tracker and entry moderation filters apply before counting or listing activity. A restricted tracker can still show its owner-visible tracker metadata with a restricted label, while its metrics and entry actions are unavailable. Archived and completed trackers' authorized history remains visible to their owner. The overview returns no storage paths or attachments. Entry history and media still use their existing authorization on each request. Unverified and minor owners retain their permitted private activity.

## Dates and calculations

- **Dashboard dates** use the account timezone in Preferences, with the existing Asia/Amman default. The calendar groups each entry by its UTC creation timestamp converted to that timezone, matching the reference’s convention of counting when progress was logged. A backdated entry contributes on its logging day and retains its effective tracker date in the list. Times before account creation and after local today are unavailable.
- **Tracker dates** stay anchored to each tracker’s immutable timezone and Day 1. Habit completion, daily requirements, frequency targets, eligibility and streaks come from the existing scorer. The dashboard groups already-scored eligible attempts by logging day and does not recalculate eligibility from account dates. Weekly Rhythm starts Monday. A Habit’s weekly scoring period still starts Sunday.
- **Tracker counts** include owned Journeys and Habits. An archive timestamp puts a tracker in Archived, and unarchived active and completed trackers count in their respective categories. A Journey target date does not complete the tracker.
- **Recorded entries and duration** count the authorized, non-removed records logged within the displayed month, summing only saved duration minutes. **Activity days** are distinct account-log dates with at least one such record. **Eligible Habit attempts** count those records for which the existing scorer established Habit eligibility. Weekly Rhythm counts the distinct recorded dates in the current week.
- **Daily Habits progress** counts completed daily requirements among the listed Habits, with the denominator limited to the listed scheduled daily requirements. Unscheduled, skipped and restricted states are excluded. Weekly and monthly Habits have period targets instead of daily requirements. The completed-period counts and streaks retain their units. There is no combined streak or adherence percentage.

The overview reuses the U04 tracker queries and resource, entry authorization and composer, U05 rule resolution and batch scoring, and the shared monthly calendar layout. The initial load checks the displayed month and any adjacent dates needed for the current week. Later calendar requests omit active-tracker scoring and fetch only the requested activity projection. Tests compared two trackers with 24 trackers and found the same total SQL statement count within a 32-statement budget, including middleware. Both initial loads used two batched activity reads, one for current Habit scoring and one for the bounded logging window. Recent activity is separately limited to eight rows.

## Design and deployment

The shell and upper Dashboard layout reuse `pages/dashboard/index.html`, `styles.css` and its original section structure. Tracker actions follow `pages/my-trackers`, calendar and entry history reuse `pages/tracker-details`, and appearance follows the existing shell components and semantic theme styles. The original dark-mode calendar-cell and low-contrast button treatments received the same scoped corrections as the live app.

| View | Dashboard | Activity | Original reference |
| --- | --- | --- | --- |
| English desktop light, 1440×1000 | [Live](06-screenshots/desktop-light-dashboard.png) | [Calendar and overview](06-screenshots/desktop-light-activity.png) | [Reference](06-screenshots/desktop-light-reference.png) |
| Arabic RTL mobile dark, 390×844 | [Live](06-screenshots/mobile-ar-dark-dashboard.png) | [Calendar and recent activity](06-screenshots/mobile-ar-dark-activity.png) | [Reference](06-screenshots/mobile-ar-dark-reference.png) |

No new migration is required. The U04.2 entry soft-removal and U05.2 request-identity migrations must already be applied. Keep existing Fileinfo, GD/WebP, FFprobe, private storage, upload limits, ZIP and export worker requirements.

## Verification

The focused suites passed on SQLite (57 tests and 804 assertions) and isolated MariaDB (58 tests and 809 assertions, including the InnoDB check-in concurrency case). After adding the backdated label, the six dashboard cases passed again with 99 assertions on each engine. The full backend regression was outside this checkpoint.

Two live Edge dashboard workflows passed in English desktop light and Arabic RTL mobile dark. They covered the empty state, shared Journey and Habit creation, a Journey entry, Habit quick check-in, month and date navigation, Tracker Details, and refreshed results after removal. Two existing Journey calendar and two existing Habit calendar workflows also passed against the isolated Laravel server. The production build, TypeScript, focused Oxlint and Pint passed. Vite reported its existing bundle-size and integration-config advisories.

The live dashboard runner is `frontend/playwright.personal-dashboard.config.ts`. It targets isolated Laravel and SQLite on port 8014 and can render the offline original design when `TAQADDOMI_UI_REFERENCE` is set. The test fixtures use separate English light and Arabic dark accounts and a browser timezone different from the account and tracker timezone settings.

U06.2 adds the [historical personal analytics section](06.2-personal-analytics.md) below this unchanged overview: bounded ranges, tracker filters, charts and equal-length previous-period comparisons are available to Free and Premium users. Its implementation is awaiting owner review without commit/push. Community feeds, membership, reminders, messaging, AI, creator and marketplace functionality remain later checkpoints.
