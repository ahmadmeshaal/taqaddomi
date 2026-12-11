# U00 — User reference design and architecture

## Assessment and provenance

Reviewed the read-only reference at `C:/Users/Orange/Projects/repo/-Msterpiece-idea-/Taqaddomi/ui design`. The active application remains `C:/Users/Orange/Projects/taqaddomi`. The HTML/Blade pages and shared CSS are the visual source; the separate React `src/App.tsx` is a minimal old Admin connection experiment, not the user platform foundation. Do not copy its package configuration, dependencies or Admin implementation.

The reference is a cohesive friendly product: cream canvas, tactile green controls, substantial warm-bordered cards, weekly rhythm and activity calendar, prominent Add Entry action, desktop rail and mobile bottom navigation. Preserve these compositions. Prototype storage and simulated interactions are useful interaction references, not production business rules or API contracts.

## Page inventory and captures

| Page | Reference | Existing composition / state |
| --- | --- | --- |
| Landing | `pages/landing-page/landing.blade.php` | Hero, habit demonstration, community, pricing, FAQ and conversion sections |
| Login | `pages/login` | Public navbar, email/password, Google visual option, remember/forgot-password links; prototype login only |
| Create account | `pages/create-account` | Name/email/password confirmation and consent; prototype registration only |
| Dashboard | `pages/dashboard` | Greeting, weekly rhythm, today focus and encouragement |
| My Trackers | `pages/my-trackers` | Lifecycle tabs, summary, tracker grid, create/add-entry dialogs |
| Tracker details | `pages/tracker-details` | Back navigation, tracker information, activity calendar, entry history, editor and not-found state |
| Community | `pages/community-feed` | Explore/following feed, progress posts, reactions/comments, search and support rail |
| Messages | `pages/messages` | Conversation list, selected/empty/error state, composer, share/report/block concepts |
| Profile | `pages/profile` | Cover, avatar/identity, statistics, social lists, progress and editor |

[Desktop dashboard](reference-screenshots/dashboard-desktop.png), [trackers](reference-screenshots/my-trackers-desktop.png), [tracker detail](reference-screenshots/tracker-details-desktop.png), [feed](reference-screenshots/community-feed-desktop.png), [messages](reference-screenshots/messages-desktop.png), [profile](reference-screenshots/profile-desktop.png), [mobile trackers](reference-screenshots/my-trackers-mobile.png), [landing](reference-screenshots/landing-page-desktop.png), [login](reference-screenshots/login-desktop.png), [registration](reference-screenshots/create-account-desktop.png).

Captures used installed Edge in a fresh disposable browser context at 1440×1000 and 390×844. Requests were fulfilled only from explicitly allowed reference files at an isolated synthetic localhost origin; all external requests and non-GET requests were blocked. No reference files, real accounts or application database records changed. The reference's own seed scripts populated only that disposable context. Tracker details uses the first seeded tracker ID.

**Capture limitation:** Google fonts/Material Symbols and the Tailwind CDN were blocked. The public pages lose utility styling; app pages display icon names and fallback fonts. These screenshots document layout structure and offline dependency gaps, not final visual fidelity or accessibility approval. `capture-notes.json` records titles, headings and blocked origins. Full dark/RTL/tablet approval belongs to feature verification, not these captures.

## Reuse and improvements

Use [USER-DESIGN.md](../../../USER-DESIGN.md) for tokens, templates and state requirements. Reuse `styles/theme.css`, `buttons.css`, `components.css`, `dark-mode.css`, app/public shell markup, `add-entry-card.css`, `public/icons.svg` and relevant page CSS/art where appropriate. Convert DOM-building and event-handler code into local React state and explicit props. Do not import the prototype's storage service into production.

Proposed necessary improvements, before implementation: package fonts/icons and compiled Tailwind locally; scope user CSS; verify green-button text contrast; add focus/keyboard/calendar and reduced-motion behavior; account for mobile keyboard and bottom safe area; complete Arabic translation and mirrored layouts; preserve server-derived unavailable/private/removed states. These are proposals, not changes already applied to the reference.

## Requirements mapping and missing interfaces

