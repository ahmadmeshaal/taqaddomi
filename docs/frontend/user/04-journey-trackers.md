# U04.1 — Journey Tracker Foundation & Management

The User web session and CSRF conventions from U03 apply. Endpoints use `/api/v1/user` and the `data` envelope. List responses also include Laravel pagination metadata and links.

| Method and path | Contract |
|---|---|
| `GET /trackers` | Own journeys. `q` searches the title as literal text. Filters are `status` (`all`, `active`, `completed`, `archived`), `visibility` (`private`, `public`, `members_only`), `category_id` and `tag_id`. `sort` accepts `recent`, `oldest` or `title`. Supports `page` and `per_page` (1–30). `counts` summarizes the owner’s journeys by lifecycle state. `all` excludes archived journeys. |
| `POST /trackers` | Create a Journey. Requires `title` (150 characters max). Optional `description`, `category_id`, `tag_ids`, `visibility`, `start_date`, `target_date`. Returns 201. |
| `GET /trackers/{id}` | Owner or eligible public tracker detail. Inaccessible and missing objects respond with 404. |
| `PATCH /trackers/{id}` | Owner updates title, description, category, tags, target date, and visibility. Same field rules as creation. |
| `POST /trackers/{id}/{action}` | Owner lifecycle action. `complete`, `reopen`, `archive`, `restore` are the allowed actions. Conflicting transitions return 409. |
| `GET /tracker-tags` | Active tags for use with the existing `/categories` lookup. |
| `GET /profiles/{username}/trackers` | Paginated public profile journeys, active or completed, with profile, blocking, and tracker moderation gates. |

The shared `trackers`, `tracker_tags`, `categories`, `tags`, and `tracker_status_events` tables are reused. No migration is required. Creation records the initial lifecycle event. Day 1 is the start date in the owner's fixed tracker timezone, taken from account settings on create. The default date is the tracker-local today. The optional start date cannot be in the future, and a target date cannot precede Day 1. The API returns elapsed calendar days inclusive. Target dates never auto-complete a tracker. Day 1 and timezone are immutable in this checkpoint.

Restoration retains the pre-archive active/completed state. Archive and restore make the tracker private and prevent old shared entries and linked posts from being republished automatically. Selecting private on an existing public tracker likewise privatizes its shared entries and unpublishes their posts. Lifecycle changes retain events with UTC occurrence time and tracker-local effective date. Owner and tracker locks follow the Admin moderation lock order. Mutations recheck account access under lock and never clear moderation actions.

Public maps to the existing `shared` storage value and requires an eligible verified adult with a public profile. Public details and profile lists exclude archived trackers, active restrictions, blocked pairs and private/member-only trackers. Owner management remains available for private journeys without email verification. Existing members-only data stays owner-only until creator membership authorization ships. Tracker resources keep entry bodies and storage paths out of cards. The U04.3 card count uses owner-visible activity on My Trackers and public-only activity on the public Profile. Permanent deletion awaits a settled dependent-data retention policy. Journey pinning and Habit functionality remain deferred.

The list, card, editor and detail hierarchy reuse the original `pages/my-trackers` and `pages/tracker-details` HTML and scoped CSS. The result retains the U02 shell and U03 profile tabs. Dashboard and Profile reference markup informed the existing navigation and tab integration. English/Arabic, RTL and both themes use the shared User styles and local icon font. Count cards show lifecycle counts from the API. Details show actual Journey facts. Prototype entry actions, invented progress and calendar/history content are omitted. The additional filters expand below the reference status tabs, and the contrast of the tabs and primary buttons is corrected.

| View | Implementation | Original reference |
|---|---|---|
| Desktop light list, 1440×1000 | [List](04-screenshots/journeys/desktop-light-list.png) | [Original list](04-screenshots/journeys/desktop-light-reference-my-trackers.png) |
| Desktop light details, 1440×1000 | [Details](04-screenshots/journeys/desktop-light-details.png) | [Original details](04-screenshots/journeys/desktop-light-reference-tracker-details.png) |
| Arabic RTL mobile dark list, 390×844 | [List](04-screenshots/journeys/mobile-ar-dark-list.png) | [Original list](04-screenshots/journeys/mobile-ar-dark-reference-my-trackers.png) |
| Arabic RTL mobile dark details, 390×844 | [Details](04-screenshots/journeys/mobile-ar-dark-details.png) | [Original details](04-screenshots/journeys/mobile-ar-dark-reference-tracker-details.png) |

Editor captures show the production form in [desktop light](04-screenshots/journeys/desktop-light-editor.png) and [Arabic RTL mobile dark](04-screenshots/journeys/mobile-ar-dark-editor.png).

The screenshots use controlled browser fixtures. The original is served offline with local fonts and the original prototype script. Its demo-only actions and sample content do not carry into the application. PHP feature tests use real isolated database records. The browser suite mocks API responses and checks user navigation, save requests, CSRF header, profile tab and denied details. Progress entries and protected media build on this foundation in [U04.2](04.2-progress-entries-media.md). The [U04.3 integration](04.3-journey-calendar-integration.md) completes the Journey calendar, statistics and details. The U04.1 screenshots remain historical captures.

Verification passed on SQLite and isolated MariaDB with 5 cases and 59 assertions on each engine. Focused Edge verification passed the workflow and both visual variants. The final targeted workflow rerun corrected test locator ambiguity after adding taxonomy filters. TypeScript, production build, focused Oxlint and Pint passed. The existing bundle-size advisory remains. Full backend regression and live browser-to-Laravel integration were outside the executed checks.
