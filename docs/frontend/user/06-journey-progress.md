# Journey progress on Dashboard and Profile

The signed-in dashboard uses the account timezone from Preferences (default Asia/Amman). Weekly rhythm starts on Sunday. Seven bounded UTC intervals are derived from consecutive local midnights to handle timezone offsets and daylight-saving changes. Each visible entry contributes once on its creation day. A backdated entry keeps its tracker-local activity date in Journey history and in the profile's latest activity date.

| Read under /api/v1/user | Scope and response |
| --- | --- |
| GET /dashboard/week | Authenticated owner. Seven dates with recorded counts, local day and hour, timezone and next midnight. Includes authorized history from completed and archived Journeys. |
| GET /dashboard/focus | Authenticated owner. Up to four newest active, accessible Journeys, each with a count logged today, existing composer eligibility and tracker-local date bounds. An empty list distinguishes a new account from an account with historical Journeys. |
| GET /me/progress | Owner totals for accessible Journeys, active Journeys, visible entries and the latest effective activity date. Includes archived history. |
| GET /profiles/{username}/progress | Rechecks the public profile and block relationship. Aggregates only shared, unarchived Journeys and shared entries, even for a self-preview. |

All reads return private, no-store responses. Restrictions and soft removal apply before aggregation. Dashboard focus and weekly activity can load and retry independently. The account-midnight timestamp schedules dashboard refresh. Window focus and successful tracker or entry mutations revalidate mounted progress panels. Social counters are hidden. The existing Trackers, Posts and About tabs and Journey composer remain available.

## Visual review

The original dashboard and profile pages were rendered alongside React using a fixed date, local fonts and isolated API fixtures. The original dashboard contains sample obligations and a completion bar. React shows logged counts and an entry action for each displayed Journey. The profile keeps the identity card, two supported metrics and the latest visible activity. Removing the prototype social panels shortens the page. RTL labels, dark surfaces and the sticky mobile shell also differ. These captures document layout comparisons with different example records.

| View | Dashboard | Profile |
| --- | --- | --- |
| 1440×1000 English light | [Pair](06-screenshots/journey-progress/desktop-light-dashboard.png) | [Pair](06-screenshots/journey-progress/desktop-light-profile.png) |
| 390×844 Arabic dark | [Pair](06-screenshots/journey-progress/mobile-ar-dark-dashboard.png) | [Pair](06-screenshots/journey-progress/mobile-ar-dark-profile.png) |
| 320×844 Arabic dark | [Pair](06-screenshots/journey-progress/compact-ar-dark-dashboard.png) | [Pair](06-screenshots/journey-progress/compact-ar-dark-profile.png) |
| 768×1000 English light | [Pair](06-screenshots/journey-progress/tablet-light-dashboard.png) | [Pair](06-screenshots/journey-progress/tablet-light-profile.png) |

Deploy the Laravel routes before the frontend. Refresh route caches where enabled. No schema migration is required.

## Verification

JourneyOverviewTest and JourneyCalendarTest passed 5/5 with 100 assertions on each of isolated SQLite and MariaDB. Coverage includes cross-account reads, blocked visitors, private entries, archived Journeys, backdating and soft removal. Browser coverage uses mocked API responses. Production build (including TypeScript), scoped Oxlint and Pint passed. Vite reported the existing chunk-size warning. Full regression and a live end-to-end browser run were outside this verification.

Final focused Edge run passed 52/52 (1.4 min) across user-layout, user-profile, user-journeys and user-verification-access. Earlier runs exposed a paused browser clock preventing initial render and a width measurement taken before fonts loaded. Midnight rollover passed individually and in the final suite. The 320px Arabic width check passed three consecutive repetitions.