Mapping uses the repository's recorded product/schema decisions in [accounts/security](../../backend/database/01-accounts-security.md), [tracking/media](../../backend/database/02-tracking-media.md), [social/messaging](../../backend/database/03-social-messaging.md), [AI/commerce](../../backend/database/04-ai-commerce.md) and [moderation/notifications](../../backend/database/05-moderation-system.md), plus later administrative guides where they supersede earlier schema notes. The original external master specification is not present as a standalone document here; unresolved details must be checked at each feature, not inferred from marketing text.

| Domain | Reusable reference | Missing / must reconcile with actual requirements |
| --- | --- | --- |
| Identity | Login, registration, profile editor | Username/date-of-birth and minor rules; verification/resend, password reset, expired links, restricted/deactivated/deletion states, consent versions, session/security settings; Google button is not evidence of an implemented provider contract |
| Privacy / social | Profile, following feed, messaging | Private-default profiles, follow requests, block boundaries, unavailable shared targets, report/appeal flow, minor-safe discovery and message permissions |
| Tracking | Grid, dialogs, calendar/history | Explicit Journey/Habit forms, timezone/local-date semantics, habit schedules/rest days, lifecycle/archive states, media upload failures, reminder settings, pagination and stale updates |
| Posts | Progress-derived feed cards, reactions/comments | Standalone versus entry-linked posts, saved posts, replies, moderation/deletion placeholders, media access and retry states |
| Messaging | Conversation list/detail, prototype service | Real participant authorization, five supported message types, blocked/deleted shared resources, delivery/retry/idempotency and unread behavior; no external messaging promises |
| Notifications / settings | Shell destinations and unread indicators | Notification inbox/detail, preferences, reminders, account privacy/settings, loading/empty/error and restricted states |
| AI | Insights/recap navigation label | Insight request/result/history, quota/exhausted/disabled/failed states, privacy and unavailable costs; no provider request during U00 |
| Creators / books | No complete page set | Application/status, eligibility, creator profile, source tracker/book/chapter editing and export/review states |
| Marketplace / plans | Landing pricing illustration | Catalog/detail, exact edition/price, library/download entitlement, revoked access, plans/subscription history and limits. Current commerce is simulated; do not design real checkout as supported |

Do not adopt prototype XP, streak shields, reward balances or price text as approved functionality without a matching product rule. No user endpoints are invented by this document. Existing Admin endpoints are not a substitute for user authorization/API contracts.

## Proposed structure and implementation sequence

Keep one existing React/Tailwind toolchain. Add `features/user/{auth,dashboard,tracking,community,messaging,profile,settings,ai,creators,marketplace}` only as each feature is built. Use a dedicated user layout and user API client/session scope; share neutral UI primitives and pure formatters where useful, not Admin permissions/context or Admin visual templates. Keep a small user visual-components folder for repeated shell/cards/calendar/entry/post patterns. Scope styles under the user layout. Public and authenticated route groups must remain separate from `/admin/*`; final route names and auth URLs are defined with their backend contracts during implementation.

1. User shell, public landing, local fonts/assets, theme/localization scaffolding.
2. Identity, verification/recovery and account/privacy rules with actual user APIs.
3. Trackers, entries, media, calendar and reminders; then dashboard using real aggregates.
4. Profiles, follows/requests/blocks, community posts/comments/reactions/saves and reporting.
5. Authorized messaging and notification/preferences workflows.
6. AI insight/quota interfaces after confirming capabilities and privacy requirements.
7. Creator/book/export and simulated marketplace/entitlement/subscription interfaces.

For every feature: inspect approved rules and existing schema; define user-facing API/authorization and validation; implement focused Laravel services/controllers plus React UI; integrate real API responses; verify targeted success/failure/privacy/security cases and bilingual responsive themes before the next feature. Avoid separate speculative infrastructure phases and generic repository/state-management layers.

## Delivery boundaries

U00 creates design/architecture documentation and controlled reference captures only. No authentication or other user features, migrations, API contracts or Admin redesign were implemented. Existing unfinished F11 and unrelated middleware changes remain intact. No automated merge is authorized.
