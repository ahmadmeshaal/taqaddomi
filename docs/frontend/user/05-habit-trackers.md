# U05.1 — Habit Foundation, Management & Scheduling

Habits use the existing tracker, taxonomy, visibility, ownership, lifecycle and status-event records. My Trackers, the Profile Trackers tab and the Dashboard tracker rows use the shared list and card components. The existing Journey calendar and entry endpoints remain Journey-only. The Habit details page shows the configured schedule, visibility and lifecycle, with a separate unavailable check-in state.

## API

All paths are under `/api/v1/user` and retain the User session, CSRF and response conventions.

| Method and path | Behavior |
|---|---|
| `GET /trackers?type=all` | Lists owned Journeys and Habits. `type=habit` and `type=journey` narrow the list. Omission retains the original Journey-only contract. Status counts follow the selected type. Existing search, taxonomy, visibility, pagination and sort options apply. |
| `POST /trackers` | Create a Journey with the original contract or a Habit with `type: "habit"` and a valid `schedule`. The default type is Journey. |
| `GET /trackers/{id}` | Reads an authorized tracker. Habit responses expose the current schedule. Owners also receive the fixed `timezone` and `pending_schedule` when applicable. `audience=public` applies the public projection even for the owner. |
| `PATCH /trackers/{id}` | Updates permitted fields. A Habit can submit a replacement `schedule` while active. Omitted fields stay as they are. The tracker type, timezone and start date are immutable. `target_date` is Journey-only, and `schedule` is Habit-only. |
| `POST /trackers/{id}/{complete\|reopen\|archive\|restore}` | Manual lifecycle actions. Completing or archiving a tracker makes its schedule read-only until it is active again. Archive and restore preserve existing schedule versions and privatize shared entries. |
| `GET /profiles/{username}/trackers?type=all` | Lists authorized public trackers across both types. The same type filter and Journey-only default apply. Habit cards receive only their current public schedule configuration and have no activity counts. |

Public tracker access retains age, verification, profile visibility, account restrictions, blocks and moderation checks. Unverified and minor owners can manage permitted private Habits. Members-only Habits remain owner-only. Direct moderation still blocks public distribution and prevents Habit schedule changes. Public projections exclude pending rules, schedule-version dates, owner timezone and private Habit activity.

## Schedule contract

| Schedule | Input fields |
|---|---|
| Daily | `{"rule_type":"daily"}` |
| Selected weekdays | `{"rule_type":"weekdays","weekdays":[0,2,4]}`. Choose 1–7 distinct integers from Sunday `0` through Saturday `6`. Stored in calendar order. |
| Weekly frequency | `{"rule_type":"frequency","frequency_period":"week","target_count":3}`. The period starts on Sunday in the tracker timezone. |
| Monthly frequency | `{"rule_type":"frequency","frequency_period":"month","target_count":8}`. The period starts on the local first day of the calendar month. |

Frequency targets are positive integers up to the existing unsigned small-integer ceiling of 65,535. The specification counts attempts and permits multiple entries per day, so the number of calendar days is not a target cap. Flexible schedules contain no weekdays. Daily and weekday rules contain no frequency period or attempt target. The request rejects fields from the wrong rule type.

The initial schedule is effective from the tracker's start date. An omitted start date uses today in the account timezone at creation. The tracker keeps that timezone if the user later changes account settings. Dates in `habit_rule_versions` use inclusive `effective_from` and exclusive `effective_to`. No new migration is required.

Schedule edits are prospective. A current frequency rule remains effective through the current week or month. From a fixed-day rule, another fixed-day rule starts the next day, and an incoming frequency rule starts at its next period boundary. Switching from one frequency unit to another uses the outgoing rule's next boundary. This preserves the outgoing period and can produce an initial partial period for the incoming rule. An upcoming version can be amended before it takes effect without moving the boundary. Edits do not backfill missing legacy schedules or alter recorded activity.

## U05.2 handoff

Resolve the saved rule effective on each tracker-local date and respect the interval endpoints. Use the lifecycle events and immutable original logging dates when implementing eligibility. A change between frequency units resets the measurement series. Partial first-period scoring and archive interruption rules still need an approved calculation. This checkpoint stores the inputs and leaves those outcomes open. Habit check-ins, streaks, calendars, analytics and reminders remain deferred. Permanent purging still awaits a retention policy.

## Reference comparison

The UI reuses the My Trackers cards and editor from `pages/my-trackers/index.html` and `styles.css`, including the original format choices and card styling. Shared details and Dashboard rows follow `pages/tracker-details` and `pages/dashboard`. The existing theme tokens supply light and dark contrast. The prototype's completion, entry, and deletion actions are absent from Habit cards while those user actions are deferred. The supplied prototype has two format choices and partially translated Arabic labels. The live UI adds the four approved schedule options and localized descriptions.

| View | Live form | Original form | Live card | Original card |
|---|---|---|---|---|
| Desktop light, 1440×1000 | [Form](05-screenshots/habits/desktop-light-form.png) | [Original](05-screenshots/habits/desktop-light-reference-form.png) | [Card](05-screenshots/habits/desktop-light-card.png) | [Original](05-screenshots/habits/desktop-light-reference-card.png) |
| Arabic RTL mobile dark, 390×844 | [Form](05-screenshots/habits/mobile-ar-dark-form.png) | [Original](05-screenshots/habits/mobile-ar-dark-reference-form.png) | [Card](05-screenshots/habits/mobile-ar-dark-card.png) | [Original](05-screenshots/habits/mobile-ar-dark-reference-card.png) |

## Verification

The Habit suite and the affected Journey tracker, calendar and entry suites passed on isolated SQLite and MariaDB, 24 cases and 451 assertions per engine across the focused runs. The SQLite Habit rerun covered the final schedule guard and moderation assertions. Two live Edge workflows used isolated Laravel and SQLite, with PHP 8.4 for the browser server and a browser timezone different from the tracker timezone. They verified creation, schedule editing, the current and pending projections, public profile privacy, and tracker-type filtering. The affected Journey create/edit/archive browser case also passed with mocked APIs. TypeScript, the production build, focused Oxlint and Pint passed. The existing bundle-size advisory and legacy Vite integration config warning remain. The original captures were rendered offline, separately from the live integration.

For live reproduction, run the isolated Laravel fixture server on port 8014 with migrated SQLite, two verified adult fixture accounts from `habit-trackers.spec.ts`, their respective language and theme, `Asia/Amman` timezone, and the active bilingual Habits category. The browser config uses `vite.integration.config.ts`. Set `TAQADDOMI_UI_REFERENCE` for the offline captures. No development or demo data was used.
