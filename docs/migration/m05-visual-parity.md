# M05 — User Blade UI/UX consistency

## Reference and scope

Reviewed the existing Blade route inventory, active User layouts and components against USER-DESIGN.md, the original local UI design (My Trackers and tracker-detail reference pages/styles), React UserApplication, JourneyPages and reference CSS, and recorded U01–U06.2 screenshots. The React references remain available. Admin, API contracts, controllers, database schema, and business rules have no changes.

| Area | Correction |
| --- | --- |
| Authentication and recovery | Restore icon/input separation, mobile language access, tablet header fit, directional icons, tactile green contrast and distinguish status/error feedback. |
| Application shell | Restore the reference avatar account menu with keyboard dismissal, profile/security/settings links and existing native logout form. Keep responsive bottom navigation and safe-area clearance. |
| Trackers, entries and profile | Restore reference tracker cover, category badge, content/footer and two-column desktop grid using the shared tracker card, status tabs, collapsible filters and count cards. Keep existing native forms, filters and data. Restore the detail cover and preserve the calendar and entry actions. Fix RTL handle alignment. |
| Dashboard and analytics | Restore reference bordered, rounded panels, metric groups and panel headings. Use existing calendar state labels and semantic accent colors. |
| Settings, dialogs and public views | Scope forms, controls, error/busy colors, native dialog sizing and public-shell width to User roots. |

The shared Blade consistency stylesheet is used by the auth and application entry points. The replaced tracker-card/grid/calendar declarations were verified against the active components before removal. Legacy view/component files remain in place for the later cleanup milestone.

## Verification

- Production Vite build with `--configLoader runner` succeeded. The default config bundler fails in the restricted Windows workspace.
- Focused SQLite `BladeAccountPagesTest.php`: 7 tests, 130 assertions passed with a temporary application key and the repository's isolated testing connection. Final M01/M02 recheck after directional icon adjustments passed 2 tests, 46 assertions. No development database changes.
- Real Edge browser workflow passed and generated 155 screenshots. It uses a temporary SQLite file and dynamically allocated loopback port, verifies the effective database before migration, and exercises login, tracker creation, progress entry creation, profile editing, account menu, logout, guest pages, responsive overflow and representative computed primary-button text contrast (minimum 4.5:1). The browser matrix covers 360, 390, 768 and 1440 px for authenticated pages, with English/light and Arabic/dark; guest captures use 390, 768 and 1440 px. System color preference changes were verified. Full database regression and other browsers are deferred.
- Earlier runs exposed a stale browser harness (incorrect PHP router working directory and old page selectors), tablet overflow, and HTTP throttling caused by excessive repeated navigation. The harness now reuses the same realistic page across viewport widths, retains the application rate limits, and verifies the requested URL.
- `git diff --check` passed. Git fetch was blocked because the linked worktree's external Git metadata is read-only in this environment. No commit or push was performed.

## Reference comparisons

Compare the M05 screenshots with the existing [Journey list](../frontend/user/04-screenshots/journeys/desktop-light-list.png), [Journey detail](../frontend/user/04-screenshots/journeys/desktop-light-details.png), [mobile app](../frontend/user/03-screenshots/u02-theme/mobile-ar-dark-app-after.png), [mobile login](../frontend/user/03-screenshots/u02-theme/mobile-ar-dark-login-after.png), and [tablet analytics](../frontend/user/06.2-screenshots/tablet-ar-dark-analytics.png). Fixture data, calendar date, and viewport heights differ. Native forms, authorized visibility, existing server-side filters, and unavailable feature placeholders remain deliberate differences from the reference.

Retained captures from the passing run:

| Desktop / tablet | Mobile |
| --- | --- |
| [Tracker list](m05-screenshots/app-my-trackers-en-light-1440.png) | [Tracker list](m05-screenshots/app-my-trackers-ar-dark-390.png) |
| [Login](m05-screenshots/login-en-light-1440.png) | [Login](m05-screenshots/login-ar-dark-390.png), [registration](m05-screenshots/register-ar-dark-390.png) |
| [Tablet dashboard and analytics](m05-screenshots/app-ar-dark-768.png) | [Owner profile](m05-screenshots/app-profile-ar-dark-390.png), [password change](m05-screenshots/change-password-ar-dark-390.png) |
| [Account menu](m05-screenshots/account-menu.png), [create dialog](m05-screenshots/create-dialog.png) | [Guest profile](m05-screenshots/public-profile-390.png) |
| [Guest tracker](m05-screenshots/public-tracker-1440.png) | |

M05 is a visual consistency pass and does not claim pixel-identical coverage or universal WCAG AA for every text/control combination. OAuth completion and Habit details retain their existing focused PHP coverage; provider sign-in and the complete set of Habit interaction screenshots are outside the representative browser run. No Postman contract changed, no migration or deployment dependency is required. Rebuild User assets before deployment.
