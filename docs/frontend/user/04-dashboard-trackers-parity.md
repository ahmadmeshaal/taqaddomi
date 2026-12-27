# UI04 dashboard and My Trackers parity

Source: read-only `Masterpiece-idea/Taqaddomi/frontend` at `a3b63352d458c7c027f27a8da565aa457efca2e2`. Follow the [UI01 audit](reference-ui-audit.md). This pass covers `pages/dashboard`, `pages/my-trackers`, the shared `components/app-shell.js`, and their original CSS. The original is shown on the left in each paired capture and Blade on the right.

## Implemented

- Kept the original sidebar, sticky header, mobile navigation, greeting, Weekly Rhythm, Today's Focus, tracker cards and dialog components. Production activity, progress, calendar, analytics, Habit streaks and lifecycle controls remain database backed.
- Made the shared header search a GET form to the existing owner My Trackers search. It retains the original search shape and now works with the existing `q` filter. No API or search service changed.
- Placed production tracker search/filter/sort beside the original status tabs at desktop widths. Removed an inherited grid row gap that pushed the statistics and cards down. The first card now begins at y=362 at 1440 px, within 3 px of the reference y=365.
- Restored the original side by side heading and create button arrangement on mobile. Filter controls, the archived status and paginated results remain available.

## Paired browser evidence

Edge rendered both source and Blade at matching viewport sizes. The Blade run used a temporary SQLite fixture, isolated storage and production Vite assets. Captures show the first viewport at 1440 × 900, 768 × 900 and 390 × 844. Both fixtures contain five trackers, but the source capture was made on December 26 and the Blade capture on December 27; daily progress and calendar dates therefore differ. The entry dialog pair reuses the UI01 capture because its component was not changed in UI04.

| Interface | Desktop | Tablet | Mobile |
| --- | --- | --- | --- |
| Dashboard, shell, Weekly Rhythm and focus | [1440](ui04-evidence/dashboard-1440.webp) | [768](ui04-evidence/dashboard-768.webp) | [390](ui04-evidence/dashboard-390.webp) |
| My Trackers, tabs, statistics and cards | [1440](ui04-evidence/my-trackers-1440.webp) | [768](ui04-evidence/my-trackers-768.webp) | [390](ui04-evidence/my-trackers-390.webp) |
| Create Tracker dialog | [1440](ui04-evidence/create-dialog-1440.webp) | — | [390](ui04-evidence/create-dialog-390.webp) |
| Add Entry dialog | [1440](ui04-evidence/entry-dialog-1440.webp) | — | [390](ui04-evidence/entry-dialog-390.webp) |

The affected dashboard and tracker list also rendered without horizontal overflow at all three widths in English light, English dark, Arabic light and Arabic dark. Selected [Arabic dark desktop](ui04-evidence/my-trackers-ar-dark-1440.webp), [Arabic dark mobile](ui04-evidence/my-trackers-ar-dark-390.webp), [Arabic light mobile](ui04-evidence/my-trackers-ar-light-390.webp), and [English dark mobile](ui04-evidence/dashboard-en-dark-390.webp) captures are retained. The create dialog was checked in English light at all three widths and Arabic dark at mobile width.

## Remaining differences and production boundaries

| Priority | Difference | Reason or next action |
| --- | --- | --- |
| P1 | The Dashboard fixture shows an optional onboarding notice, placing the greeting at y=208 versus y=136 in the source. The source fixture has already completed onboarding. | Keep the working onboarding prompt. Recompare with equivalent completed settings during final acceptance. |
| P1 | The My Trackers first card begins at y=567 on mobile versus y=512 in the source. | The working search/filter/sort control and Archived tab add height. A more compact mobile treatment may be evaluated without hiding either control. |
| P1 | The source opens Add Entry above the tracker list. Blade opens the working composer from tracker details. Its additional permitted fields make the dialog taller. | A later workflow pass may move the entry point without changing validation, privacy or tracker details in UI04. |
| P2 | The source fixture has a reading cover illustration and entry count tile. The isolated Blade fixture has no uploaded cover and shows the real Archived count. | Cover images come from actual tracker records. Do not invent artwork or entry counts. |
| P2 | Create dialog categories, Journey/Habit choices, title limit and visibility options differ from prototype labels and defaults. | Preserve real taxonomy, schedule validation, privacy eligibility and the 150 character production title limit. |
| P2 | Dashboard calendar, progress overview, recent activity and historical analytics extend below the source first viewport. | Preserve working dashboard features and owner-only analytics. |

The source has no direct equivalent for all Arabic and dark combinations; those states use the established semantic User theme and RTL system. Tracker Details visual refinement and social features remain outside UI04.

## Verification

- Targeted SQLite PHPUnit: `BladeAccountPagesTest`, `PersonalDashboardTest`, `JourneyTrackerTest`, `HabitTrackerTest` — 27 tests and 513 assertions passed. The first run used a PHP runtime without Argon2 and exposed a locale-specific assertion; the assertion was corrected and the final run used the project PHP binary with isolated test storage.
- Production Vite build passed.
- No migration, dependency, API contract, backend business logic, Admin React, or Postman change was required. Full regression was deferred.
