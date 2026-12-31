# UI05 tracker details and dialogs

Visual source: read-only `Masterpiece-idea/Taqaddomi/frontend` pinned to `a3b63352d458c7c027f27a8da565aa457efca2e2`, especially `pages/tracker-details/index.html`, `styles.css`, `script.js`, `pages/my-trackers` and `components/add-entry-card.css`. This pass follows the [UI01 audit](reference-ui-audit.md) and the UI02–UI04 User foundation.

## Changes

- Rebuilt the detail hero presentation with original category/status badges, white title, overlay, tactile edit control and exact desktop proportions. The measured hero is y=133 and 190 px high at both 1440 and 768 px in source and Blade. At 390 px, source is y=185 and Blade y=186, each 165 px high.
- Placed the three original summary cards before tracker information. Information now uses label/value cells, with the existing description also presented as the source intention panel. The activity calendar follows information for Journeys. Production Habit scoring and streaks remain visible before the calendar, and extra statistics follow it.
- Added a visible selected-date state and count below the calendar while retaining the existing date-filtered entry query. Entry history uses the source divider rhythm and supports text, protected image/video URLs and links.
- Converted owner entry editing to an accessible native dialog that reuses the Add Entry form and its validation, attachment removal, visibility and CSRF handling. The edit tracker dialog now uses the source 520 px layout with category/visibility selects, intention and dates; immutable format and start date are displayed read-only. Habit schedule and tags remain in additional options. The schedule is read-only for completed or archived Habits so unrelated edits do not submit a forbidden schedule change.
- Kept lifecycle actions, public detail projection, empty results and fail-closed private access. No tracking service, scoring, timezone, media storage or API contract changed.

## Paired browser captures

Original is on the left and Blade on the right. Edge used 1440 × 900, 768 × 1024 and 390 × 844 viewports. The Blade fixture used temporary SQLite and isolated storage. The source Daily Rhythm movement tracker is the closest structural reference for the production Habit screen; it has no Habit streak model.

| Interface | Desktop | Tablet | Mobile |
| --- | --- | --- | --- |
| Journey detail | [1440](ui05-evidence/journey-1440.webp) | [768](ui05-evidence/journey-768.webp) | [390](ui05-evidence/journey-390.webp) |
| Habit detail against source Daily Rhythm | [1440](ui05-evidence/habit-1440.webp) | [768](ui05-evidence/habit-768.webp) | [390](ui05-evidence/habit-390.webp) |
| Edit Tracker | [1440](ui05-evidence/edit-tracker-1440.webp) | [768](ui05-evidence/edit-tracker-768.webp) | [390](ui05-evidence/edit-tracker-390.webp) |
| Add Entry against source list dialog | [1440](ui05-evidence/add-entry-1440.webp) | — | [390](ui05-evidence/add-entry-390.webp) |
| Selected calendar date | [1440](ui05-evidence/selected-date-1440.webp) | — | — |

The original has no Edit Entry dialog or public Habit view. Current-only captures show [Edit Entry](ui05-evidence/edit-entry-blade-390.webp), [public details](ui05-evidence/public-blade-1440.webp), [Arabic dark Habit](ui05-evidence/habit-ar-dark-390.webp), [Arabic dark Edit Tracker](ui05-evidence/edit-tracker-ar-dark-390.webp) and [English dark Journey](ui05-evidence/journey-en-dark-390.webp). Journey and Habit pages rendered at all three widths in English/Arabic and light/dark without horizontal overflow; Edit Tracker, Add Entry and Edit Entry dialogs also stayed within each viewport. Browser actions successfully saved a tracker edit and an entry edit, opened Add Entry, and selected a calendar date. Guest public detail returned HTTP 200; owner-only edit controls stayed absent from its HTML.

## Remaining differences

| Priority | Difference | Boundary |
| --- | --- | --- |
| P1 | The source demo's illustrated reading cover is absent in the Blade fixture. The production tracker has no cover field or media contract. | The fallback uses the source hero overlay, shape and typography with a category icon. Adding a stored cover requires a separately approved feature; no decorative image is presented as user content. |
| P1 | The source Add Entry dialog opens over the list and is shorter. Blade opens over the tracker detail and includes production title, date, duration, attachment and privacy fields. | The native dialog retains required validation, private media handling and tracker selection. |
| P2 | Source Daily Rhythm and Flexible Cadence do not correspond exactly to production Journey and Habit rules. Habit period and streak panels add height before the calendar. | Retain schedule, scoring and streak truth. |
| P2 | Source Edit Tracker allows format and start date changes and uses prototype category/privacy lists. Blade displays immutable fields read-only and limits choices to permitted production values. | Retain server validation and account privacy gates. |
| P2 | Source demo dates, entry counts, intention text and public visibility differ from the isolated database fixture. | Compare geometry and states, not prototype local-storage values. |
| P2 | Private or restricted trackers return the production authorization response rather than the prototype's generic not-found panel. | Keep fail-closed access and avoid leaking tracker metadata. |

## Verification

- Targeted SQLite: 70 tracker, entry, Habit, calendar, Blade and protected-media tests passed with 1,014 assertions in the final combined run. Browser checks also saved tracker and entry edits and verified the selected-date state.
- The first combined run had one video upload failure because `ffprobe` was absent from `PATH`. The final run set `JOURNEY_FFPROBE` to an existing local binary; its video stream/range test passed with 15 assertions. Video validation still fails closed when the configured binary is unavailable.
- Production Vite build passed. Full regression was deferred. No migration, dependency, Postman change, commit or push.
